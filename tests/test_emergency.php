<?php
/*
 * Air Defender - Copyright (C) 2026 G Hancox. Licensed under the GNU GPL v2; see LICENSE.
 *
 * Emergency close: on and off, pressing twice, and many presses at once. No FPP needed:
 *   php tests/test_emergency.php [scripts folder]
 */
$src = $argv[1] ?? dirname(__DIR__) . '/scripts';
$root = sys_get_temp_dir() . '/ademergency_' . getmypid();
@mkdir("$root/plugin/scripts", 0777, true); @mkdir("$root/media/logs", 0777, true); @mkdir("$root/media/config", 0777, true);
foreach (glob("$src/*.php") as $f) { copy($f, "$root/plugin/scripts/" . basename($f)); }
putenv("MEDIADIR=$root/media"); putenv("LOGDIR=$root/media/logs");
require "$root/plugin/scripts/airdefender_test.php";
$failures = 0;
function check($what, $ok) { global $failures; if (!$ok) $failures++; echo ($ok ? "ok:   " : "FAIL: ") . "$what\n"; }
$log = function () use ($root) { return (string) @file_get_contents("$root/media/logs/plugin-AirDefender.log"); };

check('off to start with', airdefender_emergency() === null);
check('turning it on works', airdefender_emergency_set(true, '10.0.0.7') && airdefender_emergency() !== null);
check('it says who pressed it', airdefender_emergency()['from'] === '10.0.0.7');
$since = airdefender_emergency()['since'];
check('pressing again keeps the first time and logs nothing more',
    airdefender_emergency_set(true, '10.0.0.8') && airdefender_emergency()['since'] === $since
    && substr_count($log(), 'EMERGENCY CLOSE pressed') === 1);
check('turning it off works', airdefender_emergency_set(false, '10.0.0.7') && airdefender_emergency() === null);
check('turning it off again is fine and logs nothing more', airdefender_emergency_set(false, 'x')
    && substr_count($log(), 'Emergency close released') === 1);
check('pressing and releasing are logged with the address', strpos($log(), 'pressed (from 10.0.0.7)') !== false
    && strpos($log(), 'released (from 10.0.0.7)') !== false);
// A damaged file (a bad SD card, say) must keep the heads closed, and Open heads must still clear it.
file_put_contents(airdefender_emergency_file(), '{"since": 17');
check('a damaged emergency.json still counts as on', airdefender_emergency() !== null);
check('Open heads clears a damaged one', airdefender_emergency_set(false, 'x') && airdefender_emergency() === null
    && !file_exists(airdefender_emergency_file()));
file_put_contents(airdefender_emergency_file(), '');
check('an empty emergency.json still counts as on', airdefender_emergency() !== null);
airdefender_emergency_set(false, 'x');

if (function_exists('pcntl_fork')) {
    $pids = [];
    for ($i = 0; $i < 10; $i++) {
        if (($pid = pcntl_fork()) === 0) { airdefender_emergency_set(true, "10.0.1.$i"); exit(0); }
        $pids[] = $pid;
    }
    foreach ($pids as $p) { pcntl_waitpid($p, $st); }
    check('10 presses at once: on, and logged once', airdefender_emergency() !== null
        && substr_count($log(), 'EMERGENCY CLOSE pressed') === 2);
}
// The timer: 1 to 10 min, Keep closed, and the loop ending it (also after a reboot past the time).
airdefender_emergency_set(false, 'x');
$t0 = time();
check('a timed close stores when it ends', airdefender_emergency_set(true, '10.0.2.1', 3)
    && abs(airdefender_emergency()['until'] - ($t0 + 180)) <= 1 && airdefender_emergency()['minutes'] === 3);
check('it is logged with the time', strpos($log(), 'closed for 3 min (back to normal at') !== false);
check('more than 10 min is kept to 10', airdefender_emergency_set(true, 'x', 25) && airdefender_emergency()['minutes'] === 10
    && strpos($log(), 'timer set (from x): for 10 min') !== false);
check('the loop leaves it alone before the time', airdefender_emergency_expire(airdefender_emergency(), time()) !== null);
check('Keep closed drops the timer and keeps it on', airdefender_emergency_set(true, 'x', 0)
    && airdefender_emergency() !== null && airdefender_emergency()['until'] === null
    && strpos($log(), 'timer cancelled') !== false);
check('without a timer the loop never ends it', airdefender_emergency_expire(airdefender_emergency(), time() + 99999) !== null);
airdefender_emergency_set(true, 'x', 2);
check('the loop ends it when the time is up', airdefender_emergency_expire(airdefender_emergency(), time() + 121) === null
    && airdefender_emergency() === null && strpos($log(), 'Emergency close timer ended (2 min): heads back to normal.') !== false);
// Rebooted after the time had passed: the file still says on, with an end time in the past.
file_put_contents(airdefender_emergency_file(), json_encode(['since' => time() - 900, 'from' => 'x', 'until' => time() - 300, 'minutes' => 5]));
check('after a reboot past the time, it ends at once', airdefender_emergency_expire(airdefender_emergency(), time()) === null
    && !file_exists(airdefender_emergency_file()));
// Opened (or changed) just as the timer ran out: the loop doesn't undo it.
airdefender_emergency_set(true, 'x', 1);
$old = airdefender_emergency();
airdefender_emergency_set(true, 'x', 0);
check('a timer cancelled meanwhile is not ended by an old reading', airdefender_emergency_expire($old, time() + 120) !== null);
airdefender_emergency_set(false, 'x');

// DeadZones has its own switch: Enable Air Defender (aircraft checking) doesn't turn it off or on.
require_once "$root/plugin/scripts/airdefender_deadzones.php";
check('DeadZones runs with Air Defender off', airdefender_deadzones_runtime(['enabled' => '0', 'deadZonesEnabled' => '1'], [], [])['enabled'] === true);
check('Air Defender on doesn\'t turn DeadZones on', airdefender_deadzones_runtime(['enabled' => '1', 'deadZonesEnabled' => '0'], [], [])['enabled'] === false);

exec('rm -rf ' . escapeshellarg($root));
echo $failures ? "$failures FAILED\n" : "All passed\n";
exit($failures ? 1 : 0);
