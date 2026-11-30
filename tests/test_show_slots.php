<?php
/*
 * Air Defender - Copyright (C) 2026 G Hancox. Licensed under the GNU GPL v2; see LICENSE.
 *
 * Only selected playlists, with Remote Falcon: which playlist decides a schedule slot. No FPP needed:
 *   php tests/test_show_slots.php [scripts folder]
 *   1. A ticked Remote Falcon request inside an unticked slot (Off Hours) counts only while it plays.
 *   2. A request inside a ticked show's slot keeps counting, even if its playlist isn't ticked.
 *   3. Unticking the show forgets its slot at once.
 */
$src = $argv[1] ?? dirname(__DIR__) . '/scripts';
require "$src/airdefender_playlists.php";
$failures = 0;
function check($what, $ok) { global $failures; if (!$ok) $failures++; echo ($ok ? "ok:   " : "FAIL: ") . "$what\n"; }

// Replays the loop's steps: remember the slot's playlist, the ticked slot, then whether it counts.
function night(array $steps, array $only): array
{
    $ownerSlot = $owner = $tickedSlot = $tickedName = '';
    $out = [];
    foreach ($steps as [$slot, $current]) {
        $show = ['slot' => $slot, 'current' => $current, 'playing' => $current !== ''];
        if ($tickedSlot !== '' && !airdefender_slot_still_ticked($tickedSlot, $tickedName, $only)) {
            $tickedSlot = $tickedName = '';
        }
        [$ownerSlot, $owner] = airdefender_slot_owner($ownerSlot, $owner, $show);
        [$tickedSlot, $tickedName] = airdefender_ticked_slot($tickedSlot, $tickedName, $ownerSlot, $owner, $show, $only);
        $out[] = $show['playing'] && airdefender_current_counts($show, $only, $tickedSlot);
    }
    return $out;
}
$only = ['Christmas Show', 'RF', 'Halloween Nightly Show'];
$show = '1700000000|1700010000';
$off = '1700010000|1700080000';

// Last night: the show, then Off Hours, a viewer request through RF at 10 pm, then Off Hours till morning.
$r = night([[$show, 'Christmas Show'], [$show, 'RF'], [$show, 'Christmas Show'],
    [$off, 'Christmas Off Hours'], [$off, 'RF'], [$off, 'Christmas Off Hours'], [$off, 'Christmas Off Hours']], $only);
check('the show counts, and a request inside it', $r[0] && $r[1] && $r[2]);
check('Off Hours does not count', !$r[3]);
check('a ticked RF request during Off Hours counts while it plays', $r[4]);
check('Off Hours after the request: not counted (the bug: it counted all night)', !$r[5] && !$r[6]);

// RF not ticked: a request inside the ticked show still counts (what the slot rule is for).
$r = night([[$show, 'Christmas Show'], [$show, 'RF'], [$show, 'Christmas Show']], ['Christmas Show']);
check('unticked RF inside the ticked show: counts', $r[0] && $r[1] && $r[2]);
$r = night([[$off, 'Christmas Off Hours'], [$off, 'RF'], [$off, 'Christmas Off Hours']], ['Christmas Show']);
check('unticked RF inside Off Hours: nothing counts', !$r[0] && !$r[1] && !$r[2]);

// Unticking the show mid-slot forgets it at once.
$ownerSlot = $owner = $tickedSlot = $tickedName = '';
$s = ['slot' => $show, 'current' => 'Christmas Show', 'playing' => true];
[$ownerSlot, $owner] = airdefender_slot_owner($ownerSlot, $owner, $s);
[$tickedSlot, $tickedName] = airdefender_ticked_slot($tickedSlot, $tickedName, $ownerSlot, $owner, $s, $only);
check('unticking the show forgets its slot', $tickedSlot === $show && !airdefender_slot_still_ticked($tickedSlot, $tickedName, ['RF']));

echo $failures ? "$failures FAILED\n" : "All passed\n";
exit($failures ? 1 : 0);
