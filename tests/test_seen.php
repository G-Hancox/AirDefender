<?php
/*
 * Air Defender - Copyright (C) 2026 G Hancox. Licensed under the GNU GPL v2; see LICENSE.
 *
 * This show's seen / closed count per aircraft (the dashboard's aircraft card).
 *   php tests/test_seen.php
 */
require dirname(__DIR__) . '/scripts/airdefender_seen.php';
$failures = 0;
function check($what, $ok) { global $failures; if (!$ok) $failures++; echo ($ok ? "ok:   " : "FAIL: ") . "$what\n"; }

$t = 1000000;
$a = ['id' => 'N915GM', 'hex' => 'A1B2C3'];
$s = airdefender_seen_update([], [$a], $t);
$s = airdefender_seen_update($s, [$a], $t + 5);
check('in the list two checks running: seen 1', $s['a1b2c3']['seen'] === 1);
$s = airdefender_seen_update($s, [$a], $t + 5 + 300);
check('back within 10 min: still 1 pass', $s['a1b2c3']['seen'] === 1);
$s = airdefender_seen_update($s, [['id' => 'SCHOOL1', 'hex' => 'a1b2c3']], $t + 5 + 300 + 601);
check('gone over 10 min, back with a new callsign: 2 passes, same plane', $s['a1b2c3']['seen'] === 2);

$trig = ['id' => 'N915GM', 'info' => ['hex' => 'A1B2C3']];   // the feed's plane: hex in info
$s = airdefender_seen_closed($s, $trig, $t + 1000);
check('closed: time noted, pass not counted again', $s['a1b2c3']['closed'] === [$t + 1000] && $s['a1b2c3']['seen'] === 2);
$s2 = airdefender_seen_closed([], ['id' => 'N1', 'info' => ['hex' => 'abc']], $t);
check('closed before it was in the list: counts as seen too', $s2['abc']['seen'] === 1 && count($s2['abc']['closed']) === 1);
$s3 = airdefender_seen_update([], [['id' => 'NOHEX']], $t);
check('no hex: goes by callsign', ($s3['id:NOHEX']['seen'] ?? 0) === 1);

$r = airdefender_seen_report($s, [$a, ['id' => 'OTHER', 'hex' => 'ffffff']]);
check('report adds seen / closed to the list', $r[0]['seenN'] === 2 && $r[0]['closedAt'] === [$t + 1000]);
check('a plane not counted is left alone', !isset($r[1]['seenN']));
$p = airdefender_seen_prune(['old' => ['seen' => 1, 'closed' => [], 'last' => $t], 'new' => ['seen' => 1, 'closed' => [], 'last' => $t + 43000]], $t + 43201);
check('not seen for 12 hours: forgotten; recent kept', !isset($p['old']) && isset($p['new']));
exit($failures ? 1 : 0);
