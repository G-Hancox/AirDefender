<?php
/*
 * Air Defender - Copyright (C) 2026 G Hancox. Licensed under the GNU GPL v2; see LICENSE.
 *
 * Radar tracks: only aircraft inside the limits add points, each aircraft keeps its own track (by transponder code, so
 * they never swap), one that leaves keeps its track, a dot at most every 10 s plus where it is now, and only the last
 * 5 minutes, whatever the check time. No FPP needed:
 *   php tests/test_tracks.php
 */
require dirname(__DIR__) . '/scripts/airdefender_tracks.php';
$failures = 0;
function check($what, $ok) { global $failures; if (!$ok) $failures++; echo ($ok ? "ok:   " : "FAIL: ") . "$what\n"; }
$LAT = 36.15; $LON = -86.8;
$pl = function ($id, $hex, $dLat, $dLon, $ft, $extra = []) use ($LAT, $LON) {
    return $extra + ['id' => $id, 'lat' => $LAT + $dLat, 'lon' => $LON + $dLon, 'altFt' => $ft, 'onGround' => false,
        'info' => $hex === null ? [] : ['hex' => $hex]];
};
$T = 1000000;
$t = airdefender_tracks_add([], [
    $pl('A1', 'aaa111', 0.0, 0.01, 500), $pl('B2', 'bbb222', 0.01, 0.0, 800),
    $pl('HIGH', 'ccc333', 0.0, 0.01, 5000),                       // too high
    $pl('FAR', 'ddd444', 0.3, 0.0, 500),                          // 18 NM: too far
    $pl('IGN', 'eee555', 0.0, 0.01, 500, ['ignored' => 'Pad']),   // in an Ignore area
    $pl('GND', 'fff666', 0.0, 0.01, null, ['onGround' => true]),  // on the ground (not counted)
], $LAT, $LON, 3, 1500, $T);
check('only aircraft inside the limits get a track', array_keys($t) === ['hex:aaa111', 'hex:bbb222']);
$t = airdefender_tracks_add($t, [$pl('A1', 'aaa111', 0.0, 0.02, 500), $pl('B2', 'bbb222', 0.02, 0.0, 800)], $LAT, $LON, 3, 1500, $T + 10);
check('each aircraft adds to its own track', count($t['hex:aaa111']['pts']) === 2 && count($t['hex:bbb222']['pts']) === 2
    && $t['hex:aaa111']['pts'][1][1] !== $t['hex:bbb222']['pts'][1][1]);
$t = airdefender_tracks_add($t, [$pl('A1', 'aaa111', 0.0, 0.12, 500), $pl('B2', 'bbb222', 0.03, 0.0, 800)], $LAT, $LON, 3, 1500, $T + 20);
check('one that leaves keeps its track, unchanged', count($t['hex:aaa111']['pts']) === 2);
check('the one still inside keeps adding', count($t['hex:bbb222']['pts']) === 3);
$t = airdefender_tracks_add($t, [$pl('NEWNAME', 'bbb222', 0.035, 0.0, 800)], $LAT, $LON, 3, 1500, $T + 30);
check('a callsign change keeps the same track', count($t) === 2 && count($t['hex:bbb222']['pts']) === 4 && $t['hex:bbb222']['id'] === 'NEWNAME');
$t = airdefender_tracks_add($t, [$pl('NEWNAME', 'bbb222', 0.035, 0.0, 800)], $LAT, $LON, 3, 1500, $T + 40);
check('a hovering aircraft does not pile up the same point', count($t['hex:bbb222']['pts']) === 4);
$t2 = airdefender_tracks_add([], [$pl('NOHEX', null, 0.0, 0.01, 500)], $LAT, $LON, 3, 1500, $T);
check('no transponder code: kept by callsign', array_keys($t2) === ['id:NOHEX']);

// The same 5 minutes at a 1-second and a 10-second check: about the same dots, and the line ends where it is now.
foreach ([1, 10] as $every) {
    $tt = [];
    for ($s = 0; $s <= 400; $s += $every) {
        $tt = airdefender_tracks_add($tt, [$pl('FAST', 'abc', 0.0001 * $s, 0.0, 500)], $LAT, $LON, 3, 1500, $T + $s);
    }
    $n = count($tt['hex:abc']['pts']);
    $rep = airdefender_tracks_report($tt, $LAT, $LON)[0]['pts'];
    $endNm = airdefender_distance_nm($LAT, $LON, $LAT + 0.0001 * (400 - 400 % $every), $LON);
    check("a {$every} s check: {$n} dots from the last 5 minutes (about 30), the line ends where it is now",
        $n >= 29 && $n <= 32 && $tt['hex:abc']['pts'][0][2] >= $T + 100 && abs(end($rep)[0] - round($endNm, 2)) < 0.011);
}

$r = airdefender_tracks_report(['hex:x' => ['id' => 'X', 'pts' => [[$LAT, $LON + 0.0207, $T], [$LAT + 0.0167, $LON, $T + 10]]]], $LAT, $LON);
check('report: about 1 NM east, then about 1 NM north', abs($r[0]['pts'][0][0] - 1.0) < 0.05 && abs($r[0]['pts'][0][1] - 90) <= 1
    && abs($r[0]['pts'][1][0] - 1.0) < 0.05 && $r[0]['pts'][1][1] % 360 <= 1);
echo $failures ? "$failures FAILED\n" : "All passed\n";
exit($failures ? 1 : 0);
