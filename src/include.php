<?php
// include.php

// --- Error handling ---
if (PHP_SAPI === 'cli') {
    // Show all errors in CLI
    ini_set('display_errors', 1);
    ini_set('display_startup_errors', 1);
    error_reporting(E_ALL);
} else {
    // Web behavior
    ini_set('display_errors', 1);
    ini_set('log_errors', 1);
    ini_set('error_log', '/home/yap2stw/var/log/php_errors.log');
}

// --- Includes ---
require_once __DIR__ . "/config.php";
require_once __DIR__ . "/functions.php";
require_once __DIR__ . "/db.php";



// --- Database ---
$db = new db($dbhost, $dbuser, $dbpass, $dbname);

// --- Session ---
if (session_status() === PHP_SESSION_NONE && PHP_SAPI !== 'cli') {
    session_start();
}
// If logged in with uid but no full session yet → fill it
if (!empty($_SESSION['user_uid'])) {
    set_user_session_by_uid($_SESSION['user_uid']);
}

if (!empty($_SESSION['user_uid'])) {
    if (empty($_SESSION['user']['roles'])) {
        $_SESSION['user']['roles'] = get_roles_by_uid($_SESSION['user_uid']);
    }
} else {
    // Not logged in → no roles
    $_SESSION['user']['roles'] = [];
}



