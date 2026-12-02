# Password for the math dashboards (/math/ and /math-next/)

Everything under **https://sluhtime.alvear.cl/math/** and **/math-next/**
(pages, scripts, the teacher CSVs, the design mockups) needs a password.

- **People** are sent to **/math-login/**, type the password once, and the
  browser remembers it for 400 days (a cookie, `sluh_math`).
- **The math office Pi** opens `/math/?key=PASSWORD` on every boot, which
  saves the same cookie and reloads plain `/math/`. The password sits in
  `~/.sluh-math-key` on the Pi (see "Dashboard password" in
  `pi-kiosk/README.md`), not in git.

Everything else on the site stays public: the main page, /mcl/, /ilab/,
/editor/, and the shared files the dashboards also load (`data.js`,
`version.txt`, `data/*.csv`). The public /editor/ preview's teacher-room page
reads `/math-next/math-teachers-s*.csv`, so it only works for someone who has
signed in.

## How it fits together

```
browser ── /math/... or /math-next/...
             │  nginx (math-gate.inc): is cookie sluh_math == $math_password?
             ├─ yes ─► the page, sent no-cache
             ├─ ?key=PASSWORD ─► save the cookie, 302 back to the same path
             └─ no  ─► 302 /math-login/?next=<the page>
                          └─ the password typed there becomes the cookie,
                             then back to <the page> (wrong: back to login,
                             which says "That password didn't work.")
```

| file here | installed on server3 as |
|---|---|
| `nginx-math-gate.conf` | `/var/www/sluhtime.alvear.cl/conf/nginx/math-gate.conf` |
| `math-gate.inc` | `/var/www/sluhtime.alvear.cl/conf/nginx/math-gate.inc` |
| (password) | `/var/www/sluhtime.alvear.cl/conf/nginx/math-password.conf` (root, 600) |
| `math-login/` (repo root) | shipped by `deploy.sh` like every page |

The `server/nginx-office-folders.conf` block on the server must be the
current one too: the old version had `location = /math/`, an exact match
that wins over this gate and would leave /math/ open.

**Password rules:** letters, digits, `-` and `_` only. It goes into a cookie
and (for the Pi) a URL, and nginx compares it as-is, so anything else (spaces,
`&`, `;`, `%`, `"`) would break it.

This is a shared password to keep the dashboards from being public, not real
security: the cookie holds the password itself, and anyone who has it can
pass it on.

## One-time setup

Do the steps in this order: the gate config refers to `$math_password`, so
the password file has to exist before the config does, or every nginx reload
(including certbot's) would fail.

1. Deploy first (`./deploy.sh`), so `/math-login/` exists before anyone is
   sent to it.
2. Set the password. This asks for it without showing it and refuses
   characters that would break it. On its own it changes nothing yet:

   ```bash
   ssh -t root@server3.alvear.cl 'read -rsp "Math dashboard password: " k; echo; case "$k" in ""|*[!A-Za-z0-9_-]*) echo "Use letters, digits, - and _ only."; exit 1;; esac; umask 077; printf "set \$math_password \"%s\";\n" "$k" > /var/www/sluhtime.alvear.cl/conf/nginx/math-password.conf && echo saved'
   ```

3. Save the same password on the Pi (`pi-kiosk/README.md`, "Dashboard
   password"), including the new `kiosk.sh`. Don't reboot it yet.
4. Replace the office-folders block on the server with the current
   `server/nginx-office-folders.conf` (it drops `location = /math/`). The
   one-liner in `server/README.md` rewrites the whole file and reloads.
5. Copy the gate and turn it on (from this repo folder):

   ```bash
   scp server/math-gate/nginx-math-gate.conf root@server3.alvear.cl:/var/www/sluhtime.alvear.cl/conf/nginx/math-gate.conf
   ```

   ```bash
   scp server/math-gate/math-gate.inc root@server3.alvear.cl:/var/www/sluhtime.alvear.cl/conf/nginx/math-gate.inc
   ```

   ```bash
   ssh root@server3.alvear.cl 'nginx -t && systemctl reload nginx'
   ```

6. Reboot the Pi so it signs in with its key (otherwise the TV lands on the
   password page at its next deploy-triggered reload).
7. Check:

   ```bash
   for u in math/ math-next/ math-login/ math/math-office.js; do printf '%-22s %s\n' "/$u" "$(curl -s -o /dev/null -w '%{http_code}' "https://sluhtime.alvear.cl/$u")"; done
   ```

   Expect `302`, `302`, `200`, `302`.

## Changing the password

Run step 2 again, then `ssh root@server3.alvear.cl 'nginx -t && systemctl reload nginx'`,
then update `~/.sluh-math-key` on the Pi and reboot it.
Everyone else just types the new one at the login page next time.

## Turning it off

```bash
ssh root@server3.alvear.cl 'rm /var/www/sluhtime.alvear.cl/conf/nginx/math-gate.conf && nginx -t && systemctl reload nginx'
```

Leave `math-gate.inc` and `math-password.conf` where they are (nothing loads
them on their own). `/math/` then stops being sent no-cache; put the old
`location = /math/` block back in office-folders.conf if that matters.
