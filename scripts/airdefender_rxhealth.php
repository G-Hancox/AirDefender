<?php
/*
 * Air Defender - Copyright (C) 2026 G Hancox. Created by G Hancox, built with Claude.
 * Licensed under the GNU GPL v2; see LICENSE.
 *
 * Receiver health: is your own ADS-B receiver hearing as well as it usually does? Like a trip computer it learns
 * what's normal for your receiver and compares against it; Reset starts the learning over (after moving the antenna,
 * a new dongle, ...). Read from the receiver's own stats.json (readsb, dump1090-fa), once a minute, two gauges:
 *
 *   - Noise against its quiet level for the gain the receiver is on. Auto gain turns the dongle up and down over the
 *     day, and the noise figure moves with it, but not one for one (at low gains the dongle's own floor takes over),
 *     so it learns a quiet level for each gain it sees (auto gain uses a short list of steps), and estimates a gain
 *     it hasn't seen from the ones either side. A gain far from any it knows isn't judged ("learning this gain").
 *     Backed up by a jump: noise up 8 dB or more from one minute to the next with the gain unchanged (lamps
 *     striking) counts whatever the estimate says. Quiet levels are learned only from readings near the estimate,
 *     so a show's lights can't teach it that being drowned out is normal. Noise barely depends on how many planes
 *     are about, so the time of day doesn't fool it. 8 dB or more above for 2 minutes: Drowned out (interference:
 *     the lamps of moving heads, a noisy power supply), cleared once under 5 dB above for 2 minutes. A receiver with
 *     a fixed gain (or no gain figure) has one quiet level.
 *   - Messages a second against the usual for this hour of the day (busy afternoons, quiet nights), learned over a few
 *     days, not while drowned out. Under a quarter of the usual for 10 minutes (and the usual 20 or more): Weak (a
 *     loose antenna cable, a failing dongle).
 *
 * The loop pulls in an online service alongside the receiver while it's drowned out (see the loop), and FPP shows a
 * warning (src/AdWarnings.h). Learning needs 30 minutes of readings before it judges. Kept on the SD card (it has to
 * outlive a reboot), written at most once an hour and when the loop stops: one small file, no planes.
 */

require_once(__DIR__ . '/airdefender_files.php');   // airdefender_write_atomic

const AIRDEFENDER_RX_VERSION = 3;           // 1 and 2 had one quiet level (fooled by auto gain)
const AIRDEFENDER_RX_GAIN_READY = 5;         // readings at a gain before its own quiet level is used
const AIRDEFENDER_RX_REACH_DB = 4.0;         // a gain this close to learned ones (on one side) is estimated from them
const AIRDEFENDER_RX_EVERY_SEC = 60;         // a reading a minute (the receiver's stats are per minute)
const AIRDEFENDER_RX_LEARN = 30;             // readings learned (any gain) before noise is judged
const AIRDEFENDER_RX_DROWNED_DB = 8.0;       // this far above the quiet level: drowned out
const AIRDEFENDER_RX_CLEAR_DB = 5.0;         // and back under this to clear
const AIRDEFENDER_RX_NEAR_DB = 3.0;          // readings this close to the expected level teach it
const AIRDEFENDER_RX_RUN = 2;                // readings in a row to change between normal and drowned out
const AIRDEFENDER_RX_HOUR_READY = 120;       // readings for an hour of the day (2 days' worth) before it's judged
const AIRDEFENDER_RX_WEAK_SHARE = 0.25;      // under this share of the usual messages: weak
const AIRDEFENDER_RX_WEAK_MIN = 20.0;        // ... when the usual is at least this (quiet nights aren't judged)
const AIRDEFENDER_RX_WEAK_RUN = 10;          // readings in a row
const AIRDEFENDER_RX_SAVE_SEC = 3600;
const AIRDEFENDER_RX_STALE_SEC = 300;        // no reading for this long: nothing to say

class AirDefenderRxHealth
{
    private $file;
    private $d;               // gains: key => [quiet, n]; hours[0..23] => [avg, n]
    private $status = 'learning';
    private $runHigh = 0, $runLow = 0, $runWeak = 0, $unjudged = 0;
    private $last = null;     // [time, noise, rate, gain key, over or null]
    private $jumpBase = null; // [gain key, noise before the jump] while a jump at a steady gain lasts
    private $nextAt = 0;
    private $dirty = false;
    private $savedAt;

    public function __construct(string $file, ?int $now = null)
    {
        $this->file = $file;
        $this->savedAt = $now ?? time();
        $d = json_decode((string) @file_get_contents($file), true);
        $this->d = is_array($d) && (int) ($d['v'] ?? 0) === AIRDEFENDER_RX_VERSION ? $d : $this->fresh();
    }

    private function fresh(): array
    {
        return ['v' => AIRDEFENDER_RX_VERSION, 'gains' => [], 'hours' => []];
    }

    /* Time for the next reading? (The loop asks the receiver only then.) */
    public function due(int $now): bool
    {
        return $now >= $this->nextAt;
    }

    /* The receiver didn't give a reading this time: try again in a minute. */
    public function skip(int $now): void
    {
        $this->nextAt = $now + AIRDEFENDER_RX_EVERY_SEC;
    }

    private static function key(?float $gain): string
    {
        return $gain === null ? 'fixed' : sprintf('%.1f', $gain);
    }

    /* Readings learned so far, over every gain. */
    private function learnedN(): int
    {
        $n = 0;
        foreach ($this->d['gains'] as $g) {
            $n += (int) $g[1];
        }
        return $n;
    }

    /*
     * The quiet level expected at this gain: its own once it has AIRDEFENDER_RX_GAIN_READY readings, else drawn
     * between the learned gains either side, or carried on from the two nearest on one side when within
     * AIRDEFENDER_RX_REACH_DB of them. Null: too far from anything learned to say.
     */
    public function expected(?float $gain): ?float
    {
        $key = self::key($gain);
        $own = $this->d['gains'][$key] ?? null;
        if ($own !== null && $own[1] >= AIRDEFENDER_RX_GAIN_READY) {
            return (float) $own[0];
        }
        if ($gain === null) {
            return null;
        }
        $pts = [];
        foreach ($this->d['gains'] as $k => $g) {
            if ($k !== 'fixed' && $g[1] >= AIRDEFENDER_RX_GAIN_READY) {
                $pts[(string) $k] = [(float) $k, (float) $g[0]];
            }
        }
        $below = array_values(array_filter($pts, function ($p) use ($gain) { return $p[0] < $gain; }));
        $above = array_values(array_filter($pts, function ($p) use ($gain) { return $p[0] > $gain; }));
        usort($below, function ($a, $b) { return $b[0] <=> $a[0]; });   // nearest first
        usort($above, function ($a, $b) { return $a[0] <=> $b[0]; });
        if ($below && $above) {
            [$g0, $n0] = $below[0];
            [$g1, $n1] = $above[0];
            return $n0 + ($n1 - $n0) * ($gain - $g0) / ($g1 - $g0);
        }
        $side = $below ?: $above;
        if (!$side || abs($side[0][0] - $gain) > AIRDEFENDER_RX_REACH_DB) {
            return null;
        }
        // One side only: the slope of the two nearest there (between 0 and 1 dB a dB), or flat with just one.
        $slope = 0.0;
        if (count($side) >= 2 && $side[0][0] != $side[1][0]) {
            $slope = max(0.0, min(1.0, ($side[0][1] - $side[1][1]) / ($side[0][0] - $side[1][0])));
        }
        return $side[0][1] + $slope * ($gain - $side[0][0]);
    }

    /* One reading: noise (dBFS), the gain it was at (null: fixed or not given), messages a second. Returns the status. */
    public function reading(float $noise, ?float $gain, float $rate, int $now): string
    {
        $this->nextAt = $now + AIRDEFENDER_RX_EVERY_SEC;
        $key = self::key($gain);
        $exp = $this->expected($gain);
        // A jump at a steady gain: noise up sharply from the last reading, the gain unchanged. The level before it
        // is kept as the reference for this gain until the gain moves, so the jump's end can be judged too.
        $prev = $this->last;
        if ($this->jumpBase !== null && $this->jumpBase[0] !== $key) {
            $this->jumpBase = null;   // the gain moved: the reference no longer applies
        }
        if ($prev !== null && $prev[3] === $key && $now - $prev[0] <= 3 * AIRDEFENDER_RX_EVERY_SEC
            && $noise - $prev[1] >= AIRDEFENDER_RX_DROWNED_DB
            && ($this->jumpBase === null || $prev[1] - $this->jumpBase[1] < AIRDEFENDER_RX_CLEAR_DB)) {
            $this->jumpBase = [$key, $this->jumpBase[1] ?? $prev[1]];
        }
        $jumpOver = $this->jumpBase !== null ? $noise - $this->jumpBase[1] : null;
        // Learn this gain's quiet level, only from readings near what's expected (or anything, with nothing to go by),
        // and not while drowned out (auto gain backing off for the lamps would learn them at the new gain).
        $g = $this->d['gains'][$key] ?? [null, 0];
        $near = $exp ?? ($this->jumpBase[1] ?? null);
        if ($this->status !== 'drowned' && ($jumpOver === null || $jumpOver < AIRDEFENDER_RX_NEAR_DB)
            && ($near === null || $noise <= $near + AIRDEFENDER_RX_NEAR_DB || $g[0] === null || $noise < $g[0])) {
            if ($g[0] === null) {
                $g = [$noise, 1];
            } elseif ($g[1] < AIRDEFENDER_RX_GAIN_READY) {
                $g = [$g[0] + ($noise - $g[0]) / ($g[1] + 1), $g[1] + 1];   // the average of its first readings
            } elseif ($noise < $g[0]) {
                $g = [$g[0] + 0.5 * ($noise - $g[0]), $g[1] + 1];
            } elseif ($noise <= $g[0] + AIRDEFENDER_RX_NEAR_DB) {
                $g = [$g[0] + 0.02 * ($noise - $g[0]), $g[1] + 1];
            }
            $this->d['gains'][$key] = $g;
        }
        $learning = $this->learnedN() < AIRDEFENDER_RX_LEARN;
        $over = $exp !== null ? $noise - $exp : $jumpOver;
        if ($jumpOver !== null && $jumpOver >= AIRDEFENDER_RX_DROWNED_DB) {
            $over = max($over, $jumpOver);   // a jump counts whatever the estimate says
        }
        $judged = $over !== null && !$learning;
        $this->runHigh = $judged && $over >= AIRDEFENDER_RX_DROWNED_DB ? $this->runHigh + 1 : 0;
        $this->runLow = $judged && $over < AIRDEFENDER_RX_CLEAR_DB ? $this->runLow + 1 : 0;
        $this->unjudged = $judged ? 0 : $this->unjudged + 1;
        if ($this->status === 'drowned') {
            // Clears when it's quiet again, or after 10 minutes at a gain it can't judge.
            $drowned = $this->runLow < AIRDEFENDER_RX_RUN && $this->unjudged < AIRDEFENDER_RX_WEAK_RUN;
        } else {
            $drowned = $this->runHigh >= AIRDEFENDER_RX_RUN;
        }
        // Messages for this hour of the day, learned when not drowned out.
        $h = (int) date('G', $now);
        $hr = $this->d['hours'][$h] ?? [0.0, 0];
        $weak = false;
        if (!$drowned) {
            if ($hr[1] >= AIRDEFENDER_RX_HOUR_READY && $hr[0] >= AIRDEFENDER_RX_WEAK_MIN
                && $rate < AIRDEFENDER_RX_WEAK_SHARE * $hr[0]) {
                $this->runWeak++;
            } else {
                $this->runWeak = 0;
            }
            $weak = $this->runWeak >= AIRDEFENDER_RX_WEAK_RUN;
            // A weak spell doesn't teach it either (the usual would sink to match).
            if ($this->runWeak === 0) {
                $n = $hr[1] + 1;
                $hr = [$hr[0] + ($rate - $hr[0]) / min($n, 180), $n];   // about the last 3 days of this hour
                $this->d['hours'][$h] = $hr;
            }
        } else {
            $this->runWeak = 0;
        }
        $this->status = $drowned ? 'drowned' : ($weak ? 'weak' : ($learning ? 'learning' : 'normal'));
        $this->last = [$now, $noise, $rate, $key, $over];
        $this->dirty = true;
        $this->save($now);
        return $this->status;
    }

    public function drowned(): bool
    {
        return $this->status === 'drowned';
    }

    /* Start the learning over (the Reset button). */
    public function reset(int $now): void
    {
        $this->d = $this->fresh();
        $this->status = 'learning';
        $this->runHigh = $this->runLow = $this->runWeak = $this->unjudged = 0;
        $this->last = $this->jumpBase = null;
        $this->nextAt = 0;
        $this->dirty = true;
        $this->save($now, true);
    }

    /* At most once an hour, and only when something changed ($force: the loop is stopping, or a reset). */
    public function save(int $now, bool $force = false): void
    {
        if ($this->dirty && ($force || $now - $this->savedAt >= AIRDEFENDER_RX_SAVE_SEC)) {
            if (airdefender_write_atomic($this->file, json_encode($this->d))) {
                $this->dirty = false;
                $this->savedAt = $now;
            }
        }
    }

    /* For the page and FPP's warnings: null until there's a reading (or when it's old). */
    public function summary(int $now): ?array
    {
        if ($this->last === null || $now - $this->last[0] > AIRDEFENDER_RX_STALE_SEC) {
            return null;
        }
        $h = (int) date('G', $now);
        $hr = $this->d['hours'][$h] ?? [0.0, 0];
        return [
            'status' => $this->status,
            'noise' => round($this->last[1], 1),
            'gain' => $this->last[3] === 'fixed' ? null : (float) $this->last[3],
            'over' => $this->last[4] === null ? null : (int) round($this->last[4]),   // null: a gain it can't judge yet
            'rate' => (int) round($this->last[2]),
            'usual' => $hr[1] >= AIRDEFENDER_RX_HOUR_READY ? (int) round($hr[0]) : null,
            'learnLeft' => max(0, AIRDEFENDER_RX_LEARN - $this->learnedN()),
        ];
    }
}

/*
 * The receiver's stats.json beside its aircraft.json: [noise dBFS, gain dB or null, messages a second] over the last
 * minute, or null (not a readsb or dump1090-fa receiver, or no noise figure).
 */
function airdefender_rx_stats_url(string $aircraftUrl): ?string
{
    return preg_match('~/aircraft\.json(\?.*)?$~', $aircraftUrl) ? preg_replace('~/aircraft\.json(\?.*)?$~', '/stats.json', $aircraftUrl) : null;
}

function airdefender_rx_parse_stats(string $body): ?array
{
    $s = json_decode($body, true);
    $m = is_array($s) ? ($s['last1min'] ?? null) : null;
    if (!is_array($m) || !is_numeric($m['local']['noise'] ?? null)) {
        return null;
    }
    $secs = max(1.0, (float) (($m['end'] ?? 0) - ($m['start'] ?? 0)) ?: 60.0);
    $msgs = $m['messages_valid'] ?? $m['messages'] ?? null;
    if (!is_numeric($msgs)) {
        return null;
    }
    $gain = is_numeric($s['gain_db'] ?? null) ? (float) $s['gain_db'] : null;
    return [(float) $m['local']['noise'], $gain, (float) $msgs / $secs];
}

/*
 * Your receiver's planes, with the ones only the online service has added (each plane by its ICAO address; your
 * receiver's copy wins: it's newer). Marked 'filled' for the log and the page.
 */
function airdefender_rx_merge(array $own, array $helper): array
{
    $have = [];
    foreach ($own as $p) {
        $have[strtolower((string) ($p['info']['hex'] ?? ''))] = true;
    }
    foreach ($helper as $p) {
        $hex = strtolower((string) ($p['info']['hex'] ?? ''));
        if ($hex !== '' && !isset($have[$hex])) {
            $p['filled'] = true;
            $own[] = $p;
            $have[$hex] = true;
        }
    }
    return $own;
}
