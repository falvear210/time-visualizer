#!/usr/bin/env bash
# Launches Chromium in kiosk mode pointed at the Math Office dashboard, and
# disables screen blanking so the TV never goes dark. Invoked as the X
# session command by kiosk.service (via startx).
set -euo pipefail

DASHBOARD_URL="https://sluhtime.alvear.cl/math/"

# The math dashboards are password-protected (server/math-gate/). Nobody is
# at the TV to type it, so the Pi opens /math/?key=PASSWORD: the server saves
# it as a cookie and reloads plain /math/. Doing this on every boot means a
# changed password only needs this one file updated, never a visit to the
# login page. The password lives in a file on the Pi, NOT in this script
# (which is in git) -- see "Dashboard password" in README.md. With no file,
# the TV shows the login page.
KEY_FILE="$HOME/.sluh-math-key"
if [ -r "$KEY_FILE" ]; then
  DASHBOARD_URL="${DASHBOARD_URL}?key=$(tr -d '[:space:]' < "$KEY_FILE")"
fi

xset s off
xset s noblank
xset -dpms

# Bare X has no window manager, so nothing honors Chromium's --kiosk
# fullscreen request -- the window just sticks to its default startup size
# instead of covering the real screen. matchbox is a minimal WM whose only
# job here is to grant that fullscreen request.
matchbox-window-manager -use_titlebar no &

CHROMIUM_BIN="$(command -v chromium-browser || command -v chromium)"

# On real Pi hardware Chromium sometimes auto-detects a 2x device scale
# factor from the GPU driver, which doubles every element's size and only
# lets half the layout fit on screen. Force it back to 1x.
#
# --remote-debugging-port lets you swap what's on screen over SSH (e.g. to
# temporarily show something else) via curl instead of simulating keyboard
# input, which kiosk mode + a minimal window manager don't handle reliably.
# It only binds to localhost by default, so it's SSH-only, not exposed on
# the network. See the "Remote control" section of README.md.
exec "$CHROMIUM_BIN" \
  --kiosk \
  --remote-debugging-port=9222 \
  --remote-allow-origins=* \
  --noerrdialogs \
  --disable-infobars \
  --disable-session-crashed-bubble \
  --disable-features=TranslateUI \
  --overscroll-history-navigation=0 \
  --autoplay-policy=no-user-gesture-required \
  --check-for-update-interval=31536000 \
  --force-device-scale-factor=1 \
  "$DASHBOARD_URL"
