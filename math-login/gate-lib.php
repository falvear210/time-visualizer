<?php
/**
 * Shared helpers for the dashboard password (math-login/pair.php and
 * approve.php). Not a page: opening it directly just returns 404.
 *
 * The password: one line in /.dashboard-password at the site root. deploy.sh
 * copies it there from the backup in the repo (same name, git-ignored) and
 * builds nginx's copy from it. nginx refuses to serve dotfiles, so the file
 * is never downloadable; PHP reads it straight from disk.
 *
 * Screen codes ("pairing"): a screen nobody can type on -- the Pi TVs --
 * asks pair.php for a short code and shows it on the sign-in page. Someone
 * who is signed in approves that code at approve.php, and on its next check
 * the screen gets the password cookie. The waiting requests live in
 * /.gate-pairings.json (also a dotfile), keyed by a long random token that
 * only the waiting screen knows.
 */

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    http_response_code(404);
    exit;
}

const GATE_COOKIE        = 'sluh_math';                        // the cookie nginx checks
const GATE_COOKIE_DAYS   = 400;                                // the longest Chrome keeps one
const GATE_PASSWORD_FILE = __DIR__ . '/../.dashboard-password';
const GATE_PAIRINGS_FILE = __DIR__ . '/../.gate-pairings.json';
const GATE_PAIRING_TTL   = 3600;  // a code nobody approves is dropped after an hour (the screen asks for a new one)
const GATE_MAX_PENDING   = 30;    // abuse guard: past this, the oldest request is dropped
// No 0/O, 1/I/L, 2/Z, 5/S, 6/G, 8/B: a code read off a TV across the room can't be mistaken.
const GATE_CODE_LETTERS  = 'ACDEFHJKMNPQRTUVWXY3479';

/** The password, or '' when it isn't installed (then nothing can be approved). */
function gate_password(): string {
    $pw = @file_get_contents(GATE_PASSWORD_FILE);
    return $pw === false ? '' : trim($pw);
}

/** Does this browser already have the right cookie? (Same test nginx makes.) */
function gate_signed_in(): bool {
    $pw = gate_password();
    return $pw !== '' && hash_equals($pw, (string) ($_COOKIE[GATE_COOKIE] ?? ''));
}

/** Give this browser the password cookie -- the same one the sign-in page sets. */
function gate_set_cookie(): void {
    setcookie(GATE_COOKIE, gate_password(), [
        'expires'  => time() + GATE_COOKIE_DAYS * 86400,
        'path'     => '/',
        'secure'   => ($_SERVER['HTTPS'] ?? '') !== '' && $_SERVER['HTTPS'] !== 'off',
        'samesite' => 'Lax',
    ]);
}

/** Only paths behind the password (or the approve page) are allowed as "where to go next". */
function gate_clean_next(string $next): string {
    $ok = preg_match('#^/(math|math-next|ilab)/#', $next) || $next === '/math-login/approve.php';
    return ($ok && strpos($next, '//') === false) ? $next : '/math/';
}

/** A fresh 4-letter code that no other waiting screen is showing. */
function gate_new_code(array $pending): string {
    $taken = array_column($pending, 'code');
    do {
        $code = '';
        for ($i = 0; $i < 4; $i++) {
            $code .= GATE_CODE_LETTERS[random_int(0, strlen(GATE_CODE_LETTERS) - 1)];
        }
    } while (in_array($code, $taken, true));
    return $code;
}

/**
 * Read-modify-write the waiting screens under one exclusive lock, so two
 * requests at once can't lose each other's changes. $change gets the list
 * (expired entries already dropped) by reference; whatever it returns is
 * passed back. Returns null if the file can't be opened.
 */
function gate_with_pairings(callable $change) {
    $fh = @fopen(GATE_PAIRINGS_FILE, 'c+');
    if (!$fh) return null;
    flock($fh, LOCK_EX);

    $raw = stream_get_contents($fh);
    $pending = json_decode($raw ?: '[]', true);
    if (!is_array($pending)) $pending = [];
    $now = time();
    $pending = array_filter($pending, function ($p) use ($now) {
        return is_array($p) && ($now - ($p['created'] ?? 0)) < GATE_PAIRING_TTL;
    });

    $result = $change($pending);

    ftruncate($fh, 0);
    rewind($fh);
    fwrite($fh, json_encode($pending, JSON_PRETTY_PRINT));
    fflush($fh);
    flock($fh, LOCK_UN);
    fclose($fh);
    return $result;
}

/** A short, readable description of the browser, for the approve page. */
function gate_describe_browser(string $ua): string {
    $os = 'unknown system';
    if (stripos($ua, 'CrOS') !== false)                                        $os = 'Chromebook';
    elseif (stripos($ua, 'Android') !== false)                                 $os = 'Android';
    elseif (stripos($ua, 'iPhone') !== false || stripos($ua, 'iPad') !== false) $os = 'iPhone/iPad';
    elseif (stripos($ua, 'Mac OS X') !== false)                                $os = 'Mac';
    elseif (stripos($ua, 'Windows') !== false)                                 $os = 'Windows';
    elseif (preg_match('/aarch64|armv7|arm64/i', $ua))                          $os = 'Linux on ARM (likely a Raspberry Pi)';
    elseif (stripos($ua, 'Linux') !== false)                                   $os = 'Linux';

    $browser = 'a browser';
    if (stripos($ua, 'Edg/') !== false)                                        $browser = 'Edge';
    elseif (stripos($ua, 'Chrome/') !== false || stripos($ua, 'Chromium') !== false) $browser = 'Chrome/Chromium';
    elseif (stripos($ua, 'Firefox/') !== false)                                $browser = 'Firefox';
    elseif (stripos($ua, 'Safari/') !== false)                                 $browser = 'Safari';

    return "$browser on $os";
}
