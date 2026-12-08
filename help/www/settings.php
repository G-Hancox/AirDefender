<h2>Air Defender Settings</h2>

<p>The page has eight tabs, in the order you would set things up. Like FPP's own settings, each setting saves as soon
as you change it (a note pops up to say so) and takes effect within a second; FPP does not need a restart. The
<b>?</b> beside a setting explains it.</p>

<h3>General</h3>
<ul>
    <li><b>Enable Air Defender</b>: turns aircraft checking on or off. It is off on a new install until you switch it
        on. A test from the dashboard still works while it is off. DeadZones has its own switch (DeadZones tab) and runs
        with this on or off, so you can use either one alone.</li>
    <li><b>Role</b>: on a new install this follows FPP's own Player Mode, and the note under it says whether it still
        matches; change it if your setup needs something else. <b>Player</b> checks for aircraft and closes its own heads.
        Use it on a single FPP, and on the FPP that runs the show; it also covers heads it sends to over DDP or E1.31,
        such as a Falcon controller. <b>Remote</b> is for an FPP in Remote mode, which plays its own copy of the sequence
        on its own outputs: once a second it asks the Player's Air Defender for its status, and closes its own heads
        whenever the Player is in safety mode (including the Player's tests). If it cannot reach the Player for 5
        seconds, it closes its heads until the Player is back. Install Air Defender on every Remote with heads. The
        Player needs no setting for this, and FPP's MultiSync packets are not involved.</li>
    <li><b>Player FPP address</b> (Remote only): leave blank to find the Player automatically from FPP's MultiSync
        list. Enter its IP address or hostname if there is more than one Player FPP on the network.</li>
    <li><b>Player's UI password</b> (Remote only): needed only if the Player has an FPP UI password. It is kept in
        its own file in FPP's plugindata folder that only the fpp user can read, and never shown. Type it and press
        <b>Save password</b>; <b>Remove</b> clears the saved one.</li>
    <li><b>Emergency close timer</b> (Player only, off by default): off, Emergency close keeps the heads closed until
        you press <b>Open heads</b>. On, Emergency close still closes the heads at once, then asks how long:
        <b>Until I open them</b> (the default) or 1 to 10 minutes. If nothing is picked in 30 seconds, or the box is
        closed, they stay closed until you open them. After the time is up, the heads go back to normal and open unless Air Defender sees an
        aircraft. While a timer runs, the banner counts down, with <b>Open heads</b> and <b>Keep closed</b> (cancels
        the timer). The end time survives a reboot; if it passed while the FPP was off, the heads go back to normal
        when Air Defender starts. The log records the start, a change and the end.</li>
</ul>
<p>On a Remote, General, Moving heads, Warnings and DeadZones are shown: the rest is set on the Player.</p>

<h3>Where &amp; when</h3>
<ul>
    <li><b>Check for aircraft during</b>: <b>All scheduled shows</b> (the default) checks during every scheduled show, starting 2
        minutes before each one. <b>Only selected playlists</b> checks only while a playlist selected in the list beside it
        plays, scheduled or started by hand, and from 2 minutes before a scheduled one; with nothing ticked, it works like
        <b>All scheduled shows</b>. Outside those times the dashboard shows <b>Standby</b>, nothing is sent to the flight-data
        service, and the shutters are left to the show. It keeps checking for 10 seconds after a show seems to stop, so a
        song change (a Remote Falcon request going on, say) never lets the heads go. To test a sequence at another time, use <b>Manual tracking</b> on the Test tab of the
        dashboard (or the Air Defender: Check Now command): it tracks for the time you pick, then stops by itself.</li>
    <li><b>Playlists to check during</b> (shown with Only selected playlists; your ticks are kept while it is
        hidden): tick the playlists that use your moving heads, so the rest (a late-night static show, say) leave Air
        Defender on Standby. A sequence started on its own is not part of a playlist, so it is not checked unless
        <b>Also check whenever FPP is playing</b> is ticked. A selected playlist FPP no longer has is marked "not in FPP" until you untick it. If you use
        Remote Falcon, tick its playlist too: viewer requests play from it. (During a selected scheduled show Air Defender
        keeps checking through requests anyway, since they play inside that show's schedule slot.)</li>
    <li><b>Also check whenever FPP is playing</b> (off by default): also checks while anything plays that the choice
        above leaves out, such as a single sequence or a playlist started by hand. Checking starts as soon as FPP starts
        playing, so there is no 2-minute head start: the heads stay closed for the few seconds until the first check
        answers, then open if the sky is clear. The log notes this hold, but it doesn't count as a time the heads
        closed for an aircraft.</li>
    <li><b>Use FPP's location</b>: uses the latitude and longitude in FPP's own settings, shown below it. Turn it
        off to enter a different <b>Latitude</b> and <b>Longitude</b>. <b>Check it on a map</b> opens the spot in OpenStreetMap: always check that the pin is on
        your show, not just your town. FPP's location is often rough and can be miles off, and every distance (and the
        show elevation) is measured from this point. To enter your own, right-click your yard in Google Maps and click
        the numbers at the top of the menu to copy them.</li>
    <li><b>Show elevation</b>: your ground's height above sea level, in feet. Aircraft report their height above sea
        level, so Air Defender subtracts this to make the altitude limit count from your show. <b>Look it up</b> fills
        it in for the location above (FPP's or the one you entered), from Open-Meteo's elevation data (Copernicus DEM);
        that sends the location to api.open-meteo.com once, only when you press it. You can also type it in from a map
        or your phone. Left at 0, heights are measured above sea level, as before.</li>
</ul>

<h3>Flight data</h3>
<ul>
    <li><b>Service</b>: <b>adsb.fi</b> (the default) and <b>adsb.lol</b> are free community services (<b>airplanes.live</b> too, but it only answers people who feed it a receiver) for personal,
        non-commercial use, and are sent your show's location, rounded to about 1 km (with the search radius widened
        by 1 NM to make up for it; Air Defender works out distances from your exact location itself). <b>Your receiver on your network</b> reads your own ADS-B
        receiver (a Pi running ADSB.im, PiAware, or readsb/dump1090 with tar1090): enter its IP address or name in
        <b>Receiver address</b> (with <code>:port</code> if needed), and Test connection finds where it publishes its
        aircraft list. Only home-network addresses are accepted, and it is never sent your location. Data more than 2
        minutes old counts as the receiver not answering. <b>Receiver on this FPP</b> reads one installed on the FPP
        itself (not recommended: it takes CPU from the show). The README explains what a receiver needs.</li>
    <li><b>Use a backup service</b>: off until you turn it on, because it means the backup service is also sent
        your show's location while it is used. When on, if your chosen service does not answer, Air Defender asks the
        backup in the same check: adsb.fi and adsb.lol back each other up, and airplanes.live and your own receiver fall
        back on adsb.fi, then adsb.lol. A service that refuses (HTTP 403) isn't asked again for 30 minutes. If none answers and your chosen one timed out, it is asked once more.
        Your chosen service is always asked first (a quick miss is asked again at once); a backup is used for one
        check at a time (no answer in 4 seconds counts as a miss), and once it has missed 3 of its last 5 checks it stays on the backup, asking your chosen one every
        20 seconds and going back once it answers twice in a row. With it off, your own
        receiver never sends anything to an online service.</li>
    <li><b>Check every</b>: how often, in seconds, to ask for new flight data. <b>Your receiver</b> (on your network or
        on this FPP): 1 to 15; it updates every second and has no limit on asking, so 1 to 3 seconds is fine (2 to 3 on an
        older Pi running a big show). <b>An online service</b>: 5 to 15 (anything lower is asked every 5 seconds); every 10
        seconds is about 1,800 requests in a 5-hour show night, which matters because free services limit how many they
        answer. While a backup service stands in, it's asked every 10 seconds (or slower, if set). Never slower than 15,
        so a fast aircraft can't get too close between looks.</li>
    <li><b>Test connection</b>: asks the service once, right away, using the location and limits saved here, and shows how many aircraft it sees, the nearest one, how many are inside your limits, or the exact
        error.</li>
    <li><b>Close heads if the feed is down</b>: off (the default), if the service stops answering, heads stay as they are
        unless an aircraft was near when it stopped. On, heads close once nothing has answered for 15 seconds (so one
        missed check doesn't flash them), until it answers again: stricter, but an internet outage keeps them closed.</li>
</ul>

<h3>Moving heads</h3>
<p>One row per head (up to 8). <b>Add head</b> adds a row; the bin button removes one (after asking). <b>Reorder</b> unlocks the list: drag each head by its grip (mouse or finger), then press <b>Done reordering</b> to lock the new order. Each head takes its DeadZones values and zones with it.</p>
<p><b>Import models from xLights</b>: pick your xLights show folder (in xLights, <b>File &rarr; Show Folder</b> shows where it is). Your browser may ask to "upload" it, but nothing leaves your computer: the page only reads <b>xlights_rgbeffects.xml</b> and <b>xlights_networks.xml</b> from it. If it can't find them, it offers to pick the folder again or pick the two files yourself (on a phone or tablet it always asks for the files). Then tick the moving heads to protect. Each gets its name, its shutter channel and the FPP model with the same name, if FPP has one. Without a matching FPP model, pick <b>xlights_networks.xml</b> along with it and the head's start channel is worked out from its xLights Start Channel (a number, a controller, a universe, or after or at another DMX model); otherwise enter the Start ch. by hand, plus its DeadZones pan and tilt. A head already here with the same name is updated, not added twice. xLights has no "closed" value, so check that one.</p>
<p>Imported heads show <b>Imported</b> in the Model column, with <b>Start ch.</b> and <b>Shutter ch.</b> locked so they can't be changed by accident. Switch a head to <b>Manual channel</b> to edit them yourself (import again to lock them back). <b>Closed</b> stays editable, since xLights doesn't store it. The <b>FPP channel</b> is always worked out for you.</p>
<ul>
    <li><b>On</b>: whether Air Defender protects this head.</li>
    <li><b>Name</b> (optional): what to call the head in the log and on the dashboard. Picking a model fills it in.</li>
    <li><b>Model</b>: the head's model from FPP's model list, or <b>Manual channel</b>. To get your heads into the
        list, upload from xLights with FPP Connect with the <b>Models</b> column set to <b>All</b> (<b>Local</b> leaves
        out heads on other controllers, such as a Falcon), or add them on FPP's Pixel Overlay Models page. xLights
        changes spaces in model names to underscores.</li>
    <li><b>Start ch.</b>: for a manual head, the head's first FPP channel, its Start Channel in xLights (for example
        82448). For a model it is filled in from the model.</li>
    <li><b>Shutter ch.</b>: the shutter's channel number <i>within the fixture</i>, from its DMX chart (for example 7).</li>
    <li><b>Closed</b>: the value (0&ndash;255) that closes the shutter, from the fixture's DMX chart.</li>
</ul>
<p><b>FPP channel</b> shows the channel Air Defender worked out (start + shutter &minus; 1, so 82448 and 7 give
82454). While Safety Mode is on, that channel is held at the closed value over whatever the sequence is doing.
Heads picked by model are looked up by name, so a head re-patched in xLights and uploaded again is followed. If a
model is renamed or deleted, the row turns red and Air Defender keeps protecting the channel it last found for it
until you pick the model again.</p>
<p><b>Lamp</b> (for the dashboard's Heads tab): for heads whose discharge lamp doesn't come on by itself at power-up.
From the fixture's DMX chart: the lamp (or control/reset) channel, the values that turn the lamp on and off, and how
long the fixture needs the value held (most ignore a quick blip; 15 seconds by default). Leave it empty for LED heads.
<b>After Lamp off, wait</b> is how long Lamp on stays unavailable after a Lamp off (5 minutes by default), since a hot
lamp can't strike again and trying wears it.</p>

<h3>Limits</h3>
<ul>
    <li><b>Distance</b> (nautical miles, 1 to 15; a setting saved above 15 is used as 15) and <b>Altitude</b> (feet): heads close when an aircraft is inside the
        distance <i>and</i> below the altitude. With a <b>Show elevation</b> set, the altitude is measured above your
        show, and the note under it shows what that is above sea level.</li>
    <li><b>Count aircraft on the ground</b> (off unless you turn it on): aircraft that report being on the ground are
        normally skipped. Tick it to have one inside your distance close the heads while it taxis or waits on the runway,
        before it takes off. For shows right by an airport; expect more closes. Ignore areas still skip ones parked inside
        an area. It needs a receiver that can hear them on the ground, which your own usually can and online services often can't.</li>
    <li><b>Hold after it leaves</b>: how long, in seconds, heads stay closed after the last aircraft leaves
        (0&ndash;600, default 30), so one on the edge of the area does not flash them on and off. One that drops out of
        the flight data while inside holds until it would be outside first (at most 3 minutes), or on the ground if it
        was landing, then this.</li>
    <li><b>Ignore areas</b> (off unless you turn it on): outline places like an airport ramp or a helipad on a map.
        An aircraft there is ignored only while it is inside the outline, no higher than the area's ceiling above
        the ground there, and slower than its speed limit; anything taking off, landing or hovering higher still
        closes the heads. Set the ground height from an aircraft <i>parked</i> there (click it on the map), which cancels
        the ~100 ft GPS offset. The map pictures come from OpenStreetMap, loaded by your browser only while the editor
        is open.</li>
</ul>


<h3>Predictive tracking</h3>
<p>Flight data is a little behind (an online service often 5 to 15 seconds, your own receiver about a second), and Air
Defender looks every few seconds, so a fast aircraft can already be inside your limit before the heads close: a plane at
150 knots covers about 0.4 NM in 10 seconds. Predictive tracking works out, from each aircraft's speed, direction and
climb and how old its position is, whether and when it will be inside your limits.</p>
<ul>
    <li><b>Enable predictive tracking</b> (off unless you turn it on): closes the heads early for an aircraft that will be
        inside before Air Defender's next look (at most 30 seconds ahead). Can make closing more accurate, especially
        with an online service, but may give short closures for aircraft that pass close by or turn away. Never opens
        the heads early: the all clear works as before. Only aircraft moving 40 knots or more (a hovering helicopter
        changes direction too often). The log says "heading in (Predictive tracking)". On the dashboard the top box says which aircraft is heading in,
        and the Aircraft card says "Heading in · closing early" with about how long until it crosses your limit, then
        goes back to "Holding the heads closed" once it's inside.</li>
    <li><b>Watch out to</b> (0.5 to 3 NM past your limit, default 2): how far out to start watching aircraft heading in,
        so you see them coming on the radar. It doesn't close the heads any earlier. Online services are asked for
        aircraft this much further out.</li>
    <li><b>Show on the radar</b> (on by default): a dashed line from each aircraft heading in to a small ring where it
        would cross your limit (on Round, only once the aircraft is inside what the radar shows); dim while it's only watched, brighter once it's closing the heads early.</li>
</ul>
<p>On the dashboard (Detailed view, a Player), a <b>Predictive tracking</b> box under Moving heads, dated with the show
night, counts <b>Predicted</b> (times it closed the heads early), <b>Confirmed</b> (an aircraft really came in) and
<b>False alarms</b> (nothing came in, with how long they lasted). It's kept in memory only and starts again each day
at midnight.</p>

<h3>DeadZones</h3>
<p>Closes a moving head's shutter while it points into an area you've marked out (a neighbour's window, the road), and
opens it again once it has left, allowing for how fast the head really turns. Off unless you switch it on; plane safety
works the same either way.</p>
<p><b>Run DeadZones</b>: <b>While a sequence is playing</b> (the default) checks only while FPP plays a sequence, whether
scheduled, from a playlist, started by hand or from Remote Falcon, and leaves FPP's Display Testing, test patterns and
effects alone. <b>Always</b> checks everything FPP outputs.</p>
<ul>
    <li><b>Heads</b>: each head's pan, tilt and dimmer channels, range and slew. Heads imported from xLights already have them.</li>
    <li><b>Zones</b>: three cards like the dashboard. <b>Aim</b> steers a head (only while nothing is playing; it starts at rest with the beam off). The <b>Map</b> shows that head's zones, with where the beam points behind the show shaded (set which way the head faces at rest, and <b>Reverse pan</b> if it turns the other way). The <b>Zones</b> card marks and lists zones; each head is mapped on its own.
        Also: tilt limits, two <b>landmarks</b> per head to <b>Re-align</b> the zones next season, <b>Test zones</b> to trace them with
        the head, and <b>Export</b> / <b>Import</b> to back them up.</li>
    <li><b>Check</b> (optional: DeadZones protects every sequence during the show whether or not you check it): plays your sequences through the DeadZones check, without the lights, and lists each moment a head's beam is on
        while it points into a zone, so you can fix it in xLights. Only while nothing is playing, at low priority; it stops if a show
        starts and only reads the sequence files.</li>
</ul>

<h3>Warnings &amp; logs</h3>
<p>Tick the warnings you want. Each shows on FPP's Status page (where FPP shows its warnings) and goes away by itself once it no longer
applies. Apps that pass on FPP's warnings, such as FPPMon, can send them to your phone. Needs the compiled part built at install.</p>
<ul>
    <li><b>No flight data for 2 minutes</b>: during a show, the service hasn't answered (on a Remote: it can't reach
        the Player). It says if <b>Close heads if the feed is down</b> has closed them.</li>
    <li><b>Aircraft detection stopped</b>: no check-in from it for 90 seconds.</li>
    <li><b>DeadZones turned itself off</b>: after an error, only if you use DeadZones.</li>
    <li><b>Aircraft closed the heads</b> (off by default): one warning from when an aircraft closes the heads until the
        all clear, not one per aircraft. Near an airport this can be often. Given by the Player only.</li>
</ul>
<p>The first three are on by default; they mean the heads aren't protected. The flight data one is only given during show times.</p>

<p><b>Debug logging</b>: <b>Detailed feed logging</b>, for troubleshooting the flight data. Normally the log only says
why a service missed when it matters (a switch to the backup, or no service answering), plus a one-line summary every
10 minutes when anything missed. Turn this on and every missed answer is logged as it happens, with why (timed out, too
many requests, the service's server down...). Pick <b>1 hour</b>, <b>Until noon tomorrow</b> or <b>24 hours</b>: it
turns itself off then, so it can't be left writing to the SD card all season. The dashboard's Sky box says
<b>detailed logging</b> while it's on. Player only.</p>
