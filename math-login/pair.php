<?php
/**
 * Screen codes: how a TV signs in without anyone typing on it.
 * (The big picture is at the top of gate-lib.php.)
 *
 * The sign-in page (math-login/index.html) calls this with POST:
 *
 *   action=start&next=/math/   -> {"token": "...", "code": "K7QA"}
 *       Starts a request. The page shows the code and keeps the token secret.
 *   action=check&token=...     -> {"status": "waiting" | "approved" | "expired"}
 *       Asked every few seconds. "approved" comes with the password cookie
 *       (Set-Cookie), and the request is removed; the page then opens the
 *       dashboard. "expired" (not approved within the hour, or denied) makes
 *       the page start over with a new code.
 *
 * Approving happens in approve.php, by someone already signed in.
 */

require __DIR__ . '/gate-lib.php';

header('Content-Type: application/json');
header('Cache-Control: no-store');

function reply(array $body, int $status = 200): void {
    http_response_code($status);
    echo json_encode($body);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') reply(['error' => 'POST only'], 405);
if (gate_password() === '') reply(['error' => 'not set up'], 503);

$action = (string) ($_POST['action'] ?? '');

if ($action === 'start') {
    $now = time();
    $request = [
        'created' => $now,
        'next'    => gate_clean_next((string) ($_POST['next'] ?? '')),
        'ip'      => (string) ($_SERVER['REMOTE_ADDR'] ?? ''),
        'browser' => gate_describe_browser((string) ($_SERVER['HTTP_USER_AGENT'] ?? '')),
        'approved'=> false,
    ];
    $token = bin2hex(random_bytes(16));
    $code = gate_with_pairings(function (array &$pending) use ($token, $request) {
        // Too many waiting? Drop the oldest (a waiting screen just asks again).
        while (count($pending) >= GATE_MAX_PENDING) {
            uasort($pending, function ($a, $b) { return $a['created'] <=> $b['created']; });
            array_shift($pending);
        }
        $request['code'] = gate_new_code($pending);
        $pending[$token] = $request;
        return $request['code'];
    });
    if ($code === null) reply(['error' => 'storage'], 500);
    reply(['token' => $token, 'code' => $code]);
}

if ($action === 'check') {
    $token = (string) ($_POST['token'] ?? '');
    $status = gate_with_pairings(function (array &$pending) use ($token) {
        if (!preg_match('/^[0-9a-f]{32}$/', $token) || !isset($pending[$token])) return 'expired';
        if (empty($pending[$token]['approved'])) return 'waiting';
        unset($pending[$token]);   // one use only
        return 'approved';
    });
    if ($status === null) reply(['error' => 'storage'], 500);
    if ($status === 'approved') gate_set_cookie();
    reply(['status' => $status]);
}

reply(['error' => 'unknown action'], 400);
