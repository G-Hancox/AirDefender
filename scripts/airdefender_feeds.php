<?php
/*
 * Air Defender - Copyright (C) 2026 G Hancox. Created by G Hancox, built with Claude.
 * Licensed under the GNU GPL v2; see LICENSE.
 *
 * The flight-data services Air Defender can ask. The show's location is only
 * ever sent to one of these (the ones the privacy block names): a saved
 * setting that isn't on the list is not used.
 *
 * adsb.fi is the default because it publishes its limit (1 request a second,
 * far above what Air Defender needs). adsb.lol allows 500 requests a day per
 * address without a key (published December 2026): about 1 h 20 min of show checking every 10 s. Air Defender
 * counts them and hands over to the backup before they run out (airdefender_lol_*). A key from adsb.lol (free;
 * 7,200 a day for people who feed it) goes in adsb.lol key and isn't counted. Since August 2026 airplanes.live only answers
 * people who feed it a receiver (others get HTTP 403), so it's offered for
 * feeders and is never an automatic backup. adsb.fi and adsb.lol back each
 * other up (airdefender_feed_backups).
 */

require_once(__DIR__ . '/airdefender_adsb.php');   // airdefender_fetch_feed, airdefender_http

const AIRDEFENDER_FEED_ADSBFI = "https://opendata.adsb.fi/api/v3/lat/{lat}/lon/{lon}/dist/{radius}";
const AIRDEFENDER_FEED_ADSBLOL = "https://api.adsb.lol/v2/point/{lat}/{lon}/{radius}";
const AIRDEFENDER_FEED_AIRPLANESLIVE = "https://api.airplanes.live/v2/point/{lat}/{lon}/{radius}";
// FlyItalyADSB: worldwide, a free key by email (30 a minute, 300,000 a month); radius in km.
const AIRDEFENDER_FEED_FLYITALY = "https://api.flyitalyadsb.com/v2/lat/{lat}/lon/{lon}/dist/{km}";
// OpenSky Network: a free account's API client (4,000 credits a day; a small area costs 1); a box, not a circle.
const AIRDEFENDER_FEED_OPENSKY = "https://opensky-network.org/api/states/all?lamin={lamin}&lomin={lomin}&lamax={lamax}&lomax={lomax}";
const AIRDEFENDER_OPENSKY_TOKEN_URL = "https://auth.opensky-network.org/auth/realms/opensky-network/protocol/openid-connect/token";
const AIRDEFENDER_DEFAULT_FEED = AIRDEFENDER_FEED_ADSBFI;
// A receiver of your own on the home network, at the address saved as
// receiverAddress (see airdefender_receiver.php).
const AIRDEFENDER_FEED_RECEIVER = 'receiver';

const AIRDEFENDER_LOL_FREE_PER_DAY = 500;   // adsb.lol, without a key, per address per day

/* The adsb.lol key as saved, cleaned: only the characters a key uses (it goes in a request header). */
function airdefender_lol_key(string $raw): string
{
    return substr(preg_replace('/[^A-Za-z0-9._~+\/=-]/', '', $raw), 0, 200);
}

/* adsb.lol's day: a fixed 24-hour window counted from 1970 (UTC midnight), not your local midnight. */
function airdefender_lol_day(int $now): int
{
    return intdiv($now, 86400);
}

/* Checks left today without a key, from the count kept as ['day' => ..., 'n' => ...]. */
function airdefender_lol_left(array $used, int $now): int
{
    $n = ($used['day'] ?? null) === airdefender_lol_day($now) ? (int) ($used['n'] ?? 0) : 0;
    return max(0, AIRDEFENDER_LOL_FREE_PER_DAY - $n);
}

/*
 * Slow mode: adsb.lol without a key, as the service or as the backup standing in. So its 500 checks last a show night
 * (500 x 30 s is over 4 hours), it's asked every 30 s, with Predictive tracking on (only while this lasts) and
 * watching 3 NM past the limits, so an aircraft is caught on its way in between the longer gaps.
 */
const AIRDEFENDER_LOL_SLOW_SEC = 30;
const AIRDEFENDER_LOL_SLOW_WATCH_NM = 3.0;

function airdefender_lol_slow(?string $using, string $key): bool
{
    return $using === AIRDEFENDER_FEED_ADSBLOL && $key === '';
}

/* Count one request to adsb.lol made without a key. */
function airdefender_lol_count(array $used, int $now): array
{
    $day = airdefender_lol_day($now);
    return ['day' => $day, 'n' => (($used['day'] ?? null) === $day ? (int) ($used['n'] ?? 0) : 0) + 1];
}

// "Receiver on this FPP" (tar1090 / dump1090-fa on the FPP itself) was taken out (1.24): one saved still works, as
// Your receiver on your network reading that address (airdefender_effective_feed, airdefender_receiver_address).
const AIRDEFENDER_FEED_LEGACY_LOCAL = ['http://localhost/tar1090/data/aircraft.json', 'http://localhost:8080/data/aircraft.json'];

/* The receiver address to read: the one typed in Settings, or a saved Receiver on this FPP's own address. */
function airdefender_receiver_address(string $savedFeed, string $address): string
{
    $address = trim($address);
    return $address === '' && in_array(trim($savedFeed), AIRDEFENDER_FEED_LEGACY_LOCAL, true) ? trim($savedFeed) : $address;
}

/*
 * How often each service is asked (Check every): its own pace, unless you set one for it. Your receiver: every second
 * (no limit). adsb.fi: 10 s (it allows 1 a second, but has had shaky moments). airplanes.live, FlyItalyADSB, and
 * adsb.lol with a key: 5 s. OpenSky: 8 s (4,000 a day is about 9 hours). adsb.lol without a key: 30 s (slow mode).
 * A pace you set is kept between the service's fastest (1 s for a receiver, 5 s online, 30 s for adsb.lol without a
 * key) and 15 s, so a fast aircraft can't get too close between looks.
 */
function airdefender_pace_default(string $template, array $keys): int
{
    if ($template === AIRDEFENDER_FEED_RECEIVER || in_array($template, AIRDEFENDER_FEED_LEGACY_LOCAL, true)) {
        return 1;
    }
    switch ($template) {
        case AIRDEFENDER_FEED_ADSBFI: return 10;
        case AIRDEFENDER_FEED_ADSBLOL: return ($keys['lol'] ?? '') !== '' ? 5 : 30;
        case AIRDEFENDER_FEED_OPENSKY: return 8;
        case AIRDEFENDER_FEED_AIRPLANESLIVE:
        case AIRDEFENDER_FEED_FLYITALY: return 5;
    }
    return 10;
}

/* [fastest, slowest] a pace can be set to for a service. */
function airdefender_pace_range(string $template, array $keys): array
{
    if ($template === AIRDEFENDER_FEED_RECEIVER || in_array($template, AIRDEFENDER_FEED_LEGACY_LOCAL, true)) {
        return [1, 15];
    }
    if ($template === AIRDEFENDER_FEED_ADSBLOL && ($keys['lol'] ?? '') === '') {
        return [30, 30];   // slow mode: its 500 a day have to last the night
    }
    return [5, 15];
}

/* The pace set for each service. Settings saves them as "service:seconds,..." with each service's address
   URL-encoded (no quotes or = in FPP's settings file). A Check every saved before 1.24 counts as your main service's. */
function airdefender_pace_overrides(array $settings, string $main): array
{
    if (array_key_exists('paceOverrides', $settings)) {
        $o = [];
        foreach (explode(',', (string) $settings['paceOverrides']) as $part) {
            $at = strrpos($part, ':');
            if ($at !== false && is_numeric(substr($part, $at + 1))) {
                $o[rawurldecode(substr($part, 0, $at))] = (int) substr($part, $at + 1);
            }
        }
        return $o;
    }
    return isset($settings['fetchInterval']) && is_numeric($settings['fetchInterval']) ? [$main => (int) $settings['fetchInterval']] : [];
}

/* How often to ask $template: the pace set for it (kept in its range), or its own. */
function airdefender_pace(string $template, array $keys, array $overrides): int
{
    [$lo, $hi] = airdefender_pace_range($template, $keys);
    $o = $overrides[$template] ?? null;
    return is_numeric($o) ? min($hi, max($lo, (int) $o)) : min($hi, max($lo, airdefender_pace_default($template, $keys)));
}

/* URL template => label, as offered in Settings. */
function airdefender_feed_options(): array
{
    return [
        AIRDEFENDER_FEED_ADSBFI => 'adsb.fi (default)',
        AIRDEFENDER_FEED_ADSBLOL => 'adsb.lol (500 a day)',
        AIRDEFENDER_FEED_AIRPLANESLIVE => 'airplanes.live (feeders only)',
        AIRDEFENDER_FEED_FLYITALY => 'FlyItalyADSB (free key)',
        AIRDEFENDER_FEED_OPENSKY => 'OpenSky (free account)',
        AIRDEFENDER_FEED_RECEIVER => 'Your receiver on your network',
    ];
}

/*
 * The feed to use for a saved setting: [url, note]. One that isn't on the
 * list (typed into the config file by hand, say) is not used: the default
 * service is, with a note saying so. Otherwise note is null.
 */
function airdefender_effective_feed(?string $saved): array
{
    $saved = trim((string) $saved);
    if ($saved === '') {
        return [AIRDEFENDER_DEFAULT_FEED, null];
    }
    if (in_array($saved, AIRDEFENDER_FEED_LEGACY_LOCAL, true)) {
        return [AIRDEFENDER_FEED_RECEIVER, null];   // Receiver on this FPP (taken out): read as your receiver
    }
    if (!array_key_exists($saved, airdefender_feed_options())) {
        return [AIRDEFENDER_DEFAULT_FEED,
            "The saved flight data service isn't one Air Defender offers, so it is using adsb.fi. Pick a service in Settings."];
    }
    return [$saved, null];
}

/*
 * The address to ask a service for the aircraft around the show. It gets the
 * location to 2 decimal places (about 1 km), with the radius widened by 1 NM
 * to make up for it, so it returns the same aircraft without learning which
 * house is the show's. Air Defender works out each aircraft's distance from
 * the exact location itself.
 */
/*
 * How far round the show to ask an online service for aircraft (airdefender_feed_url adds 1 NM). Only the radar uses
 * anything past the limit: Round shows just past it, so the limit (the lighter request); Fill the card shows out to the
 * card's corners, so 2.5 times the limit. Closing the heads only ever looks at the limits. A receiver sends all it
 * hears anyway.
 */
function airdefender_feed_radius_nm(float $limitNm, string $radarShape, float $watchNm = 0.0): float
{
    $nm = $radarShape === 'card' ? $limitNm * 2.5 : $limitNm;
    // Predictive tracking watches out to $watchNm past the limit (0 when it's off).
    return max($nm, $limitNm + $watchNm);
}

function airdefender_feed_url(string $template, float $lat, float $lon, float $nm): string
{
    $lat = round($lat, 2);
    $lon = round($lon, 2);
    $r = max(1, (int) ceil($nm)) + 1;   // NM
    // OpenSky asks for a box: the circle's, from the rounded location (degrees of latitude are 60 NM).
    $dLat = $r / 60.0;
    $dLon = $r / (60.0 * max(0.05, cos(deg2rad($lat))));
    return str_replace(
        ['{lat}', '{lon}', '{radius}', '{km}', '{lamin}', '{lamax}', '{lomin}', '{lomax}'],
        [sprintf('%.2f', $lat), sprintf('%.2f', $lon), $r, (int) ceil($r * 1.852),
         sprintf('%.3f', $lat - $dLat), sprintf('%.3f', $lat + $dLat), sprintf('%.3f', $lon - $dLon), sprintf('%.3f', $lon + $dLon)],
        $template
    );
}

/*
 * API keys (Settings, Flight data: API keys, ticked): each goes only to its own service. Unticked, none is used.
 * ['lol' => adsb.lol key, 'fia' => FlyItalyADSB key, 'osId' / 'osSecret' => OpenSky API client].
 */
function airdefender_service_keys(array $settings): array
{
    $on = in_array(strtolower(trim((string) ($settings['apiKeys'] ?? '0'))), ['1', 'true', 'yes', 'on'], true);
    $k = function ($name) use ($settings, $on) { return $on ? airdefender_lol_key((string) ($settings[$name] ?? '')) : ''; };
    return ['lol' => $k('adsbLolKey'), 'fia' => $k('flyItalyKey'), 'osId' => $k('openSkyClientId'), 'osSecret' => $k('openSkyClientSecret')];
}

/* A service that can't be asked without a key it hasn't got: why, or null. */
function airdefender_service_key_missing(string $template, array $keys): ?string
{
    if ($template === AIRDEFENDER_FEED_FLYITALY && ($keys['fia'] ?? '') === '') {
        return 'needs its free key (Settings, Flight data, API keys)';
    }
    if ($template === AIRDEFENDER_FEED_OPENSKY && (($keys['osId'] ?? '') === '' || ($keys['osSecret'] ?? '') === '')) {
        return 'needs your account\'s API client (Settings, Flight data, API keys)';
    }
    return null;
}

/*
 * OpenSky's sign-in: a token for the API client, good for about 30 minutes, kept in memory (in this process only) and
 * asked again a minute before it runs out. [token, null] or [null, why].
 */
function airdefender_opensky_token(string $id, string $secret): array
{
    static $cache = [];
    static $failed = [];   // a sign-in that failed: not tried again for a while (5 minutes if refused, 1 if no answer)
    $k = $id . "\n" . $secret;
    if (isset($cache[$k]) && $cache[$k][1] > time() + 60) {
        return [$cache[$k][0], null];
    }
    if (isset($failed[$k]) && $failed[$k][0] > time()) {
        return [null, $failed[$k][1]];
    }
    [$status, $body, $why] = airdefender_http(AIRDEFENDER_OPENSKY_TOKEN_URL, [
        'method' => 'POST',
        'timeout' => 4,
        'header' => "Content-Type: application/x-www-form-urlencoded\r\nUser-Agent: FPP-AirDefender\r\n",
        'content' => http_build_query(['grant_type' => 'client_credentials', 'client_id' => $id, 'client_secret' => $secret]),
    ]);
    $json = is_string($body) ? json_decode($body, true) : null;
    if ($status !== 200 || !is_array($json) || !is_string($json['access_token'] ?? null)) {
        $refused = $status === 400 || $status === 401;
        $why = $refused ? 'OpenSky didn\'t accept the API client (check its client ID and secret)'
            : 'OpenSky sign-in didn\'t answer (' . ($why ?? "HTTP {$status}") . ')';
        $failed = [$k => [time() + ($refused ? 300 : 60), $why]];
        return [null, $why];
    }
    $cache = [$k => [$json['access_token'], time() + (int) ($json['expires_in'] ?? 1800)]];
    return [$json['access_token'], null];
}

/* The request headers a service needs for its key: [headers, null] or [null, why]. adsb.lol's count is the loop's. */
function airdefender_service_headers(string $template, array $keys): array
{
    if ($template === AIRDEFENDER_FEED_ADSBLOL && ($keys['lol'] ?? '') !== '') {
        return ["x-api-key: {$keys['lol']}\r\n", null];
    }
    if ($template === AIRDEFENDER_FEED_FLYITALY) {
        return ["X-Api-Key: {$keys['fia']}\r\n", null];
    }
    if ($template === AIRDEFENDER_FEED_OPENSKY) {
        [$token, $why] = airdefender_opensky_token((string) $keys['osId'], (string) $keys['osSecret']);
        return $token === null ? [null, $why] : ["Authorization: Bearer {$token}\r\n", null];
    }
    return ['', null];
}

/*
 * Ask an online service once: [planes, null] or [null, why]. Checks its key first (no request without it).
 */
function airdefender_fetch_service(string $template, float $lat, float $lon, float $nm, array $keys, int $timeout): array
{
    $missing = airdefender_service_key_missing($template, $keys);
    if ($missing !== null) {
        return [null, $missing];
    }
    [$headers, $why] = airdefender_service_headers($template, $keys);
    if ($headers === null) {
        return [null, $why];
    }
    return airdefender_fetch_feed(airdefender_feed_url($template, $lat, $lon, $nm), 0, $timeout, $headers);
}

/*
 * The online services to fall back on, in order, when $template does not
 * answer: adsb.fi and adsb.lol back each other up; airplanes.live or a receiver
 * of your own falls back on adsb.fi, then adsb.lol. Only used with Use a backup service ticked (off by
 * default), so a show with a receiver that leaves it off never has its
 * location sent to an online service.
 */
function airdefender_feed_backups(string $template, array $chosen = []): array
{
    if (!array_key_exists($template, airdefender_feed_options())) {
        return [];
    }
    // First / Second backup picked in Settings (Automatic: the order below). Not the service itself, nor twice.
    // Automatic unless a first backup is picked (the second alone means nothing).
    if (!in_array($chosen[0] ?? 'auto', ['', 'auto'], true)) {
        $chosen = array_values(array_filter($chosen, function ($t) { return $t !== '' && $t !== 'auto'; }));
        $out = [];
        foreach ($chosen as $t) {
            if ($t !== $template && array_key_exists($t, airdefender_feed_options()) && !in_array($t, $out, true)
                && $t !== AIRDEFENDER_FEED_RECEIVER && strpos($t, '//localhost') === false) {
                $out[] = $t;
            }
        }
        return $out;
    }
    // airplanes.live answers feeders only, so it's never a backup: adsb.fi and adsb.lol back each other up, and
    // airplanes.live or your own receiver fall back on adsb.fi, then adsb.lol.
    if ($template === AIRDEFENDER_FEED_ADSBFI) {
        return [AIRDEFENDER_FEED_ADSBLOL];
    }
    if ($template === AIRDEFENDER_FEED_ADSBLOL) {
        return [AIRDEFENDER_FEED_ADSBFI];
    }
    return [AIRDEFENDER_FEED_ADSBFI, AIRDEFENDER_FEED_ADSBLOL];
}

/* A short name for a feed address: the service's name, or its host. */
function airdefender_feed_label(string $template): string
{
    $options = airdefender_feed_options();
    if (isset($options[$template])) {
        return preg_replace('/ \([^)]*\)$/', '', $options[$template]);   // without "(default)", "(feeders only)"...
    }
    return parse_url($template, PHP_URL_HOST) ?: 'custom feed';
}
