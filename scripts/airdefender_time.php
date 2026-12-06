<?php
/*
 * Air Defender - Copyright (C) 2026 G Hancox. Created by G Hancox, built with Claude.
 * Licensed under the GNU GPL v2; see LICENSE.
 *
 * Use the time zone set in FPP (Settings > Time Zone) for every timestamp
 * Air Defender writes.
 *
 * FPP's own web pages do this in config.php, but the detection loop runs
 * from the command line where PHP falls back to UTC, so its log lines (which
 * the dashboard's Last Event shows) came out in UTC. Every plugin file loads
 * this, so the log, the dashboard and the remotes all agree with FPP's clock.
 */

require_once(__DIR__ . "/airdefender_paths.php");

/*
 * FPP's time zone, and whether FPP itself said so (true) or it's the system's own zone, used until FPP can answer
 * (false). Null when neither is known.
 */
function airdefender_fpp_timezone(): ?array
{
    $valid = timezone_identifiers_list();

    $tz = airdefender_fpp_setting('TimeZone');
    if ($tz !== null && in_array($tz, $valid, true)) {
        return [$tz, true];
    }

    // FPP can't be asked yet (the loop starting while Apache is still coming up): the zone the system itself runs on,
    // from /etc/localtime (what FPP's time zone setting changes), then /etc/timezone (only kept in step since FPP 10.5).
    $link = @readlink('/etc/localtime');
    if (is_string($link) && preg_match('#zoneinfo/(.+)$#', $link, $m) && in_array($m[1], $valid, true)) {
        return [$m[1], false];
    }
    $tz = trim((string) @file_get_contents('/etc/timezone'));
    return in_array($tz, $valid, true) ? [$tz, false] : null;
}

/*
 * Use FPP's time zone. Until FPP has answered once (at boot the loop can start before FPP's web server is up), the
 * loop calls this each cycle; once FPP has answered, the zone is kept and FPP isn't asked again (a time zone change in
 * FPP restarts FPPD, and the loop with it). Returns the zone when it changed, null otherwise.
 */
function airdefender_apply_timezone(): ?string
{
    static $fromFpp = false;
    if ($fromFpp) {
        return null;
    }
    $found = airdefender_fpp_timezone();
    if ($found === null) {
        return null;
    }
    [$tz, $fromFpp] = $found;
    if ($tz === date_default_timezone_get()) {
        return null;
    }
    date_default_timezone_set($tz);
    return $tz;
}

airdefender_apply_timezone();
