<h2>Air Defender Dashboard</h2>

<p>Air Defender watches for low aircraft near your show using live ADS-B flight data, and closes your
moving heads' shutters while one is close. This page shows what it is doing right now and updates by
itself every couple of seconds.</p>

<div class="alert alert-warning"><b>Disclaimer:</b> Air Defender is an added safety aid only. It relies on aircraft broadcasting their position (ADS-B), which not all aircraft do (including many small planes, helicopters and drones), and the data is always a few seconds behind. It does not replace your own judgment or responsibility for your show.</div>

<h3>Lite and Detailed</h3>
<p>The switch at the top picks how much the dashboard shows. Your choice is remembered in this browser.</p>
<ul>
    <li><b>Lite</b> (default): the status banner, a one-line summary of the heads, and the last event.
        Refreshes every 5 seconds.</li>
    <li><b>Detailed</b>: adds the <b>Sky</b> radar, the <b>Aircraft</b> card and every head with its channel. Refreshes every 2 seconds.</li>
</ul>
<p>On a <b>Remote</b> there is no Lite or Detailed: it shows the banner, every head with its channel, and the last
event. The radar and aircraft are on the Player's dashboard.</p>
<p>Either way, the dashboard only asks FPP for anything while it is open; the detection loop does the same work
whether you look or not.</p>

<h3>Status banner</h3>
<ul>
    <li><b>All clear</b> (green): no aircraft inside your limits; the show controls the shutters.</li>
    <li><b>Safety active</b> (yellow): the shutters are held closed, with the reason and when it started.</li>
    <li><b>Test running</b> (blue): a test is closing the heads, with the time left.</li>
    <li><b>Can't check the sky</b> (red): the flight-data service is not answering. See the reason, and the
        <b>Close heads if the feed is down</b> setting. The Sky card says when it last answered.</li>
    <li><b>Standby</b> (grey): no show is on, so Air Defender is not checking (see <b>Check for aircraft during</b>
        in Settings). It shows the next scheduled show; checks start 2 minutes before it.</li>
    <li><b>Disabled</b> (grey): Air Defender is switched off in Settings.</li>
    <li><b>EMERGENCY CLOSE</b> (red): someone pressed <b>Emergency close</b> (on the right of the banner) or ran the Air Defender:
        Emergency Close command. Every head is closed and stays closed, through restarts too, until <b>Open heads</b>
        is pressed. It overrides everything, even Air Defender being switched off. With <b>Emergency close timer</b> on
        (Settings, General), it can be for 1 to 10 minutes instead: the banner counts down ("back to normal in 2:41"),
        with <b>Keep closed</b> to cancel the timer.</li>
    <li><b>Not running</b> (red): the detection loop has stopped (or has not reported in for 2 minutes). Restart FPPD
        (or reboot). A slow flight-data service does not cause this: it shows as a feed problem.</li>
</ul>
<p><b>With DeadZones on</b>, the banner splits: Air Defender on the left, as above, and DeadZones on the right, in calm
colours so yellow always means aircraft. It says <b>DeadZones closing</b> and which head and zone while it holds a shutter
closed, keeps the last one up for 10 seconds (sweeps are quick), and counts the closes since FPP started. It turns red
only if DeadZones itself isn't working. With DeadZones off, the banner is Air Defender's alone.</p>
<p>The line at the top shows the version, whether this FPP is the Player or a Remote, and which <b>Check for aircraft
during</b> choice is in use.</p>
<p><b>Manual tracking</b> (Player, on the <b>Test</b> tab): Air Defender turns itself on for your shows; manual tracking
checks for aircraft at other times, for 30 minutes to 4 hours, for example while testing a sequence, then stops by itself.
While it runs the banner says <b>Manual tracking active</b> with the time left and a <b>Stop</b> button.
(The FPP command for it is still called Air Defender: Check Now, so playlists that use it keep working.)</p>

<h3>Sky (Detailed)</h3>
<p>The radar is round unless <b>Radar shape</b> (Settings, General) is set to <b>Fill the card</b>: then it uses the whole
card, the rings and sweep carry on out to the corners, the compass letters sit inside the edges, and an aircraft past the
edge sits on it in its direction. The card stays the same size either way. To fill the corners with real traffic, the
online services are asked for aircraft out to 2.5 times your limit instead of just past it; closing the heads still
only looks at your limits.</p>
<p>Your show is the dot in the middle, north is up unless you turn the radar, and the dashed yellow ring is your
distance limit (brighter and bolder while an aircraft is inside it). The rings inside it are marked in nautical miles (for a 5 NM limit: 1, 2, 3, 4 and 5), and the compass letters and bearing ticks sit round the outside. Yellow marks are aircraft inside your limits (close enough and low enough); grey marks are aircraft
that are too high or too far. Grey ones light up as the sweep passes them and dim until it comes round again; yellow
ones always stay bright. Aircraft parked in an <b>Ignore area</b> are shown faded. With <b>Aircraft tracks</b> ticked (Settings, General), an aircraft that holds the heads closed
leaves an orange <b>track</b>: a dashed line showing the last 5 minutes, up to where it is now. Only the aircraft holding the heads
closed has a track: if another takes over, the old track clears and the new one starts. It clears at the all clear. An aircraft that reports its heading is a small arrow pointing the way it is flying: solid for a plane, inside a ring
for a helicopter, and hollow for a drone, balloon, glider or anything else. One that doesn't report a heading is a dot. Hover over a mark for its callsign, distance, height (above your show once
<b>Show elevation</b> is set in Settings) and heading. Tap an aircraft for its details in the <b>Aircraft</b> card. Aircraft on the ground are not shown, unless <b>Count aircraft on the ground</b> is ticked (Limits): then they show,
at 0 ft, as on the ground.
With <b>Predictive tracking</b> on (its own settings tab), an aircraft heading in has a dashed line to a small ring
where it would cross your limit: dim while it's only watched, brighter once it's closing the heads early, and a
<b>Predictive tracking</b> box under Moving heads, dated with the show night, counts Predicted, Confirmed and False alarms;
Last event then takes the two boxes beside it. The sweep turns once per <b>Check every</b> (10 seconds unless
changed), passing the top as each check comes in; a check quicker than 4 seconds turns it once every few checks instead. It only turns while Air Defender is checking; in standby, or when it is disabled or not running, the radar
stops and fades.</p>
<p><b>Turning the radar:</b> press the small lock beside the Sky title to unlock it (the ring turns blue and dashed),
then drag the radar round or use the arrow buttons, so the top matches the way you face your display. <b>North up</b>
puts it back. Press the lock again to save it; it stays locked so it can't be moved by accident.
On a Remote, the Sky card says it follows its Player instead.</p>

<h3>Aircraft (Detailed)</h3>
<p>The Aircraft card's header says how many aircraft the radar shows and how many are inside your limits (hover for the limits).</p>
<p>Tap an aircraft on the radar for everything the flight data says about it: type and name, callsign, registration and
owner, distance, height, climb or descent, speed, heading, and links to follow it on a live map or FlightAware. Tap it
again, tap empty radar, or press &times; to clear it. With nothing picked, the card names the nearest aircraft.</p>
<p>While an aircraft holds the heads closed, the card shows <b>that</b> aircraft by itself, marked <b>Holding the heads
closed</b>, and taps on other aircraft wait until the all clear, so it's always clear why the heads are shut.</p>

<h3>Moving heads</h3>
<p>Each enabled head, its FPP channel, and whether Air Defender is holding its shutter <b>Closed</b> or the
<b>Show</b> controls it. With DeadZones on, a head whose beam points into one of its zones shows <b>DeadZone</b> and the
zone's name while its shutter is held closed for that. A head with a problem (for example a model that was renamed) says so in red; in Lite
the summary line counts them.</p>

<h3>When Safety Mode turns on</h3>
<ul>
    <li>An aircraft is inside the distance and below the altitude (aircraft on the ground are ignored).</li>
    <li>For the <b>Hold after it leaves</b> time (30 seconds unless changed) after it leaves, so a plane on the
        edge of the area does not flash the lights.</li>
    <li>If an aircraft drops out of the flight data while it's inside your limits: until it would be outside on its
        last speed, heading and climb (at most 3 minutes), then the hold. One that was coming down (most likely landing):
        until it would be on the ground, plus 20 seconds. A low one in a coverage gap can vanish for
        a minute while it's still overhead.</li>
    <li>If the flight-data service stops answering while an aircraft was near, until it answers again. With
        <b>Close heads if the feed is down</b> on, whenever it stops answering.</li>
    <li>On a Remote: whenever its Player is in Safety Mode, and whenever it cannot reach the Player for
        5 seconds.</li>
</ul>
<p>When Safety Mode turns off, the shutters go back to whatever the sequence is doing; they are not forced
open.</p>

<h3>Test Mode</h3>
<p>Tests have their own <b>Test</b> tab at the top of the dashboard, beside <b>Status</b>. Pick a length (5 seconds to 30 minutes) and press <b>Start Test</b> to close the shutters for that long,
so you can go outside and watch the heads go dark and come back. The countdown keeps going if you refresh or
open the page somewhere else, and <b>Stop Test</b> ends it early. A test started on the Player also closes
the heads on every Remote. You can also start and stop a test from a playlist, schedule or command preset
with the <b>Air Defender: Start Test</b> and <b>Air Defender: Stop Test</b> commands.</p>

<h3>Receiver health</h3>
<p>Only with your own ADS-B receiver. Like a trip computer, Air Defender learns what's normal for your receiver (its
background noise, and its messages for each hour of the day) and tells you when it's off. Open it with the signal
button beside the flight data line.</p>
<ul>
    <li><b>Drowned out</b>: noise well above its usual. Something nearby is giving off radio interference: the lamps
        of moving heads are a common one. Your receiver still hears close planes, but misses ones further out. With
        <b>Use a backup service</b> ticked, that service fills in the planes your receiver can't hear until it
        clears.</li>
    <li><b>Weak</b>: far fewer messages than usual for this time of day. Check the antenna cable and dongle.</li>
</ul>
<p>It learns for about 30 minutes before it judges, and takes a few days to learn each hour's usual messages. Press
<b>Reset</b> after changing the antenna or dongle. FPP shows a warning while it's drowned out or weak (FPPMon passes
it on); untick it on the Warnings tab if you don't want it.</p>

<h3>Coverage near you</h3>
<p>The flight data line shows how well the source in use has heard planes near you (Coverage: Good, Fair or
Limited). The <i class="fas fa-signal"></i> button beside it opens every source used in the last 7 days, the one in use
marked <b>now</b>. Each is judged only on what it
reported, and only on planes inside your limits (the area Air Defender watches, at or below your altitude limit):
high jets passing over don't count. Change a limit and it starts over.</p>
<p>Each plane inside your limits counts once a day, and is one of:</p>
<ul>
    <li><b>Clean</b>: seen coming in, tracked the whole way.</li>
    <li><b>Late</b>: first seen already well inside your area, 1,500 ft or more above the show (or half your altitude
        limit, if that's lower), and not taking off. Planes have to send ADS-B while taxiing, and even fast jets climb
        only a few hundred feet in the first seconds, so a receiver near the airport hears a takeoff from the ground.
        A plane first heard that high came in unheard.</li>
    <li><b>Lost</b>: dropped out for longer than a check and a half (10 seconds at least) while inside. Not counted
        when it was last seen near the edge or the altitude limit (leaving), under 500 ft, or coming down under
        1,500 ft (landing).</li>
</ul>
<p>Each day gets a score: late counts in full, lost by half (a lost plane is held anyway). The grade is the middle
day of the week, so one bad day can't sink it: <b>Good</b> 90 and up, <b>Fair</b> 70 to 89, <b>Limited</b> under
70. Only the grade and the week's counts show (for example <i>38 planes · 1 late · 2 lost</i>). It needs 10 planes
first; until then it says <i>Not enough planes yet</i>. <b>Limited</b> means a plane near you may be missed: your own
ADS-B receiver is the fix. Kept in a small file, written at most once an hour.</p>

<h3>Heads</h3>
<p>The <b>Heads</b> tab, beside <b>Test</b>, shows every head live: the shutter, dimmer, pan and tilt values FPP is
sending it right now, and who's holding it (the show, Air Defender, DeadZones or Manual control). It keeps updating during a
show, so you can tell a head that's being sent "open" but stays dark (the head's fault) from one that's being sent
"closed".</p>
<p>Press <b>Start manual control</b> to work heads by hand while nothing is playing. Tick the heads to work (MH1 is head 1 in Settings, so long names don't get in the way); every button then works all the ticked heads: open or close the shutter, set the dimmer, move them
(or <b>Centre</b> it), and, for heads with lamp settings (Settings, Moving heads, Lamp), <b>Lamp on</b> and
<b>Lamp off</b>. Every press is logged.</p>
<ul>
    <li><b>Stop</b> (on the Heads tab, or beside the banner&rsquo;s <b>Manual control on</b> label on every tab) asks first, then gives every head back to the show and turns off any lamp turned on here.</li>
    <li>After 5 minutes without a press it asks <b>Are you still there?</b>; after 10 it stops by itself (the countdown shows when).</li>
    <li>A show starting stops it too, but leaves the lamps on (the show may need them). While a show plays, the
        controls are greyed out.</li>
    <li>The shutter stays closed while Air Defender is holding the heads (an aircraft, a test, Emergency close), and
        while the head points into one of its DeadZones or past its tilt limit.</li>
    <li>After <b>Lamp off</b>, <b>Lamp on</b> waits a few minutes (Settings): a hot discharge lamp can't strike again.</li>
</ul>
<p>The live values come from Air Defender's compiled part in fppd (the one DeadZones uses), so they need FPPD running
with it loaded.</p>

<h3>Last Event</h3>
<p>The most recent time Safety Mode turned on or off, or a test started or ended, in this FPP's time zone. Other
notes (a head re-patched, the flight-data service coming back, and so on) are only in the full log,
<code>plugin-AirDefender.log</code>, under <b>Content Setup &rarr; File Manager &rarr; Logs</b>.</p>
<p>The log lists aircraft that passed near your show. It is kept until you press <b>Clear log</b>, which
deletes it.</p>
<p><b>View log</b> opens the log over the dashboard: <b>Safety &amp; tests</b> lists when the heads were closed and
opened, and tests, with how many times the heads closed; <b>Everything</b> shows every line. Pick <b>Today</b>,
<b>Yesterday</b> (handy when a show runs past midnight) or the <b>Last 7 days</b>. Newest first. It only
reads the log when you open it.</p>
