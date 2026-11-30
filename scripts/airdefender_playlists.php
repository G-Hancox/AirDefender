<?php
/*
 * Air Defender - Copyright (C) 2026 G Hancox. Created by G Hancox, built with Claude.
 * Licensed under the GNU GPL v2; see LICENSE.
 *
 * "Only selected playlists": the playlists Air Defender checks for aircraft
 * during, when When to Check is set to it (checkWhen = playing). Saved in the
 * config as checkPlaylists, each name URL-encoded and joined with commas (a
 * playlist name may contain spaces, commas or quotes). Empty means every
 * playlist.
 */

require_once(__DIR__ . "/airdefender_fpp.php");

/* The playlists in FPP, by name, sorted ([] when FPP can't be asked). */
function airdefender_playlist_names(): array
{
    return airdefender_fpp_playlists() ?? [];
}

function airdefender_decode_playlists(string $saved): array
{
    $out = [];
    foreach (explode(',', $saved) as $part) {
        $name = urldecode(trim($part));   // also takes '+' for a space, as form encoding writes it
        if ($name !== '') {
            $out[] = $name;
        }
    }
    return array_values(array_unique($out));
}

/* Whether a playlist counts: every playlist does when the list is empty. */
function airdefender_playlist_selected(string $name, array $only): bool
{
    return $only === [] || in_array($name, $only, true);
}

/*
 * The remembered slot only stands while the playlist that set it is still
 * ticked: unticking it (or ticking none) forgets the slot at once, instead of
 * checking on until the slot ends or FPPD restarts.
 */
function airdefender_slot_still_ticked(string $tickedSlot, string $tickedName, array $only): bool
{
    return $tickedSlot !== '' && $only !== [] && in_array($tickedName, $only, true);
}

/*
 * Whether what is playing now counts: a selected playlist, or anything played
 * inside the schedule slot of a ticked one ($tickedSlot), such as a Remote
 * Falcon request inserted into the show. Nothing ticked: every playlist counts.
 */
function airdefender_current_counts(array $show, array $only, string $tickedSlot): bool
{
    return airdefender_playlist_selected($show['current'], $only)
        || ($show['slot'] !== '' && $show['slot'] === $tickedSlot);
}

/*
 * The playlist a schedule slot was booked for. FPP's status names only what is
 * playing now, which during a Remote Falcon request is the request's playlist,
 * so the slot's own playlist is the first one seen playing in it. Returns
 * [slot, playlist]. (If Air Defender starts in the middle of a request, the
 * request's playlist stands for the slot until the next slot.)
 */
function airdefender_slot_owner(string $ownerSlot, string $owner, ?array $show): array
{
    if ($show === null || $show['slot'] === '' || $show['current'] === '' || $show['slot'] === $ownerSlot) {
        return [$ownerSlot, $owner];
    }
    return [$show['slot'], $show['current']];
}

/*
 * The slot to keep counting: one booked for a ticked playlist, so a request
 * played inside the show still counts. A ticked playlist (Remote Falcon's, say)
 * played inside a slot booked for an unticked one counts only while it plays:
 * it must not make the whole unticked slot (Off Hours, all night) count.
 * Returns [tickedSlot, tickedName].
 */
function airdefender_ticked_slot(string $tickedSlot, string $tickedName, string $ownerSlot, string $owner, ?array $show, array $only): array
{
    if ($show !== null && $show['slot'] !== '' && $show['slot'] === $ownerSlot && $only !== []
        && in_array($owner, $only, true)) {
        return [$ownerSlot, $owner];
    }
    return [$tickedSlot, $tickedName];
}
