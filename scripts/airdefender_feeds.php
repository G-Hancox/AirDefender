<?php
/*
 * Air Defender - Copyright (C) 2026 G Hancox. Created by G Hancox, built with Claude.
 * Licensed under the GNU GPL v2; see LICENSE.
 *
 * The flight-data services Air Defender can ask. The show's location is only
 * ever sent to one of these (the ones the privacy block names): a saved
 * setting that isn't on the list is not used.
 *
 * adsb.fi is the default because it publishes its limit (1 request a second,
 * far above what Air Defender needs). adsb.lol allows 500 requests a day per
 * address without a key (published December 2026): about 1 h 20 min of show checking every 10 s. Air Defender
 * counts them and hands over to the backup before they run out (airdefender_lol_*). A key from adsb.lol (free;
 * 7,200 a day for people who feed it) goes in adsb.lol key and isn't counted. Since August 2026 airplanes.live only answers
 * people who feed it a receiver (others get HTTP 403), so it's offered for
 * feeders and is never an automatic backup. adsb.fi and adsb.lol back each
 * other up (airdefender_feed_backups).
 */

const AIRDEFENDER_FEED_ADSBFI = "https://opendata.adsb.fi/api/v3/lat/{lat}/lon/{lon}/dist/{radius}";
const AIRDEFENDER_FEED_ADSBLOL = "https://api.adsb.lol/v2/point/{lat}/{lon}/{radius}";
const AIRDEFENDER_FEED_AIRPLANESLIVE = "https://api.airplanes.live/v2/point/{lat}/{lon}/{radius}";
const AIRDEFENDER_DEFAULT_FEED = AIRDEFENDER_FEED_ADSBFI;
// A receiver of your own on the home network, at the address saved as
// receiverAddress (see airdefender_receiver.php).
const AIRDEFENDER_FEED_RECEIVER = 'receiver';

const AIRDEFENDER_LOL_FREE_PER_DAY = 500;   // adsb.lol, without a key, per address per day

/* The adsb.lol key as saved, cleaned: only the characters a key uses (it goes in a request header). */
function airdefender_lol_key(string $raw): string
{
    return substr(preg_replace('/[^A-Za-z0-9._~+\/=-]/', '', $raw), 0, 200);
}

/* adsb.lol's day: a fixed 24-hour window counted from 1970 (UTC midnight), not your local midnight. */
function airdefender_lol_day(int $now): int
{
    return intdiv($now, 86400);
}

/* Checks left today without a key, from the count kept as ['day' => ..., 'n' => ...]. */
function airdefender_lol_left(array $used, int $now): int
{
    $n = ($used['day'] ?? null) === airdefender_lol_day($now) ? (int) ($used['n'] ?? 0) : 0;
    return max(0, AIRDEFENDER_LOL_FREE_PER_DAY - $n);
}

/*
 * Slow mode: adsb.lol without a key, as the service or as the backup standing in. So its 500 checks last a show night
 * (500 x 30 s is over 4 hours), it's asked every 30 s, with Predictive tracking on (only while this lasts) and
 * watching 3 NM past the limits, so an aircraft is caught on its way in between the longer gaps.
 */
const AIRDEFENDER_LOL_SLOW_SEC = 30;
const AIRDEFENDER_LOL_SLOW_WATCH_NM = 3.0;

function airdefender_lol_slow(?string $using, string $key): bool
{
    return $using === AIRDEFENDER_FEED_ADSBLOL && $key === '';
}

/* Count one request to adsb.lol made without a key. */
function airdefender_lol_count(array $used, int $now): array
{
    $day = airdefender_lol_day($now);
    return ['day' => $day, 'n' => (($used['day'] ?? null) === $day ? (int) ($used['n'] ?? 0) : 0) + 1];
}

/* URL template => label, as offered in Settings. */
function airdefender_feed_options(): array
{
    return [
        AIRDEFENDER_FEED_ADSBFI => 'adsb.fi (default)',
        AIRDEFENDER_FEED_ADSBLOL => 'adsb.lol (500 a day)',
        AIRDEFENDER_FEED_AIRPLANESLIVE => 'airplanes.live (feeders only)',
        AIRDEFENDER_FEED_RECEIVER => 'Your receiver on your network',
        'http://localhost/tar1090/data/aircraft.json' => 'Receiver on this FPP (tar1090)',
        'http://localhost:8080/data/aircraft.json' => 'Receiver on this FPP (dump1090-fa)',
    ];
}

/*
 * The feed to use for a saved setting: [url, note]. One that isn't on the
 * list (typed into the config file by hand, say) is not used: the default
 * service is, with a note saying so. Otherwise note is null.
 */
function airdefender_effective_feed(?string $saved): array
{
    $saved = trim((string) $saved);
    if ($saved === '') {
        return [AIRDEFENDER_DEFAULT_FEED, null];
    }
    if (!array_key_exists($saved, airdefender_feed_options())) {
        return [AIRDEFENDER_DEFAULT_FEED,
            "The saved flight data service isn't one Air Defender offers, so it is using adsb.fi. Pick a service in Settings."];
    }
    return [$saved, null];
}

/*
 * The address to ask a service for the aircraft around the show. It gets the
 * location to 2 decimal places (about 1 km), with the radius widened by 1 NM
 * to make up for it, so it returns the same aircraft without learning which
 * house is the show's. Air Defender works out each aircraft's distance from
 * the exact location itself.
 */
/*
 * How far round the show to ask an online service for aircraft (airdefender_feed_url adds 1 NM). Only the radar uses
 * anything past the limit: Round shows just past it, so the limit (the lighter request); Fill the card shows out to the
 * card's corners, so 2.5 times the limit. Closing the heads only ever looks at the limits. A receiver sends all it
 * hears anyway.
 */
function airdefender_feed_radius_nm(float $limitNm, string $radarShape, float $watchNm = 0.0): float
{
    $nm = $radarShape === 'card' ? $limitNm * 2.5 : $limitNm;
    // Predictive tracking watches out to $watchNm past the limit (0 when it's off).
    return max($nm, $limitNm + $watchNm);
}

function airdefender_feed_url(string $template, float $lat, float $lon, float $nm): string
{
    return str_replace(
        ['{lat}', '{lon}', '{radius}'],
        [sprintf('%.2f', $lat), sprintf('%.2f', $lon), max(1, (int) ceil($nm)) + 1],
        $template
    );
}

/*
 * The online services to fall back on, in order, when $template does not
 * answer: adsb.fi and adsb.lol back each other up; airplanes.live or a receiver
 * of your own falls back on adsb.fi, then adsb.lol. Only used with Use a backup service ticked (off by
 * default), so a show with a receiver that leaves it off never has its
 * location sent to an online service.
 */
function airdefender_feed_backups(string $template): array
{
    if (!array_key_exists($template, airdefender_feed_options())) {
        return [];
    }
    // airplanes.live answers feeders only, so it's never a backup: adsb.fi and adsb.lol back each other up, and
    // airplanes.live or your own receiver fall back on adsb.fi, then adsb.lol.
    if ($template === AIRDEFENDER_FEED_ADSBFI) {
        return [AIRDEFENDER_FEED_ADSBLOL];
    }
    if ($template === AIRDEFENDER_FEED_ADSBLOL) {
        return [AIRDEFENDER_FEED_ADSBFI];
    }
    return [AIRDEFENDER_FEED_ADSBFI, AIRDEFENDER_FEED_ADSBLOL];
}

/* A short name for a feed address: the service's name, or its host. */
function airdefender_feed_label(string $template): string
{
    $options = airdefender_feed_options();
    if (isset($options[$template])) {
        return preg_replace('/ \([^)]*\)$/', '', $options[$template]);   // without "(default)", "(feeders only)"...
    }
    return parse_url($template, PHP_URL_HOST) ?: 'custom feed';
}
