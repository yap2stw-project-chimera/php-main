<?php
/**
 * user_settings.php
 *
 * Edit LDAP attributes including custom 'chrimeraPerson' fields.
 */

require_once __DIR__ . '/include.php';

// --- 2. Role check ---
checkDiscordRole('aurum_connected');

// --- 3. Get user email ---
$email = get_user_email_by_discord_id($discord_id);
if (!$email) die("Could not find email address for this Discord ID.");

// --- 4. LDAP connection ---
$ldap = get_ldap_connection();
if (!$ldap) die("Failed to connect to LDAP server.");

// --- 5. Find user entry ---
$search = ldap_search($ldap, LDAP_BASE_DN, "(mail=$email)");
$entries = ldap_get_entries($ldap, $search);
if ($entries["count"] == 0) die("User not found in LDAP.");
$dn = $entries[0]["dn"];
$user_attributes = array_change_key_case($entries[0], CASE_LOWER);

// --- 6. Attach chrimeraPerson if missing ---
$objectClasses = array_values($user_attributes['objectclass'] ?? []);
if (!in_array('chrimeraPerson', $objectClasses)) {
    $result = @ldap_mod_add($ldap, $dn, ['objectClass' => ['chrimeraPerson']]);
    if (!$result) {
        $message = "Failed to attach chrimeraPerson: " . ldap_error($ldap);
    } else {
        // Refresh attributes
        $search = ldap_search($ldap, LDAP_BASE_DN, "(mail=$email)");
        $entries = ldap_get_entries($ldap, $search);
        $user_attributes = array_change_key_case($entries[0], CASE_LOWER);
    }
}

// --- 7. Fields to edit ---
$fields = [
    'phone' => 'telephonenumber',
    'website' => 'labeleduri',
    'address' => 'postaladdress',
    'twitter' => 'twitterhandle',
    'fediverse' => 'fediversehandle',
    'organisation' => 'o',
    'role' => 'title',
    'headline'  => 'headline',
    'birthdate' => 'birthDate',
    'biography' => 'description',
    'pronouns' => 'pronouns'
];

$message = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $updates = [];

    foreach ($fields as $key => $attr) {
        $val = trim($_POST[$key] ?? '');
        if ($val === '') continue;

        // Phone validation
        if ($key === 'phone' && !preg_match('/^\+?[0-9\s\-\(\)]+$/', $val)) {
            $message = "Invalid phone number format.";
            break;
        }

        // Birthdate conversion DD-MM-YYYY -> YYYYMMDD000000Z
        if ($key === 'birthdate' && $val !== '') {
            if (!preg_match('/^(\d{2})-(\d{2})-(\d{4})$/', $val, $matches)) {
                $message = "Invalid birthdate format. Use DD-MM-YYYY.";
                break;
            }
            $val = $matches[3] . $matches[2] . $matches[1] . '000000Z';
        }

        $updates[$attr] = $val;
    }

    if (!empty($updates) && empty($message)) {
        if (@ldap_mod_replace($ldap, $dn, $updates)) {
            $message = "LDAP attributes updated successfully.";

            // Refresh attributes
            $search = ldap_search($ldap, LDAP_BASE_DN, "(mail=$email)");
            $entries = ldap_get_entries($ldap, $search);
            $user_attributes = array_change_key_case($entries[0], CASE_LOWER);
        } else {
            $message = "Failed to update LDAP: " . ldap_error($ldap);
        }
    } elseif (empty($updates)) {
        $message = "No fields to update.";
    }
}

// --- 8. Pre-fill form ---
$current_values = [];
foreach ($fields as $key => $attr) {
    $ldap_attr = strtolower($attr);
    $current_values[$key] = $user_attributes[$ldap_attr][0] ?? '';

    if ($key === 'birthdate' && !empty($current_values[$key])) {
        $ld = $current_values[$key];
        if (strlen($ld) >= 8) {
            $current_values[$key] = substr($ld,6,2) . '-' . substr($ld,4,2) . '-' . substr($ld,0,4);
        } else {
            $current_values[$key] = '';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>Edit LDAP Info</title>
<style>
body { font-family: Arial; margin: 40px; }
form { display: flex; flex-direction: column; max-width: 500px; }
label { margin-top: 10px; font-weight: bold; }
input, textarea { padding: 6px; margin-top: 4px; width: 100%; }
button { margin-top: 20px; padding: 10px; cursor: pointer; }
.message { margin-top: 20px; font-weight: bold; color: green; }
</style>
</head>
<body>
<h2>Edit LDAP Info for <?= htmlspecialchars($email) ?></h2>
<?php if (!empty($message)) echo "<div class='message'>" . htmlspecialchars($message) . "</div>"; ?>
<form method="post">
<?php foreach ($fields as $key => $attr): ?>
    <label for="<?= $key ?>"><?= ucfirst($key) ?></label>
    <?php if ($key === 'birthdate'): ?>
        <input type="text" name="<?= $key ?>" id="<?= $key ?>" value="<?= htmlspecialchars($current_values[$key]) ?>" placeholder="DD-MM-YYYY">
    <?php elseif (in_array($key, ['address','biography'])): ?>
        <textarea name="<?= $key ?>" id="<?= $key ?>"><?= htmlspecialchars($current_values[$key]) ?></textarea>
    <?php else: ?>
        <input type="text" name="<?= $key ?>" id="<?= $key ?>" value="<?= htmlspecialchars($current_values[$key]) ?>">
    <?php endif; ?>
<?php endforeach; ?>
    <button type="submit">Update LDAP</button>
</form>
</body>
</html>
