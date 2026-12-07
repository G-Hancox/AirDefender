<?php
/*
 * Air Defender - Copyright (C) 2026 G Hancox. Licensed under the GNU GPL v2; see LICENSE.
 *
 * DeadZones tilt limits that cross (min at or above max) would close one head's shutter for the whole show. They
 * can't be set from the page; these check that re-align can't make them and an imported or hand-edited file drops them.
 *   php tests/test_tilt_limits.php
 */
$root = sys_get_temp_dir() . '/adtilt_' . getmypid();
@mkdir("$root/media/config", 0777, true); @mkdir("$root/media/logs", 0777, true);
putenv("MEDIADIR=$root/media"); putenv("LOGDIR=$root/media/logs");
file_put_contents("$root/media/config/plugin.AirDefender", "head1Enabled = \"1\"\n");
require dirname(__DIR__) . '/scripts/airdefender_paths.php';
require dirname(__DIR__) . '/scripts/airdefender_deadzones.php';
$failures = 0;
function check($what, $ok) { global $failures; if (!$ok) $failures++; echo ($ok ? "ok:   " : "FAIL: ") . "$what\n"; }

$h = airdefender_zones_head(['heads' => ['1' => ['tiltMin' => 200, 'tiltMax' => 100]]], 1);
check('crossed limits in a file are dropped', $h['tiltMin'] === 0 && $h['tiltMax'] === 255);
$h = airdefender_zones_head(['heads' => ['1' => ['tiltMin' => 40, 'tiltMax' => 200]]], 1);
check('good limits are kept', $h['tiltMin'] === 40 && $h['tiltMax'] === 200);

// Re-align moving both limits by the first landmark's tilt change: the clamping at the ends keeps them apart.
$h = ['tiltMin' => 250, 'tiltMax' => 252, 'zones' => [], 'landmarks' => ['1' => [100, 100]]];
[$moved, $err] = airdefender_zones_realign($h, ['1' => [100, 160]]);
check('re-align pushing both limits to the top keeps them apart', $moved !== null && $moved['tiltMin'] < $moved['tiltMax']);
[$moved, $err] = airdefender_zones_realign($h, ['1' => [100, 0]]);
check('...and to the bottom', $moved !== null && $moved['tiltMin'] < $moved['tiltMax']);
$h = ['tiltMin' => 40, 'tiltMax' => 200, 'zones' => [], 'landmarks' => ['1' => [100, 100]]];
[$moved, $err] = airdefender_zones_realign($h, ['1' => [100, 110]]);
check('an ordinary re-align still works', $moved !== null && $moved['tiltMin'] === 50 && $moved['tiltMax'] === 210);

exec('rm -rf ' . escapeshellarg($root));
echo $failures ? "FAILED ($failures)\n" : "All passed\n";
exit($failures ? 1 : 0);
