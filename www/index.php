<?php
/*
 * Air Defender - Copyright (C) 2026 G Hancox. Created by G Hancox, built with Claude.
 * Licensed under the GNU GPL v2; see LICENSE.
 *
 * The dashboard: what Air Defender is doing now, a test, and the log. Built
 * from Bootstrap and FPP's own styles; the only CSS of its own is for the
 * radar picture, which FPP has nothing like.
 *
 * FPP includes this page at global scope, so every variable here is prefixed
 * airdefender, to leave FPP's own ($settings, $pluginSettings...) alone.
 */
require_once(dirname(__DIR__) . "/scripts/airdefender_feeds.php");
require_once(dirname(__DIR__) . "/scripts/airdefender_status.php");
require_once(dirname(__DIR__) . "/scripts/airdefender_version.php");

global $pluginSettings;

/* A saved Air Defender setting (FPP loads them into $pluginSettings for plugin pages), or $default. */
function airdefender_dash_setting(string $key, string $default): string
{
    global $pluginSettings;
    return is_array($pluginSettings ?? null) && isset($pluginSettings[$key]) && (string) $pluginSettings[$key] !== ''
        ? (string) $pluginSettings[$key] : $default;
}

list($airdefenderFeed) = airdefender_effective_feed(airdefender_dash_setting('adsbSourceUrl', ''));
$airdefenderTest = airdefender_test_status();
$airdefenderTest['emergency'] = airdefender_emergency();   // so the first paint already shows Emergency close
$airdefenderPage = array(
    'test' => $airdefenderTest,
    'live' => airdefender_live_status(true),
    // Last Event shows only triggers: safety on/off and tests. Everything else is in the log.
    'lastEvent' => airdefender_last_event(),
    'limits' => array(
        'nm' => min(15.0, (float) airdefender_dash_setting('distanceNM', '5')),
        'ft' => (int) airdefender_dash_setting('altitudeThresholdFt', '3000'),
        'holdSec' => (int) airdefender_dash_setting('clearDelaySec', '30'),
        'elevationFt' => (int) airdefender_dash_setting('showElevationFt', '0'),
    ),
    // The compass direction shown at the top of the radar (0 = north up).
    'radarRotation' => ((int) airdefender_dash_setting('radarRotation', '0') % 360 + 360) % 360,
    'radarShape' => airdefender_dash_setting('radarShape', 'round') === 'card' ? 'card' : 'round',
    'feedLabel' => airdefender_feed_label($airdefenderFeed),
    // DeadZones on: the heads card also says when one is closed because it points into a zone.
    'deadZones' => airdefender_dash_setting('deadZonesEnabled', '0') === '1',
    // Emergency close timer on: Emergency close asks for how long (Player only).
    'emergencyTimer' => airdefender_dash_setting('emergencyTimer', '0') === '1',
);
?>
<style>
    /* A small pop-up (Emergency close picker), not FPP's page-wide one. */
    /* As wide as the "if nothing is picked" line (kept on one line where there's room), never wider than the screen. */
    .modal-dialog.airdefender-popup { max-width: calc(100% - 2rem); width: max-content; margin-left: auto; margin-right: auto; }
    .airdefender-popup .modal-body { max-width: 100%; }
    .airdefender-popup .ad-oneline { white-space: nowrap; }
    /* The Heads page's controls: a label column and a controls column. */
    .ad-hd-grid { display: grid; grid-template-columns: max-content minmax(0, 28rem); gap: .6rem 1rem; align-items: center; }
    .ad-hd-val { min-width: 2.2rem; text-align: right; }
    #adHdPick .form-check-label { margin-left: .4rem; }   /* FPP's tick boxes are bigger than Bootstrap's */
    .ad-hd-count { font-variant-numeric: tabular-nums; }   /* the header's own size; digits that don't jiggle */
    #adCovDlg .modal-dialog { width: min(30rem, calc(100% - 2rem)); }   /* the coverage box: no wider than it needs */
    /* The bottom row's boxes keep one height; what doesn't fit scrolls inside its box, like Moving heads. */
    .airdefender-detailed .ad-bottom-scroll { max-height: 9.5rem; overflow-y: auto; }
    /* FPP's "?" help icon, as a button so a tap shows it too (not hover only). */
    .ad-q { background: none; border: 0; padding: 0 .15rem; line-height: 1; vertical-align: text-top; }
    #adHdControls { border: 0; padding: 0; margin: 0; }   /* FPP's own style puts a rule and space under every fieldset */
    #adHdControls[disabled] { opacity: .6; }
    .airdefender-popup .alert { width: 0; min-width: 100%; }   /* wraps to the box instead of widening it */
    @media (max-width: 359.98px) { .airdefender-popup .ad-oneline { white-space: normal; } .modal-dialog.airdefender-popup { width: auto; } }
    .airdefender-banners .alert { height: 100%; margin-bottom: 0; }
    /* Banner lines keep a fixed two-line height so the boxes don't grow and shrink every time a plane or a
       DeadZone close comes and goes; longer text ends in … (the full text is on hover). Errors aren't cut. */
    .airdefender-banners .ad-sub { line-height: 1.5; min-height: 3em; max-height: 3em; overflow: hidden;
        display: -webkit-box; -webkit-box-orient: vertical; -webkit-line-clamp: 2; line-clamp: 2; }
    .airdefender-banners .alert-danger .ad-sub { max-height: none; display: block; }
    /* The text takes the room the buttons leave (and is cut at two lines), so a longer message, like a Predictive
       tracking close, never pushes the badge and buttons onto a new line and makes the box taller. */
    .airdefender-banners .ad-text { flex: 1 1 16rem; min-width: 0; }
    .airdefender-headbadge { min-width: 5.5em; }
    /* The radar: a scope with range rings, a sweep and the aircraft, drawn in
       the theme's own colours (Bootstrap's variables, light and dark). */
    /* The radar fills whatever room its card has (the cards beside it set the row's height), never making it taller;
       stacked on a phone it takes the width, up to a sensible size. */
    .airdefender-radar-box { position: relative; flex: 1 1 auto; min-height: 16rem; }
    /* The Aircraft card's header: what the radar sees, unless an aircraft is holding the heads (that says so instead). */
    #adPlaneState:not(:empty) ~ #adSkyNote { display: none; }
    .airdefender-radar-box .airdefender-radar { position: absolute; inset: 0; width: 100%; height: 100%; display: block; }
    @media (max-width: 767.98px) {
        .airdefender-radar-box { flex: none; min-height: 0; width: 100%; max-width: 24rem; margin: 0 auto; aspect-ratio: 1; }
    }
    .airdefender-radar .scope { fill: var(--bs-success-bg-subtle); stroke: var(--bs-success); }
    .airdefender-radar .grid { fill: none; stroke: var(--bs-success-border-subtle); }
    .airdefender-radar .wedge { fill: var(--bs-success); stroke: none; }   /* each slice sets its own fill-opacity */
    .airdefender-radar .beam { stroke: var(--bs-success); }
    .airdefender-radar .centre { fill: var(--bs-success); }
    /* The limit: a soft dashed yellow boundary, bright and bolder while an aircraft is inside it. */
    /* Tracks of aircraft that held the heads: orange, so they stand apart from the yellow limit ring and aircraft (and
       from the blue ring round the one you've picked): one even dashed line, the same dashes as Predictive tracking's. */
    .airdefender-radar .trail { stroke: var(--bs-orange, #fd7e14); stroke-width: 1.5; stroke-opacity: .9; stroke-dasharray: 2.5 2; stroke-linecap: round; stroke-linejoin: round; fill: none; }
    .airdefender-radar .predict { stroke: var(--bs-emphasis-color); stroke-opacity: .4; stroke-width: 1.2; stroke-dasharray: 2.5 2; stroke-linecap: round; fill: none; }
    .airdefender-radar .predict-at { fill: none; stroke: var(--bs-emphasis-color); stroke-opacity: .45; stroke-width: 1.2; }
    .airdefender-radar .closing .predict { stroke-opacity: .85; stroke-width: 1.5; }
    .airdefender-radar .closing .predict-at { stroke-opacity: .95; stroke-width: 1.5; }
    /* Text drawn over the rings (Fill the card): an outline in the scope's colour keeps it readable. */
    .airdefender-radar .on-scope { paint-order: stroke; stroke: var(--bs-success-bg-subtle); stroke-width: 3px; stroke-linejoin: round; }
    .airdefender-radar .limit { fill: none; stroke: var(--bs-warning); opacity: .8; stroke-width: 1.4; stroke-dasharray: 4 3; }
    .airdefender-radar.has-in .limit { opacity: 1; stroke-width: 2; }
    .airdefender-radar .label, .airdefender-radar .plane { fill: var(--bs-secondary-color); }
    .airdefender-radar .limit-label { fill: var(--bs-secondary-color); }
    .airdefender-radar .plane.in, .airdefender-radar.has-in .limit-label { fill: var(--bs-warning); }
    .airdefender-radar .ring, .airdefender-radar .hollow { fill: none; stroke: var(--bs-secondary-color); stroke-width: 1.2; stroke-linejoin: round; }
    .airdefender-radar .in .ring, .airdefender-radar .in .hollow { stroke: var(--bs-warning); }
    .airdefender-radar .hit { fill: transparent; cursor: pointer; }
    .airdefender-radar .plane.ign { opacity: .4; }   /* parked in an Ignore area */
    .airdefender-radar .picked { fill: none; stroke: var(--bs-primary); stroke-width: 1.5; }
    .airdefender-radar.turning .hit { cursor: inherit; }
    /* The Aircraft card never grows the row: its details scroll inside it. Beside the radar it takes the Sky card's
       height; stacked on a phone it keeps a fixed height. */
    .airdefender-plane-body { position: relative; min-height: 21rem; }
    .airdefender-plane-scroll { position: absolute; inset: 0; padding: inherit; overflow-y: auto; }
    /* The same for Moving heads in Detailed view, so a big rig's list scrolls instead of stretching the row. */
    .airdefender-detailed .airdefender-heads-body { position: relative; min-height: 21rem; }
    .airdefender-detailed .airdefender-heads-scroll { position: absolute; inset: 0; padding: inherit; overflow-y: auto; }
    .airdefender-radar .compass { fill: var(--bs-body-color); font-weight: 700; }
    .airdefender-radar.turning { cursor: grab; touch-action: none; }
    .airdefender-radar.turning .scope { stroke: var(--bs-primary); stroke-dasharray: 6 4; }
    .airdefender-sweep { transform-origin: 100px 100px; animation: airdefender-spin linear infinite; }
    @keyframes airdefender-spin { to { transform: rotate(360deg); } }
    /* Aircraft outside your limits light up as the beam passes them, then dim until it comes round again (the
       timing is set per aircraft from its bearing). Ones inside your limits never dim. */
    .airdefender-radar .plane.blip { animation-name: airdefender-blip; animation-timing-function: linear; animation-iteration-count: infinite; }
    @keyframes airdefender-blip { 0%, 3% { opacity: 1; } 70%, 100% { opacity: .4; } }
    @media (prefers-reduced-motion: reduce) { .airdefender-sweep, .airdefender-radar .plane.blip { animation: none; } }
    .airdefender-radar.idle { opacity: .55; }
</style>

<div class="airdefender-dash" id="ad">
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
        <div class="text-body-secondary" id="adMeta">&nbsp;</div>
        <div class="d-flex flex-wrap align-items-center gap-2">
            <div class="btn-group" role="group" aria-label="Dashboard view" id="adViewSwitch">
                <button type="button" class="btn btn-outline-secondary active" data-view="lite" aria-pressed="true" title="Refreshes every 5 seconds">Lite</button>
                <button type="button" class="btn btn-outline-secondary text-body" data-view="detailed" aria-pressed="false" title="Adds the radar and every head; refreshes every 2 seconds">Detailed</button>
            </div>
            <div class="btn-group" role="group" aria-label="Air Defender pages">
                <button type="button" class="btn btn-outline-secondary active" data-tab="status" aria-pressed="true"><i class="fas fa-fw fa-satellite-dish"></i> Status</button>
                <button type="button" class="btn btn-outline-secondary text-body" data-tab="test" aria-pressed="false"><i class="fas fa-fw fa-stopwatch"></i> Test</button>
                <button type="button" class="btn btn-outline-secondary text-body" data-tab="heads" aria-pressed="false"><i class="fas fa-fw fa-lightbulb"></i> Heads</button>
            </div>
            <a class="buttons" href="plugin.php?plugin=AirDefender&amp;page=www/settings.php"><i class="fas fa-fw fa-cog"></i> Settings</a>
        </div>
    </div>

    <!-- On the same grid as the cards below: Air Defender over the first two, DeadZones (when on) over the third. -->
    <div class="row g-3 mb-3 airdefender-banners">
    <div class="<?php echo $airdefenderPage['deadZones'] ? 'col-12 col-xl-8' : 'col-12'; ?>">
    <div class="alert d-flex flex-wrap align-items-center justify-content-between gap-3" id="adBanner" role="status">
        <div class="ad-text">
            <h3 class="alert-heading h4 mb-1" id="adBannerTitle">&nbsp;</h3>
            <div class="ad-sub" id="adBannerSub">&nbsp;</div>
        </div>
        <button type="button" class="btn btn-danger d-none" id="adBannerTestStop">Stop test</button>
        <div class="d-flex flex-wrap align-items-center gap-2 d-none" id="adOverrideOn">
            <span class="badge text-bg-secondary fs-6 text-wrap text-start" id="adOverrideLeft"></span>
            <button type="button" class="btn btn-outline-secondary text-body" data-override-end>Stop</button>
        </div>
        <!-- Manual control (Heads tab) on: said on every tab, like manual tracking, with Stop. -->
        <div class="d-flex flex-wrap align-items-center gap-2 d-none" id="adHdBannerOn">
            <span class="badge text-bg-secondary fs-6 text-wrap text-start" id="adHdBannerLeft"></span>
            <button type="button" class="btn btn-outline-secondary text-body" data-hd-stop>Stop</button>
        </div>
        <!-- Emergency close: one click closes every head until Open heads is pressed. In the banner, away from the
             everyday buttons: FPP's style until pressed, then a white Open heads on the red banner. -->
        <!-- While an Emergency close timer runs: cancel the timer, keeping the heads closed until Open heads. -->
        <button type="button" class="btn btn-light text-danger fw-bold border-0 ms-auto d-none" id="adEmergencyKeep">Keep closed</button>
        <button type="button" class="buttons ms-auto" id="adEmergency" aria-label="Emergency close: close every moving head and hold them closed until Open heads is pressed">
            <i class="fas fa-fw fa-hand-paper"></i> <span id="adEmergencyText">Emergency close</span></button>
    </div>
    </div>
    <?php if ($airdefenderPage['deadZones']): ?>
    <div class="col-12 col-xl-4">
    <!-- DeadZones' own half of the banner (only when it's turned on): calm colours, so yellow always means aircraft. -->
    <div class="alert alert-secondary d-none airdefender-dzbanner" id="adDzBanner" role="status">
        <h3 class="alert-heading h4 mb-1" id="adDzTitle">DeadZones</h3>
        <div class="small ad-sub" id="adDzSub">&nbsp;</div>
    </div>
    </div>
    <?php endif; ?>
    </div>


    <div data-pane="status" role="tabpanel">
    <div class="row g-3">
        <div class="col-md-6 col-xl-4 order-xl-2 d-none" data-detail>
            <div class="card h-100">
                <div class="card-header d-flex justify-content-between align-items-baseline gap-2">
                    <span class="fw-bold">Sky</span>
                    <small class="text-body-secondary text-end flex-grow-1" id="adFeed"></small><button type="button" class="btn btn-sm btn-outline-secondary text-body py-0 px-1 ms-1 d-none" data-cov-open aria-label="Coverage near you: details"><i class="fas fa-fw fa-signal"></i></button>
                    <button type="button" class="btn btn-sm btn-outline-secondary text-body py-0 px-1" id="adTurn"
                        title="Rotate the radar to set your north: click to unlock, then drag" aria-pressed="false"
                        aria-label="Rotate the radar to set your north"><i class="fas fa-fw fa-lock" id="adTurnIcon"></i></button>
                </div>
                <div class="card-body d-flex flex-column">
                    <div class="airdefender-radar-box">
                        <svg class="airdefender-radar" id="adRadar" viewBox="0 0 200 200" role="img" aria-label="Aircraft around the show"></svg>
                    </div>
                    <div class="form-text text-center d-none" id="adTurnHelp">
                        Drag the radar to turn it, or use the arrows. <span class="fw-semibold" id="adTurnTop"></span>
                        <div class="d-flex justify-content-center gap-1 mt-1">
                            <button type="button" class="btn btn-sm btn-outline-secondary text-body" data-turn="-15" aria-label="Turn left 15 degrees"><i class="fas fa-undo"></i></button>
                            <button type="button" class="btn btn-sm btn-outline-secondary text-body" data-turn="0">North up</button>
                            <button type="button" class="btn btn-sm btn-outline-secondary text-body" data-turn="15" aria-label="Turn right 15 degrees"><i class="fas fa-redo"></i></button>
                        </div>
                        Press the lock to save it.
                    </div>
                </div>
            </div>
        </div>

        <div class="col-md-6 col-xl-4 order-xl-1 d-none" data-detail>
            <div class="card h-100">
                <div class="card-header d-flex justify-content-between align-items-baseline gap-2">
                    <span class="fw-bold">Aircraft</span><small class="text-end" id="adPlaneState"></small><small class="text-end text-body-secondary" id="adSkyNote"></small>
                </div>
                <div class="card-body airdefender-plane-body" aria-live="polite"><div class="airdefender-plane-scroll small">
                    <div class="text-body-secondary" id="adPlaneEmpty"></div>
                    <div class="d-none" id="adPlane">
                        <div class="d-flex align-items-start gap-2">
                            <div class="me-auto">
                                <div class="fw-semibold fs-6" id="adPlaneTitle"></div>
                                <div class="text-body-secondary" id="adPlaneSub"></div>
                            </div>
                            <button type="button" class="btn-close" id="adPlaneClose" aria-label="Clear the selected aircraft"></button>
                        </div>
                        <dl class="row mb-2 mt-2" id="adPlaneRows"></dl>
                        <div class="d-flex flex-wrap gap-3" id="adPlaneLinks"></div>
                        <div class="form-text d-none" id="adPlaneLocked">Other aircraft are locked until the all clear.</div>
                    </div>
                </div></div>
            </div>
        </div>

        <div class="col-md-6 col-xl-4 order-xl-3" id="adHeadsCol">
            <div class="card h-100">
                <div class="card-header d-flex justify-content-between align-items-baseline gap-2">
                    <span class="fw-bold">Moving heads</span><small class="text-body-secondary text-end" id="adFeedLite" data-lite></small><span data-lite><button type="button" class="btn btn-sm btn-outline-secondary text-body py-0 px-1 ms-1 d-none" data-cov-open aria-label="Coverage near you: details"><i class="fas fa-fw fa-signal"></i></button></span>
                </div>
                <div class="card-body airdefender-heads-body"><div class="airdefender-heads-scroll">
                    <div class="text-truncate" id="adHeadsSummary" data-lite></div>
                    <div class="list-group list-group-flush d-none" id="adHeadsList" data-detail></div>
                </div></div>
            </div>
        </div>
    </div>

    <!-- Last event; with Predictive tracking on (Detailed view, a Player) it takes two boxes and tonight's count sits
         under Moving heads, mirroring the row above. -->
    <div class="row g-3 mt-0">
    <div class="col-12" id="adLastCol">
    <div class="card h-100">
        <!-- What stays put (the buttons) on top; what changes below. -->
        <div class="card-body">
            <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
                <button type="button" class="buttons" id="adViewLog" title="When the heads were closed and opened, and tests">View log</button>
                <button type="button" class="buttons" id="adClearLog" title="Delete the Air Defender log, which lists aircraft that passed nearby.">Clear log</button>
            </div>
            <!-- Scrolls inside the box when it doesn't fit (the buttons stay put); View log has the rest. -->
            <div class="ad-bottom-scroll">
            <div class="text-break"><span class="text-body-secondary">Last event</span> &middot; <span id="adLastEvent"><?php echo htmlspecialchars($airdefenderPage['lastEvent']); ?></span></div>
            <div class="small text-body-secondary text-break mt-1 d-none" id="adIgnoring"></div>
            </div>
        </div>
    </div>
    </div>
    <div class="col-md-6 col-xl-4 d-none" id="adStatsCol">
        <div class="card h-100">
            <div class="card-header d-flex justify-content-between align-items-baseline gap-2">
                <span class="fw-bold">Predictive tracking</span><small class="text-body-secondary" id="adStatsDate"></small>
            </div>
            <div class="card-body small ad-bottom-scroll"><dl class="row mb-0" id="adStats"></dl></div>
        </div>
    </div>
    </div>
    </div>

    <div class="d-none" data-pane="test" role="tabpanel">
    <div class="row g-3">
        <div class="col-lg-8 col-xl-6">
            <div class="card h-100">
                <div class="card-header d-flex justify-content-between align-items-baseline gap-2">
                    <span class="fw-bold">Test</span><small class="text-body-secondary">closes the heads for a while</small>
                </div>
                <div class="card-body">
                    <div id="adTestIdle">
                        <div class="d-flex flex-wrap gap-1 mb-2" role="group" aria-label="Test length">
                            <button type="button" class="btn btn-sm btn-outline-secondary text-body" data-sec="30">30 s</button>
                            <button type="button" class="btn btn-sm btn-outline-secondary text-body" data-sec="60">1 min</button>
                            <button type="button" class="btn btn-sm btn-outline-secondary text-body" data-sec="120">2 min</button>
                            <button type="button" class="btn btn-sm btn-outline-secondary text-body" data-sec="300">5 min</button>
                            <button type="button" class="btn btn-sm btn-outline-secondary text-body" data-sec="600">10 min</button>
                        </div>
                        <div class="d-flex flex-wrap align-items-center gap-2">
                            <div class="input-group w-auto">
                                <input type="number" class="form-control" id="adTestSeconds" min="<?php echo (int) $airdefenderTest['minSec']; ?>"
                                    max="<?php echo (int) $airdefenderTest['maxSec']; ?>" step="5" size="6"
                                    value="<?php echo (int) $airdefenderTest['lastDuration']; ?>" aria-label="Test length in seconds">
                                <span class="input-group-text">seconds</span>
                            </div>
                            <button type="button" class="btn btn-warning" id="adTestStart">Start test</button>
                        </div>
                        <div class="form-text">Go outside and watch the heads close, then open again when time runs out.</div>
                    </div>
                    <div id="adTestRunning" class="d-none">
                        <div class="d-flex flex-wrap align-items-end justify-content-between gap-2">
                            <div>
                                <div class="text-body-secondary small">Heads back on in</div>
                                <div class="display-6 font-monospace text-primary" id="adCount">--:--</div>
                            </div>
                            <button type="button" class="btn btn-danger" id="adTestStop">Stop test</button>
                        </div>
                        <div class="progress mt-3" role="progressbar" aria-label="Time left in the test">
                            <div class="progress-bar" id="adBar"></div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-lg-4 col-xl-6">
            <div class="small text-body-secondary">
                <p>A test closes every head's shutter for the time you pick, so you can go outside and check the heads go dark
                    and come back. It doesn't need an aircraft, a show, or the flight data.</p>
                <p>A test started on the Player also closes the heads on every Remote. While it runs, the banner at the top has a
                    <b>Stop test</b> button on every tab.</p>
                <p class="mb-0">Playlists and schedules can run one too, with the <b>Air Defender: Start Test</b> and
                    <b>Air Defender: Stop Test</b> commands.</p>
            </div>
        </div>
    </div>

    <div class="row g-3 mt-0">
        <div class="col-lg-8 col-xl-6">
            <div class="card h-100">
                <div class="card-header d-flex justify-content-between align-items-baseline gap-2">
                    <span class="fw-bold">Manual tracking</span><small class="text-body-secondary">checks for aircraft with no show on</small>
                </div>
                <div class="card-body">
                    <div class="d-flex flex-wrap align-items-center gap-2 d-none" id="adOverrideOff">
                        <select class="form-select w-auto" id="adOverrideMin" aria-label="How long to track">
                            <option value="30">30 min</option>
                            <option value="60" selected>1 hour</option>
                            <option value="120">2 hours</option>
                            <option value="240">4 hours</option>
                        </select>
                        <button type="button" class="btn btn-outline-secondary text-body" id="adOverrideStart">Start manual tracking</button>
                    </div>
                    <div class="d-flex flex-wrap align-items-center gap-2 d-none" id="adOverrideOnCard">
                        <span class="fw-semibold" id="adOverrideLeftCard"></span>
                        <button type="button" class="btn btn-outline-secondary text-body" data-override-end>Stop</button>
                    </div>
                    <div class="form-text d-none" id="adOverrideNo"></div>
                </div>
            </div>
        </div>
        <div class="col-lg-4 col-xl-6">
            <div class="small text-body-secondary">
                <p>Air Defender turns itself on for your shows (see <b>Check for aircraft during</b> in Settings). Manual tracking is
                    for other times, like testing a sequence: it checks for aircraft and closes the heads as usual, then stops by
                    itself when the time runs out.</p>
                <p class="mb-0">While it runs, the banner at the top says <b>Manual tracking active</b> with a <b>Stop</b> button on
                    every tab. Playlists can start it with the <b>Air Defender: Check Now</b> command.</p>
            </div>
        </div>
    </div>
    </div>

    <!-- Heads: every head's channels live (always), and working one by hand while On (only with nothing playing).
         scripts/airdefender_heads.php has the rules. -->
    <div class="d-none" data-pane="heads" role="tabpanel">
    <div class="row g-3">
        <div class="col-12">
            <div class="card">
                <div class="card-header d-flex justify-content-between align-items-baseline gap-2">
                    <span class="fw-bold">Live <button type="button" class="ad-q" data-ad-tip="What FPP is sending each head right now. Keeps updating during a show." aria-label="Help: What FPP is sending each head right now. Keeps updating during a show."><img src="images/redesign/help-icon.svg" class="icon-help" alt=""></button></span><small class="text-body-secondary" id="adHdLiveNote"></small>
                </div>
                <div class="card-body">
                    <div class="alert alert-info py-2 d-none" id="adHdPlaying" role="status">Show playing: Manual control is off.</div>
                    <div class="table-responsive">
                        <table class="table table-sm align-middle mb-0" id="adHdLive" aria-label="Every head's channels, live">
                            <thead><tr>
                                <th scope="col">Head</th><th scope="col">Shutter</th><th scope="col">Dimmer</th>
                                <th scope="col">Pan</th><th scope="col">Tilt</th><th scope="col">Held by</th>
                            </tr></thead>
                            <tbody id="adHdRows"><tr><td colspan="6" class="text-body-secondary">Loading&hellip;</td></tr></tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-12 col-xl-8">
            <div class="card h-100">
                <div class="card-header d-flex justify-content-between align-items-baseline gap-2">
                    <span class="fw-bold">Manual control <button type="button" class="ad-q" data-ad-tip="Work heads by hand while nothing is playing. Stop gives them back to the show and turns off lamps turned on here. Asks if you&#39;re still there after 5 min without a press; stops by itself at 10, or when a show starts (lamps left on). Every press is logged." aria-label="Help: Work heads by hand while nothing is playing. Stop gives them back to the show and turns off lamps turned on here. Asks if you&#39;re still there after 5 min without a press; stops by itself at 10, or when a show starts (lamps left on). Every press is logged."><img src="images/redesign/help-icon.svg" class="icon-help" alt=""></button></span><span class="d-none fw-bold ad-hd-count" id="adHdCountWrap">Off in <span id="adHdCount">10:00</span></span>
                </div>
                <div class="card-body">
                    <!-- Like Test: Start when off, Stop while on (the header counts to it turning itself off). -->
                    <div class="mb-3" id="adHdIdle">
                        <button type="button" class="btn btn-warning" id="adHdStart">Start manual control</button>
                        <span class="form-text ms-2" id="adHdWhyNot"></span>
                    </div>
                    <div class="d-none mb-3" id="adHdRunning">
                        <button type="button" class="btn btn-danger" data-hd-stop>Stop manual control</button>
                    </div>
                    <div id="adHdWork" class="d-none">
                    <!-- Air Defender's head numbers (MH1 is head 1 in Settings), not their names: names can be long. -->
                    <div class="d-flex flex-wrap align-items-center gap-1 mb-3">
                        <div class="d-flex flex-wrap align-items-center gap-1" id="adHdPick" role="group" aria-label="Heads to work"></div>
                        <button type="button" class="ad-q" data-ad-tip="Tick the heads to work: every button works all of them. MH1 is head 1 in Settings." aria-label="Help: Tick the heads to work: every button works all of them. MH1 is head 1 in Settings."><img src="images/redesign/help-icon.svg" class="icon-help" alt=""></button>
                    </div>
                    <fieldset id="adHdControls" disabled>
                        <legend class="visually-hidden">Manual control of the head picked</legend>
                        <div class="ad-hd-grid">
                            <div class="text-body-secondary">Shutter</div>
                            <div class="d-flex flex-wrap gap-1">
                                <button type="button" class="btn btn-sm btn-outline-secondary text-body" data-hd-set="shutter=open">Open</button>
                                <button type="button" class="btn btn-sm btn-outline-secondary text-body" data-hd-set="shutter=closed">Close</button>
                            </div>
                            <div class="text-body-secondary" data-hd-need="dimmer">Dimmer</div>
                            <div class="d-flex flex-wrap gap-1" data-hd-need="dimmer">
                                <button type="button" class="btn btn-sm btn-outline-secondary text-body" data-hd-set="dimmer=0">Off</button>
                                <button type="button" class="btn btn-sm btn-outline-secondary text-body" data-hd-set="dimmer=128">Half</button>
                                <button type="button" class="btn btn-sm btn-outline-secondary text-body" data-hd-set="dimmer=255">Full</button>
                            </div>
                            <label class="text-body-secondary" for="adHdPan" data-hd-need="pan">Pan</label>
                            <div class="d-flex align-items-center gap-2" data-hd-need="pan">
                                <input type="range" class="form-range" id="adHdPan" min="0" max="255" step="1" value="128">
                                <span class="font-monospace small ad-hd-val" id="adHdPanV">128</span>
                            </div>
                            <label class="text-body-secondary" for="adHdTilt" data-hd-need="tilt">Tilt</label>
                            <div class="d-flex align-items-center gap-2" data-hd-need="tilt">
                                <input type="range" class="form-range" id="adHdTilt" min="0" max="255" step="1" value="128">
                                <span class="font-monospace small ad-hd-val" id="adHdTiltV">128</span>
                            </div>
                            <div data-hd-need="pan"></div>
                            <div data-hd-need="pan"><button type="button" class="btn btn-sm btn-outline-secondary text-body" data-hd-set="center=1">Centre</button></div>
                            <div class="text-body-secondary" data-hd-need="lamp">Lamp <button type="button" class="ad-q" data-ad-tip="Sends the fixture&#39;s lamp value for a few seconds. After Lamp off, Lamp on waits a few minutes: a hot lamp can&#39;t strike again." aria-label="Help: Sends the fixture&#39;s lamp value for a few seconds. After Lamp off, Lamp on waits a few minutes: a hot lamp can&#39;t strike again."><img src="images/redesign/help-icon.svg" class="icon-help" alt=""></button></div>
                            <div class="d-flex flex-wrap align-items-center gap-1" data-hd-need="lamp">
                                <button type="button" class="btn btn-sm btn-outline-secondary text-body" id="adHdLampOn">Lamp on</button>
                                <button type="button" class="btn btn-sm btn-outline-secondary text-body" id="adHdLampOff">Lamp off</button>
                                <span class="form-text mt-0 ms-1" id="adHdLampNote"></span>
                            </div>
                        </div>
                    </fieldset>
                    <div class="form-text" id="adHdTickHint">Tick a head.</div>
                    <div class="form-text" id="adHdNoLamp">No lamp settings (Settings, Moving heads).</div>
                    <div class="form-text text-warning-emphasis d-none" id="adHdNote" role="status"></div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    </div>

    <!-- Coverage near you: the button beside the flight data line opens it. Each source's grade over the last 7 days,
         the one in use marked now (scripts/airdefender_coverage.php). Built like FPP's own dialogs. -->
    <div class="modal fade" id="adCovDlg" tabindex="-1" aria-labelledby="adCovTitle" aria-hidden="true">
        <div class="modal-dialog airdefender-popup">
            <div class="modal-content">
                <div class="modal-header">
                    <h3 class="modal-title fs-5" id="adCovTitle">Coverage near you <button type="button" class="ad-q" data-ad-tip="Last 7 days, planes inside your limits only (starts over if you change them). Late: first seen already well inside, not taking off. Lost: dropped out while inside. Limited means a plane near you may be missed; your own ADS-B receiver fixes that." aria-label="Help: Last 7 days, planes inside your limits only (starts over if you change them). Late: first seen already well inside, not taking off. Lost: dropped out while inside. Limited means a plane near you may be missed; your own ADS-B receiver fixes that."><img src="images/redesign/help-icon.svg" class="icon-help" alt=""></button></h3>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <!-- Receiver health: your own receiver against its usual (scripts/airdefender_rxhealth.php). -->
                    <div id="adRx" class="d-none mb-3">
                        <div class="d-flex align-items-center gap-2">
                            <span class="fw-bold">Your receiver</span><button type="button" class="ad-q" data-ad-tip="Learns your receiver's usual background noise, and its usual messages for each hour. Drowned out: noise well above usual (interference, such as moving head lamps); with Use a backup service ticked, that service fills in meanwhile. Weak: far fewer messages than usual. Reset after changing the antenna or dongle." aria-label="Help: Learns your receiver's usual background noise, and its usual messages for each hour. Drowned out: noise well above usual (interference, such as moving head lamps); with Use a backup service ticked, that service fills in meanwhile. Weak: far fewer messages than usual. Reset after changing the antenna or dongle."><img src="images/redesign/help-icon.svg" class="icon-help" alt=""></button>
                            <span class="fw-bold ms-auto" id="adRxWord"></span>
                            <button type="button" class="buttons" id="adRxReset">Reset</button>
                        </div>
                        <small class="text-body-secondary" id="adRxDetail"></small>
                    </div>
                    <table class="table table-sm align-middle mb-0" id="adCovTable"><tbody id="adCov"></tbody></table>
                </div>
                <div class="modal-footer">
                    <button type="button" class="buttons" data-bs-dismiss="modal">Close</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Lighting lamps / Turning lamps off: while Manual control holds the lamp value (Hold, Settings), counting
         down; closes by itself when done. Built like FPP's own dialogs. -->
    <div class="modal fade" id="adHdLampDlg" tabindex="-1" aria-labelledby="adHdLampTitle" aria-hidden="true">
        <div class="modal-dialog airdefender-popup">
            <div class="modal-content">
                <div class="modal-header">
                    <h3 class="modal-title fs-5" id="adHdLampTitle">Lighting lamps</h3>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Hide"></button>
                </div>
                <div class="modal-body">
                    <p class="mb-2" id="adHdLampWhat"></p>
                    <div class="progress mb-2" role="progressbar" aria-label="Lamp command" aria-valuemin="0" aria-valuemax="100">
                        <div class="progress-bar progress-bar-striped progress-bar-animated" id="adHdLampBar"></div>
                    </div>
                    <p class="form-text mb-0" id="adHdLampTip"></p>
                </div>
                <div class="modal-footer">
                    <button type="button" class="buttons" data-bs-dismiss="modal">Hide</button>
                </div>
            </div>
        </div>
    </div>

    <!-- "Are you still there?": the Heads page after 5 minutes without a press. Built like FPP's own dialogs. -->
    <div class="modal fade" id="adHdAskDlg" tabindex="-1" aria-labelledby="adHdAskTitle" aria-hidden="true">
        <div class="modal-dialog airdefender-popup">
            <div class="modal-content">
                <div class="modal-header">
                    <h3 class="modal-title fs-5" id="adHdAskTitle">Are you still there?</h3>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <p class="mb-0 ad-oneline">Manual control turns off in <b id="adHdAskLeft">5:00</b> without a press.</p>
                </div>
                <div class="modal-footer">
                    <button type="button" class="buttons btn-success" id="adHdAskKeep">I'm still here</button>
                    <button type="button" class="buttons" id="adHdAskOff">Stop</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Plain text, no box. The help link is an ordinary link: nothing loads or is sent until someone clicks it. -->
    <div class="small text-body-secondary mt-4 pt-3 border-top" id="adDisclaimer">
        <p class="mb-1"><b>Disclaimer:</b> Air Defender is a safety aid only. It relies on aircraft broadcasting ADS-B, which
            many small planes, helicopters and drones don't, and the data is a few seconds behind. It doesn't replace your own
            judgment.</p>
        <p class="mb-0">Questions or need help? <a href="https://www.facebook.com/groups/airdefender/" target="_blank"
            rel="noopener">Facebook group</a></p>
    </div>

    <!-- Built like FPP's own dialogs (DoModalDialog: fs-5 title, "buttons btn-success" OK, at the top).
         Emergency close timer on (Settings, General): the heads are already closed; this only sets how long. "Until I
         open them" is the default, like a thermostat hold, and is what stays if nothing is picked in 30 s. -->
    <div class="modal fade" id="adEmergencyDlg" tabindex="-1" aria-labelledby="adEmergencyTitle" aria-hidden="true">
        <div class="modal-dialog airdefender-popup">
            <div class="modal-content">
                <div class="modal-header">
                    <h3 class="modal-title fs-5" id="adEmergencyTitle">Emergency close</h3>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close (heads stay closed)"></button>
                </div>
                <div class="modal-body">
                    <p class="fw-bold text-danger mb-2">Heads closed.</p>
                    <label class="form-label" for="adEmergencyFor">Keep them closed</label>
                    <select class="form-select" id="adEmergencyFor">
                        <option value="0" selected>Until I open them</option>
                        <?php for ($airdefenderMin = 1; $airdefenderMin <= 10; $airdefenderMin++) { echo "<option value=\"{$airdefenderMin}\">For {$airdefenderMin} min</option>"; } ?>
                    </select>
                    <div class="alert alert-warning small mt-3 mb-0 d-none" id="adEmergencyWarn">After the time is up, the heads go
                        back to normal and open unless Air Defender sees an aircraft.</div>
                    <div class="form-text mt-2 ad-oneline" id="adEmergencyAuto"></div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="buttons btn-success" id="adEmergencyGo">OK</button>
                </div>
            </div>
        </div>
    </div>
    <div class="modal fade" id="adLogDlg" tabindex="-1" aria-labelledby="adLogTitle" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-scrollable modal-fullscreen-sm-down">
            <div class="modal-content">
                <div class="modal-header">
                    <h3 class="modal-title h5" id="adLogTitle">Air Defender log</h3>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="d-flex flex-wrap gap-2 mb-2">
                        <div class="btn-group btn-group-sm" role="group" aria-label="Which days">
                            <button type="button" class="btn btn-outline-secondary active" data-range="today">Today</button>
                            <button type="button" class="btn btn-outline-secondary text-body" data-range="yesterday">Yesterday</button>
                            <button type="button" class="btn btn-outline-secondary text-body" data-range="week">Last 7 days</button>
                        </div>
                        <div class="btn-group btn-group-sm" role="group" aria-label="What to show">
                            <button type="button" class="btn btn-outline-secondary active" data-what="events" title="When the heads were closed and opened, and tests">Safety &amp; tests</button>
                            <button type="button" class="btn btn-outline-secondary text-body" data-what="all">Everything</button>
                        </div>
                    </div>
                    <div class="text-body-secondary small mb-2" id="adLogSummary"></div>
                    <div class="table-responsive"><table class="table table-sm mb-0"><tbody id="adLogList"></tbody></table></div>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
(function () {
    var API = 'plugin.php?plugin=AirDefender&page=www/test_api.php&nopage=1';
    var LOG_NAME = <?php echo json_encode(basename(airdefender_log_file())); ?>;   // Clear log must name the file it clears
    var cfg = <?php echo json_encode($airdefenderPage); ?>;
    var FEED_LABEL = cfg.feedLabel;
    var status = cfg.test, live = cfg.live;
    var clockOffset = status.serverTime - Date.now() / 1000;
    var view = 'lite', pollTimer = null, tickTimer = null, finishing = false;
    var rotation = cfg.radarRotation || 0, turning = false, savedRotation = rotation;

    var $id = function (id) { return document.getElementById(id); };
    var root = $id('ad');
    function hide(el, hidden) { el.classList.toggle('d-none', !!hidden); }
    // jGrowl shows its text as HTML: names come from the user's own heads and files, so they go in as plain text.
    function toast(text, ok, sticky) {
        var t = document.createElement('div'); t.textContent = text;
        $.jGrowl(t.innerHTML, { themeState: ok === false ? 'danger' : 'success', sticky: !!sticky });
    }

    function fmtClock(sec) {
        sec = Math.max(0, Math.ceil(sec));
        var m = Math.floor(sec / 60), s = sec % 60;
        return (m < 10 ? '0' : '') + m + ':' + (s < 10 ? '0' : '') + s;
    }
    function ago(sec) {
        if (sec === null || sec === undefined) { return ''; }
        if (sec < 60) { return sec + ' s ago'; }
        if (sec < 3600) { return Math.floor(sec / 60) + ' min ago'; }
        return Math.floor(sec / 3600) + ' h ago';
    }
    function num(n) { return Number(n).toLocaleString(); }
    // A round spacing for the radar's range rings: about four of them inside the limit.
    function ringStep(nm) {
        var steps = [0.25, 0.5, 1, 2, 2.5, 5, 10, 20, 25], best = steps[0];
        steps.forEach(function (s) { if (Math.abs(nm / s - 4) < Math.abs(nm / best - 4)) { best = s; } });
        return best;
    }
    // The radar's one-line summary, in the Aircraft card's header (full wording on hover).
    function setSkyNote(text, full) { var n = $id('adSkyNote'); n.textContent = text; n.title = full; }
    function fmtNm(n) { return String(Math.round(n * 100) / 100); }
    function testLeft() {
        return status.active && status.endsAt ? status.endsAt - (Date.now() / 1000 + clockOffset) : 0;
    }
    function limits() {
        var l = (live && live.limits && live.limits.nm !== null) ? live.limits : cfg.limits;
        return { nm: l.nm, ft: l.ft, holdSec: l.holdSec, elevationFt: l.elevationFt || 0 };
    }

    /* ---------- banner ---------- */
    function renderBanner() {
        var title, sub, cls;
        var left = testLeft();
        var em = status && status.emergency;
        if (em) {
            cls = 'danger'; title = 'EMERGENCY CLOSE';
            var emLeft = em.until ? em.until - (Date.now() / 1000 + clockOffset) : 0;
            sub = (live && !live.loopRunning)
                ? "On, but the detection loop isn't running, so the heads may NOT be closed. Restart FPPD (or reboot)."
                : (em.until ? 'All heads closed \u00b7 back to normal in ' + fmtClock(Math.max(0, emLeft)).replace(/^0(?=\d)/, '')
                    : 'All heads closed until you press Open heads')
                    + ' \u00b7 since ' + new Date(em.since * 1000).toLocaleTimeString([], { hour: 'numeric', minute: '2-digit' })
                    + (em.from ? ' (from ' + em.from + ')' : '');
        } else if (live && !live.loopRunning) {
            cls = 'danger'; title = 'Not running';
            sub = "Air Defender's detection loop is not running, so aircraft are not being checked. Restart FPPD (or reboot).";
        } else if (status.active && left > 0) {
            cls = 'primary'; title = 'Test running';
            sub = 'Heads closed · back on in ' + fmtClock(left);
        } else if (live && !live.enabled) {
            cls = 'secondary'; title = 'Disabled';
            sub = 'Turn on Air Defender in Settings to check for aircraft.'
                + (cfg.deadZones ? ' DeadZones has its own switch and is still on.' : '');
        } else if (live && live.role !== 'remote' && live.checking === false) {
            cls = 'secondary'; title = 'Standby';
            sub = live.skippedPlaylist ? live.skippedPlaylist + " isn't selected"
                : live.checkWhen === 'playing' ? (live.playlistFilter ? 'Waiting for a selected playlist' : 'Waiting for a playlist')
                : 'Waiting for a scheduled show';
            if (live.nextShow && live.nextShow.start) {
                var d = new Date(live.nextShow.start * 1000);
                sub += ' · Next: ' + (live.nextShow.name || 'show') + ', ' + d.toLocaleDateString([], { weekday: 'short' }) + ' '
                    + d.toLocaleTimeString([], { hour: 'numeric', minute: '2-digit' });
            }
        } else if (live && live.safe) {
            cls = 'warning'; title = 'Safety active';
            // A Predictive tracking close: just who is heading in (the Aircraft box has the details).
            var la = live.lastAircraft;
            sub = (live.reason === 'aircraft' && la && la.predicted ? (la.flight || 'An aircraft') + ' heading in' : (live.now || '')) + (live.safeSince ? ' · since ' + new Date(live.safeSince * 1000).toLocaleTimeString([], { hour: 'numeric', minute: '2-digit' }) : '');
        } else if (live && live.role !== 'remote' && live.feed && live.feed.error) {
            cls = 'danger'; title = "Can't check the sky";
            sub = live.feed.error;
        } else {
            cls = 'success'; title = 'All clear';
            sub = (live && live.now) || '';
        }
        if (live && live.outputError) {
            sub += ' · FPP refused the shutter channels: ' + live.outputError;
        }
        // Manual tracking (Test tab): checks with no show on for a while; the banner says so, with Stop, while it runs.
        var ovLeft = live && live.overrideUntil ? live.overrideUntil - (Date.now() / 1000 + clockOffset) : 0;
        var canOverride = live && live.loopRunning && live.enabled && live.role !== 'remote';
        hide($id('adOverrideOn'), !(ovLeft > 0));
        hide($id('adOverrideOnCard'), !(ovLeft > 0));
        hide($id('adOverrideOff'), !(canOverride && !(ovLeft > 0)));
        var noOverride = !live ? '' : live.role === 'remote' ? 'A Remote follows its Player: start manual tracking there.'
            : !live.enabled ? 'Air Defender is turned off in Settings.' : !live.loopRunning ? 'The detection loop isn\u2019t running.' : '';
        hide($id('adOverrideNo'), ovLeft > 0 || canOverride || !noOverride);
        $id('adOverrideNo').textContent = noOverride;
        if (ovLeft > 0) {
            var leftText = (ovLeft >= 3600 ? Math.floor(ovLeft / 3600) + ' h ' : '') + Math.ceil((ovLeft % 3600) / 60) + ' min left';
            $id('adOverrideLeft').textContent = 'Manual tracking active \u00b7 ' + leftText;
            $id('adOverrideLeftCard').textContent = 'Manual tracking active \u00b7 ' + leftText;
        }
        // Manual control (Heads tab) on: the same kind of label, on every tab.
        var mc = live && live.manualControl, mcLeft = mc ? mc.offAt - (Date.now() / 1000 + clockOffset) : 0;
        hide($id('adHdBannerOn'), !(mcLeft > 0));
        if (mcLeft > 0) { $id('adHdBannerLeft').textContent = 'Manual control on \u00b7 ' + Math.ceil(mcLeft / 60) + ' min left'; }
        hide($id('adBannerTestStop'), !(status.active && left > 0) || !!em);
        // A running timer: Keep closed beside Open heads, and the countdown ticks every second.
        var emTimed = !!(em && em.until);
        hide($id('adEmergencyKeep'), !emTimed || isRemote());
        if (emTimed && !emTick) {
            emTick = setInterval(function () {
                renderBanner();
                // Time's up: ask for fresh status (the loop ends it within a few seconds), at most every 5 s, so a
                // stopped loop doesn't mean a request every second.
                if (status.emergency && status.emergency.until && status.emergency.until - (Date.now() / 1000 + clockOffset) < -2
                    && Date.now() - emLastPoll > 5000) { emLastPoll = Date.now(); poll(); }
            }, 1000);
        } else if (!emTimed && emTick) {
            clearInterval(emTick);
            emTick = null;
        }
        $id('adEmergency').className = em ? 'btn btn-light text-danger fw-bold border-0' + (emTimed ? '' : ' ms-auto') : 'buttons ms-auto';
        $id('adEmergencyText').textContent = em ? 'Open heads' : 'Emergency close';
        $id('adBanner').className = 'alert alert-' + cls + ' d-flex flex-wrap align-items-center justify-content-between gap-3';
        $id('adBannerTitle').textContent = title;
        $id('adBannerSub').textContent = sub;
        $id('adBannerSub').title = sub;
        $id('adMeta').textContent = 'Version ' + <?php echo json_encode(airdefender_version()); ?> + (!live ? ''
            : live.role === 'remote' ? ' · Remote, follows the Player'
            : ' · Player, ' + (live.checkWhen === 'playing' ? 'selected playlists' : 'all scheduled shows'));
    }

    /* ---------- test ---------- */
    function renderTest() {
        var left = testLeft(), running = status.active && left > 0;
        hide($id('adTestIdle'), running);
        hide($id('adTestRunning'), !running);
        if (running) {
            $id('adCount').textContent = fmtClock(left);
            $id('adBar').style.width = Math.max(0, Math.min(100, status.duration ? left / status.duration * 100 : 0)) + '%';
        }
        if (status.active && left <= 0 && !finishing) {
            finishing = true;
            poll().then(function () { finishing = false; }, function () { finishing = false; });
        }
        // Tick the countdown only while a test runs.
        if (running && !tickTimer) {
            tickTimer = setInterval(function () { renderTest(); renderBanner(); }, 500);
        } else if (!running && tickTimer) {
            clearInterval(tickTimer);
            tickTimer = null;
        }
    }
    function markPresets() {
        var v = parseInt($id('adTestSeconds').value, 10);
        root.querySelectorAll('[data-sec]').forEach(function (b) {
            var on = parseInt(b.getAttribute('data-sec'), 10) === v;
            b.classList.toggle('active', on);
            b.classList.toggle('text-body', !on);   // plain buttons readable in dark; the chosen one keeps Bootstrap's colours
        });
    }

    /* ---------- heads ---------- */
    // DeadZones (when on): which heads its check is holding closed right now, from the compiled part's status.
    var dzStatus = {};
    function dzClosed(h) {
        var d = dzStatus[h.id];
        if (!d || !d.closed) { return ''; }
        return d.reason === 'zone' ? (d.zone || 'a zone') : d.reason === 'tilt' ? 'tilt limit' : 'with another head';
    }
    // The banner's DeadZones half: what it's closing now, or the last close for 10 s after (sweeps are quick), and how
    // many times since FPP started. Never yellow (that's aircraft); red only if DeadZones itself isn't working.
    var dzLast = null;
    function dzBanner(d) {
        var el = $id('adDzBanner'); if (!el) { return; }
        var cls = 'secondary', title = 'DeadZones on', sub = 'Nothing closed';
        if (d === null) {
            cls = 'danger'; title = 'DeadZones not running'; sub = 'Its compiled part isn\u2019t loaded. Restart FPPD; if that doesn\u2019t help, reinstall Air Defender.';
        } else if (d.failed) {
            cls = 'danger'; title = 'DeadZones off'; sub = d.error || 'It hit an error; see fppd.log.';
        } else if (!d.enabled) {
            title = 'DeadZones off'; sub = 'No heads set up for it yet.';
        } else if (d.waiting) {
            title = 'DeadZones on'; sub = 'Waiting for a sequence to play';
            var t0 = 0; (d.heads || []).forEach(function (h) { t0 += h.closes || 0; });
            if (t0) { sub += ' \u00b7 ' + t0 + ' close' + (t0 === 1 ? '' : 's') + ' since FPP started'; }
        } else {
            var now = (d.heads || []).filter(function (h) { return h.closed; }), total = 0;
            (d.heads || []).forEach(function (h) { total += h.closes || 0; });
            var why = function (h) { return h.name + ' \u00b7 ' + (h.reason === 'zone' ? (h.zone || 'a zone') : h.reason === 'tilt' ? 'tilt limit' : 'another head'); };
            if (now.length) {
                dzLast = { text: now.map(why).join(', '), at: Date.now() };
                cls = 'info'; title = 'DeadZones closing'; sub = dzLast.text;
            } else if (dzLast && Date.now() - dzLast.at < 10000) {
                cls = 'info'; title = 'DeadZones'; sub = 'Last closed ' + Math.max(1, Math.round((Date.now() - dzLast.at) / 1000)) + ' s ago: ' + dzLast.text;
            }
            if (total) { sub += ' \u00b7 ' + total + ' close' + (total === 1 ? '' : 's') + ' since FPP started'; }
        }
        el.className = 'alert alert-' + cls + ' airdefender-dzbanner';
        $id('adDzTitle').textContent = title;
        $id('adDzSub').textContent = sub;
        $id('adDzSub').title = sub;
    }
    function dzPoll() {
        if (!cfg.deadZones) { return Promise.resolve(); }
        return fetch('api/plugin-apis/AirDefender/deadzones', { credentials: 'same-origin', cache: 'no-store' })
            .then(function (r) { return r.ok ? r.json() : null; })
            .then(function (d) {
                dzStatus = {};
                if (d && d.enabled) { (d.heads || []).forEach(function (h) { dzStatus[h.id] = h; }); }
                dzBanner(d);
            }).catch(function () { dzStatus = {}; dzBanner(null); });
    }
    function renderHeads() {
        var heads = (live && live.heads) || [];
        var list = $id('adHeadsList');
        list.textContent = '';
        if (!heads.length) {
            var none = document.createElement('div');
            none.className = 'list-group-item px-0 text-body-secondary';
            none.textContent = 'No heads enabled. Add them in Settings.';
            list.appendChild(none);
        }
        heads.forEach(function (h) {
            var item = document.createElement('div');
            item.className = 'list-group-item px-0';
            var line = document.createElement('div');
            line.className = 'd-flex justify-content-between align-items-center gap-2';
            var name = document.createElement('span');
            name.textContent = h.name + ' ';
            var ch = document.createElement('small');
            ch.className = 'text-body-secondary';
            ch.textContent = h.channel ? 'ch ' + h.channel : 'no channel';
            name.appendChild(ch);
            var badge = document.createElement('span'), dz = dzClosed(h);
            badge.className = 'badge airdefender-headbadge ' + (h.closed ? 'text-bg-warning' : dz ? 'text-bg-info' : 'text-bg-secondary');
            badge.textContent = h.closed ? 'Closed' : dz ? 'DeadZone' : 'Show';
            // Why it's closed goes on hover (and the DeadZones banner), not an extra line, so the list doesn't jump.
            badge.title = dz && !h.closed ? 'Closed by DeadZones: ' + dz : '';
            line.appendChild(name);
            // While aircraft safety holds a head closed, a DeadZone it's also in shows beside Closed.
            var badges = document.createElement('span');
            badges.className = 'd-flex gap-1 flex-shrink-0';
            if (h.closed && dz) {
                var dzb = document.createElement('span');
                dzb.className = 'badge airdefender-headbadge text-bg-info';
                dzb.textContent = 'DeadZone';
                dzb.title = 'Also in a DeadZone: ' + dz;
                badges.appendChild(dzb);
            }
            badges.appendChild(badge);
            line.appendChild(badges);
            item.appendChild(line);
            if (h.problem) {
                var p = document.createElement('div');
                p.className = 'small text-danger';
                p.textContent = h.problem;
                item.appendChild(p);
            }
            list.appendChild(item);
        });

        var closed = heads.filter(function (h) { return h.closed; }).length;
        var inZones = heads.filter(function (h) { return !h.closed && dzClosed(h); }).length;
        var problems = heads.filter(function (h) { return h.problem; }).length;
        var summary = !heads.length ? 'No heads enabled. Add them in Settings.'
            : heads.length + (heads.length === 1 ? ' head' : ' heads') + ' · '
              + (closed === heads.length ? 'all closed' : closed === 0 && !inZones ? 'the show controls them' : closed === 0 ? 'the show controls the rest' : closed + ' closed');
        $id('adHeadsSummary').textContent = summary.replace('the show controls the rest', inZones + ' in a DeadZone, the show controls the rest')
            + (inZones && closed > 0 && closed < heads.length ? ' · ' + inZones + ' in a DeadZone' : '')
            + (problems ? ' · ' + problems + ' need attention (see Detailed)' : '');
        $id('adHeadsSummary').classList.toggle('text-danger', !!problems);
        $id('adHeadsSummary').title = $id('adHeadsSummary').textContent;
    }

    /* ---------- sky ---------- */
    function feedText() {
        if (!live) { return ''; }
        if (live.role === 'remote') {
            var m = live.master || {};
            return m.connected ? 'Player ' + (m.address || '') + ' OK' : 'Player not connected';
        }
        var f = live.feed || {};
        if (live.checking === false) { return 'standby'; }
        if (f.error) { return 'feed problem' + (f.lastOkAgo !== null && f.lastOkAgo !== undefined ? ', last answer ' + ago(f.lastOkAgo) : ''); }
        var label = (f.used || FEED_LABEL) + (f.onBackup ? ' (backup: ' + (f.chosen || 'your chosen service') + ' not answering)' : '');
        // Detailed feed logging (Settings, Warnings & logs) is never on without it showing here.
        var dbg = f.debugUntil > 0 ? ' · detailed logging' : '';
        // The grade of the source answering now (Coverage near you).
        var cn = covNow(), cg = cn && cn.grade ? ' \u00b7 Coverage: ' + COV_WORD[cn.grade] : '';
        // Receiver health, only when something's wrong.
        var rx = live.rxHealth;
        if (rx && (rx.status === 'drowned' || rx.status === 'weak')) { cg += ' \u00b7 Receiver: ' + RX_WORD[rx.status]; }
        return (f.lastOkAgo !== null && f.lastOkAgo !== undefined ? label + ' · answering' + cg : 'not checked yet') + dbg;
    }
    // Coverage near you: one row per source (scripts/airdefender_coverage.php), filled with textContent.
    var COV_WORD = { good: 'Good', fair: 'Fair', limited: 'Limited' };
    var COV_CLASS = { good: 'text-success', fair: 'text-warning-emphasis', limited: 'text-danger' };
    function covNow() {
        var c = (live && live.coverage) || [];
        return c.filter(function (x) { return x.now; })[0] || null;
    }
    var covDlg = null;
    root.querySelectorAll('[data-cov-open]').forEach(function (b) {
        b.addEventListener('click', function () {
            if (!window.bootstrap) { return; }
            renderCoverage();
            renderRx();
            covDlg = covDlg || new bootstrap.Modal($id('adCovDlg'));
            covDlg.show();
        });
    });
    // Receiver health: a line above the coverage table, filled with textContent.
    var RX_WORD = { learning: 'Learning', normal: 'Normal', drowned: 'Drowned out', weak: 'Weak' };
    var RX_CLASS = { learning: 'text-body-secondary', normal: 'text-success', drowned: 'text-danger', weak: 'text-warning-emphasis' };
    function renderRx() {
        var x = live && live.rxHealth;
        hide($id('adRx'), !x);
        if (!x) { return; }
        var w = $id('adRxWord');
        w.textContent = RX_WORD[x.status] || x.status;
        w.className = 'fw-bold ms-auto ' + (RX_CLASS[x.status] || '');
        var noise = 'Noise ' + x.noise + ' dB' + (x.quiet !== null && x.status !== 'learning' ? ' (usual ' + x.quiet + ')' : '');
        var rate = x.rate + ' messages/s' + (x.usual !== null ? ' (usual ' + x.usual + ')' : '');
        $id('adRxDetail').textContent = noise + ' \u00b7 ' + rate
            + (x.status === 'learning' ? ' \u00b7 learning, about ' + x.learnLeft + ' min left' : '')
            + (x.helper ? ' \u00b7 ' + x.helper + ' filling in' : '');
    }
    $id('adRxReset').addEventListener('click', function () {
        busy(this, call('POST', 'action=rx_reset')
            .then(function () { toast('Receiver health is learning again.'); setTimeout(poll, 1500); })
            .catch(function (e) { toast('Could not reset: ' + e.message, false); }));
    });
    function renderCoverage() {
        var tb = $id('adCov'), c = (live && live.coverage) || [];
        tb.textContent = '';
        if (!c.length) {
            var r0 = tb.insertRow(), c0 = r0.insertCell();
            c0.className = 'text-body-secondary'; c0.textContent = 'Starts with the first flight data.';
            return;
        }
        c.forEach(function (x) {
            var tr = tb.insertRow(), th = document.createElement('th');
            th.scope = 'row'; th.className = 'fw-normal'; th.textContent = x.label;
            if (x.now) {
                var b = document.createElement('span'); b.className = 'badge text-bg-secondary ms-1'; b.textContent = 'now'; th.appendChild(b);
            }
            tr.appendChild(th);
            if (!x.grade) {
                var w = tr.insertCell(); w.colSpan = 2; w.className = 'text-body-secondary';
                w.textContent = 'Not enough planes yet (' + x.planes + ' of ' + x.need + ')';
                return;
            }
            var g = tr.insertCell(); g.className = 'fw-bold ' + COV_CLASS[x.grade]; g.textContent = COV_WORD[x.grade];
            var d = tr.insertCell(); d.className = 'text-body-secondary';
            d.textContent = x.planes + ' planes \u00b7 ' + x.late + ' late \u00b7 ' + x.lost + ' lost';
        });
    }
    // The sweep's speed and timing: one turn per "Check every", lined up with the last check. A check quicker than 4 s
    // (your own receiver) turns once every few checks instead, so it never spins frantically. Only moved when the checks
    // drift from it (by more than a second and a half, or less for a quick check), so the reports don't make it twitch.
    var sweepAnchor = 0, sweepPeriodSec = 6;
    function syncSweep() {
        var f = (live && live.role !== 'remote' && live.feed) || {};
        var check = f.intervalSec >= 1 ? f.intervalSec : 6;
        var sec = check < 4 ? check * Math.ceil(4 / check) : check;
        if (sec !== sweepPeriodSec) { sweepPeriodSec = sec; sweepAnchor = 0; }
        if (typeof f.lastOkAgoMs === 'number') {
            var q = check * 1000, at = Date.now() - f.lastOkAgoMs;
            var off = (((at - sweepAnchor) % q) + q) % q;
            if (!sweepAnchor || Math.min(off, q - off) > Math.min(1500, q * 0.4)) { sweepAnchor = at; }
        }
        return sweepPeriodSec;
    }
    // What kind of aircraft, from the category it broadcasts (A7 is a helicopter; B and later are gliders,
    // balloons, drones and the like).
    function planeKind(p) {
        if (p.cat === 'A7') { return 'heli'; }
        if (p.cat && p.cat.charAt(0) >= 'B') { return 'other'; }
        return 'plane';
    }
    var KIND_NAME = { A1: 'Light aircraft', A2: 'Small aircraft', A3: 'Large aircraft', A4: 'Large aircraft (757 class)',
                      A5: 'Heavy aircraft', A6: 'High-performance aircraft', A7: 'Helicopter', B1: 'Glider',
                      B2: 'Balloon or airship', B3: 'Parachutist', B4: 'Ultralight', B6: 'Drone', B7: 'Spacecraft' };
    function planeKey(p) { return p.hex || p.id; }

    // Some reports come without a direction (often just after an aircraft appears, or a position worked out by MLAT),
    // which would turn its arrow into a dot for a check or two. Keep each aircraft's last direction for a minute and
    // use it until a new one comes. Only in this page: nothing is stored or sent.
    var lastTrk = {};
    function keepHeadings(planes) {
        var now = Date.now();
        planes.forEach(function (p) {
            var k = planeKey(p);
            if (p.trk !== null && p.trk !== undefined) {
                lastTrk[k] = { trk: p.trk, at: now };
            } else if (lastTrk[k] && now - lastTrk[k].at < 60000) {
                p.trk = lastTrk[k].trk;
                p.trkKept = true;
            }
        });
        Object.keys(lastTrk).forEach(function (k) { if (now - lastTrk[k].at >= 60000) { delete lastTrk[k]; } });
    }

    // The Aircraft card. Tap an aircraft on the radar for everything the flight data says about it. While an
    // aircraft holds the heads closed, the card shows that one instead, and taps on others wait for the all clear.
    var pickedKey = null, lockedKey = null;
    function lockedNow() {
        return !!(live && live.role !== 'remote' && live.safe && (live.reason === 'aircraft' || live.reason === 'hold'));
    }
    function shownKey(planes) {
        if (!lockedNow()) { lockedKey = null; return pickedKey; }
        if (live.reason === 'aircraft') {
            // The nearest aircraft inside the limits (the list comes nearest first); else, with Predictive tracking,
            // the one closing the heads early (inside soonest).
            var found = null, soon = null;
            for (var i = 0; i < planes.length; i++) {
                if (planes[i].in) { found = planes[i]; break; }
                if (planes[i].pred && planes[i].pred.close && (!soon || planes[i].pred.s < soon.pred.s)) { soon = planes[i]; }
            }
            if (found || soon) { lockedKey = planeKey(found || soon); }
        }
        return lockedKey;
    }
    function showPicked(planes) {
        planes = planes || [];
        var empty = $id('adPlaneEmpty'), box = $id('adPlane'), state = $id('adPlaneState');
        var locked = lockedNow(), key = shownKey(planes), p = null;
        planes.forEach(function (q) { if (planeKey(q) === key) { p = q; } });
        state.className = 'text-end ' + (locked ? 'text-warning-emphasis fw-semibold' : 'text-body-secondary');
        // A Predictive tracking close shows the aircraft heading in until it crosses your limit, then the usual view.
        var headingIn = locked && live.reason === 'aircraft' && p && !p.in && p.pred && p.pred.close;
        // One that dropped out of the flight data inside your limits holds until it would be outside (airdefender_lost.php).
        var lost = locked && live.reason === 'hold' && live.lastAircraft && live.lastAircraft.lost;
        state.textContent = locked ? (headingIn ? 'Heading in · closing early' : live.reason === 'aircraft' ? 'Holding the heads closed'
            : lost ? 'Dropped out · holding' : 'Left your limits · hold time') : p ? 'Selected' : '';
        hide($id('adPlaneClose'), locked);
        hide($id('adPlaneLocked'), !locked);
        if (!p) {
            hide(box, true); hide(empty, false);
            if (live && live.role === 'remote') { empty.textContent = 'This Remote follows its Player; its dashboard shows the aircraft.'; return; }
            var near = planes[0];
            empty.textContent = locked ? (lost ? live.lastAircraft.flight + ' dropped out of the flight data inside your limits. '
                    + 'The heads stay closed until it would be outside, then the usual hold.' : 'The aircraft has left the flight data.')
                : (key ? 'That aircraft is out of range now. ' : '') + 'Tap an aircraft on the radar for its details.'
                  + (near ? ' Nearest: ' + near.id + ' · ' + near.nm + ' NM' + (near.ft === null ? '' : ' · ' + num(near.ft) + ' ft') + '.' : '');
            return;
        }
        hide(empty, true); hide(box, false);
        $id('adPlaneTitle').textContent = p.desc || p.type || KIND_NAME[p.cat] || 'Aircraft';
        $id('adPlaneSub').textContent = [p.id !== p.hex ? p.id : '', p.reg !== p.id ? p.reg : '', p.op].filter(Boolean).join(' · ')
            || 'No callsign';
        var above = live && live.limits && live.limits.elevationFt;
        // Which limit it's outside: too far, too high, both, or no height to judge by.
        function outsideWhy(pl) {
            var l = limits(), why = [];
            if (pl.nm > l.nm) { why.push('too far'); }
            if (pl.ft === null || pl.ft === undefined) { why.push('no height reported'); }
            else if (pl.ft > l.ft) { why.push('too high'); }
            return why.length ? 'Outside: ' + why.join(' and ') : 'Outside';
        }
        var rows = [
            // Predictive tracking: when it crosses your limit, first, while it's heading in (gone once it's inside).
            ['Crossing', p.pred && !p.in ? (p.pred.s > 0 ? 'in about ' + p.pred.s + ' s' : 'about now')
                + (p.pred.close ? ' · heads closing early' : ' if it keeps going') : null],
            // Not heard for a while: the receiver keeps showing its last values for up to a minute.
            ['Last heard', p.age ? p.age + ' s ago · these values are its last' : null],
            ['Type', [p.type, KIND_NAME[p.cat]].filter(Boolean).join(' · ')],
            ['Distance', p.nm + ' NM ' + compass(p.brg).split(' ')[0] + ' of the show'],
            ['Height', p.gnd ? 'On the ground' : p.ft === null || p.ft === undefined ? 'Not reported' : num(p.ft) + ' ft' + (above ? ' above the show' : '')],
            ['Climb', p.vs === undefined ? null : Math.abs(p.vs) < 200 ? 'Level' : (p.vs > 0 ? 'Climbing ' : 'Descending ') + num(Math.abs(p.vs)) + ' ft/min'],
            ['Speed', p.gs === undefined ? null : p.gs + ' kn (' + Math.round(p.gs * 1.15078) + ' mph)'],
            ['Heading', p.trk === null || p.trk === undefined ? null : compass(p.trk) + (p.trkKept ? ' (last known)' : '')],
            ['Limits', p.in ? 'Inside' : p.ign ? 'Ignored: parked in ' + p.ign + ' (Ignore areas)' : outsideWhy(p)],
            ['Other', [p.year ? 'built ' + p.year : '', p.sq ? 'squawk ' + p.sq : '', p.hex ? 'ICAO ' + p.hex.toUpperCase() : '']
                .filter(Boolean).join(' · ')]
        ];
        var dl = $id('adPlaneRows'); dl.textContent = '';
        rows.forEach(function (r) {
            if (r[1] === null || r[1] === undefined || r[1] === '') { return; }
            var dt = document.createElement('dt'); dt.className = 'col-4 fw-normal text-body-secondary'; dt.textContent = r[0];
            var dd = document.createElement('dd'); dd.className = 'col-8 mb-0'; dd.textContent = r[1];
            dl.appendChild(dt); dl.appendChild(dd);
        });
        var links = $id('adPlaneLinks'); links.textContent = '';
        function link(text, href) {
            var a = document.createElement('a'); a.className = 'link-secondary'; a.href = href; a.target = '_blank';
            a.rel = 'noopener noreferrer'; a.textContent = text; links.appendChild(a);
        }
        if (p.hex) { link('Live map (adsb.fi)', 'https://globe.adsb.fi/?icao=' + encodeURIComponent(p.hex)); }
        if (p.id && p.id !== p.hex) { link('FlightAware', 'https://www.flightaware.com/live/flight/' + encodeURIComponent(p.id)); }
    }
    $id('adRadar').addEventListener('click', function (e) {
        var t = e.target;
        if (turning || lockedNow() || !t || !t.getAttribute) { return; }   // locked until the all clear
        var key = t.getAttribute('data-key');
        if (!key) { if (pickedKey) { pickedKey = null; renderSky(); } return; }   // tapping empty radar clears it
        pickedKey = pickedKey === key ? null : key;
        renderSky();
    });
    $id('adPlaneClose').addEventListener('click', function () { pickedKey = null; renderSky(); });

    function renderSky() {
        showPicked([]);   // the Aircraft card; filled in below once the radar is drawn
        $id('adFeed').textContent = feedText();
        $id('adFeedLite').textContent = feedText();
        if (view !== 'detailed') { return; }

        var svg = $id('adRadar'), lim = limits();
        var NS = 'http://www.w3.org/2000/svg';
        // Range rings at a round step, the last one the limit; the scope shows a little past it, so aircraft about to
        // come inside are seen.
        var limNm = lim.nm > 0 ? lim.nm : 5;
        var outer = limNm * 1.12;
        // Radar shape (Settings, General): Round, or Fill the card. Filling the card keeps the card the same size and uses
        // its whole box: the drawing is widened (or heightened) to the box's shape, the compass letters move inside the
        // edges, so the scale can be a little bigger, and rings, sweep and aircraft carry on out to the corners.
        var fill = cfg.radarShape === 'card';
        var VW = 200, VH = 200;
        if (fill) {
            var box = svg.getBoundingClientRect();
            if (box.width > 0 && box.height > 0) {
                if (box.width >= box.height) { VW = 200 * box.width / box.height; } else { VH = 200 * box.height / box.width; }
            }
        }
        var X0 = 100 - VW / 2, Y0 = 100 - VH / 2;
        svg.setAttribute('viewBox', X0.toFixed(2) + ' ' + Y0.toFixed(2) + ' ' + VW.toFixed(2) + ' ' + VH.toFixed(2));
        var R = fill ? 90 : 80;   // round: leaves room round the rim for the compass letters and bearing ticks
        var FAR = fill ? Math.sqrt(VW * VW + VH * VH) / 2 + 4 : R;   // how far rings and the sweep reach
        // Where a line from the centre at angle a (radians, clockwise from the top) meets the box, 'inset' inside its edge.
        function edgeAt(a, inset) {
            var sx = Math.sin(a), cy = Math.cos(a);
            var t = Math.min(Math.abs(sx) > 1e-6 ? (VW / 2 - inset) / Math.abs(sx) : Infinity,
                             Math.abs(cy) > 1e-6 ? (VH / 2 - inset) / Math.abs(cy) : Infinity);
            return [100 + t * sx, 100 - t * cy];
        }
        function el(tag, attrs, text, parent) {
            var e = document.createElementNS(NS, tag);
            for (var k in attrs) { e.setAttribute(k, attrs[k]); }
            if (text !== undefined) { e.textContent = text; }
            (parent || svg).appendChild(e);
            return e;
        }
        svg.textContent = '';
        svg.classList.remove('has-in');   // set again below if an aircraft is inside
        // Drawn like the plugin's icon: a radar scope with range rings and a sweep.
        var body = svg;   // what the rings and sweep are drawn in: clipped to the box's rounded corners when filling it
        if (fill) {
            var bx = { x: (X0 + 1.25).toFixed(2), y: (Y0 + 1.25).toFixed(2), width: (VW - 2.5).toFixed(2), height: (VH - 2.5).toFixed(2), rx: 8 };
            var clip = el('clipPath', { id: 'adRadarClip' }, undefined, el('defs', {}));
            el('rect', bx, undefined, clip);
            el('rect', Object.assign({ 'class': 'scope', 'stroke-width': 2.5 }, bx));
            body = el('g', { 'clip-path': 'url(#adRadarClip)' });
        } else {
            el('circle', { cx: 100, cy: 100, r: R, 'class': 'scope', 'stroke-width': 2.5 });
        }
        var step = ringStep(limNm), rings = [];
        for (var d = step; d < limNm - step * 0.3; d += step) { rings.push(d); }
        rings.forEach(function (rd) {
            el('circle', { cx: 100, cy: 100, r: (R * rd / outer).toFixed(1), 'class': 'grid', 'stroke-width': 1 }, undefined, body);
        });
        if (fill) {   // more rings, same spacing, out to the corners (no labels: past the limit)
            for (var dd = step * Math.ceil((limNm + step * 0.3) / step); R * dd / outer < FAR; dd += step) {
                el('circle', { cx: 100, cy: 100, r: (R * dd / outer).toFixed(1), 'class': 'grid', 'stroke-width': 1 }, undefined, body);
            }
        }
        rings.push(limNm);
        el('line', { x1: 100, y1: fill ? Y0 : 100 - R, x2: 100, y2: fill ? Y0 + VH : 100 + R, 'class': 'grid', 'stroke-width': 0.8 }, undefined, body);
        el('line', { x1: fill ? X0 : 100 - R, y1: 100, x2: fill ? X0 + VW : 100 + R, y2: 100, 'class': 'grid', 'stroke-width': 0.8 }, undefined, body);
        // No sweep while nothing is being checked (standby, disabled, loop stopped), so a still radar means idle.
        var idle = !!live && (!live.loopRunning || !live.enabled || (live.role !== 'remote' && live.checking === false));
        svg.classList.toggle('idle', idle);
        var sweep = el('g', { 'class': 'airdefender-sweep' + (idle ? ' d-none' : '') }, undefined, body);
        // One turn per check: the beam passes the top as each check comes in. Rebuilt every refresh, so each one
        // starts where the turn should be and it never jumps.
        var period = syncSweep() * 1000;
        sweep.style.animationDuration = (period / 1000) + 's';
        sweep.style.animationDelay = (-(((Date.now() - sweepAnchor) % period) + period) % period / 1000) + 's';
        // The trail behind the beam fades out. SVG can't shade a fill round a circle, so it's stacked wedges that all
        // start at the beam and end further and further back, each very faint: near the beam they all overlap (brightest),
        // further back fewer do, so it fades smoothly with no seams between them.
        var TRAIL = 90, LAYERS = 36, PEAK = 0.38;
        var layerOpacity = (1 - Math.pow(1 - PEAK, 1 / LAYERS)).toFixed(4);
        var SR = FAR.toFixed(2);   // the sweep's reach: the rim, or the box's corners
        var at = function (deg) {
            var r = deg * Math.PI / 180;
            return (100 - FAR * Math.sin(r)).toFixed(2) + ' ' + (100 - FAR * Math.cos(r)).toFixed(2);
        };
        for (var i = 1; i <= LAYERS; i++) {
            el('path', { d: 'M100 100 L' + at(TRAIL * i / LAYERS) + ' A' + SR + ' ' + SR + ' 0 0 1 100 ' + (100 - FAR).toFixed(2) + ' Z',
                'class': 'wedge', 'fill-opacity': layerOpacity }, undefined, sweep);
        }
        el('line', { x1: 100, y1: 100, x2: 100, y2: (100 - FAR).toFixed(2), 'class': 'beam', 'stroke-width': 2, 'stroke-linecap': 'round' }, undefined, sweep);
        el('circle', { cx: 100, cy: 100, r: (R * limNm / outer).toFixed(1), 'class': 'limit' });
        // Each ring's distance, down the lower right (clear of the compass letters).
        rings.forEach(function (rd) {
            var rr = R * rd / outer, an = Math.PI * 3 / 4;
            el('text', { x: (100 + rr * Math.sin(an) + 2).toFixed(1), y: (100 - rr * Math.cos(an) + 2).toFixed(1),
                         'class': 'label', 'font-size': 7.5 }, fmtNm(rd));
        });
        // Bearing ticks round the outside of the rim every 30 degrees (the compass letters mark the quarters).
        for (var deg = 30; deg < 360; deg += 30) {
            if (deg % 90 === 0) { continue; }
            var ta = (deg - rotation) * Math.PI / 180;
            if (fill) {   // just inside the edge of the box
                var t1 = edgeAt(ta, 3), t2 = edgeAt(ta, 8);
                el('line', { x1: t1[0].toFixed(1), y1: t1[1].toFixed(1), x2: t2[0].toFixed(1), y2: t2[1].toFixed(1), 'class': 'grid', 'stroke-width': 1 });
                continue;
            }
            el('line', { x1: (100 + (R + 2) * Math.sin(ta)).toFixed(1), y1: (100 - (R + 2) * Math.cos(ta)).toFixed(1),
                         x2: (100 + (R + 6) * Math.sin(ta)).toFixed(1), y2: (100 - (R + 6) * Math.cos(ta)).toFixed(1),
                         'class': 'grid', 'stroke-width': 1 });
        }
        // The compass points, turned with the radar (its top shows the direction set with the lock button).
        [['N', 0], ['E', 90], ['S', 180], ['W', 270]].forEach(function (c) {
            var a = (c[1] - rotation) * Math.PI / 180, r = R + 10;
            var pt = fill ? edgeAt(a, 10) : [100 + r * Math.sin(a), 100 - r * Math.cos(a)];
            el('text', { x: pt[0].toFixed(1), y: (pt[1] + 3).toFixed(1),
                         'class': c[0] === 'N' ? 'compass' : 'label', 'font-size': c[0] === 'N' ? 10 : 8, 'text-anchor': 'middle' }, c[0]);
        });
        el('text', { x: fill ? (X0 + VW - 6).toFixed(1) : 196, y: fill ? (Y0 + VH - 6).toFixed(1) : 196, 'class': 'limit-label' + (fill ? ' on-scope' : ''), 'font-size': 8,
                     'text-anchor': 'end' }, fmtNm(limNm) + ' NM limit');
        el('circle', { cx: 100, cy: 100, r: 4, 'class': 'centre' });

        if (live.role === 'remote') {
            setSkyNote('Follows the Player', 'This Remote follows its Player, which checks the sky.');
            return;
        }
        if (live.checking === false) {
            setSkyNote('Standby', 'Standby: not checking right now.');
            return;
        }
        // Where a distance (NM) and bearing land on the radar, for aircraft and their tracks alike: round, just past the
        // rim at most; filling the card, out to the box's edge (anything further sits on the edge in its direction).
        function place(nm, brg) {
            var r = fill ? nm / outer * R : Math.min(1, nm / outer) * R, a = (brg - rotation) * Math.PI / 180;
            var px = r * Math.sin(a), py = -r * Math.cos(a);
            if (fill) {
                var room = Math.min(Math.abs(px) > 1e-6 ? (VW / 2 - 6) / Math.abs(px) : Infinity,
                                    Math.abs(py) > 1e-6 ? (VH / 2 - 6) / Math.abs(py) : Infinity, 1);
                px *= room; py *= room;
            }
            return [100 + px, 100 + py];
        }
        // Tracks: where each aircraft that held the heads has been, one even line (a point at most every 10 s). Each
        // aircraft has its own, and they stay until the all clear (drawn under the aircraft).
        (live.tracks || []).forEach(function (t) {
            var pts = (t.pts || []).map(function (q) { return place(q[0], q[1]); });
            if (pts.length < 2) { return; }
            var tg = el('g', { 'class': 'track' }, undefined, body);
            el('title', {}, t.id + ': where it went while it held the heads', tg);
            el('polyline', { points: pts.map(function (q) { return q[0].toFixed(1) + ',' + q[1].toFixed(1); }).join(' '),
                             'class': 'trail' }, undefined, tg);
        });
        var planes = live.aircraft || [], inside = 0;
        keepHeadings(planes);
        var highlight = shownKey(planes);
        // Predictive tracking: a dashed line from each aircraft heading in to where it would cross your limit; dim while
        // it's only watched, brighter once it's closing the heads early.
        planes.forEach(function (p) {
            if (!p.pred || (!fill && p.nm > outer)) { return; }   // Round: only once the aircraft is inside what the radar shows
            var a = place(p.nm, p.brg), b = place(p.pred.nm, p.pred.brg);
            var pg = el('g', { 'class': p.pred.close ? 'closing' : '' }, undefined, body);
            el('title', {}, p.id + ': heading in, ' + (p.pred.s > 0 ? 'inside in about ' + p.pred.s + ' s' : 'inside about now')
                + (p.pred.close ? ', closing the heads early' : ' if it keeps going') + ' (Predictive tracking)', pg);
            el('line', { x1: a[0].toFixed(1), y1: a[1].toFixed(1), x2: b[0].toFixed(1), y2: b[1].toFixed(1), 'class': 'predict' }, undefined, pg);
            el('circle', { cx: b[0].toFixed(1), cy: b[1].toFixed(1), r: 2.6, 'class': 'predict-at' }, undefined, pg);   // where it crosses in
        });
        planes.forEach(function (p) {
            var spot = place(p.nm, p.brg);
            var x = spot[0].toFixed(1), y = spot[1].toFixed(1);
            var s = p.in ? 1.6 : 1, kind = planeKind(p);
            var g = el('g', { 'class': p.in ? 'plane in' : (p.ign ? 'plane ign' : 'plane'), transform: 'translate(' + x + ' ' + y + ')' });
            // Lights up as the beam passes its bearing, then dims: not for aircraft inside your limits (they stay
            // as bright as ever), ones in Ignore areas (already greyed), or while the sweep is stopped.
            if (!p.in && !p.ign && !idle) {
                var onScreen = (((p.brg - rotation) % 360) + 360) % 360;   // degrees clockwise from the top, as the beam turns
                var sinceHit = (((Date.now() - (sweepAnchor + onScreen / 360 * period)) % period) + period) % period;
                g.classList.add('blip');
                g.style.animationDuration = (period / 1000) + 's';
                g.style.animationDelay = (-sinceHit / 1000) + 's';
            }
            if (p.trk !== null && p.trk !== undefined) {
                // An arrow pointing the way it's heading: solid for a plane, inside a rotor ring for a helicopter,
                // hollow for a drone, balloon, glider or anything else.
                var t = el('g', { transform: 'rotate(' + ((p.trk - rotation + 360) % 360) + ')' }, undefined, g);
                var k = kind === 'heli' ? 0.7 * s : s;
                el('polygon', { points: [0, -6 * k, 4 * k, 5 * k, 0, 2.5 * k, -4 * k, 5 * k].join(' '),
                                'class': kind === 'other' ? 'hollow' : '' }, undefined, t);
                if (kind === 'heli') { el('circle', { r: 6.5 * s, 'class': 'ring' }, undefined, t); }
            } else {
                el('circle', { r: p.in ? 5 : 3 }, undefined, g);
            }
            if (planeKey(p) === highlight) { el('circle', { r: 9 * s, 'class': 'picked' }, undefined, g); }
            // A bigger invisible target, so it's easy to hover or tap.
            var hit = el('circle', { r: 9, 'class': 'hit', 'data-key': planeKey(p) }, undefined, g);
            el('title', {}, (p.type ? p.type + ' · ' : '') + p.id + ' · ' + p.nm + ' NM · ' + (p.ft === null ? '? ft' : num(p.ft) + ' ft')
                + (p.trk !== null && p.trk !== undefined ? ' · heading ' + compass(p.trk) : '') + (p.ign ? ' · ignored, parked in ' + p.ign : '')
                + ' · click for details', hit);
            if (p.in) { inside++; }
        });
        svg.classList.toggle('has-in', inside > 0);
        showPicked(planes);
        if (!live.feed || live.feed.lastOkAgo === null) {
            setSkyNote('Waiting for flight data', 'Waiting for flight data');
        } else {
            var ignored = planes.filter(function (p) { return p.ign; }).length;
            setSkyNote(planes.length + ' around \u00b7 ' + inside + ' inside' + (ignored ? ' \u00b7 ' + ignored + ' ignored' : ''),
                planes.length + ' aircraft around \u00b7 ' + inside + ' inside ' + lim.nm + ' NM / ' + num(lim.ft) + ' ft'
                + (ignored ? ' \u00b7 ' + ignored + ' parked in Ignore areas' : ''));
        }
    }

    // Filling the card: draw again when the card changes shape (window resized, phone turned).
    var resizeTimer = null;
    window.addEventListener('resize', function () {
        if (cfg.radarShape !== 'card' || view !== 'detailed') { return; }
        clearTimeout(resizeTimer);
        resizeTimer = setTimeout(renderSky, 150);
    });

    /* ---------- turning the radar ---------- */
    function compass(deg) {
        return ['N', 'NE', 'E', 'SE', 'S', 'SW', 'W', 'NW'][Math.round(((deg % 360) + 360) % 360 / 45) % 8] + ' (' + Math.round(deg) + '\u00b0)';
    }
    function setRotation(deg) {
        rotation = ((Math.round(deg) % 360) + 360) % 360;
        $id('adTurnTop').textContent = 'Top of the radar: ' + compass(rotation) + '.';
        renderSky();
    }
    function setTurning(on) {
        turning = on;
        $id('adRadar').classList.toggle('turning', on);
        hide($id('adTurnHelp'), !on);
        $id('adTurnIcon').className = 'fas fa-fw ' + (on ? 'fa-lock-open' : 'fa-lock');
        $id('adTurn').setAttribute('aria-pressed', on ? 'true' : 'false');
        $id('adTurn').classList.toggle('active', on);
        $id('adTurn').classList.toggle('text-body', !on);
        var tip = on ? 'Click to lock and save where north is' : 'Rotate the radar to set your north: click to unlock, then drag';
        // FPP turns titles into Bootstrap tooltips; update that one if it's there, so there's never two.
        var tt = window.bootstrap && bootstrap.Tooltip && bootstrap.Tooltip.getInstance($id('adTurn'));
        if (tt && tt.setContent) { tt.setContent({ '.tooltip-inner': tip }); } else { $id('adTurn').setAttribute('title', tip); }
        $id('adTurn').setAttribute('aria-label', on ? 'Lock and save the radar' : 'Rotate the radar to set your north');
        if (on) { setRotation(rotation); }
    }
    $id('adTurn').addEventListener('click', function () {
        if (!turning) { setTurning(true); return; }
        setTurning(false);
        if (rotation === savedRotation) { return; }
        // Saved with Air Defender's other settings, the way FPP's settings pages save.
        $.ajax({ url: 'api/plugin/AirDefender/settings/radarRotation', data: '' + rotation, method: 'PUT', timeout: 30000,
                 processData: false, contentType: 'text/plain; charset=UTF-8' })
            .done(function () { savedRotation = rotation; toast('Radar turned: ' + compass(rotation) + ' at the top.'); })
            .fail(function () { toast('Could not save the radar\u2019s direction. Check the FPP logs.', false); });
    });
    root.querySelectorAll('[data-turn]').forEach(function (b) {
        b.addEventListener('click', function () {
            var d = parseInt(b.getAttribute('data-turn'), 10);
            setRotation(d === 0 ? 0 : rotation + d);
        });
    });
    (function () {
        var svg = $id('adRadar'), start = null;
        function angle(ev) {
            var box = svg.getBoundingClientRect();
            return Math.atan2(ev.clientX - (box.left + box.width / 2), -(ev.clientY - (box.top + box.height / 2))) * 180 / Math.PI;
        }
        svg.addEventListener('pointerdown', function (ev) {
            if (!turning) { return; }
            start = { a: angle(ev), r: rotation };
            svg.setPointerCapture(ev.pointerId);
        });
        svg.addEventListener('pointermove', function (ev) {
            if (!turning || !start) { return; }
            // Dragging clockwise turns the picture clockwise, so the top moves to a direction further anticlockwise.
            setRotation(start.r - (angle(ev) - start.a));
        });
        ['pointerup', 'pointercancel'].forEach(function (t) {
            svg.addEventListener(t, function () {
                if (start) { setRotation(Math.round(rotation / 5) * 5); }   // to the nearest 5 degrees
                start = null;
            });
        });
    })();

    /* ---------- footer ---------- */
    function renderFooter(lastEvent) {
        if (typeof lastEvent === 'string') { $id('adLastEvent').textContent = lastEvent; }
        // Your limits are in Settings, so they aren't repeated here. Ignore areas are never silent, though: say they're
        // on, and what is being ignored right now.
        var ia = live && live.ignoreAreas, on = !!(ia && ia.on && !(live && live.role === 'remote'));
        hide($id('adIgnoring'), !on);
        if (on) {
            var now = (ia.ignoring || []).map(function (x) { return x.id + ' (' + x.area + ')'; });
            $id('adIgnoring').textContent = 'Ignore areas on (' + ia.count + ')' + (now.length ? ': ignoring ' + now.join(', ') : '');
        }
    }

    function renderAll(data) {
        if (data) {
            status = data;
            clockOffset = data.serverTime - Date.now() / 1000;
            if (data.live) { live = data.live; }
        }
        if (remoteShown !== isRemote()) { applyRole(); return; }   // applyRole draws everything again
        renderBanner(); renderTest(); renderHeads(); renderSky(); renderFooter(data ? data.lastEvent : cfg.lastEvent); renderStats();
    }

    // Tonight's Predictive tracking count: only with it on, on a Player, in Detailed view. Otherwise Last event is
    // full width, as it always was.
    function renderStats() {
        var st = live && live.predictStats, show = !!st && view === 'detailed' && !isRemote();
        hide($id('adStatsCol'), !show);
        $id('adLastCol').className = show ? 'col-md-6 col-xl-8' : 'col-12';
        // Coverage near you: the button beside the flight data line, once there's something to show (a Player).
        var covHas = !isRemote() && live && live.coverage && live.coverage.length > 0,
            rxHas = !isRemote() && live && !!live.rxHealth, covAny = covHas || rxHas;
        root.querySelectorAll('[data-cov-open]').forEach(function (b) { hide(b, !covAny); });
        hide($id('adCovTable'), !covHas);
        if (covAny && $id('adCovDlg').classList.contains('show')) { renderCoverage(); renderRx(); }
        root.classList.toggle('airdefender-detailed', view === 'detailed' && !isRemote());
        if (!show) { return; }
        // The show night's date, from FPP's clock (it starts again at midnight).
        var d = /^(\d{4})-(\d{2})-(\d{2})$/.exec(st.night || '');
        $id('adStatsDate').textContent = d ? new Date(+d[1], d[2] - 1, +d[3]).toLocaleDateString(undefined,
            { weekday: 'short', month: 'short', day: 'numeric' }) : '';
        // Always all three lines, zeros too, so the box never changes size. The share is of the finished ones (one
        // still closed hasn't been confirmed or turned out a false alarm yet).
        var done = st.in + st.false;
        var rows = [
            ['Predicted', String(st.early)],
            ['Confirmed', st.in + (done ? ' (' + Math.round(100 * st.in / done) + '%)' : '')],
            ['False alarms', st.false + (st.false ? ' (' + st.falseSec + ' s)' : '')]
        ];
        var dl = $id('adStats');
        dl.textContent = '';
        rows.forEach(function (r) {
            var dt = document.createElement('dt'); dt.className = 'col-5 fw-normal text-body-secondary'; dt.textContent = r[0];
            var dd = document.createElement('dd'); dd.className = 'col-7 mb-1'; dd.textContent = r[1];
            dl.appendChild(dt); dl.appendChild(dd);
        });
    }

    /* ---------- server ---------- */
    // A reply that isn't JSON (a PHP warning printed in front of it, say) is an error, never treated as empty.
    function readJson(r) {
        return r.text().then(function (t) {
            var d;
            try { d = JSON.parse(t); } catch (e) { d = null; }
            if (!d || typeof d !== 'object') {
                var snippet = String(t || '').replace(/<[^>]*>/g, ' ').replace(/\s+/g, ' ').trim().slice(0, 120);
                throw new Error('Air Defender sent back something that isn’t data' + (r.ok ? '' : ' (HTTP ' + r.status + ')')
                    + (snippet ? ': ' + snippet : ''));
            }
            if (!r.ok) { throw new Error(d.error || ('HTTP ' + r.status)); }
            return d;
        });
    }
    // Each request is numbered; a slow reply that arrives after a newer one has been shown is not drawn,
    // so overlapping refreshes can never put older data back on screen.
    var callSeq = 0, shownSeq = 0, pollFailing = false;
    function call(method, body) {
        var opts = { method: method, credentials: 'same-origin', cache: 'no-store' };
        if (body) { opts.headers = { 'Content-Type': 'application/x-www-form-urlencoded' }; opts.body = body; }
        var seq = ++callSeq;
        return fetch(API + (view === 'detailed' ? '&view=detailed' : ''), opts).then(readJson).then(function (d) {
            if (seq > shownSeq) {
                shownSeq = seq;
                renderAll(d);
            }
            return d;
        });
    }
    // A failing refresh is said once (and stays up), so the page never quietly shows old data as if it were live.
    // The DeadZones banner first (dzPoll handles its own errors, so it never stops the main refresh).
    // While the page is hidden (a background tab, a locked phone) it doesn't refresh at all, and a refresh that fails
    // because the phone put the page to sleep isn't reported: it refreshes as soon as it's shown again (pageWake).
    function poll() {
        if (document.hidden) { return Promise.resolve(); }
        return dzPoll().then(function () { return call('GET'); }).then(function () {
            if (pollFailing) { pollFailing = false; toast('The dashboard is updating again.', true); }
        }).catch(function (e) {
            if (document.hidden) { return; }
            if (!pollFailing) {
                pollFailing = true;
                toast('The dashboard can’t update, so what it shows may be out of date. ' + e.message, false, true);
            }
        });
    }
    function schedule() {
        if (pollTimer) { clearInterval(pollTimer); }
        pollTimer = setInterval(poll, view === 'detailed' ? 2000 : 5000);
    }
    // Back on screen (tab shown, phone unlocked, page restored from the back button) or back online: refresh at
    // once instead of waiting for the next timed refresh.
    function pageWake() { if (!document.hidden) { poll(); } }
    document.addEventListener('visibilitychange', pageWake);
    window.addEventListener('online', pageWake);
    window.addEventListener('pageshow', function (e) { if (e.persisted) { pageWake(); } });

    /* ---------- view switch ---------- */
    // A Remote has no radar of its own (its Player's dashboard has it), so it gets one view: the banner, every head
    // with its channel, and the last event. Lite/Detailed come back if it's switched to Player.
    function isRemote() { return !!(live && live.role === 'remote'); }
    var savedView = 'lite', remoteShown = null;
    function applyRole() {
        var r = isRemote();
        if (r === remoteShown) { return; }
        remoteShown = r;
        hide($id('adViewSwitch'), r);
        $id('adHeadsCol').className = r ? 'col-12' : 'col-md-6 col-xl-4 order-xl-3';
        setView(r ? 'lite' : savedView, false);
    }
    function setView(v, save) {
        view = v === 'detailed' && !isRemote() ? 'detailed' : 'lite';
        if (save) { savedView = view; }
        root.querySelectorAll('[data-detail]').forEach(function (el) { hide(el, view !== 'detailed'); });
        root.querySelectorAll('[data-lite]').forEach(function (el) { hide(el, view === 'detailed'); });
        if (isRemote()) { hide($id('adHeadsList'), false); hide($id('adHeadsSummary'), true); }
        root.querySelectorAll('[data-view]').forEach(function (b) {
            var on = b.getAttribute('data-view') === view;
            b.classList.toggle('active', on);
            b.classList.toggle('text-body', !on);
            b.setAttribute('aria-pressed', on ? 'true' : 'false');
        });
        if (save) { try { localStorage.setItem('airdefenderView', view); } catch (e) {} }
        schedule();
        renderAll();
        if (save) { poll(); }
    }
    root.querySelectorAll('[data-view]').forEach(function (b) {
        b.addEventListener('click', function () { setView(b.getAttribute('data-view'), true); });
    });

    /* ---------- controls ---------- */
    function busy(btn, promise) {
        btn.disabled = true;
        return promise.then(function () { btn.disabled = false; }, function () { btn.disabled = false; });
    }
    root.querySelectorAll('[data-sec]').forEach(function (b) {
        b.addEventListener('click', function () { $id('adTestSeconds').value = b.getAttribute('data-sec'); markPresets(); });
    });
    $id('adTestSeconds').addEventListener('input', markPresets);
    $id('adTestStart').addEventListener('click', function () {
        var sec = parseInt($id('adTestSeconds').value, 10);
        if (!(sec >= status.minSec && sec <= status.maxSec)) {
            toast('Pick a test length between ' + status.minSec + ' and ' + status.maxSec + ' seconds.', false);
            return;
        }
        busy(this, call('POST', 'action=start&duration=' + encodeURIComponent(sec))
            .then(function () { toast('Test started: heads closing.'); setTimeout(poll, 1500); })   // the loop needs about a second to move the heads
            .catch(function (e) { toast('Could not start the test: ' + e.message, false); }));
    });
    $id('adBannerTestStop').addEventListener('click', function () { $id('adTestStop').click(); });
    // Emergency close: closing is instant; with the timer on, a picker then asks how long. Opening asks first.
    var emClosing = Promise.resolve();
    function emergencyClose(btn, minutes) {
        // Chained, so a time picked while the first close is still on its way can't arrive before it (and be undone).
        var p = emClosing.catch(function () {}).then(function () {
            return call('POST', 'action=emergency&on=1' + (minutes ? '&minutes=' + minutes : ''));
        });
        emClosing = p;
        busy(btn, p
            .then(function () {
                toast(minutes ? 'Heads stay closed for ' + minutes + ' min.' : 'Emergency close: heads closing.');
                setTimeout(poll, 1500);
            })
            .catch(function (e) {
                toast('Could not close the heads: ' + e.message, false);
                // The picker says "Heads closed.": not true, so take it down.
                if (!minutes && emDlg) { emDlg.hide(); }
            }));
    }
    var emDlg = null, emTick = null, emAuto = null, emAutoLeft = 0, emLastPoll = 0;
    // The picker: nothing picked for 30 s (or closed any way at all) leaves the heads closed until Open heads.
    var EM_AUTO_SEC = 30;
    function emAutoText() {
        $id('adEmergencyAuto').textContent = 'No pick in ' + emAutoLeft + ' s: closed until you open them.';
    }
    function emAutoStop() { if (emAuto) { clearInterval(emAuto); emAuto = null; } }
    function emAutoStart() {
        emAutoStop();
        emAutoLeft = EM_AUTO_SEC;
        emAutoText();
        emAuto = setInterval(function () {
            emAutoLeft--;
            if (emAutoLeft <= 0) { emAutoStop(); if (emDlg) { emDlg.hide(); } return; }
            emAutoText();
        }, 1000);
    }
    $id('adEmergencyDlg').addEventListener('hidden.bs.modal', emAutoStop);
    $id('adEmergencyFor').addEventListener('change', function () {
        hide($id('adEmergencyWarn'), this.value === '0');
        emAutoStart();   // any choice restarts the 30 s
    });
    $id('adEmergencyGo').addEventListener('click', function () {
        var m = parseInt($id('adEmergencyFor').value, 10) || 0;
        emAutoStop();
        if (emDlg) { emDlg.hide(); }
        if (m) { emergencyClose($id('adEmergency'), m); }   // already closed: this only adds the timer
    });
    $id('adEmergency').addEventListener('click', function () {
        var on = !(status && status.emergency);
        if (on) {
            emergencyClose(this, 0);   // close first, always
            // Then, on a Player with the timer turned on in Settings, ask how long (a Remote follows its Player).
            if (cfg.emergencyTimer && !isRemote() && window.bootstrap) {
                $id('adEmergencyFor').value = '0';
                hide($id('adEmergencyWarn'), true);
                emDlg = emDlg || new bootstrap.Modal($id('adEmergencyDlg'));
                emDlg.show();
                emAutoStart();
            }
            return;
        }
        if (!confirm('Open the moving heads again?\n\nThey go back to normal: the sequence, tests and aircraft checks.')) { return; }
        busy(this, call('POST', 'action=emergency&on=0&confirm=open')
            .then(function () { toast('Heads opened.'); setTimeout(poll, 1500); })
            .catch(function (e) { toast('Could not open the heads: ' + e.message, false); }));
    });
    // Keep closed: cancel the timer; the heads stay closed until Open heads.
    $id('adEmergencyKeep').addEventListener('click', function () {
        busy(this, call('POST', 'action=emergency&on=1&minutes=0')
            .then(function () { toast('Timer cancelled: heads stay closed until you press Open heads.'); setTimeout(poll, 800); })
            .catch(function (e) { toast('Could not cancel the timer: ' + e.message, false); }));
    });

    // Status, Test and Heads tabs; the last one used is remembered in this browser.
    function setTab(name, remember) {
        root.querySelectorAll('[data-tab]').forEach(function (b) {
            var on = b.getAttribute('data-tab') === name;
            b.classList.toggle('active', on); b.classList.toggle('text-body', !on); b.setAttribute('aria-pressed', on ? 'true' : 'false');
        });
        // Lite and Detailed only change the Status page: greyed out on Test (not hidden, so the buttons don't shift).
        $id('adViewSwitch').querySelectorAll('button').forEach(function (b) { b.disabled = name !== 'status'; });
        root.querySelectorAll('[data-pane]').forEach(function (p) { hide(p, p.getAttribute('data-pane') !== name); });
        if (remember) { try { localStorage.setItem('airdefenderTab', name); } catch (e) { /* not kept */ } }
        hdShown(name === 'heads');
    }

    /* ---------- Heads: live values always, working a head while On (scripts/airdefender_heads.php) ---------- */
    // Asked for every 1.5 s while the Heads tab shows and the page is in view; never otherwise.
    var hd = null, hdTimer = null, hdAskDlg = null, hdTabOn = false, hdSlide = null, hdTicked = [], hdOffAt = 0;
    // The count to turning itself off, every second between refreshes.
    function hdCount() { if (hdOffAt) { $id('adHdCount').textContent = hdLeft(hdOffAt - Date.now() / 1000); } }
    setInterval(function () { if (hdTabOn && hdOffAt && !document.hidden) { hdCount(); } }, 1000);
    function hdShown(on) {
        hdTabOn = on;
        if (on && !hdTimer) { hdFetch(); hdTimer = setInterval(hdFetch, 1500); }
        if (!on && hdTimer) { clearInterval(hdTimer); hdTimer = null; }
    }
    function hdFetch() {
        if (document.hidden || !hdTabOn) { return; }
        fetch(API + '&heads=1', { credentials: 'same-origin', cache: 'no-store' }).then(readJson).then(renderHd)
            .catch(function (e) { $id('adHdLiveNote').textContent = 'Could not read the heads: ' + e.message; });
    }
    function hdPost(body, btn) {
        var p = fetch(API, { method: 'POST', credentials: 'same-origin', cache: 'no-store',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' }, body: body }).then(readJson).then(function (d) {
            if (d.heads) { renderHd(d.heads); }
            hdNote(d.note || '');
            return d;
        });
        p.catch(function (e) { toast(e.message, false); });
        if (btn) { busy(btn, p); }
        return p;
    }
    function hdNote(t) { $id('adHdNote').textContent = t; hide($id('adHdNote'), !t); }
    function hdLeft(sec) { sec = Math.max(0, Math.round(sec)); return Math.floor(sec / 60) + ':' + ('0' + sec % 60).slice(-2); }
    function hdShutter(h) {
        var v = h.live ? h.live.shutter : -1;
        return v < 0 ? '\u2013' : (v === h.open ? 'open' : v === h.closed ? 'closed' : String(v)) + (v === h.open || v === h.closed ? ' (' + v + ')' : '');
    }
    var HD_WHO = { heads: 'Manual control', aiming: 'DeadZones aiming', airdefender: 'Air Defender (closed)', show: 'the show' };
    function renderHd(d) {
        hd = d;
        var now = Date.now() / 1000, idle = d.on ? now - (d.input + (now - d.now)) : 0;
        // The table: one row per head, filled with textContent (names come from Settings).
        var rows = $id('adHdRows');
        rows.textContent = '';
        if (!d.heads.length) {
            var tr0 = rows.insertRow(), td0 = tr0.insertCell();
            td0.colSpan = 6; td0.className = 'text-body-secondary';
            td0.textContent = 'No heads yet: add them in Settings, Moving heads.';
        }
        d.heads.forEach(function (h) {
            var tr = rows.insertRow(), L = h.live || {};
            var cells = ['MH' + h.id, hdShutter(h), L.dimmer >= 0 ? String(L.dimmer) : '\u2013', L.pan >= 0 ? String(L.pan) : '\u2013',
                L.tilt >= 0 ? String(L.tilt) : '\u2013', h.who === 'deadzones' ? 'DeadZones (' + h.dzWhy + ')' : HD_WHO[h.who] || h.who];
            cells.forEach(function (t, i) {
                var c = i === 0 ? document.createElement('th') : tr.insertCell();
                if (i === 0) { c.scope = 'row'; c.className = 'fw-normal'; tr.appendChild(c); }
                c.textContent = t;
                if (i > 0 && i < 5) { c.className = 'font-monospace'; }
            });
        });
        $id('adHdLiveNote').textContent = !d.compiled ? 'Restart FPPD to see live values' : !d.liveFresh ? 'No frames from fppd' : '';
        // Start / running (with its count to turning itself off) / why it can't start.
        var on = !!d.on, playing = !!d.playing;
        hide($id('adHdIdle'), on); hide($id('adHdRunning'), !on); hide($id('adHdCountWrap'), !on);
        hide($id('adHdWork'), !on);   // the heads and controls only once it's started, like Test
        $id('adHdStart').disabled = playing || d.aiming;
        $id('adHdWhyNot').textContent = playing ? 'Show playing' : d.aiming ? 'DeadZones aiming is on' : '';
        hdOffAt = on ? Date.now() / 1000 + (d.idleSec - idle) : 0;
        hdCount();
        hide($id('adHdPlaying'), !playing);
        // A tick box for each head, by Air Defender's head number (MH1 is head 1 in Settings), redrawn only when the
        // heads change; what's ticked stays ticked. "All" ticks or clears them all.
        var pick = $id('adHdPick'), ids = d.heads.map(function (x) { return x.id; }).join(',');
        if (pick.getAttribute('data-ids') !== ids) {
            pick.setAttribute('data-ids', ids);
            pick.textContent = '';
            var box = function (value, text) {
                var w = document.createElement('div'), c = document.createElement('input'), l = document.createElement('label');
                w.className = 'form-check form-check-inline mb-0';
                c.type = 'checkbox'; c.className = 'form-check-input'; c.id = 'adHdTick' + value; c.value = value;
                c.checked = value === 'all' ? false : hdTicked.indexOf(parseInt(value, 10)) >= 0;
                l.className = 'form-check-label'; l.htmlFor = c.id; l.textContent = text;
                w.appendChild(c); w.appendChild(l); pick.appendChild(w);
            };
            d.heads.forEach(function (x) { box(String(x.id), 'MH' + x.id); });
            if (d.heads.length > 1) { box('all', 'All'); }
            hdTicked = hdTicked.filter(function (id) { return d.heads.some(function (x) { return x.id === id; }); });
        }
        if ($id('adHdTickall')) {
            $id('adHdTickall').checked = d.heads.length > 0 && hdTicked.length === d.heads.length;
        }
        // The controls: a part shows if any ticked head has it; a button shows pressed if every ticked head holds it.
        var hs = hdHeads(), first = hs[0] || null;
        root.querySelectorAll('[data-hd-need]').forEach(function (el) {
            var k = el.getAttribute('data-hd-need');
            hide(el, !hs.some(function (x) { return x.has[k]; }));
        });
        hide($id('adHdNoLamp'), !hs.length || hs.some(function (x) { return x.has.lamp; }));
        hide($id('adHdTickHint'), hs.length > 0);
        $id('adHdControls').disabled = !on || playing || !hs.length;
        if (first) {
            // A slider being dragged is left alone; otherwise it shows the first ticked head: what's held, or what's live.
            ['pan', 'tilt'].forEach(function (k) {
                var sl = $id(k === 'pan' ? 'adHdPan' : 'adHdTilt');
                if (hdSlide === k) { return; }
                var fs = first.set || {}, v = fs[k] !== undefined ? fs[k] : (first.live && first.live[k] >= 0 ? first.live[k] : 128);
                sl.value = v; $id(sl.id + 'V').textContent = v;
            });
            root.querySelectorAll('[data-hd-set]').forEach(function (b) {
                var kv = b.getAttribute('data-hd-set').split('=');
                var held = kv[0] !== 'center' && hs.every(function (x) { var st = x.set || {}; return st[kv[0]] !== undefined && String(st[kv[0]]) === kv[1]; });
                b.classList.toggle('active', held); b.classList.toggle('text-body', !held);
                b.setAttribute('aria-pressed', held ? 'true' : 'false');
            });
            var lamps = hs.filter(function (x) { return x.has.lamp; });
            var sending = lamps.filter(function (x) { return x.lampHolding; }), hot = lamps.filter(function (x) { return x.lampWait > 0; });
            $id('adHdLampNote').textContent = sending.length ? 'Sending lamp ' + sending[0].lampHolding + '\u2026'
                : hot.length ? hot.map(function (x) { return 'MH' + x.id; }).join(', ') + ': Lamp on in '
                    + hdLeft(Math.max.apply(null, hot.map(function (x) { return x.lampWait; }))) + ' (cooling down)' : '';
            // While a lamp value is being held, both wait (a second press mustn't cut it short).
            $id('adHdLampOn').disabled = sending.length > 0 || (lamps.length > 0 && hot.length === lamps.length);
            $id('adHdLampOff').disabled = sending.length > 0;
        }
        hdLampFollow();
        // "Are you still there?" from 5 minutes without a press, counting down to Off.
        var ask = on && idle >= d.askSec;
        if (ask && window.bootstrap) {
            $id('adHdAskLeft').textContent = hdLeft(d.idleSec - idle);
            hdAskDlg = hdAskDlg || new bootstrap.Modal($id('adHdAskDlg'));
            if (!$id('adHdAskDlg').classList.contains('show')) { hdAskDlg.show(); }
        } else if (hdAskDlg && $id('adHdAskDlg').classList.contains('show')) {
            hdAskDlg.hide();
        }
    }
    // Lighting lamps / Turning lamps off: the box counts down the hold of the heads it was sent to, then closes.
    var hdLampDlg = null, hdLamp = null;   // { on, names, ids, total }
    function hdLampOpen(on, sent) {
        if (!sent || !window.bootstrap) { return; }
        var ids = sent.split(', ').map(function (n) { return parseInt(n.replace('MH', ''), 10); });
        var hs = hd ? hd.heads.filter(function (x) { return ids.indexOf(x.id) >= 0; }) : [];
        hdLamp = { on: on, names: sent, ids: ids, total: Math.max.apply(null, hs.map(function (x) { return x.lampHold || 15; }).concat([1])) };
        $id('adHdLampTitle').textContent = on ? 'Lighting lamps' : 'Turning lamps off';
        $id('adHdLampWhat').textContent = (on ? 'Lamp on' : 'Lamp off') + ' to ' + sent + '. Hold on while it\u2019s sent.';
        $id('adHdLampTip').textContent = on ? 'Then give the lamp a minute or two to reach full brightness.'
            : 'Lamp on waits a few minutes after this: a hot lamp can\u2019t strike again.';
        hdLampDlg = hdLampDlg || new bootstrap.Modal($id('adHdLampDlg'));
        hdLampDlg.show();
        hdLampTick(hdLamp.total);
    }
    function hdLampTick(left) {
        var pct = Math.round(100 * (1 - left / hdLamp.total));
        $id('adHdLampBar').style.width = Math.max(3, pct) + '%';
        $id('adHdLampBar').textContent = left > 0 ? left + ' s' : '';
    }
    // From each refresh: how long the slowest of those heads has left; done, the box closes and says so.
    function hdLampFollow() {
        if (!hdLamp || !hd) { return; }
        var hs = hd.heads.filter(function (x) { return hdLamp.ids.indexOf(x.id) >= 0; });
        var left = Math.max.apply(null, hs.map(function (x) { return x.lampLeft || 0; }).concat([0]));
        if (left > 0) { hdLampTick(left); return; }
        toast((hdLamp.on ? 'Lamp on' : 'Lamp off') + ' sent to ' + hdLamp.names + '.');
        hdLamp = null;
        if (hdLampDlg) { hdLampDlg.hide(); }
    }
    // The ticked heads, in head order.
    function hdHeads() { return hd ? hd.heads.filter(function (x) { return hdTicked.indexOf(x.id) >= 0; }) : []; }
    function hdIds() { return hdHeads().map(function (x) { return x.id; }).join(','); }
    function hdNames() { return hdHeads().map(function (x) { return 'MH' + x.id; }).join(', '); }
    $id('adHdPick').addEventListener('change', function (e) {
        var c = e.target;
        if (c.value === 'all') {
            hdTicked = c.checked && hd ? hd.heads.map(function (x) { return x.id; }) : [];
            this.querySelectorAll('input').forEach(function (i) { i.checked = c.checked; });
        } else {
            var id = parseInt(c.value, 10);
            hdTicked = hdTicked.filter(function (x) { return x !== id; });
            if (c.checked) { hdTicked.push(id); }
        }
        hdNote('');
        if (hd) { renderHd(hd); }
    });
    $id('adHdStart').addEventListener('click', function () {
        hdPost('action=heads_on', this).then(function () { toast('Manual control on.'); setTimeout(poll, 300); });
    });
    // Stop, on the Heads tab and in the banner: asks first.
    root.querySelectorAll('[data-hd-stop]').forEach(function (b) {
        b.addEventListener('click', function () {
            if (!confirm('Stop manual control?\n\nEvery head goes back to the show, and lamps turned on with it are turned off.')) { return; }
            hdPost('action=heads_off', b).then(function () { toast('Manual control off: heads back to the show.'); setTimeout(poll, 300); });
        });
    });
    root.querySelectorAll('[data-hd-set]').forEach(function (b) {
        b.addEventListener('click', function () {
            if (hdIds()) { hdPost('action=heads_set&heads=' + hdIds() + '&' + b.getAttribute('data-hd-set'), b); }
        });
    });
    ['adHdPan', 'adHdTilt'].forEach(function (id) {
        var s = $id(id), k = id === 'adHdPan' ? 'pan' : 'tilt';
        s.addEventListener('input', function () { hdSlide = k; $id(id + 'V').textContent = s.value; });
        s.addEventListener('change', function () {
            hdSlide = null;
            if (hdIds()) { hdPost('action=heads_set&heads=' + hdIds() + '&' + k + '=' + s.value); }
        });
    });
    $id('adHdLampOn').addEventListener('click', function () {
        if (hdIds()) { hdPost('action=heads_lamp&heads=' + hdIds() + '&on=1', this).then(function (d) { hdLampOpen(true, d.sent); }); }
    });
    $id('adHdLampOff').addEventListener('click', function () {
        if (hdIds() && confirm('Turn off the lamp' + (hdHeads().length > 1 ? 's' : '') + ' on ' + hdNames() + '?\n\nA hot lamp can\u2019t strike again for a few minutes.')) {
            hdPost('action=heads_lamp&heads=' + hdIds() + '&on=0', this).then(function (d) { hdLampOpen(false, d.sent); });
        }
    });
    $id('adHdAskKeep').addEventListener('click', function () {
        hdPost('action=heads_keep', this).then(function () { if (hdAskDlg) { hdAskDlg.hide(); } });
    });
    $id('adHdAskOff').addEventListener('click', function () {
        if (hdAskDlg) { hdAskDlg.hide(); }
        hdPost('action=heads_off', this).then(function () { toast('Manual control off: heads back to the show.'); setTimeout(poll, 300); });
    });
    document.addEventListener('visibilitychange', function () { if (!document.hidden && hdTabOn) { hdFetch(); } });
    // The "?" help: FPP's tooltip, shown on hover and on a tap or keyboard focus (never hover only).
    if (window.bootstrap && bootstrap.Tooltip) {
        root.querySelectorAll('.ad-q').forEach(function (q) {
            new bootstrap.Tooltip(q, { title: q.getAttribute('data-ad-tip'), trigger: 'hover focus', placement: 'auto' });
            q.addEventListener('click', function () { q.focus(); });   // Safari doesn't focus a tapped button by itself
        });
    }
    root.querySelectorAll('[data-tab]').forEach(function (b) {
        b.addEventListener('click', function () { setTab(b.getAttribute('data-tab'), true); });
    });
    try {
        var savedTab = localStorage.getItem('airdefenderTab');
        if (savedTab === 'test' || savedTab === 'heads') { setTab(savedTab, false); }
    } catch (e) { /* default tab */ }

    $id('adTestStop').addEventListener('click', function () {
        busy(this, call('POST', 'action=stop')
            .then(function () { toast('Test stopped.'); setTimeout(poll, 1500); })
            .catch(function (e) { toast('Could not stop the test: ' + e.message, false); }));
    });
    $id('adOverrideStart').addEventListener('click', function () {
        busy(this, call('POST', 'action=override&minutes=' + encodeURIComponent($id('adOverrideMin').value))
            .then(function () { toast('Manual tracking started.'); setTimeout(poll, 2500); })   // the loop checks within a couple of seconds
            .catch(function (e) { toast('Could not start manual tracking: ' + e.message, false); }));
    });
    root.querySelectorAll('[data-override-end]').forEach(function (b) {
        b.addEventListener('click', function () {
            busy(this, call('POST', 'action=override_off')
                .then(function () { toast('Manual tracking stopped.'); setTimeout(poll, 2500); })
                .catch(function (e) { toast('Could not stop manual tracking: ' + e.message, false); }));
        });
    });
    $id('adClearLog').addEventListener('click', function () {
        if (!window.confirm('Delete the Air Defender log? This cannot be undone.')) { return; }
        busy(this, call('POST', 'action=clear_log&expect=' + encodeURIComponent(LOG_NAME))
            .then(function () { toast('Log cleared.'); })
            .catch(function (e) { toast('Could not clear the log: ' + e.message, false); }));
    });

    /* ---------- View log ---------- */
    var logRange = 'today', logWhat = 'events';
    function loadLog() {
        var list = $id('adLogList');
        $id('adLogSummary').textContent = 'Loading…';
        list.textContent = '';
        fetch(API + '&log=' + logRange + '&what=' + logWhat, { credentials: 'same-origin', cache: 'no-store' })
            .then(readJson)
            .then(function (d) {
                var lines = d.lines || [];
                var when = { today: 'today', yesterday: 'yesterday', week: 'in the last 7 days' }[d.range] || '';
                $id('adLogSummary').textContent = !lines.length
                    ? (logWhat === 'events' ? 'Nothing happened ' + when + '.' : 'Nothing logged ' + when + '.')
                    : (d.closedCount ? 'Heads closed ' + d.closedCount + (d.closedCount === 1 ? ' time ' : ' times ') + when + '.'
                                     : 'Heads not closed for aircraft ' + when + '.')
                      + ' Newest first.' + (d.truncated ? ' Showing the newest ' + lines.length + ' lines.' : '');
                var lastDay = '';
                lines.forEach(function (l) {
                    var t = new Date(l.time * 1000);
                    var day = t.toLocaleDateString([], { weekday: 'short', month: 'short', day: 'numeric' });
                    if (d.range === 'week' && day !== lastDay) {
                        var hr = document.createElement('tr'), th = document.createElement('th');
                        th.colSpan = 2; th.className = 'table-active'; th.textContent = day;
                        hr.appendChild(th); list.appendChild(hr);
                        lastDay = day;
                    }
                    var row = document.createElement('tr');
                    var tm = document.createElement('td'); tm.className = 'text-nowrap font-monospace text-body-secondary';
                    tm.textContent = t.toLocaleTimeString([], { hour: 'numeric', minute: '2-digit', second: '2-digit' });
                    var tx = document.createElement('td'); tx.className = 'text-break'
                        + (/^SAFETY ON/.test(l.text) ? ' text-warning-emphasis' : /^SAFETY OFF/.test(l.text) ? ' text-success-emphasis' : /^Test /.test(l.text) ? ' text-primary-emphasis' : '');
                    tx.textContent = l.text;
                    row.appendChild(tm); row.appendChild(tx); list.appendChild(row);
                });
            })
            .catch(function (e) { $id('adLogSummary').textContent = 'Could not read the log: ' + e.message; });
    }
    function logButtons(attr, value) {
        $id('adLogDlg').querySelectorAll('[' + attr + ']').forEach(function (b) {
            var on = b.getAttribute(attr) === value;
            b.classList.toggle('active', on);
            b.classList.toggle('text-body', !on);
        });
    }
    $id('adViewLog').addEventListener('click', function () {
        bootstrap.Modal.getOrCreateInstance($id('adLogDlg')).show();
        loadLog();
    });
    $id('adLogDlg').querySelectorAll('[data-range]').forEach(function (b) {
        b.addEventListener('click', function () { logRange = b.getAttribute('data-range'); logButtons('data-range', logRange); loadLog(); });
    });
    $id('adLogDlg').querySelectorAll('[data-what]').forEach(function (b) {
        b.addEventListener('click', function () { logWhat = b.getAttribute('data-what'); logButtons('data-what', logWhat); loadLog(); });
    });

    // A modal belongs at the top of the page, so nothing around the plugin's content clips it.
    document.body.appendChild($id('adLogDlg'));

    var saved = 'lite';
    try { saved = localStorage.getItem('airdefenderView') || 'lite'; } catch (e) {}
    savedView = saved;
    markPresets();
    applyRole();
    dzPoll().then(renderHeads);   // DeadZones' half of the banner straight away, not at the first refresh
})();
</script>
