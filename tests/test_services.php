<?php
/*
 * Air Defender - Copyright (C) 2026 G Hancox. Licensed under the GNU GPL v2; see LICENSE.
 *
 * The online services: their addresses (km for FlyItalyADSB, a box for OpenSky), which need a key, the backups in
 * the order picked, and OpenSky's answer turned into the usual shape. No FPP or network needed:
 *   php tests/test_services.php
 */
require dirname(__DIR__) . '/scripts/airdefender_feeds.php';
$failures = 0;
function check($what, $ok) { global $failures; if (!$ok) $failures++; echo ($ok ? "ok:   " : "FAIL: ") . "$what\n"; }

$u = airdefender_feed_url(AIRDEFENDER_FEED_FLYITALY, 36.15678, -86.80123, 3);
check("FlyItalyADSB: radius in km (4 NM is 8 km), location to 2 decimals: $u", $u === 'https://api.flyitalyadsb.com/v2/lat/36.16/lon/-86.80/dist/8');
$u = airdefender_feed_url(AIRDEFENDER_FEED_OPENSKY, 36.15678, -86.80123, 3);
parse_str((string) parse_url($u, PHP_URL_QUERY), $q);
check('OpenSky: a box 4 NM round the rounded location', abs($q['lamin'] - (36.16 - 4 / 60)) < 0.001 && abs($q['lamax'] - (36.16 + 4 / 60)) < 0.001
    && abs(($q['lomax'] - $q['lomin']) / 2 - 4 / (60 * cos(deg2rad(36.16)))) < 0.002);
check('adsb.fi unchanged', airdefender_feed_url(AIRDEFENDER_FEED_ADSBFI, 36.15, -86.8, 3) === 'https://opendata.adsb.fi/api/v3/lat/36.15/lon/-86.80/dist/4');

$none = airdefender_service_keys(['apiKeys' => '1']);
check('FlyItalyADSB without its key: not asked', airdefender_service_key_missing(AIRDEFENDER_FEED_FLYITALY, $none) !== null);
check('OpenSky without its client: not asked', airdefender_service_key_missing(AIRDEFENDER_FEED_OPENSKY, $none) !== null);
check('adsb.fi needs nothing', airdefender_service_key_missing(AIRDEFENDER_FEED_ADSBFI, $none) === null);
$k = airdefender_service_keys(['apiKeys' => '1', 'flyItalyKey' => ' abc ', 'openSkyClientId' => 'me-api-client', 'openSkyClientSecret' => 's3cr']);
check('keys read when API keys is ticked', $k['fia'] === 'abc' && $k['osId'] === 'me-api-client' && $k['osSecret'] === 's3cr');
check('FlyItalyADSB with its key: asked, key in X-Api-Key', airdefender_service_key_missing(AIRDEFENDER_FEED_FLYITALY, $k) === null
    && airdefender_service_headers(AIRDEFENDER_FEED_FLYITALY, $k)[0] === "X-Api-Key: abc\r\n");
$off = airdefender_service_keys(['apiKeys' => '0', 'flyItalyKey' => 'abc']);
check('API keys unticked: no key used', $off['fia'] === '' && airdefender_service_key_missing(AIRDEFENDER_FEED_FLYITALY, $off) !== null);

check('Automatic backups as before (adsb.fi -> adsb.lol)', airdefender_feed_backups(AIRDEFENDER_FEED_ADSBFI, ['auto', '']) === [AIRDEFENDER_FEED_ADSBLOL]);
check('Automatic backups as before (receiver -> adsb.fi, adsb.lol)', airdefender_feed_backups(AIRDEFENDER_FEED_RECEIVER, []) === [AIRDEFENDER_FEED_ADSBFI, AIRDEFENDER_FEED_ADSBLOL]);
check('picked order kept', airdefender_feed_backups(AIRDEFENDER_FEED_RECEIVER, [AIRDEFENDER_FEED_OPENSKY, AIRDEFENDER_FEED_ADSBFI])
    === [AIRDEFENDER_FEED_OPENSKY, AIRDEFENDER_FEED_ADSBFI]);
check('the service itself is never its own backup', airdefender_feed_backups(AIRDEFENDER_FEED_ADSBFI, [AIRDEFENDER_FEED_ADSBFI, AIRDEFENDER_FEED_FLYITALY])
    === [AIRDEFENDER_FEED_FLYITALY]);
check('the same one twice counts once', airdefender_feed_backups(AIRDEFENDER_FEED_RECEIVER, [AIRDEFENDER_FEED_ADSBLOL, AIRDEFENDER_FEED_ADSBLOL]) === [AIRDEFENDER_FEED_ADSBLOL]);
check('something not on the list is ignored', airdefender_feed_backups(AIRDEFENDER_FEED_RECEIVER, ['https://evil.example/{lat}', AIRDEFENDER_FEED_ADSBFI]) === [AIRDEFENDER_FEED_ADSBFI]);
check('a first backup of None/empty means Automatic', airdefender_feed_backups(AIRDEFENDER_FEED_ADSBLOL, ['', AIRDEFENDER_FEED_OPENSKY]) === [AIRDEFENDER_FEED_ADSBFI]);

$os = ['time' => 1000, 'states' => [
    ['a1b2c3', 'DAL123  ', 'United States', 997, 999, -86.79, 36.17, 914.4, false, 102.9, 270.0, -2.54, null, 945.0, '1200', false, 0, 0],
    ['abc001', 'N1', 'United States', 990, 999, -86.80, 36.15, null, true, 3.0, 90.0, null, null, null, null, false, 2, 0],
    ['bad', '', '', null, 999, null, null, null, false, null, null, null, null, null, null, false, 0, 0],
]];
$planes = airdefender_parse_aircraft(airdefender_opensky_to_readsb($os));
check('OpenSky: positioned ones kept (2 of 3)', count($planes) === 2);
check('OpenSky: metres to feet (geometric preferred), m/s to knots, ADS-B marked',
    abs($planes[0]['altFt'] - 3100) < 2 && $planes[0]['info']['gs'] === 200 && $planes[0]['src'] === 'adsb_icao' && $planes[0]['id'] === 'DAL123'
    && abs($planes[0]['ageSec'] - 3) < 0.01 && abs($planes[0]['track'] - 270) < 0.01);
check('OpenSky: on the ground, MLAT', $planes[1]['onGround'] && $planes[1]['src'] === 'mlat');
// Check every: each service's own pace, or the one set for it (kept in its range).
$nk = ['lol' => ''];
check('Automatic paces: receiver 1, adsb.fi 10, OpenSky 8, FlyItalyADSB 5, airplanes.live 5, adsb.lol 30 / 5 with a key',
    airdefender_pace(AIRDEFENDER_FEED_RECEIVER, $nk, []) === 1 && airdefender_pace(AIRDEFENDER_FEED_ADSBFI, $nk, []) === 10
    && airdefender_pace(AIRDEFENDER_FEED_OPENSKY, $nk, []) === 8 && airdefender_pace(AIRDEFENDER_FEED_FLYITALY, $nk, []) === 5
    && airdefender_pace(AIRDEFENDER_FEED_AIRPLANESLIVE, $nk, []) === 5 && airdefender_pace(AIRDEFENDER_FEED_ADSBLOL, $nk, []) === 30
    && airdefender_pace(AIRDEFENDER_FEED_ADSBLOL, ['lol' => 'k'], []) === 5);
check('a pace set is used', airdefender_pace(AIRDEFENDER_FEED_ADSBFI, $nk, [AIRDEFENDER_FEED_ADSBFI => 7]) === 7);
check('never faster than allowed (online 5 s)', airdefender_pace(AIRDEFENDER_FEED_ADSBFI, $nk, [AIRDEFENDER_FEED_ADSBFI => 1]) === 5);
check('never slower than 15 s', airdefender_pace(AIRDEFENDER_FEED_RECEIVER, $nk, [AIRDEFENDER_FEED_RECEIVER => 60]) === 15);
check('adsb.lol without a key stays at 30 s whatever is set', airdefender_pace(AIRDEFENDER_FEED_ADSBLOL, $nk, [AIRDEFENDER_FEED_ADSBLOL => 5]) === 30);
check('a Check every saved before 1.24 is the main service\'s', airdefender_pace_overrides(['fetchInterval' => '3'], AIRDEFENDER_FEED_RECEIVER) === [AIRDEFENDER_FEED_RECEIVER => 3]);
check('paces saved since win over it', airdefender_pace_overrides(['fetchInterval' => '3', 'paceOverrides' => 'receiver:2,' . rawurlencode(AIRDEFENDER_FEED_OPENSKY) . ':12'], AIRDEFENDER_FEED_RECEIVER)
    === ['receiver' => 2, AIRDEFENDER_FEED_OPENSKY => 12]);
check('cleared to Automatic everywhere: an empty list, not the old Check every', airdefender_pace_overrides(['fetchInterval' => '3', 'paceOverrides' => ''], AIRDEFENDER_FEED_RECEIVER) === []);
check('nothing saved: all Automatic', airdefender_pace_overrides([], AIRDEFENDER_FEED_ADSBFI) === []);

// Receiver on this FPP (taken out): read as your receiver at its own address.
check('a saved Receiver on this FPP is read as Your receiver', airdefender_effective_feed('http://localhost:8080/data/aircraft.json') === [AIRDEFENDER_FEED_RECEIVER, null]);
check('at its own address, if none was typed', airdefender_receiver_address('http://localhost/tar1090/data/aircraft.json', '') === 'http://localhost/tar1090/data/aircraft.json');
check('a typed address wins', airdefender_receiver_address('http://localhost/tar1090/data/aircraft.json', '192.168.1.5') === '192.168.1.5');
check('no longer offered in the picker', !array_key_exists('http://localhost:8080/data/aircraft.json', airdefender_feed_options()));
echo $failures ? "$failures FAILED\n" : "All passed\n";
exit($failures ? 1 : 0);
