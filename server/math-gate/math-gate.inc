# The password check for the math dashboards. Included by both locations in
# math-gate.conf; installed next to it as
# /var/www/sluhtime.alvear.cl/conf/nginx/math-gate.inc
#
# $math_password comes from math-password.conf (see README.md).

# 1. The kiosk link: ?key=PASSWORD. Save the cookie and load the same page
#    again WITHOUT the key, so it doesn't sit in the address bar. Only the
#    path is kept, not other ?options -- which is why the Pi opens plain
#    /math/?key=... (that page then forwards to /math-next/?tv=1 itself).
#    NOT HttpOnly, on purpose: the login page saves the same cookie from
#    JavaScript, and a script can't overwrite an HttpOnly cookie -- after a
#    password change, a browser that once used a ?key= link would be stuck.
if ($arg_key = $math_password) {
    add_header Set-Cookie "sluh_math=$math_password; Path=/; Max-Age=34560000; Secure; SameSite=Lax" always;
    add_header Cache-Control "no-store" always;
    return 302 $uri;
}

# 2. Everyone else needs the right cookie. Without it, go to the login page,
#    which sends them back here afterward. $request_uri is the raw path +
#    query (e.g. /math-next/?tv=1); the login page reads everything after
#    "next=" as-is, so the & in a query string survives the trip.
if ($cookie_sluh_math != $math_password) {
    add_header Cache-Control "no-store" always;
    return 302 /math-login/?next=$request_uri;
}
