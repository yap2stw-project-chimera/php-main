<?php
include("./include.php");  // starts session and sets $db
require_once("./functions.php");

error_reporting(E_ALL);
ini_set('max_execution_time', 300);

define('OIDC_PROXY_URL', 'https://auth.awoawo.org/auth/openid');
define('CLIENT_ID', 'ch_sys');
define('REDIRECT_URI', 'https://www.awoawo.org/ch_sys/login.php');

// Handle logout
if (get('action') === 'logout') {
    logout_user();
    header("Location: login.php");
    die();
}

// Preserve after-login redirect
if ($afterlogin = get('url')) {
    $_SESSION['afterlogin'] = $afterlogin;
}

// Start login via OIDC
if (get('action') === 'login') {
    $state = bin2hex(random_bytes(16));
    $_SESSION['oidc_state'] = $state;

    $params = [
        'client_id' => CLIENT_ID,
        'redirect_uri' => REDIRECT_URI,
        'response_type' => 'code',
        'scope' => 'identify email',
        'state' => $state
    ];

    header('Location: ' . OIDC_PROXY_URL . '/authorize?' . http_build_query($params));
    die();
}

// Handle OIDC callback
if (get('code') && get('state')) {
    $code = get('code');
    $returned_state = get('state');

    if (!isset($_SESSION['oidc_state']) || $returned_state !== $_SESSION['oidc_state']) {
        die("Invalid state. Possible CSRF attack.");
    }
    unset($_SESSION['oidc_state']);

    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, OIDC_PROXY_URL . '/token');
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query([
        'grant_type' => 'authorization_code',
        'code' => $code,
        'client_id' => CLIENT_ID,
        'redirect_uri' => REDIRECT_URI
    ]));

    $response = curl_exec($ch);
    curl_close($ch);

    $tokenData = json_decode($response, true);
    if (!isset($tokenData['id_token'])) {
        die("Error: Failed to get ID token from OIDC proxy.");
    }

    // Decode ID token
    $jwt_parts = explode('.', $tokenData['id_token']);
    if (count($jwt_parts) !== 3) die("Invalid ID token format.");
    $payload = json_decode(base64_decode(strtr($jwt_parts[1], '-_', '+/')), true);
    if (!$payload) die("Failed to decode ID token payload.");


print_r($payload);
    // Use username (sub) to login via DB
    if (!login_by_username($payload['sub'])) {
        die("User not found in DB.");
    }

    // Redirect after login
    if ($url = $_SESSION['afterlogin'] ?? null) {
        unset($_SESSION['afterlogin']);
        header("Location: $url");
        die();
    }

    header("Location: ../");
    die();
}

// Not logged in
echo '<h3>Not logged in</h3>';
echo '<p><a href="?action=login">Log In</a></p>';
die();
