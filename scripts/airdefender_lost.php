<?php
/*
 * An aircraft that drops out of the flight data while it is inside your limits.
 *
 * Online services only list an aircraft while a feeder can hear it, so a low one
 * in a coverage gap can vanish for a minute while it is still overhead. Treating
 * that as "it left" opened the heads with it inside. Instead, the heads stay
 * closed until it would have flown out of your limits on its last speed and
 * heading (or climbed above them), at most AIRDEFENDER_LOST_MAX_SEC; then the
 * usual hold runs. If it shows up again, it's handled as usual from there.
 *
 * Near an airport most of them are landing: below the feeders on final, and nobody hears them touch down. One that
 * was coming down holds only until it would be on the ground (its height above the show over its descent rate, as
 * the airport is usually near the show's height) plus AIRDEFENDER_LOST_LAND_MARGIN_SEC. Without the show's height
 * set, heights are above sea level, so it just holds longer.
 *
 * One last seen on the ground (counted with "Count aircraft on the ground") that drops out isn't hiding overhead: it
 * parked and shut down, or rolled out of the receiver's view. It holds only AIRDEFENDER_LOST_LAND_MARGIN_SEC; if it
 * takes off, it's heard again climbing out and handled as usual.
 */

const AIRDEFENDER_LOST_MAX_SEC = 180;   // longest it holds for one lost aircraft
const AIRDEFENDER_LOST_MIN_KT = 40;     // slower than this (or no speed/heading): hold the full time
const AIRDEFENDER_LOST_LAND_FPM = 200;  // coming down at least this fast (ft/min): taken as landing
const AIRDEFENDER_LOST_LAND_MARGIN_SEC = 20;   // extra after it would be on the ground

/* Was it coming down (so most likely landing) when it dropped out? */
function airdefender_lost_landing(array $p): bool
{
    return ($p['info']['vs'] ?? 0) <= -AIRDEFENDER_LOST_LAND_FPM && $p['altFt'] !== null;
}

/* Was it on the ground when it dropped out (counted as at ground level by airdefender_count_ground)? */
function airdefender_lost_on_ground(array $p): bool
{
    return !empty($p['ground']) || !empty($p['onGround']);
}

/* The key an aircraft is matched by from one check to the next. */
function airdefender_lost_key(array $p): string
{
    return (string) ($p['info']['hex'] ?? $p['id'] ?? '');
}

/*
 * Has the aircraft that was inside at the last check dropped out of the data? True when it is missing from this
 * answer, or listed without a height (so it can't be checked). False when it's there with a position and height,
 * inside or out (then it's handled as usual), or on the ground (it landed).
 */
function airdefender_lost_missing(array $was, array $planes): bool
{
    $key = airdefender_lost_key($was);
    foreach ($planes as $p) {
        if (airdefender_lost_key($p) === $key) {
            return empty($p['onGround']) && $p['altFt'] === null;
        }
    }
    return true;
}

/*
 * Seconds from when it was last seen inside until it would be outside your limits on its last speed, heading and
 * climb: the sooner of flying past the distance limit and climbing above the height limit, at most
 * AIRDEFENDER_LOST_MAX_SEC (and the full time when its speed or heading isn't known, or it's slow).
 */
function airdefender_lost_exit_sec(array $p, float $lat, float $lon, float $maxNm, float $maxFt): int
{
    if (airdefender_lost_on_ground($p)) {
        return AIRDEFENDER_LOST_LAND_MARGIN_SEC;   // on the ground: parked, or out of view; not overhead
    }
    $gs = $p['info']['gs'] ?? null;
    $trk = $p['track'] ?? null;
    $exit = (float) AIRDEFENDER_LOST_MAX_SEC;
    if ($gs !== null && $trk !== null && $gs >= AIRDEFENDER_LOST_MIN_KT) {
        // Flat map in nautical miles round the show; when it crosses the circle going out.
        $x = ($p['lon'] - $lon) * 60.0 * cos(deg2rad($lat));
        $y = ($p['lat'] - $lat) * 60.0;
        $v = $gs / 3600.0;
        $vx = $v * sin(deg2rad($trk));
        $vy = $v * cos(deg2rad($trk));
        $a = $vx * $vx + $vy * $vy;
        $b = 2 * ($x * $vx + $y * $vy);
        $c = $x * $x + $y * $y - $maxNm * $maxNm;
        $disc = $b * $b - 4 * $a * $c;
        if ($a > 0 && $disc >= 0) {
            $exit = min($exit, max(0.0, (-$b + sqrt($disc)) / (2 * $a)));
        }
    }
    $rate = ($p['info']['vs'] ?? 0) / 60.0;   // ft per second
    if ($rate > 0 && $p['altFt'] !== null) {
        $exit = min($exit, max(0.0, ($maxFt - (float) $p['altFt']) / $rate));
    } elseif (airdefender_lost_landing($p)) {
        // Landing: until it would be on the ground, plus a margin.
        $exit = min($exit, max(0.0, (float) $p['altFt']) / -$rate + AIRDEFENDER_LOST_LAND_MARGIN_SEC);
    }
    return (int) ceil($exit);
}
