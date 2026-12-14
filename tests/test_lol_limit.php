<?php
/*
 * Air Defender - Copyright (C) 2026 G Hancox. Licensed under the GNU GPL v2; see LICENSE.
 *
 * adsb.lol without a key: 500 checks a day, counted per adsb.lol day (from midnight UTC), and the key cleaned before
 * it goes in a request header. No FPP needed:
 *   php tests/test_lol_limit.php
 */
require dirname(__DIR__) . '/scripts/airdefender_feeds.php';
$failures = 0;
function check($what, $ok) { global $failures; if (!$ok) $failures++; echo ($ok ? "ok:   " : "FAIL: ") . "$what\n"; }

$day = 20434 * 86400;   // a midnight UTC
check('a fresh day has 500', airdefender_lol_left([], $day + 10) === 500);
$u = [];
for ($i = 0; $i < 499; $i++) { $u = airdefender_lol_count($u, $day + 3600); }
check('499 used: 1 left', airdefender_lol_left($u, $day + 3600) === 1);
$u = airdefender_lol_count($u, $day + 3601);
check('500 used: none left', airdefender_lol_left($u, $day + 3601) === 0);
check('just before midnight UTC: still none', airdefender_lol_left($u, $day + 86399) === 0);
check('midnight UTC: 500 again', airdefender_lol_left($u, $day + 86400) === 500);
check('the count starts over on a new day', airdefender_lol_count($u, $day + 86400 + 5) === ['day' => 20435, 'n' => 1]);
check('a broken saved count reads as a fresh day', airdefender_lol_left(['day' => 'x', 'n' => 'y'], $day) === 500);
check('a key keeps its own characters', airdefender_lol_key('abc-123_DEF.xyz') === 'abc-123_DEF.xyz');
check('a key can\'t carry a new header line', airdefender_lol_key("abc\r\nX-Evil: 1") === 'abcX-Evil1');
check('spaces round a pasted key go', airdefender_lol_key("  abc123 \n") === 'abc123');
check('the service picker names the limit', airdefender_feed_options()[AIRDEFENDER_FEED_ADSBLOL] === 'adsb.lol (500 a day)');
check('the log and dashboard still just say adsb.lol', airdefender_feed_label(AIRDEFENDER_FEED_ADSBLOL) === 'adsb.lol');
echo $failures ? "$failures FAILED\n" : "All passed\n";
exit($failures ? 1 : 0);
