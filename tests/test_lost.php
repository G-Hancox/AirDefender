<?php
/* An aircraft dropping out of the flight data inside your limits (airdefender_lost.php). php tests/test_lost.php */
require_once(__DIR__ . '/../scripts/airdefender_lost.php');

$fail = 0;
function check(string $what, bool $ok): void
{
    global $fail;
    echo ($ok ? 'ok   ' : 'FAIL ') . $what . "\n";
    if (!$ok) { $fail++; }
}

$lat = 34.685; $lon = -82.953;
$plane = function (float $dLatNm, float $dLonNm, ?float $alt, ?int $gs, ?float $trk, int $vs = 0, string $hex = 'a5a154') use ($lat, $lon) {
    return ['id' => 'N462D', 'lat' => $lat + $dLatNm / 60.0, 'lon' => $lon + $dLonNm / (60.0 * cos(deg2rad($lat))),
        'altFt' => $alt, 'onGround' => false, 'track' => $trk, 'distanceNm' => 2.07,
        'info' => array_filter(['hex' => $hex, 'gs' => $gs, 'vs' => $vs], function ($v) { return $v !== null; })];
};

// Missing or not
$was = $plane(2, 0, 1800, 150, 0);
check('missing from the answer: lost', airdefender_lost_missing($was, []));
check('listed again with a height: not lost', !airdefender_lost_missing($was, [$plane(3, 0, 1800, 150, 0)]));
check('listed without a height: lost', airdefender_lost_missing($was, [$plane(3, 0, null, 150, 0)]));
$ground = $plane(1, 0, null, 0, 0); $ground['onGround'] = true;
check('on the ground (landed): not lost', !airdefender_lost_missing($was, [$ground]));
check('a different aircraft listed: still lost', airdefender_lost_missing($was, [$plane(3, 0, 1800, 150, 0, 0, 'abc123')]));
$noHex = $was; unset($noHex['info']['hex']);
check('no hex: matched by its id', !airdefender_lost_missing($noHex, [$noHex]));

// When it would be outside
$t = airdefender_lost_exit_sec($plane(2, 0, 1800, 150, 0), $lat, $lon, 8, 3000);      // 2 NM north going north, 150 kt
check("2 NM out going away at 150 kt, 8 NM limit: about 144 s ($t)", $t >= 142 && $t <= 146);
$t = airdefender_lost_exit_sec($plane(2, 0, 1800, 150, 180), $lat, $lon, 8, 3000);    // heading across the show
check("2 NM out heading over the show: about 240 s, capped at 180 ($t)", $t === AIRDEFENDER_LOST_MAX_SEC);
$t = airdefender_lost_exit_sec($plane(2, 0, 1800, 150, 0, 1200), $lat, $lon, 8, 3000); // climbing 1200 ft/min: 1200 ft to go
check("climbing out the top first: 60 s ($t)", $t === 60);
$t = airdefender_lost_exit_sec($plane(2, 0, 1800, null, null), $lat, $lon, 8, 3000);
check("no speed or heading: the full time ($t)", $t === AIRDEFENDER_LOST_MAX_SEC);
$t = airdefender_lost_exit_sec($plane(2, 0, 1800, 30, 0), $lat, $lon, 8, 3000);
check("slow (30 kt): the full time ($t)", $t === AIRDEFENDER_LOST_MAX_SEC);
$t = airdefender_lost_exit_sec($plane(7.9, 0, 1800, 150, 0), $lat, $lon, 8, 3000);
check("right at the edge going out: a few seconds ($t)", $t >= 0 && $t <= 4);

// Landing: coming down when it dropped out
$t = airdefender_lost_exit_sec($plane(2, 0, 800, 90, 180, -600), $lat, $lon, 8, 3000);   // 800 ft, down 600 ft/min
check("landing, 800 ft coming down 600 ft/min: on the ground in 80 s + 20 ($t)", $t === 100);
check('coming down 600 ft/min: landing', airdefender_lost_landing($plane(2, 0, 800, 90, 180, -600)));
check('coming down 100 ft/min (level-ish): not landing', !airdefender_lost_landing($plane(2, 0, 800, 90, 180, -100)));
$t = airdefender_lost_exit_sec($plane(2, 0, 800, 90, 180, -100), $lat, $lon, 8, 3000);
check("level-ish: held until it would be outside, as before ($t)", $t === AIRDEFENDER_LOST_MAX_SEC);
$t = airdefender_lost_exit_sec($plane(2, 0, -50, 90, 180, -500), $lat, $lon, 8, 3000);   // airport a bit below the show
check("below the show's height, coming down: just the margin ($t)", $t === AIRDEFENDER_LOST_LAND_MARGIN_SEC);
$t = airdefender_lost_exit_sec($plane(2, 0, 3000, 120, 0, -300), $lat, $lon, 8, 9000);   // high and slow descent, flying away
check("high and coming down slowly, flying out: whichever is sooner ($t)", $t <= 180 && $t >= 140);

// On the ground (counted at ground level, as airdefender_count_ground marks it): parked or out of view, not overhead.
$taxi = $plane(2, 0, 0, 12, 90); $taxi['ground'] = true;
$t = airdefender_lost_exit_sec($taxi, $lat, $lon, 8, 3000);
check("taxiing at 12 kt, drops out on the ground: just the margin ($t)", $t === AIRDEFENDER_LOST_LAND_MARGIN_SEC && airdefender_lost_on_ground($taxi));
$parked = $plane(2, 0, 0, null, null); $parked['ground'] = true;
$t = airdefender_lost_exit_sec($parked, $lat, $lon, 8, 3000);
check("parked, no speed: just the margin, not the full hold ($t)", $t === AIRDEFENDER_LOST_LAND_MARGIN_SEC);
$t = airdefender_lost_exit_sec($plane(2, 0, 0, 12, 90), $lat, $lon, 8, 3000);
check("in the air at 0 ft above the show, slow, not marked on the ground: the full hold as before ($t)", $t === AIRDEFENDER_LOST_MAX_SEC);

echo $fail ? "$fail failed\n" : "all passed\n";
exit($fail ? 1 : 0);
