<?php
/*
 * Air Defender - Copyright (C) 2026 G Hancox. Licensed under the GNU GPL v2; see LICENSE.
 *
 * This show's count per aircraft, for the dashboard's aircraft card: how many times it was seen (passes through the
 * dashboard's aircraft list; it counts again after AIRDEFENDER_SEEN_GAP_SEC gone) and when it closed the heads.
 * Kept in the loop's memory only, never written to the SD card. It starts again when Air Defender starts and each
 * time it starts checking for a show. Aircraft are matched by their ICAO hex, so a new callsign is the same plane.
 */

const AIRDEFENDER_SEEN_GAP_SEC = 600;      // gone this long, then back: a new pass
const AIRDEFENDER_SEEN_KEEP_SEC = 43200;   // not seen for 12 hours: forgotten (for Air Defender left checking all day)

/* The plane's key: its hex (top level in the dashboard list, in 'info' in the feed's planes), else its callsign. */
function airdefender_seen_key(array $p): string
{
    $hex = strtolower(trim((string) ($p['hex'] ?? $p['info']['hex'] ?? '')));
    if ($hex !== '') {
        return $hex;
    }
    $id = trim((string) ($p['id'] ?? ''));
    return $id !== '' ? "id:{$id}" : '';
}

/* Count the planes in the dashboard's list ($nearby) at this check. */
function airdefender_seen_update(array $seen, array $nearby, int $now): array
{
    foreach ($nearby as $p) {
        $k = airdefender_seen_key($p);
        if ($k === '') {
            continue;
        }
        $e = $seen[$k] ?? ['seen' => 0, 'closed' => [], 'last' => 0];
        if ($now - $e['last'] > AIRDEFENDER_SEEN_GAP_SEC) {
            $e['seen']++;
        }
        $e['last'] = $now;
        $seen[$k] = $e;
    }
    return $seen;
}

/* The heads just closed for $trigger: note the time against that plane. */
function airdefender_seen_closed(array $seen, array $trigger, int $now): array
{
    $k = airdefender_seen_key($trigger);
    if ($k === '') {
        return $seen;
    }
    $e = $seen[$k] ?? ['seen' => 0, 'closed' => [], 'last' => 0];
    if ($e['seen'] === 0 || $now - $e['last'] > AIRDEFENDER_SEEN_GAP_SEC) {
        $e['seen']++;   // closed the heads before it was in the list (Predictive tracking, a gap): still a pass
    }
    $e['last'] = $now;
    $e['closed'][] = $now;
    $seen[$k] = $e;
    return $seen;
}

/* Forget planes not seen for AIRDEFENDER_SEEN_KEEP_SEC, so a show that never stops doesn't count (or grow) forever. */
function airdefender_seen_prune(array $seen, int $now): array
{
    foreach ($seen as $k => $e) {
        if ($now - $e['last'] > AIRDEFENDER_SEEN_KEEP_SEC) {
            unset($seen[$k]);
        }
    }
    return $seen;
}

/* Add this show's count to each plane in the dashboard's list: seenN, and closedAt (times, oldest first). */
function airdefender_seen_report(array $seen, array $nearby): array
{
    foreach ($nearby as $i => $p) {
        $e = $seen[airdefender_seen_key($p)] ?? null;
        if ($e !== null) {
            $nearby[$i]['seenN'] = $e['seen'];
            if ($e['closed']) {
                $nearby[$i]['closedAt'] = $e['closed'];
            }
        }
    }
    return $nearby;
}
