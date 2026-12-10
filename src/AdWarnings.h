/*
 * Air Defender - Copyright (C) 2026 G Hancox. Licensed under the GNU GPL v2; see LICENSE.
 *
 * Which FPP warnings Air Defender should be showing right now. FPP shows its
 * warnings on its Status page, and apps that watch FPP (such as FPPMon)
 * can pass them on to a phone. Each is a tick on the Warnings tab. Receiver
 * health (your own receiver drowned out or weak) is on by default too. Three mean
 * the heads aren't being protected (on by default); no flight data warning
 * outside show times (detection stopped, or DeadZones off, count at any time:
 * nothing is watching). The fourth, an aircraft holding the heads closed, is
 * off by default: one warning from when they close until the all clear, with
 * the same words throughout, so a phone gets one notice per hold.
 *
 * No FPP here, so it can be tested on its own (tests/warnings_test.cpp). The
 * plugin feeds it what it reads every few seconds and adds or removes FPP
 * warnings to match what it returns.
 */
#ifndef AIRDEFENDER_WARNINGS_H
#define AIRDEFENDER_WARNINGS_H

#include <istream>
#include <string>
#include <vector>

namespace airdefender {

/* What the plugin read this time round. Times are in seconds. */
struct AdWarnInput {
    long long now = 0;
    bool warnFeed = true;        // which warnings are wanted (the Warnings tab)
    bool warnLoop = true;
    bool warnDz = true;
    bool warnAircraft = false;
    bool warnReceiver = true;
    bool adEnabled = false;      // the "Enable Air Defender" setting
    long long loadedAt = 0;      // when the plugin started (the loop gets time to start)
    bool stateFound = false;     // the loop's status file exists
    long long stateTime = 0;     // when the loop last wrote it (it does at least every 30 s)
    bool checking = false;       // the loop should be checking for aircraft now
    bool remote = false;         // this FPP is a Remote (it asks the Player, not a flight feed)
    bool feedError = false;      // the flight feed isn't answering (Player)
    bool playerLost = false;     // can't reach the Player (Remote)
    bool closedForFeed = false;  // "Close heads if the feed is down" has closed them
    bool dzOn = false;           // DeadZones turned on in the settings
    bool dzFailed = false;       // DeadZones switched itself off after an error
    bool aircraftHold = false;   // the Player's heads are closed for an aircraft (near, holding, or feed down while one was near)
    std::string rxStatus;        // Receiver health (state.json rxHealth.status): "drowned", "weak", ... ("" not in use)
    bool rxHelper = false;       // an online service is filling in meanwhile
};

/* The loop's reasons (state.json "reason") that mean an aircraft has the heads closed. */
inline bool adAircraftReason(const std::string& r) {
    return r == "aircraft" || r == "hold" || r == "feed-hold";
}

/* The settings it needs, from FPP's plugin settings file (lines like: key = "value"). */
struct AdWarnSettings {
    bool warnFeed = true;     // a tick that was never saved keeps its default
    bool warnLoop = true;
    bool warnDz = true;
    bool warnAircraft = false;
    bool warnReceiver = true;
    bool adEnabled = false;
    bool dzOn = false;
};
inline AdWarnSettings adParseSettings(std::istream& f) {
    AdWarnSettings out;
    std::string line;
    auto trim = [](std::string& t) {
        size_t a = t.find_first_not_of(" \t\r\""), b = t.find_last_not_of(" \t\r\"");
        t = a == std::string::npos ? "" : t.substr(a, b - a + 1);
    };
    while (std::getline(f, line)) {
        size_t eq = line.find('=');
        if (eq == std::string::npos) { continue; }
        std::string key = line.substr(0, eq), val = line.substr(eq + 1);
        trim(key); trim(val);
        bool on = val == "1" || val == "true" || val == "on";
        if (key == "warnFeedDown") { out.warnFeed = on; }
        else if (key == "warnLoopStopped") { out.warnLoop = on; }
        else if (key == "warnDeadZones") { out.warnDz = on; }
        else if (key == "warnAircraft") { out.warnAircraft = on; }
        else if (key == "warnReceiver") { out.warnReceiver = on; }
        else if (key == "enabled") { out.adEnabled = on; }
        else if (key == "deadZonesEnabled") { out.dzOn = on; }
    }
    return out;
}

class AdWarnings {
public:
    static constexpr int LOOP_STALE_SEC = 90;   // three missed check-ins
    static constexpr int FEED_DOWN_SEC = 120;
    static constexpr int START_GRACE_SEC = 120; // after fppd starts, before "stopped" is said

    static const std::string& loopStopped() {
        static const std::string s = "Air Defender: aircraft detection has stopped, so heads aren't protected from "
                                     "aircraft. Restart FPPD; if that doesn't help, reinstall Air Defender.";
        return s;
    }
    static const std::string& feedDown() {
        static const std::string s = "Air Defender: no flight data for 2 minutes, so heads aren't protected from aircraft.";
        return s;
    }
    static const std::string& feedDownClosed() {
        static const std::string s = "Air Defender: no flight data for 2 minutes. Heads are closed until it answers.";
        return s;
    }
    static const std::string& playerLost() {
        static const std::string s = "Air Defender: can't reach the Player for 2 minutes, so this FPP's heads aren't "
                                     "protected from aircraft.";
        return s;
    }
    static const std::string& aircraftClosed() {
        static const std::string s = "Air Defender: an aircraft is near, so the moving heads are closed until the all clear.";
        return s;
    }
    static const std::string& rxDrowned() {
        static const std::string s = "Air Defender: your ADS-B receiver is drowned out by interference, so it misses "
                                     "planes further out.";
        return s;
    }
    static const std::string& rxDrownedHelped() {
        static const std::string s = "Air Defender: your ADS-B receiver is drowned out by interference. An online "
                                     "service is filling in the planes it misses.";
        return s;
    }
    static const std::string& rxWeak() {
        static const std::string s = "Air Defender: your ADS-B receiver is hearing far fewer planes than usual. Check "
                                     "its antenna cable and dongle.";
        return s;
    }
    static const std::string& dzFailed() {
        static const std::string s = "Air Defender: DeadZones turned itself off after an error (see the DeadZones tab).";
        return s;
    }

    /* The warnings that should be showing now. Remembers when a feed problem started, so call it every few seconds. */
    std::vector<std::string> update(const AdWarnInput& in) {
        std::vector<std::string> out;
        // Worked out whatever is wanted (so a feed problem's 2 minutes keep counting), then filtered.
        if (in.warnDz && in.dzOn && in.dzFailed) {
            out.push_back(dzFailed());
        }
        if (!in.adEnabled) {
            problemSince = -1;
            return out;
        }
        bool fresh = in.stateFound && in.now - in.stateTime <= LOOP_STALE_SEC;
        if (!fresh) {
            problemSince = -1;
            if (in.warnLoop && in.now - in.loadedAt >= START_GRACE_SEC) {
                out.push_back(loopStopped());
            }
            return out;
        }
        // Only from status written since the plugin started: after FPPD restarts, the file left from before
        // can still say "aircraft" for the few seconds until the loop writes a new one.
        if (in.warnAircraft && !in.remote && in.aircraftHold && in.stateTime >= in.loadedAt) {
            out.push_back(aircraftClosed());
        }
        // Receiver health: only while checking, and when the flight data is answering (no data says so already).
        if (in.warnReceiver && !in.remote && in.checking && !in.feedError) {
            if (in.rxStatus == "drowned") {
                out.push_back(in.rxHelper ? rxDrownedHelped() : rxDrowned());
            } else if (in.rxStatus == "weak") {
                out.push_back(rxWeak());
            }
        }
        bool problem = in.checking && (in.remote ? in.playerLost : in.feedError);
        if (!problem) {
            problemSince = -1;
            return out;
        }
        if (problemSince < 0 || in.now < problemSince) {
            problemSince = in.now;
        }
        if (in.warnFeed && in.now - problemSince >= FEED_DOWN_SEC) {
            out.push_back(in.remote ? playerLost() : in.closedForFeed ? feedDownClosed() : feedDown());
        }
        return out;
    }

private:
    long long problemSince = -1;
};

}   // namespace airdefender

#endif
