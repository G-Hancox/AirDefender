<?php
/*
 * Air Defender - Copyright (C) 2026 G Hancox. Created by G Hancox, built with Claude.
 * Licensed under the GNU GPL v2; see LICENSE.
 *
 * AirDefender dashboard endpoint.
 *
 * Called as plugin.php?plugin=AirDefender&page=www/test_api.php&nopage=1
 * (nopage=1 stops FPP wrapping the response in its page header and menu).
 *
 *   GET [view=detailed]                  -> test status, live status, Last Event
 *                                           (view=detailed adds nearby aircraft)
 *   POST action=start&duration=<seconds> -> start a test
 *   POST action=stop                     -> end a test early
 *   POST action=clear_log&expect=<log file name> -> empty the Air Defender log; refused
 *                                           unless expect names the real log file
 *   POST action=override&minutes=<n>     -> check for aircraft now, for n minutes
 *   POST action=override_off             -> end that early
 *   POST action=rx_reset                 -> Receiver health starts learning again
 *   POST action=elevation&lat=&lon=        -> ground elevation there, in feet (Settings'
 *                                           Look it up), from api.open-meteo.com
 *   POST action=feed_test&url=&lat=&lon=&nm=&ft=&elev=&receiver=&ground=1|0
 *                                        -> ask a flight-data service once (Settings'
 *                                           Test connection); only offered services
 *   POST action=set_password&password=   -> save a Remote's copy of the Player's UI password
 *   POST action=set_password&remove=1    -> remove it (an empty password alone is refused)
 *
 * Clearing the log and saving or removing the password are logged with the
 * address they came from (never the password).
 *
 *   GET ...&heads=1                      -> the Heads page: live values and who holds each head (reads only)
 *   POST action=heads_on | heads_off | heads_keep | heads_set&heads=1,3&shutter=&dimmer=&pan=&tilt=&center=1
 *        | heads_lamp&heads=1,3&on=1|0       -> the Heads page (scripts/airdefender_heads.php)
 *   POST action=aim_start&head=<n> | aim_set&pan=&tilt=&beam=&level= | aim_keep | aim_end
 *                                        -> DeadZones aiming (scripts/airdefender_aim.php)
 *   POST action=zones_get | zone_save | zone_delete | tilt_limit | landmark_set | realign | realign_undo | zones_import
 *                                        -> DeadZones zones (scripts/airdefender_deadzones.php)
 *   POST action=emergency&on=1 | on=0&confirm=open -> Emergency close on / off
 *        (on=1&minutes=1..10: for that long, with Emergency close timer on; pressed again while on, minutes=0 is Keep closed)
 *   POST action=ignore_get | ignore_save&area=<json>&replaces=<name or ''> | ignore_delete&name=
 *                                        -> Ignore areas (scripts/airdefender_ignore.php)
 *   GET ...&log=today|yesterday|week&what=events|all -> log lines for View log
 *
 * Anything that changes state is POST only.
 */

require_once(dirname(__DIR__) . "/scripts/airdefender_status.php");

header('Content-Type: application/json');
header('Cache-Control: no-store');

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$action = $method === 'POST' ? ($_POST['action'] ?? '') : 'status';

// GET ...&log=today|yesterday|week&what=events|all: the dashboard's View log (read-only).
if ($method === 'GET' && isset($_GET['log'])) {
    $range = (string) $_GET['log'];
    $todayStart = strtotime('today');
    if ($range === 'yesterday') {
        [$from, $to] = [strtotime('yesterday'), $todayStart - 1];
    } elseif ($range === 'week') {
        [$from, $to] = [$todayStart - 6 * 86400, time()];
    } else {
        [$range, $from, $to] = ['today', $todayStart, time()];
    }
    $eventsOnly = ($_GET['what'] ?? 'events') !== 'all';
    $lines = airdefender_read_log($from, $to, $eventsOnly);
    echo json_encode([
        'range' => $range,
        'from' => $from,
        'lines' => $lines,
        'closedCount' => count(array_filter($lines, function ($l) { return strpos($l['text'], 'SAFETY ON') === 0; })),
        'truncated' => count($lines) >= 1500,
    ]);
    exit;
}

// The Heads page: GET ...&heads=1 reads (live values, who holds each head); POST heads_* works them.
if ($method === 'GET' && isset($_GET['heads'])) {
    require_once(dirname(__DIR__) . "/scripts/airdefender_heads.php");
    echo json_encode(airdefender_heads_status());
    exit;
}
if (strpos($action, 'heads_') === 0) {
    require_once(dirname(__DIR__) . "/scripts/airdefender_heads.php");
    [$code, $answer] = airdefender_heads_request($_POST, (string) ($_SERVER['REMOTE_ADDR'] ?? 'unknown address'));
    http_response_code($code);
    echo json_encode($answer);
    exit;
}
if (in_array($action, ['zones_get', 'zone_save', 'zone_delete', 'tilt_limit', 'landmark_set', 'realign', 'realign_undo', 'zones_import', 'heads_reorder', 'head_clear'], true)) {
    require_once(dirname(__DIR__) . "/scripts/airdefender_deadzones.php");
    [$code, $answer] = airdefender_zones_request($_POST, (string) ($_SERVER['REMOTE_ADDR'] ?? 'unknown address'));
    http_response_code($code);
    echo json_encode($answer);
    exit;
}
if (in_array($action, ['ignore_get', 'ignore_save', 'ignore_delete'], true)) {
    require_once(dirname(__DIR__) . "/scripts/airdefender_ignore.php");
    [$code, $answer] = airdefender_ignore_request($_POST, (string) ($_SERVER['REMOTE_ADDR'] ?? 'unknown address'));
    http_response_code($code);
    echo json_encode($answer);
    exit;
}
if (strpos($action, 'aim_') === 0) {
    require_once(dirname(__DIR__) . "/scripts/airdefender_aim.php");
    require_once(dirname(__DIR__) . "/scripts/airdefender_heads.php");   // aiming waits while the Heads page is On
    [$code, $answer] = airdefender_aim_request($_POST);
    http_response_code($code);
    echo json_encode($answer);
    exit;
}

switch ($action) {
    case 'start':
        $status = airdefender_test_start($_POST['duration'] ?? 0);
        if (!$status['active']) {
            http_response_code(500);
            echo json_encode(['error' => 'Could not save the test state. Check that the plugin folder is writable.']);
            exit;
        }
        break;
    case 'stop':
        $status = airdefender_test_stop();
        break;
    case 'clear_log':
        // FPP's pages have no login, so the request must say which file it means to
        // delete, and that must be the real log: a stray or replayed POST can't wipe it.
        if ((string) ($_POST['expect'] ?? '') !== basename(airdefender_log_file())) {
            http_response_code(409);
            echo json_encode(['error' => 'Not cleared: the request did not name the Air Defender log ('
                . basename(airdefender_log_file()) . '). Reload the page and try again.']);
            exit;
        }
        if (!airdefender_clear_log((string) ($_SERVER['REMOTE_ADDR'] ?? 'unknown address'))) {
            http_response_code(500);
            echo json_encode(['error' => 'Could not clear the log. Check that the log file is writable.']);
            exit;
        }
        $status = airdefender_test_status();
        break;
    case 'override':
        if (airdefender_override_start($_POST['minutes'] ?? 60) === null) {
            http_response_code(500);
            echo json_encode(['error' => 'Could not save the override. Check that the plugin folder is writable.']);
            exit;
        }
        $status = airdefender_test_status();
        break;
    case 'emergency':
        // Closing is one click. Opening must say so (confirm=open), so a stray or replayed
        // request can't open the heads.
        $on = (string) ($_POST['on'] ?? '') === '1';
        if (!$on && (string) ($_POST['confirm'] ?? '') !== 'open') {
            http_response_code(409);
            echo json_encode(['error' => 'Not opened: the request did not confirm opening the heads.']);
            exit;
        }
        // A timer (1 to 10 min; Player only, with Emergency close timer on in Settings). Pressed again while on, it
        // changes the timer: minutes=0 is Keep closed.
        $minutes = 0;
        if ($on && isset($_POST['minutes'])) {
            $adSettings = airdefender_load_settings();
            $adRole = (string) airdefender_setting($adSettings, 'nodeRole', '');
            $adRemote = strtolower($adRole !== '' ? $adRole : airdefender_fpp_role()) === 'remote';
            if (!$adRemote && airdefender_truthy(airdefender_setting($adSettings, 'emergencyTimer', '0'))) {
                $minutes = (int) $_POST['minutes'];
            }
        }
        if (!airdefender_emergency_set($on, (string) ($_SERVER['REMOTE_ADDR'] ?? 'unknown address'), $minutes)) {
            http_response_code(500);
            echo json_encode(['error' => 'Could not save it. Check that the plugin folder is writable.']);
            exit;
        }
        $status = airdefender_test_status();
        break;
    case 'override_off':
        airdefender_override_stop();
        $status = airdefender_test_status();
        break;
    case 'rx_reset':
        // The loop owns the figures: it picks this up within a second (scripts/airdefender_loop.php).
        @mkdir(AIRDEFENDER_STATE_MEM_DIR, 0775, true);
        if (@file_put_contents(AIRDEFENDER_STATE_MEM_DIR . '/rxreset', '1') === false) {
            http_response_code(500);
            echo json_encode(['error' => 'Could not reset Receiver health.']);
            exit;
        }
        $status = airdefender_test_status();
        break;
    case 'elevation':
        require_once(dirname(__DIR__) . "/scripts/airdefender_adsb.php");
        $lat = $_POST['lat'] ?? null;
        $lon = $_POST['lon'] ?? null;
        if (!is_numeric($lat) || !is_numeric($lon) || abs((float) $lat) > 90 || abs((float) $lon) > 180) {
            echo json_encode(['ok' => false, 'error' => 'Set the show location first.']);
            exit;
        }
        [$feet, $error] = airdefender_lookup_elevation((float) $lat, (float) $lon);
        echo json_encode($feet === null ? ['ok' => false, 'error' => $error] : ['ok' => true, 'feet' => $feet]);
        exit;
    case 'feed_test':
        require_once(dirname(__DIR__) . "/scripts/airdefender_adsb.php");
        require_once(dirname(__DIR__) . "/scripts/airdefender_feeds.php");
        require_once(dirname(__DIR__) . "/scripts/airdefender_receiver.php");
        $template = (string) ($_POST['url'] ?? '');
        // Only the services Settings offers: never an arbitrary address.
        if (!array_key_exists($template, airdefender_feed_options())) {
            http_response_code(400);
            echo json_encode(['error' => 'Pick one of the listed services.']);
            exit;
        }
        $lat = (float) ($_POST['lat'] ?? 0);
        $lon = (float) ($_POST['lon'] ?? 0);
        $nm = max(0.1, (float) ($_POST['nm'] ?? 5));
        $ft = max(0, (float) ($_POST['ft'] ?? 3000));
        if (!is_numeric($_POST['lat'] ?? null) || !is_numeric($_POST['lon'] ?? null) || abs($lat) > 90 || abs($lon) > 180) {
            echo json_encode(['ok' => false, 'error' => 'Set the show location first.']);
            exit;
        }
        $started = microtime(true);
        $foundAt = null;
        if ($template === AIRDEFENDER_FEED_RECEIVER) {
            // Your receiver: the address typed on the page (only home-network addresses are read).
            [$planes, $error] = airdefender_fetch_receiver((string) ($_POST['receiver'] ?? ''), $foundAt);
        } else {
            $url = airdefender_feed_url($template, $lat, $lon, $nm);
            [$planes, $error] = airdefender_is_receiver_feed($template)
                ? airdefender_fetch_feed($url, AIRDEFENDER_RECEIVER_MAX_AGE_SEC, 4)
                : airdefender_fetch_feed($url);
        }
        $ms = (int) round((microtime(true) - $started) * 1000);
        if ($planes === null) {
            echo json_encode(['ok' => false, 'error' => $error, 'ms' => $ms]);
            exit;
        }
        $planes = airdefender_above_show($planes, airdefender_clamp_elevation($_POST['elev'] ?? 0));
        // Aircraft heard on the ground: shown separately, and counted like the loop does when
        // Count aircraft on the ground is ticked (ground=1, the box as it is on the page).
        $groundSeen = 0;
        foreach ($planes as $p) {
            $groundSeen += $p['onGround'] ? 1 : 0;
        }
        if ((string) ($_POST['ground'] ?? '') === '1') {
            $planes = airdefender_count_ground($planes);
        }
        $airborne = 0;
        $inside = 0;
        $nearest = null;
        foreach ($planes as $p) {
            if ($p['onGround']) {
                continue;
            }
            $airborne++;
            $d = airdefender_distance_nm($lat, $lon, $p['lat'], $p['lon']);
            if ($d <= $nm && $p['altFt'] !== null && $p['altFt'] <= $ft) {
                $inside++;
            }
            if ($nearest === null || $d < $nearest['nm']) {
                $nearest = ['id' => $p['id'], 'nm' => round($d, 1), 'ft' => $p['altFt'] !== null ? (int) round($p['altFt']) : null];
            }
        }
        echo json_encode(['ok' => true, 'aircraft' => $airborne, 'inside' => $inside, 'onGround' => $groundSeen, 'nearest' => $nearest, 'ms' => $ms, 'foundAt' => $foundAt]);
        exit;
    case 'set_password':
        // A Remote's copy of the Player's UI password ('' removes it). Kept in
        // plugindata at 0600, not in FPP's config folder, so it is not saved
        // with WriteSettingToFile like the other settings.
        require_once(dirname(__DIR__) . "/scripts/airdefender_secret.php");
        $password = (string) ($_POST['password'] ?? '');
        $remove = ($_POST['remove'] ?? '') === '1';
        if ($password === '' && !$remove) {
            http_response_code(400);
            echo json_encode(['error' => 'No password given. To remove the saved one, use Remove.']);
            exit;
        }
        if ($remove) {
            $password = '';
        }
        if (!airdefender_set_master_password($password)) {
            http_response_code(500);
            echo json_encode(['error' => 'Could not save the password in ' . airdefender_plugindata_dir() . '. Check file permissions.']);
            exit;
        }
        airdefender_write_log(($password === '' ? "Removed" : "Saved") . " the Player's UI password on this Remote"
            . " (from " . (string) ($_SERVER['REMOTE_ADDR'] ?? 'unknown address') . ").");
        echo json_encode(['ok' => true, 'saved' => $password !== '']);
        exit;
    case 'status':
        $status = airdefender_test_status();
        break;
    default:
        http_response_code(400);
        echo json_encode(['error' => 'Unknown action']);
        exit;
}

$live = airdefender_live_status(($_GET['view'] ?? '') === 'detailed');
// The loop's own safety state, apart from a test (the test shows separately).
$status['loopSafety'] = $live['safe'] && $live['reason'] !== 'test';
$status['live'] = $live;
$status['emergency'] = airdefender_emergency();   // read directly: the banner shows it at once
$status['lastEvent'] = airdefender_last_event();

echo json_encode($status);
