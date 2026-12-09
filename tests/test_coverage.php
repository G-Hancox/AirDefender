<?php
/*
 * Air Defender - Copyright (C) 2026 G Hancox. Licensed under the GNU GPL v2; see LICENSE.
 *
 * Coverage near you: planes inside the limits, late (first seen high and deep inside, not a takeoff), lost (dropped
 * out while inside, not leaving or landing), the daily scores and the middle-day grade, per source, and that a
 * restart, a change of source or a change of limits doesn't count everything in view as late.
 *   php tests/test_coverage.php
 */
date_default_timezone_set('UTC');
require dirname(__DIR__) . '/scripts/airdefender_coverage.php';
$failures = 0;
function check($what, $ok) { global $failures; if (!$ok) $failures++; echo ($ok ? "ok:   " : "FAIL: ") . "$what\n"; }

$lat = 35.0; $lon = -80.0;
$plane = function ($hex, $nmNorth, $alt, $gs = 120, $vs = 0, $ground = false) use ($lat, $lon) {
    return ['lat' => $lat + $nmNorth / 60.0, 'lon' => $lon, 'altFt' => $alt, 'onGround' => $ground,
        'info' => ['hex' => $hex, 'gs' => $gs, 'vs' => $vs]];
};
$file = sys_get_temp_dir() . '/adcov_' . getmypid() . '.json';
@unlink($file);
$t0 = 1800000000;   // 2027-01-15 08:00 UTC
$L = '10 NM|5000 ft';
// One check every second from a fresh object; returns the summary of 'rx'.
$run = function (array $frames, $limit = 5000, $interval = 1, $elev = 0.0) use ($lat, $lon, $t0, $file, $L) {
    @unlink($file);
    $c = new AirDefenderCoverage($file, $t0);
    $t = $t0;
    $c->check('rx', 'R', [], $lat, $lon, 10, $t, $interval, $limit, $elev, $L);
    foreach ($frames as $f) {
        $t += $interval;
        $c->check('rx', 'R', $f, $lat, $lon, 10, $t, $interval, $limit, $elev, $L);
    }
    return $c->summary('rx', $t)[0];
};

// The first check after starting: everything in view is already known, not late.
@unlink($file);
$c = new AirDefenderCoverage($file, $t0);
$c->check('rx', 'R', [$plane('a1', 3, 3000)], $lat, $lon, 10, $t0, 1, 5000, 0.0, $L);
$s = $c->summary('rx', $t0)[0];
check('first check: in view already, counted but not late', $s['planes'] === 1 && $s['late'] === 0 && $s['grade'] === null && $s['need'] === 10);

// Late: first seen 3 NM in (deep inside), 3,000 ft, level. Takeoff: first seen at 400 ft climbing 2,000 fpm (12 s up).
$s = $run([[$plane('l1', 3, 3000)]]);
check('first seen deep inside at 3,000 ft: late', $s['late'] === 1);
$s = $run([[$plane('t1', 3, 400, 140, 2000)]]);
check('first seen at 400 ft: not late (under 1,500)', $s['late'] === 0 && $s['planes'] === 1);
$s = $run([[$plane('p1', 3, 0, 0, 0, true)], [$plane('p1', 3, 0, 0, 0, true)]]);
check('parked on the ground: not counted as a plane', $s['planes'] === 0);
$s = $run([[$plane('j1', 3, 1600, 180, 4500)]]);
check('fast jet first seen at 1,600 ft climbing 4,500 fpm (21 s up): a takeoff, not late', $s['late'] === 0);
$s = $run([[$plane('j2', 3, 1800, 120, 600)]]);
check('1,800 ft climbing 600 fpm (3 min up): late', $s['late'] === 1);
$s = $run([[$plane('g1', 3, 0, 10, 0, true)]]);
check('on the ground: not late', $s['late'] === 0);
$s = $run([[$plane('e1', 9.5, 3000, 200)]]);
check('first seen near the edge (could have just flown in): not late', $s['late'] === 0);
$s = $run([[$plane('h1', 3, 30000, 450)]]);
check('over the altitude limit: not counted at all', $s['planes'] === 0 && $s['late'] === 0);
$s = $run([[$plane('h2', 3, 1200)]], 2000);
check('altitude limit 2,000 ft: late from 1,000 ft (half)', $s['late'] === 1);
$s = $run([[$plane('a2', 3, 2600)]], 5000, 1, 1000.0);
check('heights above the show: 2,600 ft at a 1,000 ft show is 1,600 above: late', $s['late'] === 1);
$s = $run([[$plane('a3', 3, 2400)]], 5000, 1, 1000.0);
check('2,400 ft at a 1,000 ft show (1,400 above): not late', $s['late'] === 0);

// Inside the distance limit only (the card view asks out to 2.5 times it): 3 NM limit, area 10 NM.
@unlink($file);
$c = new AirDefenderCoverage($file, $t0);
$c->check('rx', 'R', [], $lat, $lon, 10, $t0, 1, 5000, 0.0, $L, 3);
$c->check('rx', 'R', [$plane('c1', 7, 3000), $plane('c2', 2, 3000)], $lat, $lon, 10, $t0 + 1, 1, 5000, 0.0, $L, 3);
for ($i = 2; $i < 15; $i++) { $c->check('rx', 'R', [], $lat, $lon, 10, $t0 + $i, 1, 5000, 0.0, $L, 3); }
$s = $c->summary('rx', $t0 + 15)[0];
check('3 NM limit: a plane 7 NM out is neither counted, late nor lost', $s['planes'] === 1 && $s['late'] === 1 && $s['lost'] === 1);
$c->check('rx', 'R', [$plane('c3', 5, 3000)], $lat, $lon, 10, $t0 + 16, 1, 5000, 0.0, $L, 3);
$c->check('rx', 'R', [$plane('c3', 2.5, 3000)], $lat, $lon, 10, $t0 + 17, 1, 5000, 0.0, $L, 3);
check('heard outside the limit on its way in: not late', $c->summary('rx', $t0 + 79)[0]['late'] === 1);

// Lost: seen at 3 NM / 2,000 ft, missing 12 s, back.
$gone = array_fill(0, 12, []);
$s = $run(array_merge([[$plane('x1', 3, 2000)]], $gone, [[$plane('x1', 3, 2000)]]));
check('missing 12 s well inside, then back: lost', $s['lost'] === 1 && $s['planes'] === 1);
$s = $run(array_merge([[$plane('x2', 3, 2000)]], $gone));
check('missing 12 s well inside, never back: lost', $s['lost'] === 1);
$s = $run(array_merge([[$plane('x3', 3, 2000)]], array_fill(0, 5, []), [[$plane('x3', 3, 2000)]]));
check('missing 5 s: not lost', $s['lost'] === 0);
$s = $run(array_merge([[$plane('x4', 9.5, 2000)]], $gone));
check('last seen near the edge (leaving): not lost', $s['lost'] === 0);
$s = $run(array_merge([[$plane('x5', 3, 300, 110, -700)]], $gone));
check('last seen at 300 ft (landing): not lost', $s['lost'] === 0);
$s = $run(array_merge([[$plane('x8', 3, 1100, 100, -600)]], $gone));
check('last seen at 1,100 ft coming down 600 ft/min (landing): not lost', $s['lost'] === 0);
$s = $run(array_merge([[$plane('x6', 3, 4900)]], $gone));
check('last seen near the altitude limit (climbing out): not lost', $s['lost'] === 0);
$s = $run(array_merge([[$plane('x7', 3, 2000)]], $gone, [[$plane('x7', 3, 2000)]], $gone));
check('lost twice: counted once', $s['lost'] === 1);
// Still listed but not heard (the receiver keeps a silent plane up to a minute, frozen): lost by when last heard.
$stale = function ($age) use ($plane) { $q = $plane('z1', 3, 2000); $q['ageSec'] = $age; return [$q]; };
$frames = [[$plane('z1', 3, 2000)]];
for ($i = 1; $i <= 15; $i++) { $frames[] = $stale($i); }
$s = $run($frames);
check('still listed but silent 15 s, well inside: lost', $s['lost'] === 1);
$frames = [[$plane('z1', 3, 2000)]];
for ($i = 1; $i <= 6; $i++) { $frames[] = $stale($i); }
$frames[] = [$plane('z1', 3, 2000)];
$s = $run($frames);
check('silent 6 s, heard again: not lost', $s['lost'] === 0);
$frames = [[$plane('z2', 3, 0, 109, -640)]];
for ($i = 1; $i <= 40; $i++) { $q = $plane('z2', 3, 0, 109, -640); $q['ageSec'] = $i; $frames[] = [$q]; }
$s = $run($frames);
check('landed and silent on the runway (frozen at 109 kn): not lost', $s['lost'] === 0);

// Every 10 s (an online service): one missed check is normal, a check and a half isn't.
$s = $run([[$plane('o1', 3, 2000)], [$plane('o1', 3, 2000)], [$plane('o1', 3, 2000)]], 5000, 10);
check('every 10 s, seen each time: not lost', $s['lost'] === 0);
$s = $run([[$plane('o2', 3, 2000)], [], [$plane('o2', 3, 2000)]], 5000, 10);
check('every 10 s, one check missed (20 s): lost', $s['lost'] === 1);

$s = $run(array_merge([[$plane('f1', 8.6, 2000, 450)]], $gone), 5000, 10);
check('every 10 s, a fast plane last seen 1.4 NM from the edge (leaving): not lost', $s['lost'] === 0);
$s = $run(array_merge([[$plane('n1', 3, 2000)]], [[['lat' => $lat + 0.05, 'lon' => $lon, 'altFt' => null, 'info' => ['hex' => 'n1']]]], $gone));
check('heard without a height for a moment: not missing then', $s['lost'] === 1);
// An outage (no check answered for 20 s): planes missing across it weren't lost, and none come back late.
@unlink($file);
$c = new AirDefenderCoverage($file, $t0);
$c->check('rx', 'R', [], $lat, $lon, 10, $t0, 1, 5000, 0.0, $L);
$c->check('rx', 'R', [$plane('u1', 3, 1000)], $lat, $lon, 10, $t0 + 1, 1, 5000, 0.0, $L);
$c->check('rx', 'R', [$plane('u1', 3, 1000), $plane('u2', 3, 3000)], $lat, $lon, 10, $t0 + 21, 1, 5000, 0.0, $L);
$s = $c->summary('rx', $t0 + 21)[0];
check('after a 20 s outage: nothing lost, nothing late', $s['lost'] === 0 && $s['late'] === 0 && $s['planes'] === 2);

// Scores and grades.
check('score: 10 planes, 1 late, 2 lost = 80', airdefender_coverage_score(10, 1, 2) === 80);
$g = airdefender_coverage_grade('rx', 'R', ['2027-01-15' => ['planes' => 9, 'late' => 0, 'lost' => 0]]);
check('9 planes: not enough yet', $g['grade'] === null && $g['planes'] === 9);
$g = airdefender_coverage_grade('rx', 'R', ['2027-01-15' => ['planes' => 12, 'late' => 0, 'lost' => 1]]);
check('12 planes, 1 lost (one day): 96, Good', $g['score'] === 96 && $g['grade'] === 'good');
$g = airdefender_coverage_grade('rx', 'R', ['2027-01-15' => ['planes' => 10, 'late' => 2, 'lost' => 2]]);
check('10 planes, 2 late, 2 lost: 70, Fair', $g['score'] === 70 && $g['grade'] === 'fair');
$g = airdefender_coverage_grade('rx', 'R', ['2027-01-15' => ['planes' => 10, 'late' => 4, 'lost' => 0]]);
check('10 planes, 4 late: 60, Limited', $g['grade'] === 'limited');
$week = [];
foreach ([[20, 0, 0], [18, 0, 1], [25, 1, 0], [15, 9, 4], [22, 0, 0]] as $i => $d) {
    $week['2027-01-' . (10 + $i)] = ['planes' => $d[0], 'late' => $d[1], 'lost' => $d[2]];
}
$g = airdefender_coverage_grade('rx', 'R', $week);
check('one bad day in five: the middle day decides, still Good', $g['grade'] === 'good' && $g['planes'] === 100 && $g['late'] === 10 && $g['lost'] === 5);
$week['2027-01-16'] = ['planes' => 2, 'late' => 2, 'lost' => 0];
$g = airdefender_coverage_grade('rx', 'R', $week);
check('a day with 2 planes is counted but not scored on its own', $g['grade'] === 'good' && $g['planes'] === 102);

// Per source: a change of source doesn't make everything late.
@unlink($file);
$c = new AirDefenderCoverage($file, $t0);
$t = $t0;
$c->check('rx', 'R', [$plane('s1', 3, 3000)], $lat, $lon, 10, $t, 1, 5000, 0.0, $L);
$t++; $c->check('fi', 'adsb.fi', [$plane('s1', 3, 3000), $plane('s2', 4, 3000)], $lat, $lon, 10, $t, 10, 5000, 0.0, $L);
$sum = $c->summary('fi', $t);
check('a change of source: nothing late, the one in use first', $sum[0]['key'] === 'fi' && $sum[0]['now'] && $sum[0]['late'] === 0 && count($sum) === 2);
// A long gap (restart, outage) doesn't make everything late either.
$t += 300; $c->check('fi', 'adsb.fi', [$plane('s3', 3, 3000)], $lat, $lon, 10, $t, 10, 5000, 0.0, $L);
check('after a 5 min gap: nothing late', $c->summary('fi', $t + 61)[0]['late'] === 0);
// Changing a limit starts over (and says so).
$t += 10;
$restarted = $c->check('fi', 'adsb.fi', [], $lat, $lon, 10, $t, 10, 4000, 0.0, '10 NM|4000 ft');
check('a changed limit starts the figures over (and says so)', $restarted && count($c->summary('fi', $t + 61)) === 1);

// Saved and read back; days older than 7 drop off; older files are dropped.
$c->save($t, true);
$c3 = new AirDefenderCoverage($file, $t);
check('saved and read back', count($c3->summary(null, $t)) === 1);
$later = $t + 8 * 86400;
$c3->check('fi', 'adsb.fi', [], $lat, $lon, 10, $later, 10, 4000, 0.0, '10 NM|4000 ft');
check('a week later the old days are gone', $c3->summary('fi', $later)[0]['planes'] === 0);
file_put_contents($file . '7', json_encode(['v' => 2, 'sources' => ['rx' => ['label' => 'R', 'days' => ['2027-01-15' => ['pop' => [27000], 'tracked' => 1]]]]]));
$c7 = new AirDefenderCoverage($file . '7', $t0);
check('the 1.20 figures are dropped', count($c7->summary(null, $t0)) === 0);

@unlink($file); @unlink($file . '7');
echo $failures ? "FAILED ($failures)\n" : "All passed\n";
exit($failures ? 1 : 0);
