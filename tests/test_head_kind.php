<?php
/*
 * Air Defender - Copyright (C) 2026 G Hancox. Licensed under the GNU GPL v2; see LICENSE.
 *
 * Shutter or dimmer, for the log's words: a head whose Shutter ch. is its dimmer (LED heads) closes with the dimmer.
 *   php tests/test_head_kind.php
 */
require dirname(__DIR__) . '/scripts/airdefender_models.php';
$failures = 0;
function check($what, $ok) { global $failures; if (!$ok) $failures++; echo ($ok ? "ok:   " : "FAIL: ") . "$what\n"; }
$base = ['head1Enabled' => '1', 'head1Start' => '639', 'head1Source' => 'xlights'];
$lamp = airdefender_resolve_head($base + ['head1Offset' => '7', 'head1DimmerCh' => '8'], 1, null);
check('lamp head: shutter on 7, dimmer on 8 -> shutter', $lamp['kind'] === 'shutter' && $lamp['channel'] === 645);
$led = airdefender_resolve_head($base + ['head1Offset' => '6', 'head1DimmerCh' => '6', 'head1ClosedValue' => '0'], 1, null);
check('LED head: Shutter ch. is the dimmer (6) -> dimmer', $led['kind'] === 'dimmer' && $led['channel'] === 644 && $led['closed'] === 0);
$none = airdefender_resolve_head($base + ['head1Offset' => '7'], 1, null);
check('imported, no dimmer set -> shutter', $none['kind'] === 'shutter');
$hand = airdefender_resolve_head(['head1Enabled' => '1', 'head1Start' => '100', 'head1Offset' => '7'], 1, null);
check('entered by hand -> not known', $hand['kind'] === '');
$handLed = airdefender_resolve_head(['head1Enabled' => '1', 'head1Start' => '100', 'head1Offset' => '6', 'head1DimmerCh' => '6'], 1, null);
check('by hand, Shutter ch. is its dimmer -> dimmer', $handLed['kind'] === 'dimmer');
exit($failures ? 1 : 0);
