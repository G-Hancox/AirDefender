<?php
/*
 * Air Defender - Copyright (C) 2026 G Hancox. Created by G Hancox, built with Claude.
 * Licensed under the GNU GPL v2; see LICENSE.
 *
 * DeadZones, the PHP side. The compiled part (src/AirDefenderPlugin.cpp, loaded
 * into fppd) does the per-frame check; all it knows comes from one file this
 * writes, plugindata/AirDefender/deadzones.json: whether DeadZones is on, and
 * for each head its shutter, pan and tilt channels, how fast it turns, and its
 * zones. The detection loop keeps that file up to date, writing it only when
 * something in it changes (a setting, a zone, a head re-patched), so the SD
 * card is left alone the rest of the time.
 *
 * The zones themselves are the user's, kept in plugindata/AirDefender/zones.json:
 *   { "margin": 3, "holdMs": 250,
 *     "heads": { "1": { "tiltMin": 0, "tiltMax": 255,
 *                       "zones": [ { "name": "House", "points": [[100,50],[150,50],[150,100]],
 *                                    "alsoCloses": [2] } ] } } }
 * Points are pan and tilt channel values (0-255) of that head.
 */

require_once(__DIR__ . '/airdefender_paths.php');
require_once(__DIR__ . '/airdefender_files.php');

if (!function_exists('airdefender_deadzones_file')) {

    /*
     * Where DeadZones keeps its files: FPP's plugindata/AirDefender folder, made if
     * needed. If that can't be written (seen in FPP's Docker image, where the
     * plugindata folder belongs to root), the plugin's own folder instead. The
     * compiled part looks in both.
     */
    function airdefender_deadzones_dir(): string
    {
        static $dir = null;
        if ($dir === null) {
            $data = airdefender_plugindata_dir();
            if (!is_dir($data)) {
                @mkdir(dirname($data), 0755, true);   // FPP's plugindata folder
                @mkdir($data, 0700);
            }
            $dir = is_dir($data) && is_writable($data) ? $data : dirname(__DIR__);
        }
        return $dir;
    }

    function airdefender_deadzones_file(): string
    {
        return airdefender_deadzones_dir() . '/deadzones.json';
    }

    function airdefender_deadzones_zones_file(): string
    {
        return airdefender_deadzones_dir() . '/zones.json';
    }

    /* The user's zones, or an empty set. Read again only when the file changes. */
    function airdefender_deadzones_zones(): array
    {
        static $cache = [], $stamp = null;
        $file = airdefender_deadzones_zones_file();
        clearstatcache(true, $file);
        // Inode too: times are whole seconds, so two saves in one second leaving the same size were missed.
        // Every save renames a new file in, so the inode changes each time.
        $st = @stat($file);
        $now = $st === false ? '' : $st['ino'] . ':' . $st['mtime'] . ':' . $st['size'];
        if ($now !== $stamp) {
            $stamp = $now;
            $data = json_decode((string) @file_get_contents($file), true);
            $cache = is_array($data) ? $data : [];
        }
        return $cache;
    }

    /*
     * What the compiled part needs, from the settings, the user's zones and the
     * heads as resolved by airdefender_resolve_heads() (so a head re-patched in
     * xLights is followed here too). Every head that is on and has a shutter
     * channel is included: the Heads page and its live readout use them all,
     * and DeadZones leaves a head without pan and tilt (0 here) alone.
     */
    function airdefender_deadzones_runtime(array $settings, array $resolved, array $zones): array
    {
        $on = function ($key) use ($settings) {
            return in_array(strtolower(trim((string) ($settings[$key] ?? '0'))), ['1', 'true', 'yes', 'on', 'y'], true);
        };
        $int = function ($key, $default, $min, $max) use ($settings) {
            $v = (int) ($settings[$key] ?? 0);
            return $v >= $min && $v <= $max ? $v : $default;
        };
        // A 0-255 value the user typed, or null when the box was left empty.
        $byte = function ($key) use ($settings) {
            $v = trim((string) ($settings[$key] ?? ''));
            return $v !== '' && is_numeric($v) && (int) $v >= 0 && (int) $v <= 255 ? (int) $v : null;
        };
        $out = [
            // Its own switch: DeadZones runs with aircraft checking (Enable Air Defender) on or off.
            'enabled' => $on('deadZonesEnabled'),
            // Only while a sequence plays (the default), or on everything FPP outputs (test patterns, effects too).
            'onlyWhilePlaying' => (string) ($settings['deadZonesWhen'] ?? 'playing') !== 'always',
            'margin' => max(0, min(50, (float) ($zones['margin'] ?? 3))),
            'holdMs' => max(0, min(5000, (int) ($zones['holdMs'] ?? 250))),
            'heads' => [],
        ];
        foreach ($resolved as $n => $h) {
            $offset = (int) ($settings["head{$n}Offset"] ?? 1);
            $pan = $int("head{$n}PanCh", 0, 1, 512);
            $tilt = $int("head{$n}TiltCh", 0, 1, 512);
            if (empty($h['enabled']) || empty($h['channel']) || $offset < 1) {
                continue;
            }
            // The head's first FPP channel: its shutter's FPP channel, less where the shutter is in the fixture.
            $start = (int) $h['channel'] - $offset + 1;
            if ($start < 1) {
                continue;
            }
            $mine = is_array($zones['heads'][(string) $n] ?? null) ? $zones['heads'][(string) $n] : [];
            if ((float) ($mine['tiltMin'] ?? 0) >= (float) ($mine['tiltMax'] ?? 255)) {
                unset($mine['tiltMin'], $mine['tiltMax']);   // crossed limits would close this head all show long
            }
            $list = [];
            foreach ((is_array($mine['zones'] ?? null) ? $mine['zones'] : []) as $z) {
                $points = [];
                foreach ((is_array($z['points'] ?? null) ? $z['points'] : []) as $p) {
                    if (is_array($p) && count($p) >= 2 && is_numeric($p[0]) && is_numeric($p[1])) {
                        $points[] = [max(0, min(255, (float) $p[0])), max(0, min(255, (float) $p[1]))];
                    }
                }
                if (count($points) >= 3) {
                    $list[] = [
                        'name' => substr(trim((string) ($z['name'] ?? '')), 0, 40),
                        'points' => $points,
                        // Each head is mapped on its own: a zone closes only the head it was marked with.
                        'alsoCloses' => [],
                    ];
                }
            }
            $out['heads'][] = [
                'id' => (int) $n,
                'name' => (string) $h['label'],
                'shutter' => (int) $h['channel'],
                'closed' => (int) $h['closed'],
                'pan' => $pan ? $start + $pan - 1 : 0,
                'tilt' => $tilt ? $start + $tilt - 1 : 0,
                'panRange' => $int("head{$n}PanRange", 540, 1, 3600),
                'panSlew' => $int("head{$n}PanSlew", 180, 1, 3600),
                'tiltRange' => $int("head{$n}TiltRange", 270, 1, 3600),
                'tiltSlew' => $int("head{$n}TiltSlew", 180, 1, 3600),
                // For aiming (scripts/airdefender_aim.php): dimmer FPP channel (0 if not set) and the shutter's open value.
                // An LED head's Shutter ch. is its dimmer: then it's only the shutter here, so plane safety and the
                // DeadZones keep it closed (aiming and the Heads page never drive it as a dimmer on its own).
                'dimmer' => ($dim = $int("head{$n}DimmerCh", 0, 1, 512)) && $start + $dim - 1 !== (int) $h['channel'] ? $start + $dim - 1 : 0,
                'open' => max(0, min(255, (int) ($settings["head{$n}ShutterOpen"] ?? 255))),
                'tiltMin' => max(0, min(255, (float) ($mine['tiltMin'] ?? 0))),
                'tiltMax' => max(0, min(255, (float) ($mine['tiltMax'] ?? 255))),
                'zones' => $list,
                // For the Heads page's Lamp on / Lamp off (Settings, Moving heads, Lamp): FPP channel (0 if not set),
                // the values from the fixture's chart (null if not entered) and how long to hold them.
                'lamp' => ($lamp = $int("head{$n}LampCh", 0, 1, 512)) ? $start + $lamp - 1 : 0,
                'lampOn' => $byte("head{$n}LampOn"),
                'lampOff' => $byte("head{$n}LampOff"),
                'lampHold' => $int("head{$n}LampHold", 15, 1, 30),
            ];
        }
        return $out;
    }

    /*
     * Keep deadzones.json matching the settings. Called by the loop every
     * second; writes only when the content differs from what is on disk. A
     * setup with no heads that has never turned DeadZones on never gets the
     * file at all.
     */
    function airdefender_deadzones_sync(array $settings, array $resolved): void
    {
        static $last = null, $failed = false;
        $file = airdefender_deadzones_file();
        $runtime = airdefender_deadzones_runtime($settings, $resolved, airdefender_deadzones_zones());
        $json = json_encode($runtime, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        if ($json === $last) {
            return;
        }
        if ($last === null) {
            $onDisk = @file_get_contents($file);
            if ($onDisk === $json || ($onDisk === false && !$runtime['enabled'] && !$runtime['heads'])) {
                $last = $json;
                return;
            }
        }
        // Written atomically (airdefender_files.php), so fppd never reads half a file.
        if (airdefender_write_atomic($file, $json)) {
            $last = $json;
            $failed = false;
        } elseif (empty($failed)) {
            $failed = true;   // said once, not every second
            if (function_exists('airdefender_log')) {
                airdefender_log("DeadZones: could not write {$file}; DeadZones can't use the latest settings until it can.");
            }
        }
    }
}

if (!function_exists('airdefender_zones_request')) {

    define('AIRDEFENDER_ZONES_PER_HEAD', 16);
    define('AIRDEFENDER_ZONE_POINTS', 64);

    /* Save the user's zones (zones.json), only when they change something on the Zones page. */
    function airdefender_zones_write(array $z): bool
    {
        $file = airdefender_deadzones_zones_file();
        if (!airdefender_write_atomic($file, json_encode($z, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES))) {
            return false;
        }
        @chmod($file, 0644);
        return true;
    }

    /* One head's zones and tilt limits, tidied. */
    function airdefender_zones_head(array $z, int $id): array
    {
        $h = is_array($z['heads'][(string) $id] ?? null) ? $z['heads'][(string) $id] : [];
        $out = [
            'tiltMin' => max(0, min(255, (int) ($h['tiltMin'] ?? 0))),
            'tiltMax' => max(0, min(255, (int) ($h['tiltMax'] ?? 255))),
            'zones' => array_values(is_array($h['zones'] ?? null) ? $h['zones'] : []),
            // Up to two easy-to-find spots, marked with the zones, to re-align them by next season.
            'landmarks' => [],
        ];
        // Limits that cross would block every tilt, keeping that head's shutter closed the whole show. Setting them
        // refuses that (and so does re-align), so this only catches an imported or hand-edited file: drop them.
        if ($out['tiltMin'] >= $out['tiltMax']) {
            $out['tiltMin'] = 0;
            $out['tiltMax'] = 255;
        }
        foreach (['1', '2'] as $slot) {
            $l = $h['landmarks'][$slot] ?? null;
            if (is_array($l) && is_numeric($l[0] ?? null) && is_numeric($l[1] ?? null)) {
                $out['landmarks'][$slot] = [max(0, min(255, (int) $l[0])), max(0, min(255, (int) $l[1]))];
            }
        }
        if (is_array($h['beforeRealign'] ?? null)) {
            $out['beforeRealign'] = $h['beforeRealign'];   // what Undo re-align puts back
        }
        return $out;
    }

    /*
     * Move a head's zones (and tilt limit) to where its landmarks are now: with one landmark, everything
     * shifts by the same amount; with two, it also turns and stretches to match (the head was remounted a
     * little twisted, or nearer). Returns [new head, error].
     */
    function airdefender_zones_realign(array $h, array $now): array
    {
        $old = $h['landmarks'];
        $slots = array_values(array_filter(['1', '2'], function ($s) use ($old, $now) { return isset($old[$s], $now[$s]); }));
        if (!$slots) {
            return [null, 'Mark where at least one landmark is now (and it must have been saved with the zones).'];
        }
        $a = $old[$slots[0]]; $a2 = $now[$slots[0]];
        $s = 1.0; $cos = 1.0; $sin = 0.0;
        if (count($slots) === 2) {
            $b = $old[$slots[1]]; $b2 = $now[$slots[1]];
            $vx = $b[0] - $a[0]; $vy = $b[1] - $a[1]; $wx = $b2[0] - $a2[0]; $wy = $b2[1] - $a2[1];
            $lv = sqrt($vx * $vx + $vy * $vy); $lw = sqrt($wx * $wx + $wy * $wy);
            if ($lv >= 8 && $lw >= 8) {
                $s = $lw / $lv;
                $turn = atan2($wy, $wx) - atan2($vy, $vx);
                $cos = cos($turn); $sin = sin($turn);
                if ($s < 0.6 || $s > 1.6 || abs($turn) > 0.6) {
                    return [null, "The two landmarks have moved too differently to line the zones up (the head looks quite differently mounted). Check you aimed at the same two spots; if the head really moved a lot, re-mark its zones."];
                }
            }
        }
        $map = function ($p) use ($a, $a2, $s, $cos, $sin) {
            $x = $p[0] - $a[0]; $y = $p[1] - $a[1];
            return [max(0, min(255, (int) round($a2[0] + $s * ($x * $cos - $y * $sin)))),
                    max(0, min(255, (int) round($a2[1] + $s * ($x * $sin + $y * $cos))))];
        };
        $before = ['tiltMin' => $h['tiltMin'], 'tiltMax' => $h['tiltMax'], 'zones' => $h['zones'], 'landmarks' => $h['landmarks']];
        foreach ($h['zones'] as $i => $zone) {
            $h['zones'][$i]['points'] = array_map($map, $zone['points']);
        }
        // The tilt limit moves up or down with the first landmark.
        $dy = $a2[1] - $a[1];
        if ($h['tiltMin'] > 0) { $h['tiltMin'] = max(0, min(254, $h['tiltMin'] + $dy)); }
        if ($h['tiltMax'] < 255) { $h['tiltMax'] = max(1, min(255, $h['tiltMax'] + $dy)); }
        if ($h['tiltMin'] >= $h['tiltMax']) {
            return [null, "Moving the tilt limit with the landmarks would make the two limits cross, which would keep this head's shutter closed all the time. Clear the tilt limit and set it again after re-aligning."];
        }
        foreach ($slots as $slot) {
            $h['landmarks'][$slot] = $now[$slot];
        }
        $h['beforeRealign'] = $before;
        return [$h, null];
    }

    /* A whole zones file from Export, checked and tidied (bad zones are left out). Null if it isn't one. */
    function airdefender_zones_clean_import($data): ?array
    {
        if (!is_array($data) || !is_array($data['heads'] ?? null)) {
            return null;
        }
        $out = ['heads' => []];
        foreach ($data['heads'] as $id => $h) {
            $id = (int) $id;
            if ($id < 1 || $id > 8 || !is_array($h)) {
                continue;
            }
            $clean = airdefender_zones_head(['heads' => [(string) $id => $h]], $id);
            unset($clean['beforeRealign']);
            $zones = [];
            foreach ($clean['zones'] as $zone) {
                $pts = [];
                foreach ((is_array($zone['points'] ?? null) ? $zone['points'] : []) as $p) {
                    if (is_array($p) && is_numeric($p[0] ?? null) && is_numeric($p[1] ?? null)) {
                        $pts[] = [max(0, min(255, (int) $p[0])), max(0, min(255, (int) $p[1]))];
                    }
                }
                if (count($pts) >= 3 && count($pts) <= AIRDEFENDER_ZONE_POINTS && count($zones) < AIRDEFENDER_ZONES_PER_HEAD) {
                    $name = trim((string) ($zone['name'] ?? ''));
                    $zones[] = [
                        'name' => substr($name !== '' ? $name : 'Zone ' . (count($zones) + 1), 0, 40),
                        'points' => $pts,
                        'alsoCloses' => array_values(array_filter(array_map('intval', is_array($zone['alsoCloses'] ?? null) ? $zone['alsoCloses'] : []),
                            function ($o) use ($id) { return $o >= 1 && $o <= 8 && $o !== $id; })),
                    ];
                }
            }
            $clean['zones'] = $zones;
            $out['heads'][(string) $id] = $clean;
        }
        if (isset($data['margin']) && is_numeric($data['margin'])) { $out['margin'] = max(0, min(50, (float) $data['margin'])); }
        if (isset($data['holdMs']) && is_numeric($data['holdMs'])) { $out['holdMs'] = max(0, min(5000, (int) $data['holdMs'])); }
        return $out;
    }

    /*
     * The Zones page's requests. $req: action and its fields.
     *   zones_get                                    -> every head's zones and tilt limits
     *   zone_save   head, name, points (JSON [[pan,tilt],...]), alsoCloses (JSON [ids]); to replace one: index
     *               and replaces (the name of the zone expected there)
     *   zone_delete head, index, name (the name of the zone expected there)
     *   tilt_limit  head, side (below|above|clear), tilt
     *   landmark_set head, slot (1|2), pan, tilt (or clear=1)
     *   realign     head, now1 / now2 (JSON [pan,tilt]: where landmark 1 / 2 is now)
     *   realign_undo head
     *   zones_import zones (JSON, a file from Export), replacing (how many zones the page expects to replace)
     *               -> replaces every head's zones
     *   head_clear  head (removed on the Moving heads tab: its zones go, and other zones stop closing it); refused
     *               unless that head really is removed in the settings
     *   heads_reorder order (JSON: the old head numbers in their new order)
     * Returns [http status, answer].
     *
     * FPP's pages have no login, so anything that deletes or replaces zones must say what it expects to find,
     * and is refused (409) if the zones changed since the page loaded them; and it's logged with $from, the
     * address it came from. The whole read-change-write runs under one lock (zones.lock), so two browsers or a
     * double click can't lose each other's changes.
     */
    function airdefender_zones_request(array $req, string $from = 'unknown address'): array
    {
        $lock = airdefender_deadzones_dir() . '/zones.lock';
        return airdefender_locked($lock, function () use ($req, $from) {
            return airdefender_zones_request_locked($req, $from);
        });
    }

    function airdefender_zones_total(array $z): int
    {
        $n = 0;
        foreach ((is_array($z['heads'] ?? null) ? $z['heads'] : []) as $h) {
            $n += is_array($h['zones'] ?? null) ? count($h['zones']) : 0;
        }
        return $n;
    }

    function airdefender_zones_request_locked(array $req, string $from): array
    {
        $changed = [409, ['error' => 'The zones changed since this page loaded them (another browser, perhaps), so nothing was changed. Reload the page and try again.']];
        $action = (string) ($req['action'] ?? '');
        $z = airdefender_deadzones_zones();
        if (!isset($z['heads']) || !is_array($z['heads'])) {
            $z['heads'] = [];
        }
        if ($action === 'zones_import') {
            $clean = airdefender_zones_clean_import(json_decode((string) ($req['zones'] ?? ''), true));
            if ($clean === null) {
                return [400, ['error' => "That isn't an Air Defender zones file (exported from the Zones page)."]];
            }
            if (!isset($req['replacing']) || (int) $req['replacing'] !== airdefender_zones_total($z)) {
                return $changed;
            }
            if (!airdefender_zones_write($clean)) {
                return [500, ['error' => 'Could not save the zones in ' . airdefender_deadzones_dir() . '. Check file permissions.']];
            }
            $count = airdefender_zones_total($clean);
            airdefender_write_log("DeadZones: imported {$count} zone(s), replacing " . airdefender_zones_total($z) . " (from {$from}).");
            [$code, $answer] = airdefender_zones_request_locked(['action' => 'zones_get'], $from);
            $answer['imported'] = $count;
            return [$code, $answer];
        }
        if ($action === 'head_clear') {
            // A head was removed on the Moving heads tab: its zones go too, and no other zone closes it any more.
            $id = (int) ($req['head'] ?? 0);
            if ($id < 1 || $id > 8) {
                return [400, ['error' => 'Unknown head.']];
            }
            // Only for a head that really is removed in the settings (the page saves that first).
            $cfg = function_exists('airdefender_read_kv_file') && function_exists('airdefender_config_file')
                ? airdefender_read_kv_file(airdefender_config_file()) : [];
            if (($cfg["head{$id}Enabled"] ?? '0') === '1' || trim((string) ($cfg["head{$id}Name"] ?? '')) !== '') {
                return [409, ['error' => "Head {$id} is still set up on the Moving heads tab, so its zones were kept."]];
            }
            $had = isset($z['heads'][(string) $id]);
            $gone = is_array($z['heads'][(string) $id]['zones'] ?? null) ? count($z['heads'][(string) $id]['zones']) : 0;
            unset($z['heads'][(string) $id]);
            foreach ($z['heads'] as $k => $h) {
                foreach ((is_array($h['zones'] ?? null) ? $h['zones'] : []) as $i => $zone) {
                    $also = is_array($zone['alsoCloses'] ?? null) ? $zone['alsoCloses'] : [];
                    $left = array_values(array_filter($also, function ($o) use ($id) { return (int) $o !== $id; }));
                    if (count($left) !== count($also)) { $z['heads'][$k]['zones'][$i]['alsoCloses'] = $left; $had = true; }
                }
            }
            if ($had && !airdefender_zones_write($z)) {
                return [500, ['error' => 'Could not save the zones in ' . airdefender_deadzones_dir() . '. Check file permissions.']];
            }
            if ($had) {
                airdefender_write_log("DeadZones: head {$id} was removed, so its {$gone} zone(s) were deleted (from {$from}).");
            }
            return [200, ['cleared' => $id]];
        }
        if ($action === 'heads_reorder') {
            // The heads were dragged into a new order on the Moving heads tab: order[i] is the head that is now head i+1.
            // Their zones go with them, and "also close" follows.
            $order = json_decode((string) ($req['order'] ?? ''), true);
            $order = is_array($order) ? array_values(array_map('intval', $order)) : [];
            $sorted = $order; sort($sorted);
            if ($sorted !== range(1, count($order)) || count($order) < 2 || count($order) > 8) {
                return [400, ['error' => 'Unknown order.']];
            }
            $newId = [];   // old head -> new head
            foreach ($order as $i => $old) { $newId[$old] = $i + 1; }
            $heads = [];
            foreach ($z['heads'] as $k => $h) {
                $k = (int) $k;
                if (is_array($h['zones'] ?? null)) {
                    foreach ($h['zones'] as $i => $zone) {
                        $h['zones'][$i]['alsoCloses'] = array_map(function ($o) use ($newId) { $o = (int) $o; return $newId[$o] ?? $o; },
                            is_array($zone['alsoCloses'] ?? null) ? $zone['alsoCloses'] : []);
                    }
                }
                $heads[(string) ($newId[$k] ?? $k)] = $h;
            }
            $z['heads'] = $heads;
            if (!airdefender_zones_write($z)) {
                return [500, ['error' => 'Could not save the zones in ' . airdefender_deadzones_dir() . '. Check file permissions.']];
            }
            return [200, ['order' => $order]];
        }
        if ($action === 'zones_get') {
            $out = [];
            for ($n = 1; $n <= 8; $n++) {
                $out[(string) $n] = airdefender_zones_head($z, $n);
            }
            return [200, ['heads' => $out]];
        }
        $id = (int) ($req['head'] ?? 0);
        if ($id < 1 || $id > 8) {
            return [400, ['error' => 'Pick a head first.']];
        }
        $h = airdefender_zones_head($z, $id);
        if ($action === 'zone_save') {
            $points = json_decode((string) ($req['points'] ?? ''), true);
            $clean = [];
            foreach (is_array($points) ? $points : [] as $p) {
                if (is_array($p) && count($p) >= 2 && is_numeric($p[0]) && is_numeric($p[1])) {
                    $clean[] = [max(0, min(255, (int) round($p[0]))), max(0, min(255, (int) round($p[1])))];
                }
            }
            if (count($clean) < 3) {
                return [400, ['error' => 'A zone needs at least 3 points: mark each corner of the area.']];
            }
            if (count($clean) > AIRDEFENDER_ZONE_POINTS) {
                return [400, ['error' => 'A zone can have up to ' . AIRDEFENDER_ZONE_POINTS . ' points.']];
            }
            $also = json_decode((string) ($req['alsoCloses'] ?? '[]'), true);
            $also = array_values(array_unique(array_filter(array_map('intval', is_array($also) ? $also : []),
                function ($o) use ($id) { return $o >= 1 && $o <= 8 && $o !== $id; })));
            $name = trim(preg_replace('/\s+/', ' ', (string) ($req['name'] ?? '')));
            $name = $name !== '' ? $name : 'Zone ' . (count($h['zones']) + 1);
            $name = function_exists('mb_substr') ? mb_substr($name, 0, 40) : substr($name, 0, 40);
            $zone = ['name' => $name, 'points' => $clean, 'alsoCloses' => $also];
            $index = isset($req['index']) && is_numeric($req['index']) ? (int) $req['index'] : -1;
            if ($index >= 0) {
                if ($index >= count($h['zones']) || (string) ($req['replaces'] ?? "\0") !== (string) $h['zones'][$index]['name']) {
                    return $changed;
                }
                airdefender_write_log("DeadZones: head {$id}'s zone \"{$h['zones'][$index]['name']}\" was replaced (from {$from}).");
                $h['zones'][$index] = $zone;
            } elseif (count($h['zones']) >= AIRDEFENDER_ZONES_PER_HEAD) {
                return [400, ['error' => 'A head can have up to ' . AIRDEFENDER_ZONES_PER_HEAD . ' zones.']];
            } else {
                $h['zones'][] = $zone;
            }
        } elseif ($action === 'zone_delete') {
            $index = (int) ($req['index'] ?? -1);
            if ($index < 0 || $index >= count($h['zones'])) {
                return [400, ['error' => 'That zone is already gone.']];
            }
            if ((string) ($req['name'] ?? "\0") !== (string) $h['zones'][$index]['name']) {
                return $changed;
            }
            airdefender_write_log("DeadZones: head {$id}'s zone \"{$h['zones'][$index]['name']}\" was deleted (from {$from}).");
            array_splice($h['zones'], $index, 1);
        } elseif ($action === 'landmark_set') {
            $slot = (string) ($req['slot'] ?? '');
            if ($slot !== '1' && $slot !== '2') {
                return [400, ['error' => 'Unknown landmark.']];
            }
            if (($req['clear'] ?? '') === '1') {
                unset($h['landmarks'][$slot]);
            } else {
                $h['landmarks'][$slot] = [max(0, min(255, (int) ($req['pan'] ?? 0))), max(0, min(255, (int) ($req['tilt'] ?? 0)))];
            }
        } elseif ($action === 'realign') {
            $now = [];
            foreach (['1', '2'] as $slot) {
                $p = json_decode((string) ($req['now' . $slot] ?? ''), true);
                if (is_array($p) && is_numeric($p[0] ?? null) && is_numeric($p[1] ?? null)) {
                    $now[$slot] = [max(0, min(255, (int) $p[0])), max(0, min(255, (int) $p[1]))];
                }
            }
            [$moved, $err] = airdefender_zones_realign($h, $now);
            if ($moved === null) {
                return [400, ['error' => $err]];
            }
            airdefender_write_log("DeadZones: head {$id}'s zones were re-aligned (from {$from}).");
            $h = $moved;
        } elseif ($action === 'realign_undo') {
            if (!is_array($h['beforeRealign'] ?? null)) {
                return [400, ['error' => 'Nothing to undo.']];
            }
            $b = $h['beforeRealign'];
            airdefender_write_log("DeadZones: head {$id}'s re-align was undone (from {$from}).");
            $h = ['tiltMin' => $b['tiltMin'] ?? 0, 'tiltMax' => $b['tiltMax'] ?? 255, 'zones' => $b['zones'] ?? [], 'landmarks' => $b['landmarks'] ?? []];
        } elseif ($action === 'tilt_limit') {
            $side = (string) ($req['side'] ?? '');
            $tilt = max(0, min(255, (int) ($req['tilt'] ?? 0)));
            if ($side === 'below') {
                $h['tiltMin'] = $tilt;
            } elseif ($side === 'above') {
                $h['tiltMax'] = $tilt;
            } elseif ($side === 'clear') {
                $h['tiltMin'] = 0;
                $h['tiltMax'] = 255;
            } else {
                return [400, ['error' => 'Unknown tilt limit.']];
            }
            if ($h['tiltMin'] >= $h['tiltMax']) {
                return [400, ['error' => "That would block every tilt: the two limits would cross. Clear the tilt limit and set it again."]];
            }
        } else {
            return [400, ['error' => 'Unknown action']];
        }
        if ($action !== 'realign') {
            unset($h['beforeRealign']);   // Undo re-align only straight after one, so it can't undo later changes too
        }
        $z['heads'][(string) $id] = $h;
        if (!airdefender_zones_write($z)) {
            return [500, ['error' => 'Could not save the zones in ' . airdefender_deadzones_dir() . '. Check file permissions.']];
        }
        return [200, ['head' => $id, 'zones' => $h]];
    }
}
