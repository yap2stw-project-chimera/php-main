<?php
// irc_login.php - IRC OAuth login handler
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);

require_once __DIR__ . '/include.php';

// ---------------- DM login insertion ----------------
if (isset($_GET['insert'], $_GET['nick'], $_GET['token']) && $_GET['insert'] == 1) {
    $irc_nick = $_GET['nick'];
    $token = $_GET['token'];

    $result = $db->query(
        "INSERT INTO irc_login_sessions (irc_nick, token, completed) VALUES (?, ?, 0)",
        [$irc_nick, $token]
    );

    if ($result === false) die("❌ Failed to insert login session.");

    echo "OK";
    exit;
}

// ---------------- Poll/check login ----------------
if (isset($_GET['check'], $_GET['token']) && $_GET['check'] == 1) {
    $token = $_GET['token'];
    $row = $db->query(
        "SELECT completed FROM irc_login_sessions WHERE token = ?",
        [$token]
    )->fetchArray();

    echo ($row && $row['completed']) ? "COMPLETED" : "PENDING";
    exit;
}

// ---------------- OAuth login flow ----------------
$token = $_GET['token'] ?? $_GET['state'] ?? '';
if (!$token) die("Missing token.");

// Fetch session
$session = $db->query(
    "SELECT id, irc_nick, completed, user_id FROM irc_login_sessions WHERE token = ?",
    [$token]
)->fetchArray();

if (!$session) die("Invalid token.");

// Already completed
if ($session['completed']) {
    echo "Login already completed!";
    exit;
}

// Redirect to OAuth proxy if no 'code' yet
if (!isset($_GET['code'])) {
    $redirect_uri = urlencode("https://www.yetanotherprojecttosavetheworld.org/ch_sys/irc_login.php");
    $oauth_url = "https://auth.yetanotherprojecttosavetheworld.org/auth/openid/authorize?client_id=ch_sys&redirect_uri={$redirect_uri}&state=$token";
    header("Location: $oauth_url");
    exit;
}

// After OAuth returns
$oauth_code = $_GET['code'];
$state = $_GET['state'] ?? '';
if (!$state || $state !== $token) die("State mismatch.");

// Exchange code for token/id_token
$token_response = file_get_contents("https://auth.yetanotherprojecttosavetheworld.org/auth/openid/token?code=$oauth_code");
$token_data = json_decode($token_response, true);
if (!$token_data || !isset($token_data['id_token'])) die("OAuth token exchange failed.");

// Decode JWT
$id_token = $token_data['id_token'];
$payload = explode('.', $id_token)[1];
$decoded = json_decode(base64_decode(str_replace(['-', '_'], ['+', '/'], $payload)), true);
if (!$decoded || !isset($decoded['preferred_username'])) die("Failed to get user info from token.");

$user_email = $decoded['email'] ?? $decoded['sub'];
$wp_username = $decoded['preferred_username'] ?? null;

// ---------------- Lookup user ID in DB ----------------
$user_row = $db->query("SELECT id FROM users WHERE email = ?", [$user_email])->fetchArray();
if (!$user_row) die("User not found in database.");
$user_id = $user_row['id'];

// ---------------- Update login session ----------------
$updated = $db->query(
    "UPDATE irc_login_sessions SET user_id = ?, completed = 1 WHERE id = ?",
    [$user_id, $session['id']]
);
if ($updated === false) die("❌ Failed to update irc_login_sessions.");

// ---------------- Update or Insert IRC session ----------------
$irc_session = $db->query(
    "SELECT id FROM irc_sessions WHERE irc_nick = ?",
    [$session['irc_nick']]
)->fetchArray();

if ($irc_session && isset($irc_session['id'])) {
    $update_irc = $db->query(
        "UPDATE irc_sessions SET user_id = ? WHERE id = ?",
        [$user_id, $irc_session['id']]
    );
    if ($update_irc === false) die("❌ Failed to update IRC session ID {$irc_session['id']}");
    echo "✅ Updated IRC session ID {$irc_session['id']} with user_id $user_id";
} else {
    $insert_irc = $db->query(
        "INSERT INTO irc_sessions (irc_nick, user_id, hostmask) VALUES (?, ?, '')",
        [$session['irc_nick'], $user_id]
    );
    if ($insert_irc === false) die("❌ Failed to insert new IRC session for nick {$session['irc_nick']}");
    $inserted_id = $db->lastInsertId();
    echo "✅ Inserted new IRC session ID $inserted_id for user_id $user_id";
}

// ---------------- Verify ----------------
$verify = $db->query(
    "SELECT id, irc_nick, user_id FROM irc_sessions WHERE irc_nick = ?",
    [$session['irc_nick']]
)->fetchArray();

if ($verify) {
    echo "\n✔ Verification: nick={$verify['irc_nick']}, user_id={$verify['user_id']}, session_id={$verify['id']}";
} else {
    die("❌ Verification failed: session not found after insert/update.");
}

echo "\n✅ Login successful! You may return to IRC.";
