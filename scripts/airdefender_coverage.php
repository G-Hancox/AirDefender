<?php
/*
 * Air Defender - Copyright (C) 2026 G Hancox. Created by G Hancox, built with Claude.
 * Licensed under the GNU GPL v2; see LICENSE.
 *
 * Coverage near you: how well each flight data source has been hearing planes near the show over the last 7 days,
 * so a dark area (no receivers near enough to hear low planes) shows up before anyone has to ask why a plane was
 * seen late. Each source is judged only on what it answered, and only on planes that matter to the show: inside
 * the circle Air Defender asks every source about (airdefender_feed_radius_nm: the distance limit, plus Predictive
 * tracking's watch) and at or below the altitude limit. High jets passing over say nothing about hearing low
 * traffic, and a receiver hears their positions patchily (many antennas are deaf straight up), so they're left out.
 * Change a limit and the figures start over: they'd be about a different area.
 *
 * Three measurements, from the checks the loop already makes (nothing extra is asked of any service):
 *   - How high planes appear: a plane first seen well inside the circle (further in than it could have flown in
 *     30 s, so patchy positions near the edge don't count) was there all along unheard: takeoffs nearby, low
 *     flyers. The middle height (above the show) of those is the main one.
 *       Good under 1,000 ft · Fair to 2,500 ft · Limited above.
 *   - How old positions are (the feed's seen_pos), the middle value. Good under 2 s · Fair under 5 s · Limited.
 *   - How often planes drop out: missed for at least a whole check (and 10+ s) while well inside the circle, then
 *     came back.
 *       Good under 5% · Fair to 20% · Limited above.
 * The grade is the worst of the three, and says which. No grade until 10 planes have appeared near the show.
 *
 * Kept per source, per day, 7 days; on the SD card (it has to outlive a reboot), written at most once an hour and
 * only when it changed: a small file, not a log of planes.
 */

require_once(__DIR__ . '/airdefender_files.php');   // airdefender_write_atomic

const AIRDEFENDER_COVERAGE_DAYS = 7;
const AIRDEFENDER_COVERAGE_MIN_POPUPS = 10;
const AIRDEFENDER_COVERAGE_GAP_SEC = 10;
const AIRDEFENDER_COVERAGE_SAVE_SEC = 3600;
const AIRDEFENDER_COVERAGE_POPUPS_PER_DAY = 300;
// Position age bins (s): under 1, 1-2, 2-5, 5-10, 10 and over.
const AIRDEFENDER_COVERAGE_AGE_BINS = [1, 2, 5, 10];
// How far a plane could have come unseen: this long at its speed (half a mile spare, at least a mile).
const AIRDEFENDER_COVERAGE_ENTRY_SEC = 30;
// The file's layout; figures from an older one (1.20.0 counted high jets) are dropped.
const AIRDEFENDER_COVERAGE_VERSION = 2;

class AirDefenderCoverage
{
    private $file;
    private $data = ['sources' => []];   // template => ['label', 'days' => [Y-m-d => [pop[], age[5], tracked, gapped]]]
    private $seen = [];                  // hex => [lastAt, lastDist, gapped, day counted]
    private $last = null;                // [time, template] of the last check that answered
    private $dirty = false;
    private $savedAt;
    private $summary = null;
    private $summaryAt = 0;

    public function __construct(string $file, ?int $now = null)
    {
        $this->file = $file;
        $this->savedAt = $now ?? time();
        $d = json_decode((string) @file_get_contents($file), true);
        if (is_array($d) && is_array($d['sources'] ?? null) && (int) ($d['v'] ?? 1) === AIRDEFENDER_COVERAGE_VERSION) {
            $this->data = $d;
        } else {
            $this->dirty = is_array($d);   // an older file: replaced at the next save
        }
        $this->data['v'] = AIRDEFENDER_COVERAGE_VERSION;
    }

    /*
     * One check that answered: $planes as parsed (lat, lon, altFt above sea level, onGround, ageSec, info.hex,
     * info.gs), from $template ($label to show), inside $ringNm of the show and at or below $maxFt above it
     * ($elevationFt above sea level). $limits says which limits these are; when it changes, the figures start over
     * (returns true then, for the log).
     */
    public function check(string $template, string $label, array $planes, float $lat, float $lon, float $ringNm,
        int $now, int $intervalSec, float $maxFt = 1e9, float $elevationFt = 0.0, string $limits = ''): bool
    {
        $restarted = false;
        if (($this->data['limits'] ?? '') !== $limits) {
            $restarted = !empty($this->data['sources']);
            $this->data = ['v' => AIRDEFENDER_COVERAGE_VERSION, 'limits' => $limits, 'sources' => []];
            $this->seen = [];
            $this->last = null;
            $this->summary = null;
            $this->dirty = true;
        }
        // Only a plane new since the last check, from the same source and not long ago, can count as appearing:
        // after a gap, a restart or a change of source, everything in view is "new".
        $prevOk = $this->last !== null && $this->last[1] === $template && $now - $this->last[0] <= max(30, 3 * $intervalSec);
        if (!$prevOk) {
            $this->seen = [];
        }
        $day = date('Y-m-d', $now);
        // Dropped out: not seen for longer than a check and a half (and at least 10 s). With checks every 10 to 15 s
        // (an online service) every plane goes that long between looks, so the gap has to be more than one check.
        $gapSec = max(AIRDEFENDER_COVERAGE_GAP_SEC, (int) ceil($intervalSec * 1.5) + 1);
        $src = &$this->data['sources'][$template];
        $src['label'] = $label;
        $d = &$src['days'][$day];
        $d = ($d ?? []) + ['pop' => [], 'age' => [0, 0, 0, 0, 0], 'tracked' => 0, 'gapped' => 0];
        foreach ($planes as $p) {
            $hex = (string) ($p['info']['hex'] ?? '');
            if ($hex === '' || !isset($p['lat'], $p['lon'])) {
                continue;
            }
            $dist = airdefender_coverage_nm($lat, $lon, (float) $p['lat'], (float) $p['lon']);
            if ($dist > $ringNm) {
                continue;   // a receiver hears far beyond: judge every source on the same circle
            }
            // Height above the show (0 on the ground); a plane over the altitude limit doesn't matter to it.
            $alt = !empty($p['onGround']) ? 0 : (isset($p['altFt']) && is_numeric($p['altFt']) ? max(0, (int) round($p['altFt'] - $elevationFt)) : null);
            if ($alt === null || $alt > $maxFt) {
                continue;
            }
            $s = $this->seen[$hex] ?? null;
            if ($s === null) {
                // Well inside the edge: further in than it could have come since the last check (half a mile spare).
                $gs = (float) ($p['info']['gs'] ?? 0);
                $margin = max(1.0, $gs * max(AIRDEFENDER_COVERAGE_ENTRY_SEC, $intervalSec * 1.5) / 3600 + 0.5);
                if ($prevOk && $dist < $ringNm - $margin && count($d['pop']) < AIRDEFENDER_COVERAGE_POPUPS_PER_DAY) {
                    $d['pop'][] = $alt;
                }
                $s = [0, $dist, false, ''];
            } elseif (!$s[2] && $now - $s[0] >= $gapSec && $s[1] < $ringNm - 1) {
                $d['gapped']++;   // dropped out well inside the circle and came back
                $s[2] = true;
            }
            if ($s[3] !== $day) {
                $d['tracked']++;
                $s[3] = $day;
            }
            $age = (float) ($p['ageSec'] ?? 0);
            $bin = 0;
            while ($bin < count(AIRDEFENDER_COVERAGE_AGE_BINS) && $age >= AIRDEFENDER_COVERAGE_AGE_BINS[$bin]) {
                $bin++;
            }
            $d['age'][$bin]++;
            $s[0] = $now;
            $s[1] = $dist;
            $this->seen[$hex] = $s;
        }
        unset($d, $src);
        foreach ($this->seen as $hex => $s) {
            if ($now - $s[0] > 600) {
                unset($this->seen[$hex]);   // long gone
            }
        }
        $this->last = [$now, $template];
        $this->dirty = true;
        $this->trim($now);
        $this->save($now);
        return $restarted;
    }

    /* Drop days older than the window, and sources with none left. */
    private function trim(int $now): void
    {
        $oldest = date('Y-m-d', $now - (AIRDEFENDER_COVERAGE_DAYS - 1) * 86400);
        foreach ($this->data['sources'] as $t => $src) {
            foreach (array_keys($src['days'] ?? []) as $day) {
                if ($day < $oldest) {
                    unset($this->data['sources'][$t]['days'][$day]);
                }
            }
            if (empty($this->data['sources'][$t]['days'])) {
                unset($this->data['sources'][$t]);
            }
        }
    }

    /* At most once an hour, and only when something changed ($force: the loop is stopping). */
    public function save(int $now, bool $force = false): void
    {
        if ($this->dirty && ($force || $now - $this->savedAt >= AIRDEFENDER_COVERAGE_SAVE_SEC)) {
            if (airdefender_write_atomic($this->file, json_encode($this->data))) {
                $this->dirty = false;
                $this->savedAt = $now;
            }
        }
    }

    /* Each source's grade, the one in use first (worked out at most once a minute). */
    public function summary(?string $current, int $now): array
    {
        if ($this->summary !== null && $now - $this->summaryAt < 60 && ($this->summary[0]['key'] ?? null) === $current) {
            return $this->summary;
        }
        $out = [];
        foreach ($this->data['sources'] as $t => $src) {
            $out[] = airdefender_coverage_grade($t, (string) ($src['label'] ?? $t), $src['days'] ?? []) + ['now' => $t === $current];
        }
        usort($out, function ($a, $b) {
            return [$b['now'], $b['lastDay'], $b['planes']] <=> [$a['now'], $a['lastDay'], $a['planes']];
        });
        $this->summary = $out;
        $this->summaryAt = $now;
        return $out;
    }
}

function airdefender_coverage_nm(float $lat1, float $lon1, float $lat2, float $lon2): float
{
    $r = 3440.065;   // NM
    $dLat = deg2rad($lat2 - $lat1);
    $dLon = deg2rad($lon2 - $lon1);
    $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLon / 2) ** 2;
    return 2 * $r * asin(min(1.0, sqrt($a)));
}

/* The middle value of a list. */
function airdefender_coverage_median(array $v): float
{
    sort($v);
    $n = count($v);
    return $n === 0 ? 0.0 : ($n % 2 ? (float) $v[intdiv($n, 2)] : ($v[$n / 2 - 1] + $v[$n / 2]) / 2);
}

/*
 * One source's grade from its days: ['key', 'label', 'grade' (good|fair|limited|null), 'by' (what decided it),
 * 'popFt', 'planes' (that appeared near), 'need', 'age' (under2|2to5|over5), 'dropPct', 'days', 'lastDay'].
 */
function airdefender_coverage_grade(string $key, string $label, array $days): array
{
    $pop = [];
    $age = [0, 0, 0, 0, 0];
    $tracked = 0;
    $gapped = 0;
    foreach ($days as $d) {
        $pop = array_merge($pop, $d['pop'] ?? []);
        foreach ($age as $i => $n) {
            $age[$i] += (int) ($d['age'][$i] ?? 0);
        }
        $tracked += (int) ($d['tracked'] ?? 0);
        $gapped += (int) ($d['gapped'] ?? 0);
    }
    $ranks = ['good' => 0, 'fair' => 1, 'limited' => 2];
    $out = ['key' => $key, 'label' => $label, 'grade' => null, 'by' => null, 'popFt' => null, 'planes' => count($pop),
        'need' => AIRDEFENDER_COVERAGE_MIN_POPUPS, 'age' => null, 'dropPct' => null, 'days' => count($days),
        'lastDay' => $days ? max(array_keys($days)) : ''];
    // Position age: the bin holding the middle sample.
    $total = array_sum($age);
    if ($total > 0) {
        $run = 0;
        foreach ($age as $i => $n) {
            $run += $n;
            if ($run * 2 >= $total) {
                $out['age'] = $i <= 1 ? 'under2' : ($i === 2 ? '2to5' : 'over5');
                break;
            }
        }
    }
    if ($tracked >= 10) {
        $out['dropPct'] = (int) round(100 * $gapped / $tracked);
    }
    if (count($pop) < AIRDEFENDER_COVERAGE_MIN_POPUPS) {
        return $out;   // not enough planes yet to judge
    }
    $out['popFt'] = (int) (round(airdefender_coverage_median($pop) / 100) * 100);
    $grades = ['height' => $out['popFt'] < 1000 ? 'good' : ($out['popFt'] <= 2500 ? 'fair' : 'limited')];
    if ($out['age'] !== null) {
        $grades['age'] = ['under2' => 'good', '2to5' => 'fair', 'over5' => 'limited'][$out['age']];
    }
    if ($out['dropPct'] !== null) {
        $grades['dropouts'] = $out['dropPct'] < 5 ? 'good' : ($out['dropPct'] <= 20 ? 'fair' : 'limited');
    }
    $worst = 'height';
    foreach ($grades as $what => $g) {
        if ($ranks[$g] > $ranks[$grades[$worst]]) {
            $worst = $what;
        }
    }
    $out['grade'] = $grades[$worst];
    $out['by'] = $worst;
    return $out;
}
