// =============================================================================
// fireplace-config.js -- reads fireplace.txt, the one file that says WHICH
// video the fireplace plays, on WHICH screens and on WHICH days.
//
// Used by three pages:
//   - math-next/index.html (the math office TV, ?tv=1) and ilab/index.html
//     (the iLab screen): on a fireplace day, they switch over to
//     math-next/fireplace.html.
//   - math-next/fireplace.html: plays the video, and switches the screen back
//     to its dashboard once the fireplace days are over.
//
// fireplace.txt looks like this ("#" lines are comments):
//   video:   https://www.youtube.com/watch?v=UraL4IEcu-o
//   screens: ilab, math
//   from:    2026-12-16
//   until:   2027-01-01
//
// Written for old browsers too (the iLab screen is an old iMac): no
// optional chaining (?.), no newer date-formatting shortcuts.
// =============================================================================

// fireplace.txt sits next to THIS script, in math-next/. Work out its address
// from the script's own address, so the iLab page (in ilab/) finds it too.
const FIREPLACE_CONFIG_URL = new URL("fireplace.txt", document.currentScript.src).href;
const FIREPLACE_TIME_ZONE = "America/Chicago";

// Fetches and parses fireplace.txt. Returns { video, screens, from, until }
// (any of them may be "" if missing), or null if the file can't be loaded.
async function loadFireplaceConfig() {
  try {
    // ?t= and no-store: always read the latest copy, never a cached one,
    // so a deploy that changes the video shows up on the TV right away.
    const res = await fetch(`${FIREPLACE_CONFIG_URL}?t=${Date.now()}`, { cache: "no-store" });
    if (!res.ok) return null;
    return parseFireplaceConfig(await res.text());
  } catch (e) {
    return null; // offline or blocked: the caller just keeps what it has
  }
}

// "key: value" lines -> { video, screens, from, until }
function parseFireplaceConfig(text) {
  const config = { video: "", screens: "", from: "", until: "" };
  for (const rawLine of text.split("\n")) {
    const line = rawLine.trim();
    if (!line || line.startsWith("#")) continue;

    // Split on the FIRST colon only: the video URL has its own colon (https:).
    const colon = line.indexOf(":");
    if (colon === -1) continue;
    const key = line.slice(0, colon).trim().toLowerCase();
    const value = line.slice(colon + 1).trim();
    if (key in config) config[key] = value;
  }
  return config;
}

// Today's date in St. Louis as "YYYY-MM-DD". Using the school's time zone
// means the switch happens at local midnight even if the device's clock zone
// is off. (Built from the separate year/month/day parts, because older
// browsers don't all format whole dates the same way.)
function todayInStLouis() {
  const parts = new Intl.DateTimeFormat("en-US", {
    timeZone: FIREPLACE_TIME_ZONE,
    year: "numeric",
    month: "2-digit",
    day: "2-digit",
  }).formatToParts(new Date());
  const part = (type) => parts.find((p) => p.type === type).value;
  return `${part("year")}-${part("month")}-${part("day")}`;
}

// True when the given screen ("ilab" or "math") should show the fireplace
// today: it's listed under "screens", and today falls between "from" and
// "until", both days included. ("YYYY-MM-DD" strings sort the same way the
// dates do, so plain string comparison is enough.)
function isFireplaceDayFor(config, screen) {
  if (!config || !config.video || !config.from || !config.until) return false;
  const screens = config.screens.toLowerCase().split(",").map((s) => s.trim());
  if (screens.indexOf(screen) === -1) return false;
  const today = todayInStLouis();
  return config.from <= today && today <= config.until;
}

// Where each screen's dashboard lives, relative to math-next/ (where
// fireplace.html is): where the fireplace sends the screen back to.
const FIREPLACE_DASHBOARDS = {
  math: "./?tv=1",
  ilab: "../ilab/",
};

// Turns whatever was pasted after "video:" into something playable:
//   { kind: "youtube", id: "UraL4IEcu-o", start: 0 }  for any YouTube link or bare ID
//        (start: seconds to begin at, from a "t=" in the link -- the
//        "copy video URL at current time" kind, e.g. &t=60 or &t=1m30s.
//        Handy for skipping a video's title cards. The loop restarts there too.)
//   { kind: "file", url: "https://.../fire.mp4" }  for a direct video file
//   null                                       if it's neither
function parseVideoSource(link) {
  const text = (link || "").trim();
  if (!text) return null;

  // A direct video file: play it with a plain <video> tag (no YouTube, so no ads).
  if (/\.(mp4|webm|m4v|mov)(\?.*)?$/i.test(text)) return { kind: "file", url: text };

  // A bare 11-character YouTube ID.
  if (/^[\w-]{11}$/.test(text)) return { kind: "youtube", id: text, start: 0 };

  // The YouTube link shapes people paste:
  //   youtube.com/watch?v=ID   youtu.be/ID   youtube.com/embed/ID
  //   youtube.com/live/ID      youtube.com/shorts/ID
  const patterns = [
    /[?&]v=([\w-]{11})/,
    /youtu\.be\/([\w-]{11})/,
    /youtube(?:-nocookie)?\.com\/(?:embed|live|shorts)\/([\w-]{11})/,
  ];
  for (const pattern of patterns) {
    const match = text.match(pattern);
    if (match) return { kind: "youtube", id: match[1], start: parseStartTime(text) };
  }
  return null;
}

// The "t=" (or "start=") in a YouTube link, in seconds: "t=90", "t=90s",
// "t=1m30s" and "t=1h2m3s" all work. 0 if there isn't one.
function parseStartTime(link) {
  const match = link.match(/[?&#](?:t|start)=([\dhms]+)/);
  if (!match) return 0;
  const value = match[1];
  if (/^\d+s?$/.test(value)) return parseInt(value, 10); // plain seconds

  let seconds = 0;
  const hours = value.match(/(\d+)h/);
  const minutes = value.match(/(\d+)m/);
  const secs = value.match(/(\d+)s/);
  if (hours) seconds += parseInt(hours[1], 10) * 3600;
  if (minutes) seconds += parseInt(minutes[1], 10) * 60;
  if (secs) seconds += parseInt(secs[1], 10);
  return seconds;
}
