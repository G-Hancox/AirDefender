<?php
/*
 * Air Defender - Copyright (C) 2026 G Hancox. Created by G Hancox, built with Claude.
 * Licensed under the GNU GPL v2; see LICENSE.
 *
 * Coverage near you: how well each flight data source has tracked the planes that came inside your limits over the
 * last 7 days, so a dark area (no receivers near enough to hear low planes) shows up before a plane surprises anyone.
 * "Inside your limits": within the distance limit and at or below the altitude limit, height above the show. High
 * jets passing over say nothing about hearing low traffic, and nor do low planes far out in the corners of the card
 * view (asked for out to 2.5 times the limit, so the corners fill in): hills hide those, and they don't matter to the
 * show. Planes out there are still watched, so one heard on its way in isn't late. Counted from the checks the loop already makes (nothing
 * extra is asked of any service), per source, per day:
 *
 *   - Planes: each plane that was inside your limits that day.
 *   - Late: first seen already inside, well in from the edge (further in than it could fly in 30 s, so one that just
 *     flew in doesn't count), in the air at 1,500 ft or more above the show (or half the altitude limit, if that's
 *     lower), and not a fresh takeoff (climbing, and at its climb rate it left the ground under 45 s ago). ADS-B has
 *     to transmit while taxiing, so a receiver near the airport hears a departure on the ground, and even fast jets
 *     climb only a few hundred feet in the first seconds: a plane first heard that high came in unheard.
 *   - Lost: while inside, not seen for longer than a check and a half (and at least 10 s). Not when last seen near
 *     the edge or the altitude limit (leaving), low (under 500 ft above the show: behind trees), or coming down under
 *     1,500 ft (landing).
 *
 * Score per day (days with 3 or more planes): 100 x (planes - late - half the lost) / planes. Late counts double: a
 * lost plane is held anyway (the lost-plane hold), a late one was never seen coming. The grade is the middle of the
 * daily scores, so one bad day can't sink a week (with fewer than 3 such days: the week's planes pooled, once there
 * are 10). Good 90 and up, Fair 70 to 89, Limited under 70; only the grade and the week's counts are shown.
 * Outages don't count: nothing is judged when a service doesn't answer. Change a limit and it starts over.
 *
 * Kept on the SD card (it has to outlive a reboot), written at most once an hour and when the loop stops, only when
 * it changed. A small file: counts, no planes.
 */

require_once(__DIR__ . '/airdefender_files.php');   // airdefender_write_atomic

const AIRDEFENDER_COVERAGE_ON = false;          // paused on master while it's reworked on dev
const AIRDEFENDER_COVERAGE_DAYS = 7;
const AIRDEFENDER_COVERAGE_MIN_PLANES = 10;       // pooled, before there are 3 scored days
const AIRDEFENDER_COVERAGE_DAY_PLANES = 3;        // planes a day needs to be scored on its own
const AIRDEFENDER_COVERAGE_GRADED_DAYS = 3;       // scored days needed to grade on the middle day
const AIRDEFENDER_COVERAGE_GAP_SEC = 10;
const AIRDEFENDER_COVERAGE_SAVE_SEC = 3600;
const AIRDEFENDER_COVERAGE_ENTRY_SEC = 30;        // how far a plane could have come unseen: this long at its speed
const AIRDEFENDER_COVERAGE_LATE_FT = 1500;        // first seen this high (above the show) or more: late
const AIRDEFENDER_COVERAGE_TAKEOFF_SEC = 45;      // left the ground this recently (at its climb rate): a takeoff
const AIRDEFENDER_COVERAGE_CLIMB_FPM = 300;       // climbing at least this to count as climbing
const AIRDEFENDER_COVERAGE_LOW_FT = 500;          // lost under this: landing or behind something, not counted
const AIRDEFENDER_COVERAGE_VERSION = 4;           // older files are dropped (1.20.1 judged the whole card view)

class AirDefenderCoverage
{
    private $file;
    private $data = ['sources' => []];   // template => ['label', 'days' => [Y-m-d => [planes, late, lost]]]
    private $seen = [];                  // hex => [lastAt, lastDist, gapped, day counted]
    private $counted = [];               // template => [hex => true]: planes counted today, kept across outages
    private $countedDay = '';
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
     * One check that answered: $planes as parsed (lat, lon, altFt above sea level, onGround, info.hex, info.gs,
     * info.vs), from $template ($label to show), who was asked about everything within $ringNm. Inside: within
     * $limitNm (the distance limit; 0: all of $ringNm) and at or below $maxFt above the show ($elevationFt above sea
     * level). $limits says which limits these are; when it changes, the figures start over
     * (returns true then, for the log).
     */
    public function check(string $template, string $label, array $planes, float $lat, float $lon, float $ringNm,
        int $now, int $intervalSec, float $maxFt = 1e9, float $elevationFt = 0.0, string $limits = '',
        float $limitNm = 0.0): bool
    {
        $limitNm = $limitNm > 0 ? min($limitNm, $ringNm) : $ringNm;
        $restarted = false;
        if (($this->data['limits'] ?? '') !== $limits) {
            $restarted = !empty($this->data['sources']);
            $this->data = ['v' => AIRDEFENDER_COVERAGE_VERSION, 'limits' => $limits, 'sources' => []];
            $this->seen = [];
            $this->counted = [];
            $this->last = null;
            $this->summary = null;
            $this->dirty = true;
        }
        // Lost: not seen for longer than a check and a half (and at least 10 s). With checks every 10 to 15 s (an
        // online service) every plane goes that long between looks, so the gap has to be more than one check.
        $gapSec = max(AIRDEFENDER_COVERAGE_GAP_SEC, (int) ceil($intervalSec * 1.5) + 1);
        // Only carried on from the last check if that was the same source and no check failed in between: after an
        // outage, a restart or a change of source, planes weren't lost (nobody was asked) and none are late.
        $prevOk = $this->last !== null && $this->last[1] === $template && $now - $this->last[0] < $gapSec;
        if (!$prevOk) {
            $this->seen = [];
        }
        $day = date('Y-m-d', $now);
        if ($day !== $this->countedDay) {
            $this->counted = [];
            $this->countedDay = $day;
        }
        $lateFt = min(AIRDEFENDER_COVERAGE_LATE_FT, $maxFt / 2);
        $src = &$this->data['sources'][$template];
        $src['label'] = $label;
        $d = &$src['days'][$day];
        $d = ($d ?? []) + ['planes' => 0, 'late' => 0, 'lost' => 0];
        $here = [];
        foreach ($planes as $p) {
            $hex = (string) ($p['info']['hex'] ?? '');
            if ($hex === '' || !isset($p['lat'], $p['lon'])) {
                continue;
            }
            // A receiver (and the services) keep listing a plane for up to a minute after its last message, every
            // value frozen: what counts is when its position was last heard.
            $age = min(60.0, max(0.0, (float) ($p['ageSec'] ?? 0)));
            $posAt = $now - (int) floor($age);
            if ($age >= $gapSec && isset($this->seen[$hex])) {
                continue;   // still listed, not heard: missing (below), judged by when it was last heard
            }
            $here[$hex] = true;   // heard, even if not judged this time: not missing
            $dist = airdefender_coverage_nm($lat, $lon, (float) $p['lat'], (float) $p['lon']);
            if ($dist > $ringNm) {
                continue;   // a receiver hears far beyond: judge every source on the same circle
            }
            $ground = !empty($p['onGround']);
            $alt = $ground ? 0 : (isset($p['altFt']) && is_numeric($p['altFt']) ? max(0, (int) round($p['altFt'] - $elevationFt)) : null);
            if ($alt === null) {
                continue;
            }
            $gs = (float) ($p['info']['gs'] ?? 0);
            $vs = isset($p['info']['vs']) && is_numeric($p['info']['vs']) ? (float) $p['info']['vs'] : 0.0;
            $inside = $alt <= $maxFt && $dist <= $limitNm;
            $s = $this->seen[$hex] ?? [0, false, true, false, '', false];   // last heard, inside, safe gap, lost, (unused), known
            if (!$s[5] && $age >= $gapSec) {
                $s[5] = true;   // first seen already silent: known, nothing to judge
            } elseif (!$s[5]) {
                // First seen: late if already inside, well in from the edge, high, and not a fresh takeoff.
                $margin = max(1.0, $gs * max(AIRDEFENDER_COVERAGE_ENTRY_SEC, $intervalSec * 1.5) / 3600 + 0.5);
                $takeoff = $vs >= AIRDEFENDER_COVERAGE_CLIMB_FPM && $alt / $vs * 60 <= AIRDEFENDER_COVERAGE_TAKEOFF_SEC;
                if ($prevOk && $inside && !$ground && $dist < $ringNm - $margin && $alt >= $lateFt && !$takeoff) {
                    $d['late']++;
                }
                $s[5] = true;
            } elseif ($s[1] && !$s[2] && !$s[3] && $posAt - $s[0] >= $gapSec) {
                $d['lost']++;   // went missing well inside, and is back
                $s[3] = true;
            }
            if ($inside && !$ground && !isset($this->counted[$template][$hex])) {   // parked or taxiing: not until airborne
                $d['planes']++;
                $this->counted[$template][$hex] = true;
            }
            // Where it was last seen; near an edge or low, a gap after this isn't "lost" (leaving, landing). Near the
            // edge: within a mile, or as far as it flies before it would count as missing.
            $edgeNm = max(1.0, $gs * $gapSec / 3600 + 0.5);
            $s[0] = max($s[0], $posAt);
            $s[1] = $inside && !$ground;
            $s[2] = $ground || $alt < AIRDEFENDER_COVERAGE_LOW_FT || $dist > $ringNm - $edgeNm || $alt > $maxFt - 300
                || ($vs <= -AIRDEFENDER_COVERAGE_CLIMB_FPM && $alt < AIRDEFENDER_COVERAGE_LATE_FT);   // coming in to land
            $this->seen[$hex] = $s;
        }
        // Missing and not back: lost once the gap is long enough (it may never come back).
        foreach ($this->seen as $hex => $s) {
            if (!isset($here[$hex]) && $s[1] && !$s[2] && !$s[3] && $now - $s[0] >= $gapSec) {
                $d['lost']++;
                $this->seen[$hex][3] = true;
            }
            if ($now - $s[0] > 600) {
                unset($this->seen[$hex]);   // long gone
            }
        }
        unset($d, $src);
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

/* 0 to 100: the share of planes tracked cleanly, late counting in full and lost by half. */
function airdefender_coverage_score(int $planes, int $late, int $lost): int
{
    return $planes > 0 ? (int) round(max(0, min(100, 100 * ($planes - $late - 0.5 * $lost) / $planes))) : 0;
}

/*
 * One source's grade from its days: ['key', 'label', 'grade' (good|fair|limited|null), 'score', 'planes', 'late',
 * 'lost' (the week's), 'need', 'days', 'lastDay']. The score isn't shown; it's kept for the log and tests.
 */
function airdefender_coverage_grade(string $key, string $label, array $days): array
{
    $planes = $late = $lost = 0;
    $scores = [];
    foreach ($days as $d) {
        $n = (int) ($d['planes'] ?? 0);
        $planes += $n;
        $late += (int) ($d['late'] ?? 0);
        $lost += (int) ($d['lost'] ?? 0);
        if ($n >= AIRDEFENDER_COVERAGE_DAY_PLANES) {
            $scores[] = airdefender_coverage_score($n, (int) ($d['late'] ?? 0), (int) ($d['lost'] ?? 0));
        }
    }
    $out = ['key' => $key, 'label' => $label, 'grade' => null, 'score' => null, 'planes' => $planes, 'late' => $late,
        'lost' => $lost, 'need' => AIRDEFENDER_COVERAGE_MIN_PLANES, 'days' => count($days),
        'lastDay' => $days ? max(array_keys($days)) : ''];
    if (count($scores) >= AIRDEFENDER_COVERAGE_GRADED_DAYS) {
        $out['score'] = (int) round(airdefender_coverage_median($scores));   // one bad day can't sink the week
    } elseif ($planes >= AIRDEFENDER_COVERAGE_MIN_PLANES) {
        $out['score'] = airdefender_coverage_score($planes, $late, $lost);
    } else {
        return $out;   // not enough planes yet
    }
    $out['grade'] = $out['score'] >= 90 ? 'good' : ($out['score'] >= 70 ? 'fair' : 'limited');
    return $out;
}
