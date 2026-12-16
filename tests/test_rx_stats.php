<?php
/*
 * Air Defender - Copyright (C) 2026 G Hancox. Licensed under the GNU GPL v2; see LICENSE.
 *
 * Your receiver's numbers on the dashboard: messages a second and aircraft it's tracking.
 *   php tests/test_rx_stats.php
 */
require dirname(__DIR__) . '/scripts/airdefender_adsb.php';
$failures = 0;
function check($what, $ok) { global $failures; if (!$ok) $failures++; echo ($ok ? "ok:   " : "FAIL: ") . "$what\n"; }

$json = ['now' => 1000.0, 'messages' => 50000, 'aircraft' => [['hex' => 'a', 'seen' => 1], ['hex' => 'b', 'seen' => 59], ['hex' => 'c', 'seen' => 200]]];
$c = airdefender_feed_counts($json);
check('tracking: heard in the last minute (2 of 3)', $c['planes'] === 2 && $c['messages'] === 50000.0 && $c['at'] === 1000.0);
check('online service (no messages): null', airdefender_feed_counts(['now' => 1, 'ac' => []])['messages'] === null);
check('"now" in milliseconds', airdefender_feed_counts(['now' => 1000000000000, 'aircraft' => []])['at'] === 1000000000.0);

$prev = null;
check('first answer: no rate yet', airdefender_rx_rate($prev, $c) === null);
$c2 = ['messages' => 50000 + 2 * 312, 'at' => 1002.0, 'planes' => 2];
check('two answers 2 s apart, 624 messages: 312 msg/s', airdefender_rx_rate($prev, $c2) === 312);
check('the same file again: keeps 312', airdefender_rx_rate($prev, $c2) === 312);
$c3 = ['messages' => 10, 'at' => 1003.0, 'planes' => 2];
check('decoder restarted (total went down): no rate', airdefender_rx_rate($prev, $c3) === null);
check('then counts again', airdefender_rx_rate($prev, ['messages' => 410, 'at' => 1004.0, 'planes' => 2]) === 400);
exit($failures ? 1 : 0);
