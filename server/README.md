# Server setup

Files here are **installed on the web host by hand, once** — `deploy.sh`
skips this whole directory. The host is `server3.alvear.cl`, running nginx
via [WordOps](https://wordops.net/) (`wo`), same as the pi-kiosk fleet
tracker.

| file | what it's for |
|---|---|
| `nginx-redirect.conf` | 301 from the old `static.alvear.cl/sluh-time-visualizer/` URL to the new subdomain. Pasted into the **static.alvear.cl** vhost. |
| `legacy-redirect/index.html` | no-nginx-change backstop for the old directory (see comments in the file). |
| `nginx-office-folders.conf` | 301 from the pre-folder dashboard URLs (`/math-office.html`, `/mcl-office.html`) to `/math/` and `/mcl/`. Pasted into the **sluhtime.alvear.cl** vhost. Optional — the redirect stubs still sitting at those paths do the same job in the browser. |
| `nginx-stats.conf` | optional — belt-and-suspenders deny rule for the stats dotfiles. Usually not needed (WordOps already denies dotfiles). |
| `nginx-campus-ips.conf` + `nginx-campus-only.conf` | campus-only access: visitors from outside SLUH's network get `off-campus.html` (403). See "[Campus-only access](#campus-only-access)". |

The **stats endpoint** (`../stats.php` + `../stats.js`) *is* shipped by
`deploy.sh`, and `deploy.sh` also does its one-time setup — see
"[The stats endpoint](#the-stats-endpoint)" below.

---

## Moving the site to `sluhtime.alvear.cl`

The site moved off a subfolder of `static.alvear.cl` and onto its own
subdomain so the host can run **PHP** for it (a plain WordOps `html` site
serves `.php` as text — which would leak source). Do this once:

### 1. DNS

Add an `A` (or `CNAME`) record for `sluhtime.alvear.cl` pointing at the
same place `static.alvear.cl` resolves to. Wait for it to propagate
(`dig +short sluhtime.alvear.cl`).

### 2. Create the PHP site

```bash
wo site create sluhtime.alvear.cl --php83 -le
```

`--php83` makes it a PHP site (check `wo site create --help` on the box for
the exact current flag — it's varied across WordOps versions). `-le` gets a
Let's Encrypt cert. Docroot lands at `/var/www/sluhtime.alvear.cl/htdocs/`.

Confirm PHP actually executes before trusting it with anything:

```bash
echo '<?php echo "php ok\n";' > /var/www/sluhtime.alvear.cl/htdocs/_phptest.php
curl -s https://sluhtime.alvear.cl/_phptest.php   # must print "php ok", not the source
rm /var/www/sluhtime.alvear.cl/htdocs/_phptest.php
```

### 3. Deploy the site

From the repo root, on your laptop:

```bash
./deploy.sh
```

`deploy.sh` already points `REMOTE_PATH` at the new docroot. Then check
<https://sluhtime.alvear.cl/> and <https://sluhtime.alvear.cl/math/>.

### 4. Wire up the old-URL redirect

Paste the contents of `nginx-redirect.conf` into the **static.alvear.cl**
vhost (`/etc/nginx/sites-available/static.alvear.cl`), inside its
`server { ... }` block, then:

```bash
sudo nginx -t && sudo systemctl reload nginx
```

Check:

```bash
curl -sI https://static.alvear.cl/sluh-time-visualizer/            # 301 -> https://sluhtime.alvear.cl/
curl -sI https://static.alvear.cl/sluh-time-visualizer/math-office.html   # 301 -> .../math-office.html
```

### 5. Clear out the old directory

Once the redirect is confirmed, replace the stale copy of the site with the
one-file backstop (see the comment header in `legacy-redirect/index.html`):

```bash
cd /var/www/static.alvear.cl/htdocs/sluh-time-visualizer/
rm -rf ./*
# then copy legacy-redirect/index.html into this directory
```

### 6. Update the kiosk Pis

`pi-kiosk/kiosk.sh` now points at `https://sluhtime.alvear.cl/math/`.
Re-copy it to each Pi (`sudo cp kiosk.sh /usr/local/bin/kiosk.sh`) and
reboot, or just let the old URL redirect — Chromium follows the 301 fine.

---

## Moving the dashboards into folders

The two wall displays used to be flat files at `/math-office.html` and
`/mcl-office.html`. They now live at `/math/` and `/mcl/`, so every SLUH
Time project can sit at a URL ending in `/`.

Nothing here is required — `deploy.sh` ships a redirect stub at each old
path, so old bookmarks and any kiosk still on the old URL keep working on
their own. Install `nginx-office-folders.conf` only if you want a real 301
(better for search engines, and one less round trip for the kiosks).

**Now installed by `deploy.sh`** on every deploy (with the dashboard
password, `server/math-gate/README.md`), straight from
`server/nginx-office-folders.conf`. The one-liner below is the older manual
way, kept for reference; if you use it, don't add `location = /math/` or
`location = /ilab/` back.

It goes in as its own include file — the vhost ends with
`include /var/www/sluhtime.alvear.cl/conf/nginx/*.conf;`, so there is no
vhost to edit and `wo` updates can't clobber it. One command from your
laptop writes it, tests it, reloads nginx and verifies the result; re-running
it just rewrites the same file:

```bash
ssh -i ~/.ssh/id_rsa root@server3.alvear.cl bash -s <<'EOF'
set -e
cat > /var/www/sluhtime.alvear.cl/conf/nginx/office-folders.conf <<'CONF'
# Serve every file fresh from disk: the server-wide open_file_cache (120s)
# kept serving pre-deploy files after kiosks had already reloaded.
open_file_cache off;

# Redirect the old flat dashboard URLs to their new folders.
# Source of truth: server/nginx-office-folders.conf in the time-visualizer repo.
# nginx re-appends the original query string; the URL #hash never leaves the
# browser -- so deep links survive on their own.
location = /math-office.html { return 301 https://sluhtime.alvear.cl/math/; }
location = /mcl-office.html  { return 301 https://sluhtime.alvear.cl/mcl/; }

# Never cache index.html -- the ?v= cache-busters on JS/CSS only work if the
# HTML that references them is always fresh. A stale cached index.html that
# references old ?v= numbers loads new JS against old DOM elements and crashes.
# (/math/, /math-next/ and /ilab/ are left out: server/math-gate/ handles them,
# and an exact `location = /math/` or `= /ilab/` here would skip its password check.)
location ~ ^/mcl/index\.html$ { expires -1; add_header Cache-Control "no-cache, must-revalidate"; }
location = /mcl/  { expires -1; add_header Cache-Control "no-cache, must-revalidate"; }
location = /      { expires -1; add_header Cache-Control "no-cache, must-revalidate"; }

# data.js (the bell schedule) changes with every schedule edit: re-check it on
# every load (a cheap 304 when unchanged) instead of WordOps' 1-year .js cache.
location = /data.js { expires -1; add_header Cache-Control "no-cache, must-revalidate"; }

# version.txt is polled by every display to spot a new deploy. Skip nginx's
# open_file_cache (120s server-wide) so a deploy is seen on the next poll.
location = /version.txt { open_file_cache off; expires -1; add_header Cache-Control "no-store"; }
CONF
nginx -t && systemctl reload nginx
for u in math-office.html mcl-office.html math/ mcl/; do
  printf '%-22s %s\n' "/$u" "$(curl -s -o /dev/null -w '%{http_code}' "https://sluhtime.alvear.cl/$u")"
done
EOF
```

Expect `301`, `301`, `302`, `200` (`/math/` sends you to the password page
once server/math-gate/ is installed; `200` before that). Without the block the first two answer
`200` instead — that's the redirect stub doing the job in the browser.

Note the old `static.alvear.cl/sluh-time-visualizer/math-office.html` now
takes two hops (to `sluhtime.alvear.cl/math-office.html`, then to
`/math/`). That's fine, and not worth a special-case rule.

---

## The stats endpoint

A tiny, self-hosted usage counter — no third-party analytics.

- **`../stats.js`** — loaded by `index.html` and `/math/`. On each
  page load it `sendBeacon`s a handful of fields to `stats.php`: which page,
  which landing view, light/dark, desktop/mobile, whether the "my periods"
  filter is on, and a random id it keeps in `localStorage` so distinct
  browsers can be counted. **No IP, no cookie, no referrer, no names.**
- **`../stats.php`** — receives those beacons (`POST`, bumps counters) and
  serves the dashboard (`GET`, behind a key). Keeps only aggregates, in two
  dotfiles next to itself:
  - `.stats-key.txt` — the dashboard view key
  - `.stats-data.json` — the counters (rolling 120-day detail)

Both are `rsync --exclude`d, so deploys never touch the collected data.

### Setup — it's automatic

`deploy.sh` runs it on every deploy (over SSH, as root):

- generates `.stats-key.txt` with `openssl rand -hex 24` **the first time**,
  and prints the key — copy it from that deploy's output
- `chown www-data` + sane perms on both dotfiles so php-fpm can read/write

So: run `./deploy.sh`, grab the printed key, then open

```
https://sluhtime.alvear.cl/stats.php?key=THEKEY
```

once — it sets a 30-day cookie, so later visits are just
`https://sluhtime.alvear.cl/stats.php`.

Lost the key? `cat /var/www/sluhtime.alvear.cl/htdocs/.stats-key.txt` on the
server, or `rm` it and re-deploy to roll a new one.

### Check the dotfiles aren't public

```bash
curl -sI https://sluhtime.alvear.cl/.stats-data.json   # expect 403
curl -sI https://sluhtime.alvear.cl/.stats-key.txt     # expect 403
```

WordOps denies dotfiles out of the box, so these should already be 403. If
either returns 200, add `nginx-stats.conf` to the vhost (see that file).

---

## Campus-only access

Anyone outside SLUH's network gets `off-campus.html` (a 403) instead of the
site. Two exceptions work from anywhere: `/api/` (the phone lock-screen
widget, which runs on cellular) and `/edit/` (already password-protected).
Change those in the `map` in `nginx-campus-ips.conf`.

It's two files because nginx only allows `geo`/`map` at the `http { }` level:

| file | installed at | does |
|---|---|---|
| `nginx-campus-ips.conf` | `/etc/nginx/conf.d/sluhtime-campus.conf` | lists SLUH's IP ranges; decides `$sluhtime_blocked` |
| `nginx-campus-only.conf` | `/var/www/sluhtime.alvear.cl/conf/nginx/campus-only.conf` | returns the 403 when blocked |

### 1. SLUH's public IP ranges

Already filled in `nginx-campus-ips.conf`: `35.130.53.16/28` (Charter,
registered to SLUH) and `12.232.142.96/27` (AT&T, registered to SLUH's
likely IT provider). Both come from the kiosks' `/version.txt` polls in the
access log, looked up in ARIN. If campus ever gets a new provider or range,
see which addresses the kiosks poll from:

```bash
ssh -i ~/.ssh/id_rsa root@server3.alvear.cl \
  "grep 'GET /version.txt' /var/www/sluhtime.alvear.cl/logs/access.log | awk '{print \$1}' | sort | uniq -c | sort -rn | head"
```

then find the block it belongs to with
`whois -h whois.arin.net "n > THAT.IP"` and add it to the `geo` block.

### 2. Install both files

From the repo root on your laptop — copies both files up, tests the config,
and only reloads nginx if the test passes:

```bash
scp -i ~/.ssh/id_rsa server/nginx-campus-ips.conf root@server3.alvear.cl:/etc/nginx/conf.d/sluhtime-campus.conf
scp -i ~/.ssh/id_rsa server/nginx-campus-only.conf root@server3.alvear.cl:/var/www/sluhtime.alvear.cl/conf/nginx/campus-only.conf
ssh -i ~/.ssh/id_rsa root@server3.alvear.cl "nginx -t && systemctl reload nginx"
```

(`./deploy.sh` must have run at least once since this was added, so
`off-campus.html` is on the server.)

### 3. Check it

From **off campus** (e.g. your phone on cellular, Wi-Fi off):

```bash
curl -s -o /dev/null -w '%{http_code}\n' https://sluhtime.alvear.cl/              # 403
curl -s -o /dev/null -w '%{http_code}\n' https://sluhtime.alvear.cl/api/period.php # 200
```

From **on campus**, the site and `/math/` load as usual. Check a kiosk after
reloading nginx.

### Undo

```bash
ssh -i ~/.ssh/id_rsa root@server3.alvear.cl "rm /var/www/sluhtime.alvear.cl/conf/nginx/campus-only.conf /etc/nginx/conf.d/sluhtime-campus.conf && nginx -t && systemctl reload nginx"
```
