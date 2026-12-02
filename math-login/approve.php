<?php
/**
 * Approve a screen: https://sluhtime.alvear.cl/math-login/approve.php
 *
 * Lists the screens waiting on the sign-in page with a code (see pair.php),
 * newest first, each with the code it shows, which dashboard it's trying to
 * open, what kind of device it is, and how long it has waited. "Approve"
 * signs that screen in within a few seconds; "Deny" drops the request.
 *
 * Only for someone already signed in (the same password cookie nginx
 * checks). Anyone else is sent to the sign-in page, which brings them back.
 * The forms are only accepted from this site's own pages (Origin check, and
 * the cookie is SameSite=Lax, so another site can't approve for you).
 */

require __DIR__ . '/gate-lib.php';

header('Cache-Control: no-store');
header('X-Robots-Tag: noindex');

if (gate_password() === '') {
    http_response_code(503);
    exit('The dashboard password is not set up on this server yet (see server/math-gate/README.md).');
}
if (!gate_signed_in()) {
    header('Location: /math-login/?next=/math-login/approve.php');
    exit;
}

$message = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $origin = (string) ($_SERVER['HTTP_ORIGIN'] ?? '');
    $host = (string) ($_SERVER['HTTP_HOST'] ?? '');
    if ($origin !== '' && parse_url($origin, PHP_URL_HOST) !== parse_url("//$host", PHP_URL_HOST)) {
        http_response_code(403);
        exit('Not from this site.');
    }
    $code = strtoupper(trim((string) ($_POST['code'] ?? '')));
    $action = (string) ($_POST['action'] ?? '');
    $found = gate_with_pairings(function (array &$pending) use ($code, $action) {
        foreach ($pending as $token => $p) {
            if ($p['code'] !== $code) continue;
            if ($action === 'approve') $pending[$token]['approved'] = true;
            if ($action === 'deny') unset($pending[$token]);
            return true;
        }
        return false;
    });
    if (!$found) {
        $message = "No screen is waiting with code $code any more.";
    } elseif ($action === 'approve') {
        $message = "Approved $code. That screen opens its dashboard within a few seconds.";
    } else {
        $message = "Denied $code.";
    }
    // Back to a plain GET, so a refresh doesn't send the form again.
    header('Location: approve.php?msg=' . rawurlencode($message), true, 303);
    exit;
}
$message = (string) ($_GET['msg'] ?? '');

$pending = gate_with_pairings(function (array &$pending) { return $pending; }) ?? [];
uasort($pending, function ($a, $b) { return $b['created'] <=> $a['created']; });

function h($s): string { return htmlspecialchars((string) $s, ENT_QUOTES); }
function waited(int $created): string {
    $min = intdiv(time() - $created, 60);
    return $min < 1 ? 'just now' : ($min === 1 ? '1 minute ago' : "$min minutes ago");
}
function dashboard_name(string $next): string {
    if (strpos($next, '/ilab/') === 0) return 'iLab';
    if (strpos($next, '/math-login/') === 0) return 'this page';
    return 'Math Office';
}
?><!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="robots" content="noindex">
<!-- auto-refresh, so a screen that just showed a code appears on its own -->
<meta http-equiv="refresh" content="15; url=approve.php">
<title>Approve a Screen</title>
<link rel="icon" href="/favicon.svg" type="image/svg+xml">
<style>
  /* SLUH palette (SLUH-THEME.md), same look as the sign-in page */
  :root {
    --navy: #003366; --accent: #005588; --bg: #ffffff; --panel: #f7f7f5;
    --border: #dcdcd6; --text: #003366; --text-dim: #777777;
    color-scheme: light;
  }
  * { box-sizing: border-box; }
  body {
    margin: 0; padding: 1.5rem 1rem; background: var(--bg); color: var(--text);
    font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
  }
  main { max-width: 34rem; margin: 0 auto; }
  h1 { font-size: 1.5rem; font-weight: 400; margin: 0 0 0.3rem; }
  .lede { color: var(--text-dim); margin: 0 0 1.2rem; }
  .msg { background: var(--panel); border: 1px solid var(--border); border-radius: 12px; padding: 0.6rem 0.9rem; font-weight: 600; }
  .screen {
    display: flex; align-items: center; gap: 0.9rem; flex-wrap: wrap;
    border: 1px solid var(--border); border-radius: 12px; padding: 0.9rem; margin-bottom: 0.6rem; background: var(--panel);
  }
  .code { font-size: 1.8rem; font-weight: 700; letter-spacing: 0.12em; font-variant-numeric: tabular-nums; min-width: 6.5rem; }
  .about { flex: 1; min-width: 12rem; font-size: 0.9rem; line-height: 1.4; }
  .about b { font-weight: 600; }
  .about span { color: var(--text-dim); }
  .actions { display: flex; gap: 0.4rem; }
  button { font: inherit; font-weight: 600; padding: 0.5rem 0.9rem; border-radius: 6px; cursor: pointer; }
  .approve { background: var(--navy); color: #fff; border: 0; }
  .approve:hover { background: var(--accent); }
  .deny { background: #fff; color: var(--text); border: 1px solid var(--border); }
  .empty { color: var(--text-dim); }
</style>
</head>
<body>
<main>
  <h1>Approve a screen</h1>
  <p class="lede">Screens on the dashboard sign-in page show a four-letter code. Approve the code that's on the screen you want to sign in.</p>

  <?php if ($message !== ''): ?>
    <p class="msg" role="status"><?= h($message) ?></p>
  <?php endif; ?>

  <?php if (!$pending): ?>
    <p class="empty">No screens are waiting. This page refreshes itself every 15 seconds.</p>
  <?php endif; ?>

  <?php foreach ($pending as $p): ?>
    <form class="screen" method="post" action="approve.php">
      <div class="code"><?= h($p['code']) ?></div>
      <div class="about">
        <b><?= h(dashboard_name($p['next'])) ?> dashboard</b>
        <?= !empty($p['approved']) ? '· approved, signing in…' : '' ?><br>
        <span><?= h($p['browser']) ?> · <?= h($p['ip']) ?> · <?= h(waited((int) $p['created'])) ?></span>
      </div>
      <input type="hidden" name="code" value="<?= h($p['code']) ?>">
      <?php if (empty($p['approved'])): ?>
        <div class="actions">
          <button class="approve" name="action" value="approve">Approve</button>
          <button class="deny" name="action" value="deny">Deny</button>
        </div>
      <?php endif; ?>
    </form>
  <?php endforeach; ?>
</main>
</body>
</html>
