<?php
/*
 * Air Defender - Copyright (C) 2026 G Hancox. Licensed under the GNU GPL v2; see LICENSE.
 *
 * How far round the show an online service is asked for aircraft: the limit + 1 NM with the Round radar (the lighter
 * request), 2.5 times the limit + 1 NM with Fill the card (so its corners show real traffic). No FPP needed:
 *   php tests/test_feed_radius.php
 */
require dirname(__DIR__) . '/scripts/airdefender_feeds.php';
$failures = 0;
function check($what, $ok) { global $failures; if (!$ok) $failures++; echo ($ok ? "ok:   " : "FAIL: ") . "$what\n"; }
$radius = function ($limit, $shape) {
    $url = airdefender_feed_url(AIRDEFENDER_FEED_ADSBFI, 36.15, -86.8, airdefender_feed_radius_nm($limit, $shape));
    return (int) preg_replace('#.*/dist/(\d+)$#', '$1', $url);
};
check('Round, 3 NM limit: asks for 4 NM', $radius(3, 'round') === 4);
check('Fill the card, 3 NM limit: asks for 9 NM (2.5 x 3 = 7.5, rounded up, + 1)', $radius(3, 'card') === 9);
check('Round, 15 NM limit: asks for 16 NM', $radius(15, 'round') === 16);
check('Fill the card, 15 NM limit: asks for 39 NM', $radius(15, 'card') === 39);
check('an unknown shape counts as Round', $radius(3, 'oval') === 4);
check('the location is still only sent to 2 decimal places', strpos(airdefender_feed_url(AIRDEFENDER_FEED_ADSBFI, 36.15678, -86.80123, 3), '/lat/36.16/lon/-86.80/') !== false);
echo $failures ? "$failures FAILED\n" : "All passed\n";
exit($failures ? 1 : 0);
