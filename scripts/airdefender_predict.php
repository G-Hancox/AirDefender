<?php
/*
 * Air Defender - Copyright (C) 2026 G Hancox. Created by G Hancox, built with Claude.
 * Licensed under the GNU GPL v2; see LICENSE.
 *
 * Predictive tracking (its own settings tab, off unless ticked). From each aircraft's position, speed, direction and
 * climb, and how old that position is, this works out whether and when it will be inside the limits.
 *   - Watching: aircraft out to "Watch out to" past the limit (0.5 to 3 NM) that will be inside within a minute if they
 *     keep going are tracked: the radar draws a dashed line to where they'd cross in.
 *   - Closing early: one that will be inside within the time the flight data is behind plus one check (at most 30 s,
 *     or the gap plus 15 s in adsb.lol's slow mode;
 *     an online service is often 5 to 15 s behind, a receiver a second or two) closes the heads now, since by the
 *     next look it would already be inside.
 *
 * Only for aircraft that are moving (40 knots or more) and say which way: a hovering helicopter changes direction too
 * often to predict. Only ever closes early: the all clear works exactly as before. A few multiplications per aircraft,
 * in memory: nothing is written.
 */
require_once(__DIR__ . '/airdefender_adsb.php');

const AIRDEFENDER_PREDICT_MIN_KT = 40;     // slower than this isn't predicted
const AIRDEFENDER_PREDICT_MAX_SEC = 30;    // closes early for no more than this far ahead
const AIRDEFENDER_PREDICT_WATCH_SEC = 60;  // tracked (dashed line) when inside within this, if it keeps going
const AIRDEFENDER_PREDICT_MARGIN_SEC = 2;  // the heads' own time to close, and the check itself

/*
 * When one aircraft will be inside the limits: null if not tracked, else ['s' => seconds from now (0: should be
 * inside already), 'nm' and 'brg' => where it crosses in, from the show, 'close' => true if it closes the heads now].
 * $p is a parsed aircraft with its height above the show (altFt); $watchNm how far past the limit to watch.
 */
function airdefender_predict_entry(array $p, float $lat, float $lon, float $maxNm, float $maxFt, int $checkSec,
                                   float $watchNm = 1.0): ?array
{
    $gs = $p['info']['gs'] ?? null;
    $trk = $p['track'] ?? null;
    if (!empty($p['onGround']) || isset($p['ignored']) || $p['altFt'] === null || $gs === null || $trk === null
        || $gs < AIRDEFENDER_PREDICT_MIN_KT) {
        return null;
    }
    // At most 30 s ahead; with the longer gaps of adsb.lol's slow mode (30 s), the gap plus 15 s.
    $maxAhead = max((float) AIRDEFENDER_PREDICT_MAX_SEC, $checkSec + 15.0);
    $age = min($maxAhead, max(0.0, (float) ($p['ageSec'] ?? 0)));
    $closeAhead = min($maxAhead, $age + $checkSec + AIRDEFENDER_PREDICT_MARGIN_SEC);
    $watchAhead = $age + AIRDEFENDER_PREDICT_WATCH_SEC;

    // Flat map in nautical miles round the show (exact enough over a few miles); time from when it was at $p.
    $x = ($p['lon'] - $lon) * 60.0 * cos(deg2rad($lat));
    $y = ($p['lat'] - $lat) * 60.0;
    if ($x * $x + $y * $y > ($maxNm + $watchNm) ** 2) {
        return null;   // further out than it watches
    }
    $v = $gs / 3600.0;
    $vx = $v * sin(deg2rad($trk));
    $vy = $v * cos(deg2rad($trk));

    // Inside the distance between $in and $out (seconds).
    $a = $vx * $vx + $vy * $vy;
    $b = 2 * ($x * $vx + $y * $vy);
    $c = $x * $x + $y * $y - $maxNm * $maxNm;
    $disc = $b * $b - 4 * $a * $c;
    if ($disc < 0) {
        return null;   // passes by outside
    }
    $in = (-$b - sqrt($disc)) / (2 * $a);
    $out = (-$b + sqrt($disc)) / (2 * $a);

    // Under the height limit between $low and $high, from its climb (ft/min; level when not sent).
    $rate = ($p['info']['vs'] ?? 0) / 60.0;
    $alt = (float) $p['altFt'];
    if ($alt <= $maxFt) {
        $low = 0.0;
        $high = $rate > 0 ? ($maxFt - $alt) / $rate : INF;
    } elseif ($rate < 0) {
        $low = ($alt - $maxFt) / -$rate;
        $high = INF;
    } else {
        return null;   // above the limit and not coming down
    }

    $from = max(0.0, $in, $low);
    $to = min($out, $high, $watchAhead);
    if ($from > $to) {
        return null;
    }
    $ex = $x + $vx * $from;
    $ey = $y + $vy * $from;
    return [
        's' => (int) max(0, round($from - $age)),
        'nm' => round(sqrt($ex * $ex + $ey * $ey), 2),
        'brg' => (int) round(fmod(rad2deg(atan2($ex, $ey)) + 360.0, 360.0)) % 360,
        'close' => $from <= $closeAhead,
    ];
}

/* Mark each aircraft predicted to come inside ('pred', see above), for the radar's dashed lines and the trigger. */
function airdefender_predict_all(array $planes, float $lat, float $lon, float $maxNm, float $maxFt, int $checkSec,
                                 float $watchNm = 1.0): array
{
    foreach ($planes as $i => $p) {
        if (airdefender_distance_nm($lat, $lon, $p['lat'], $p['lon']) <= $maxNm && $p['altFt'] !== null && $p['altFt'] <= $maxFt) {
            continue;   // already inside: the normal check closes the heads
        }
        $e = airdefender_predict_entry($p, $lat, $lon, $maxNm, $maxFt, $checkSec, $watchNm);
        if ($e !== null) {
            $planes[$i]['pred'] = $e;
        }
    }
    return $planes;
}

/* The aircraft that closes the heads early (inside soonest), with its distance now, or null. */
function airdefender_find_predicted(float $lat, float $lon, array $planes): ?array
{
    $best = null;
    foreach ($planes as $p) {
        if (!empty($p['pred']['close']) && ($best === null || $p['pred']['s'] < $best['pred']['s'])) {
            $best = $p + ['distanceNm' => round(airdefender_distance_nm($lat, $lon, $p['lat'], $p['lon']), 2)];
        }
    }
    return $best;
}

/*
 * Tonight's count for the dashboard (only with Predictive tracking on, on a Player): how many times Predictive
 * tracking closed the heads early, how many of those an aircraft really came inside during, and how many were false
 * (nothing came inside before the heads opened again), with how long those lasted. Kept in the loop's memory, never
 * written to the SD card; it starts again at midnight each day (FPP's clock, so the date matches the calendar) and
 * after a restart. $insideNow: an aircraft is inside the limits at the latest check.
 */
function airdefender_predict_stats(array $st, bool $wasSafe, bool $safe, string $reason, ?array $trigger, bool $insideNow,
                                   int $now): array
{
    $night = date('Y-m-d', $now);
    if (($st['night'] ?? null) !== $night) {
        $st = ['night' => $night, 'early' => 0, 'in' => 0, 'false' => 0, 'falseSec' => 0];
    }
    if (!$wasSafe && $safe && $reason === 'aircraft' && isset($trigger['pred'])) {
        $st['open'] = ['at' => $now, 'in' => $insideNow];
        $st['early']++;
    }
    if (isset($st['open']) && $insideNow) {
        $st['open']['in'] = true;
    }
    if (isset($st['open']) && $wasSafe && !$safe) {
        if ($st['open']['in']) {
            $st['in']++;
        } else {
            $st['false']++;
            $st['falseSec'] += $now - $st['open']['at'];
        }
        unset($st['open']);
    }
    return $st;
}

/* What the dashboard shows: Predicted, Confirmed, False alarms (and their average length in seconds), and the night. */
function airdefender_predict_stats_report(array $st): array
{
    return [
        'night' => (string) ($st['night'] ?? ''),   // the show night's date (FPP's clock), Y-m-d
        'early' => (int) ($st['early'] ?? 0),
        'in' => (int) ($st['in'] ?? 0),
        'false' => (int) ($st['false'] ?? 0),
        'falseSec' => !empty($st['false']) ? (int) round($st['falseSec'] / $st['false']) : 0,
    ];
}
