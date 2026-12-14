<?php
/*
 * Air Defender - Copyright (C) 2026 G Hancox. Licensed under the GNU GPL v2; see LICENSE.
 *
 * Close with: the shutter, the dimmer, or both, for each enabled head; a head with no dimmer channel uses its shutter.
 * No FPP needed:
 *   php tests/test_close_with.php
 */
require dirname(__DIR__) . '/scripts/airdefender_models.php';
$failures = 0;
function check($what, $ok) { global $failures; if (!$ok) $failures++; echo ($ok ? "ok:   " : "FAIL: ") . "$what\n"; }

$models = ['MH-A' => ['start' => 1001, 'count' => 16], 'MH-B' => ['start' => 2001, 'count' => 16]];
$settings = [
    'head1Enabled' => '1', 'head1Name' => 'Left', 'head1Model' => 'MH-A', 'head1Offset' => '7', 'head1ClosedValue' => '0', 'head1DimmerCh' => '6',
    'head2Enabled' => '1', 'head2Name' => 'Right', 'head2Model' => 'MH-B', 'head2Offset' => '7', 'head2ClosedValue' => '10',   // no dimmer set
    'head3Enabled' => '1', 'head3Name' => 'Manual', 'head3Start' => '3001', 'head3Offset' => '5', 'head3ClosedValue' => '0', 'head3DimmerCh' => '4',
    'head4Enabled' => '0', 'head4Name' => 'Off', 'head4Start' => '4001', 'head4Offset' => '5', 'head4DimmerCh' => '4',
];
$r = airdefender_resolve_heads($settings, $models);
check('dimmer channel worked out from the model\'s start (1001 + 6 - 1)', $r[1]['dimmer'] === 1006 && $r[1]['channel'] === 1007);
check('and from a manual start (3001 + 4 - 1 = 3004)', $r[3]['dimmer'] === 3004);
check('no Dimmer ch.: none', $r[2]['dimmer'] === null);

$nd = [];
$c = airdefender_close_channels($r, 'shutter', $nd);
check('Shutter: just the shutters, at their closed values', $c === [1007 => [0, 'Left'], 2007 => [10, 'Right'], 3005 => [0, 'Manual']] && $nd === []);
$c = airdefender_close_channels($r, 'dimmer', $nd);
check('Dimmer: dimmers at 0; Right has none so its shutter', $c === [1006 => [0, 'Left dimmer'], 2007 => [10, 'Right'], 3004 => [0, 'Manual dimmer']]);
check('and Right is named for the log', $nd === ['Right']);
$c = airdefender_close_channels($r, 'both', $nd);
check('Shutter and dimmer: both where there is a dimmer', $c === [1006 => [0, 'Left dimmer'], 1007 => [0, 'Left'], 2007 => [10, 'Right'],
    3004 => [0, 'Manual dimmer'], 3005 => [0, 'Manual']] && $nd === ['Right']);
check('a head switched off is never closed', !isset($c[4003]) && !isset($c[4005]));
check('Close with read from settings, anything odd is Shutter', airdefender_close_with(['closeWith' => 'dimmer']) === 'dimmer'
    && airdefender_close_with(['closeWith' => 'lamp']) === 'shutter' && airdefender_close_with([]) === 'shutter');
// A model that's gone: the shutter's last known channel is still held; no dimmer (its start isn't known).
$r2 = airdefender_resolve_heads(['head1Enabled' => '1', 'head1Model' => 'Gone', 'head1Offset' => '7', 'head1DimmerCh' => '6', 'head1Channel' => '1007'], $models);
$c = airdefender_close_channels($r2, 'dimmer', $nd);
check('model missing: its last shutter channel is closed instead', $c === [1007 => [0, 'MH1']] && $nd === ['MH1']);
echo $failures ? "$failures FAILED\n" : "All passed\n";
exit($failures ? 1 : 0);
