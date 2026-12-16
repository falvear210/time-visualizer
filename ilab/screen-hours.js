// =============================================================================
// screen-hours.js -- the iLab screen's "on" hours.
//
// Outside SCREEN_ON..SCREEN_OFF (St. Louis time) the whole page is covered
// with plain black, so a glowing screen doesn't startle anyone walking past
// the dark iLab at night. Inside those hours the page shows as usual. It
// checks every 30 seconds, so it goes black and comes back on by itself.
//
// Used by:
//   - ilab/index.html (the iLab dashboard)
//   - math-next/fireplace.html, only when it's showing on the iLab
//     (?screen=ilab); it also pauses the video while the screen is black,
//     so the old iMac isn't decoding video all night.
//
// To test, add ?time=17:30 (or any HH:MM, 24-hour) to the address: the page
// then pretends it's that time.
//
// Written for old browsers too (the iLab screen is an old iMac).
// =============================================================================

// The hours the screen is on, 24-hour "HH:MM" St. Louis time. It's black
// from SCREEN_OFF until SCREEN_ON the next morning.
const SCREEN_ON = "07:30";
const SCREEN_OFF = "17:00";

const SCREEN_HOURS_CHECK_MS = 30 * 1000;
const SCREEN_HOURS_TIME_ZONE = "America/Chicago";

// "07:30" -> 450 (minutes since midnight)
function minutesFromHHMM(hhmm) {
  const pieces = hhmm.split(":");
  return parseInt(pieces[0], 10) * 60 + parseInt(pieces[1], 10);
}

// The time right now in St. Louis, as minutes since midnight -- or the
// pretend time from ?time=HH:MM when testing.
function minutesNowInStLouis() {
  const pretend = new URLSearchParams(location.search).get("time");
  if (pretend && /^\d{1,2}:\d{2}$/.test(pretend)) return minutesFromHHMM(pretend);

  const parts = new Intl.DateTimeFormat("en-US", {
    timeZone: SCREEN_HOURS_TIME_ZONE,
    hour12: false,
    hour: "2-digit",
    minute: "2-digit",
  }).formatToParts(new Date());
  const part = (type) => parseInt(parts.find((p) => p.type === type).value, 10);
  const hour = part("hour") % 24; // some browsers say "24" for midnight
  return hour * 60 + part("minute");
}

// True between SCREEN_ON (included) and SCREEN_OFF (not included).
function isScreenOnTime() {
  const now = minutesNowInStLouis();
  return minutesFromHHMM(SCREEN_ON) <= now && now < minutesFromHHMM(SCREEN_OFF);
}

// Covers the page with black outside the on-hours, and uncovers it inside
// them. Optional callbacks run when it changes:
//   startScreenHours({ onSleep: () => ..., onWake: () => ... })
// onSleep also runs right away if the page starts during the black hours.
function startScreenHours(callbacks) {
  callbacks = callbacks || {};

  // The black cover: on top of everything, hiding the mouse pointer too.
  const cover = document.createElement("div");
  cover.style.position = "fixed";
  cover.style.top = "0";
  cover.style.left = "0";
  cover.style.width = "100%";
  cover.style.height = "100%";
  cover.style.background = "#000";
  cover.style.cursor = "none";
  cover.style.zIndex = "2147483647"; // the highest there is
  cover.style.display = "none";
  document.body.appendChild(cover);

  let asleep = null; // unknown until the first check

  function check() {
    const shouldSleep = !isScreenOnTime();
    if (shouldSleep === asleep) return; // nothing changed
    asleep = shouldSleep;

    cover.style.display = asleep ? "block" : "none";
    if (asleep && callbacks.onSleep) callbacks.onSleep();
    if (!asleep && callbacks.onWake) callbacks.onWake();
  }

  check();
  setInterval(check, SCREEN_HOURS_CHECK_MS);
}
