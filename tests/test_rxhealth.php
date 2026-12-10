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
$t = 1800000000;   // a reading a minute from here
$rx = new AirDefenderRxHealth($file, $t);
check('nothing to say before the first reading', $rx->summary($t) === null && $rx->due($t));

// 29 quiet readings: still learning (and not judging), the 30th: normal.
for ($i = 0; $i < 29; $i++) { $st = $rx->reading(-31.0 + ($i % 3) * 0.5, 280, $t += 60); }
check('learning for the first 30 minutes', $st === 'learning' && $rx->summary($t)['learnLeft'] === 1);
check('not due again within the minute', !$rx->due($t + 30) && $rx->due($t + 60));
$st = $rx->reading(-31.0, 280, $t += 60);
check('then normal', $st === 'normal' && abs($rx->summary($t)['quiet'] + 31) < 1);

// The show starts: noise -17 (14 dB up). One reading isn't enough, two are.
check('one loud minute: still normal', $rx->reading(-17.0, 16, $t += 60) === 'normal');
check('two in a row: drowned out', $rx->reading(-17.3, 16, $t += 60) === 'drowned' && $rx->drowned());
check('says how far above usual', $rx->summary($t)['over'] >= 13);
// Three hours of show: the quiet level doesn't learn the show's noise.
for ($i = 0; $i < 180; $i++) { $rx->reading(-17.0, 16, $t += 60); }
check('3 hours of show: still drowned out, quiet level still about -31', $rx->drowned() && $rx->summary($t)['quiet'] < -29);
// Lamps off: one quiet minute isn't enough, two clear it.
check('one quiet minute: still drowned out', $rx->reading(-30.0, 275, $t += 60) === 'drowned');
check('two: back to normal', $rx->reading(-31.0, 275, $t += 60) === 'normal');
// Auto gain moving the noise a few dB isn't interference.
for ($i = 0; $i < 5; $i++) { $st = $rx->reading(-27.5, 300, $t += 60); }
check('auto gain raising noise 3-4 dB: normal', $st === 'normal');

// Weak: needs 2 days of this hour learned first.
@unlink($file);
$t = 1800000000 - (1800000000 % 86400);   // midnight
$rx = new AirDefenderRxHealth($file, $t);
for ($day = 0; $day < 3; $day++) {
    for ($m = 0; $m < 60; $m++) { $rx->reading(-31.0, 300, $t + $day * 86400 + $m * 60); }
}
$t += 3 * 86400;
for ($i = 0; $i < 9; $i++) { $st = $rx->reading(-31.0, 40, $t + $i * 60); }
check('a usual of 300/s: 9 minutes at 40/s, not yet weak', $st === 'normal');
$st = $rx->reading(-31.0, 40, $t + 9 * 60);
check('10 minutes: weak', $st === 'weak');
check('and the usual for the hour stays about 300', $rx->summary($t + 9 * 60)['usual'] >= 280);
$st = $rx->reading(-31.0, 290, $t + 10 * 60);
check('messages back: normal', $st === 'normal');
// Another hour with no history: never weak.
$st = 'normal';
for ($i = 0; $i < 15; $i++) { $st = $rx->reading(-31.0, 1, $t + 3 * 3600 + $i * 60); }
check('an hour with no history yet: not judged weak', $st === 'normal');

// Saved, read back; Reset starts over.
$rx->save($t + 4 * 3600, true);
$rx2 = new AirDefenderRxHealth($file, $t + 4 * 3600);
$rx2->reading(-31.0, 280, $t + 4 * 3600 + 60);
check('saved and read back: still knows its quiet level', $rx2->summary($t + 4 * 3600 + 60)['status'] === 'normal');
$rx2->reset($t + 4 * 3600 + 120);
$rx2->reading(-20.0, 50, $t + 4 * 3600 + 180);
check('Reset: learning again, from the new level', $rx2->summary($t + 4 * 3600 + 180)['status'] === 'learning'
    && $rx2->summary($t + 4 * 3600 + 180)['quiet'] == -20.0);
check('nothing to say once readings are 5 minutes old', $rx2->summary($t + 4 * 3600 + 180 + 301) === null);

// A receiver's stats.json (readsb), and dump1090-fa's (messages, no messages_valid); others: null.
check('stats.json beside aircraft.json', airdefender_rx_stats_url('http://192.168.50.40:8080/data/aircraft.json') === 'http://192.168.50.40:8080/data/stats.json');
check('not an aircraft.json: no stats', airdefender_rx_stats_url('http://192.168.50.40:30047/') === null);
$readsb = '{"now":1,"gain_db":32.8,"last1min":{"start":100,"end":160,"local":{"noise":-17.3},"messages_valid":960,"messages":1000}}';
$r = airdefender_rx_parse_stats($readsb);
check('readsb: noise net of the gain, and messages a second', $r !== null && abs($r[0] + 50.1) < 0.01 && $r[1] == 16.0);
// Real readings from a receiver with auto gain: lamps off at two gains stay close; lamps on stands well clear.
$off1 = airdefender_rx_parse_stats('{"gain_db":37.2,"last1min":{"start":0,"end":60,"local":{"noise":-31.4},"messages_valid":16500}}')[0];
$off2 = airdefender_rx_parse_stats('{"gain_db":44.5,"last1min":{"start":0,"end":60,"local":{"noise":-28.2},"messages_valid":18700}}')[0];
$on = airdefender_rx_parse_stats('{"gain_db":29.7,"last1min":{"start":0,"end":60,"local":{"noise":-18.2},"messages_valid":600}}')[0];
check('auto gain from 37 to 44 dB: under 5 dB apart once the gain is taken out', abs($off1 - $off2) < 5);
check('lamps lit: 15 dB or more above lamps off', $on - max($off1, $off2) >= 15);
$fa = '{"last1min":{"start":0,"end":60,"local":{"noise":-30.1},"messages":600}}';
$r = airdefender_rx_parse_stats($fa);
check('no gain figure: the raw noise; dump1090-fa: messages', $r !== null && $r[0] == -30.1 && $r[1] == 10.0);
check('no noise figure: null', airdefender_rx_parse_stats('{"last1min":{"messages":5}}') === null && airdefender_rx_parse_stats('nope') === null);

// Filling in: your receiver's copy wins, only the missing ones are added (marked).
$own = [['id' => 'A', 'info' => ['hex' => 'abc123']]];
$help = [['id' => 'A-online', 'info' => ['hex' => 'ABC123']], ['id' => 'B', 'info' => ['hex' => 'def456']]];
$m = airdefender_rx_merge($own, $help);
check('filled in: own copy kept, the missing one added', count($m) === 2 && $m[0]['id'] === 'A' && $m[1]['id'] === 'B' && !empty($m[1]['filled']));

@unlink($file);
echo $failures ? "FAILED ($failures)\n" : "All passed\n";
exit($failures ? 1 : 0);
