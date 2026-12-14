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
check('slow mode: adsb.lol with no key', airdefender_lol_slow(AIRDEFENDER_FEED_ADSBLOL, ''));
check('no slow mode with a key', !airdefender_lol_slow(AIRDEFENDER_FEED_ADSBLOL, 'abc'));
check('no slow mode on adsb.fi, or with nothing answering', !airdefender_lol_slow(AIRDEFENDER_FEED_ADSBFI, '') && !airdefender_lol_slow(null, ''));
check('500 checks every 30 s last over 4 hours', AIRDEFENDER_LOL_FREE_PER_DAY * AIRDEFENDER_LOL_SLOW_SEC > 4 * 3600);
// Predictive looks far enough ahead for the 30 s gaps: a 250 kt plane 2.4 NM past an 8 NM limit, 3 s old data,
// heading straight in, is inside in about 32 s: before the next look in slow mode (30 s gap), so closed now; not with a 10 s one.
require_once dirname(__DIR__) . '/scripts/airdefender_predict.php';
$lat = 36.15; $lon = -86.8;
$p = ['lat' => $lat + 10.4 / 60, 'lon' => $lon, 'altFt' => 3000.0, 'track' => 180.0, 'ageSec' => 3, 'info' => ['gs' => 250.0]];
$slow = airdefender_predict_entry($p, $lat, $lon, 8.0, 5000.0, 30, 3.0);
$fast = airdefender_predict_entry($p, $lat, $lon, 8.0, 5000.0, 10, 3.0);
check('slow mode closes early for one ~32 s out (' . ($slow['s'] ?? '-') . ' s)', $slow !== null && !empty($slow['close']));
check('normal 10 s checks wait for the next look', $fast !== null && empty($fast['close']));
echo $failures ? "$failures FAILED\n" : "All passed\n";
exit($failures ? 1 : 0);
