<?php
/*
 * Air Defender - Copyright (C) 2026 G Hancox. Created by G Hancox, built with Claude.
 * Licensed under the GNU GPL v2; see LICENSE.
 *
 * Tracks on the radar: where each aircraft that held the heads closed has been. A point is added at each check while
 * it is inside the limits; each aircraft keeps its own track (by its transponder code, so tracks never swap between
 * aircraft), and all of them are kept until the all clear, then cleared together. Kept in the loop's memory and
 * reported with the radar's other data (state.json, in /dev/shm where it can be: see airdefender_statefile.php), so
 * they add no writes of their own.
 */

require_once(__DIR__ . '/airdefender_adsb.php');

const AIRDEFENDER_TRACK_POINTS = 30;     // per aircraft: 5 minutes at a 10-second check
const AIRDEFENDER_TRACK_AIRCRAFT = 10;   // aircraft at once

/* The key a track is kept under: the transponder code (ICAO hex), else the callsign. */
function airdefender_track_key(array $p): string
{
    $hex = strtolower(trim((string) ($p['info']['hex'] ?? '')));
    return $hex !== '' ? 'hex:' . $hex : 'id:' . (string) $p['id'];
}

/*
 * Add this check's position for every aircraft inside the limits (the ones that close the heads). $tracks is
 * key => ['id' => callsign, 'pts' => [[lat, lon], ...]], oldest first.
 */
function airdefender_tracks_add(array $tracks, array $planes, float $lat, float $lon, float $maxNm, float $maxFt): array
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
        $pts = $tracks[$key]['pts'] ?? [];
        if (end($pts) !== $pt) {   // one point per position: a hovering aircraft doesn't pile up the same point
            $pts[] = $pt;
        }
        $tracks[$key]['pts'] = array_slice($pts, -AIRDEFENDER_TRACK_POINTS);
    }
    return $tracks;
}

/* For the radar: each track as distance (NM) and bearing (degrees) from the show, oldest first. */
function airdefender_tracks_report(array $tracks, float $lat, float $lon): array
{
    $out = [];
    foreach ($tracks as $key => $t) {
        $pts = [];
        foreach ($t['pts'] as [$plat, $plon]) {
            $pts[] = [round(airdefender_distance_nm($lat, $lon, $plat, $plon), 2), (int) round(airdefender_bearing($lat, $lon, $plat, $plon)) % 360];
        }
        $out[] = ['key' => $key, 'id' => $t['id'], 'pts' => $pts];
    }
    return $out;
}
