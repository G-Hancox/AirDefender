<?php
/*
 * Air Defender - Copyright (C) 2026 G Hancox. Licensed under the GNU GPL v2; see LICENSE.
 *
 * The Heads page's rules that need no FPP: when the shutter mustn't open (a DeadZone of that head, its tilt limit),
 * which heads have lamp control, and the lamp's re-strike wait from Settings.
 *   php tests/test_heads.php
 */
$root = sys_get_temp_dir() . '/adheads_' . getmypid();
@mkdir("$root/media/config", 0777, true); @mkdir("$root/media/logs", 0777, true);
putenv("MEDIADIR=$root/media"); putenv("LOGDIR=$root/media/logs");
file_put_contents("$root/media/config/plugin.AirDefender", "lampCooldown = \"3\"\n");
require dirname(__DIR__) . '/scripts/airdefender_paths.php';
require dirname(__DIR__) . '/scripts/airdefender_heads.php';
$failures = 0;
function check($what, $ok) { global $failures; if (!$ok) $failures++; echo ($ok ? "ok:   " : "FAIL: ") . "$what\n"; }

$h = ['tiltMin' => 20, 'tiltMax' => 230, 'zones' => [['name' => 'Neighbour', 'points' => [[100, 100], [160, 100], [160, 160], [100, 160]]],
    ['name' => '', 'points' => [[0, 200], [30, 200], [30, 220]]]]];
check('inside a zone: blocked, named', airdefender_heads_blocked($h, 128, 128) === 'the DeadZone "Neighbour"');
check('outside every zone: open', airdefender_heads_blocked($h, 50, 50) === '');
check('a zone with no name', airdefender_heads_blocked($h, 25, 210) === 'a DeadZone');
check('below the tilt limit', airdefender_heads_blocked($h, 50, 10) === 'its tilt limit');
check('above the tilt limit', airdefender_heads_blocked($h, 50, 240) === 'its tilt limit');
check('position not set: nothing to check', airdefender_heads_blocked($h, null, 128) === '');
check('no zones, no limit', airdefender_heads_blocked([], 128, 128) === '');

check('lamp: channel and both values', airdefender_heads_has_lamp(['lamp' => 107, 'lampOn' => 230, 'lampOff' => 0]));
check('lamp: off value 0 counts', airdefender_heads_has_lamp(['lamp' => 107, 'lampOn' => 230, 'lampOff' => 0]));
check('lamp: no channel', !airdefender_heads_has_lamp(['lamp' => 0, 'lampOn' => 230, 'lampOff' => 0]));
check('lamp: a value not entered', !airdefender_heads_has_lamp(['lamp' => 107, 'lampOn' => null, 'lampOff' => 0]));

check('re-strike wait from Settings', airdefender_heads_cooldown_sec() === 180);
file_put_contents("$root/media/config/plugin.AirDefender", "lampCooldown = \"99\"\n");
check('a silly wait falls back to 5 min', airdefender_heads_cooldown_sec() === 300);

exec('rm -rf ' . escapeshellarg($root));
echo $failures ? "FAILED ($failures)\n" : "All passed\n";
exit($failures ? 1 : 0);
