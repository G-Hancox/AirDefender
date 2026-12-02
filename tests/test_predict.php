<?php
/*
 * Air Defender - Copyright (C) 2026 G Hancox. Licensed under the GNU GPL v2; see LICENSE.
 *
 * Predictive tracking: which aircraft are watched heading in, which close the heads early, and when. No FPP needed:
 *   php tests/test_predict.php
 */
require dirname(__DIR__) . '/scripts/airdefender_predict.php';
$failures = 0;
function check($what, $ok) { global $failures; if (!$ok) $failures++; echo ($ok ? "ok:   " : "FAIL: ") . "$what\n"; }
$LAT = 34.65; $LON = -82.94; $NM = 1.0; $FT = 1500;
// An aircraft $nm out on bearing $brg (from the show), flying $trk at $gs knots, $ft above the show, climbing $vs.
$at = function ($nm, $brg, $trk, $gs, $ft, $vs = 0, $age = 0, $extra = []) use ($LAT, $LON) {
    $dLat = $nm * cos(deg2rad($brg)) / 60; $dLon = $nm * sin(deg2rad($brg)) / 60 / cos(deg2rad($LAT));
    return $extra + ['id' => 'T', 'lat' => $LAT + $dLat, 'lon' => $LON + $dLon, 'altFt' => $ft, 'onGround' => false,
        'track' => $trk, 'ageSec' => $age, 'info' => array_filter(['gs' => $gs, 'vs' => $vs], function ($v) { return $v !== null; })];
};
$p = function ($pl, $check = 5, $watch = 1.0) use ($LAT, $LON, $NM, $FT) { $e = airdefender_predict_entry($pl, $LAT, $LON, $NM, $FT, $check, $watch); return $e !== null && $e['close'] ? $e : null; };
$w = function ($pl, $watch = 1.0) use ($LAT, $LON, $NM, $FT) { return airdefender_predict_entry($pl, $LAT, $LON, $NM, $FT, 5, $watch); };

// 150 kt is 0.0417 NM/s: from 1.5 NM straight in, it reaches 1 NM in 12 s.
$e = $p($at(1.5, 90, 270, 150, 1000));
check('heading straight in from 1.5 NM at 150 kt, 5 s check, fresh data: not closing yet (12 s away, looks 7 s ahead)', $e === null);
$e = $w($at(1.5, 90, 270, 150, 1000));
check('... but watched (dashed line), inside in about 12 s, not closing', $e !== null && !$e['close'] && $e['s'] === 12);
check('watch 0.5 NM: 1.6 NM out (0.6 past the limit) is not watched; 1 NM: it is', $w($at(1.6, 90, 270, 150, 1000), 0.5) === null
    && $w($at(1.6, 90, 270, 150, 1000), 1.0) !== null);
check('watched only within a minute: 3.9 NM out at 150 kt (70 s away) with watch 3 NM: not watched', $w($at(3.9, 90, 270, 150, 1000), 3.0) === null);
check('3.4 NM out at 150 kt (58 s away) with watch 3 NM: watched', $w($at(3.4, 90, 270, 150, 1000), 3.0) !== null);
$e = $p($at(1.5, 90, 270, 150, 1000, 0, 8));
check('the same with 8 s old data: inside in about 4 s from now, crossing at 1 NM east', $e !== null && $e['s'] === 4
    && abs($e['nm'] - 1.0) < 0.01 && abs($e['brg'] - 90) <= 1);
$e = $p($at(1.2, 0, 180, 150, 1000));
check('1.2 NM north, heading in at 150 kt: inside in about 5 s', $e !== null && $e['s'] === 5);
check('heading away: never', $p($at(1.2, 0, 0, 150, 1000)) === null);
check('passing by outside (1.2 NM out, flying across): never', $p($at(1.2, 0, 90, 150, 1000)) === null);
check('slow (30 kt), heading in: not predicted', $p($at(1.05, 0, 180, 30, 1000)) === null);
check('no direction sent: not predicted', $p($at(1.1, 0, null, 150, 1000)) === null);
check('no speed sent: not predicted', $p($at(1.1, 0, 180, null, 1000)) === null);
check('above the limit and level: never', $p($at(1.1, 0, 180, 150, 2000)) === null);
check('above the limit, descending 3,000 ft/min: comes inside', $p($at(1.1, 0, 180, 150, 1600, -3000)) !== null);
check('above the limit, climbing: never', $p($at(1.1, 0, 180, 150, 1600, 2000)) === null);
check('climbing out above the limit before it reaches the distance: never', $p($at(1.2, 0, 180, 150, 1450, 3000)) === null);
check('in an Ignore area: never', $p($at(1.1, 0, 180, 150, 1000, 0, 0, ['ignored' => 'Ramp'])) === null);
check('on the ground: never', $p($at(1.1, 0, 180, 150, 1000, 0, 0, ['onGround' => true])) === null);
check('never more than 30 s ahead, however old the data', $p($at(3.0, 0, 180, 150, 1000, 0, 60)) === null);

// Marking and choosing.
$planes = airdefender_predict_all([
    'in' => ['id' => 'IN'] + $at(0.5, 0, 0, 150, 1000),          // already inside: the normal check has it
    'soon' => ['id' => 'SOON'] + $at(1.25, 0, 180, 150, 1000),    // about 6 s
    'sooner' => ['id' => 'SOONER'] + $at(1.1, 90, 270, 150, 1000), // about 2 s
    'away' => ['id' => 'AWAY'] + $at(1.1, 180, 180, 150, 1000),
], $LAT, $LON, $NM, $FT, 5);
check('marks only those heading in from outside (closing early: SOON, SOONER)', !isset($planes['in']['pred']) && isset($planes['soon']['pred'])
    && isset($planes['sooner']['pred']) && !isset($planes['away']['pred']));
$f = airdefender_find_predicted($LAT, $LON, $planes);
check('the trigger is the one inside soonest, with its distance now', $f['id'] === 'SOONER' && abs($f['distanceNm'] - 1.1) < 0.02);
check('nothing heading in: no trigger', airdefender_find_predicted($LAT, $LON, [$at(1.1, 180, 180, 150, 1000)]) === null);

// The online request reaches far enough for 30 s ahead.
require_once dirname(__DIR__) . '/scripts/airdefender_feeds.php';
check('feed radius: the limit plus the watch distance (Round); Fill the card already reaches further',
    airdefender_feed_radius_nm(1, 'round', 2.0) == 3.0 && airdefender_feed_radius_nm(1, 'round') == 1.0
    && airdefender_feed_radius_nm(4, 'card', 3.0) == 10.0 && airdefender_feed_radius_nm(1, 'card', 3.0) == 4.0);

// Tonight's count (the dashboard's box).
$T = strtotime('2026-12-01 18:00:00');
$pred = ['id' => 'P', 'pred' => ['s' => 5]];
$real = ['id' => 'R'];
$st = [];
// 1. closed early, the aircraft came in, heads open again: came in
$st = airdefender_predict_stats($st, false, true, 'aircraft', $pred, false, $T);
$st = airdefender_predict_stats($st, true, true, 'aircraft', $real, true, $T + 6);
$st = airdefender_predict_stats($st, true, false, 'clear', null, false, $T + 60);
// 2. closed early, nothing came in, open after 12 s: false
$st = airdefender_predict_stats($st, false, true, 'aircraft', $pred, false, $T + 100);
$st = airdefender_predict_stats($st, true, false, 'clear', null, false, $T + 112);
// 3. closed by an aircraft already inside: not counted
$st = airdefender_predict_stats($st, false, true, 'aircraft', $real, true, $T + 200);
$st = airdefender_predict_stats($st, true, false, 'clear', null, false, $T + 260);
// 4. a test closing the heads: not counted
$st = airdefender_predict_stats($st, false, true, 'test', null, false, $T + 300);
$st = airdefender_predict_stats($st, true, false, 'clear', null, false, $T + 330);
$r = airdefender_predict_stats_report($st);
check('tonight: 2 closed early, 1 came in, 1 false lasting 12 s; closures by a real aircraft or a test not counted',
    $r === ['night' => '2026-12-01', 'early' => 2, 'in' => 1, 'false' => 1, 'falseSec' => 12]);
$st = airdefender_predict_stats($st, false, false, 'clear', null, false, $T + 3600 * 6);     // past midnight: same night
check('after midnight: still tonight (the same date)', airdefender_predict_stats_report($st)['early'] === 2
    && airdefender_predict_stats_report($st)['night'] === '2026-12-01');
$st = airdefender_predict_stats($st, false, false, 'clear', null, false, $T + 3600 * 19);    // next day, 1 pm: new night
check('next afternoon: starts again, with the new date', airdefender_predict_stats_report($st)
    === ['night' => '2026-12-02', 'early' => 0, 'in' => 0, 'false' => 0, 'falseSec' => 0]);

echo $failures ? "$failures FAILED\n" : "All passed\n";
exit($failures ? 1 : 0);
