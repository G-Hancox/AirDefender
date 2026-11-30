<?php
/*
 * Air Defender - Copyright (C) 2026 G Hancox. Created by G Hancox, built with Claude.
 * Licensed under the GNU GPL v2; see LICENSE.
 *
 * TRIAL ONLY (predictive branch): records how Predictive tracking does, to judge it before release. Remove this file,
 * scripts/airdefender_trial_report.php and the "TRIAL" block in airdefender_loop.php before publishing.
 *
 * On with predictTrial = "1" in the plugin's config file (no setting on the page). Then Air Defender checks around the
 * clock (not only at show times) and works out predictions even with Predictive tracking off ("shadow mode": the
 * heads are only closed early when it's ticked). One CSV line per event, in trial.csv in the plugin's folder:
 *   HIT      closed early for it, and it came inside: seconds closed early (lead_s), seconds watched before (watched_s),
 *            and how far past the limit it was first watched (start_nm)
 *   FALSE    closed early for it, but it never came inside (passed by or turned away): how close it got
 *   PASSED   watched (dashed line) but never close enough to close early, and never came inside
 *   MISSED   came inside without closing early first, and why (slow, no direction, watched but too quick, ...)
 *   CLOSURE  (Predictive tracking ticked) heads closed early for a prediction: how long, and whether anything came in
 */
require_once(__DIR__ . '/airdefender_paths.php');
require_once(__DIR__ . '/airdefender_adsb.php');
require_once(__DIR__ . '/airdefender_tracks.php');   // airdefender_track_key
require_once(__DIR__ . '/airdefender_predict.php');

const AIRDEFENDER_TRIAL_GIVE_UP_SEC = 30;   // predicted, then not for this long and never inside: FALSE

function airdefender_trial_file(): string
{
    return dirname(__DIR__) . '/trial.csv';   // the plugin's folder: FPP's logs folder is rotated
}

function airdefender_trial_write(string $type, array $f): void
{
    $file = airdefender_trial_file();
    $cols = ['time', 'type', 'id', 'hex', 'gs_kt', 'alt_ft', 'predicted_s', 'lead_s', 'watched_s', 'start_nm', 'closest_nm',
             'duration_s', 'note'];
    $new = !is_file($file);
    $row = ['time' => date('Y-m-d H:i:s'), 'type' => $type] + $f;
    $line = [];
    foreach ($cols as $c) {
        $v = (string) ($row[$c] ?? '');
        $line[] = preg_match('/[",\n]/', $v) ? '"' . str_replace('"', '""', $v) . '"' : $v;
    }
    @file_put_contents($file, ($new ? implode(',', $cols) . "\n" : '') . implode(',', $line) . "\n", FILE_APPEND | LOCK_EX);
}

/* Why an aircraft that came inside wasn't predicted. */
function airdefender_trial_why(array $p): string
{
    $gs = $p['info']['gs'] ?? null;
    if ($gs === null) { return 'no speed sent'; }
    if (($p['track'] ?? null) === null) { return 'no direction sent'; }
    if ($gs < AIRDEFENDER_PREDICT_MIN_KT) { return "slow ({$gs} kt)"; }
    if (!empty($p['ground'])) { return 'on the ground'; }
    return 'crossed your distance between checks without a prediction (turned in, or sped up)';
}

/* One check's aircraft (after predict_all). $st is the trial's memory, kept by the loop. */
function airdefender_trial_check(array $st, array $planes, float $lat, float $lon, float $maxNm, float $maxFt, int $now): array
{
    $eps = $st['eps'] ?? [];
    $wasInside = $st['inside'] ?? [];
    $last = $st['last'] ?? null;   // each aircraft at the last check (null: the trial's first check)
    $inside = [];
    $seen = [];
    foreach ($planes as $p) {
        $k = airdefender_track_key($p);
        $d = airdefender_distance_nm($lat, $lon, $p['lat'], $p['lon']);
        $in = empty($p['onGround']) && !isset($p['ignored']) && $p['altFt'] !== null && $p['altFt'] <= $maxFt && $d <= $maxNm;
        $base = ['id' => $p['id'], 'hex' => $p['info']['hex'] ?? '', 'gs_kt' => $p['info']['gs'] ?? '',
                 'alt_ft' => $p['altFt'] === null ? '' : (int) round($p['altFt'])];
        $seen[$k] = ['d' => $d, 'ft' => $p['altFt']];
        if ($in) {
            $inside[$k] = true;
            $e = $eps[$k] ?? null;
            if ($e !== null && isset($e['c0'])) {
                airdefender_trial_write('HIT', $base + ['predicted_s' => $e['s0'], 'lead_s' => $now - $e['c0'],
                    'watched_s' => $now - $e['t0'], 'start_nm' => round($e['d0'], 2), 'closest_nm' => round($d, 2)]);
            } elseif (!isset($wasInside[$k]) && $last !== null) {   // (already inside when the trial started: not counted)
                $prev = $last[$k] ?? null;
                if ($e !== null) {
                    $why = 'watched, but in before it was close enough to close early';
                } elseif ($prev === null) {
                    $why = 'first seen already inside (took off nearby, or just came into range)';
                } elseif ($prev['d'] <= $maxNm) {
                    $why = 'came down through your height limit' . (isset($p['info']['vs']) ? '' : ' (no climb rate sent)');
                } else {
                    $why = airdefender_trial_why($p);
                }
                airdefender_trial_write('MISSED', $base + ['closest_nm' => round($d, 2), 'watched_s' => $e ? $now - $e['t0'] : '',
                    'start_nm' => $e ? round($e['d0'], 2) : '', 'note' => $why]);
            }
            unset($eps[$k]);
            continue;
        }
        if (isset($p['pred'])) {
            if (!isset($eps[$k])) {
                $eps[$k] = ['t0' => $now, 'd0' => $d - $maxNm, 'min' => $d, 'last' => $now, 'base' => $base];
            }
            if (!empty($p['pred']['close']) && !isset($eps[$k]['c0'])) {
                $eps[$k]['c0'] = $now;
                $eps[$k]['s0'] = $p['pred']['s'];
            }
            $eps[$k]['last'] = $now;
        }
        if (isset($eps[$k])) {
            $eps[$k]['min'] = min($eps[$k]['min'], $d);
            $eps[$k]['seen'] = $now;
        }
    }
    // Predicted, then no longer, and never came inside (or gone from the flight data).
    foreach ($eps as $k => $e) {
        if ($now - $e['last'] >= AIRDEFENDER_TRIAL_GIVE_UP_SEC) {
            $why = ($e['seen'] ?? $e['last']) < $now ? 'left the flight data' : 'passed by or turned away';
            airdefender_trial_write(isset($e['c0']) ? 'FALSE' : 'PASSED', $e['base'] + ['predicted_s' => $e['s0'] ?? '',
                'watched_s' => $e['last'] - $e['t0'], 'start_nm' => round($e['d0'], 2), 'closest_nm' => round($e['min'], 2),
                'duration_s' => isset($e['c0']) ? $e['last'] - $e['c0'] : '', 'note' => $why]);
            unset($eps[$k]);
        }
    }
    $st['eps'] = $eps;
    $st['inside'] = $inside;
    $st['last'] = $seen;
    $st['anyInside'] = $inside !== [];
    return $st;
}

/* The heads closing and opening (only matters with Predictive tracking ticked). */
function airdefender_trial_safety(array $st, bool $wasSafe, bool $safe, string $reason, ?array $trigger, int $now): array
{
    if (!$wasSafe && $safe && $reason === 'aircraft' && isset($trigger['pred'])) {
        $st['cl'] = ['t' => $now, 'id' => $trigger['id'], 'hex' => $trigger['info']['hex'] ?? '', 'in' => false,
                     'pred' => $trigger['pred']['s']];
    }
    if (isset($st['cl']) && !empty($st['anyInside'])) {
        $st['cl']['in'] = true;
    }
    if (isset($st['cl']) && $wasSafe && !$safe) {
        $c = $st['cl'];
        airdefender_trial_write('CLOSURE', ['id' => $c['id'], 'hex' => $c['hex'], 'predicted_s' => $c['pred'],
            'duration_s' => $now - $c['t'], 'note' => $c['in'] ? 'useful: an aircraft came inside' : 'false: nothing came inside']);
        unset($st['cl']);
    }
    return $st;
}
