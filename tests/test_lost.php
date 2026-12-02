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

echo $fail ? "$fail failed\n" : "all passed\n";
exit($fail ? 1 : 0);
