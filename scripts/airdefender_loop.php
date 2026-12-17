<?php
/*
 * Air Defender - Copyright (C) 2026 G Hancox. Created by G Hancox, built with Claude.
 * Licensed under the GNU GPL v2; see LICENSE.
 *
 * AirDefender detection loop.
 *
 * Started through callbacks.sh when fppd starts or loads the plugin, and
 * stopped when fppd stops or unloads it (scripts/airdefender_start.sh, _stop.sh).
 * Every second it decides whether safety mode should be on and makes the
 * outputs match (see airdefender_controller.php). The ADS-B feed is fetched
 * every fetchInterval seconds.
 *
 * Safety mode is on when:
 *   - a test is running (dashboard Test Mode), or
 *   - an aircraft is inside the distance and altitude thresholds, or
 *   - one was, less than clearDelaySec ago (so a plane on the edge of the
 *     radius does not flick the lights on and off every fetch), or
 *   - safety mode was on and the feed has since stopped answering: with no
 *     data there is no way to know the plane has gone, so it stays safe.
 *
 * Settings are re-read every cycle, so changes on the settings page take
 * effect without restarting fppd.
 */

if (PHP_SAPI !== 'cli') {
    exit(1);
}

require_once(__DIR__ . "/airdefender_http.php");
require_once(__DIR__ . "/airdefender_files.php");
require_once(__DIR__ . "/airdefender_time.php");
require_once(__DIR__ . "/airdefender_controller.php");
require_once(__DIR__ . "/airdefender_test.php");
require_once(__DIR__ . "/airdefender_models.php");
require_once(__DIR__ . "/airdefender_status.php");
require_once(__DIR__ . "/airdefender_feeds.php");
require_once(__DIR__ . "/airdefender_adsb.php");
require_once(__DIR__ . "/airdefender_lost.php");
require_once(__DIR__ . "/airdefender_version.php");
require_once(__DIR__ . "/airdefender_ignore.php");
require_once(__DIR__ . "/airdefender_tracks.php");
require_once(__DIR__ . "/airdefender_predict.php");
require_once(__DIR__ . "/airdefender_secret.php");
require_once(__DIR__ . "/airdefender_playlists.php");
require_once(__DIR__ . "/airdefender_receiver.php");
require_once(__DIR__ . "/airdefender_statefile.php");
require_once(__DIR__ . "/airdefender_deadzones.php");
require_once(__DIR__ . "/airdefender_aim.php");
require_once(__DIR__ . "/airdefender_heads.php");
require_once(__DIR__ . "/airdefender_crosscheck.php");
require_once(__DIR__ . "/airdefender_seen.php");

const AIRDEFENDER_PLUGIN = "AirDefender";
const AIRDEFENDER_DEFAULT_CLEAR_DELAY = 30;
const AIRDEFENDER_MASTER_LOST_SEC = 5;     // no good answer from the master for this long = lost
// state.json is written when something in it changes, and at least this often
// so readers can tell a quiet loop from a stopped one.
const AIRDEFENDER_STATE_HEARTBEAT_SEC = 30;
const AIRDEFENDER_FPP_PLAYER_MODE = 2;     // FPPMode::PLAYER_MODE in FPP's settings.h

/* ---------- files ---------- */

/* Written atomically (airdefender_files.php), so a reader never sees half a file. */
function airdefender_write_json(string $path, array $data): void
{
    airdefender_write_atomic($path, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
}

/*
 * How often aircraft moving about may rewrite the status file: every 2 s in memory (the dashboard looks every 2 to 5 s),
 * every 10 s where it has to go on the SD card. Anything else is written at once.
 */
function airdefender_state_moving_gap(): int
{
    return airdefender_state_write_path() === airdefender_state_disk_path() ? 10 : 2;
}

/* The status file, in memory where possible (see airdefender_statefile.php). */
function airdefender_write_state(array $state): void
{
    airdefender_write_json(airdefender_state_write_path(), $state);
}

/*
 * What must survive a reboot, on the SD card: each head's last channel and the
 * shutters being held. Written only when it changes (a head re-patched, safety
 * on or off), not on every check.
 */
function airdefender_write_heads(array $heads): void
{
    static $last = null;
    $key = json_encode($heads);
    if ($key !== $last) {
        airdefender_write_json(airdefender_heads_path(), $heads);
        $last = $key;
    }
}

function airdefender_log(string $message): void
{
    airdefender_write_log($message);
}

/* Log a problem once, not every second while it lasts. */
function airdefender_log_once(string $key, ?string $message): void
{
    static $last = [];
    if ($message === null) {
        unset($last[$key]);
        return;
    }
    if (($last[$key] ?? null) !== $message) {
        $last[$key] = $message;
        airdefender_log($message);
    }
}

/* ---------- settings ---------- */

/* Show location in use, or [null, null] if there is none. */
function airdefender_location(array $settings): array
{
    if (airdefender_truthy(airdefender_setting($settings, 'useFPPLocation', '1'))) {
        return airdefender_fpp_location();
    }
    $lat = airdefender_setting($settings, 'latitude', '');
    $lon = airdefender_setting($settings, 'longitude', '');
    if (is_numeric($lat) && is_numeric($lon)) {
        return [(float) $lat, (float) $lon];
    }
    return [null, null];
}

/* ---------- ADS-B ---------- */



/*
 * Aircraft the feed returned, nearest first, for the dashboard's radar: at most
 * $max, each with distance, bearing, height and whether it is inside the limits.
 */
function airdefender_nearby(float $lat, float $lon, float $maxNm, float $maxFt, array $planes, int $max = 40, bool $showPred = true): array
{
    $out = [];
    foreach ($planes as $p) {
        if ($p['onGround']) {
            continue;
        }
        $d = airdefender_distance_nm($lat, $lon, $p['lat'], $p['lon']);
        $out[] = [
            'id' => $p['id'],
            'nm' => round($d, 2),
            'brg' => (int) round(airdefender_bearing($lat, $lon, $p['lat'], $p['lon'])),
            'lat' => round($p['lat'], 5),   // for the Ignore areas map
            'lon' => round($p['lon'], 5),
            'ft' => $p['altFt'] !== null ? (int) round($p['altFt']) : null,
            'trk' => isset($p['track']) && $p['track'] !== null ? (int) round($p['track']) % 360 : null,
            'in' => $d <= $maxNm && $p['altFt'] !== null && $p['altFt'] <= $maxFt && !isset($p['ignored']),
        ] + (isset($p['ignored']) ? ['ign' => $p['ignored']] : []) + (!empty($p['ground']) ? ['gnd' => true] : [])
          + (isset($p['pred']) && $showPred ? ['pred' => $p['pred']] : [])
          + (($p['ageSec'] ?? 0) >= 5 ? ['age' => (int) $p['ageSec']] : []) + ($p['info'] ?? []);   // not heard lately
    }
    usort($out, function ($a, $b) { return $a['nm'] <=> $b['nm']; });
    return array_slice($out, 0, $max);
}

/* Closest aircraft inside the thresholds, with its distance, or null. */
function airdefender_find_trigger(float $lat, float $lon, float $maxNm, float $maxFt, array $planes): ?array
{
    $best = null;
    foreach ($planes as $p) {
        if ($p['onGround'] || $p['altFt'] === null || $p['altFt'] > $maxFt || isset($p['ignored'])) {
            continue;
        }
        $d = airdefender_distance_nm($lat, $lon, $p['lat'], $p['lon']);
        if ($d <= $maxNm && ($best === null || $d < $best['distanceNm'])) {
            $best = $p + ['distanceNm' => round($d, 2)];
        }
    }
    return $best;
}


/* ---------- master / remote ---------- */

/* GET a URL and decode JSON. Returns [data, null] or [null, error]. */
function airdefender_get_json(string $url, int $timeout, string $extraHeaders = ''): array
{
    [$status, $body] = airdefender_http($url, [
        'timeout' => $timeout,
        'header' => "User-Agent: FPP-AirDefender\r\nAccept: application/json\r\n" . $extraHeaders,
    ]);
    // The status first: a refusal (401, 404) often comes with an empty body.
    if ($status !== 0 && $status !== 200) {
        return [null, "HTTP {$status}"];
    }
    if ($body === false || $body === '') {
        return [null, "no answer"];
    }
    $json = json_decode($body, true);
    return is_array($json) ? [$json, null] : [null, "not valid JSON"];
}

/*
 * The master's address: the Master FPP Address setting if filled in, else the
 * one player on the network sending MultiSync, from fppd's own list.
 * Returns [address, null] or [null, why it could not be found].
 */
function airdefender_find_master(array $settings): array
{
    $manual = trim((string) ($settings['masterAddress'] ?? ''));
    if ($manual !== '') {
        return [$manual, null];
    }

    [$data, $err] = airdefender_get_json(AirDefenderOutputs::FPPD_API . "/fppd/multiSyncSystems", 3);
    if ($data === null) {
        return [null, "could not read FPP's MultiSync list ({$err})"];
    }

    $players = [];
    $syncing = [];
    foreach ($data['systems'] ?? [] as $sys) {
        if (!is_array($sys) || !empty($sys['local']) || empty($sys['address'])) {
            continue;
        }
        if ((int) ($sys['fppMode'] ?? 0) === AIRDEFENDER_FPP_PLAYER_MODE) {
            $players[$sys['address']] = $sys['hostname'] ?? $sys['address'];
            if (!empty($sys['multisync'])) {
                $syncing[$sys['address']] = true;
            }
        }
    }

    // Prefer the player actually sending sync; fall back to the only player.
    $candidates = $syncing ? array_keys($syncing) : array_keys($players);
    if (count($candidates) === 1) {
        return [$candidates[0], null];
    }
    if (!$candidates) {
        return [null, "no Player FPP found in the MultiSync list; enter its address in settings"];
    }
    return [null, "more than one Player FPP found (" . implode(', ', $candidates) . "); enter the Player's address in settings"];
}

/* Ask the master what it wants. Returns [status, null] or [null, error]. */
/*
 * $password is the master's FPP UI password, if it has one: FPP protects every
 * page, plugin pages included, with the user "admin" and that password.
 */
function airdefender_poll_master(string $address, string $password = ''): array
{
    $base = preg_match('#^https?://#i', $address) ? rtrim($address, '/') : "http://{$address}";
    $auth = $password !== '' ? "Authorization: Basic " . base64_encode("admin:" . $password) . "\r\n" : '';
    [$data, $err] = airdefender_get_json($base . "/plugin.php?plugin=AirDefender&page=www/master_status.php&nopage=1", 2, $auth);
    if ($err === "HTTP 401") {
        return [null, $password === ''
            ? "the Player has a UI password; enter it as Player's UI password in this Remote's Air Defender settings"
            : "the Player did not accept this Remote's password; check Player's UI password in Air Defender settings"];
    }
    if ($data === null) {
        return [null, $err === "HTTP 404" ? "Air Defender is not installed on the Player" : $err];
    }
    if (($data['plugin'] ?? '') !== 'AirDefender') {
        return [null, "the Player did not answer as Air Defender"];
    }
    if (($data['role'] ?? '') !== 'master') {
        return [null, "that FPP's Air Defender is set to Remote, not Player"];
    }
    // loopRunning: the Player's loop is alive (it may be waiting on a slow feed,
    // which is the feed's problem, not a reason to close).
    // A Player still on 1.5.0 or earlier reports only how old its state is, written every second.
    $running = array_key_exists('loopRunning', $data) ? !empty($data['loopRunning'])
        : (isset($data['loopAge']) && $data['loopAge'] !== null && $data['loopAge'] <= 15);
    if (empty($data['testActive']) && !$running) {
        return [null, "the Player's detection loop is not running"];
    }
    return [$data, null];
}

/* ---------- show schedule ---------- */

const AIRDEFENDER_SHOW_LEAD_SEC = 120;   // start checking this long before a scheduled show
const AIRDEFENDER_STOP_GRACE_SEC = 10;   // keep checking this long after the show seems to stop (see below)
// The chosen service and its backups (airdefender_feed_backups): a missed answer is asked again at once; still nothing,
// the backup is used for that one check. Once it has missed AIRDEFENDER_PRIMARY_MISSES of the last
// AIRDEFENDER_PRIMARY_WINDOW checks (a service failing every other check rarely misses 3 in a row), Air Defender stays
// on the backup, asking the chosen one every AIRDEFENDER_PRIMARY_PROBE_SEC, and go back once it answers
// AIRDEFENDER_PRIMARY_GOOD times in a row (so it doesn't go back to one that keeps dropping out).
const AIRDEFENDER_PRIMARY_MISSES = 3;
const AIRDEFENDER_PRIMARY_WINDOW = 5;
// An online service that hasn't answered in this long is taken as a miss (a good answer takes under 2 s), so a hung
// one costs a few seconds before the backup is asked, not 8.
const AIRDEFENDER_ONLINE_TIMEOUT_SEC = 4;
// When nothing answered, the chosen service is asked once more if the check has taken less than this.
const AIRDEFENDER_CHECK_BUDGET_SEC = 10;
// "Close heads if the feed is down" closes them only once nothing has answered for this long, so one missed check
// doesn't flash them (an aircraft already near still keeps them closed: feed-hold).
const AIRDEFENDER_FEED_DOWN_GRACE_SEC = 15;
// A service that refused (HTTP 401/403) is left alone this long.
const AIRDEFENDER_REFUSED_SKIP_SEC = 1800;
const AIRDEFENDER_PRIMARY_PROBE_SEC = 20;
const AIRDEFENDER_PRIMARY_GOOD = 2;
const AIRDEFENDER_PRIMARY_QUICK_SEC = 2.0;   // only a miss this quick is asked again at once (not a timeout)

/*
 * What FPP is playing, from fppd's status: whether anything is playing,
 * whether it is a scheduled show, and the next scheduled show. Null if fppd
 * could not be asked.
 */
function airdefender_show_state(): ?array
{
    [$st, $err] = airdefender_get_json(AirDefenderOutputs::FPPD_API . "/fppd/status", 2);
    if ($st === null) {
        return null;
    }
    $sched = is_array($st['scheduler'] ?? null) ? $st['scheduler'] : [];
    $schedStatus = (string) ($sched['status'] ?? 'idle');
    $name = strtolower((string) ($st['status_name'] ?? 'idle'));
    // "playing media" / "playing background" are audio only, not a light show.
    $playing = $schedStatus === 'playing' || $schedStatus === 'manual'
        || in_array($name, ['playing', 'paused', 'stopping gracefully', 'stopping gracefully after loop'], true);
    $next = is_array($sched['nextPlaylist'] ?? null) ? $sched['nextPlaylist'] : [];
    $nextStart = (int) ($next['scheduledStartTime'] ?? 0);
    // The playlist playing now (FPP gives it without ".json").
    $current = (string) ($st['current_playlist']['playlist'] ?? '');
    if ($current === '' && is_array($sched['currentPlaylist'] ?? null)) {
        $current = (string) ($sched['currentPlaylist']['playlistName'] ?? '');
    }
    // The schedule slot playing now. A playlist inserted into a scheduled show
    // (a Remote Falcon request, say) keeps the slot of the show it interrupted.
    $cp = is_array($sched['currentPlaylist'] ?? null) ? $sched['currentPlaylist'] : [];
    $slot = $schedStatus === 'playing' && (int) ($cp['scheduledStartTime'] ?? 0) > 0
        ? (int) $cp['scheduledStartTime'] . '|' . (int) ($cp['scheduledEndTime'] ?? 0) : '';
    return [
        'playing' => $playing,
        'scheduled' => $schedStatus === 'playing',
        'current' => $current,
        'slot' => $slot,
        'nextName' => (string) ($next['playlistName'] ?? ''),
        'nextStart' => $nextStart > 0 ? $nextStart : null,
    ];
}

/*
 * Whether to check for aircraft now, for the When to Check setting:
 *   scheduled - All scheduled shows: during any scheduled show, and from
 *               shortly before one starts
 *   playing   - Only selected playlists ($only): while one of them plays,
 *               scheduled or started by hand, and shortly before a scheduled
 *               one (the loop treats nothing ticked as scheduled)
 * Manual tracking, or not being able to ask fppd, means check. With
 * $anyPlaying (Also check whenever FPP is playing), anything FPP plays counts
 * too: a playlist or a single sequence, scheduled or started by hand.
 */
/*
 * Checking stops only once the show has seemed stopped for
 * AIRDEFENDER_STOP_GRACE_SEC: a moment where FPP reports nothing playing while
 * it switches songs (a Remote Falcon request going on, the next playlist in a
 * chain) can never let the heads go. A real stop just ends that much later.
 * $lastWantedAt is when checking was last wanted.
 */
function airdefender_keep_checking(bool $wanted, ?bool $wasChecking, int $lastWantedAt, int $now): bool
{
    return $wanted || ($wasChecking === true && $now - $lastWantedAt < AIRDEFENDER_STOP_GRACE_SEC);
}

function airdefender_should_check(string $mode, ?array $show, ?int $overrideUntil, int $now, array $only = [], string $tickedSlot = '', bool $anyPlaying = false): bool
{
    if ($overrideUntil !== null || $show === null || ($anyPlaying && $show['playing'])) {
        return true;
    }
    $startsSoon = $show['nextStart'] !== null
        && $show['nextStart'] - $now <= AIRDEFENDER_SHOW_LEAD_SEC && $show['nextStart'] - $now >= -60;
    if ($mode === 'playing') {
        return ($show['playing'] && airdefender_current_counts($show, $only, $tickedSlot))
            || ($startsSoon && airdefender_playlist_selected($show['nextName'], $only));
    }
    return $show['scheduled'] || $startsSoon;
}

/* ---------- main ---------- */

// One copy only: a second start (fppd restarted twice quickly) just exits,
// with code 3 so the watchdog knows another copy is already running.
// A lock file left by another user (a copy once run as root) can still be
// locked through a read-only handle; if it cannot be opened at all, that is
// not "already running", so exit 1 and let the watchdog log it and retry.
$lockFile = dirname(__DIR__) . "/loop.lock";
$lock = @fopen($lockFile, "c") ?: @fopen($lockFile, "r");
if (!$lock) {
    airdefender_log("Cannot open the lock file {$lockFile}; delete it and restart FPPD.");
    exit(1);
}
if (!flock($lock, LOCK_EX | LOCK_NB)) {
    exit(3);
}

// heads.json has what must survive a reboot; before 1.7.2 it was in state.json.
$state = json_decode((string) @file_get_contents(airdefender_heads_path()), true);
if (!is_array($state)) {
    $state = airdefender_state_read();
}
// The status file now lives in memory: drop the old copy on the SD card.
if (airdefender_state_write_path() !== airdefender_state_disk_path()) {
    @unlink(airdefender_state_disk_path());
}
// Overlays a previous run of the loop left, with the fppd run they were set in:
// they are released only if that fppd is still the one running.
$outputs = new AirDefenderOutputs(
    is_array($state['appliedChannels'] ?? null) ? $state['appliedChannels'] : [],
    isset($state['appliedFppdRun']) ? (string) $state['appliedFppdRun'] : null
);
// Channel each head last resolved to (head number => channel), so a head whose
// model disappears keeps being protected, across restarts too.
$lastKnown = [];
foreach ((is_array($state['lastKnownChannels'] ?? null) ? $state['lastKnownChannels'] : []) as $n => $ch) {
    $lastKnown[(int) $n] = (int) $ch;
}
$models = null;              // FPP's model list, last good read
$modelsAt = 0;
$nearby = [];                // aircraft from the last good fetch, for the radar
$show = null;                // what FPP is playing, re-read every 2 s
$showAt = 0;
$tickedSlot = '';            // schedule slot booked for a ticked playlist
$tickedName = '';            // and that playlist's name
$ownerSlot = '';             // the schedule slot playing now
$slotOwner = '';             // the playlist it was booked for (the first seen playing in it)
$receiverUrl = null;         // where your receiver's aircraft.json was found
$wasChecking = null;
$lastWantedAt = 0;           // when checking was last wanted (for the stop grace)
$onBackup = false;           // the last check used the backup service
$parkedOn = null;            // the backup it's staying on
$refusedUntil = [];          // template => until when a service that refused (HTTP 401/403) is left alone
$parked = false;             // staying on the backup: the chosen one missed AIRDEFENDER_PRIMARY_MISSES checks in a row
$primaryLast = [];           // the chosen service's last checks (true: answered), at most AIRDEFENDER_PRIMARY_WINDOW
$primaryGood = 0;            // while staying on the backup, its answers in a row
$probeAt = 0;                // and when to ask it next
$feedUsed = null;            // the service that gave the last good answer
$rxStats = null;             // your receiver's last answer: messages total, when, aircraft tracked (airdefender_feed_counts)
$rxPrev = null;              // the one before, for messages a second
$rxReport = null;            // what the dashboard shows: ['msgRate' => n|null, 'planes' => n]
// adsb.lol without a key: today's count (kept in the status file, in memory, so a restart doesn't forget it).
$lolUsed = airdefender_state_read()['lolUsed'] ?? [];
$lolUsed = is_array($lolUsed) ? $lolUsed : [];
$lolOutDay = null;           // the adsb.lol day already logged as used up
$lolSlow = false;            // adsb.lol's slow mode (no key): every 30 s with Predictive tracking
$lolSlowWas = false;
// Coverage near you was taken out (1.21): its file goes once.
@unlink(airdefender_plugindata_dir() . '/coverage.json');
// Receiver health (1.21) was replaced by Cross-check with online: its file goes once.
@unlink(airdefender_plugindata_dir() . '/rxhealth.json');
// Cross-check with online: is your own receiver missing planes the backup service sees near you
// (scripts/airdefender_crosscheck.php). In memory only.
$xc = new AirDefenderCrossCheck();
$xcOnline = null;            // the service's latest answer [template, planes, at], for filling in
$xcWasMany = false;
$xcKey = '';                 // the source, backup and limits it was judging: a change starts it over
$safeSince = null;           // when safety mode last turned on

$safe = false;
$safetyLogged = false;       // a SAFETY ON line is in the log without its SAFETY OFF
$lastTriggerAt = 0;          // last time an aircraft was inside the thresholds
$lastTrigger = null;         // that aircraft
$insidePlane = null;         // the aircraft inside at the last good check (for one dropping out of the data)
$lostPlane = null;           // one that dropped out of the data while inside (airdefender_lost.php)
$lostUntil = 0;              // and when it would be outside your limits
$nextFetchAt = 0;
$firstCheckDone = true;      // false from when checking starts until the sky has been checked once
$feedError = null;
$lastFetchOkAt = null;
$aircraftCount = null;
$lastFeedKey = '';
$feedWasDown = false;
// Why the flight data services missed (airdefender_feed_reason), counted in memory and written as one line every
// AIRDEFENDER_FEED_SUMMARY_SEC, only when something went wrong (easy on the SD card). Detailed feed logging (Settings,
// Warnings & logs; it turns itself off) also logs each miss as it happens.
const AIRDEFENDER_FEED_SUMMARY_SEC = 600;
$feedMisses = [];            // label => [reason => count]
$feedDownCloses = 0;         // times the heads closed because neither service answered
$feedSummaryAt = time() + AIRDEFENDER_FEED_SUMMARY_SEC;
$debugUntil = 0;             // Detailed feed logging is on until then
$debugWasOn = false;
$startedAt = time();
$masterAddress = null;       // address in use (manual or found)
$masterLookupAt = 0;         // when we last looked it up
$masterLookupError = null;
$master = null;              // last good answer from the master
$masterOkAt = 0;             // when we got it
$masterError = null;
$lastReportKey = null;       // what state.json last said, and when it was written
$lastMainKey = null;         // the same without the aircraft moving about
$lastReportAt = 0;
$ignoring = [];             // aircraft id => the Ignore area it is parked in, for the log
$tracks = [];               // the radar's tracks of aircraft that held the heads, until the all clear (airdefender_tracks.php)
$trackKey = '';             // whose track it is: the aircraft holding the heads closed
$predictStats = [];         // tonight's Predictive tracking count, in memory only (airdefender_predict_stats)
$seen = [];                 // this show's seen / closed count per aircraft, in memory only (airdefender_seen.php)
$seenClosedBy = [];         // planes already counted as closing the heads this time they're closed
$seenPrunedAt = 0;          // when planes not seen for 12 hours were last forgotten
$insideNow = false;         // an aircraft inside the limits at the latest check

airdefender_log("Detection loop started (Air Defender " . airdefender_version() . ", pid " . getmypid() . ").");
// "Last event" now lives in memory where it can (1.14): an older version's copy in the plugin folder is left over.
if (airdefender_last_event_file() !== dirname(__DIR__) . '/last_event.json') {
    @unlink(dirname(__DIR__) . '/last_event.json');
}

while (true) {
    $now = time();
    // FPP's time zone: a loop started before FPP could answer (at boot) keeps asking until FPP has answered once.
    if (($tzNow = airdefender_apply_timezone()) !== null) {
        airdefender_log("Using FPP's time zone, {$tzNow}, for the log and the dashboard.");
    }
    $settings = airdefender_load_settings();

    $enabled = airdefender_truthy(airdefender_setting($settings, 'enabled', '0'));
    // Not saved yet (a new install): follow FPP's own Player Mode.
    $savedRole = (string) airdefender_setting($settings, 'nodeRole', '');
    $role = strtolower($savedRole !== '' ? $savedRole : airdefender_fpp_role()) === 'remote' ? 'remote' : 'master';
    // 1 to 15 NM: wider only closes heads for low aircraft far from the show; a saved setting above 15 is used as 15.
    $maxNm = min(15.0, max(0.1, (float) airdefender_setting($settings, 'distanceNM', 5)));
    $maxFt = max(0, (float) airdefender_setting($settings, 'altitudeThresholdFt', 3000));
    // Heights are compared above the show, not above sea level.
    $elevationFt = airdefender_clamp_elevation(airdefender_setting($settings, 'showElevationFt', 0));
    // Ignore areas (off unless turned on): parked or taxiing aircraft at places the user outlined.
    $ignoreAreas = airdefender_truthy(airdefender_setting($settings, 'ignoreAreasEnabled', '0')) ? airdefender_ignore_areas() : [];
    // Count aircraft on the ground (off unless turned on): ones reporting "on the ground" close the heads too.
    $countGround = airdefender_truthy(airdefender_setting($settings, 'countGroundAircraft', '0'));
    // Aircraft tracks on the radar (Settings, General; off unless ticked): recorded only when on.
    $tracksOn = airdefender_truthy(airdefender_setting($settings, 'radarTracks', '0'));
    // Predictive tracking (its own tab): watch out to 0.5 to 3 NM past the limit (default 2), close early for aircraft heading in.
    $predictive = airdefender_truthy(airdefender_setting($settings, 'predictiveTracking', '0'));
    $watchNm = min(3.0, max(0.5, (float) airdefender_setting($settings, 'predictWatchNm', 2)));
    $predictLines = airdefender_truthy(airdefender_setting($settings, 'predictShowLines', '1'));
    $feedNm = airdefender_feed_radius_nm($maxNm, (string) airdefender_setting($settings, 'radarShape', 'round'),
        $predictive ? $watchNm : 0.0);
    $clearDelay = max(0, (int) airdefender_setting($settings, 'clearDelaySec', AIRDEFENDER_DEFAULT_CLEAR_DELAY));
    $feedDownSafe = airdefender_truthy(airdefender_setting($settings, 'feedDownSafe', '0'));
    $checkWhen = (string) airdefender_setting($settings, 'checkWhen', 'scheduled');
    if (!in_array($checkWhen, ['scheduled', 'playing'], true)) {
        $checkWhen = 'scheduled';
    }
    $anyPlaying = airdefender_truthy(airdefender_setting($settings, 'checkAnyPlaying', '0'));
    // The selected playlists count only with Only selected playlists.
    $onlyPlaylists = $checkWhen === 'playing' ? airdefender_decode_playlists((string) ($settings['checkPlaylists'] ?? '')) : [];
    // Only selected playlists with none ticked works like the default, All
    // scheduled shows: unticking the last one stops checking a playlist started
    // by hand, while scheduled shows stay covered.
    if ($checkWhen === 'playing' && $onlyPlaylists === []) {
        $checkWhen = 'scheduled';
    }
    if ($tickedSlot !== '' && !airdefender_slot_still_ticked($tickedSlot, $tickedName, $onlyPlaylists)) {
        $tickedSlot = '';
        $tickedName = '';
    }
    // Detailed feed logging: on until the time saved in Settings (it turns itself off).
    $wasDebugUntil = $debugUntil;
    $debugUntil = (int) airdefender_setting($settings, 'feedDebugUntil', '0');
    $debugOn = $debugUntil > $now;
    if ($debugOn && $debugUntil !== $wasDebugUntil) {
        airdefender_log('Detailed feed logging on until ' . date('g:i A', $debugUntil)
            . (date('Y-m-d', $debugUntil) !== date('Y-m-d', $now) ? ' ' . date('D', $debugUntil) : '')
            . ': every missed answer from the flight data is logged, with why.');
    } elseif (!$debugOn && $debugWasOn) {
        airdefender_log('Detailed feed logging off.');
    }
    $debugWasOn = $debugOn;
    [$feedTemplate, $feedNote] = airdefender_effective_feed((string) airdefender_setting($settings, 'adsbSourceUrl', ''));
    // A Receiver on this FPP saved before 1.24 is read as your receiver at its own address.
    $receiverAddress = airdefender_receiver_address((string) airdefender_setting($settings, 'adsbSourceUrl', ''), (string) ($settings['receiverAddress'] ?? ''));
    // API keys (ticked): each key goes only to its own service. Unticked, none is used.
    $svcKeys = airdefender_service_keys($settings);
    $lolKey = $svcKeys['lol'];
    // Backups: in the order picked (First / Second backup), or Automatic.
    $backupTemplates = airdefender_truthy(airdefender_setting($settings, 'feedFallback', '0'))
        ? airdefender_feed_backups($feedTemplate, [(string) ($settings['backupFirst'] ?? 'auto'), (string) ($settings['backupSecond'] ?? '')]) : [];
    airdefender_log_once('feed-choice', $feedNote);
    // Check every: each service at its own pace (or the one set for it), so a backup standing in goes at its own.
    $paceOverrides = airdefender_pace_overrides($settings, $feedTemplate);
    $fetchInterval = airdefender_pace($onBackup ? ($parkedOn ?? $backupTemplates[0] ?? $feedTemplate) : $feedTemplate, $svcKeys, $paceOverrides);
    // adsb.lol without a key in use (as the service, or the backup standing in): slow mode, so its 500 last the night.
    $lolSlow = airdefender_lol_slow($onBackup ? ($parkedOn ?? $backupTemplates[0] ?? null) : $feedTemplate, $lolKey);
    if ($lolSlow) {
        $fetchInterval = max($fetchInterval, AIRDEFENDER_LOL_SLOW_SEC);
        $feedNm = airdefender_feed_radius_nm($maxNm, (string) airdefender_setting($settings, 'radarShape', 'round'),
            max($predictive ? $watchNm : 0.0, AIRDEFENDER_LOL_SLOW_WATCH_NM));
    }
    // Re-read FPP's models every 10 s, so a head re-patched in xLights and
    // re-uploaded is followed. A failed read keeps the last good list.
    if ($now - $modelsAt >= 10) {
        $modelsAt = $now;
        $fresh = airdefender_fpp_models();
        if ($fresh !== null) {
            $models = $fresh;
        }
    }
    $resolved = airdefender_resolve_heads($settings, $models, $lastKnown);
    $heads = [];             // channel => closed value, for every enabled head
    $headNames = [];         // channel => the head's name, for the log
    foreach ($resolved as $n => $h) {
        if (in_array($h['status'], ['ok', 'manual'], true)) {
            if (($lastKnown[$n] ?? null) !== $h['channel'] && $h['status'] === 'ok' && isset($lastKnown[$n])) {
                airdefender_log("{$h['label']} ({$h['model']}) moved from channel {$lastKnown[$n]} to {$h['channel']}; following it.");
            }
            $lastKnown[$n] = $h['channel'];
        }
        if ($h['enabled'] && $h['channel'] !== null) {
            $heads[$h['channel']] = $h['closed'];
            $headNames[$h['channel']] = "{$h['label']} (ch {$h['channel']}" . ($h['kind'] !== '' ? ", {$h['kind']}" : '') . ")";
        }
        airdefender_log_once("head{$n}", $h['enabled'] && $h['message'] !== '' ? $h['message'] . '.' : null);
    }
    ksort($heads);
    // DeadZones: keep the compiled part's file matching the settings (written only when something changes).
    airdefender_deadzones_sync($settings, $resolved);
    [$lat, $lon] = airdefender_location($settings);

    $test = airdefender_test_status();
    $emergency = airdefender_emergency_expire(airdefender_emergency(), $now);

    // Only check for aircraft when there is a show to protect (When to Check),
    // unless manual tracking is on.
    if ($now - $showAt >= 2) {
        $showAt = $now;
        $show = airdefender_show_state();
        [$ownerSlot, $slotOwner] = airdefender_slot_owner($ownerSlot, $slotOwner, $show);
        [$tickedSlot, $tickedName] = airdefender_ticked_slot($tickedSlot, $tickedName, $ownerSlot, $slotOwner, $show, $onlyPlaylists);
    }
    // DeadZones aiming: ends if a show starts or the page stops checking in.
    airdefender_aim_tick($show, $now);
    airdefender_heads_tick($show, $now);   // the Heads page: Off when a show starts or after 10 min idle; lamp holds
    $overrideUntil = airdefender_override_until();
    $wanted = $role === 'remote' || airdefender_should_check($checkWhen, $show, $overrideUntil, $now, $onlyPlaylists, $tickedSlot, $anyPlaying);
    if ($wanted) {
        $lastWantedAt = $now;
    }
    $checking = airdefender_keep_checking($wanted, $wasChecking, $lastWantedAt, $now);
    // Playing, but a playlist that is not on the list (a late-night static one, say).
    $skippedPlaylist = !$checking && $show !== null && $show['playing'] && $show['current'] !== ''
        && !airdefender_current_counts($show, $onlyPlaylists, $tickedSlot) ? $show['current'] : null;
    if ($wasChecking !== null && $checking !== $wasChecking && $role !== 'remote' && $enabled) {
        airdefender_log($checking
            ? "Checking for aircraft" . ($overrideUntil !== null ? " (manual tracking)."
                : " (" . ($show && !$show['scheduled'] && $show['playing'] ? "started by hand" : "show time")
                    . ($show && $show['current'] !== '' ? ": {$show['current']}" : "") . ").")
            : ($skippedPlaylist !== null
                ? "Standby: {$skippedPlaylist} isn't selected, so not checking for aircraft."
                : "Standby: no show playing, so not checking for aircraft."));
    }
    if ($checking && $wasChecking !== true) {
        // Close the heads first (this pass), then ask for aircraft on the next
        // pass a second later: asking can take a few seconds, and the heads
        // shouldn't be open while it does.
        $nextFetchAt = $now + 1;
        $firstCheckDone = false;
        $seen = [];   // a new show: its own count
    }
    if (!$checking) {
        $feedError = null;
        $nearby = [];
    }
    $wasChecking = $checking;

    $detecting = $enabled && $role !== 'remote' && $lat !== null && $lon !== null && $checking;
    if (!$detecting) {
        $ignoring = [];   // logged afresh when checking starts again
    }

    // Start over with a fresh fetch whenever what we ask the feed changes.
    $feedKey = $feedTemplate . "|" . $receiverAddress . "|" . $lat . "|" . $lon . "|" . $maxNm;
    if ($feedKey !== $lastFeedKey) {
        $lastFeedKey = $feedKey;
        $receiverUrl = null;     // a new address: look for its data again
        $nextFetchAt = 0;
        $onBackup = false;
        $parked = false;
        $primaryLast = [];
    }

    /* --- feed --- */
    if ($detecting && $now >= $nextFetchAt) {
        $nextFetchAt = $now + $fetchInterval;

        $fetchOneRaw = function (string $template, ?float $nm = null) use ($receiverAddress, &$receiverUrl, $lat, $lon, $feedNm, $lolKey, &$lolUsed, $now, $svcKeys, &$rxStats): array {
            if ($template === AIRDEFENDER_FEED_RECEIVER) {
                $before = $receiverUrl;
                [$got, $err] = airdefender_fetch_receiver($receiverAddress, $receiverUrl);
                $rxStats = $got !== null ? airdefender_feed_stats() : null;
                if ($receiverUrl !== null && $receiverUrl !== $before) {
                    airdefender_log("Receiver found: reading {$receiverUrl}.");
                }
                return [$got, $err, $receiverUrl ?? $receiverAddress];
            }
            $u = airdefender_feed_url($template, $lat, $lon, $nm ?? $feedNm);
            if (airdefender_is_receiver_feed($template)) {
                // A receiver on this FPP: refuse data its decoder stopped writing.
                [$got, $err] = airdefender_fetch_feed($u, AIRDEFENDER_RECEIVER_MAX_AGE_SEC, 4);
                $rxStats = $got !== null ? airdefender_feed_stats() : null;
                return [$got, $err, $u];
            }
            if ($template === AIRDEFENDER_FEED_ADSBLOL && $lolKey === '') {
                $lolUsed = airdefender_lol_count($lolUsed, $now);   // every request counts, answered or not
            }
            // An online service, with its key if it takes one (API keys); one that needs a key isn't asked without it.
            [$got, $err] = airdefender_fetch_service($template, (float) $lat, (float) $lon, $nm ?? $feedNm, $svcKeys, AIRDEFENDER_ONLINE_TIMEOUT_SEC);
            return [$got, $err, $u];
        };
        // Every miss is counted for the summary, and logged as it happens with Detailed feed logging on. A service that
        // refused (HTTP 401/403: it needs an account, or, for airplanes.live, a receiver feeding it) isn't asked again
        // for AIRDEFENDER_REFUSED_SKIP_SEC.
        $fetchOne = function (string $template, ?float $nm = null) use ($fetchOneRaw, &$feedMisses, &$refusedUntil, $debugUntil, $now, $lolKey, &$lolUsed, &$lolOutDay): array {
            if (($refusedUntil[$template] ?? 0) > $now) {
                return [null, 'ADS-B feed refused the request earlier (HTTP 403); not asked again yet', null];
            }
            // adsb.lol without a key: stop at today's 500, so the backup takes over cleanly instead of being refused.
            if ($template === AIRDEFENDER_FEED_ADSBLOL && $lolKey === '' && airdefender_lol_left($lolUsed, $now) === 0) {
                $reset = (airdefender_lol_day($now) + 1) * 86400;
                if ($lolOutDay !== airdefender_lol_day($now)) {
                    $lolOutDay = airdefender_lol_day($now);
                    airdefender_log('adsb.lol: today\'s ' . AIRDEFENDER_LOL_FREE_PER_DAY . ' checks without a key are used up, so it isn\'t asked again until '
                        . date('g:i A', $reset) . '. The backup service is used meanwhile, if Use a backup service is on. A key from adsb.lol raises the limit: Settings, adsb.lol key.');
                }
                $feedMisses[airdefender_feed_label($template)]['daily limit used'] = ($feedMisses[airdefender_feed_label($template)]['daily limit used'] ?? 0) + 1;
                return [null, 'today\'s 500 used (no key); not asked again yet', null];
            }
            $t0 = microtime(true);
            $r = $fetchOneRaw($template, $nm);
            if ($r[0] === null) {
                $label = airdefender_feed_label($template);
                $why = airdefender_feed_reason((string) $r[1]);
                if (preg_match('/HTTP 40[13]\b/', (string) $r[1])) {
                    $refusedUntil[$template] = $now + AIRDEFENDER_REFUSED_SKIP_SEC;
                    airdefender_log("{$label} refused the request ({$why}), so it isn't asked again for "
                        . (int) (AIRDEFENDER_REFUSED_SKIP_SEC / 60) . " minutes"
                        . ($template === AIRDEFENDER_FEED_AIRPLANESLIVE ? ': airplanes.live only answers people who feed it a receiver.' : '.'));
                }
                $feedMisses[$label][$why] = ($feedMisses[$label][$why] ?? 0) + 1;
                if ($debugUntil > $now) {
                    airdefender_log("Detailed feed logging: {$label} missed, {$why} (" . sprintf('%.1f', microtime(true) - $t0) . " s).");
                }
            }
            return $r;
        };
        // The chosen service, asked again at once after a quick miss (not after a timeout, or "too many requests").
        $askPrimary = function (bool $retry) use ($fetchOne, $feedTemplate): array {
            $t0 = microtime(true);
            $r = $fetchOne($feedTemplate);
            if ($r[0] === null && $retry && microtime(true) - $t0 < AIRDEFENDER_PRIMARY_QUICK_SEC
                && strpos((string) $r[1], 'HTTP 429') === false) {
                $r = $fetchOne($feedTemplate);
            }
            return $r;
        };

        $planes = null;
        $errors = [];
        $rxStats = null;
        $feedUsed = $feedTemplate;
        $feedLabel = airdefender_feed_label($feedTemplate);
        $checkStart = microtime(true);
        // The backups in order, until one answers (each missed one goes in $errors).
        $askBackups = function (array $order) use ($fetchOne, &$errors): array {
            foreach ($order as $t) {
                [$got, $err, $u] = $fetchOne($t);
                if ($got !== null) {
                    return [$got, $u, $t];
                }
                $errors[$t] = $err;
            }
            return [null, null, null];
        };
        if (!$parked) {
            // The chosen service first, every check; a miss uses a backup for this check only.
            [$planes, $err, $url] = $askPrimary(true);
            if ($backupTemplates !== []) {
                $primaryLast = array_slice(array_merge($primaryLast, [$planes !== null]), -AIRDEFENDER_PRIMARY_WINDOW);
            }
            if ($planes === null) {
                $errors[$feedTemplate] = $err;
                [$got, $u, $t] = $askBackups($backupTemplates);
                if ($got !== null) {
                    [$planes, $url, $feedUsed] = [$got, $u, $t];
                    $missed = count(array_filter($primaryLast, function ($ok) { return !$ok; }));
                    if ($missed >= AIRDEFENDER_PRIMARY_MISSES) {
                        $parked = true;
                        $parkedOn = $t;
                        $primaryGood = 0;
                        $probeAt = $now + AIRDEFENDER_PRIMARY_PROBE_SEC;
                        $why = airdefender_feed_reason((string) $err);   // the reason, in a few words
                        airdefender_log("{$feedLabel} missed {$missed} of its last " . count($primaryLast) . " checks ({$why}), so Air Defender is using "
                            . airdefender_feed_label($t) . " and asking {$feedLabel} every "
                            . AIRDEFENDER_PRIMARY_PROBE_SEC . " s; it goes back once {$feedLabel} answers "
                            . AIRDEFENDER_PRIMARY_GOOD . " times in a row.");
                    }
                }
            }
        } else {
            // Staying on a backup. Every AIRDEFENDER_PRIMARY_PROBE_SEC, ask the chosen one (once); its answer is used
            // when it gives one, and AIRDEFENDER_PRIMARY_GOOD in a row goes back to it.
            if ($now >= $probeAt) {
                $probeAt = $now + AIRDEFENDER_PRIMARY_PROBE_SEC;
                [$planes, $err, $url] = $askPrimary(false);
                if ($planes !== null) {
                    if (++$primaryGood >= AIRDEFENDER_PRIMARY_GOOD) {
                        $parked = false;
                        $primaryLast = [];
                        airdefender_log("{$feedLabel} answered " . AIRDEFENDER_PRIMARY_GOOD . " times in a row; back to it.");
                    }
                } else {
                    $primaryGood = 0;
                    $errors[$feedTemplate] = $err;
                }
            }
            if ($planes === null) {
                // The one it's staying on first, then the others.
                $order = array_values(array_unique(array_merge(in_array($parkedOn, $backupTemplates, true) ? [$parkedOn] : [],
                    $backupTemplates)));
                [$got, $u, $t] = $askBackups($order);
                if ($got !== null) {
                    [$planes, $url, $feedUsed] = [$got, $u, $t];
                    $parkedOn = $t;
                }
            }
        }
        // Nothing answered: if the chosen service timed out (a quick miss was already asked again), one more try on a
        // fresh connection, if the check has time left: a hang is usually gone a second later.
        if ($planes === null && microtime(true) - $checkStart < AIRDEFENDER_CHECK_BUDGET_SEC
            && strpos((string) ($errors[$feedTemplate] ?? ''), 'timed out') !== false) {
            [$planes, $err, $url] = $fetchOne($feedTemplate);
            if ($planes !== null) {
                $feedUsed = $feedTemplate;
                if ($debugUntil > $now) {
                    airdefender_log("Detailed feed logging: {$feedLabel} answered when asked once more.");
                }
            } else {
                $errors[$feedTemplate] = $err;
            }
        }
        $onBackup = $planes !== null && $feedUsed !== $feedTemplate;

        // The next check: at the pace of the service that answered; with no answer, at least 5 s (not hammering one
        // that's down).
        $fetchInterval = $planes !== null ? airdefender_pace((string) $feedUsed, $svcKeys, $paceOverrides)
            : max(5, airdefender_pace($feedTemplate, $svcKeys, $paceOverrides));
        // adsb.lol without a key answered: slow mode (every 30 s, Predictive tracking on and watching 3 NM out).
        $lolSlow = $planes !== null && airdefender_lol_slow($feedUsed, $lolKey);
        if ($lolSlow) {
            $fetchInterval = max($fetchInterval, AIRDEFENDER_LOL_SLOW_SEC);
        }
        if ($lolSlow !== $lolSlowWas) {
            airdefender_log($lolSlow
                ? 'adsb.lol (no key) in use: checking every ' . AIRDEFENDER_LOL_SLOW_SEC . ' s so its ' . AIRDEFENDER_LOL_FREE_PER_DAY
                    . ' checks a day last the show night, with Predictive tracking on, watching ' . AIRDEFENDER_LOL_SLOW_WATCH_NM
                    . ' NM past your limits, to catch aircraft on their way in.'
                : 'adsb.lol slow mode over: back to checking every ' . $fetchInterval . ' s' . ($predictive ? '.' : ', Predictive tracking back off.'));
            $lolSlowWas = $lolSlow;
        }
        $nextFetchAt = $now + $fetchInterval;

        $firstCheckDone = true;
        if ($planes === null) {
            $feedError = $errors[$feedTemplate] ?? reset($errors);
            if (count($errors) > 1) {
                // Why each one missed, in a few words: the chosen service first, then the backups.
                $why = [];
                foreach (array_merge([$feedTemplate], $backupTemplates) as $t) {
                    if (isset($errors[$t])) {
                        $why[] = airdefender_feed_label($t) . ': ' . airdefender_feed_reason((string) $errors[$t]);
                    }
                }
                $feedError = 'No service answered (' . implode('; ', $why) . ')';
            }
        } else {
            $feedError = null;
        }
        // The receiver's name couldn't be looked up, so it was read at the address it last had (logged once).
        $via = function_exists('airdefender_receiver_via_ip') ? airdefender_receiver_via_ip() : null;
        airdefender_log_once('rx-via', $via !== null ? "Can't look up {$via[0]} (is the router down?): reading the receiver at its last address, {$via[1]}." : null);
        // Your receiver's numbers, when it's the one that answered (a backup service has none).
        $rxIsUsed = $feedUsed === AIRDEFENDER_FEED_RECEIVER || airdefender_is_receiver_feed((string) $feedUsed);
        if ($planes !== null && $rxIsUsed && $rxStats !== null) {
            $rxReport = ['msgRate' => airdefender_rx_rate($rxPrev, $rxStats), 'planes' => $rxStats['planes']];
        } elseif (!$rxIsUsed || $planes === null) {
            $rxReport = null;
            $rxPrev = null;
        }

        if ($feedError === null) {
            if ($feedWasDown) {
                airdefender_log("ADS-B feed answering again.");
                $feedWasDown = false;
            }
            $lastFetchOkAt = $now;
            // Cross-check with online: once a minute (every 10 s while it's missing many), the backup service's
            // planes near you against your receiver's; while it's missing many, the service fills in.
            $xcOn = $role !== 'remote' && $backupTemplates !== [] && airdefender_truthy(airdefender_setting($settings, 'crossCheck', '1'))
                && ($feedUsed === AIRDEFENDER_FEED_RECEIVER || airdefender_is_receiver_feed((string) $feedUsed));
            $key = $xcOn ? $feedUsed . '|' . implode(',', $backupTemplates) . "|{$maxNm}|{$watchNm}|{$maxFt}|{$elevationFt}" : '';
            if ($key !== $xcKey) {
                $xcKey = $key;
                $xc->clear();
                $xcOnline = null;
                if ($xcWasMany) {
                    $xcWasMany = false;
                    airdefender_log('Cross-check with online paused: your receiver isn\'t the source being used right now.');
                }
            }
            if ($xcOn && $xc->due($now)) {
                $got = null;
                foreach ($backupTemplates as $t) {
                    // Out to 25 NM (the cone past your limits), not just the feed's own radius.
                    [$got] = $fetchOne($t, airdefender_xc_ask_nm($feedNm));
                    if ($got !== null) {
                        $xcOnline = [$t, $got, $now];
                        break;
                    }
                }
                if ($got === null) {
                    $xc->skip($now);
                } else {
                    $xc->look($planes, $got, (float) $lat, (float) $lon, $maxNm + $watchNm, $now, (float) $maxFt, (float) $elevationFt);
                    $sum = $xc->summary($now);
                    $label = airdefender_feed_label($xcOnline[0]);
                    if ($xc->missingMany() && !$xcWasMany) {
                        $xcWasMany = true;
                        airdefender_log("Your receiver is missing many planes near you (caught {$sum['caught']} of {$sum['total']}); "
                            . "{$label} is filling in.");
                    } elseif (!$xc->missingMany() && $xcWasMany) {
                        $xcWasMany = false;
                        airdefender_log("Your receiver is catching the planes near you again ({$sum['caught']} of {$sum['total']}); back to it alone.");
                    }
                }
            }
            if ($xcOn && $xc->missingMany() && $xcOnline !== null && $now - $xcOnline[2] <= 3 * AIRDEFENDER_XC_FILL_SEC) {
                $planes = airdefender_xc_merge($planes, $xcOnline[1], (float) $lat, (float) $lon, $feedNm + 1);
            }
            $aircraftCount = count($planes);
            $planes = airdefender_above_show($planes, $elevationFt);
            if ($countGround) {
                $planes = airdefender_count_ground($planes);
            }
            $planes = airdefender_ignore_apply($planes, $elevationFt, $ignoreAreas);
            $ignoring = airdefender_ignore_log_changes($ignoring, $planes, 'airdefender_log');
            if ($predictive || $lolSlow) {
                $planes = airdefender_predict_all($planes, $lat, $lon, $maxNm, $maxFt, $fetchInterval,
                    $lolSlow ? max($predictive ? $watchNm : 0.0, AIRDEFENDER_LOL_SLOW_WATCH_NM) : $watchNm);
            }
            $nearby = airdefender_nearby($lat, $lon, $maxNm, $maxFt, $planes, 40, $predictLines);
            if ($role === 'master') {
                $seen = airdefender_seen_update($seen, $nearby, $now);
                if ($now - $seenPrunedAt >= 600) {
                    $seen = airdefender_seen_prune($seen, $now);
                    $seenPrunedAt = $now;
                }
            }
            airdefender_log_once('feed', null);
            $hit = airdefender_find_trigger($lat, $lon, $maxNm, $maxFt, $planes);
            $insideNow = $hit !== null;
            if ($hit === null && ($predictive || $lolSlow)) {
                $hit = airdefender_find_predicted($lat, $lon, $planes);   // heading in: close early (never opens early)
            }
            if ($tracksOn) {
                $tracks = airdefender_tracks_add($tracks, $planes, $lat, $lon, $maxNm, $maxFt, $now);
            }
            if ($hit !== null) {
                $lastTriggerAt = $now;
                $lastTrigger = $hit;
            }
            // An aircraft inside at the last check that has dropped out of the data (not flown out): keep the heads
            // closed until it would be outside on its last speed and heading. Back in the data, it's handled as usual.
            if ($insideNow) {
                $insidePlane = $hit;
                $lostUntil = 0;
                $lostPlane = null;
            } else {
                if ($insidePlane !== null && airdefender_lost_missing($insidePlane, $planes)) {
                    $exitSec = airdefender_lost_exit_sec($insidePlane, $lat, $lon, $maxNm, $maxFt);
                    $lostPlane = $insidePlane;
                    $lostUntil = $lastTriggerAt + $exitSec;
                    if ($lostUntil > $now) {
                        $landing = airdefender_lost_landing($lostPlane);
                        $onGround = airdefender_lost_on_ground($lostPlane);
                        airdefender_log("Aircraft {$lostPlane['id']} dropped out of the flight data while inside your limits "
                            . "({$lostPlane['distanceNm']} NM, " . ($onGround ? 'on the ground' : round($lostPlane['altFt']) . " ft")
                            . (!$onGround && $landing ? ", coming down " . abs((int) $lostPlane['info']['vs']) . " ft/min" : "")
                            . "): keeping the heads closed " . ($onGround ? "a moment (parked, or out of view)"
                                : "until it would be " . ($landing ? "on the ground (landing)" : "outside"))
                            . ", about " . max(0, $lostUntil - $now) . " s.");
                    }
                } elseif ($lostPlane !== null && !airdefender_lost_missing($lostPlane, $planes)) {
                    $lostUntil = 0;   // back in the data, and outside your limits
                    $lostPlane = null;
                }
                $insidePlane = null;
            }
        } else {
            $feedWasDown = true;
            airdefender_log_once('feed', "{$feedError} ({$url}).");
        }
    }

    /* --- master (remote role only) --- */
    if ($role === 'remote' && $enabled) {
        $manual = trim((string) ($settings['masterAddress'] ?? ''));
        // Look the master up again every 30 s while it is not answering, or at once if the setting changed.
        if ($masterAddress === null || ($manual !== '' && $manual !== $masterAddress)
            || ($manual === '' && $now - $masterLookupAt >= 30 && $now - $masterOkAt > AIRDEFENDER_MASTER_LOST_SEC)) {
            $masterLookupAt = $now;
            [$found, $masterLookupError] = airdefender_find_master($settings);
            if ($found !== null && $found !== $masterAddress) {
                $masterAddress = $found;
                airdefender_log("Remote mode: using master at {$masterAddress}" . ($manual === '' ? " (found automatically)." : "."));
            }
        }

        if ($masterAddress !== null) {
            $masterPassword = airdefender_master_password();
            [$answer, $masterError] = airdefender_poll_master($masterAddress, $masterPassword);
            if ($answer !== null) {
                $master = $answer;
                $masterOkAt = $now;
            }
        } else {
            $masterError = $masterLookupError;
        }
    } elseif ($role !== 'remote') {
        $masterAddress = null;
        $master = null;
        $masterOkAt = 0;
        $masterError = null;
    }
    $masterLost = $role === 'remote' && (
        $masterOkAt === 0 ? $now - $startedAt >= AIRDEFENDER_MASTER_LOST_SEC : $now - $masterOkAt > AIRDEFENDER_MASTER_LOST_SEC
    );
    $masterName = $masterAddress ?? 'Player';

    // The flight data summary: what missed in the last AIRDEFENDER_FEED_SUMMARY_SEC, and why, only if anything did.
    if ($now >= $feedSummaryAt) {
        if ($feedMisses !== [] || $feedDownCloses > 0) {
            $parts = [];
            foreach ($feedMisses as $label => $whys) {
                arsort($whys);
                $bits = [];
                foreach ($whys as $why => $n) {
                    $bits[] = "{$n} {$why}";
                }
                $parts[] = "{$label} missed " . array_sum($whys) . ' (' . implode(', ', $bits) . ')';
            }
            if ($feedDownCloses > 0) {
                $parts[] = "the heads closed {$feedDownCloses} time" . ($feedDownCloses === 1 ? '' : 's')
                    . " because no service answered";
            }
            airdefender_log('Flight data, last ' . (int) round(AIRDEFENDER_FEED_SUMMARY_SEC / 60) . ' min: ' . implode('; ', $parts) . '.');
        }
        $feedMisses = [];
        $feedDownCloses = 0;
        $feedSummaryAt = $now + AIRDEFENDER_FEED_SUMMARY_SEC;
    }

    /* --- decide --- */
    $wasSafe = $safe;
    $lostNow = $role !== 'remote' && $lostPlane !== null && $lostUntil > $now;
    $holdFrom = max($lastTriggerAt, $role !== 'remote' ? $lostUntil : 0);   // the usual hold starts once it would be out
    $planeNow = $lastTriggerAt > 0 && $lastTriggerAt >= ($lastFetchOkAt ?? 0) && $feedError === null
        && $now - $lastTriggerAt <= $fetchInterval + 2;

    if ($emergency !== null) {
        // Emergency close beats everything, even the plugin being switched off.
        $safe = true;
        $reason = 'emergency';
        $event = 'Emergency close: all heads closed until Open heads is pressed';
    } elseif ($test['active']) {
        $safe = true;
        $reason = 'test';
        $event = "Test running: safety on";
    } elseif (!$enabled) {
        $safe = false;
        $reason = 'disabled';
        $event = 'Plugin disabled';
    } elseif ($role === 'remote' && $masterLost) {
        $safe = true;
        $reason = 'master-lost';
        $event = "Lost the Player ({$masterName}): " . ($masterError ?? 'no answer') . ". Heads closed until it is back";
    } elseif ($role === 'remote' && $masterOkAt === 0) {
        $safe = $wasSafe;
        $reason = 'master-connecting';
        $event = "Connecting to the Player ({$masterName})...";
    } elseif ($role === 'remote') {
        $safe = !empty($master['safe']);
        $reason = $safe ? 'master' : 'clear';
        $event = (!empty($master['testActive']) ? "Player test: " : "Player ({$masterName}): ") . ($master['event'] ?? '');
    } elseif ($lat === null || $lon === null) {
        $safe = false;
        $reason = 'no-location';
        $event = "No show location: set it in FPP's settings, or turn off Use FPP's location in Air Defender's settings and enter one";
    } elseif (!$checking) {
        $safe = false;
        $reason = 'standby';
        $event = $skippedPlaylist !== null ? "Standby: {$skippedPlaylist} isn't selected"
            : ($checkWhen === 'playing' ? 'Standby: waiting for a selected playlist' : 'Standby: waiting for a scheduled show');
    } elseif ($planeNow) {
        $safe = true;
        $reason = 'aircraft';
        $where = "{$lastTrigger['distanceNm']} NM, "
            . (!empty($lastTrigger['ground']) ? "on the ground" : round($lastTrigger['altFt']) . " ft" . ($elevationFt ? " above the show" : ""));
        $event = isset($lastTrigger['pred'])
            ? "Aircraft {$lastTrigger['id']} heading in (Predictive tracking): {$where}, "
                . ($lastTrigger['pred']['s'] > 0 ? "inside in about {$lastTrigger['pred']['s']} s" : "inside about now")
            : "Aircraft {$lastTrigger['id']} at {$where}";
    } elseif ($feedError !== null && $lastTriggerAt > 0 && $lastTriggerAt >= ($lastFetchOkAt ?? 0)) {
        // The feed's last good answer had a plane in range and it has said
        // nothing since, so the plane may still be there. Decided from the
        // feed alone, so a test starting or ending meanwhile changes nothing.
        $safe = true;
        $reason = 'feed-hold';
        $event = "Feed down while an aircraft was near: staying safe until it answers ({$feedError})";
    } elseif ($feedError !== null && $feedDownSafe && $now - ($lastFetchOkAt ?? 0) >= AIRDEFENDER_FEED_DOWN_GRACE_SEC) {
        // "Close Heads If Feed Is Down" is on: no data, so assume the worst.
        $safe = true;
        $reason = 'feed-down';
        $event = "ADS-B feed is down and Close Heads If Feed Is Down is on, so heads stay closed until it answers";
        if (!$wasSafe) {
            $feedDownCloses++;
        }
    } elseif ($detecting && !$firstCheckDone) {
        // Checking has just started: a show started by hand gets no 2 minutes
        // of checking beforehand, so the heads wait for the first answer
        // (seconds) rather than opening into a sky nobody has looked at.
        $safe = true;
        $reason = 'first-check';
        $event = "Checking the sky before the heads open";
    } elseif ($lostNow) {
        $safe = true;
        $reason = 'hold';
        $event = "Aircraft {$lostPlane['id']} dropped out of the flight data inside your limits: holding until it would be "
            . (airdefender_lost_on_ground($lostPlane) ? "clear (it was on the ground)"
                : (airdefender_lost_landing($lostPlane) ? "on the ground (landing)" : "outside"));
    } elseif ($lastTriggerAt > 0 && $now - $holdFrom < $clearDelay) {
        $safe = true;
        $reason = 'hold';
        $event = "Aircraft {$lastTrigger['id']} has left: holding safe";
    } else {
        $safe = false;
        $reason = $feedError !== null ? 'feed-error' : 'clear';
        $event = $feedError !== null
            ? "ADS-B feed problem: {$feedError}"
            : "Clear: no aircraft within {$maxNm} NM below {$maxFt} ft";
    }

    // Closed counts once per plane per spell of the heads being closed (a plane already there at the first check
    // counts; a second plane coming in during the hold counts for itself).
    if (!$safe) {
        $seenClosedBy = [];
    } elseif ($role === 'master' && $reason === 'aircraft' && $lastTrigger !== null
              && !isset($seenClosedBy[$k = airdefender_seen_key($lastTrigger)])) {
        $seenClosedBy[$k] = true;
        $seen = airdefender_seen_closed($seen, $lastTrigger, $now);
    }
    if ($predictive && $role !== 'remote') {
        $predictStats = airdefender_predict_stats($predictStats, $wasSafe, $safe, $reason, $lastTrigger, $insideNow, $now);
    }

    if ($role === 'remote' && $enabled && !$test['active']) {
        airdefender_log_once('master', $masterLost ? $event : ($masterOkAt ? "Connected to the Player at {$masterName}." : null));
    } elseif ($role !== 'remote') {
        airdefender_log_once('master', null);
    }

    // The all clear for aircraft (whatever else, like a test or Emergency close, is holding the heads): no aircraft
    // inside, the feed not holding for one, and the hold run out. Then the radar's tracks go.
    $aircraftHolding = $detecting && $lastTriggerAt > 0 && ($planeNow
        || ($feedError !== null && $lastTriggerAt >= ($lastFetchOkAt ?? 0)) || $lostNow || $now - $holdFrom < $clearDelay);
    if (!$aircraftHolding || !$tracksOn) {
        $tracks = [];
        $trackKey = '';
    } elseif ($lastTrigger) {
        // Only the aircraft holding the heads closed keeps a track. It stays that aircraft's while it is inside (two
        // inside at once taking turns as nearest don't wipe it); once it has left and another is holding the heads,
        // the old track is cleared and the new one starts.
        $triggerKey = airdefender_track_key($lastTrigger);
        $stillIn = $trackKey !== '' && ($tracks[$trackKey]['at'] ?? -1) === $lastFetchOkAt;
        if ($trackKey === '' || (!$stillIn && $triggerKey !== $trackKey && ($tracks[$triggerKey]['at'] ?? -1) === $lastFetchOkAt)) {
            $trackKey = $triggerKey;
        }
        $tracks = array_intersect_key($tracks, [$trackKey => 1]);
    }

    /* --- act --- */
    $outputsOk = $outputs->apply($safe, $heads, AirDefenderOutputs::fppdRunId());
    airdefender_log_once('outputs', $outputsOk ? null : "Could not set the shutter overlays: {$outputs->lastError}");

    if ($safe && !$wasSafe) {
        $safeSince = $now;
    } elseif (!$safe) {
        $safeSince = null;
    }
    // The short hold until the first check answers isn't a safety event: it
    // happens at every start, and the log's count of times the heads closed is
    // for aircraft and tests. Logged as a plain line; a real reason that
    // follows it while the heads are still closed is logged as SAFETY ON.
    if ($safe && $reason === 'first-check') {
        if (!$wasSafe) {
            airdefender_log("Holding the shutters closed until the first check answers.");
        }
    } elseif ($safe && !$safetyLogged) {
        $safetyLogged = true;
        $what = $reason === 'test' ? "test started" : $event;
        $list = [];
        foreach (array_keys($heads) as $ch) {
            $list[] = $headNames[$ch];
        }
        airdefender_event("SAFETY ON ({$what}). Closing " . count($heads) . " head(s): "
            . ($list ? implode(', ', $list) : 'none configured'));
    } elseif (!$safe && $safetyLogged) {
        $safetyLogged = false;
        airdefender_event("SAFETY OFF. Heads released back to the sequence.");
    }
    if ($safe && !$heads) {
        airdefender_log_once('heads', "Safety mode is on but no moving heads are enabled in settings, so nothing is being closed.");
    } else {
        airdefender_log_once('heads', null);
    }

    /* --- report --- */
    // Written only when it changes (plus a heartbeat), not every second, to
    // spare the SD card. Countdowns go in as the time they end, so they don't
    // change it every second; readers work out what is left.
    $report = [
        'safetyMode' => $safe,
        'reason' => $reason,
        'testActive' => $test['active'],
        'emergency' => $emergency,
        'testUntil' => $test['active'] ? $test['endsAt'] : null,
        'lastEvent' => $event,
        'holdUntil' => $reason === 'hold' ? ($lostNow ? $lostUntil : $holdFrom + $clearDelay)
            : ($reason === 'master' && !empty($master['holdUntil']) ? (int) $master['holdUntil'] : null),
        'lastAircraft' => $lastTrigger ? [
            'flight' => $lastTrigger['id'],
            'distanceNm' => $lastTrigger['distanceNm'],
            'altitudeFt' => round($lastTrigger['altFt']),
            'seenAt' => date('c', $lastTriggerAt),
            'predicted' => isset($lastTrigger['pred']),
            'lost' => $lostNow,
        ] : null,
        'aircraftCount' => $aircraftCount,
        'feedUsed' => $feedUsed ? airdefender_feed_label($feedUsed) : null,
        // Your receiver, while it's the one answering: messages a second and aircraft it's tracking (null otherwise).
        'rx' => $role === 'master' && $detecting ? $rxReport : null,
        'feedOnBackup' => $onBackup,
        'lolUsed' => $lolUsed,
        'lolSlow' => $lolSlow,
        // adsb.lol without a key: checks left today (null when it isn't in use or has a key).
        'lolLeft' => $lolKey === '' && ($feedTemplate === AIRDEFENDER_FEED_ADSBLOL || in_array(AIRDEFENDER_FEED_ADSBLOL, $backupTemplates, true))
            ? airdefender_lol_left($lolUsed, $now) : null,
        // Cross-check with online: null when it isn't running (not your own receiver, or no backup, or turned off).
        'xcheck' => $xcKey === '' || ($xcSum = $xc->summary($now)) === null ? null
            : $xcSum + ['service' => $xcOnline !== null ? airdefender_feed_label($xcOnline[0]) : null, 'filling' => $xcWasMany],
        'feedDebugUntil' => $debugOn ? $debugUntil : 0,
        'feedChosen' => airdefender_feed_label($feedTemplate),
        'nearby' => $role === 'master' && $detecting ? airdefender_seen_report($seen, $nearby) : [],
        'tracks' => $role === 'master' && $detecting && $tracks && $lat !== null ? airdefender_tracks_report($tracks, $lat, $lon) : [],
        // Tonight's Predictive tracking count (null: it's off, or this is a Remote): the dashboard's box.
        'predictStats' => $predictive && $role !== 'remote' ? airdefender_predict_stats_report($predictStats) : null,
        // Ignore areas: on or off, and the aircraft being ignored now (the dashboard says so; never silent).
        'ignoreAreas' => ['on' => $ignoreAreas !== [], 'count' => count($ignoreAreas),
            'ignoring' => $role === 'master' && $detecting ? array_map(function ($id, $area) { return ['id' => (string) $id, 'area' => $area]; },
                array_keys($ignoring), array_values($ignoring)) : []],
        'limits' => ['nm' => $maxNm, 'ft' => $maxFt, 'holdSec' => $clearDelay, 'elevationFt' => $elevationFt],
        'fetchInterval' => $fetchInterval,
        'safeSince' => $safeSince ? date('c', $safeSince) : null,
        'enabled' => $enabled,
        'checking' => $checking,
        'checkWhen' => $checkWhen,
        'overrideUntil' => $overrideUntil,
        // The next show Air Defender will check for: only one of its playlists counts.
        'nextShow' => $show && $show['nextStart'] && airdefender_playlist_selected($show['nextName'], $onlyPlaylists)
            ? ['name' => $show['nextName'], 'start' => $show['nextStart']] : null,
        'skippedPlaylist' => $skippedPlaylist,
        'playlistFilter' => $onlyPlaylists !== [],
        'lastFetchOk' => $lastFetchOkAt ? date('c', $lastFetchOkAt) : null,
        'feedError' => $feedError,
        'location' => $lat !== null ? ['lat' => $lat, 'lon' => $lon] : null,
        'role' => $role,
        'master' => $role === 'remote' ? [
            'address' => $masterAddress,
            'connected' => !$masterLost && $masterOkAt > 0,
            'lastOk' => $masterOkAt ? date('c', $masterOkAt) : null,
            'error' => $masterError,
        ] : null,
        'headsConfigured' => count($heads),
        'heads' => array_map(function ($h) {
            return ['name' => $h['label'], 'model' => $h['model'], 'channel' => $h['channel'], 'status' => $h['status'], 'problem' => $h['message']];
        }, array_filter($resolved, function ($h) { return $h['enabled']; })),
        'lastKnownChannels' => $lastKnown,
        'appliedChannels' => $outputs->applied(),
        'appliedFppdRun' => $outputs->appliedRun(),
        'outputError' => $outputsOk ? null : $outputs->lastError,
        'pid' => getmypid(),
    ];
    // The times of the last good answers change with every answer, so they
    // don't count as a change: the heartbeat brings them up to date. Aircraft
    // moving about (the radar, the tracks, the wording) is written at most every
    // few seconds, however quick the check: anything else (heads closing or
    // opening, a test, an error) at once.
    $keyed = $report;
    unset($keyed['lastFetchOk'], $keyed['master']['lastOk']);
    $reportKey = json_encode($keyed);
    $moving = ['nearby' => 1, 'tracks' => 1, 'aircraftCount' => 1, 'lastAircraft' => 1, 'lastEvent' => 1];
    $mainKey = json_encode(array_diff_key($keyed, $moving)) . ($keyed['lastAircraft']['flight'] ?? '');
    airdefender_write_heads([
        'lastKnownChannels' => $lastKnown,
        'appliedChannels' => $outputs->applied(),
        'appliedFppdRun' => $outputs->appliedRun(),
    ]);
    if ($mainKey !== $lastMainKey
        || ($reportKey !== $lastReportKey && $now - $lastReportAt >= airdefender_state_moving_gap())
        || $now - $lastReportAt >= AIRDEFENDER_STATE_HEARTBEAT_SEC) {
        $report['lastUpdated'] = date('c', $now);
        airdefender_write_state($report);
        $lastReportKey = $reportKey;
        $lastMainKey = $mainKey;
        $lastReportAt = $now;
    }

    sleep(1);
}
