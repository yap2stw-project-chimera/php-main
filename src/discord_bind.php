<?php
include("./include.php"); // must start session, define helpers/constants, apiRequest(), get(), session(), etc.
ini_set('max_execution_time', 300);
error_reporting(E_ALL);

// ---------------- DISCORD BINDING ----------------
checkRoles('aurum_connected'); 

// Only allow binding if user is logged in and has no discord_id
if (empty($_SESSION['user_uid'])) {
    die("You must be logged in to bind Discord.");
}

if (!empty($_SESSION['discord_id'])) {
    die("Your account is already linked with Discord.");
}

// OAuth start
if (get('action') === 'login') {
    // Save redirect after login
    if ($after = @$_GET['url']) {
        $_SESSION['afterlogin'] = $after;
    }

    $params = [
        'client_id'     => OAUTH2_CLIENT_ID,
        'redirect_uri'  => 'https://' . $_SERVER['HTTP_HOST'] . $_SERVER['PHP_SELF'],
        'response_type' => 'code',
        'scope'         => 'identify email'
    ];

    header('Location: https://discord.com/api/oauth2/authorize?' . http_build_query($params));
    exit();
}

// OAuth callback
if (get('code')) {
    $token = apiRequest($tokenURL, [
        "grant_type"    => "authorization_code",
        'client_id'     => OAUTH2_CLIENT_ID,
        'client_secret' => OAUTH2_CLIENT_SECRET,
        'redirect_uri'  => 'https://' . $_SERVER['HTTP_HOST'] . $_SERVER['PHP_SELF'],
        'code'          => get('code')
    ]);

    if (!$token || empty($token->access_token)) {
        die("<p>Failed to complete Discord login. Please try again.</p>");
    }

    $_SESSION['access_token'] = $token->access_token;

    // Fetch Discord user info
    $discorduser = apiRequest($apiURLBase);
    if (!$discorduser || empty($discorduser->id)) {
        die("<p>Failed to fetch Discord user info.</p>");
    }

    $discord_id = $discorduser->id;
    $discord_email = $discorduser->email ?? null;

    // Fetch logged-in user's email from session
    $user_email = $_SESSION['email'] ?? null;
    if (!$user_email) die("Cannot determine your email for binding.");

    // Bind Discord ID to existing user by email
    global $db;
    $stmt = $db->query("SELECT id, discord_id FROM users WHERE email = ? LIMIT 1", $user_email);
    $user_row = $db->fetchArray($stmt);

    if (!$user_row) die("No user found with your email.");
    if (!empty($user_row['discord_id'])) die("This email is already linked to a Discord account.");

    $db->query("UPDATE users SET discord_id = ? WHERE id = ?", $discord_id, $user_row['id']);

    // Update session
    $_SESSION['discord_id'] = $discord_id;

    echo "<p>Discord successfully linked to your account.</p>";
    echo "<p>You can now join our discord</p>";
    discordInvite();
    exit();
}

// Show bind page if not logged in via Discord yet
$bind_url = $_SERVER['PHP_SELF'] . '?action=login';
echo <<<HTML
<h3>Bind your Discord account</h3>
<p>Click below to login with Discord and link your account:</p>
<a href="$bind_url">Login with Discord</a>
HTML;
