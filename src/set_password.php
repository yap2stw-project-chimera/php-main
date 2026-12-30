<?php
/**
 * set_password.php
 *
 * Allows the user identified by a session to set their own LDAP password.
 */

require_once __DIR__ . '/include.php';

// --- 1. Ensure logged in ---
$uid    = $_SESSION['user_uid'] ?? null;
$email  = $_SESSION['email'] ?? null;

// Populate roles_ids if missing
if ($uid && !isset($_SESSION['user']['roles_ids'])) {
    set_user_session_by_uid($uid);
}

if (!$uid || !$email) {
    // Prevent redirect loops
    if (basename($_SERVER['PHP_SELF']) !== 'login.php') {
        header("Location: ./login.php?url=./set_password.php");
        exit;
    } else {
        die("Not logged in. Please authenticate via Login.");
    }
}

// --- 2. Role check (allow multiple roles) ---
checkRoles('aurum_connected');

$ldap = get_ldap_connection();
if (!$ldap) {
    die("Failed to connect to LDAP server.");
}

$search = ldap_search($ldap, LDAP_BASE_DN, "(mail=$email)");
if (!$search) {
    die("LDAP search failed: " . ldap_error($ldap));
}

$entries = ldap_get_entries($ldap, $search);
if ($entries["count"] == 0) {
    die("User with email " . htmlspecialchars($email) . " not found in LDAP.");
}
$dn = $entries[0]["dn"];

// --- 3. Handle form submission ---
$message = '';
$is_success = false;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $password = $_POST['password'] ?? '';
    $password_confirm = $_POST['password_confirm'] ?? '';

    if (empty($password) || empty($password_confirm)) {
        $message = "Please fill in both password fields.";
    } elseif ($password !== $password_confirm) {
        $message = "Passwords do not match.";
    } elseif (strlen($password) < 12) {
        $message = "Password must be at least 12 characters.";
    } else {
        // Update LDAP with the clear-text password.
        // The LDAP server will handle the hashing internally.
        $result = @ldap_mod_replace($ldap, $dn, ['userPassword' => $password]);

        if ($result === false) {
            $err = ldap_error($ldap);
            $message = "Failed to set password in LDAP for " . htmlspecialchars($email) . ": $err";
        } else {
            $message = "Password successfully updated for " . htmlspecialchars($email) . ".";
            $is_success = true;
        }
    }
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
form { margin-top: 20px; }
input[type="password"] { padding: 8px; margin: 5px 0; width: 300px; }
button { padding: 8px 16px; margin-top: 10px; cursor: pointer; }
.message { margin-top: 15px; font-weight: bold; }
.error { color: darkred; }
.success { color: green; }
</style>
<script>
document.addEventListener('DOMContentLoaded', () => {
    const form = document.querySelector('form');
    form.addEventListener('submit', (e) => {
        const password = document.querySelector('input[name="password"]').value;
        const passwordConfirm = document.querySelector('input[name="password_confirm"]').value;
        const messageDiv = document.querySelector('.message');

        if (password !== passwordConfirm) {
            e.preventDefault();
            messageDiv.textContent = 'Passwords do not match.';
            messageDiv.className = 'message error';
        } else if (password.length < 12) {
            e.preventDefault();
            messageDiv.textContent = 'Password must be at least 12 characters.';
            messageDiv.className = 'message error';
        } else {
            // Clear message if validation passes
            messageDiv.textContent = '';
        }
    });
});
</script>
</head>
<body>
<h2>Set LDAP Password for <?= htmlspecialchars($uid) ?></h2>

<form method="post">
    <label>New Password:</label><br>
    <input type="password" name="password" required minlength="12"><br>
    <label>Confirm New Password:</label><br>
    <input type="password" name="password_confirm" required minlength="12"><br>
    <button type="submit">Set Password</button>
</form>

<?php if ($message): ?>
    <div class="message <?= $is_success ? 'success' : 'error' ?>">
        <?= htmlspecialchars($message) ?>
    </div>
<?php endif; ?>

</body>
</html>
