<?php
/*
 * Air Defender - Copyright (C) 2026 G Hancox. Created by G Hancox, built with Claude.
 * Licensed under the GNU GPL v2; see LICENSE.
 *
 * Cross-check with online: is your own receiver missing planes? Once a minute the backup service is asked which
 * planes it sees near you, and Air Defender counts how many of them your receiver has too (each plane by its ICAO
 * address). That answers the question directly, whatever the cause (interference such as moving head lamps, a loose
 * cable, a failing dongle), with nothing to learn: it works from the first minute, and how busy the sky is doesn't
 * matter (3 of 3 at 2 AM is as good as 95 of 100 in the afternoon).
 *
 * Counted fairly:
 *   - Near you only: your distance limit plus Predictive tracking's watch, and your altitude limit plus 1,000 ft
 *     (above the show). The planes that matter to the show; far-off ones behind hills aren't your receiver's job,
 *     and high jets overhead are the easiest of all to hear, so counting them would hide the planes being missed.
 *     Fewer planes to compare, so late at night it says "too few to tell" more often: honest, and little to miss.
 *   - Only planes in the air that broadcast their own position (ADS-B). The services also place some planes by
 *     comparing several receivers (MLAT), which no single receiver can do.
 *   - Positions heard in the last 30 seconds, on both sides.
 *   - Over the last 5 minutes, so one odd minute doesn't flip it. Fewer than 3 different planes near you at once
 *     (in any look in that time): too few to tell.
 *
 * Catching nearly all: 85% or more. Missing some: 50 to 84%. Missing many: under 50% (and it stays Missing many until
 * 60% or more, so it doesn't flicker). While it's missing many, the loop asks the online service every 10 s and fills
 * in the planes your receiver doesn't have (your receiver's copy of a plane wins); FPP warns (src/AdWarnings.h).
 * Kept in memory only: nothing is written to the SD card.
 */

const AIRDEFENDER_XC_EVERY_SEC = 60;       // a look a minute
const AIRDEFENDER_XC_FILL_SEC = 10;        // while missing many: often enough to fill in
const AIRDEFENDER_XC_WINDOW_SEC = 300;     // judged over the last 5 minutes
const AIRDEFENDER_XC_MIN_PLANES = 3;       // fewer in the window: too few to tell
const AIRDEFENDER_XC_FRESH_SEC = 30;       // positions heard this recently count
const AIRDEFENDER_XC_GOOD = 0.85;          // catching nearly all from here
const AIRDEFENDER_XC_MANY = 0.50;          // missing many under this
const AIRDEFENDER_XC_MANY_CLEAR = 0.60;    // and until back to this
const AIRDEFENDER_XC_STARTING_SEC = 180;   // the first few minutes: "just started"
const AIRDEFENDER_XC_ABOVE_FT = 1000;      // counted up to this far above the altitude limit (could come down into it)

class AirDefenderCrossCheck
{
    private $samples = [];     // [at, caught, total]
    private $status = null;    // good | some | many | few
    private $startedAt = null;
    private $nextAt = 0;
    private $last = null;      // [caught, total] of the latest look

    /* Time for the next look? Every minute, every 10 s while it's missing many (to fill in). */
    public function due(int $now): bool
    {
        return $now >= $this->nextAt;
    }

    /* The online service didn't answer: try again at the next check's pace. */
    public function skip(int $now): void
    {
        $this->nextAt = $now + AIRDEFENDER_XC_FILL_SEC;
    }

    /*
     * One look: $own (your receiver's planes) against $online (the service's), within $nearNm of the show and up to
     * $maxFt above it (heights as the services give them, above sea level: $elevationFt is the show's). Returns the
     * status.
     */
    public function look(array $own, array $online, float $lat, float $lon, float $nearNm, int $now,
        float $maxFt = 1e9, float $elevationFt = 0.0): ?string
    {
        $this->startedAt = $this->startedAt ?? $now;
        $mine = [];
        foreach ($own as $p) {
            $hex = strtolower((string) ($p['info']['hex'] ?? ''));
            if ($hex !== '' && isset($p['lat'], $p['lon']) && ($p['ageSec'] ?? 0) <= AIRDEFENDER_XC_FRESH_SEC) {
                $mine[$hex] = true;
            }
        }
        $caught = $total = 0;
        foreach ($online as $p) {
            $hex = strtolower((string) ($p['info']['hex'] ?? ''));
            if ($hex === '' || !isset($p['lat'], $p['lon']) || !empty($p['onGround']) || !empty($p['ground'])
                || ($p['ageSec'] ?? 0) > AIRDEFENDER_XC_FRESH_SEC || !airdefender_xc_broadcasts($p)
                || !is_numeric($p['altFt'] ?? null) || (float) $p['altFt'] - $elevationFt > $maxFt + AIRDEFENDER_XC_ABOVE_FT
                || airdefender_xc_nm($lat, $lon, (float) $p['lat'], (float) $p['lon']) > $nearNm) {
                continue;
            }
            $total++;
            if (isset($mine[$hex])) {
                $caught++;
            }
        }
        $this->last = [$caught, $total];
        $this->samples[] = [$now, $caught, $total];
        $this->samples = array_values(array_filter($this->samples, function ($s) use ($now) {
            return $now - $s[0] < AIRDEFENDER_XC_WINDOW_SEC;
        }));
        $c = $t = 0;
        foreach ($this->samples as $s) {
            $c += $s[1];
            $t += $s[2];
        }
        // Planes in the window: the most seen in one look (a plane is counted in every look it's in).
        $most = max(array_map(function ($s) { return $s[2]; }, $this->samples));
        if ($most < AIRDEFENDER_XC_MIN_PLANES) {
            // Fewer than 3 different planes near you at once: one plane seen over several minutes isn't several
            // planes, and one missed minute of it isn't "missing many".
            $this->status = 'few';
        } else {
            $share = $t > 0 ? $c / $t : 1.0;
            if ($share < AIRDEFENDER_XC_MANY || ($this->status === 'many' && $share < AIRDEFENDER_XC_MANY_CLEAR)) {
                $this->status = 'many';
            } elseif ($share < AIRDEFENDER_XC_GOOD) {
                $this->status = 'some';
            } else {
                $this->status = 'good';
            }
        }
        $this->nextAt = $now + ($this->status === 'many' ? AIRDEFENDER_XC_FILL_SEC : AIRDEFENDER_XC_EVERY_SEC);
        return $this->status;
    }

    public function missingMany(): bool
    {
        return $this->status === 'many';
    }

    /* Start over (the source or the settings changed). */
    public function clear(): void
    {
        $this->samples = [];
        $this->status = $this->startedAt = $this->last = null;
        $this->nextAt = 0;
    }

    /* For the page and FPP's warnings: null before the first look. */
    public function summary(int $now): ?array
    {
        if ($this->status === null) {
            return null;
        }
        $c = $t = 0;
        foreach ($this->samples as $s) {
            $c += $s[1];
            $t += $s[2];
        }
        return [
            'status' => $this->status,
            'caught' => $this->last[0],
            'total' => $this->last[1],
            'pct' => $t > 0 ? (int) round(100 * $c / $t) : null,
            'starting' => $now - (int) $this->startedAt < AIRDEFENDER_XC_STARTING_SEC,
        ];
    }
}

/* Does it broadcast its own position (ADS-B), so a receiver can hear it by itself? Unknown: counted. */
function airdefender_xc_broadcasts(array $p): bool
{
    $src = (string) ($p['src'] ?? '');
    return $src === '' || strpos($src, 'adsb_icao') === 0;
}

function airdefender_xc_nm(float $lat1, float $lon1, float $lat2, float $lon2): float
{
    $r = 3440.065;   // NM
    $dLat = deg2rad($lat2 - $lat1);
    $dLon = deg2rad($lon2 - $lon1);
    $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLon / 2) ** 2;
    return 2 * $r * asin(min(1.0, sqrt($a)));
}

/*
 * Your receiver's planes, with the ones only the online service has added (each plane by its ICAO address; your
 * receiver's copy wins: it's newer). Marked 'filled'.
 */
function airdefender_xc_merge(array $own, array $online): array
{
    $have = [];
    foreach ($own as $p) {
        $have[strtolower((string) ($p['info']['hex'] ?? ''))] = true;
    }
    foreach ($online as $p) {
        $hex = strtolower((string) ($p['info']['hex'] ?? ''));
        if ($hex !== '' && !isset($have[$hex])) {
            $p['filled'] = true;
            $own[] = $p;
            $have[$hex] = true;
        }
    }
    return $own;
}
