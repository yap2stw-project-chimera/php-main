<?php
/**
 * get_password.php
 *
 * Generates a random LDAP password for the user and updates it in LDAP using the backend.
 */

require_once __DIR__ . '/include.php';


// --- 2. Role check ---
checkRoles('newMember', 'member');

print_r($_SESSION);

