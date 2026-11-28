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
exec('rm -rf ' . escapeshellarg($root));
echo $failures ? "$failures FAILED\n" : "All passed\n";
exit($failures ? 1 : 0);
