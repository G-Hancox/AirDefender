<?php
/*
 * Air Defender - Copyright (C) 2026 G Hancox. Licensed under the GNU GPL v2; see LICENSE.
 *
 * The receiver's last IP: used when its name (like adsb-feeder.local) can't be looked up, e.g. with the router down.
 *   php tests/test_rx_ip.php
 */
require dirname(__DIR__) . '/scripts/airdefender_receiver.php';
$failures = 0;
function check($what, $ok) { global $failures; if (!$ok) $failures++; echo ($ok ? "ok:   " : "FAIL: ") . "$what\n"; }

$file = airdefender_receiver_ip_file();
$before = @file_get_contents($file);
$name = 'no-such-receiver.invalid';

[$urls, $err] = airdefender_receiver_candidates("http://{$name}:8080/data/aircraft.json");
check('name not found, nothing remembered: the usual error', $urls === [] && strpos((string) $err, "Can't find") === 0);

airdefender_receiver_known_ip($name, '192.168.50.23');
check('remembered', airdefender_receiver_known_ip($name) === '192.168.50.23');
check('an internet address is never remembered', airdefender_receiver_known_ip('x.invalid', '8.8.8.8') === null);

[$urls, $err] = airdefender_receiver_candidates("http://{$name}:8080/data/aircraft.json");
check('full address: read at the last IP', $err === null && $urls === ['http://192.168.50.23:8080/data/aircraft.json']);
check('...and says so', airdefender_receiver_via_ip() === [$name, '192.168.50.23']);
[$urls, $err] = airdefender_receiver_candidates("{$name}:8080");
check('short address: the usual paths at the last IP', $err === null && $urls && strpos($urls[0], 'http://192.168.50.23:8080/') === 0);
[$urls, $err] = airdefender_receiver_candidates('192.168.50.9:8080');
check('an IP address: used as it is', $err === null && airdefender_receiver_via_ip() === null && strpos($urls[0], 'http://192.168.50.9:8080/') === 0);

// Leave the file as it was.
if ($before === false) { @unlink($file); } else { file_put_contents($file, $before); }
exit($failures ? 1 : 0);
