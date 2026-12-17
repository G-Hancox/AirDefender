# Air Defender changelog

Release notes and questions: the [Air Defender Facebook group](https://www.facebook.com/groups/1148027754367289).

## 1.25.2 (2026-12-16)

- **Your receiver keeps working when the router goes down.** A receiver set up by name (like `adsb-feeder.local`)
  needs the router to look that name up, so with the router stuck Air Defender lost the receiver too, even though it
  was still running on the switch, and (with Close heads if the feed is down on) closed the heads until the router
  came back. Now it remembers the IP the name points to and, if the name can't be found, reads the receiver at that
  IP instead: live data the whole time. The log says so once, and Settings shows it under Receiver address
  (*adsb-feeder.local → 192.168.50.23*). Saved in plugindata only when the IP changes, which is rare.

## 1.25.1 (2026-12-16)

- **Sky header fits again.** With your own receiver it now just says *Receiver · 287 msg/s · 41 planes* (the live
  numbers already say it's answering), and *287/s* on a phone. A backup service still shows its own name.

## 1.25.0 (2026-12-16)

- **Your receiver's numbers on the dashboard.** With your own receiver answering, the flight data line (Sky card,
  and Lite) shows its **messages a second** and how many **planes** it's tracking: *Your receiver on your network ·
  287 msg/s · 41 planes · answering*. Worked out from the answer it already gives each check, so nothing extra is
  asked of the receiver; gone while a backup service is filling in.
- **How often you've had that aircraft.** The aircraft card has a **This show** line: *seen 5 · closed 2 (7:41 PM,
  8:15 PM)*. Seen is each time it shows up on the radar (again after 10 minutes gone); closed is each time it closed
  the heads (with more than 3, the last 3 times). Matched by ICAO code, so a new callsign is the same plane. In memory
  only, never written to the SD card; it starts again with each show and after a restart (and a plane not seen for 12
  hours is forgotten, for Air Defender left checking all day).
- **Works with LED heads out of the box.** Many LED heads have no shutter that closes: their strobe channel only
  strobes. For those, Air Defender uses the **dimmer** at 0. **Import models from xLights** now picks it for you: the
  model's Shutter Channel if it has one (lamp heads), else its Dimmer Channel, else a channel named Dimmer or
  Intensity, at 0. A head with none of those comes in **Off** with a note, so it never sits on channel 1 (often Pan).
  On a head like that, aiming (DeadZones) and the Heads page treat the channel as its shutter, so a plane or a
  DeadZone keeps it dark while you're moving it.
  The column reads **Shutter / Dimmer ch.**, so it's clear either one goes there; when every head is imported and
  they're all lamp heads or all LED heads, it narrows to **Shutter ch.** or **Dimmer ch.** Imported heads say what
  they close (`ch 644 · dimmer`), and so does the log: "Closing 2 head(s): MH1 (ch 82454, shutter), MH2 (ch 644,
  dimmer)".
- **Moving heads tab tidied.** The heads table is narrower: each box is sized for what goes in it (fixture channels
  are 1–2 digits, Closed up to 255, start channels up to 7 digits), and a column only grows as a whole. **Manual
  channel** is now just **Manual**. The Lamp table matches it: every box fits 3 digits. The explanations moved into
  one (?) for each table, and Lamp and its wait look like the rest of the settings.

## 1.24.0 (2026-12-14)

- **Check every goes at each service's own pace.** A box beside your service and each backup, **Auto** by default: your receiver every second, adsb.fi every 10 s, OpenSky 8 s,
  airplanes.live, FlyItalyADSB and adsb.lol with a key 5 s, adsb.lol without a key 30 s. Whichever is answering, a
  backup too, goes at its own pace. Set any one slower if you like, never faster than it allows. A Check every you'd
  set becomes the one for your main service.
- **Receiver on this FPP taken out.** A receiver on the FPP itself isn't recommended; if you have one, pick Your
  receiver on your network and enter `localhost`. One already saved keeps working, read that way by itself.
- **Two more services: FlyItalyADSB and OpenSky.** Both worldwide and free with a key or account, for shows where
  they cover better. FlyItalyADSB: a free key by email in seconds (30 a minute, 300,000 a month). OpenSky: a free
  account's API client (4,000 a day, best in Europe and North America). Picking either says what it needs; without
  its key it isn't asked, and the backup takes over. If OpenSky refuses the client ID and secret, it isn't asked to
  sign in again for 5 minutes.
- **Pick your backups, in order.** Under Use a backup service: **First backup** and **Second backup**. Automatic (the
  default) works as before.
- **Compare services.** At the bottom of Flight data, a small list of every service with a **Ping** button (and
  **Ping all**): how long it took to answer, how far behind its positions are, and how many planes it sees at your
  show. Yours is at the top, and its Ping also gives what Test connection did (how many inside your limits, the
  nearest), so Test connection is folded into it. Keys from API keys are used.
- **Flight data tidied.** Each service's pace sits beside its picker (no separate Check every list), API keys moved
  near the bottom, and the plugin's description in FPP's plugin list is brought up to date.
- **adsb.lol: its 500-a-day limit, handled.** adsb.lol now answers 500 checks a day per address without a key: only
  about 1 h 20 min of show at the usual every 10 s. So while adsb.lol is used without a key (as your service, or as
  the backup standing in), Air Defender goes into a slow mode: it checks every 30 s, with Predictive tracking turned
  on (only while this lasts) and watching 3 NM past your limits, so aircraft are caught on their way in between the
  longer gaps. That makes the 500 last over 4 hours. A plane that takes off or shows up close by can take up to 30 s
  to be seen, and there are a few more early closes. It also counts them: if they still run out it stops asking
  (instead of being refused) and the backup service takes over, if it's on, until the count resets (adsb.lol's day
  starts at midnight UTC). The dashboard shows the slow mode and how many are left today, and the log says when it
  starts and ends. The service picker says **adsb.lol (500 a day)**.
- **API keys.** A new tick box under the service: tick it and the services that take a key are listed, each with its
  own box (adsb.lol, FlyItalyADSB, OpenSky; adsb.fi and airplanes.live need none). A free adsb.lol key (7,200 a day for people
  who feed it a receiver, a whole show night) means normal checking, no slow mode. Each key is sent only to its own
  service, also when it's the backup; unticked, no key is used.
- **A short warning when you pick adsb.lol or airplanes.live, or tick Use a backup service with adsb.fi** (whose
  backup is adsb.lol): what will happen without a key, and what a key gives. airplanes.live: it only answers people
  who feed it a receiver.

## 1.23.0 (2026-12-12)

- **Cross-check with online looks wider, so it can actually judge.** Inside your limits there are rarely 3 planes at
  once, so most of the time it said **Too few planes to tell**. It now also counts planes out to 25 NM in an
  upside-down cone: the further out a plane is, the higher it must be to count (100 ft per NM above the show, so
  2,500 ft at 25 NM), so planes low behind hills or the curve of the earth don't count against your receiver. A
  healthy receiver hears far past 25 NM, and one drowned out by moving head lamps misses planes out there too. Inside
  your limits nothing changed, and filling in still only adds planes inside your limits' area; the online service is
  asked out to 25 NM for the once-a-minute check.

## 1.22.1 (2026-12-10)

- **Cross-check with online no longer flips on a single plane.** With one plane near you, it counted that plane in
  each minute's look as if it were several planes, so missing it for one minute read **Missing many** and the next
  **Catching again**, back and forth (and warned each time). It now judges only with at least 3 different planes near
  you at once; fewer is **Too few planes to tell**.

## 1.22.0 (2026-12-10)

- **Cross-check with online replaces Receiver health.** Instead of reading the receiver's noise (which auto gain kept
  moving), Air Defender now asks the question that matters: is your receiver missing planes? Once a minute it asks
  the backup service which planes it sees near you (inside your limits, plus Predictive tracking's watch and 1,000 ft
  above the altitude limit) and counts how many your receiver has too: **Catching nearly
  all**, **Missing some**, **Missing many** (the backup fills in, and FPP warns), or **Too few planes to tell**.
  It works from the first minute with nothing to learn, whatever the traffic, and saves nothing (the old receiver
  health file is deleted once). Settings, Flight data: **Cross-check with online**, on by default; it needs Use a
  backup service and says so. The flight data line's button is now a satellite dish, amber for missing some and red
  for missing many. Warnings tab: **Your receiver is missing planes**, with a tick each for **Missing many** (on) and
  **Missing some** (off), either or both.
- Planes keep how they were positioned (ADS-B, MLAT, TIS-B), so only planes a receiver can hear by itself are compared.

## 1.21.3 (2026-12-10)

- **Receiver health copes with auto gain properly.** Auto gain moves the dongle's gain through the day, and the noise
  figure moves with it, but not one for one (1.21.1's fix assumed it did, and read 12 dB "above usual" when daytime
  traffic pushed the gain down to 28 dB). It now learns a quiet level for each gain the receiver uses, estimates a gain
  it hasn't seen from the ones either side, and doesn't judge one far from anything it knows (the box says "learning
  this gain"). As a backup, noise jumping 8 dB or more from one minute to the next at the same gain (lamps striking)
  counts whatever the estimate says. It learns again for 30 minutes after the update, and fills in the gains over a
  day or two. A receiver with a fixed gain works as before.

## 1.21.2 (2026-12-10)

- **A plane that drops out while on the ground holds the heads only 20 seconds, not 3 minutes.** With Count aircraft
  on the ground ticked, a jet that landed, taxied in and shut down (or rolled out of the receiver's view) was treated
  like one lost in the air, and the heads stayed closed for the full 3 minutes. A plane last seen on the ground can't
  be hiding overhead; if it takes off, it's heard again climbing out. The log says "on the ground" for it.

## 1.21.1 (2026-12-10)

- **Receiver health no longer mistakes the receiver's auto gain for interference.** Auto gain turns the dongle up and
  down over the day, and the noise figure rises and falls with it: overnight it crept up far enough to read Drowned
  out while the receiver was hearing 470 messages a second. Noise is now judged net of the gain, which stays put
  unless something nearby is making noise (moving head lamps still read about 20 dB up). The box says how far above
  usual the noise is, not the raw figure. It learns again for 30 minutes after the update.

## 1.21.0 (2026-12-09)

- **Receiver health** (your own ADS-B receiver only). Like a trip computer, it learns your receiver's usual background
  noise, and its usual messages for each hour of the day, and says when it's off: **Drowned out** (noise 8 dB or more
  above its usual: interference, such as the lamps of moving heads) or **Weak** (under a quarter of the usual
  messages for 10 minutes: a loose cable, a failing dongle). While it's drowned out, and Use a backup service is
  ticked, that service fills in the planes your receiver can't hear (your receiver's own copy of a plane wins). The
  flight data line says so, the signal button's box shows the figures with a **Reset** button (after a new antenna or
  dongle), the log notes each change, and FPP shows a warning (FPPMon passes it on): **Your receiver is drowned out or
  weak** on the Warnings tab, on by default. Found by testing a show whose moving head lamps took a receiver from
  about 275 messages a second to 16 while they were lit.
- **Coverage near you is gone.** Grading the online services on how they heard planes near you kept tripping over
  low traffic (takeoffs, landings, planes behind hills), and there's nothing you can do about an online service
  anyway. Receiver health (above) takes its place, for your own receiver. Its file on the SD card is deleted once.

## 1.20.4 (2026-12-09)

- **Coverage near you is paused** while it's reworked: low planes (takeoffs, landings, planes behind hills) made the
  grade jump about. Nothing is counted or written, and the signal button is hidden. It'll be back in a later update.

## 1.20.3 (2026-12-09)

- **A plane that's gone quiet says so.** A receiver (and the online services) keeps listing a plane for up to a minute
  after its last message, every value frozen: a jet that landed out of your antenna's sight kept showing 109 kn and
  descending. Its details now show **Last heard: 25 s ago · these values are its last** once it's been quiet 5
  seconds.
- **Coverage near you sees a drop-out when it happens**, by when each plane was last heard, not when the receiver
  finally stops listing it (up to a minute later).

## 1.20.2 (2026-12-09)

- **Coverage near you judges only your distance limit.** With the card radar, Air Defender asks for planes out to 2.5
  times your limit so the corners fill in, and 1.20.1 judged that whole area: low planes far out behind hills counted
  as lost. Planes out there are still watched (so one heard on its way in isn't late), but only planes inside your
  limit count. A plane last seen coming down under 1,500 ft (landing) isn't counted as lost. The figures start over.

## 1.20.1 (2026-12-09)

- **Coverage near you is reworked to count what matters: planes missed.** 1.20.0 graded mostly on how high planes
  were when first seen, so a good receiver could read Limited from high jets passing over. Now only planes inside your
  limits count (distance and altitude, height above the show), and each is clean, **late** (first seen already well
  inside, 1,500 ft or more up, and not a takeoff) or **lost** (dropped out while inside, not leaving or landing). Each
  day is scored and the grade is the middle day of the week, so one bad day can't sink it. The box shows the grade
  and the week's counts, like *38 planes · 1 late · 2 lost*. Change a limit and it starts over; the 1.20.0 figures
  are cleared. Planes parked or taxiing don't count until they're airborne, a few seconds without flight data
  (an outage) doesn't mark anything lost, and a fast plane leaving the area between checks isn't counted as lost.

## 1.20.0 (2026-12-08)

- **Lamp on / Lamp off hold the value 15 seconds by default** (was 5), which some discharge-lamp heads need before
  they react. While it's held, a "Lighting lamps" (or "Turning lamps off") box counts it down and closes by itself
  when done, and the lamp buttons wait so a second press can't cut it short.

- **Coverage near you** (on a Player): the flight data line shows the grade of the source in use, and a signal
  button beside it opens every source, graded Good, Fair or Limited on how well
  it has heard planes near you over the last 7 days: mostly how high planes are when first seen nearby (takeoffs, low
  flyers), plus how old positions are and how often planes drop out. The one in use is marked *now*. "Not enough planes yet" until 10 have appeared. Limited means a low plane nearby may
  be seen late; your own receiver is the fix. A small file, written at most once an hour.
- **A long last event scrolls inside its box** (Detailed view) instead of stretching the row.

- **A backup service is asked every 10 seconds, not every second.** With your own receiver checked every second (or
  any setting under 10), a backup standing in for it was asked every 5 seconds for as long as the receiver was down.
  It's now every 10 (the default), or your setting if that's slower; back to your setting as soon as your receiver
  answers again.

## 1.19.0 (2026-12-07)

- **New Heads tab** (beside Test): every head live (shutter, dimmer, pan, tilt, and who's holding it), updating even
  during a show. Press **Start manual control**, tick the heads to work (MH1, MH2 ... by their number in Settings, or All) and each button works every ticked head, while nothing is playing: open or close the shutter, dimmer
  off/half/full, pan and tilt, Centre, and Lamp on / Lamp off for heads with lamp settings (new: Settings, Moving
  heads, Lamp). **Stop** (also in the top box on every tab while it's on) asks first and gives every head back to
  the show, turning off lamps struck there. The header counts down: "Are you still there?" after 5 minutes without a
  press, stops by itself after 10, and when a show starts (lamps left on).
  The shutter won't open while Air Defender holds the heads, or into a DeadZone or past a tilt limit. Lamp on
  waits a few minutes after Lamp off. Every press is logged.

- **DeadZones can't end up closing one head all show long from crossed tilt limits.** The page already refused
  limits that cross (the "not too low" limit above the "not too high" one), but a zones file imported or edited by
  hand could still carry them, and that head's shutter would stay closed through every song. Now they're dropped.

## 1.18.1 (2026-12-07)

- **The Emergency close pop-up looks like FPP's own.** Same title, the same green OK button, and it opens near the
  top of the page like FPP's pop-ups.
- **It fits what's in it.** The box sizes itself to its contents, and the 30-second line ("No pick in 30 s: closed
  until you open them.") stays on one line on a computer and on a phone.

## 1.18.0 (2026-12-07)

- **The dashboard wakes up with the page.** While it's hidden (a background tab, a locked phone) it doesn't refresh at
  all, and a refresh that fails because the phone put the page to sleep no longer shows "The dashboard can't update".
  When the page is shown again, or the network comes back, it refreshes at once instead of waiting for the next timed
  refresh. A real failure while you're looking still says so, as before.
- **DeadZones runs on its own.** It used to need Enable Air Defender switched on as well; now each has its own
  switch, so you can run DeadZones with no aircraft checking, or aircraft checking with no DeadZones. With Air
  Defender off and DeadZones on, the dashboard says DeadZones is still on.
- **Emergency close can have a timer.** A new setting, **Emergency close timer** (Settings, General; Player only, off
  by default). With it on, Emergency close still closes the heads at once, then asks how long: **Until I open
  them** (the default, as before, and what stays if nothing is picked in 30 seconds) or 1 to 10 minutes. After the time is up, the heads go back to normal and open unless Air Defender sees an aircraft.
  While it runs, the banner counts down, with **Open heads** and **Keep closed** (cancels the timer, keeping them
  closed). The end time survives a reboot; the log records the start and the end. With the setting off, Emergency
  close works exactly as before.

## 1.17.2 (2026-12-06)

- **Fixed: log times off by hours, and events missing from Today.** If FPP couldn't answer when Air Defender started
  (at boot, before FPP's web server is up), Air Defender fell back on the system's /etc/timezone, which before FPP
  10.5 isn't kept in step with FPP's Time Zone setting, and could stay on UTC until a restart. Its lines (SAFETY ON,
  aircraft) then came out hours off from the dashboard's (tests), and evening events were dated the next day, so
  the log's Today view didn't show them. Air Defender now uses the zone the system really runs on (/etc/localtime)
  until FPP answers, keeps asking FPP until it has answered once, then keeps that zone. The log notes the switch. Lines already written
  keep their old times.

## 1.17.1 (2026-12-03)

- **airplanes.live is for feeders only.** Since August 2026 its API only answers people who feed it a receiver;
  everyone else gets HTTP 403 (1.17.0 went by its older guide). It now shows as *airplanes.live (feeders only)* and is
  never an automatic backup: adsb.fi and adsb.lol back each other up, and airplanes.live or your own receiver fall
  back on adsb.fi, then adsb.lol.
- **A service that refuses isn't asked every check.** After HTTP 401/403 it's left alone for 30 minutes, with one log
  line saying so.

## 1.17.0 (2026-12-03)

- **airplanes.live**, a third free community service (published limit: 1 request a second). Pick it as your service,
  or, with **Use a backup service** on, it backs up adsb.fi and adsb.lol: each service is backed up by the other two,
  adsb.lol last; your own receiver falls back on adsb.fi, then airplanes.live.
- **One more try when nothing answers.** Logs from a flaky afternoon showed that when adsb.fi and its backup both
  missed, adsb.fi almost always answered a second later. Now, if no service answers, the chosen one is asked once more
  on a fresh connection, when it timed out (if the check has time left).
- **Close heads if the feed is down waits 15 seconds.** It closes the heads once nothing has answered for 15 seconds,
  instead of on the first missed check, so a single miss doesn't flash them. An aircraft already near when the feed
  stopped still keeps them closed, as before.
- **The real code when a service answers with nothing**, e.g. *HTTP 503, with nothing*, and "too many requests"
  (HTTP 429) is recognised even with no body. When no service answers, the log lists why each one missed:
  *No service answered (adsb.fi: timed out after 4 s; airplanes.live: ...; adsb.lol: ...)*.

## 1.16.0 (2026-12-03)

- **The log says why the flight data missed.** Instead of just "No answer from the ADS-B feed": *timed out after 4 s*,
  *too many requests (HTTP 429)*, *HTTP 521 (its server isn't answering Cloudflare)*, *name lookup failed (DNS)*,
  *connection refused*, and so on. When no service answers, it says why each one missed, not just the first.
- **A flight data summary every 10 minutes**, only when something missed: how many times each service missed and why,
  and how many times the heads closed because none answered. Nothing on a good night, so it's easy on the SD card.
- **Debug logging: Detailed feed logging** (Settings, Warnings & logs; off by default): logs every missed answer as it
  happens, with why. Pick 1 hour, until noon tomorrow or 24 hours; it turns itself off then, and the dashboard's Sky
  box says *detailed logging* while it's on. Under the setting: nothing when it's off, just *Until …* when it's on.
- **Settings tabs in setup order:** General, Where & when, Flight data, Moving heads, Limits, Predictive tracking,
  DeadZones, Warnings & logs. **Check every** moved from Limits to Flight data, with the other settings about asking
  the service. Nothing you've saved changes.

## 1.15.7 (2026-12-02)

- **A hung service costs 4 seconds, not 8.** Tested from a show player tonight, adsb.fi hung (no answer at all) on
  about half its requests, and each hang made Air Defender wait 8 seconds before asking the backup. A good answer
  takes under 2 seconds, so an online service now gets 4 (Test connection still waits 8).
- **Staying on the backup when the chosen service fails every other check.** One that fails half the time rarely
  misses 3 checks in a row, so it went back and forth every check. It now stays on the backup once the chosen service
  has missed 3 of its last 5 checks, then asks it every 20 seconds and goes back after 2 answers in a row, as before.

## 1.15.6 (2026-12-02)

- **The backup service no longer bounces back and forth.** When adsb.fi dropped out for a moment, Air Defender went to
  adsb.lol for a full minute, then back, then over again, and every switch made aircraft only one service had seem to
  vanish. Now the chosen service is always asked first: a quick miss is asked again at once, and if it still doesn't
  answer, the backup is used for that one check only. Only after 3 missed checks in a row does it stay on the backup,
  asking the chosen one every 20 seconds and going back once it answers twice in a row. The log says when it stays on
  the backup and when it goes back.

## 1.15.5 (2026-12-02)

- **Landing aircraft don't hold the heads for minutes.** Near an airport most aircraft that drop out of the flight data
  inside your limits are landing (below the feeders on final, and nobody hears them touch down). One that was coming
  down (at least 200 ft/min) when it dropped out now holds only until it would be on the ground (its height above the
  show over its descent rate) plus 20 seconds, then the usual hold. One flying level or climbing still holds until it
  would be outside your limits. The log says *on the ground (landing)* or *outside*.

## 1.15.4 (2026-12-02)

- **Fixed: the heads could open with an aircraft still inside your limits.** Online services only list an aircraft
  while a feeder can hear it, so a low one in a coverage gap can drop out of the data for a minute while it's still
  overhead; Air Defender took that as "it left" and opened after the hold (seen twice in a row: closed at 2 NM, open
  25 s later, closed again at 5.75 NM). Now, when the aircraft inside your limits drops out of the data, the heads
  stay closed until it would be outside on its last speed, heading and climb (at most 3 minutes), then the usual hold.
  The log says *dropped out of the flight data while inside your limits*, and the Aircraft card *Dropped out ·
  holding*. If it shows up again it's handled as usual; one that landed (on the ground) isn't held.

## 1.15.3 (2026-12-02)

- **Disclaimer without the box:** it now sits as plain text at the bottom of the dashboard, under a thin line, with a
  help link underneath: *Questions or need help? Facebook group*. The help page lists the group too.
  It's an ordinary link: nothing loads or is sent until you click it.

## 1.15.2 (2026-12-02)

- **A proper disclaimer** on the dashboard, help and README: Air Defender is a safety aid only; it relies on aircraft
  broadcasting ADS-B (many small planes, helicopters and drones don't), the data is a few seconds behind, and it
  doesn't replace your own judgment. The dashboard box stays the same size.

## 1.15.1 (2026-12-02)

- **Predictive tracking box: the date now changes at midnight.** It used to wait until noon (to keep a late show on one
  night), so the morning after still showed yesterday's date. Now the count and the date start again at midnight,
  matching the calendar.
- **Plainer wording for what Air Defender can't see** (dashboard, help and README): an extra set of eyes, not a
  replacement for your own care when your beams point at the sky. Lasers are no longer mentioned.
- **Last event box tidied:** the View log and Clear log buttons sit on top, with the last event underneath. Your
  limits (distance, height, hold, flight data) are no longer repeated there, since they're in Settings; the Ignore
  areas line still shows when they're on.

## 1.15.0 (2026-12-02)

- **Predictive tracking: tonight's count.** With it on, the dashboard (Detailed view, a Player) gets a **Predictive
  tracking** box under Moving heads, dated with the show night: **Predicted** (times it closed the heads early),
  **Confirmed** (an aircraft really came in, with the share) and **False alarms** (nothing came in, with how long they
  lasted), zeros included so the box never changes size. Last event takes the two
  boxes beside it, mirroring the row above. Kept in memory only, never on the SD card; it starts again each day at noon
  (a show past midnight is still "tonight") and after a restart (from 1.15.1: at midnight). With Predictive tracking off, nothing changes.
- **Predictive tracking: details in the Aircraft card.** When it closes the heads early, the top box now just says
  which aircraft is heading in (e.g. *N45KV heading in · since 9:35 PM*). The Aircraft card says **Heading in ·
  closing early**, with a **Crossing** row (about how many seconds) at the top; once the aircraft crosses your
  limit, the card goes back to the usual **Holding the heads closed**. The log keeps the full detail.
- **Fixed: the top status box growing** for a moment when Predictive tracking closed the heads with Manual tracking on:
  its longer message pushed the badge and buttons onto a new line. The message now shares the row (cut at two lines,
  the full text on hover), so the box stays one size.
- **Moving heads list scrolls** inside its box in Detailed view (like the Aircraft card), so a rig with lots of heads no
  longer stretches the radar and Aircraft boxes.

## 1.14.2 (2026-12-01)

- Settings: the Warnings and Predictive tracking tabs no longer have an intro paragraph at the top; each setting's
  **?** explains it (the warnings' tips now say where they show).

## 1.14.1 (2026-12-01)

- **Aircraft tracks: only the aircraft holding the heads closed** has a track now, so a busy sky near an airport doesn't
  fill the radar with lines. When a different aircraft takes over holding the heads, the old track clears and the new
  one starts. It still clears at the all clear.

## 1.14.0 (2026-12-01)

- **Predictive tracking** (new settings tab, off by default): watches aircraft heading towards your limits, from their
  speed, direction and climb and how old their position is, and closes the heads early for one that will be inside
  before Air Defender's next look (at most 30 seconds ahead), since flight data is a little behind (an online service
  often 5 to 15 seconds). Never opens the heads early. It may give short closures for aircraft that pass close by or
  turn away. In two days of testing near a busy airport, 72 of 73 early closures were aircraft that did come in, about
  8 to 14 seconds sooner; the one false closure lasted 10 seconds.
  - **Watch out to** (0.5 to 3 NM past your limit, default 2): how far out it starts watching.
  - **Show on the radar**: a dashed line to where each aircraft would cross in, dim while it's watched, brighter once
    it's closing the heads early (on Round, only once the aircraft is inside what the radar shows).
- **Check every** goes down to **1 second for your own receiver**. Online services stay at 5 seconds or more (they limit
  how often they're asked), and so does the backup service. The radar's sweep turns once every few checks when the
  check is quicker than 4 seconds.
- **Gentler on SD cards**: while aircraft move about, the radar's status is written at most every 2 seconds (every 10
  where it can't be kept in memory), however quick the check; anything that matters, like the heads closing, is
  written at once. The dashboard's **Last event** line now lives in memory too, so a closure no longer writes it to the
  SD card; after a reboot it's empty until the next event (the log keeps the history).
- **Aircraft tracks** are a dashed orange line (no more dots; the same dashes as Predictive tracking) covering the last
  5 minutes up to where the aircraft is now, so they look the same at any check time.
- **Radar arrows no longer flicker to dots** when one report comes without a direction (common just after an aircraft
  appears, or with an MLAT position): the page keeps each aircraft's last direction for a minute.
- The help page's Limits section appeared twice (an old copy); the old one is gone.

## 1.13.1 (2026-11-30)

- **Fixed: checking all night after a Remote Falcon request during Off Hours** (Only selected playlists). A request
  played through a ticked playlist (RF) inside an unticked slot (Christmas Off Hours) made the whole slot count, so
  Air Defender kept checking, and closing the heads for aircraft, until the Off Hours slot ended the next evening.
  Now only the playlist a slot was scheduled for decides: a ticked request counts while it plays, then Off Hours is
  left alone again. A request inside a ticked show still keeps the show covered, as before.

## 1.13.0 (2026-11-29)

- **Warnings tab** (new, after Limits): tick which FPP warnings you want. Each adds a warning to FPP's Status
  page and goes again once it no longer applies; apps that pass on FPP's warnings, such as **FPPMon**, can send them
  to your phone. On by default: **no flight data for 2 minutes** during a show (or a Remote losing its Player),
  **aircraft detection stopped**, and **DeadZones turned itself off** after an error. Off by default: **aircraft closed
  the heads**, one warning from when they close until the all clear (not one per aircraft), from the Player.

## 1.12.0 (2026-11-29)

- **Radar shape** (Settings, General): **Round** (as before) or **Fill the card**, which uses the whole Sky card instead
  of a circle in the middle of it. On a wide screen that fills the empty space either side; the rings and sweep carry on
  to the corners. The card stays the same size either way. With Fill the card, the online services are asked for
  aircraft out to 2.5 times your limit, so the corners show real traffic; Round keeps the lighter request.
- **Aircraft tracks** (optional, off by default; Settings, General): an aircraft that holds the heads closed leaves an orange track on the radar, a dot each check,
  fading towards the oldest (the last 30 checks). Each aircraft has its own track (by its transponder code, so they never
  swap); one that leaves keeps its track, and all of them clear together at the all clear. Kept in memory with the radar's other data.

## 1.11.2 (2026-11-28)

- **Radar**: the sweep's trail now fades out behind the beam instead of being one solid wedge, and aircraft outside
  your limits light up as the beam passes them, then dim until it comes round again. Aircraft inside your limits
  (the ones closing the heads) stay fully bright all the time.

## 1.11.1 (2026-11-28)

- **Fix**: the **Count aircraft on the ground** box from 1.11.0 didn't appear on the Limits tab. It's there now,
  under the altitude note.

## 1.11.0 (2026-11-28)

- **Count aircraft on the ground (optional, off by default)**, on the Limits tab: for shows right by an airport.
  Aircraft that report being on the ground normally don't count; with this ticked, one taxiing or waiting on the
  runway inside your distance closes the heads before it takes off. It shows as *on the ground* on the radar and in
  the log, and Ignore areas still skip ones parked or taxiing slowly inside an area.
- **Test connection** now says how many aircraft it hears **on the ground**, so you can tell whether your flight data
  sees planes on the runway, and counts them inside your limits when Count aircraft on the ground is ticked.

## 1.10.0 (2026-11-28)

- **Emergency close**: a button on the dashboard's status banner closes every moving head at once and holds them
  closed until you press **Open heads** (which asks first). No timer, it stays on through a restart, and it
  overrides everything, even Air Defender being switched off. Pressed on the Player, the Remotes close too (those with Air Defender switched on). Also an
  FPP command, **Air Defender: Emergency Close** (On, Off or Toggle), so a real button on a Pi's GPIO can trigger it.
- **DeadZones fix**: if FPP's answer to **Check my sequences** came back garbled, the sequence was marked **OK** even
  though it was never checked. It now says **Not checked** and why.

## 1.9.0 (2026-11-25)

- **Ignore areas (optional, off by default)**: for shows near an airport or helipad. Outline the place on a map on
  the **Limits** tab, and aircraft parked or taxiing there no longer close the heads: only while inside the outline,
  no higher than the area's ceiling (100 ft by default) and slower than its speed limit (40 kt by default). Anything
  taking off, landing or hovering higher still does. Ignored aircraft stay on the radar, greyed out, and are noted in
  the log. The map pictures come from OpenStreetMap, loaded by your browser only while the editor is open.
  Drag corners to move them, drag the dot halfway along an edge to add one, and **Center on show** brings the map
  back to your show. On a Docker FPP, after installing, reload Apache once (`apache2ctl graceful`) or restart the
  container so the map pictures show.
- **DeadZones fix**: a zone change saved within the same second as the one before it (and leaving the file the same
  size) could be missed until the next change, so DeadZones kept using the old zones. It's picked up straight away now.

## 1.8.0 (2026-11-22)

- **DeadZones (optional, off by default)**: closes a moving head's shutter while it points into an area you mark,
  like a neighbour's house or the road. Set it up on the new **DeadZones** tab: each head's pan, tilt and dimmer
  channels, then **Aim** the head from the page and mark the corners. Also tilt limits, landmarks to **Re-align**
  next season, **Test zones**, and **Export** / **Import**. **Run DeadZones** while a sequence is playing (the
  default) or always. Plane safety works the same whether it's on or off.
- **Catches fast swings**: each frame checks the whole way a head moved since the last one, not just where it
  ended up, so a quick sweep across a small zone between two frames still closes the shutter.
- **Zones are safe from mix-ups:** zone changes are made one at a time, so two browsers or a double click can't lose
  each other's changes. Deleting a zone has to name the zone, and Import has to say how many zones it replaces; if
  the zones changed since the page loaded, nothing is changed. A removed head's zones are only deleted once it is
  saved as removed. Deletes, imports and re-aligns are logged with the address they came from.
- **Check my sequences** (optional): runs your sequences through DeadZones without the lights and lists each moment a
  lit beam points into a zone.
- **How it runs**: a small compiled part, built on your FPP at install (and again when FPP is upgraded), checks each
  frame just before it goes out and only changes the shutter channel. About a microsecond a frame, nothing written to
  the SD card. If it can't be built or hits an error, DeadZones switches itself off and the rest of Air Defender works
  as before.
- **Import models from xLights** on the Moving heads tab: pick your show folder and it fills in each head's start
  channel and shutter. Imported heads show as **Imported** with those locked; **Manual** unlocks them. **Reorder**
  drags heads into the order you want.
- **Dashboard**: a DeadZones banner beside Air Defender's, and the heads card shows **DeadZone** while it holds a head.
  **Manual tracking** (was Start tracking) moved to the Test tab. The boxes keep their size as things come and go.
- **Privacy note**: FPP asks you to review Air Defender's privacy details again after this update, because they now
  mention DeadZones. Nothing new is sent anywhere; DeadZones runs entirely on your FPP.
## 1.7.7 (2026-11-22)

- **Ready for PHP 8.4** (FPP 11 on Debian Trixie): Air Defender no longer uses PHP's `$http_response_header`, which
  PHP 8.4 deprecates; every web request reads its status another way. A full run with every PHP warning switched on
  gives none.
- **Tests can't be undone by accident.** Starting, stopping or running out of a test (and of Manual tracking) is now
  done under one lock, and the files are written so nothing ever reads half of one. Before, a test starting just as
  the last one ran out could be cancelled, and a read at the wrong moment could see no test running for a second.
- **The dashboard says when it can't update.** If a refresh fails or the reply isn't valid, it says so (and stays
  up) instead of quietly showing old data, and a slow reply can no longer put older data back on screen.
- **Clear log and removing the saved Player password ask to be sure:** each request has to say what it is clearing,
  and both are logged with the address they came from.
- **Privacy details in Plugin Manager are more precise:** what is kept where, what Clear log and uninstall remove,
  and the shutter overlays and status page listed as changes. FPP shows the privacy details again on this update.
- **Smaller fixes:** install and uninstall scripts stop on unset variables, the FPP user is no longer assumed to be
  `fpp`, the Check Now command's description gives its real range (5 to 720 minutes), and the README and help match
  the code (banner colours, log trimming, what's sent before Air Defender is switched on, every file listed).

## 1.7.6 (2026-11-17)

- **Song changes can't let the heads go.** Air Defender keeps checking for 10 seconds after a show seems to stop, so
  a moment where FPP reports nothing playing while it switches songs (a Remote Falcon request going on, the next
  playlist in a chain) never releases the heads. A real stop just ends 10 seconds later.
- **Unticking a playlist takes effect at once.** With Only selected playlists, unticking the playlist that's playing
  now stops the checking (after the same 10 seconds); before, it kept checking until that schedule slot ended or FPPD restarted.

## 1.7.5 (2026-11-13)

- **Radar range rings mean something**: marked in nautical miles at a round step for your limit, with the dashed
  yellow limit ring last (5 NM: 1, 2, 3, 4, 5; 10 NM: 2.5, 5, 7.5, 10). The limit ring is softer until an aircraft
  is inside it.
- **Compass letters and bearing ticks** sit round the outside of the radar, clear of the rings.
- **Bigger radar**: it fills the room its card has without making the row taller, and its summary
  ("12 around · 1 inside") moves to the Aircraft card's header.
- **Distance is now 1 to 15 NM** (it was up to 50). A few miles is usually plenty; wider only closes the heads for
  low aircraft far from the show. A saved setting above 15 is used as 15.
- **Settings tabs in setup order**: Flight data now comes before Limits.

## 1.7.4 (2026-11-13)

- **Manual tracking** (was Start tracking) is now on the dashboard's **Test** tab; while it runs, the banner shows
  **Manual tracking active** with the time left and a **Stop** button on every tab.
- **Restarts and updates always stop the old detection loop**, even one that has stopped responding, so two can
  never run at once.
- **Messages show head names as plain text**, so a name with unusual characters can't upset them.
- **Phones**: the Manual tracking badge wraps instead of making the page wider than the screen.

## 1.7.3 (2026-11-11)

- **The radar sweep keeps time with the checks**: one turn per **Check every** (10 seconds unless changed), with the
  beam passing the top as each check comes in.
- **Status and Test tabs**: tests have their own tab on the dashboard; while one runs, the banner has a **Stop test**
  button on every tab.
- **A Remote's dashboard is simpler**: no Lite/Detailed switch and no radar (it's on the Player); just the banner,
  every head with its channel, and the last event.
- **Aircraft card** (Detailed view, where Test was): tap an aircraft on the radar for its full details. While an
  aircraft holds the heads closed, the card shows that one and other aircraft are locked until the all clear.
- **Helicopters and drones look different on the radar**: an arrow inside a ring is a helicopter, a hollow arrow is a
  drone, balloon, glider or other; every symbol still points the way it's heading.
- **Check every is now 5 to 15 seconds** (it was up to 120). Slower checks let a fast aircraft get too close between
  looks; a saved setting above 15 is used as 15.

## 1.7.2 (2026-11-10)

- **Easier on the SD card**: the status the dashboard reads changes on every check while aircraft are about, so
  it is now kept in memory instead of being written to the SD card each time. Only what must survive a reboot (each
  head's channel, and the shutters being held) is saved to the card, and only when it changes.

## 1.7.1 (2026-11-10)

- **Only selected playlists with none ticked now works like All scheduled shows.** Before, it checked while any
  playlist played, so unticking the last playlist while one was playing kept Air Defender checking.

- **Tidier playlist list in Settings**: no more big empty frame with only a few playlists (a long list still scrolls in a
  box), and each checkbox sits level with its name.

## 1.7.0 (2026-11-10)

- **Also check whenever FPP is playing** (Settings, When & where; off by default): checks during a single sequence
  or a playlist started by hand too. The heads close for the second or two until the first check answers, then open
  if the sky is clear, since a show started by hand gets no 2-minute head start. That hold is logged, but isn't
  counted as a time the heads closed.
- **Air Defender - Help** in FPP's Help menu: a quick start, what it can't see, and links to the README and to
  GitHub's forms for problems, ideas and new flight data services. Settings has the same "Request a service or
  feature" link. Air Defender itself sends nothing.
- **Turn the radar** so its top matches the way you face your display: press the lock beside Sky, drag it (or use
  the arrows), press the lock again to save. Locked by default so it can't be moved by accident.
- **Heading arrows**: aircraft that report a heading show as small arrows pointing the way they fly; the rest stay dots.
- **Backup for your own receiver**: with **Use a backup service** ticked (off by default), Air Defender asks adsb.fi
  if your receiver stops answering, and goes back to the receiver once it answers. The setting was called Use the
  other as a backup.
- **Still radar means idle**: the sweep stops and the radar fades while Air Defender isn't checking (standby,
  disabled or not running), and spins again once checking starts.
- **Check now is now Start tracking** (and Stop tracking), which says what it does. The FPP command keeps the name
  Air Defender: Check Now, so playlists that use it keep working.
- Checked against FPP 10.4.

## 1.6.1 (2026-11-01)

Second round of FPP's review.

- fppd no longer waits on Air Defender when it starts or reloads the plugin: the start runs in the background,
  and stopping also stops a start still under way.
- The update script asks fppd's API which FPP version is running, instead of looking inside FPP's code.
- Installing and uninstalling no longer ask for an FPPD restart: fppd loads and unloads the plugin itself.

## 1.6.0 (2026-10-31)

Changes from FPP's review for the plugin list.

- **Pages look like FPP's own.** Settings is built from FPP's setting helpers, in tabs like FPP's settings page:
  each setting saves as you change it (no Save button any more), with FPP's help icons. The dashboard uses FPP's
  styles and Bootstrap in light and dark; only the radar has styles of its own. Messages pop up the way FPP's do.
- **Started by fppd.** fppd starts the detection loop (and stops it) through the plugin's callbacks, also straight
  after an install or update, so it never runs under the web server. No restart is needed after installing.
- **Fix: a shutter could be held open over the show on FPP 10.0-10.2.** After fppd restarted during safety mode,
  releasing the heads asked fppd to delete overlays it no longer had, which those versions turn into a value of 255.
  Air Defender now only releases overlays set since fppd last started.
- **FPP's settings through its API:** the location, time zone, Player Mode and playlists come from FPP's API instead
  of its files, and the model list only from fppd (keeping the last good one when it can't answer). An FPP whose
  location was never set counts as having none, instead of using FPP's default in Colorado.
- **Location rounded:** the flight-data services get the show's location to about 1 km, with the search a mile
  wider to make up for it. Distances are still worked out from the exact location.
- **Less writing to the SD card:** the status file is written when something changes (and every 30 seconds), not
  every second.
- **A slow feed no longer looks like a stopped loop:** the dashboard says "Not running" only when the loop has
  really stopped, and a Remote closes its heads only when the Player says so or stops answering.
- **What it can't see:** the description, README, dashboard and help say plainly that Air Defender only sees aircraft
  that broadcast ADS-B, a little late, and doesn't replace your own obligations for sky-pointing beams and lasers.
- **The log is kept until Clear log** (the privacy block, help and README said 7 days, which FPP doesn't do).
- Only the listed flight-data services are ever used. A Reinstall from FPP 10.4 keeps a Remote's saved Player
  password. Removed code for settings from before 1.5.0.

## 1.5.0 (2026-10-28)

- **View log** on the dashboard (beside Clear log): when the heads were closed and opened, and tests, for Today,
  Yesterday or the Last 7 days, newest first, with how many times the heads closed. **Everything** shows the full log.
  It reads FPP's rotated copies too, and only when opened, so the dashboard stays light.

## 1.4.0 (2026-10-27)

- **Player and Remote:** the role uses FPP's own names (Master is now **Player**) everywhere: Settings, dashboard, log,
  help and README. Saved settings are unchanged.
- **Role follows FPP on a new install:** until it is saved, the role matches FPP's own Player Mode, so an FPP in
  Remote mode starts as a Remote. You can still change it, and Settings says when it no longer matches FPP's mode.
- README and help explain how a Remote follows its Player: it asks the Player's Air Defender once a second, so the
  Player needs no setting and MultiSync isn't involved.

## 1.3.0 (2026-10-27)

- **Your own ADS-B receiver:** new **Your receiver on your network** service, for a receiver on its own Pi (ADSB.im,
  PiAware, or readsb/dump1090 with tar1090). Enter its IP address; Test connection finds where it publishes its
  aircraft list (tar1090, SkyAware or port 8080) and Air Defender remembers it. Only home-network addresses are
  accepted, and the receiver is never sent your location.
- Receiver data more than 2 minutes old counts as the receiver not answering, so a stopped decoder can't look like an
  empty sky. This also applies to a receiver on the FPP itself (now labelled **Receiver on this FPP**).
- README: what you need for a receiver of your own, how to set it up and connect it, and what Test connection's
  messages mean. The command-line check takes `--receiver ADDRESS`.

## 1.2.1 (2026-10-26)

- Dashboard: shorter Standby messages ("Static Night isn't selected", "Waiting for a selected playlist"), and the role
  and mode (for example "Master · Selected playlists") moved to a line under the title, so the banner no longer
  crowds Check now.

## 1.2.0 (2026-10-26)

- **When to check** is now two clear choices: **All scheduled shows** (every scheduled show, as before) or **Only
  selected playlists** (only the playlists you tick, scheduled or started by hand). The playlist list is greyed out
  unless it's in use, and keeps your ticks.
- **Always** is gone: a saved Always reads as Only selected playlists with nothing ticked, which checks whenever a
  playlist plays. The old When playing setting is the same choice.
- Settings: the location and elevation sit under When to check, and the playlist list has the full height of the
  section beside them, in columns, so a long list fits.

## 1.1.0 (2026-10-26)

- New **Only these playlists** setting (Settings → When and where): tick the playlists that use your moving heads, and
  Air Defender checks only during those, so a late-night static show no longer keeps it checking. The dashboard's
  Standby says when a playlist that isn't ticked is playing. None ticked checks during every playlist, as before.
- Remote Falcon requests (and any playlist inserted into a show) keep Air Defender checking during a ticked scheduled
  show, because they play inside that show's schedule slot. Ticking Remote Falcon's playlist as well is recommended.

## 1.0.0 (2026-10-26)

First full release, tested on a live show: an FPP master sending DDP to a Falcon controller with the moving heads.
- Heads close over a playing sequence during a test and go back to the show when it ends.
- Checking starts 2 minutes before a scheduled show.
- After an FPPD restart during a test, the heads close again within seconds.
- Real aircraft coming into range close the shutters, and they reopen after the hold once the aircraft leaves.

No code changes since 0.10.0.

## 0.10.0 (2026-10-26)

Brought in line with FPP's plugin guidelines, ready for FPP's plugin list:
- **Light and dark:** the dashboard and settings follow FPP's theme. Light uses FPP's own colours; dark keeps the
  radar-scope green. Widths scale, so the pages fit a phone.
- **Log:** now `plugin-AirDefender.log` in FPP's logs folder, rotated by FPP (daily, 7 kept) instead of by Air
  Defender. The old log from earlier versions is left alone; delete it in File Manager → Logs.
- **Backup service off by default:** only the chosen service (adsb.fi) is sent anything unless you turn the backup
  on. A setting you already saved is kept.
- **Master's password:** moved out of the settings file into FPP's `plugindata` folder, readable only by the fpp
  user. A saved one is moved automatically. Uninstalling removes it and the log.
- **Paths:** FPP's folders are found the way FPP provides them, so a relocated media folder works. The loop's lock
  file is in the plugin folder, not `/tmp`.
- **Plugin card:** the description names every outside service and what it is sent.

## 0.9.6 (2026-10-26)

Ready for FPP's plugin list (FPP's plugin check now reports no findings):
- Talks to fppd through FPP's documented `/api/` address instead of fppd's internal port.
- Plugin Manager shows the Air Defender icon before install, not just after.
- An update asks for an FPPD restart, so changes to the Air Defender commands show up.
- The install script stops at the first error, and starting the loop no longer waits half a second when there is
  nothing to stop.

## 0.9.5 (2026-10-26)

- Fixed: on a fresh install the detection loop did not start until FPP was rebooted, and the dashboard said Not
  running. The install runs as root, so it created the log file owned by root; the loop runs as the fpp user and
  could not write to it, and the watchdog could not start it. The log is now given to the fpp user before the loop
  starts, and the loop runs even if its log cannot be written.
- The loop no longer takes an unreadable lock file for "already running" (it logs it and keeps retrying), and it
  starts without holding on to files or sockets left open by whatever started it.

## 0.9.4 (2026-10-26)

- New **Show elevation** setting: aircraft report their height above sea level, so Air Defender now subtracts your
  ground's elevation and the altitude limit means height above your show. **Look it up** fills it in from Open-Meteo
  for the location in use (FPP's or your own). Left at 0, nothing changes.
- The dashboard, radar, Test connection, log and command-line check show heights above the show once it is set.

## 0.9.3 (2026-10-26)

Fixes for a fresh install:
- Settings showed Air Defender as Enabled before anything was saved, while it was actually off (the dashboard said Disabled). It now starts off everywhere until you switch it on, so nothing is sent anywhere before then.
- Settings help now shows adsb.fi as the default service, and explains the backup option and the Remote's master password.
- A head typed into the empty first row was saved as Off unless its switch was turned on too. An empty row now switches itself on when you fill it in; a head you switch off on purpose stays off.

## 0.9.2 (2026-10-26)

- New radar-scope icon (shown on the plugin's card in FPP).
- The dashboard and settings use the icon's colours: radar greens, with orange for aircraft and safety, blue for tests, and red and yellow for problems.
- The dashboard's Sky radar is drawn like the icon, with a turning sweep (still for anyone whose system asks for reduced motion) and the distance limit marked inside the rim.

## 0.9.1 (2026-10-26)

- While on the backup flight-data service, the chosen one is now tried again every minute (was every 5 minutes), and Air Defender switches back as soon as it answers.
- The dashboard names both services while on the backup, for example "adsb.fi (backup: adsb.lol not answering)", so it is clear which one is chosen in Settings.

## 0.9.0 (2026-10-26)

First complete version, ready for live testing.

### Protection
- Closes each moving head's shutter with an FPP channel overlay while an aircraft is inside the distance and below the altitude limit, and hands the shutter back to the sequence afterwards. The DMX signal is never cut, since most fixtures hold their last values without it.
- Works for heads on FPP's own outputs (such as a Kulp's DMX port) and heads the master sends to over DDP or E1.31 (such as a Falcon).
- Holds the heads closed for a while after the aircraft leaves (default 30 seconds), and keeps them closed if the flight-data service stops answering while an aircraft was near.
- Optional "Close heads if feed is down" for stricter protection.
- Re-applies the shutter overlays every second, so they survive an fppd restart.
- A watchdog restarts the detection loop within seconds if it ever stops.

### When it checks
- Checks only during scheduled shows by default, starting 2 minutes before each one; or whenever FPP is playing; or always.
- "Check now" on the dashboard (or the Air Defender: Check Now command) checks outside show times for a set time, then turns itself off.

### Heads
- Pick each head by its model (uploaded from xLights by FPP Connect with Models set to All), or enter its start channel by hand; then the shutter's channel in the fixture and its closed value. Air Defender works out the FPP channel.
- Follows a head re-patched in xLights, and keeps protecting a head whose model was renamed or deleted.

### Master and Remote
- A Remote follows its master, including the master's tests, and closes its own heads if it loses the master for 5 seconds.
- Finds the master automatically, or uses an address you enter; supports a master with an FPP UI password.

### Flight data
- adsb.fi (default) and adsb.lol, each the other's automatic backup, or a local ADS-B receiver (never backed up by an online service).
- Test connection on the settings page.

### Dashboard and settings
- Dashboard with a status banner, Lite and Detailed views, a Sky radar, the heads' state, a test with countdown, and Last Event (safety on/off and tests only).
- Settings page in five sections with live hints and an unsaved-changes bar.
- FPP commands: Air Defender: Start Test, Stop Test and Check Now.
- The log keeps 7 days and can be cleared from the dashboard. Times follow FPP's time zone.
