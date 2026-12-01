<?php
/*
 * Air Defender - Copyright (C) 2026 G Hancox. Created by G Hancox, built with Claude.
 * Licensed under the GNU GPL v2; see LICENSE.
 *
 * Tracks on the radar: where each aircraft that held the heads closed has been: the last 5 minutes while it was inside
 * the limits, a dot at most every 10 seconds plus where it is now, so a track looks the same at any check time and
 * stays at about 30 dots; each aircraft keeps its own track (by its transponder code, so tracks never swap between
 * aircraft); the loop keeps only the track of the aircraft holding the heads closed (another taking over clears the
 * old one), and clears it at the all clear. Kept in the loop's memory and
 * reported with the radar's other data (state.json, in /dev/shm where it can be: see airdefender_statefile.php), so
 * they add no writes of their own.
 */

require_once(__DIR__ . '/airdefender_adsb.php');

const AIRDEFENDER_TRACK_KEEP_SEC = 300;  // per aircraft: the last 5 minutes
const AIRDEFENDER_TRACK_EVERY_SEC = 10;  // a dot at most this often (plus where it is now)
const AIRDEFENDER_TRACK_AIRCRAFT = 10;   // aircraft at once

/* The key a track is kept under: the transponder code (ICAO hex), else the callsign. */
function airdefender_track_key(array $p): string
{
    $hex = strtolower(trim((string) ($p['info']['hex'] ?? '')));
    return $hex !== '' ? 'hex:' . $hex : 'id:' . (string) $p['id'];
}

/*
 * Add this check's position for every aircraft inside the limits (the ones that close the heads). $tracks is
 * key => ['id' => callsign, 'pts' => [[lat, lon, time], ...] (oldest first, at least 10 s apart), 'now' => [lat, lon]].
 */
function airdefender_tracks_add(array $tracks, array $planes, float $lat, float $lon, float $maxNm, float $maxFt, int $now): array
{
    foreach ($planes as $p) {
        if (!empty($p['onGround']) || $p['altFt'] === null || $p['altFt'] > $maxFt || isset($p['ignored'])
            || airdefender_distance_nm($lat, $lon, $p['lat'], $p['lon']) > $maxNm) {
            continue;
        }
        $key = airdefender_track_key($p);
        if (!isset($tracks[$key]) && count($tracks) >= AIRDEFENDER_TRACK_AIRCRAFT) {
            continue;
        }
        $pt = [round((float) $p['lat'], 5), round((float) $p['lon'], 5)];
        $tracks[$key]['id'] = (string) $p['id'];
        $tracks[$key]['now'] = $pt;
        $tracks[$key]['at'] = $now;   // inside at this check
        $pts = $tracks[$key]['pts'] ?? [];
        $last = end($pts);
        // A dot at most every 10 s, and one per position: a hovering aircraft doesn't pile up the same point.
        if ($last === false || ($now - $last[2] >= AIRDEFENDER_TRACK_EVERY_SEC && [$last[0], $last[1]] !== $pt)) {
            $pts[] = [$pt[0], $pt[1], $now];
        }
        $tracks[$key]['pts'] = array_values(array_filter($pts, function ($q) use ($now) {
            return $now - $q[2] <= AIRDEFENDER_TRACK_KEEP_SEC;
        }));
    }
    return $tracks;
}

/* For the radar: each track as distance (NM) and bearing (degrees) from the show, oldest first, ending where it is now. */
function airdefender_tracks_report(array $tracks, float $lat, float $lon): array
{
    $out = [];
    foreach ($tracks as $key => $t) {
        $pts = [];
        $line = array_map(function ($q) { return [$q[0], $q[1]]; }, $t['pts']);
        if (isset($t['now']) && end($line) !== $t['now']) {
            $line[] = $t['now'];
        }
        foreach ($line as [$plat, $plon]) {
            $pts[] = [round(airdefender_distance_nm($lat, $lon, $plat, $plon), 2), (int) round(airdefender_bearing($lat, $lon, $plat, $plon)) % 360];
        }
        $out[] = ['key' => $key, 'id' => $t['id'], 'pts' => $pts];
    }
    return $out;
}
