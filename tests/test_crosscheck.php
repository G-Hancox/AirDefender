<?php
/*
 * Air Defender - Copyright (C) 2026 G Hancox. Licensed under the GNU GPL v2; see LICENSE.
 *
 * Cross-check with online: your receiver's planes against the online service's near you; what counts (near, in the
 * air, ADS-B, fresh), the 5-minute window, too few to tell, missing many and back (no flicker), filling in.
 *   php tests/test_crosscheck.php
 */
require dirname(__DIR__) . '/scripts/airdefender_crosscheck.php';
$failures = 0;
function check($what, $ok) { global $failures; if (!$ok) $failures++; echo ($ok ? "ok:   " : "FAIL: ") . "$what\n"; }

$lat = 35.0; $lon = -80.0;
// A plane $nm north of the show.
$pl = function ($hex, $nm, $extra = []) use ($lat, $lon) {
    return $extra + ['lat' => $lat + $nm / 60.0, 'lon' => $lon, 'altFt' => 3000, 'onGround' => false, 'ageSec' => 1,
        'src' => 'adsb_icao', 'info' => ['hex' => $hex]];
};
$many = function ($n, $prefix = 'a') use ($pl) {
    $out = [];
    for ($i = 0; $i < $n; $i++) { $out[] = $pl($prefix . str_pad((string) $i, 5, '0', STR_PAD_LEFT), 2 + $i * 0.3); }
    return $out;
};
$t = 1800000000;

$xc = new AirDefenderCrossCheck();
check('nothing to say before the first look', $xc->summary($t) === null && $xc->due($t));
$online = $many(15);
$own = array_slice($online, 0, 14);
check('14 of 15: catching nearly all', $xc->look($own, $online, $lat, $lon, 10, $t) === 'good');
$s = $xc->summary($t);
check('says 14 of 15, just started', $s['caught'] === 14 && $s['total'] === 15 && $s['pct'] === 93 && $s['starting']);
check('next look in a minute', !$xc->due($t + 59) && $xc->due($t + 60));
check('no longer "just started" after 3 minutes', !$xc->summary($t + 181)['starting']);

// What counts.
$xc = new AirDefenderCrossCheck();
$online = $many(5);
$online[] = $pl('low015', 15, ['altFt' => 1200]);                // past the 10 NM, under the cone (1,500 ft at 15 NM)
$online[] = $pl('cone15', 15);                                   // past the 10 NM, 3,000 ft: in the cone, counted
$online[] = $pl('far030', 30, ['altFt' => 35000]);               // past 25 NM: never
$online[] = $pl('mlat01', 3, ['src' => 'mlat']);                 // placed by MLAT
$online[] = $pl('gnd001', 3, ['onGround' => true]);              // on the ground
$online[] = $pl('old001', 3, ['ageSec' => 45]);                  // position 45 s old
$online[] = $pl('tisb01', 3, ['src' => 'tisb_icao']);            // TIS-B
$online[] = $pl('unk001', 3, ['src' => null]);                   // the service doesn't say: counted
$online[] = $pl('high01', 3, ['altFt' => 35000]);                // a jet overhead, far above the limit
$online[] = $pl('near01', 3, ['altFt' => 5900]);                 // just above a 5,000 ft limit (within 1,000)
$online[] = $pl('noalt1', 3, ['altFt' => null]);                 // no height
$xc->look($many(5), $online, $lat, $lon, 10, $t, 5000.0, 0.0);
$s = $xc->summary($t);
check('near below the limit + 1,000 ft, or in the cone; airborne, ADS-B (or unknown), fresh: 5 of 8', $s['total'] === 8 && $s['caught'] === 5);
$xc2 = new AirDefenderCrossCheck();
$xc2->look($many(5), [$pl('hi1', 3, ['altFt' => 6800])], $lat, $lon, 10, $t, 5000.0, 1000.0);
check('heights above the show: 6,800 ft at a 1,000 ft show is 5,800 above: counted', $xc2->summary($t)['total'] === 1);
$staleOwn = $many(5); $staleOwn[0]['ageSec'] = 40;
$xc->look($staleOwn, $many(5), $lat, $lon, 10, $t + 60);
check('your receiver\'s own position 40 s old: not caught', $xc->summary($t + 60)['caught'] === 4);
$mixed = $many(5); foreach ($mixed as &$m) { $m['info']['hex'] = strtoupper($m['info']['hex']); } unset($m);
$xc->look($mixed, $many(5), $lat, $lon, 10, $t + 120);
check('matched by ICAO address, any letter case', $xc->summary($t + 120)['caught'] === 5);

// The cone past your limits: 100 ft per NM above the show, out to 25 NM.
check('cone: inside the limits, up to the limit + 1,000 ft', airdefender_xc_counts(5, 5900, 8, 5000) && !airdefender_xc_counts(5, 6100, 8, 5000));
check('cone: 20 NM needs 2,000 ft', airdefender_xc_counts(20, 2000, 8, 5000) && !airdefender_xc_counts(20, 1900, 8, 5000));
check('cone: a jet at 25 NM counts, past 25 NM nothing does', airdefender_xc_counts(25, 35000, 8, 5000) && !airdefender_xc_counts(25.5, 35000, 8, 5000));
check('cone: limits wider than 25 NM keep their own rule', airdefender_xc_counts(30, 3000, 30, 5000));
check('asks the service out to 25 NM, or the feed\'s radius if wider', airdefender_xc_ask_nm(10) == 25 && airdefender_xc_ask_nm(40) == 40);

// The real numbers from a drowned-out evening: with the lamps off the receiver heard 86 planes, with them lit 22. A sky
// like that within 25 NM (most of it past an 8 NM limit): lamps off it catches nearly
// all; lit, it hears only the nearest and loudest quarter, and that has to read Missing many.
$sky = [];
for ($i = 0; $i < 24; $i++) {
    $nm = 1 + $i;   // 1 to 24 NM
    $sky[] = $pl('s' . str_pad((string) $i, 5, '0', STR_PAD_LEFT), $nm, ['altFt' => 3000 + $nm * 400]);
}
$xcOff = new AirDefenderCrossCheck(); $xcLit = new AirDefenderCrossCheck(); $tt = $t;
$heard = array_slice($sky, 0, 22);   // lamps off: all but the two furthest
$lit = array_slice($sky, 0, 6);      // lamps lit: the nearest quarter
for ($i = 0; $i < 5; $i++) { $tt += 60; $off = $xcOff->look($heard, $sky, $lat, $lon, 8, $tt, 5000.0, 856.0); $on = $xcLit->look($lit, $sky, $lat, $lon, 8, $tt, 5000.0, 856.0); }
check("lamps off: catching nearly all ({$xcOff->summary($tt)['pct']}%)", $off === 'good');
check("lamps lit: missing many ({$xcLit->summary($tt)['pct']}%)", $on === 'many');
// With only the limits (no ring) the same evening would have had nothing to judge.
$xcOld = new AirDefenderCrossCheck();
$inside = array_values(array_filter($sky, function ($p) use ($lat) { return ($p['lat'] - $lat) * 60 <= 8; }));
check('the ring gives it planes to judge: ' . count($sky) . ' in the cone against ' . count($inside) . ' inside 8 NM', count($sky) > count($inside));

// Too few to tell: 2 planes, 0 caught, isn't "missing many".
$xc = new AirDefenderCrossCheck();
check('0 of 2 planes: too few to tell', $xc->look([], $many(2), $lat, $lon, 10, $t) === 'few');
check('0 of 0 at 2 AM: too few to tell', $xc->look([], [], $lat, $lon, 10, $t + 60) === 'few');
$xc = new AirDefenderCrossCheck();
check('3 of 3 late at night: catching nearly all', $xc->look($many(3), $many(3), $lat, $lon, 10, $t + 120) === 'good');

// One plane near you over several minutes, caught some minutes and not others: too few, not missing many.
$xc = new AirDefenderCrossCheck();
$one = $many(1); $tt = 1800000000; $st = '';
foreach ([true, false, true, false, false, true] as $caughtIt) { $st = $xc->look($caughtIt ? $one : [], $one, $lat, $lon, 10, $tt += 60); }
check('one plane, missed some minutes: too few to tell (no flip to missing many)', $st === 'few' && !$xc->missingMany());
$two = $many(2); $st = '';
for ($i = 0; $i < 6; $i++) { $st = $xc->look([], $two, $lat, $lon, 10, $tt += 60); }
check('two planes, both missed for 6 minutes: still too few to tell', $st === 'few');

// The lamps strike: 4 of 15. Missing many, looked at every 10 s while it lasts, and no flicker on the way back.
$xc = new AirDefenderCrossCheck();
$t = 1800000000;
for ($i = 0; $i < 5; $i++) { $xc->look($many(15), $many(15), $lat, $lon, 10, $t += 60); }
check('15 of 15 for 5 minutes: good', $xc->summary($t)['status'] === 'good' && !$xc->missingMany());
$st = '';
for ($i = 0; $i < 5; $i++) { $st = $xc->look($many(4), $many(15), $lat, $lon, 10, $t += 60); }
check('lamps on, 4 of 15: missing many', $st === 'many' && $xc->missingMany());
check('while missing many: looks every 10 s (to fill in)', !$xc->due($t + 9) && $xc->due($t + 10));
$st = $xc->look($many(9), $many(15), $lat, $lon, 10, $t += 10);
check('one look at 9 of 15 in a window of mostly 4s: still missing many', $st === 'many');
$t += 300;
$st = $xc->look($many(8), $many(15), $lat, $lon, 10, $t);
check('a window of 8 of 15 (53%): still missing many (needs 60% to clear)', $st === 'many');
$st = $xc->look($many(15), $many(15), $lat, $lon, 10, $t += 10);
check('lamps off, 15 of 15: back (77% over the window: missing some)', $st === 'some');
for ($i = 0; $i < 6; $i++) { $st = $xc->look($many(15), $many(15), $lat, $lon, 10, $t += 60); }
check('and after 5 minutes: catching nearly all', $st === 'good');
// Missing some: 12 of 15 (80%).
for ($i = 0; $i < 6; $i++) { $st = $xc->look($many(12), $many(15), $lat, $lon, 10, $t += 60); }
check('12 of 15: missing some', $st === 'some' && !$xc->missingMany());
// The service doesn't answer: try again in 10 s; nothing changes.
$xc->skip($t);
check('no answer from the service: try again in 10 s', $xc->due($t + 10) && !$xc->due($t + 9));
// A change of source or limits starts it over.
$xc->clear();
check('cleared: nothing to say', $xc->summary($t) === null && $xc->due($t));

// Filling in: your receiver's copy wins, only the missing ones are added (marked).
$own = [['id' => 'A', 'info' => ['hex' => 'abc123']]];
$help = [['id' => 'A-online', 'info' => ['hex' => 'ABC123']], ['id' => 'B', 'info' => ['hex' => 'def456']]];
$m = airdefender_xc_merge($own, $help);
check('filled in: own copy kept, the missing one added', count($m) === 2 && $m[0]['id'] === 'A' && $m[1]['id'] === 'B' && !empty($m[1]['filled']));
$help2 = [$pl('near99', 5), $pl('far099', 20)];
$m = airdefender_xc_merge([], $help2, $lat, $lon, 11);
check('filled in only inside the feed\'s own area: the 20 NM one is only for judging', count($m) === 1 && $m[0]['info']['hex'] === 'near99');

echo $failures ? "FAILED ($failures)\n" : "All passed\n";
exit($failures ? 1 : 0);
