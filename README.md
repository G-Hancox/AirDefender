# Air Defender

**Moving-head safety for Falcon Player (FPP): closes the shutters while low aircraft fly near your show.**

Updates, release notes and questions: the **[Air Defender Facebook group](https://www.facebook.com/groups/1148027754367289)**.

Bright moving heads and beams pointed at the sky can dazzle pilots. Air Defender watches live ADS-B flight data
for your location, and while an aircraft is close enough and low enough, it holds your moving heads' shutters
closed. When the sky is clear again, it hands the shutters back to your sequence.

> **Disclaimer:** Air Defender is an added safety aid only. It relies on aircraft broadcasting their position
> (**ADS-B**), which not all aircraft do (including many small planes, helicopters and drones), and the data is always
> a few seconds behind. It does not replace your own judgment or responsibility for your show.

For FPP 10 and later. What's new in each version: [CHANGELOG.md](CHANGELOG.md).

---

## How it protects your show

- While an aircraft is **inside your distance limit and below your altitude limit**, each enabled head's **shutter
  channel is held at its closed value** using an FPP channel overlay. FPP writes that value on every output frame,
  over whatever the sequence is doing, so it reaches the fixture however the channel is output: a Kulp's DMX port,
  a pixel cape, or E1.31/DDP to a Falcon or another controller.
- When the aircraft leaves, the heads stay closed for a short **hold** (30 seconds by default) so a plane on the edge
  of the area doesn't flash them on and off. Then the overlay is removed and **the sequence controls the shutter
  again**. Air Defender never forces a shutter open.
- **The DMX signal is never cut.** Most moving heads hold their last values when DMX stops, which could
  leave a beam frozen open, pointing up. Closing the shutter is the only way to know the fixture is dark.
- If the flight-data service stops answering while an aircraft was near, the heads stay closed until it answers
  again. (Turn on **Close heads if the feed is down** to close them on any outage.)
- If an aircraft **drops out of the flight data while it's inside your limits** (a low one in a coverage gap can
  vanish for a minute while it's still overhead), the heads stay closed until it would be outside on its last speed,
  heading and climb (at most 3 minutes), then the usual hold. One that was coming down is most likely landing, so it
  holds only until it would be on the ground (its height above the show over its descent rate) plus 20 seconds. The
  log and the Aircraft card say so. If it shows up
  again, it's handled as usual from there.
- The overlays are re-applied every second. fppd starts the detection loop when it starts (and stops it when it
  stops), so after an fppd restart the heads are held again within seconds, and a watchdog restarts the loop if it
  ever stops on its own.

## DeadZones (optional)

Closes a moving head's shutter while it points into an area you've marked out, such as a neighbour's window, the
road or a bedroom, and opens it again once the head has left. It is **off by default** and turned on in Settings, on
the **DeadZones** tab. It runs on its own switch, with aircraft checking (**Enable Air Defender**) on or off, so either
can be used alone. Plane safety works the same whether it's on or off. **Run DeadZones** picks when it checks:
**While a sequence is playing** (the default; FPP's Display Testing, test patterns and effects are left alone) or
**Always**.

- **Heads**: each head's pan, tilt and dimmer channels, range and slew (how fast it really turns). **Import models
  from xLights** on the Moving heads tab fills these in from your show folder.
- **Zones**: steer a head from the page with **Aim** (only while nothing is playing; the beam stays off until you press
  **Beam**), mark the corners of an area and finish the zone. The page has three cards: **Aim** (with a picture of the
  head seen from the front, which way it faces at rest, **Reverse** and **Reset**), the **Map** of that head's zones
  and tilt limits, and **Zones**, with tabs for the list, editable tilt limits, landmarks and Test. Also: tilt limits, **landmarks** to **Re-align** the zones next season if a head goes back up a little
  differently, **Test zones** (the head traces each outline), and **Export** / **Import** to back them up.
- **Check** (optional): plays your sequences through the DeadZones check, without the lights, and lists each moment a
  lit beam points into a zone, so you can tidy it up in xLights. DeadZones protects every sequence during the show
  whether or not you check it.

During the show, a small compiled part inside fppd looks at every frame just before it goes out and, while a head
(allowing for its slew) points into one of its zones, sets that frame's shutter channel to its closed value. It
changes nothing else, costs about a microsecond a frame, and writes nothing to the SD card. The dashboard's Moving
heads card shows **DeadZone** (the zone on hover) while it holds a head closed, and the DeadZones banner says which. If it ever hits an error it switches itself
off and says why; plane safety doesn't depend on it.

The compiled part is built on your FPP when Air Defender is installed or updated (a few seconds), and FPP rebuilds it
when FPP itself is upgraded. If it can't be built, everything except DeadZones works as before.

## Install

**From FPP's Plugin Manager (recommended)**

1. In FPP, open **Content Setup → Plugin Manager**.
2. Paste this into the plugin info URL box and press **Retrieve Plugin Info**:

   ```
   https://raw.githubusercontent.com/G-Hancox/AirDefender/master/pluginInfo.json
   ```

3. Review the privacy summary and press **Install**. FPP starts Air Defender straight away; no restart is needed.

**By hand (SSH)**

```bash
cd /home/fpp/media/plugins/
git clone https://github.com/G-Hancox/AirDefender.git
```

Then restart FPPD (FPP only runs plugins installed by hand once fppd starts again).

**Updating:** press **Update** for Air Defender in Plugin Manager. fppd reloads it and the detection loop restarts
with the new code by itself. **Release Notes** in Plugin Manager shows the changelog.

## Quick start

1. Open **Air Defender → Settings** (from the Content Setup menu, or the dashboard's Settings button).
2. **Air Defender:** switch it **On** (a new install starts off). **Role** starts out matching FPP's own mode:
   **Player** on the FPP that runs the show (see [Player and Remote](#player-and-remote) if you have FPP Remotes).
3. **Moving heads:** add each head. Pick its **model**, or choose **Manual** and enter its **start channel**
   from xLights, or press **Import models from xLights** and pick your xLights show folder: imported heads show as
   **Imported** with their channels locked (switch to Manual to change them), and **Reorder** puts them in the order
   you like. Then enter the **Shutter ch.**: the channel that blacks out the head, from its DMX chart. On a lamp head
   that's the shutter (for example 7) with its **closed** value (often 0). On an LED head, whose strobe channel has
   no closed value, use the **dimmer** with Closed 0. The import fills this in for you: the model's Shutter Channel,
   else its Dimmer Channel (or a channel named Dimmer) at 0; a head with neither comes in Off. The row shows the FPP
   channel it works out and whether it's the shutter or the dimmer, for example `ch 82454 · shutter`.
4. **Where & when:** press **Check it on a map** and make sure the pin is on **your show**, not just your town (see
   [Check your location](#check-your-location)). Then press **Look it up** beside **Show elevation** so heights are
   measured from your show.
5. **Flight data:** under **Compare services**, press **Ping** beside your service (marked *yours*, at the top). You should see how many planes it sees.
6. Open the **dashboard** and run a **Test**: the heads should close within a second and open again when the timer
   ends. (Settings save as you change them, like FPP's own settings pages.)

Every page has help behind FPP's **?** button.

## Settings

The settings page has seven tabs, in the order you'd set things up, like FPP's own settings. Each setting saves as you change it (a note pops up to
say so) and takes effect within a second; no restart is needed.

| Tab | What's there |
|---|---|
| **General** | Enable Air Defender; **Role** (Player or Remote, starting from FPP's own mode); on a Remote, the Player's address and UI password. |
| **Where & when** | The show location and its elevation, and **Check for aircraft during** (all scheduled shows, or only selected playlists) with the playlist list. |
| **Flight data** | The service (or your own receiver's address) and, beside it, how often to check; backups in your order, each with its own pace; **Close heads if the feed is down**; **API keys**; and **Compare services** to ping each one. |
| **Moving heads** | Up to 8 heads: name, model or manual start channel, the channel that blacks it out (shutter, or the dimmer on LED heads), closed value. |
| **Limits** | Distance (1 to 15 NM), altitude (ft), hold after the aircraft leaves, and Ignore areas. |
| **Predictive tracking** | Watch aircraft heading in and close the heads early for them (see [Predictive tracking](#predictive-tracking-optional-off-by-default)). |
| **DeadZones** | Optional: see [DeadZones](#deadzones-optional). |
| **Warnings & logs** | A tick for each FPP warning you want (see [FPP warnings](#fpp-warnings)), and **Debug logging** (see [Why the flight data missed](#why-the-flight-data-missed)). |

On a Remote, **General**, **Moving heads**, **DeadZones** and **Warnings & logs** are shown: the rest is set on the Player.

### Picking heads by model

To list your heads by name, upload your models from xLights: in **FPP Connect**, set the **Models** column to
**All** for the FPP and upload. (**Local** only includes models on that FPP's own outputs, so it leaves out heads on
a Falcon or other controller.) You can also add models by hand on FPP's **Pixel Overlay Models** page. FPP does not
create models for DMX fixtures by itself, and xLights changes spaces in model names to underscores.

Heads picked by model are looked up by name, so a head re-patched in xLights and uploaded again is followed
automatically. If a model is renamed or deleted, its row turns red and Air Defender keeps protecting the channel it
last found for it until you pick the model again.

### Check your location

**Don't trust the location until you've seen it on a map.** FPP's own location (the default) is often set roughly,
or worked out from your internet connection, and can be miles from your yard. Everything Air Defender decides is
measured from this point: which aircraft are within your distance, and the ground elevation that heights are
measured from. If it's off by a few miles, planes right over your show can count as outside your limits.

1. Open **Settings → Where & when** and press **Check it on a map**.
2. Zoom in: the pin should be on your property.
3. If it isn't, turn off **Use FPP's location** and enter your show's latitude and longitude. (In Google Maps,
   right-click your yard and click the numbers at the top of the menu to copy them.) Or fix the location in FPP's
   own settings.
4. Press **Look it up** again for **Show elevation**, so it matches the corrected spot.

### Show elevation

Aircraft report their height above sea level, not above your yard. Set **Show elevation** (feet above sea level) and
Air Defender subtracts it, so the altitude limit means height above your show: with the show at 800 ft and a 3,000 ft
limit, heads close for aircraft below 3,800 ft above sea level. This matters most on high ground; in Denver, at
5,300 ft, a 3,000 ft limit measured from sea level would never trigger.

**Look it up** fills it in for whichever location is in use (FPP's, or the one you entered) from Open-Meteo's
elevation data (Copernicus DEM, 90 m). It sends that location to api.open-meteo.com once, only when you press it. Left
at 0, heights are measured above sea level. The dashboard, radar, log and command-line check all show heights above
the show once it is set.

### When it checks

Air Defender only checks while there's a show to protect. Outside those times it is on **Standby**: it sends nothing
to the flight-data service and leaves the shutters to the show. It keeps checking for 10 seconds after a show seems to
stop, so the moment FPP switches songs (a Remote Falcon request going on, say) never lets the heads go.
**Check for aircraft during** (on **Where & when**) has two choices:

- **All scheduled shows** (the default): checks during every scheduled show, starting **2 minutes before** each one
  so the heads are already protected when the lights come on.
- **Only selected playlists:** tick the playlists that use your moving heads in the list beside it. Air Defender checks
  only while one of those plays, scheduled or started by hand, and from 2 minutes before a scheduled one. The rest (a
  static display that runs late into the night, say) leave it on Standby. With nothing ticked it works like **All
  scheduled shows**. A sequence started on its own isn't part of a playlist, so it isn't checked unless the box below is
  ticked. The list is hidden with **All scheduled shows**, and your ticks are kept.
- **Also check whenever FPP is playing** (off by default): also checks while anything plays that the choice above
  leaves out, such as a single sequence or a playlist started by hand. Checking starts as soon as FPP starts playing,
  so there is no 2-minute head start: the heads stay closed for the few seconds until the first check answers, then
  open if the sky is clear.

**Using Remote Falcon?** A viewer's request plays from Remote Falcon's own playlist, inserted into your show. With
**Only selected playlists**, tick Remote Falcon's playlist too. (During a selected scheduled show Air Defender keeps
checking through requests anyway, because they play inside that show's schedule slot.)

To test a sequence at another time, use **Manual tracking** on the dashboard's Test tab (30 minutes to 4 hours), or the
**Air Defender: Check Now** command. It stops by itself when the time runs out.

### Count aircraft on the ground (optional, off by default)

Normally an aircraft that reports being **on the ground** is skipped: it can't be in your beams. If you live right by
an airport and would rather have the heads shut before a plane takes off, tick **Count aircraft on the ground** on the
**Limits** tab. Then one that's on the ground inside your distance limit, taxiing or waiting on the runway, closes the
heads like any other (it shows as *on the ground* on the radar and in the log). Expect more closes. Ignore areas still
skip one that's parked or taxiing slowly inside an area. It only helps with aircraft a receiver can hear on the
ground: the online services often can't until they've climbed a little, while your own receiver nearby usually can.

### Predictive tracking (optional, off by default)

Flight data is a little behind: an online service is often 5 to 15 seconds behind, your own receiver about a second,
and Air Defender looks every few seconds on top of that. A plane at 150 knots covers about 0.4 NM in 10 seconds, so it
can already be inside your limit before the heads close. **Predictive tracking** (its own settings tab) works out, from
each aircraft's speed, direction and climb and how old its position is, whether and when it will be inside your limits.

- **Enable predictive tracking**: closes the heads early for an aircraft that will be inside before Air Defender's next
  look (at most 30 seconds ahead). **Can make closing more accurate**, especially with an online service, **but may give
  short closures** for aircraft that pass close by or turn away. **Never opens the heads early**: the all clear and the
  hold work exactly as before. Only aircraft moving 40 knots or more and sending their direction (a hovering
  helicopter changes direction too often).
- **Watch out to** (0.5 to 3 NM past your limit, default 2): how far out to start watching aircraft heading in, so you
  see them coming. It doesn't close the heads any earlier. Online services are asked for aircraft this much further out.
- **Show on the radar** (on by default): a dashed line from each aircraft heading in to a small ring where it would
  cross your limit (on Round, only once the aircraft is inside what the radar shows), dim while it's only watched, brighter once it's closing the heads early. The log says *heading in
  (Predictive tracking)*, with roughly when it will be inside. While it's closing the heads early, the top box just
  says which aircraft is heading in, and the Aircraft card says **Heading in · closing early** with a **Crossing**
  row (about how many seconds); once it's inside, the card goes back to the usual **Holding the heads closed**.
- **Tonight's count**: on a Player in Detailed view, a **Predictive tracking** box under Moving heads, dated with the
  show night, shows **Predicted** (times it closed the heads early), **Confirmed** (an aircraft really came in, with
  the share) and **False alarms** (nothing came in, with how long they lasted on average), zeros included so the box
  never changes size. Last event then takes the two boxes beside it. The count is kept in memory only (never written to the SD card), starts again at midnight each day (so the
  date always matches the calendar) and after a restart. With Predictive tracking off, the dashboard looks as it
  always has.
- A few sums per aircraft, in memory: no extra requests and nothing written.

### How often to check

**Check every**: the box beside your service, and beside each backup, sets how often it's asked. **Automatic** goes as fast as that service allows: **your own receiver** every second (it updates every second
and has no limit on asking), **adsb.fi** every 10 seconds (it allows more, but has had shaky moments), **OpenSky** every
8 (4,000 a day is about 9 hours), **airplanes.live**, **FlyItalyADSB** and **adsb.lol with a key** every 5, and
**adsb.lol without a key** every 30 (slow mode). Whichever is answering goes at its own pace, so a backup standing in
for your receiver goes at the backup's, and it's back to every second as soon as your receiver answers. Set one slower
if you like (2 to 3 seconds for your receiver on an older Pi running a big show, since reading its list of everything
it hears is the costly part): never faster than the service allows, and no slower than 15 seconds, so a fast aircraft
can't get too close between looks. A Check every set before 1.24 becomes the pace for your main service. The radar's status is written at most
every 2 seconds while aircraft move about (every 10 where it can't be kept in memory), however quick the check, so a
quick check adds no SD card wear.

### Ignore areas (optional, off by default)

If you live near an airport or a helipad, aircraft sitting there can close your heads: many don't send the "on the
ground" signal (Air Defender already ignores the ones that do), so a parked plane or a helicopter warming up looks like
an aircraft at about 0 ft. **Ignore areas**, on the **Limits** tab, lets you outline those places on a map.

An aircraft is ignored only while **all three** are true:

- it is **inside the outline**,
- it is **no higher than the area's ceiling** (100 ft by default, 25 to 200) above the ground there, and
- it reports its speed, and is **slower than the area's limit** (40 kt by default, 5 to 60; well under takeoff speed).

Anything taking off, landing, flying through or hovering above the ceiling still closes the heads, and an aircraft
that doesn't report its speed or height is never ignored. Ignored aircraft stay on the radar, greyed out; the log
notes each one when it starts being ignored, and again if it moves off or climbs; and the dashboard's footer says Ignore areas are on and what
they're ignoring.

To add one, tick **Use Ignore areas**, press **Add area** and click the corners around where aircraft park, taxi or
sit on the pad. Outline a little wider than the pavement: an aircraft's reported position is good to about 30 ft.
Only the part inside your distance limit (the dashed ring) matters. Then set the area's **ground height**: the best
way is to click an aircraft **parked** there on the map and press **Use its height as ground**. Aircraft report a GPS
height that can read about 100 ft off sea level; using a parked one's height cancels that out. **Look it up** works
too, from Open-Meteo, but may be off by that much. Up to 5 areas, each up to 10 NM across and 30 corners.

The map pictures come from OpenStreetMap and are loaded by your browser only while the editor is open; Air Defender
itself sends nothing. The areas are kept in `plugindata/AirDefender/ignore_areas.json`, written only when you save.

## Player and Remote

Air Defender's **Role** uses FPP's own names. On a new install it follows FPP's **Player Mode** (Settings → FPP
Settings), and the Settings page says whether it still matches; you can change it if your setup needs something else.

| Your setup | Air Defender role |
|---|---|
| One FPP running the show | **Player** |
| An FPP sending E1.31/DDP to a Falcon or other controller with the heads | **Player** on that FPP (it covers the controller) |
| A Player with FPP **Remotes** (Kulp boards, say) that have heads on their own outputs | **Player** on the Player, **Remote** on each Remote with heads |

**How a Remote follows the Player.** A Remote plays its own copy of the sequence on its own outputs, kept in time by
FPP's MultiSync, so the Player's overlays can't reach its heads. So the Remote's Air Defender **asks the Player's Air
Defender for its status once a second**, over your network through FPP's web server, and closes its own heads whenever
the Player is in safety mode, including the Player's tests. The Player needs no setting for this and doesn't need to
know the Remotes exist, and it doesn't depend on MultiSync. If a Remote can't get an answer for **5 seconds** (Player
off or unreachable, Air Defender missing there, its loop not running, or it set to Remote), it closes its heads until
the Player is back. Install Air Defender on every Remote that has heads; a Remote with no heads enabled does nothing.

A Remote finds its Player automatically from FPP's MultiSync list; enter the **Player FPP address** if there is more
than one Player on the network. If the Player has an FPP **UI password**, enter it as **Player's UI password** on the
Remote (it logs in as `admin`, over your local network). The password is kept in its own file in FPP's `plugindata`
folder that only the fpp user can read (not with the other settings, which FPP's backups and crash reports copy), and
is never shown on the page.

## The dashboard

The **status banner** at the top says where things stand:

| Banner | Meaning |
|---|---|
| **All clear** (green) | No aircraft inside your limits; the show controls the shutters. |
| **Safety active** (yellow) | The shutters are held closed, with the reason and when it started. |
| **Test running** (blue) | A test is closing the heads, with the time left. |
| **Standby** (grey) | No show on, so not checking; shows the next scheduled show. |
| **Can't check the sky** (red) | The flight-data service isn't answering. |
| **Disabled** (grey) | Air Defender is switched off in Settings. |
| **Not running** (red) | The detection loop isn't running. Restart FPPD or reboot. |

Choose **Lite** (refreshes every 5 seconds) or **Detailed** (every 2 seconds, adds a **Sky** radar of nearby aircraft
and every head's state). Your choice is remembered in that browser. The dashboard only asks FPP for anything while it
is open. **Radar shape** (Settings, General) draws the radar **Round** (the default) or to **Fill the card**: on a wide
screen that uses the empty space either side, with the rings and sweep carrying on to the corners, so you see a little
past your limit there. The card stays the same size either way. With **Aircraft tracks** ticked (Settings, General; off by default), the aircraft holding the heads closed leaves an orange
**track** on the radar (a dashed orange line: the last 5 minutes, up to where it is now), until the all clear. Only that aircraft has a track, so a busy sky stays readable: if another takes over, the old track clears and the new one starts. To fill those corners, the online services are asked
for aircraft out to 2.5 times your limit (Round asks for just past it, the lighter request); closing the heads still
only looks at your limits.

The radar's range rings are marked in nautical miles, at a round step for your limit, with the dashed yellow limit ring
last (brighter while an aircraft is inside it) (5 NM: 1, 2, 3, 4, 5; 10 NM: 2.5, 5, 7.5, 10). On the radar, aircraft that report a heading are small arrows pointing the way they fly (inside a ring for a
helicopter, hollow for a drone, balloon or glider); the rest are dots. Click one for its type, registration, height,
speed and a link to follow it on a live map. **This show** says how often you've had that aircraft: *seen 5 · closed 2
(7:41 PM, 8:15 PM)*. Seen counts each time it shows up on the radar (again once it's been gone 10 minutes); closed is
each time it closed the heads. It goes by the aircraft's ICAO code, so a new callsign is still the same plane. Kept in
memory only (never written to the SD card), and it starts again with each show and after a restart. To
match the radar to the way you face your display, press the lock beside **Sky**, drag the radar round (or use the
arrows), then press the lock again to save it.

- **Test** closes the heads for 5 seconds to 30 minutes so you can go outside and watch; a test on the Player also
  closes every Remote's heads.
- **Last Event** shows only safety turning on or off and tests. Everything else is in the full log.
- **View log** shows when the heads were closed and opened, and tests, for **Today**, **Yesterday** (handy when a show
  runs past midnight) or the **Last 7 days**, newest first, with how many times the heads closed. **Everything**
  shows the full log instead.
- **Emergency close** (on the right of the status banner) closes every moving head at once and holds them closed until you press **Open
  heads**, which asks first. It stays on through an FPPD restart or a reboot, and it overrides everything:
  tests, aircraft checks, show times, even Air Defender being switched off in Settings. Pressed on the Player, the
  Remotes close too (those with Air Defender switched on, since a switched-off Remote doesn't follow its Player). The banner turns red and says when and from where it was pressed, and the log records pressing
  and releasing it with the address it came from.
  - **Emergency close timer** (Settings, General; Player only, off by default): Emergency close still closes the
    heads at once, then asks how long. **Until I open them** is the default, like a thermostat hold, and is what
    stays if nothing is picked in 30 seconds or the box is closed; 1 to 10 minutes is the other choice. After
    the time is up the heads go back to normal and open unless Air Defender sees an aircraft (they aren't forced
    open). The banner counts down ("back to normal in 2:41"), with **Open heads** and **Keep closed** (cancels the
    timer). The end time survives a reboot, and if it passed while the FPP was off, the heads go back to normal at
    startup. The log records the start, any change and the end.
- **Cross-check with online** (on a Player, with your own receiver and Use a backup service ticked; on by default):
  once a minute, the backup service's planes against your receiver's, matched by ICAO address: inside your limits
  (your distance limit plus Predictive tracking's watch, your altitude limit plus 1,000 ft), and out to 25 NM in an
  upside-down cone (the further out, the higher a plane must be to count: 100 ft per NM above the show, so 2,500 ft
  at 25 NM, and ones low behind hills don't count against you). Your limits alone rarely hold enough planes to judge;
  filling in still only adds planes inside your limits' area. In the air and broadcasting their own position only. **Catching nearly all** (85%+
  over 5 minutes), **Missing some** (50 to 84%), **Missing many** (under half: the backup fills in the missing ones
  and FPP warns), or **Too few planes to tell**. Works from the first minute, whatever the traffic; the satellite
  dish beside the flight data line shows it (amber, red) and opens the counts. Nothing is saved.
- With your own receiver answering, the flight data line also shows how busy it is: **messages a second** it's
  decoding and how many **planes** it's tracking (heard in the last minute), like its own map shows. Read from the same
  answer, so it asks the receiver nothing extra.
- **Heads** (the tab beside Test) shows every head live: the shutter, dimmer, pan and tilt values FPP is sending it,
  and who's holding it (the show, Air Defender, DeadZones or Manual control). It keeps updating during a show. Press
  **Start manual control** and tick the heads to work (MH1, MH2 ... by their number in Settings; **All** ticks every one), and each button works all the ticked heads, while nothing is playing: shutter, dimmer, pan and tilt, **Centre**, and **Lamp on** /
  **Lamp off** for heads with lamp settings (Settings, Moving heads, Lamp: channel, on and off values, hold time).
  **Stop** (also beside the banner's "Manual control on" label, on every tab) asks first, gives every head back to the show and turns off lamps struck there. After 5 minutes without a
  press it asks "Are you still there?", and after 10 it stops by itself; a show starting stops it too (leaving
  lamps on). The shutter stays closed while Air Defender holds the heads, or while the head points into one of its
  DeadZones or past its tilt limit. Lamp on waits a few minutes after Lamp off (a hot lamp can't strike). Every press
  is logged. The live values come from the compiled part in fppd, like DeadZones.
- **Clear log** deletes the Air Defender log. Otherwise it keeps everything until FPP's own log rotation trims it,
  which only happens once it reaches 10 MB.

## FPP warnings

Air Defender can add a warning to FPP's **Status/Control → Status** page (FPP shows its warnings there), and it goes away by itself once it no longer applies.
Tick the ones you want on the **Warnings & logs** tab. On by default, because they mean the heads aren't protected:

- **No flight data for 2 minutes** during a show (on a Remote: **can't reach the Player for 2 minutes**). It says
  whether the heads are closed for it (**Close heads if the feed is down**).
- **Aircraft detection has stopped** (no check-in for 90 seconds).
- **DeadZones turned itself off** after an error, if you use it.
- **Your receiver is missing planes** (with Cross-check with online), with a tick for each: **Missing many** (on by
  default) and **Missing some** (off), either or both.

Off by default:

- **Aircraft closed the heads**: one warning from when an aircraft closes the heads until the all clear (not one per
  aircraft, and the words don't change, so a phone gets one notice per hold). Near an airport this can be often.
  Given by the Player only, so a Remote doesn't repeat it.

The flight data warning is only given during show times; detection stopped and DeadZones off can come at any time,
since they mean nothing is watching. Apps that pass on FPP's warnings, such as **FPPMon**, can send them to your
phone, with nothing to set up in Air Defender. It needs the compiled part
built at install (the same one DeadZones uses); without it there are no warnings, and the dashboard still shows
everything.

## FPP commands

Available in playlists, schedules and command presets:

- **Air Defender: Start Test** (seconds): like Test on the dashboard.
- **Air Defender: Stop Test**: ends a running test.
- **Air Defender: Check Now** (minutes, 5 to 720; 0 ends it): tracks aircraft outside show times, like Manual tracking on the dashboard's Test tab. (It keeps its old name so playlists that use it keep working.)
- **Air Defender: Emergency Close** (On, Off or Toggle): the same as the dashboard's Emergency close button. On a
  Pi you can wire a real button to it with FPP's GPIO inputs.

## Flight data

Air Defender asks a free community ADS-B service for the aircraft near your show:

| Service | Limits | Notes |
|---|---|---|
| **adsb.fi** (default) | Published: 1 request a second | Personal, non-commercial use. Data from [adsb.fi](https://adsb.fi). |
| **airplanes.live** (feeders only) | Published: 1 request a second | Since August 2026 it only answers people who feed it a receiver; everyone else gets HTTP 403. Personal, non-commercial use. Data from [airplanes.live](https://airplanes.live). |
| **adsb.lol** | Published: 500 a day per address without a key; 7,200 with a free feeder key | Without a key, while adsb.lol is used (as the service, or as the backup standing in) Air Defender checks it every 30 s with Predictive tracking on, watching 3 NM past your limits, so the 500 last a show night (over 4 hours); it counts them, and if they still run out the backup takes over. A plane that takes off or shows up close by can take up to 30 s to be seen. A key goes under **API keys** (tick it, then **adsb.lol key**; from [adsb.lol/mmb](https://www.adsb.lol/mmb); feeding adsb.lol a receiver gets the 7,200 one). Data from [adsb.lol](https://adsb.lol) under the ODbL. |
| **FlyItalyADSB** (free key) | Published: 30 a minute and 300,000 a month per key | Worldwide, started in Italy. Needs its free key (by email in seconds from [flyitalyadsb.com](https://flyitalyadsb.com/en/dati/api/)): tick **API keys** and enter it. Data from [FlyItalyADSB](https://flyitalyadsb.com) under CC BY-SA 4.0. |
| **OpenSky** (free account) | Published: 4,000 credits a day (8,000 if you feed it); a show's area costs 1 | Best covered in Europe and North America. Needs a free account's API client: on your [OpenSky](https://opensky-network.org) Account page create one, then tick **API keys** and enter its client ID and secret. Over 11 hours checking every 10 s. Data from the OpenSky Network, for non-commercial use. |
| **Your receiver on your network** | None | Your own ADS-B receiver on another Pi; nothing goes to the internet. See below. |

**Compare services** (at the bottom of Flight data) asks each service once from your FPP, with **Ping**, or all of them with
**Ping all**: how long it took to answer, how far behind its positions are, and how many planes it sees around your
show. It's the quickest way to see which service covers your area best; nothing is saved.

Turn on **Use a backup service** (it is off until you do, since it means a backup service is also sent your
location) and, if the chosen one refuses, limits or doesn't answer, Air Defender asks the backups in the same check,
so there's no gap. **First backup** and **Second backup** (under it) set which, and in what order. **Automatic** (the
default): adsb.fi and adsb.lol back each other up; airplanes.live and your own receiver fall back on adsb.fi, then
adsb.lol (airplanes.live is never an automatic backup, since it only answers feeders). Pick your own to use any of the
services, airplanes.live if you feed it, or FlyItalyADSB or OpenSky with their key; one that needs a key is skipped
until it has one. A service that refuses
(HTTP 403) isn't asked again for 30 minutes: you keep
your receiver's speed and low-level coverage, with the internet as a safety net if its power, SD card or Wi-Fi fails.
The chosen one is always asked first: a quick miss is asked again at once, and if it still doesn't answer, a backup
is used for that one check only (an online service that hasn't answered in 4 seconds counts as a miss). If none of
them answers and the chosen one timed out, it is asked once more on a fresh connection (a hang is usually gone a second later). Once it has
missed 3 of its last 5 checks, Air Defender stays on the backup; it asks
the chosen one every 20 seconds and goes back once it answers twice in a row, so it gets back quickly without
bouncing back to one that keeps dropping out. With the backup off, your own
receiver never sends anything to an online service.

The number of requests is your check interval over the time it checks: at 10 seconds, about 1,800 for a 5-hour show
night. The settings page shows the estimate as you change it.

**airplanes.live** only answers people who feed it a receiver (since August 2026; anyone else gets HTTP 403). Pick it
only if your own receiver feeds airplanes.live; otherwise stay on adsb.fi.

### Why the flight data missed

When a service doesn't answer, the log says why, in a few words: **timed out after 4 s**, **too many requests (HTTP
429)**, **HTTP 521 (its server isn't answering Cloudflare)**, **name lookup failed (DNS)**, **connection refused**,
and so on. You see it when it matters: a switch to the backup, and when no service answered, with why each one missed
(*No service answered (adsb.fi: timed out after 4 s; adsb.lol: too many requests (HTTP 429))*). Every
10 minutes, only if anything missed, one line sums it up:

> *Flight data, last 10 min: adsb.fi missed 18 (14 timed out after 4 s, 4 HTTP 521); adsb.lol missed 3 (3 too many
> requests (HTTP 429)); the heads closed 1 time because no service answered.*

For more, **Debug logging** on the **Warnings & logs** tab has **Detailed feed logging**: every missed answer is logged
as it happens, with why. Pick 1 hour, until noon tomorrow or 24 hours; it turns itself off then, so it can't be left
writing to the SD card all season, and the dashboard's Sky box says **detailed logging** while it's on.

### Using your own ADS-B receiver

A receiver at your house hears the aircraft near your show directly, including low ones that the community services'
volunteer receivers can miss. It needs no internet, has no request limits, and nothing is sent anywhere: the
receiver lists every aircraft it hears and Air Defender works out which are near the show.

**What you need**

- **A Raspberry Pi of its own** (a Pi 3B+, 4, 5 or Zero 2 W), with a microSD card and power supply. Keep it separate
  from your FPP: decoding radio takes CPU your show needs.
- **A USB radio for 1090 MHz:** an RTL-SDR stick, such as a FlightAware Pro Stick or an RTL-SDR Blog V3/V4.
- **A 1090 MHz antenna** and cable. Higher and clearer is better: outdoors on a roof or pole hears farthest, but even
  one indoors by a window hears low aircraft within a few miles.

**Software (pick one)**, and follow its own setup guide until you can see aircraft on its map in your browser:

- [ADSB.im](https://adsb.im): a ready-made Pi image with a web setup page. The easiest.
- [PiAware](https://www.flightaware.com/adsb/piaware/): FlightAware's Pi image, with its SkyAware map.
- Any Pi running readsb or dump1090-fa with tar1090.

**Connect it to Air Defender**

1. Find the receiver Pi's IP address (on your router's device list, or the receiver's own setup page). Reserving that
   address for it in your router stops it changing.
2. In **Settings → Flight data**, set **Service** to **Your receiver on your network** and enter the IP address in
   **Receiver address**, for example `192.168.1.50` (add `:port` if your receiver uses one).
3. Press **Ping** beside it under **Compare services**. It finds where the receiver publishes its aircraft list (tar1090, SkyAware or port 8080)
   and shows `OK · N aircraft nearby · reading http://…`.

A name like `adsb-feeder.local` works too. Air Defender remembers the IP that name points to (shown under Receiver
address), and if the name ever can't be looked up, usually because the router is down while the receiver is still
running on your switch, it reads the receiver at that IP instead and logs it once. Saved only when the IP changes.

Air Defender only accepts addresses on your home network. If the receiver's decoder stops while its web page keeps
running, its data goes stale: Air Defender notices after 2 minutes and treats it like a feed that isn't answering.
Turn on **Close heads if the feed is down** if you want the heads closed whenever that happens: once nothing has
answered for 15 seconds, so one missed check doesn't flash them.

| Ping says | What to do |
|---|---|
| Can't reach the receiver | Check the Pi is on and on the network, and the address is right. |
| No aircraft data found at the usual places | Enter the full address of its `aircraft.json` (open the receiver's map and look for `data/aircraft.json`). |
| The receiver's data is N min old | Its decoder stopped, or its clock is wrong. Restart the receiver. |
| Not on your home network | Use the receiver's local IP address (usually 192.168.x.x or 10.x.x.x). |

A receiver installed on the FPP itself isn't recommended: decoding takes CPU from the show, and the FPP's box is
usually a noisy spot for an antenna. If you have one, pick **Your receiver on your network** and enter `localhost`
(1.24 took out the separate Receiver on this FPP choices; one already saved is read that way by itself).

## Privacy

- Your **show's location**, rounded to about 1 km, and search radius go to the flight-data service you pick
  (adsb.fi, airplanes.live, adsb.lol, or nowhere with your own receiver), only while Air Defender is checking. Air Defender works
  out each aircraft's distance from your exact location itself. The search radius is your distance limit plus 1 NM, or
  2.5 times the limit plus 1 NM with **Radar shape** set to **Fill the card** (so its corners show real traffic); only
  the radar uses anything past your limit. Your own receiver is only asked for its aircraft list.
- Pressing **Look it up** beside Show elevation, or in an Ignore area, sends that location once to api.open-meteo.com.
- With the **Ignore areas** editor open, your browser loads map pictures of the area you're looking at from
  OpenStreetMap (tile.openstreetmap.org). Air Defender itself sends nothing. So the map can show, installing adds
  tile.openstreetmap.org to the sites FPP's pages may load images from (FPP's `ManageApacheContentPolicy.sh`);
  uninstalling takes it off again.
- A Remote asks its Player for its status over your local network, with the Player's UI password if you entered one.
- The log (`plugin-AirDefender.log` in FPP's logs folder) records the callsigns, distance and height of low aircraft
  that passed near your show. It is kept **until you press Clear log** on the dashboard (FPP only rotates plugin
  logs once they reach 10 MB, which this one takes a very long time to do).
- Nothing is sent anywhere until you switch Air Defender on, except when you press **Ping** or **Look it up**
  in Settings, which send the location once to the service they test or ask. The backup service and the elevation lookup are off
  until you use them.
- Uninstalling removes the log, the saved Player password, your DeadZones zones and your Ignore areas (a Reinstall
  keeps them, so nothing needs entering again).
- Air Defender runs a background process while FPP is running, and holds the shutter channels you list while
  aircraft are near or during a test.
- With **DeadZones** on (off by default), a compiled part built at install runs inside fppd and closes a head's
  shutter in each frame while it points into an area you marked. **Import models from xLights** reads your xLights
  files in your browser only; nothing is sent anywhere.

The full disclosure is in `pluginInfo.json` and is shown by Plugin Manager before you install or update.

## Troubleshooting

Start with the dashboard banner and **Last Event**; the full log (**Content Setup → File Manager → Logs →
plugin-AirDefender.log**) explains every change.

| You see | What to do |
|---|---|
| **Not running** | Restart FPPD (or reboot). If it keeps happening, the log shows why the loop stopped. |
| **Can't check the sky** / "No answer from the ADS-B feed" | Check the FPP has internet access. Try **Ping** under Compare services, or another service. |
| "refused the request (HTTP 403)" or "(HTTP 429)" | The service is refusing or limiting requests. Turn on **backup**, set a slower **Check every** for it, or switch service. |
| "No show location" | Set the location in FPP's settings, or turn off **Use FPP's location** and enter one. |
| Aircraft right overhead aren't counted, or the radar looks wrong | The show location is probably off. Press **Check it on a map**; see [Check your location](#check-your-location). |
| A head's row is red: "Model not found" | The model was renamed or deleted in xLights. Pick it again; until then the last channel is still protected. |
| Heads don't close during a test | Check each head is **On**, the **FPP channel** shown matches the shutter channel, and the **closed** value is right for the fixture. |
| **Standby** when you expected checking | No scheduled show is on, or the playlist playing isn't ticked. Use **Manual tracking** (Test tab), or change **Check for aircraft during**. |
| A Remote says "Lost the Player" | Check the Player is on, has Air Defender set to Player, and the address is right. If it says the Player has a UI password, enter it on the Remote. |
| The dashboard says "FPP refused the shutter channels" | fppd isn't accepting overlays; restart FPPD. |

**Command-line check** (over SSH): asks the flight-data service once with your saved settings and lists every
aircraft, marking those inside your limits.

```bash
php /home/fpp/media/plugins/AirDefender/scripts/airdefender_check.php
```

Options `--url`, `--lat`, `--lon`, `--distance`, `--altitude` and `--elevation` override the saved settings. Exit code: 0 clear,
1 an aircraft is inside the limits, 2 could not check.

## Questions, problems and ideas

[Report a problem, suggest a feature, or ask for a flight data service](https://github.com/G-Hancox/AirDefender/issues/new/choose)
on GitHub. **Air Defender - Help** in FPP's Help menu links there too.

For news, release notes and quick questions, join the **[Air Defender Facebook group](https://www.facebook.com/groups/1148027754367289)**: updates are posted
there first.

## How it works (for developers)

| Piece | File |
|---|---|
| Detection loop: reads settings every second, checks the feed, decides, holds or releases the overlays | `scripts/airdefender_loop.php` |
| Watchdog that keeps the loop running; fppd starts and stops it (through the compiled part when it's built, else through the lifecycle callbacks) | `callbacks.sh`, `scripts/airdefender_supervise.sh`, `scripts/airdefender_start.sh`, `scripts/airdefender_stop.sh` |
| DeadZones, inside fppd: the per-frame check, its settings file, Check my sequences, and its routes (`/api/plugin-apis/AirDefender/deadzones`, `.../deadzones/check`) | `src/AirDefenderPlugin.cpp`, `src/DeadZonesCore.h`, `src/DeadZonesConfig.h`, `src/DeadZonesCheck.h`, `Makefile`, `scripts/build_deadzones.sh`; tests in `tests/` |
| FPP warnings (feed down, detection stopped, DeadZones off, aircraft closed the heads), from the loop's `state.json` and the plugin settings | `src/AdWarnings.h` (which warnings), `src/AirDefenderPlugin.cpp` (adds and removes them); tests in `tests/warnings_test.cpp` |
| DeadZones zones and aiming (writes `deadzones.json` for the compiled part when settings change) | `scripts/airdefender_deadzones.php`, `scripts/airdefender_aim.php` |
| Radar tracks: where each aircraft that held the heads has been, until the all clear | `scripts/airdefender_tracks.php` |
| Predictive tracking: aircraft heading into the limits, and when | `scripts/airdefender_predict.php` |
| Ignore areas: which aircraft are parked in an area, the log lines, and saving areas; the map editor's code (Leaflet 1.9.4, BSD licence), loaded only when the editor opens | `scripts/airdefender_ignore.php`, `www/lib/leaflet/` |
| Shutter overlays (`PUT /api/overlays/range/<ch>`, FPP's proxy to fppd) | `scripts/airdefender_controller.php` |
| Heads by model or manual channel | `scripts/airdefender_models.php` |
| Flight-data services, backup, fetching and parsing | `scripts/airdefender_feeds.php`, `scripts/airdefender_adsb.php` |
| Your own receiver: address check, finding its data, stale-data check | `scripts/airdefender_receiver.php` |
| Which playlists count, and FPP's schedule | `scripts/airdefender_playlists.php`, `scripts/airdefender_time.php` |
| Tests, Manual tracking, Emergency close, Last Event, log | `scripts/airdefender_test.php`, `scripts/airdefender_status.php` |
| Where the status file lives (memory, or the plugin folder) | `scripts/airdefender_statefile.php` |
| HTTP requests with their status (fopen and `stream_get_meta_data`, no `$http_response_header`) | `scripts/airdefender_http.php` |
| Atomic file writes and the lock every test / manual-tracking change is made under | `scripts/airdefender_files.php` |
| FPP's folders (media, logs, config), found the way FPP provides them | `scripts/airdefender_paths.php` |
| FPP's settings and playlists, through its API | `scripts/airdefender_fpp.php` |
| The plugin's version, from `VERSION` | `scripts/airdefender_version.php`, `VERSION` |
| The Player's UI password (on a Remote), in `plugindata/AirDefender/` (0600) | `scripts/airdefender_secret.php` |
| Command-line check (asks the flight-data service once) | `scripts/airdefender_check.php` |
| FPP commands (Start Test, Stop Test, Check Now, Emergency Close) | `commands/descriptions.json`, `commands/test_start.sh`, `commands/test_stop.sh`, `commands/check_now.sh`, `commands/emergency.sh`, `scripts/airdefender_test_cli.php` |
| Dashboard and its endpoint | `www/index.php`, `www/test_api.php` |
| Settings page, built from FPP's setting helpers | `www/settings.php`, `settings.json` |
| Help behind FPP's **?** button | `help/www/index.php`, `help/www/settings.php` |
| Help menu page (quick start, links) and GitHub request forms | `www/help.php`, `.github/ISSUE_TEMPLATE/` |
| Status a Remote reads from its master | `www/master_status.php` |
| FPP's menu entries and page loader | `menu.inc`, `plugin.php` |
| Install, update and uninstall hooks; release notes for Plugin Manager | `scripts/fpp_install.sh`, `scripts/fpp_upgrade.sh`, `scripts/fpp_uninstall.sh`, `scripts/fpp_releasenotes.sh` |
| fppd start and stop hooks | `scripts/preStart.sh`, `scripts/postStart.sh`, `scripts/postStop.sh` |
| Plugin Manager listing and privacy section, and FPP's schema for it | `pluginInfo.json`, `pluginInfo.schema.json`, `icon.png`, `icon.svg` |
| Tests (no FPP needed; how to run each is at the top of the file) | `tests/test_state_race.php`, `tests/test_zones_race.php`, `tests/test_ignore_areas.php`, `tests/test_emergency.php`, `tests/test_settings_page.php`, `tests/test_feed_radius.php`, `tests/test_tracks.php`, `tests/test_show_slots.php`, `tests/test_predict.php`, `tests/deadzones_core_test.cpp`, `tests/deadzones_check_test.cpp`, `tests/deadzones_config_test.cpp`, `tests/deadzones_sample.json` |
| The plugin's API routes, for FPP's API page | `apiDocs.json` |
| How DeadZones was planned and built, step by step | `docs/DEADZONES_PLAN.md` |
| Docs, licence, release notes, git ignore list | `README.md`, `LICENSE`, `CHANGELOG.md`, `.gitignore` |

Runtime files written on the device (not in git): `heads.json`, `test.json`, `override.json`, `emergency.json`,
`loop.lock` and `state.lock` in the plugin folder, `plugin-AirDefender.log` in FPP's logs folder, and the Player's password in
`plugindata/AirDefender/`. The status the dashboard reads, `state.json`, and its "Last event" line, `last_event.json`, are kept in memory
(`/dev/shm/AirDefender/`, or the plugin folder where that can't be used): `state.json` is written when something in it
changes (at most every 2 seconds while aircraft move about) and every 30 seconds; after a reboot "Last event" is empty
until the next one (the log keeps the history).
`heads.json` holds only what must survive a reboot and is written only when it changes, to spare the SD card.
DeadZones keeps `deadzones.json` and `zones.json` in `plugindata/AirDefender/` (or the plugin folder), written only
when you change them, and Ignore areas keeps `ignore_areas.json` there too; what's being aimed is in memory (`/dev/shm/AirDefender/aim.json`). The pages use FPP's styles and Bootstrap, so they follow FPP's light and dark themes.

## Credits

Created by **G Hancox**, built with **Claude** (Anthropic).

## License

Copyright (C) 2026 G Hancox.

GNU General Public License v2. See [LICENSE](LICENSE).
