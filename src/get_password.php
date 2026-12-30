<?php
require_once __DIR__ . '/include.php';
header('Content-Type: text/html; charset=UTF-8');

// --- 1. Ensure logged in ---
$uid   = $_SESSION['user_uid'] ?? null;
$email = $_SESSION['email']    ?? null;

if ($uid && !isset($_SESSION['user']['roles_ids'])) {
    set_user_session_by_uid($uid);
}

if (!$uid || !$email) {
    if (basename($_SERVER['PHP_SELF']) !== 'login.php') {
        header("Location: ./login.php?url=./get_password.php");
        exit;
    } else {
        die("Not logged in. Please authenticate via Login.");
    }
}

// --- 2. Role check ---
checkRoles('aurum_connected');

$discord_id = get_discord_id($_SESSION['user_id']);
if ($discord_id < 1) {
    die("This page generates a random password. You don’t have a Discord login, so it will lock your account.");
}

// --- Handle AJAX password generation ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['generate'])) {
    header('Content-Type: application/json');

    // --- 3. LDAP connection ---
    $ldap = get_ldap_connection();
    if (!$ldap) {
        echo json_encode(['success' => false, 'error' => 'LDAP connection failed']);
        exit;
    }

    // --- 4. Find user entry ---
    $search = ldap_search($ldap, LDAP_BASE_DN, "(mail=$email)");
    if (!$search) {
        echo json_encode(['success' => false, 'error' => 'LDAP search failed']);
        exit;
    }
    $entries = ldap_get_entries($ldap, $search);
    if ($entries["count"] == 0) {
        echo json_encode(['success' => false, 'error' => "User $email not found"]);
        exit;
    }
    $dn = $entries[0]["dn"];

    // --- 5. Generate random password ---
    $random_password = bin2hex(random_bytes(12));

    // --- 6. Update LDAP ---
    $result = @ldap_mod_replace($ldap, $dn, ['userPassword' => $random_password]);
    if (!$result) {
        echo json_encode(['success' => false, 'error' => 'Failed to update LDAP: ' . ldap_error($ldap)]);
        exit;
    }

    // --- 7. Update DB ---
    $db->query("UPDATE users SET last_pass_generated = NOW() WHERE name = ?", $uid);

    // --- 8. Return password ---
    echo json_encode(['success' => true, 'password' => $random_password]);
    exit;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>LDAP Password Management</title>
<style>
body { font-family: Arial, sans-serif; margin: 40px; }
h2 { color: #333; }
button { padding: 8px 16px; margin-top: 10px; cursor: pointer; }
#password { display: none; font-weight: bold; margin-left: 10px; color: darkred; }
#password-container { margin-top: 15px; }
</style>
<script>
async function generatePassword() {
    const formData = new FormData();
    formData.append('generate', '1');

    const response = await fetch('', { method: 'POST', body: formData });
    const data = await response.json();

    if (data.success) {
        // Store password but keep hidden
        const passEl = document.getElementById('password');
        passEl.textContent = data.password;
        document.getElementById('password-container').style.display = 'block';
        passEl.style.display = 'none';
    } else {
        alert("Error: " + data.error);
    }
}

function togglePassword() {
    const passEl = document.getElementById('password');
    if (passEl.style.display === 'none') {
        passEl.style.display = 'inline';
    } else {
        passEl.style.display = 'none';
    }
}
</script>
</head>
<body>
<h2>LDAP Password for <?= htmlspecialchars($uid) ?></h2>
<p>Click the button to generate a new password and update it in LDAP.</p>

<button onclick="generatePassword()">Generate Password</button>

<div id="password-container" style="display:none;">
    <button onclick="togglePassword()">Show/Hide Password</button>
    <span id="password"></span>
</div>
</body>
</html>
