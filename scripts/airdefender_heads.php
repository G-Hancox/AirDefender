<?php
/*
 * Air Defender - Copyright (C) 2026 G Hancox. Created by G Hancox, built with Claude.
 * Licensed under the GNU GPL v2; see LICENSE.
 *
 * The Heads page: watch every moving head live, and (with the page switched On, while no show is playing) work one by
 * hand: shutter, dimmer, pan, tilt, and its lamp. Built on the same FPP overlays as plane safety and DeadZones aiming
 * (scripts/airdefender_controller.php, scripts/airdefender_aim.php): a channel is held at a value over the show and
 * given back by deleting the overlay. Nothing is ever written into a sequence.
 *
 * Rules:
 *   - On only while nothing is playing. A show starting turns it Off (the loop checks every second), and so does
 *     10 minutes without a press (the page asks "Are you still there?" at 5). Off puts every channel it touched back
 *     to the show, and turns off the lamps it struck (not when a show started: the show may need them).
 *   - Plane safety and Emergency close win: the shutter isn't opened while they hold the heads, and when they let go
 *     it is opened again only if the page still has it open.
 *   - The shutter isn't opened while the head points into one of its DeadZones or past its tilt limit.
 *   - Not while DeadZones aiming is using a head, and aiming can't start while this is On.
 *   - Lamp on / off: the fixture's control value is held for a few seconds, then let go (most fixtures ignore a
 *     blip, and holding it longer would fight the show). After Lamp off, Lamp on waits a few minutes (Settings): a
 *     hot discharge lamp can't strike again, and trying wears it.
 *
 * Kept in memory (/dev/shm/AirDefender/heads.json), never on the SD card. Every press is logged.
 */

require_once(__DIR__ . '/airdefender_statefile.php');
require_once(__DIR__ . '/airdefender_controller.php');
require_once(__DIR__ . '/airdefender_deadzones.php');
require_once(__DIR__ . '/airdefender_aim.php');

if (!function_exists('airdefender_heads_file')) {

    define('AIRDEFENDER_HEADS_IDLE_SEC', 600);    // Off after this long without a press
    define('AIRDEFENDER_HEADS_ASK_SEC', 300);     // the page asks "Are you still there?" after this long
    define('AIRDEFENDER_HEADS_COOLDOWN_MIN', 5);  // Lamp on waits this long after Lamp off, unless Settings say otherwise

    function airdefender_heads_file(): string
    {
        return dirname(airdefender_aim_file()) . '/heads.json';
    }

    /* The session, and the lamps' last-off times (kept while Off, for the re-strike wait). */
    function airdefender_heads_read(): array
    {
        $s = json_decode((string) @file_get_contents(airdefender_heads_file()), true);
        $s = is_array($s) ? $s : [];
        return [
            'on' => !empty($s['on']),
            'since' => (int) ($s['since'] ?? 0),
            'input' => (int) ($s['input'] ?? 0),
            'run' => $s['run'] ?? null,
            'set' => is_array($s['set'] ?? null) ? $s['set'] : [],            // head id => [role => value]
            'struck' => is_array($s['struck'] ?? null) ? $s['struck'] : [],   // head ids whose lamp was struck here
            'holds' => is_array($s['holds'] ?? null) ? $s['holds'] : [],      // head id => [ch, value, until, run, what]
            'lampOffAt' => is_array($s['lampOffAt'] ?? null) ? $s['lampOffAt'] : [],
        ];
    }

    function airdefender_heads_write(array $s): bool
    {
        return airdefender_write_atomic(airdefender_heads_file(), json_encode($s));
    }

    /* Read, change and write the session under one lock, so the page and the loop never undo each other. */
    function airdefender_heads_change(callable $work)
    {
        return airdefender_locked(airdefender_heads_file() . '.lock', function () use ($work) {
            $s = airdefender_heads_read();
            $result = $work($s);
            airdefender_heads_write($s);
            return $result;
        });
    }

    function airdefender_heads_log(string $message): void
    {
        if (function_exists('airdefender_log')) {
            airdefender_log($message);
        } elseif (function_exists('airdefender_write_log')) {
            airdefender_write_log($message);
        }
    }

    /* Every head on (from the file the compiled part uses), by id. */
    function airdefender_heads_list(): array
    {
        $dz = json_decode((string) @file_get_contents(airdefender_deadzones_file()), true);
        $out = [];
        foreach ((is_array($dz['heads'] ?? null) ? $dz['heads'] : []) as $h) {
            if (!empty($h['id']) && !empty($h['shutter'])) {
                $out[(int) $h['id']] = $h;
            }
        }
        return $out;
    }

    function airdefender_heads_has_lamp(array $h): bool
    {
        return !empty($h['lamp']) && isset($h['lampOn'], $h['lampOff']) && $h['lampOn'] !== null && $h['lampOff'] !== null;
    }

    /* Why the shutter mustn't open at this pan and tilt ('' if it may): a DeadZone of this head, or its tilt limit. */
    function airdefender_heads_blocked(array $h, ?int $pan, ?int $tilt): string
    {
        if ($pan === null || $tilt === null) {
            return '';
        }
        if ($tilt < (float) ($h['tiltMin'] ?? 0) || $tilt > (float) ($h['tiltMax'] ?? 255)) {
            return 'its tilt limit';
        }
        foreach ((is_array($h['zones'] ?? null) ? $h['zones'] : []) as $z) {
            $p = is_array($z['points'] ?? null) ? $z['points'] : [];
            $in = false;
            for ($i = 0, $j = count($p) - 1; $i < count($p); $j = $i++) {
                [$xi, $yi] = [(float) $p[$i][0], (float) $p[$i][1]];
                [$xj, $yj] = [(float) $p[$j][0], (float) $p[$j][1]];
                if (($yi > $tilt) !== ($yj > $tilt) && $pan < ($xj - $xi) * ($tilt - $yi) / (($yj - $yi) ?: 1e-9) + $xi) {
                    $in = !$in;
                }
            }
            if (count($p) >= 3 && $in) {
                $zn = trim((string) ($z['name'] ?? ''));
                return $zn !== '' ? "the DeadZone \"{$zn}\"" : 'a DeadZone';
            }
        }
        return '';
    }

    /*
     * Hold what the session has set for every head (re-sent each second by the loop: it puts it back after an fppd
     * restart, and re-opens a shutter plane safety has just let go of). Returns '' or FPP's error.
     */
    function airdefender_heads_apply(array &$s, array $heads): string
    {
        $run = AirDefenderOutputs::fppdRunId();
        if ($run === null) {
            return 'fppd is not running';
        }
        $s['run'] = $run;
        $out = new AirDefenderAimOutputs();
        $safety = airdefender_aim_safety_on();
        $err = '';
        foreach ($s['set'] as $id => $want) {
            $h = $heads[(int) $id] ?? null;
            if ($h === null) {
                continue;
            }
            $ok = true;
            foreach (['pan', 'tilt', 'dimmer'] as $role) {
                // The dimmer isn't touched while plane safety holds it (Close with: dimmer, or shutter and dimmer).
                if ($role === 'dimmer' && $safety && airdefender_close_with() !== 'shutter') {
                    continue;
                }
                if (isset($want[$role]) && !empty($h[$role])) {
                    $ok = $out->set((int) $h[$role], (int) $want[$role]) && $ok;
                }
            }
            if (isset($want['shutter']) && !$safety) {
                $open = $want['shutter'] === 'open'
                    && airdefender_heads_blocked($h, isset($want['pan']) ? (int) $want['pan'] : null, isset($want['tilt']) ? (int) $want['tilt'] : null) === '';
                $ok = $out->set((int) $h['shutter'], $open ? (int) ($h['open'] ?? 255) : (int) ($h['closed'] ?? 0)) && $ok;
            }
            if (!$ok && $err === '') {
                $err = $out->lastError;
            }
        }
        foreach ($s['holds'] as $hold) {
            if (($hold['run'] ?? null) === $run) {
                $out->set((int) $hold['ch'], (int) $hold['value']);
            }
        }
        return $err;
    }

    /* Give one head's channels back to the show (set, then delete: see airdefender_aim_end()). */
    function airdefender_heads_release(array $want, array $h, ?string $run): void
    {
        if ($run === null || $run !== AirDefenderOutputs::fppdRunId()) {
            return;   // fppd has restarted: its overlays are already gone
        }
        $out = new AirDefenderAimOutputs();
        foreach (['pan', 'tilt', 'dimmer', 'shutter'] as $role) {
            if (!isset($want[$role]) || empty($h[$role]) || ($role === 'shutter' && airdefender_aim_safety_on())
                || ($role === 'dimmer' && airdefender_aim_safety_on() && airdefender_close_with() !== 'shutter')) {
                continue;
            }
            $out->set((int) $h[$role], $role === 'shutter' ? (int) ($h['closed'] ?? 0) : 0);
            $out->clear((int) $h[$role]);
        }
    }

    /* Hold a lamp's on or off value for its hold time (the loop lets go). */
    function airdefender_heads_lamp_hold(array &$s, array $h, bool $on): bool
    {
        $run = AirDefenderOutputs::fppdRunId();
        $value = (int) ($on ? $h['lampOn'] : $h['lampOff']);
        $out = new AirDefenderAimOutputs();
        if ($run === null || !$out->set((int) $h['lamp'], $value)) {
            return false;
        }
        $s['holds'][(string) $h['id']] = ['ch' => (int) $h['lamp'], 'value' => $value, 'until' => time() + (int) ($h['lampHold'] ?? 15),
            'run' => $run, 'what' => $on ? 'on' : 'off'];
        return true;
    }

    /* Turn Off: everything touched back to the show, and (unless a show is starting) the lamps struck here off. */
    function airdefender_heads_off(array &$s, string $why, bool $lampsOff = true): void
    {
        if (!$s['on']) {
            return;
        }
        $heads = airdefender_heads_list();
        foreach ($s['set'] as $id => $want) {
            if (isset($heads[(int) $id])) {
                airdefender_heads_release($want, $heads[(int) $id], $s['run']);
            }
        }
        $off = [];
        foreach ($s['struck'] as $id) {
            $h = $heads[(int) $id] ?? null;
            if ($lampsOff && $h !== null && airdefender_heads_has_lamp($h) && airdefender_heads_lamp_hold($s, $h, false)) {
                $s['lampOffAt'][(string) $id] = time();
                $off[] = "MH{$id}";
            }
        }
        $kept = !$lampsOff && $s['struck'] ? ' Lamps turned on with Manual control were left on.' : '';
        $s = array_merge($s, ['on' => false, 'set' => [], 'struck' => [], 'since' => 0, 'input' => 0]);
        airdefender_heads_log("Manual control off ({$why}): heads back to the show."
            . ($off ? ' Lamp off sent to ' . implode(', ', $off) . '.' : '') . $kept);
    }

    /* Called by the detection loop every second. */
    function airdefender_heads_tick(?array $show, int $now): void
    {
        $peek = airdefender_heads_read();
        if (!$peek['on'] && !$peek['holds']) {
            return;   // Off with no lamp value held: nothing to do, nothing written
        }
        airdefender_heads_change(function (array &$s) use ($show, $now) {
            $run = AirDefenderOutputs::fppdRunId();
            if ($s['on']) {
                if ($show !== null && !empty($show['playing'])) {
                    airdefender_heads_off($s, 'a show started', false);
                } elseif ($now - $s['input'] >= AIRDEFENDER_HEADS_IDLE_SEC) {
                    airdefender_heads_off($s, '10 minutes with no input');
                } else {
                    airdefender_heads_apply($s, airdefender_heads_list());
                }
            }
            // Lamp values held long enough: let go (set, then delete, in the run they were set in).
            $out = new AirDefenderAimOutputs();
            foreach ($s['holds'] as $id => $hold) {
                if ($now < (int) $hold['until']) {
                    continue;
                }
                if (($hold['run'] ?? null) === $run && $run !== null) {
                    $out->set((int) $hold['ch'], (int) $hold['value']);
                    $out->clear((int) $hold['ch']);
                }
                unset($s['holds'][$id]);
            }
        });
    }

    /* Whether the page is On (DeadZones aiming checks this). */
    function airdefender_heads_on(): bool
    {
        return airdefender_heads_read()['on'];
    }

    /* For the page: the session, who holds each head, and the live values (from the compiled part). Reads only. */
    function airdefender_heads_status(): array
    {
        $s = airdefender_heads_read();
        $heads = airdefender_heads_list();
        $dz = json_decode((string) @file_get_contents(AirDefenderOutputs::FPPD_API . '/plugin-apis/AirDefender/deadzones', false,
            stream_context_create(['http' => ['timeout' => 2, 'ignore_errors' => true]])), true);
        $live = [];
        foreach ((is_array($dz['heads'] ?? null) ? $dz['heads'] : []) as $d) {
            $live[(int) ($d['id'] ?? 0)] = $d;
        }
        $fresh = is_array($dz) && isset($dz['liveAgeMs']) && $dz['liveAgeMs'] !== null && (int) $dz['liveAgeMs'] < 3000;
        $safety = airdefender_aim_safety_on();
        $aim = airdefender_aim_read();
        $cooldown = airdefender_heads_cooldown_sec();
        $now = time();
        $list = [];
        foreach ($heads as $id => $h) {
            $d = $live[$id] ?? [];
            $want = $s['set'][(string) $id] ?? null;
            $who = $s['on'] && $want ? 'heads' : ($aim !== null && (int) $aim['head'] === $id ? 'aiming'
                : ($safety ? 'airdefender' : (!empty($d['closed']) ? 'deadzones' : 'show')));
            $offAt = (int) ($s['lampOffAt'][(string) $id] ?? 0);
            $list[] = [
                'id' => $id, 'name' => (string) ($h['name'] ?? "MH{$id}"),
                'has' => ['pan' => !empty($h['pan']), 'tilt' => !empty($h['tilt']), 'dimmer' => !empty($h['dimmer']),
                    'lamp' => airdefender_heads_has_lamp($h)],
                'open' => (int) ($h['open'] ?? 255), 'closed' => (int) ($h['closed'] ?? 0),
                'live' => $fresh && is_array($d['live'] ?? null) ? $d['live'] : null,
                'who' => $who,
                'dzWhy' => !empty($d['closed']) ? ($d['reason'] === 'zone' ? ($d['zone'] ?: 'a zone') : ($d['reason'] === 'tilt' ? 'tilt limit' : 'another head')) : '',
                'set' => $want,
                'blocked' => $want ? airdefender_heads_blocked($h, isset($want['pan']) ? (int) $want['pan'] : null, isset($want['tilt']) ? (int) $want['tilt'] : null) : '',
                'lampWait' => $offAt ? max(0, $offAt + $cooldown - $now) : 0,
                'lampHolding' => $s['holds'][(string) $id]['what'] ?? null,
                'lampLeft' => isset($s['holds'][(string) $id]) ? max(0, (int) $s['holds'][(string) $id]['until'] - $now) : 0,
                'lampHold' => (int) ($h['lampHold'] ?? 15),
            ];
        }
        $playing = airdefender_aim_playing();
        return [
            'on' => $s['on'], 'since' => $s['since'], 'input' => $s['input'], 'now' => $now,
            'idleSec' => AIRDEFENDER_HEADS_IDLE_SEC, 'askSec' => AIRDEFENDER_HEADS_ASK_SEC,
            'playing' => $playing, 'safety' => $safety, 'aiming' => $aim !== null,
            'compiled' => is_array($dz), 'liveFresh' => $fresh,
            'heads' => $list,
        ];
    }

    function airdefender_heads_cooldown_sec(): int
    {
        $settings = function_exists('airdefender_load_settings') ? airdefender_load_settings() : [];
        $min = (int) ($settings['lampCooldown'] ?? AIRDEFENDER_HEADS_COOLDOWN_MIN);
        return 60 * ($min >= 0 && $min <= 30 ? $min : AIRDEFENDER_HEADS_COOLDOWN_MIN);
    }

    /*
     * The page's presses. $req: action (heads_on, heads_off, heads_keep, heads_set, heads_lamp), heads (1,3: the ticked
     * heads, by Air Defender's head number), and for
     * heads_set any of shutter (open|closed), dimmer, pan, tilt (0-255), center=1; for heads_lamp on=1|0.
     * Returns [http status, answer].
     */
    function airdefender_heads_request(array $req, string $from): array
    {
        $action = (string) ($req['action'] ?? '');
        $heads = airdefender_heads_list();
        $playing = $action === 'heads_off' || $action === 'heads_keep' ? false : airdefender_aim_playing();
        if ($playing === null) {
            return [503, ['error' => "Couldn't ask FPP whether a show is playing. Is fppd running?"]];
        }
        if ($playing) {
            return [409, ['error' => 'A show is playing. Manual control only works while nothing is playing.']];
        }
        if ($action === 'heads_on' && airdefender_aim_read() !== null) {
            return [409, ['error' => 'DeadZones aiming is using a head. Finish aiming first.']];
        }
        [$code, $answer] = airdefender_heads_change(function (array &$s) use ($action, $req, $heads, $from) {
            $now = time();
            if ($action === 'heads_on') {
                if (!$s['on']) {
                    $s = array_merge($s, ['on' => true, 'since' => $now, 'set' => [], 'struck' => []]);
                    airdefender_heads_log("Manual control on (from {$from}).");
                }
                $s['input'] = $now;
                return [200, []];
            }
            if ($action === 'heads_off') {
                airdefender_heads_off($s, "from {$from}");
                return [200, []];
            }
            if (!$s['on']) {
                return [409, ['error' => 'Manual control is off (it turns off after 10 minutes without a press, or when a show starts). Press On to start again.']];
            }
            $s['input'] = $now;
            if ($action === 'heads_keep') {
                return [200, []];
            }
            // The heads ticked on the page: heads=1,3 (head=1 still works), by Air Defender's head number (MH1 ...).
            $ids = [];
            foreach (explode(',', (string) ($req['heads'] ?? ($req['head'] ?? ''))) as $one) {
                if (isset($heads[(int) $one]) && !in_array((int) $one, $ids, true)) {
                    $ids[] = (int) $one;
                }
            }
            if (!$ids) {
                return [400, ['error' => 'Tick one or more heads first.']];
            }
            $mh = function (array $list): string { return implode(', ', array_map(function ($i) { return "MH{$i}"; }, $list)); };
            if ($action === 'heads_set') {
                $what = [];
                $center = !empty($req['center']);
                $values = [];
                foreach (['pan', 'tilt', 'dimmer'] as $role) {
                    if (isset($req[$role]) && is_numeric($req[$role])) {
                        $values[$role] = max(0, min(255, (int) $req[$role]));
                        $what[] = "{$role} {$values[$role]}";
                    }
                }
                $shutter = isset($req['shutter']) && in_array($req['shutter'], ['open', 'closed'], true) ? $req['shutter'] : null;
                if ($center) { $what[] = 'centred'; }
                if ($shutter !== null) { $what[] = "shutter {$shutter}"; }
                if (!$what) {
                    return [400, ['error' => 'Nothing to change.']];
                }
                $blocked = [];
                foreach ($ids as $id) {
                    $h = $heads[$id];
                    $want = $s['set'][(string) $id] ?? [];
                    foreach (['pan', 'tilt'] as $role) {
                        if ($center && !empty($h[$role])) { $want[$role] = 128; }
                    }
                    foreach ($values as $role => $v) {
                        if (!empty($h[$role])) { $want[$role] = $v; }   // a head without that channel is left out
                    }
                    if ($shutter !== null) { $want['shutter'] = $shutter; }
                    if ($want) {
                        $s['set'][(string) $id] = $want;
                    }
                    if (($want['shutter'] ?? '') === 'open'
                        && airdefender_heads_blocked($h, isset($want['pan']) ? (int) $want['pan'] : null, isset($want['tilt']) ? (int) $want['tilt'] : null) !== '') {
                        $blocked[] = $id;
                    }
                }
                $err = airdefender_heads_apply($s, $heads);
                airdefender_heads_log("Manual control: " . $mh($ids) . ' ' . implode(', ', $what) . " (from {$from}).");
                $note = $shutter === 'open' && airdefender_aim_safety_on()
                    ? 'Air Defender is holding the heads closed, so the shutters stay closed until it lets go.'
                    : ($blocked ? 'The shutter stays closed on ' . $mh($blocked) . ' while ' . (count($blocked) === 1 ? 'it points' : 'they point')
                        . ' into a DeadZone or past the tilt limit.' : '');
                return $err !== '' ? [500, ['error' => "FPP refused: {$err}"]] : [200, ['note' => $note]];
            }
            if ($action === 'heads_lamp') {
                $on = !empty($req['on']);
                $done = $noLamp = $hot = [];
                $failed = false;
                foreach ($ids as $id) {
                    $h = $heads[$id];
                    if (!airdefender_heads_has_lamp($h)) {
                        $noLamp[] = $id;
                        continue;
                    }
                    if ($on && (int) ($s['lampOffAt'][(string) $id] ?? 0) + airdefender_heads_cooldown_sec() > $now) {
                        $hot[] = $id;   // a hot lamp can't strike again yet
                        continue;
                    }
                    if (!airdefender_heads_lamp_hold($s, $h, $on)) {
                        $failed = true;
                        continue;
                    }
                    $done[] = $id;
                    if ($on) {
                        $s['struck'] = array_values(array_unique(array_merge($s['struck'], [$id])));
                    } else {
                        $s['lampOffAt'][(string) $id] = $now;
                        $s['struck'] = array_values(array_diff($s['struck'], [$id]));
                    }
                }
                if ($done) {
                    airdefender_heads_log("Manual control: " . $mh($done) . ' Lamp ' . ($on ? 'on' : 'off') . " (from {$from}).");
                }
                $notes = [];
                if ($hot) { $notes[] = $mh($hot) . ' still cooling down after Lamp off'; }
                if ($noLamp) { $notes[] = $mh($noLamp) . ' ' . (count($noLamp) === 1 ? 'has' : 'have') . ' no lamp settings (Settings, Moving heads)'; }
                if ($failed) { $notes[] = "FPP refused a lamp's channel"; }
                $note = $notes ? ($done ? 'Sent to ' . $mh($done) . '. Not sent: ' : 'Not sent: ') . implode('; ', $notes) . '.' : '';
                return $done ? [200, ['note' => $note, 'sent' => $mh($done)]] : [409, ['error' => $note]];
            }
            return [400, ['error' => 'Unknown action']];
        });
        if ($code === 200) {
            $answer += ['heads' => airdefender_heads_status()];
        }
        return [$code, $answer];
    }
}
