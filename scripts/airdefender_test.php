<?php
/*
 * Air Defender - Copyright (C) 2026 G Hancox. Created by G Hancox, built with Claude.
 * Licensed under the GNU GPL v2; see LICENSE.
 *
 * AirDefender test mode helpers.
 *
 * A test forces safety mode on for a set number of seconds so the user can
 * walk outside and see the outputs go dark, then come back on when the timer
 * runs out. The test lives in test.json in the plugin directory, so the
 * dashboard, the test request handler and airdefender_loop.php all read the
 * same thing. The end time is stored, not a remaining count, so a page
 * refresh or a loop restart picks up exactly where the test was.
 *
 * Every change (start, stop, running out) reads, checks and writes under one
 * lock (state.lock), and every file is written atomically, so a reader never
 * sees a half-written file and two changes at once can't undo each other.
 */

require_once(__DIR__ . "/airdefender_time.php");
require_once(__DIR__ . "/airdefender_statefile.php");
require_once(__DIR__ . "/airdefender_files.php");
if (!defined('AIRDEFENDER_TEST_MIN_SEC')) {
    define('AIRDEFENDER_TEST_MIN_SEC', 5);
    define('AIRDEFENDER_TEST_MAX_SEC', 1800);   // 30 minutes
    define('AIRDEFENDER_TEST_DEFAULT_SEC', 60);
}

function airdefender_test_file(): string
{
    return dirname(__DIR__) . "/test.json";
}

/* The lock every change to test.json and override.json is made under. */
function airdefender_state_lock_file(): string
{
    return dirname(__DIR__) . "/state.lock";
}

function airdefender_test_log(string $message): void
{
    airdefender_write_log($message);
}

/*
 * A trigger: safety mode turning on or off, or a test starting or ending.
 * Logged like everything else, and also kept as the dashboard's Last Event,
 * which shows only these (not notes such as a head being re-patched).
 */
/*
 * The dashboard's "Last event" line: kept in memory with the radar's status (no SD card write per closure), or the
 * plugin folder where memory can't be used. After a reboot it's empty until the next event; the log keeps the history.
 */
function airdefender_last_event_file(): string
{
    return dirname(airdefender_state_write_path()) . "/last_event.json";
}

function airdefender_event(string $message): void
{
    airdefender_test_log($message);
    $line = "[" . date("Y-m-d H:i:s") . "] " . $message;
    airdefender_write_atomic(airdefender_last_event_file(), json_encode(['text' => $line, 'time' => time()]));
}

/* The newest trigger for the dashboard, or $fallback if there is none. */
function airdefender_last_event(string $fallback = 'No events yet.'): string
{
    $data = json_decode((string) @file_get_contents(airdefender_last_event_file()), true);
    return is_array($data) && isset($data['text']) && is_string($data['text']) && $data['text'] !== ''
        ? $data['text'] : $fallback;
}

function airdefender_test_clamp($seconds): int
{
    $seconds = (int) $seconds;
    if ($seconds <= 0) {
        $seconds = AIRDEFENDER_TEST_DEFAULT_SEC;
    }
    return max(AIRDEFENDER_TEST_MIN_SEC, min(AIRDEFENDER_TEST_MAX_SEC, $seconds));
}

function airdefender_test_raw(): array
{
    $default = [
        'active' => false,
        'startedAt' => null,
        'endsAt' => null,
        'duration' => AIRDEFENDER_TEST_DEFAULT_SEC,
        'lastDuration' => AIRDEFENDER_TEST_DEFAULT_SEC,
    ];

    $raw = @file_get_contents(airdefender_test_file());
    if ($raw === false || trim($raw) === '') {
        return $default;
    }

    $data = json_decode($raw, true);
    if (!is_array($data)) {
        return $default;
    }

    return array_merge($default, $data);
}

function airdefender_test_write(array $data): bool
{
    return airdefender_write_atomic(airdefender_test_file(), json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
}

/*
 * Current test status. A test whose end time has passed is closed out here
 * (and logged once), so whichever reader notices first ends it.
 */
function airdefender_test_status(): array
{
    $now = time();
    $data = airdefender_test_raw();
    if (!empty($data['active']) && (int) $data['endsAt'] <= $now) {
        // Ran out: close it out under the lock, checking again there, so a test
        // started meanwhile isn't overwritten and it's only logged once.
        $data = airdefender_locked(airdefender_state_lock_file(), function () use ($now) {
            $data = airdefender_test_raw();
            if (!empty($data['active']) && (int) $data['endsAt'] <= $now) {
                $data['active'] = false;
                airdefender_test_write($data);
                airdefender_event("Test finished after {$data['duration']} s; outputs restored.");
            }
            return $data;
        });
    }

    $remaining = !empty($data['active']) ? max(0, (int) $data['endsAt'] - $now) : 0;

    return [
        'active' => !empty($data['active']),
        'remaining' => $remaining,
        'duration' => (int) $data['duration'],
        'lastDuration' => airdefender_test_clamp($data['lastDuration']),
        'endsAt' => $data['endsAt'] !== null ? (int) $data['endsAt'] : null,
        'serverTime' => $now,
        'minSec' => AIRDEFENDER_TEST_MIN_SEC,
        'maxSec' => AIRDEFENDER_TEST_MAX_SEC,
    ];
}

function airdefender_test_start($seconds): array
{
    $seconds = airdefender_test_clamp($seconds);
    airdefender_locked(airdefender_state_lock_file(), function () use ($seconds) {
        $now = time();
        airdefender_test_write([
            'active' => true,
            'startedAt' => $now,
            'endsAt' => $now + $seconds,
            'duration' => $seconds,
            'lastDuration' => $seconds,
        ]);
        airdefender_event("Test started for {$seconds} s; safety mode forced active.");
    });

    return airdefender_test_status();
}

function airdefender_test_stop(): array
{
    airdefender_locked(airdefender_state_lock_file(), function () {
        $data = airdefender_test_raw();
        if (!empty($data['active'])) {
            $data['active'] = false;
            $data['endsAt'] = time();
            airdefender_test_write($data);
            airdefender_event("Test stopped early; outputs restored.");
        }
    });

    return airdefender_test_status();
}

/*
 * Manual tracking: check for aircraft for a while even outside show times, for
 * example while testing a sequence in the afternoon. Like a test, it stores its
 * end time, so it survives refreshes and ends by itself; changes are made under
 * the same lock.
 */
function airdefender_override_file(): string
{
    return dirname(__DIR__) . "/override.json";
}

function airdefender_override_until(): ?int
{
    $data = json_decode((string) @file_get_contents(airdefender_override_file()), true);
    $until = is_array($data) ? (int) ($data['until'] ?? 0) : 0;
    if ($until > time()) {
        return $until;
    }
    if ($until > 0) {
        // Ran out: close it out once, under the lock, checking again there, so
        // manual tracking started meanwhile isn't deleted.
        return airdefender_locked(airdefender_state_lock_file(), function () {
            $data = json_decode((string) @file_get_contents(airdefender_override_file()), true);
            $until = is_array($data) ? (int) ($data['until'] ?? 0) : 0;
            if ($until > time()) {
                return $until;
            }
            if ($until > 0) {
                @unlink(airdefender_override_file());
                airdefender_test_log("Manual tracking ended; back to the Check for aircraft during setting.");
            }
            return null;
        });
    }
    return null;
}

function airdefender_override_start($minutes): ?int
{
    $minutes = max(5, min(720, (int) $minutes));
    return airdefender_locked(airdefender_state_lock_file(), function () use ($minutes) {
        $until = time() + $minutes * 60;
        if (!airdefender_write_atomic(airdefender_override_file(), json_encode(['until' => $until, 'minutes' => $minutes]))) {
            return null;
        }
        airdefender_test_log("Manual tracking started for {$minutes} min: checking for aircraft even with no show on.");
        return $until;
    });
}

function airdefender_override_stop(): void
{
    airdefender_locked(airdefender_state_lock_file(), function () {
        if (file_exists(airdefender_override_file())) {
            @unlink(airdefender_override_file());
            airdefender_test_log("Manual tracking stopped early; back to the Check for aircraft during setting.");
        }
    });
}

/*
 * Emergency close: every head closed until someone presses Open heads (or runs
 * the Air Defender: Emergency Close command with Off). It survives a restart or
 * reboot (emergency.json in the plugin folder, written only when it is pressed,
 * timed or released). It overrides everything else, even the plugin being
 * switched off in Settings.
 *
 * With "Emergency close timer" on (Settings, General; Player only), it can be
 * given a time instead: 1 to 10 minutes, then the heads go back to normal (the
 * loop releases it, airdefender_emergency_expire). "Until I open them" stays
 * the default, and a timer can be cancelled (Keep closed) while it runs.
 */
function airdefender_emergency_file(): string
{
    return dirname(__DIR__) . "/emergency.json";
}

/* ['since' => unix time, 'from' => who pressed it, 'until' => when a timer ends it, or null], or null when it isn't on. */
function airdefender_emergency(): ?array
{
    $file = airdefender_emergency_file();
    clearstatcache(true, $file);
    if (!file_exists($file)) {
        return null;
    }
    // The file being there is what counts. If it's damaged (a bad SD card, say), the heads stay closed
    // anyway: an emergency must never be undone by a broken file. Open heads deletes it.
    $data = json_decode((string) @file_get_contents($file), true);
    if (!is_array($data) || empty($data['since'])) {
        return ['since' => (int) (@filemtime($file) ?: time()), 'from' => 'unknown (damaged emergency.json)', 'until' => null,
            'minutes' => null];
    }
    $until = isset($data['until']) && is_numeric($data['until']) && (int) $data['until'] > 0 ? (int) $data['until'] : null;
    return ['since' => (int) $data['since'], 'from' => (string) ($data['from'] ?? ''), 'until' => $until,
        'minutes' => $until !== null ? (int) ($data['minutes'] ?? 0) : null];
}

const AIRDEFENDER_EMERGENCY_MAX_MIN = 10;

/* "for 3 min (back to normal at 9:42 PM)" */
function airdefender_emergency_timer_text(int $minutes, int $until): string
{
    return "for {$minutes} min (back to normal at " . date('g:i A', $until) . ")";
}

/*
 * Turn it on or off; true when it ends up as asked. Logged with where it came from. $minutes (1 to 10) closes them
 * for that long; 0 is until Open heads. Pressed again while on, it changes the timer ($minutes 0 cancels it: Keep
 * closed).
 */
function airdefender_emergency_set(bool $on, string $from, int $minutes = 0): bool
{
    $minutes = max(0, min(AIRDEFENDER_EMERGENCY_MAX_MIN, $minutes));
    return airdefender_locked(airdefender_state_lock_file(), function () use ($on, $from, $minutes) {
        $now = airdefender_emergency();
        if ($on) {
            $until = $minutes > 0 ? time() + $minutes * 60 : null;
            if ($now !== null && $now['until'] === $until) {
                return true;
            }
            $data = ['since' => $now['since'] ?? time(), 'from' => $now !== null ? $now['from'] : $from];
            if ($until !== null) {
                $data['until'] = $until;
                $data['minutes'] = $minutes;
            }
            if (!airdefender_write_atomic(airdefender_emergency_file(), json_encode($data))) {
                return false;
            }
            if ($now === null) {
                airdefender_event("EMERGENCY CLOSE pressed (from {$from}): all heads closed "
                    . ($until !== null ? airdefender_emergency_timer_text($minutes, $until) . ", or until Open heads is pressed."
                        : "until Open heads is pressed."));
            } elseif ($until === null) {
                airdefender_event("Emergency close timer cancelled (from {$from}): heads stay closed until Open heads is pressed.");
            } else {
                airdefender_event("Emergency close timer set (from {$from}): " . airdefender_emergency_timer_text($minutes, $until) . ".");
            }
            return true;
        }
        if ($now === null) {
            return true;
        }
        if (!@unlink(airdefender_emergency_file()) && file_exists(airdefender_emergency_file())) {
            return false;
        }
        airdefender_event("Emergency close released (from {$from}): heads back to normal.");
        return true;
    });
}

/* The loop: an Emergency close whose timer has run out (even across a reboot) ends, and the heads go back to normal. */
function airdefender_emergency_expire(?array $emergency, int $now): ?array
{
    if ($emergency === null || $emergency['until'] === null || $emergency['until'] > $now) {
        return $emergency;
    }
    $ended = airdefender_locked(airdefender_state_lock_file(), function () use ($emergency) {
        $still = airdefender_emergency();
        if ($still === null || $still['until'] !== $emergency['until']) {
            return false;   // opened or changed meanwhile
        }
        if (!@unlink(airdefender_emergency_file()) && file_exists(airdefender_emergency_file())) {
            return false;
        }
        airdefender_event("Emergency close timer ended" . ($emergency['minutes'] ? " ({$emergency['minutes']} min)" : '')
            . ": heads back to normal.");
        return true;
    });
    return $ended ? null : airdefender_emergency();
}
