<?php
/*
 * Air Defender - Copyright (C) 2026 G Hancox. Licensed under the GNU GPL v2; see LICENSE.
 *
 * An LED head whose Shutter ch. is its dimmer: aiming and the Heads page see only the shutter, so plane safety and
 * the DeadZones keep it closed (they never drive that channel as a dimmer on its own).
 *   php tests/test_led_head.php
 */
require dirname(__DIR__) . '/scripts/airdefender_deadzones.php';
$failures = 0;
function check($what, $ok) { global $failures; if (!$ok) $failures++; echo ($ok ? "ok:   " : "FAIL: ") . "$what\n"; }

$settings = ['head1Offset' => '6', 'head1DimmerCh' => '6', 'head1PanCh' => '1', 'head1TiltCh' => '3',
             'head2Offset' => '7', 'head2DimmerCh' => '8', 'head2PanCh' => '1', 'head2TiltCh' => '3'];
$resolved = [1 => ['enabled' => true, 'channel' => 644, 'closed' => 0, 'label' => 'LED'],
             2 => ['enabled' => true, 'channel' => 1007, 'closed' => 0, 'label' => 'Lamp']];
$rt = airdefender_deadzones_runtime($settings, $resolved, []);
$by = [];
foreach ($rt['heads'] as $h) { $by[$h['id']] = $h; }
check('LED head: shutter 644, no separate dimmer', $by[1]['shutter'] === 644 && $by[1]['dimmer'] === 0);
check('lamp head: shutter 1007, dimmer 1008 kept', $by[2]['shutter'] === 1007 && $by[2]['dimmer'] === 1008);
exit($failures ? 1 : 0);
