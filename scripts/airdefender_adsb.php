<?php
/*
 * Air Defender - Copyright (C) 2026 G Hancox. Created by G Hancox, built with Claude.
 * Licensed under the GNU GPL v2; see LICENSE.
 *
 * Asking an ADS-B service for aircraft and reading its answer. Shared by the
 * detection loop and the settings page's Ping (Compare services), so the test
 * does exactly what the loop does.
 */

require_once(__DIR__ . '/airdefender_http.php');

const AIRDEFENDER_FEET_PER_METER = 3.28084;

// Open-Meteo's elevation lookup (Copernicus DEM, 90 m), used only when the
// owner presses Look it up in Settings.
const AIRDEFENDER_ELEVATION_URL = "https://api.open-meteo.com/v1/elevation?latitude={lat}&longitude={lon}";
const AIRDEFENDER_ELEVATION_MIN_FT = -1500;
const AIRDEFENDER_ELEVATION_MAX_FT = 15000;

/* A saved show elevation in feet, kept to a sensible range (0 if unset). */
function airdefender_clamp_elevation($value): int
{
    return is_numeric($value)
        ? (int) max(AIRDEFENDER_ELEVATION_MIN_FT, min(AIRDEFENDER_ELEVATION_MAX_FT, round((float) $value)))
        : 0;
}

/*
 * Count aircraft on the ground (off unless the user ticks it on the Limits tab): an
 * aircraft that reports being on the ground is treated as at ground level (0 ft above
 * the show) instead of being skipped, so one taxiing or waiting on a runway inside the
 * distance limit closes the heads before it takes off. 'ground' marks it for the
 * dashboard, the log and Ignore areas (which can still skip one parked in an area).
 */
function airdefender_count_ground(array $planes): array
{
    foreach ($planes as $i => $p) {
        if (!empty($p['onGround'])) {
            $planes[$i]['onGround'] = false;
            $planes[$i]['altFt'] = 0.0;
            $planes[$i]['ground'] = true;
        }
    }
    return $planes;
}

/*
 * Aircraft report their height above sea level. Subtracting the show's own
 * elevation makes 'altFt' the height above the show, which is what the
 * altitude limit means. With an elevation of 0 nothing changes.
 */
function airdefender_above_show(array $planes, float $elevationFt): array
{
    if ($elevationFt == 0) {
        return $planes;
    }
    foreach ($planes as $i => $p) {
        if ($p['altFt'] !== null) {
            $planes[$i]['altFt'] = $p['altFt'] - $elevationFt;
        }
    }
    return $planes;
}

/* Ground elevation at a point, in feet: [feet, null] or [null, error]. Asked
   to 3 decimal places (about 100 m), close enough for the ground's height. */
function airdefender_lookup_elevation(float $lat, float $lon): array
{
    $url = str_replace(['{lat}', '{lon}'], [round($lat, 3), round($lon, 3)], AIRDEFENDER_ELEVATION_URL);
    $context = stream_context_create(['http' => [
        'timeout' => 8,
        'header' => "User-Agent: FPP-AirDefender\r\nAccept: application/json\r\n",
        'ignore_errors' => true,
    ]]);
    $body = @file_get_contents($url, false, $context);
    if ($body === false) {
        return [null, "No answer from the elevation service (api.open-meteo.com). Check the FPP has internet access, or enter the elevation yourself."];
    }
    $data = json_decode($body, true);
    $meters = $data['elevation'][0] ?? null;
    if (!is_numeric($meters)) {
        $why = is_array($data) && isset($data['reason']) ? ": " . rtrim((string) $data['reason'], '. ') : '';
        return [null, "The elevation service could not answer{$why}. Enter the elevation yourself."];
    }
    return [airdefender_clamp_elevation((float) $meters * AIRDEFENDER_FEET_PER_METER), null];
}

/* "45 s", "12 min", "3 h". */
function airdefender_age_text(int $sec): string
{
    return $sec < 120 ? "{$sec} s" : ($sec < 7200 ? round($sec / 60) . " min" : round($sec / 3600) . " h");
}

/* Compass bearing in degrees (0 = north) from the show to a point. */
function airdefender_bearing(float $lat1, float $lon1, float $lat2, float $lon2): float
{
    $p1 = deg2rad($lat1);
    $p2 = deg2rad($lat2);
    $dl = deg2rad($lon2 - $lon1);
    $y = sin($dl) * cos($p2);
    $x = cos($p1) * sin($p2) - sin($p1) * cos($p2) * cos($dl);
    return fmod(rad2deg(atan2($y, $x)) + 360, 360);
}

function airdefender_distance_nm(float $lat1, float $lon1, float $lat2, float $lon2): float
{
    $earthRadiusNm = 3440.065;
    $dLat = deg2rad($lat2 - $lat1);
    $dLon = deg2rad($lon2 - $lon1);
    $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLon / 2) ** 2;
    return $earthRadiusNm * 2 * atan2(sqrt($a), sqrt(1 - $a));
}

/*
 * Aircraft list from any of the supported feed formats, with altitude
 * normalised to feet in 'altFt' (null when unknown).
 */
function airdefender_parse_aircraft($data): array
{
    if (!is_array($data)) {
        return [];
    }

    $planes = [];

    // readsb / tar1090 / dump1090 ("aircraft") and adsb.lol / adsb.fi ("ac" or "aircraft"): feet.
    $list = $data['aircraft'] ?? $data['ac'] ?? null;
    if (is_array($list)) {
        foreach ($list as $p) {
            if (!is_array($p) || !isset($p['lat'], $p['lon'])) {
                continue;
            }
            // alt_baro is the string "ground" for a plane on the ground.
            $alt = null;
            if (isset($p['alt_geom']) && is_numeric($p['alt_geom'])) {
                $alt = (float) $p['alt_geom'];
            } elseif (isset($p['alt_baro']) && is_numeric($p['alt_baro'])) {
                $alt = (float) $p['alt_baro'];
            } elseif (isset($p['altitude']) && is_numeric($p['altitude'])) {
                $alt = (float) $p['altitude'];   // older dump1090
            }
            // Direction of travel over the ground (degrees from true north), for
            // the radar; its heading when the track isn't sent.
            $track = null;
            foreach (['track', 'true_heading', 'mag_heading'] as $k) {
                if (isset($p[$k]) && is_numeric($p[$k])) {
                    $track = fmod((float) $p[$k] + 360.0, 360.0);
                    break;
                }
            }
            // For the radar's symbols and the details shown when one is clicked; only
            // what the feed sends (online services add type, name and owner from
            // their database; a home receiver may not).
            $text = function ($k) use ($p) {
                return isset($p[$k]) && is_scalar($p[$k]) && trim((string) $p[$k]) !== '' ? substr(trim((string) $p[$k]), 0, 60) : null;
            };
            $rate = $p['baro_rate'] ?? $p['geom_rate'] ?? null;
            $planes[] = [
                'id' => trim((string) ($p['flight'] ?? '')) ?: (string) ($p['hex'] ?? 'Unknown'),
                'track' => $track,
                'info' => array_filter([
                    'hex' => $text('hex'),
                    'cat' => $text('category'),
                    'type' => $text('t'),
                    'desc' => $text('desc'),
                    'reg' => $text('r'),
                    'op' => $text('ownOp'),
                    'year' => $text('year'),
                    'sq' => $text('squawk'),
                    'gs' => isset($p['gs']) && is_numeric($p['gs']) ? (int) round($p['gs']) : null,
                    'vs' => is_numeric($rate) ? (int) round($rate) : null,
                ], function ($v) { return $v !== null; }),
                'lat' => (float) $p['lat'],
                'lon' => (float) $p['lon'],
                'altFt' => $alt,
                'onGround' => ($p['alt_baro'] ?? null) === 'ground',
                // How it was positioned (adsb_icao, mlat, tisb_...): Cross-check with online counts only planes
                // that broadcast their own position, the ones a receiver can hear by itself.
                'src' => $text('type'),
                // How old its position is, in seconds (for Predictive tracking): 0 when the feed doesn't say.
                'ageSec' => min(60.0, max(0.0, (float) (is_numeric($p['seen_pos'] ?? null) ? $p['seen_pos']
                    : (is_numeric($p['seen'] ?? null) ? $p['seen'] : 0)))),
            ];
        }
    }

    return $planes;
}

/*
 * OpenSky's answer ({"time", "states": [[icao24, callsign, country, time_position, last_contact, lon, lat,
 * baro_altitude m, on_ground, velocity m/s, true_track, vertical_rate m/s, sensors, geo_altitude m, squawk, spi,
 * position_source (0 ADS-B, 1 ASTERIX, 2 MLAT, 3 FLARM), category]]}) as a readsb-style list: feet, knots, ft/min.
 */
function airdefender_opensky_to_readsb(array $json): array
{
    $now = (float) $json['time'];
    $ac = [];
    foreach (is_array($json['states']) ? $json['states'] : [] as $s) {
        if (!is_array($s) || !is_numeric($s[5] ?? null) || !is_numeric($s[6] ?? null)) {
            continue;
        }
        $m2ft = 3.28084;
        $p = ['hex' => (string) $s[0], 'flight' => trim((string) ($s[1] ?? '')), 'lat' => (float) $s[6], 'lon' => (float) $s[5],
            'type' => [0 => 'adsb_icao', 2 => 'mlat', 1 => 'other', 3 => 'other'][(int) ($s[16] ?? 0)] ?? 'other'];
        if (!empty($s[8])) {
            $p['alt_baro'] = 'ground';
        } elseif (is_numeric($s[7] ?? null)) {
            $p['alt_baro'] = (int) round($s[7] * $m2ft);
        }
        if (is_numeric($s[13] ?? null) && empty($s[8])) {
            $p['alt_geom'] = (int) round($s[13] * $m2ft);
        }
        if (is_numeric($s[9] ?? null)) {
            $p['gs'] = $s[9] * 1.94384;
        }
        if (is_numeric($s[10] ?? null)) {
            $p['track'] = (float) $s[10];
        }
        if (is_numeric($s[11] ?? null)) {
            $p['baro_rate'] = $s[11] * $m2ft * 60;
        }
        if (is_string($s[14] ?? null)) {
            $p['squawk'] = $s[14];
        }
        if (is_numeric($s[3] ?? null)) {
            $p['seen_pos'] = max(0.0, $now - (float) $s[3]);
        }
        $ac[] = $p;
    }
    return ['now' => $now, 'ac' => $ac];
}

/* Fetch and decode the feed. Returns [aircraft list, null] or [null, error]. */
/*
 * Ask a feed for aircraft: [planes, null] or [null, error]. With $maxAgeSec,
 * an answer whose "now" (when the data was written) is older than that is
 * refused: a receiver's web server goes on serving its last file after its
 * decoder stops, which would otherwise look like an empty sky.
 */
function airdefender_fetch_feed(string $url, int $maxAgeSec = 0, int $timeout = 8, string $extraHeaders = ''): array
{
    [$status, $body, $why] = airdefender_http($url, [
        'timeout' => $timeout,
        'header' => "User-Agent: FPP-AirDefender\r\nAccept: application/json\r\n" . $extraHeaders,
    ]);

    if ($status >= 520 && $status <= 526) {
        // Cloudflare's own codes: it answered, but the service's server behind it didn't.
        return [null, "ADS-B feed answered HTTP {$status} (its server isn't answering Cloudflare)"];
    }
    // The status first: a refusal or "too many requests" often comes with no body at all.
    if ($status === 401 || $status === 403) {
        return [null, "ADS-B feed refused the request (HTTP {$status}); it may need an account now. Pick another service in Settings"];
    }
    if ($status === 429) {
        return [null, "ADS-B feed says too many requests (HTTP 429); raise the fetch interval in Settings"];
    }
    if ($body === false || $body === '') {
        if ($status !== 0 && $status !== 200) {
            return [null, "ADS-B feed answered HTTP {$status} with nothing"];
        }
        return [null, "No answer from the ADS-B feed (" . ($why ?? 'no answer') . ")"];
    }
    if ($status !== 0 && $status !== 200) {
        return [null, "ADS-B feed answered HTTP {$status}"];
    }
    $json = json_decode($body, true);
    if (!is_array($json)) {
        return [null, "ADS-B feed did not return valid JSON"];
    }
    if ($maxAgeSec > 0 && isset($json['now']) && is_numeric($json['now'])) {
        $written = (float) $json['now'];
        if ($written > 1e11) {
            $written /= 1000;          // some write milliseconds
        }
        $age = (int) round(time() - $written);
        if ($age > $maxAgeSec) {
            return [null, "The receiver's data is " . airdefender_age_text($age) . " old: its decoder may have stopped, or its clock is wrong"];
        }
    }
    // OpenSky's state vectors: turned into the same shape first.
    if (array_key_exists('states', $json) && isset($json['time'])) {
        $json = airdefender_opensky_to_readsb($json);
    }
    // array_key_exists, not isset: an empty sky can come back as "ac": null.
    if (!array_key_exists('aircraft', $json) && !array_key_exists('ac', $json)) {
        return [null, "That address answered, but not with aircraft data"];
    }
    airdefender_feed_stats(airdefender_feed_counts($json));
    return [airdefender_parse_aircraft($json), null];
}

/*
 * A receiver's own numbers from its aircraft.json, for the dashboard: its running message total (readsb's
 * "messages") with the time it was written, and how many aircraft it's tracking (heard in the last minute, the way
 * tar1090 counts them). Online services leave out "messages".
 */
function airdefender_feed_counts(array $json): array
{
    $list = $json['aircraft'] ?? $json['ac'] ?? [];
    $planes = 0;
    foreach (is_array($list) ? $list : [] as $a) {
        if (is_array($a) && (float) ($a['seen'] ?? 0) <= 60) {
            $planes++;
        }
    }
    $at = isset($json['now']) && is_numeric($json['now']) ? (float) $json['now'] : null;
    return ['messages' => isset($json['messages']) && is_numeric($json['messages']) ? (float) $json['messages'] : null,
            'at' => $at !== null && $at > 1e11 ? $at / 1000 : $at, 'planes' => $planes];
}

/* The last answer's numbers (airdefender_feed_counts); set by airdefender_fetch_feed. */
function airdefender_feed_stats(?array $set = null): ?array
{
    static $last = null;
    if ($set !== null) {
        $last = $set;
    }
    return $last;
}

/*
 * Messages a second, from two answers' running totals ($prev is kept by the caller between checks). Null until there
 * are two, when the decoder restarted (the total went down) or no time passed.
 */
function airdefender_rx_rate(?array &$prev, array $now): ?int
{
    $rate = null;
    if ($prev !== null && $now['messages'] !== null && $prev['messages'] !== null && $now['at'] !== null && $prev['at'] !== null) {
        $dt = $now['at'] - $prev['at'];
        $dm = $now['messages'] - $prev['messages'];
        if ($dt > 0 && $dm >= 0) {
            $rate = (int) round($dm / $dt);
        } elseif ($dt === 0.0 && isset($prev['rate'])) {
            $rate = $prev['rate'];   // the same file again: keep the last rate
            return $rate;
        }
    }
    $prev = $now + ['rate' => $rate];
    return $rate;
}

/*
 * A feed error in a few words, for the log's summaries and "neither answered" lines: the reason, without the advice
 * after it ("No answer from the ADS-B feed (timed out after 4 s)" -> "timed out after 4 s").
 */
function airdefender_feed_reason(string $err): string
{
    if (preg_match('/^No answer from the ADS-B feed \((.+)\)$/', $err, $m)) {
        return $m[1];
    }
    if (strpos($err, 'HTTP 429') !== false) {
        return 'too many requests (HTTP 429)';
    }
    if (preg_match('/HTTP (\d{3}) with nothing/', $err, $m)) {
        return 'HTTP ' . $m[1] . ', with nothing';
    }
    if (preg_match('/HTTP (\d{3})( \([^)]*\))?/', $err, $m)) {
        return 'HTTP ' . $m[1] . ($m[2] ?? '');
    }
    if (strpos($err, 'valid JSON') !== false || strpos($err, 'not with aircraft data') !== false) {
        return 'answered with something that isn\'t flight data';
    }
    return trim(explode(';', $err)[0]);
}
