<?php
/*
 * Air Defender - Copyright (C) 2026 G Hancox. Licensed under the GNU GPL v2; see LICENSE.
 *
 * Coverage near you: which planes count as appearing near the show, drop-outs, the grades, per source, and that a
 * restart or a change of source doesn't count everything in view as "appearing".
 *   php tests/test_coverage.php
 */
date_default_timezone_set('UTC');
require dirname(__DIR__) . '/scripts/airdefender_coverage.php';
$failures = 0;
function check($what, $ok) { global $failures; if (!$ok) $failures++; echo ($ok ? "ok:   " : "FAIL: ") . "$what\n"; }

$lat = 35.0; $lon = -80.0;
$nmToLat = 1 / 60.0;   // 1 NM north
$plane = function ($hex, $nmNorth, $alt, $gs = 120, $age = 0.5, $ground = false) use ($lat, $lon, $nmToLat) {
    return ['lat' => $lat + $nmNorth * $nmToLat, 'lon' => $lon, 'altFt' => $alt, 'onGround' => $ground, 'ageSec' => $age,
        'info' => ['hex' => $hex, 'gs' => $gs]];
};
$file = sys_get_temp_dir() . '/adcov_' . getmypid() . '.json';
@unlink($file);
$t0 = 1800000000;
$c = new AirDefenderCoverage($file, $t0);

// The first check after starting: everything is new, nothing counts as appearing.
$c->check('rx', 'Your receiver', [$plane('a1', 2, 1500)], $lat, $lon, 10, $t0, 1);
$s = $c->summary('rx', $t0)[0];
check('first check: nothing counted as appearing', $s['planes'] === 0 && $s['grade'] === null && $s['need'] === 10);

// Twelve planes appear 3 NM out at 300-800 ft (takeoffs), one at a time, checked every second.
$t = $t0;
for ($i = 0; $i < 12; $i++) {
    $t++;
    $c->check('rx', 'Your receiver', [$plane('p' . $i, 3, 300 + 50 * $i)], $lat, $lon, 10, $t, 1);
}
// One crossing the edge (9.5 NM of a 10 NM circle) at 30,000 ft: just crossed, not counted.
$t++;
$c->check('rx', 'Your receiver', [$plane('edge', 9.5, 30000, 450)], $lat, $lon, 10, $t, 1);
// One far outside the circle: ignored altogether.
$t++;
$c->check('rx', 'Your receiver', [$plane('far', 80, 35000, 450)], $lat, $lon, 10, $t, 1);
$s = $c->summary('rx', $t + 61)[0];
check('12 takeoffs counted, the edge-crosser and the far one not', $s['planes'] === 12);
check('middle height ~600 ft: Good', $s['popFt'] === 600 && $s['grade'] === 'good' && $s['now'] === true);
check('position age under 2 s', $s['age'] === 'under2');

// A plane on the ground counts as 0 ft.
$t++;
$c->check('rx', 'Your receiver', [$plane('gnd', 2, null, 10, 0.5, true)], $lat, $lon, 10, $t, 1);
$s = $c->summary('rx', $t + 200)[0];   // the summary is worked out at most once a minute
check('a plane first seen on the ground counts (13)', $s['planes'] === 13);

// A different source, after a gap: its first check counts nothing; then planes appear high (limited).
$t += 100;
$c->check('fi', 'adsb.fi', [$plane('q0', 3, 3000)], $lat, $lon, 10, $t, 5);
for ($i = 1; $i <= 10; $i++) {
    $t += 5;
    $c->check('fi', 'adsb.fi', [$plane('q' . $i, 3, 2800 + 20 * $i, 120, 3.0)], $lat, $lon, 10, $t, 5);
}
$all = $c->summary('fi', $t + 61);
$fi = $all[0];
check('per source: adsb.fi listed first while in use', $fi['label'] === 'adsb.fi' && $fi['now'] && count($all) === 2);
check('adsb.fi: 10 appeared, ~2,900 ft, Limited by height', $fi['planes'] === 10 && $fi['popFt'] === 2900 && $fi['grade'] === 'limited' && $fi['by'] === 'height');
check('the receiver keeps its own grade', $all[1]['label'] === 'Your receiver' && $all[1]['grade'] === 'good');

// Drop-outs: a plane well inside goes missing 15 s and comes back.
$c2 = new AirDefenderCoverage($file . '2', $t0);
$t = $t0;
$c2->check('rx', 'R', [], $lat, $lon, 10, $t, 1);
$planes = [];
for ($i = 0; $i < 10; $i++) { $planes[] = $plane('d' . $i, 2 + $i * 0.3, 200); }
$t++; $c2->check('rx', 'R', $planes, $lat, $lon, 10, $t, 1);
$t++; $c2->check('rx', 'R', array_slice($planes, 1), $lat, $lon, 10, $t, 1);   // d0 missing...
for ($k = 0; $k < 15; $k++) { $t++; $c2->check('rx', 'R', array_slice($planes, 1), $lat, $lon, 10, $t, 1); }
$t++; $c2->check('rx', 'R', $planes, $lat, $lon, 10, $t, 1);                  // ...and back after 16 s
$s = $c2->summary('rx', $t + 61)[0];
check('one of ten dropped out: 10%', $s['dropPct'] === 10 && $s['grade'] === 'fair' && $s['by'] === 'dropouts');

// Checked every 10 s (an online service): seen at every check is not a drop-out; missing one check is.
$c4 = new AirDefenderCoverage($file . '4', $t0);
$t = $t0;
$c4->check('fi', 'F', [], $lat, $lon, 10, $t, 10);
$p10 = []; for ($i = 0; $i < 10; $i++) { $p10[] = $plane('e' . $i, 2 + $i * 0.3, 2000); }
for ($k = 0; $k < 5; $k++) { $t += 10; $c4->check('fi', 'F', $p10, $lat, $lon, 10, $t, 10); }
$s = $c4->summary('fi', $t + 61)[0];
check('every 10 s, seen each time: no drop-outs', $s['dropPct'] === 0);
$t += 10; $c4->check('fi', 'F', array_slice($p10, 1), $lat, $lon, 10, $t, 10);   // e0 missed one check
$t += 10; $c4->check('fi', 'F', $p10, $lat, $lon, 10, $t, 10);                   // back (20 s gap)
$s = $c4->summary('fi', $t + 200)[0];
check('every 10 s, one check missed: a drop-out (10%)', $s['dropPct'] === 10);
@unlink($file . '4');

// Only planes inside the limits count: a 3,000 ft limit, the show at 500 ft above sea level.
$c5 = new AirDefenderCoverage($file . '5', $t0);
$t = $t0;
$lim = '3 NM|3000 ft|10 NM|500 ft|35,-80';
$c5->check('rx', 'R', [], $lat, $lon, 10, $t, 1, 3000, 500, $lim);
for ($i = 0; $i < 10; $i++) {   // ten high jets "appearing" mid-circle (patchy positions overhead): ignored
    $t++; $c5->check('rx', 'R', [$plane('j' . $i, 3, 27000, 450)], $lat, $lon, 10, $t, 1, 3000, 500, $lim);
}
$s = $c5->summary('rx', $t + 61)[0];
check('high jets over the altitude limit are left out', $s['planes'] === 0 && $s['grade'] === null);
for ($i = 0; $i < 10; $i++) {   // ten takeoffs at 800-1,250 ft above sea level: 300-750 ft above the show
    $t++; $c5->check('rx', 'R', [$plane('t' . $i, 3, 800 + 50 * $i)], $lat, $lon, 10, $t, 1, 3000, 500, $lim);
}
$s = $c5->summary('rx', $t + 200)[0];
check('takeoffs inside the limits count, height above the show (~500 ft): Good', $s['planes'] === 10 && $s['popFt'] === 500 && $s['grade'] === 'good');
$t++;
$restarted = $c5->check('rx', 'R', [], $lat, $lon, 10, $t, 1, 2000, 500, '3 NM|2000 ft|10 NM|500 ft|35,-80');
$s = $c5->summary('rx', $t + 400);
check('a changed limit starts the figures over (and says so)', $restarted && count($s) === 1 && $s[0]['planes'] === 0);
// A plane at 200 kt first seen 6 NM inside a 10 NM circle: further in than 30 s of flight (1.7 NM) + spare: counts.
// One first seen 9 NM out at 200 kt (only 1 NM in): could have just come in, doesn't.
$c6 = new AirDefenderCoverage($file . '6', $t0);
$t = $t0;
$c6->check('rx', 'R', [], $lat, $lon, 10, $t, 1);
$t++; $c6->check('rx', 'R', [$plane('m1', 4, 1500, 200)], $lat, $lon, 10, $t, 1);
$t++; $c6->check('rx', 'R', [$plane('m2', 9, 1500, 200)], $lat, $lon, 10, $t, 1);
$s = $c6->summary('rx', $t + 61)[0];
check('30 s entry margin: deep inside counts, near the edge does not', $s['planes'] === 1);
// A file from 1.20.0 (no version) is dropped.
file_put_contents($file . '7', json_encode(['sources' => ['rx' => ['label' => 'R', 'days' => [date('Y-m-d', $t0) => ['pop' => [27000], 'age' => [1, 0, 0, 0, 0], 'tracked' => 1, 'gapped' => 0]]]]]));
$c7 = new AirDefenderCoverage($file . '7', $t0);
check('the old figures (counting high jets) are dropped', count($c7->summary(null, $t0)) === 0);
foreach (['5', '6', '7'] as $n) { @unlink($file . $n); }

// Saved: only when asked to (or an hour on), and read back.
$c->save($t, true);
$c3 = new AirDefenderCoverage($file, $t);
check('saved and read back', count($c3->summary(null, $t)) === 2);
// Days older than 7 drop off.
$later = $t + 8 * 86400;
$c3->check('rx', 'Your receiver', [], $lat, $lon, 10, $later, 1);
$s = $c3->summary('rx', $later);
check('a week later the old days are gone', count($s) === 1 && $s[0]['planes'] === 0);

@unlink($file); @unlink($file . '2');
echo $failures ? "FAILED ($failures)\n" : "All passed\n";
exit($failures ? 1 : 0);
