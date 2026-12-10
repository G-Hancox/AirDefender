<?php
/*
 * Air Defender - Copyright (C) 2026 G Hancox. Licensed under the GNU GPL v2; see LICENSE.
 *
 * Receiver health: learning the quiet level, drowned out and back, a show night that can't teach it that drowned out
 * is normal, weak against the usual for the hour, Reset, saving, reading a receiver's stats.json, filling in.
 *   php tests/test_rxhealth.php
 */
date_default_timezone_set('UTC');
require dirname(__DIR__) . '/scripts/airdefender_rxhealth.php';
$failures = 0;
function check($what, $ok) { global $failures; if (!$ok) $failures++; echo ($ok ? "ok:   " : "FAIL: ") . "$what\n"; }

$file = sys_get_temp_dir() . '/adrx_' . getmypid() . '.json';
@unlink($file);

// A fixed gain (no gain figure): one quiet level, as a receiver set by hand.
$t = 1800000000;   // a reading a minute from here
$rx = new AirDefenderRxHealth($file, $t);
check('nothing to say before the first reading', $rx->summary($t) === null && $rx->due($t));
for ($i = 0; $i < 29; $i++) { $st = $rx->reading(-31.0 + ($i % 3) * 0.5, null, 280, $t += 60); }
check('learning for the first 30 minutes', $st === 'learning' && $rx->summary($t)['learnLeft'] === 1);
check('not due again within the minute', !$rx->due($t + 30) && $rx->due($t + 60));
$st = $rx->reading(-31.0, null, 280, $t += 60);
check('then normal', $st === 'normal');
check('one loud minute: still normal', $rx->reading(-17.0, null, 16, $t += 60) === 'normal');
check('two in a row: drowned out', $rx->reading(-17.3, null, 16, $t += 60) === 'drowned' && $rx->drowned());
check('says how far above usual', $rx->summary($t)['over'] >= 13);
for ($i = 0; $i < 180; $i++) { $rx->reading(-17.0, null, 16, $t += 60); }
check('3 hours of show: still drowned out (the lamps taught it nothing)', $rx->drowned() && abs($rx->expected(null) + 31) < 1.5);
check('one quiet minute: still drowned out', $rx->reading(-30.0, null, 275, $t += 60) === 'drowned');
check('two: back to normal', $rx->reading(-31.0, null, 275, $t += 60) === 'normal');

// Auto gain: quiet learned at two gains (this receiver's real figures with the lamps off).
@unlink($file);
$t = 1800000000;
$rx = new AirDefenderRxHealth($file, $t);
for ($i = 0; $i < 15; $i++) { $rx->reading(-31.4 + ($i % 2) * 0.4, 37.2, 280, $t += 60); }
for ($i = 0; $i < 15; $i++) { $rx->reading(-28.2 + ($i % 2) * 0.4, 44.5, 300, $t += 60); }
check('30 readings over two gains: judging', $rx->summary($t)['status'] === 'normal');
$e = $rx->expected(40.2);
check("a gain between them is estimated between them ($e)", $e > -31.4 && $e < -28.0);
check('at 40.2 dB, noise -30: normal', $rx->reading(-30.0, 40.2, 290, $t += 60) === 'normal' && $rx->summary($t)['over'] !== null);
$e = $rx->expected(33.8);
check("3.4 dB below the lowest learned: carried on down their slope ($e)", $e !== null && $e < -31.4 && $e > -34.5);
// This morning: auto gain dropped to 28 dB in daylight traffic, noise -38: far below anything learned, not judged.
check('auto gain down to 28 dB: no estimate', $rx->expected(28.0) === null);
$st = $rx->reading(-38.2, 28.0, 300, $t += 60);
$st = $rx->reading(-38.0, 28.0, 300, $t += 60);
check('and no false alarm: normal, the box says it is learning this gain', $st === 'normal' && $rx->summary($t)['over'] === null);
for ($i = 0; $i < 5; $i++) { $rx->reading(-38.0, 28.0, 300, $t += 60); }
check('5 quiet minutes at 28 dB: learned', abs($rx->expected(28.0) + 38) < 0.5);
// Lamps at a learned gain.
$rx->reading(-31.2, 37.2, 280, $t += 60);
check('lamps strike at 37.2 dB (-17): one minute, normal', $rx->reading(-17.3, 37.2, 16, $t += 60) === 'normal');
check('two: drowned out', $rx->reading(-17.0, 37.2, 16, $t += 60) === 'drowned');
// Auto gain backs off for the lamps to a gain far from any learned: it stays drowned out up to 10 minutes, then lets go.
$st = '';
for ($i = 0; $i < 9; $i++) { $st = $rx->reading(-22.0, 20.0, 20, $t += 60); }
check('auto gain backs off to 20 dB (unknown): still drowned out for a while', $st === 'drowned');
$st = $rx->reading(-22.0, 20.0, 20, $t += 60);
check('10 minutes it cannot judge: lets go', $st !== 'drowned');

// A jump at a gain it doesn't know: lamps striking still count.
@unlink($file);
$t = 1800000000;
$rx = new AirDefenderRxHealth($file, $t);
for ($i = 0; $i < 30; $i++) { $rx->reading(-28.2, 44.5, 300, $t += 60); }
$rx->reading(-36.0, 29.7, 250, $t += 60);
$rx->reading(-36.2, 29.7, 250, $t += 60);
check('a gain it has seen twice (not ready), steady: not judged', $rx->summary($t)['over'] === null);
check('noise leaps 18 dB at the same gain: one minute', $rx->reading(-18.0, 29.7, 16, $t += 60) !== 'drowned');
check('two: drowned out (a jump at a steady gain)', $rx->reading(-18.2, 29.7, 16, $t += 60) === 'drowned');
check('the jump did not teach the gain its level', $rx->expected(29.7) === null);
$rx->reading(-36.0, 29.7, 250, $t += 60);
check('lamps off, then two quiet minutes: back to normal', $rx->reading(-36.1, 29.7, 250, $t += 60) === 'normal');

// Weak: needs 2 days of this hour learned first.
@unlink($file);
$t = 1800000000 - (1800000000 % 86400);   // midnight
$rx = new AirDefenderRxHealth($file, $t);
for ($day = 0; $day < 3; $day++) {
    for ($m = 0; $m < 60; $m++) { $rx->reading(-31.0, null, 300, $t + $day * 86400 + $m * 60); }
}
$t += 3 * 86400;
for ($i = 0; $i < 9; $i++) { $st = $rx->reading(-31.0, null, 40, $t + $i * 60); }
check('a usual of 300/s: 9 minutes at 40/s, not yet weak', $st === 'normal');
$st = $rx->reading(-31.0, null, 40, $t + 9 * 60);
check('10 minutes: weak', $st === 'weak');
check('and the usual for the hour stays about 300', $rx->summary($t + 9 * 60)['usual'] >= 280);
$st = $rx->reading(-31.0, null, 290, $t + 10 * 60);
check('messages back: normal', $st === 'normal');
// Another hour with no history: never weak.
$st = 'normal';
for ($i = 0; $i < 15; $i++) { $st = $rx->reading(-31.0, null, 1, $t + 3 * 3600 + $i * 60); }
check('an hour with no history yet: not judged weak', $st === 'normal');

// Saved, read back; Reset starts over.
$rx->save($t + 4 * 3600, true);
$rx2 = new AirDefenderRxHealth($file, $t + 4 * 3600);
$rx2->reading(-31.0, null, 280, $t + 4 * 3600 + 60);
check('saved and read back: still knows its quiet level', $rx2->summary($t + 4 * 3600 + 60)['status'] === 'normal');
$rx2->reset($t + 4 * 3600 + 120);
$rx2->reading(-20.0, null, 50, $t + 4 * 3600 + 180);
check('Reset: learning again', $rx2->summary($t + 4 * 3600 + 180)['status'] === 'learning'
    && $rx2->summary($t + 4 * 3600 + 180)['learnLeft'] === 29);
check('nothing to say once readings are 5 minutes old', $rx2->summary($t + 4 * 3600 + 180 + 301) === null);

// A receiver's stats.json (readsb), and dump1090-fa's (messages, no messages_valid); others: null.
check('stats.json beside aircraft.json', airdefender_rx_stats_url('http://192.168.50.40:8080/data/aircraft.json') === 'http://192.168.50.40:8080/data/stats.json');
check('not an aircraft.json: no stats', airdefender_rx_stats_url('http://192.168.50.40:30047/') === null);
$readsb = '{"now":1,"gain_db":32.8,"last1min":{"start":100,"end":160,"local":{"noise":-17.3},"messages_valid":960,"messages":1000}}';
$r = airdefender_rx_parse_stats($readsb);
check('readsb: noise, gain and messages a second', $r !== null && $r[0] == -17.3 && $r[1] == 32.8 && $r[2] == 16.0);
$fa = '{"last1min":{"start":0,"end":60,"local":{"noise":-30.1},"messages":600}}';
$r = airdefender_rx_parse_stats($fa);
check('dump1090-fa (no gain figure): noise, null, messages', $r !== null && $r[0] == -30.1 && $r[1] === null && $r[2] == 10.0);
check('no noise figure: null', airdefender_rx_parse_stats('{"last1min":{"messages":5}}') === null && airdefender_rx_parse_stats('nope') === null);

// Filling in: your receiver's copy wins, only the missing ones are added (marked).
$own = [['id' => 'A', 'info' => ['hex' => 'abc123']]];
$help = [['id' => 'A-online', 'info' => ['hex' => 'ABC123']], ['id' => 'B', 'info' => ['hex' => 'def456']]];
$m = airdefender_rx_merge($own, $help);
check('filled in: own copy kept, the missing one added', count($m) === 2 && $m[0]['id'] === 'A' && $m[1]['id'] === 'B' && !empty($m[1]['filled']));

@unlink($file);
echo $failures ? "FAILED ($failures)\n" : "All passed\n";
exit($failures ? 1 : 0);
