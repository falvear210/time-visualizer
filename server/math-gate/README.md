# Password for the dashboards (/math/, /math-next/ and /ilab/)

Everything under **https://sluhtime.alvear.cl/math/**, **/math-next/** and
**/ilab/** (pages, scripts, the teacher and class CSVs, the design mockups)
needs a password. It's one password and one cookie for all three; the files
are called "math-gate" because it started with the math dashboards.

- **The password** is `.dashboard-password` in the repo folder
  (`~/code/time-visualizer/`). It's git-ignored and only on your Mac, so that
  file *is* the backup: keep it in your password manager too. `deploy.sh`
  installs it on the server every time.
- **People** are sent to **/math-login/**, type the password once, and the
  browser remembers it for 400 days (cookie `sluh_math`).
- **Screens nobody types on** (the Pi TVs, the iLab screen) show a
  four-letter **screen code** on that same sign-in page. Approve it from your
  phone at **https://sluhtime.alvear.cl/math-login/approve.php** and the
  screen opens its dashboard within a few seconds. Nothing is installed or
  changed on the Pis, so there's no need to SSH into them.

Everything else on the site stays public: the main page, /mcl/, /editor/,
and the shared files the dashboards also load (`data.js`, `version.txt`,
`data/*.csv`). The public /editor/ preview's teacher-room page reads
`/math-next/math-teachers-s*.csv`, so it only works for someone signed in.

This keeps the dashboards from being public. It isn't strong security: the
cookie holds the password itself, and anyone who has it can pass it on.

## Turning it on (first time)

1. **The password already exists** in `~/code/time-visualizer/.dashboard-password`
   (40 random letters and digits). Copy it into your password manager:

   ```bash
   pbcopy < ~/code/time-visualizer/.dashboard-password
   ```

2. **Deploy**, from the repo folder:

   ```bash
   ./deploy.sh
   ```

   Near the end it should print *"Dashboard password on: /math/, /math-next/
   and /ilab/ are protected"*. That step installs the password and the nginx
   files and reloads nginx. If nginx rejects anything, it puts the old files
   back and says so, and the site keeps running as before.

3. **Approve the screens.** Within about a minute of the deploy each TV
   reloads (deploys bump `version.txt`) and lands on the sign-in page with a
   screen code. On your phone, open
   **https://sluhtime.alvear.cl/math-login/approve.php**, sign in with the
   password once, and tap **Approve** next to each screen. The list says
   which dashboard each screen wants (Math Office or iLab) and what device it
   is (a Pi shows as *Linux on ARM*), so you can approve them without
   walking over to read the codes. Anything you don't recognize: **Deny**.

4. **Check** that the dashboards are locked and the password file isn't
   downloadable:

   ```bash
   for u in math/ math-next/ ilab/ math-login/ .dashboard-password .gate-pairings.json; do printf '%-22s %s\n' "/$u" "$(curl -s -o /dev/null -w '%{http_code}' "https://sluhtime.alvear.cl/$u")"; done
   ```

   Expect `302`, `302`, `302`, `200`, `403`, `403`.

## Changing the password

Write a new one into the file, deploy, then approve the screens again:

```bash
cd ~/code/time-visualizer && (umask 077; LC_ALL=C tr -dc 'A-Za-z0-9' < /dev/urandom | head -c 40 > .dashboard-password; echo >> .dashboard-password)
```

```bash
./deploy.sh
```

Every browser's old cookie stops working at once. People type the new
password next time; the TVs show a screen code again within a minute (their
next reload). Save the new password in your password manager.

A password you choose yourself works too: letters, digits, `-` and `_` only,
since it goes into a cookie and nginx compares it as-is. `deploy.sh` refuses
anything else.

## Adding a screen later

Point its browser at `https://sluhtime.alvear.cl/math/` (or `/ilab/`) and
approve the code it shows. It stays signed in for 400 days as long as the
browser keeps cookies (not a private or guest window). After 400 days it
shows a code again.

## How it fits together

```
browser ── /math/..., /math-next/... or /ilab/...
             │  nginx (math-gate.inc): is cookie sluh_math == $math_password?
             ├─ yes ─► the page, sent no-cache
             └─ no  ─► 302 /math-login/?next=<the page>
                          ├─ type the password  ─► it becomes the cookie,
                          │                        back to <the page>
                          └─ screen code (pair.php) ─► approved at
                                approve.php ─► pair.php sets the cookie,
                                back to <the page>
```

| repo file | on server3 | put there by |
|---|---|---|
| `.dashboard-password` (git-ignored) | `htdocs/.dashboard-password` (root:www-data 640; read by the PHP) | `deploy.sh` |
| (made from it) | `conf/nginx/math-password.conf` (root 600; `set $math_password "...";`) | `deploy.sh` |
| `server/math-gate/nginx-math-gate.conf` | `conf/nginx/math-gate.conf` | `deploy.sh` |
| `server/math-gate/math-gate.inc` | `conf/nginx/math-gate.inc` | `deploy.sh` |
| `server/nginx-office-folders.conf` | `conf/nginx/office-folders.conf` | `deploy.sh` |
| `math-login/` (sign-in page, `pair.php`, `approve.php`, `gate-lib.php`) | `htdocs/math-login/` | `deploy.sh` (rsync) |
| — | `htdocs/.gate-pairings.json` (screens waiting for approval) | PHP |

`conf/nginx/` is `/var/www/sluhtime.alvear.cl/conf/nginx/`, which WordOps
includes inside the site's server block; `htdocs/` is the site root. nginx
refuses to serve dotfiles, so neither dotfile in `htdocs/` is downloadable.

Two details that matter if you edit the nginx files:

- `office-folders.conf` must not contain `location = /math/` or
  `location = /ilab/`. An exact match beats the gate's `^~` prefix match and
  would serve that page to anyone.
- `math-gate.conf` uses `$math_password`, so `math-password.conf` has to be
  there first, or `nginx -t` fails. `deploy.sh` installs them in that order.

There's also a `?key=PASSWORD` shortcut (`/math/?key=...` saves the cookie
and reloads without it), for a screen where approving isn't possible. It puts
the password in the browser history and server logs, so prefer screen codes.

## Turning it off

```bash
ssh root@server3.alvear.cl 'rm /var/www/sluhtime.alvear.cl/conf/nginx/math-gate.conf && nginx -t && systemctl reload nginx'
```

Also move `.dashboard-password` out of the repo folder (so the next deploy
doesn't turn it back on), keeping it somewhere safe. The other files can stay
where they are; nothing loads them on their own. `/math/` and `/ilab/` then
stop being sent no-cache; put the old `location = /math/` and
`location = /ilab/` blocks back in office-folders.conf if that matters.
