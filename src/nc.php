<?php
ini_set('display_errors', 1);
ini_set('error_reporting', E_ALL);
session_start();
require_once __DIR__ . '/include.php';

// Check if user is logged in
$uid = $_SESSION['user_uid'] ?? null;
$email = $_SESSION['email'] ?? null;
if (!$uid || !$email) {
    die("[DEBUG] Not logged in!");
}

// LDAP Connection and User Search
$ldap = get_ldap_connection();
$search = ldap_search($ldap, LDAP_BASE_DN, "(mail=$email)");
$entries = ldap_get_entries($ldap, $search);

if ($entries["count"] == 0) {
    die("[DEBUG] No LDAP entry found for $email");
}
$dn = $entries[0]["dn"];
echo "[DEBUG] LDAP DN: $dn\n";

// Get user data and determine password
$userRow = $db->query("SELECT * FROM users WHERE name = ?", $uid)->fetchArray();
$randomPass = $userRow['random_pass'] ?? 0;

if ($randomPass) {
    try {
        // Generate a random password and set it in LDAP
        $passwordToUse = bin2hex(random_bytes(16));
        $result = ldap_mod_replace($ldap, $dn, ['userPassword' => [$passwordToUse]]);
        if (!$result) {
            echo "[DEBUG] Failed to set random LDAP password: " . ldap_error($ldap) . "\n";
        } else {
            echo "[DEBUG] Random LDAP password set: " . $passwordToUse . "\n";
        }
    } catch (Exception $e) {
        die("[DEBUG] Error generating random password: " . $e->getMessage());
    }
} else {
    // Use the salted password from the database
    $salt = trim(file_get_contents(__DIR__ . '/salt.txt'));
    $passwordToUse = hash('sha256', $salt . $userRow['nc_app_password']);
    echo "[DEBUG] Using DB salted password: " . $passwordToUse . "\n";
}

// Nextcloud Talk API v31 Request
// The correct endpoint for fetching conversations is `/room` with `lookIntoFuture=0`.
$ncBase = "https://nextcloud.yetanotherprojecttosavetheworld.org/ocs/v2.php/apps/spreed/api/v1/room";
$ch = curl_init("$ncBase?lookIntoFuture=0");
curl_setopt($ch, CURLOPT_RETURNTRANSFER, 1);
curl_setopt($ch, CURLOPT_USERPWD, "$uid:$passwordToUse");
curl_setopt($ch, CURLOPT_HTTPHEADER, ['OCS-APIRequest: true']);
$response = curl_exec($ch);
$httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

echo "[DEBUG] GET /ocs/v2.php/apps/spreed/api/v1/room?lookIntoFuture=0 => HTTP $httpCode\n";
echo "[DEBUG] Rooms response: " . $response . "\n";

// Decode and process the JSON response
$data = json_decode($response, true);

if (isset($data['ocs']['meta']['statuscode']) && $data['ocs']['meta']['statuscode'] !== 200) {
    echo "[DEBUG] Nextcloud API returned an error: " . ($data['ocs']['meta']['message'] ?? 'Unknown error') . "\n";
} elseif (!isset($data['ocs']['data']) || empty($data['ocs']['data'])) {
    echo "[DEBUG] No rooms found or invalid response\n";
} else {
    echo "[DEBUG] Rooms:\n";
    foreach ($data['ocs']['data'] as $room) {
        echo "- " . ($room['displayname'] ?? $room['id']) . "\n";
    }
}
?>
