<?php
/*
 * Air Defender - Copyright (C) 2026 G Hancox. Created by G Hancox, built with Claude.
 * Licensed under the GNU GPL v2; see LICENSE.
 *
 * Receiver health: is your own ADS-B receiver hearing as well as it usually does? Like a trip computer it learns
 * what's normal for your receiver and compares against it; Reset starts the learning over (after moving the antenna,
 * a new dongle, ...). Read from the receiver's own stats.json (readsb, dump1090-fa), once a minute, two gauges:
 *
 *   - Noise against its quiet level, net of the receiver's gain (auto gain turns the dongle up and down over the day,
 *     and the noise figure moves with it: noise minus gain stays put unless something nearby is making noise).
 *     Noise barely depends on how many planes are about, so it isn't fooled by the
 *     time of day, and a show's lights can't teach it that being drowned out is normal: the quiet level is learned
 *     only from readings near it. Noise 8 dB or more above it for 2 minutes: Drowned out (interference: the lamps of
 *     moving heads, a noisy power supply), cleared once under 5 dB above for 2 minutes.
 *   - Messages a second against the usual for this hour of the day (busy afternoons, quiet nights), learned over a few
 *     days, not while drowned out. Under a quarter of the usual for 10 minutes (and the usual 20 or more): Weak (a
 *     loose antenna cable, a failing dongle).
 *
 * The loop pulls in an online service alongside the receiver while it's drowned out (see the loop), and FPP shows a
 * warning (src/AdWarnings.h). Learning needs 30 minutes of readings before it judges. Kept on the SD card (it has to
 * outlive a reboot), written at most once an hour and when the loop stops: one small file, no planes.
 */

require_once(__DIR__ . '/airdefender_files.php');   // airdefender_write_atomic

const AIRDEFENDER_RX_VERSION = 2;           // 1 judged raw noise, which moves with the receiver's auto gain
const AIRDEFENDER_RX_EVERY_SEC = 60;         // a reading a minute (the receiver's stats are per minute)
const AIRDEFENDER_RX_LEARN = 30;             // readings near the quiet level before noise is judged
const AIRDEFENDER_RX_DROWNED_DB = 8.0;       // this far above the quiet level: drowned out
const AIRDEFENDER_RX_CLEAR_DB = 5.0;         // and back under this to clear
const AIRDEFENDER_RX_NEAR_DB = 3.0;          // readings this close to the quiet level teach it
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
    private $d;               // quiet, quietN, hours[0..23] => [avg, n]
    private $status = 'learning';
    private $runHigh = 0, $runLow = 0, $runWeak = 0;
    private $last = null;     // [time, noise, rate]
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
        return ['v' => AIRDEFENDER_RX_VERSION, 'quiet' => null, 'quietN' => 0, 'hours' => []];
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

    /* One reading: noise (dBFS) and messages a second over the last minute. Returns the status. */
    public function reading(float $noise, float $rate, int $now): string
    {
        $this->nextAt = $now + AIRDEFENDER_RX_EVERY_SEC;
        $this->last = [$now, $noise, $rate];
        $q = $this->d['quiet'];
        // The quiet level: down at once to a quieter reading, up only slowly and only from readings near it.
        if ($q === null) {
            $this->d['quiet'] = $noise;
            $this->d['quietN'] = 1;
        } elseif ($noise < $q) {
            $this->d['quiet'] = $q + 0.5 * ($noise - $q);
            $this->d['quietN']++;
        } elseif ($noise <= $q + AIRDEFENDER_RX_NEAR_DB) {
            $this->d['quiet'] = $q + 0.02 * ($noise - $q);
            $this->d['quietN']++;
        }
        $q = (float) $this->d['quiet'];
        $over = $noise - $q;
        $learning = $this->d['quietN'] < AIRDEFENDER_RX_LEARN;
        $this->runHigh = $over >= AIRDEFENDER_RX_DROWNED_DB ? $this->runHigh + 1 : 0;
        $this->runLow = $over < AIRDEFENDER_RX_CLEAR_DB ? $this->runLow + 1 : 0;
        $drowned = $this->status === 'drowned'
            ? $this->runLow < AIRDEFENDER_RX_RUN
            : !$learning && $this->runHigh >= AIRDEFENDER_RX_RUN;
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
        $this->runHigh = $this->runLow = $this->runWeak = 0;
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
            'quiet' => $this->d['quiet'] === null ? null : round((float) $this->d['quiet'], 1),
            'over' => $this->d['quiet'] === null ? 0 : (int) round($this->last[1] - (float) $this->d['quiet']),
            'rate' => (int) round($this->last[2]),
            'usual' => $hr[1] >= AIRDEFENDER_RX_HOUR_READY ? (int) round($hr[0]) : null,
            'learnLeft' => max(0, AIRDEFENDER_RX_LEARN - (int) $this->d['quietN']),
        ];
    }
}

/*
 * The receiver's stats.json beside its aircraft.json: [noise net of the gain (dB), messages a second] over the last
 * minute, or null (not a readsb or dump1090-fa receiver, or no noise figure). Noise minus gain: auto gain moves the
 * raw noise figure with it; without a gain figure, the raw noise.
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
    $gain = is_numeric($s['gain_db'] ?? null) ? (float) $s['gain_db'] : 0.0;
    return [(float) $m['local']['noise'] - $gain, (float) $msgs / $secs];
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
