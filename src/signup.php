<?php
// ---------------- DEBUG & ERROR REPORTING ----------------
$DEBUG = false; // Set to true to enable debug mode

if ($DEBUG) {
    ini_set('display_errors', 1);
    ini_set('display_startup_errors', 1);
    error_reporting(E_ALL);
} else {
    ini_set('display_errors', 0);
    ini_set('display_startup_errors', 0);
    error_reporting(E_ALL);
}

$debug_log = [];
function dbg(string $step, $data = null): void {
    global $debug_log, $DEBUG;
    if (!$DEBUG) return;
    $debug_log[] = [
        'time' => date('H:i:s'),
        'step' => $step,
        'data' => $data,
    ];
}

function render_header(string $title = 'Sign Up'): void {
    echo '<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>' . htmlspecialchars($title) . '</title>
<style>
  * { box-sizing: border-box; }
  body {
    margin: 0;
    padding: 16px;
    font-family: system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
    background: #121218;
    color: #e8e8ee;
    min-height: 100vh;
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
  }
  .card {
    width: 100%;
    max-width: 440px;
    background: #1e1e28;
    padding: 24px;
    border-radius: 12px;
    box-shadow: 0 8px 24px rgba(0,0,0,0.4);
  }
  h3 { margin-top: 0; font-size: 1.35rem; color: #fff; }
  p { line-height: 1.5; }
  label { display: block; font-size: 0.9rem; color: #b8b8c8; margin-bottom: 14px; }
  input[type="text"],
  input[type="datetime-local"] {
    width: 100%;
    margin-top: 6px;
    padding: 12px;
    font-size: 16px; /* prevents iOS zoom on focus */
    background: #121218;
    color: #fff;
    border: 1px solid #38384a;
    border-radius: 8px;
  }
  input[type="text"]:focus,
  input[type="datetime-local"]:focus {
    outline: none;
    border-color: #5865F2;
  }
  input[type="submit"],
  a.btn {
    display: inline-block;
    width: 100%;
    text-align: center;
    padding: 12px 16px;
    font-size: 16px;
    font-weight: 600;
    color: #fff;
    background: #5865F2;
    border: none;
    border-radius: 8px;
    text-decoration: none;
    cursor: pointer;
    margin-top: 8px;
  }
  input[type="submit"]:active,
  a.btn:active {
    background: #4752c4;
  }
  a { color: #7289da; }
  .debug-box {
    width: 100%;
    max-width: 720px;
    margin-top: 24px;
    background: #111;
    color: #0f0;
    font-family: monospace;
    padding: 12px;
    border-radius: 6px;
    font-size: 12px;
    overflow-x: auto;
  }
</style>
</head>
<body>
<div class="card">';
}

function render_footer(): void {
    echo '</div>';
    render_debug_panel();
    echo '</body></html>';
}

function render_debug_panel(): void {
    global $debug_log, $DEBUG;
    if (!$DEBUG) return;
    echo '<div class="debug-box">';
    echo '<strong>DEBUG TRACE</strong> | <a href="?debug_reset=1" style="color:#ff5555;">[Reset Session]</a><br><br>';
    foreach ($debug_log as $entry) {
        echo '<div style="margin-bottom:8px;">';
        echo '<span style="color:#888;">[' . $entry['time'] . ']</span> ';
        echo '<strong style="color:#fff;">' . htmlspecialchars($entry['step']) . '</strong>';
        if ($entry['data'] !== null) {
            echo '<pre style="margin:4px 0 0 16px;color:#0f0;white-space:pre-wrap;">' . htmlspecialchars(print_r($entry['data'], true)) . '</pre>';
        }
        echo '</div>';
    }
    echo '<div style="margin-top:12px;border-top:1px solid #333;padding-top:8px;">';
    echo '<strong style="color:#ffaa00;">CURRENT $_SESSION:</strong>';
    echo '<pre style="margin:4px 0 0 16px;color:#ffaa00;white-space:pre-wrap;">' . htmlspecialchars(print_r($_SESSION ?? [], true)) . '</pre>';
    echo '</div></div>';
}

include("./include.php"); // must start session, define helpers/constants, apiRequest(), get(), session(), etc.
ini_set('max_execution_time', 300);

if ($DEBUG && get('debug_reset') === '1') {
    session_unset();
    session_destroy();
    header('Location: ' . strtok($_SERVER['REQUEST_URI'], '?'));
    exit();
}

// Compute signup URL
$signup_url = defined('LOGIN_REDIRECT_SIGNUP')
    ? LOGIN_REDIRECT_SIGNUP
    : (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] ? 'https' : 'http') . '://' . $_SERVER['HTTP_HOST'] . $_SERVER['PHP_SELF'];

dbg('Script started', [
    'method' => $_SERVER['REQUEST_METHOD'],
    'signup_url' => $signup_url,
    'LOGIN_REDIRECT_SIGNUP_defined' => defined('LOGIN_REDIRECT_SIGNUP'),
    'GET' => $_GET,
    'POST' => $_POST,
]);

// ---------------- DISCORD OAUTH / LOGIN HANDLING ----------------
$discord_id = $_SESSION['discord_id'] ?? 0;

// Start OAuth login
if (get('action') === 'login') {
    if ($after = @$_GET['url']) {
        $_SESSION['afterlogin'] = $after;
    }

    $params = [
        'client_id'     => OAUTH2_CLIENT_ID,
        'redirect_uri'  => LOGIN_REDIRECT_SIGNUP,
        'response_type' => 'code',
        'scope'         => 'identify email'
    ];

    dbg('Redirecting to Discord OAuth', $params);
    header('Location: https://discord.com/api/oauth2/authorize?' . http_build_query($params));
    exit();
}

// Handle OAuth callback
if (get('code')) {
    dbg('Received OAuth code', get('code'));

    $token_payload = [
        "grant_type"    => "authorization_code",
        'client_id'     => OAUTH2_CLIENT_ID,
        'client_secret' => OAUTH2_CLIENT_SECRET,
        'redirect_uri'  => LOGIN_REDIRECT_SIGNUP,
        'code'          => get('code')
    ];

    dbg('OAuth constants & payload check', [
        'tokenURL'      => $tokenURL ?? 'UNDEFINED',
        'client_id'     => defined('OAUTH2_CLIENT_ID') ? OAUTH2_CLIENT_ID : 'UNDEFINED',
        'secret_set'    => defined('OAUTH2_CLIENT_SECRET') && !empty(OAUTH2_CLIENT_SECRET),
        'secret_len'    => defined('OAUTH2_CLIENT_SECRET') ? strlen(OAUTH2_CLIENT_SECRET) : 0,
        'secret_prefix' => defined('OAUTH2_CLIENT_SECRET') ? substr(OAUTH2_CLIENT_SECRET, 0, 4) . '***' : 'UNDEFINED',
        'redirect_uri'  => defined('LOGIN_REDIRECT_SIGNUP') ? LOGIN_REDIRECT_SIGNUP : 'UNDEFINED',
    ]);

    $token = apiRequest($tokenURL, $token_payload);
    dbg('Token response', $token);

    if (!$token || empty($token->access_token)) {
        render_header('Login Failed');
        if ($DEBUG) {
            echo '<pre>' . htmlspecialchars(print_r($token, true)) . '</pre>';
        }
        echo "<p>Failed to complete Discord login. Please try again.</p>";
        echo '<a class="btn" href="./signup.php?action=login&url=' . urlencode($signup_url) . '">Try again</a>';
        render_footer();
        exit();
    }

    $_SESSION['access_token'] = $token->access_token;

    // Fetch Discord user
    $discorduser = apiRequest($apiURLBase);
    dbg('Discord user response', $discorduser);

    if ($discorduser && !empty($discorduser->id)) {

        // Require verified email
        if (empty($discorduser->email) || empty($discorduser->verified)) {
            render_header('Email Verification Required');
            echo "<h3>Email verification required</h3>";
            echo "<p>Your Discord account must have a <strong>verified email</strong> to sign up.</p>";
            echo '<a class="btn" href="./signup.php?action=login&url=' . urlencode($signup_url) . '">Try logging in again</a>';
            render_footer();
            exit();
        }

        $_SESSION['discord_id'] = $discorduser->id;
        $_SESSION['email'] = $discorduser->email;
    }

    header('Location: ' . LOGIN_REDIRECT_SIGNUP);
    exit();
}

// Require Discord login first
if (!$discord_id) {
    dbg('No discord_id in session, prompting login');
    render_header('Sign Up');
    echo '<h3>Sign up</h3>';
    echo '<p>Connect your Discord account to continue.</p>';
    echo '<a class="btn" href="./signup.php?action=login&url=' . urlencode($signup_url) . '">Log in with Discord</a>';
    render_footer();
    exit();
}

// ---------------- CHECK IF USER IS ON THE DISCORD (VIA BOT API) ----------------
$discord_roles = eagle_get_roles($discord_id);
dbg('eagle_get_roles($discord_id) result', $discord_roles);

if ($discord_roles === false) {
    dbg('Access denied: eagle_get_roles returned false (not on Discord or API error)');
    render_header('Access Denied');
    echo "<h3>Sorry, no access</h3>";
    echo "<p>You must be on the Discord server to sign up.</p>";
    render_footer();
    exit();
}

// ---------------- CHECK IF ALREADY A MEMBER (DB ROLES) ----------------
$roles = get_roles($discord_id);
dbg('get_roles($discord_id) result', $roles);
$role_names = is_array($roles) ? array_column($roles, 'name') : [];

if (in_array('aurum_connected', $role_names, true)) {
    dbg('User already has aurum_connected role');
    render_header('Already a Member');
    echo "<h3>Already a member</h3>";
    echo "<p>You are already a member.</p>";
    render_footer();
    exit();
}

// ---------------- USERNAME & HOROSCOPE HANDLING ----------------
if (empty($_SESSION['username_set'])) {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !isset($_POST['username'])) {
        render_header('Complete Signup');
        echo '<h3>Complete signup</h3>
        <form method="post">
            <label>Username (cannot be changed later):
                <input type="text" name="username" required>
            </label>
            <label>Birth name:
                <input type="text" name="birth_name" required>
            </label>
            <label>Date of birth:
                <input type="datetime-local" name="born_date" step="1" required>
            </label>
            <label>City:
                <input type="text" name="city" required>
            </label>
            <label>Country:
                <input type="text" name="country" required>
            </label>
            <input type="submit" value="Submit">
        </form>';
        render_footer();
        exit();
    }

    $username   = trim($_POST['username'] ?? '');
    $birth_name = trim($_POST['birth_name'] ?? '');
    $born_date  = trim($_POST['born_date'] ?? '');
    $city       = trim($_POST['city'] ?? '');
    $country    = trim($_POST['country'] ?? '');

    if (!$username) {
        render_header('Error');
        echo "<p>Username cannot be empty.</p>";
        echo '<a class="btn" href="' . htmlspecialchars($signup_url) . '">Go back</a>';
        render_footer();
        exit();
    }
    if (!$birth_name || !$born_date || !$city || !$country) {
        render_header('Error');
        echo "<p>Horoscope info (birth name, date of birth, city, and country) is required.</p>";
        echo '<a class="btn" href="' . htmlspecialchars($signup_url) . '">Go back</a>';
        render_footer();
        exit();
    }

    $born_date_sql = str_replace('T', ' ', $born_date);
    if (strlen($born_date_sql) === 16) {
        $born_date_sql .= ':00';
    }

    dbg('Parsed POST inputs', [
        'username' => $username,
        'birth_name' => $birth_name,
        'born_date_sql' => $born_date_sql,
        'city' => $city,
        'country' => $country,
    ]);

    $set_res = set_username($username, $discord_id, $_SESSION['email'] ?? null);
    dbg('set_username() result', $set_res);

    if (!$set_res) {
        render_header('Error');
        echo '<p>Username is already taken. Please choose another.</p>';
        echo '<a class="btn" href="' . htmlspecialchars($signup_url) . '">Go back</a>';
        render_footer();
        exit();
    }

    $user_row = $db->fetchArray($db->query("SELECT id FROM users WHERE discord_id = ?", $discord_id));
    dbg('users lookup row', $user_row);
    $user_id  = $user_row['id'] ?? $discord_id;

    $insert_res = $db->query(
        "INSERT INTO user_astro (user_id, birth_name, city, country, born_date) VALUES (?, ?, ?, ?, ?)",
        $user_id,
        $birth_name,
        strtolower($city),
        strtolower($country),
        $born_date_sql
    );
    dbg('Horoscope INSERT result', $insert_res);

    $_SESSION['username_set'] = $username;
    render_header('Signup Complete');
    echo "<h3>Welcome!</h3>";
    echo "<p>Username set successfully: <strong>" . htmlspecialchars($username) . "</strong></p>";
} else {
    render_header('Signup Complete');
}

// ---------------- ROLE HANDLING ----------------
if (!in_array('aurum_connected', $role_names, true)) {
    if (function_exists('add_roles')) {
        $role_res = add_roles($discord_id, 'aurum_connected');
        dbg('add_roles(aurum_connected) result', $role_res);
    }
    echo "<p>Role <code>aurum_connected</code> set. Welcome!</p>";
}

// ---------------- FINISH ----------------
$_SESSION['signup_complete'] = true;

echo '<form action="' . htmlspecialchars($signup_url) . '"><input type="submit" value="Continue"></form>';
render_footer();
