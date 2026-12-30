<?php
// ssh_auth.php - Updated to handle both machine names and IDs

header('Content-Type: application/json');

require_once __DIR__ . "/include.php";
require_once __DIR__ . "/redis_functions.php";

$expected_auth_key = 'Bearer '.$mcp_auth_key;
$auth_key = trim(@$_SERVER['HTTP_AUTHORIZATION']) ?? '';
if ($auth_key !== $expected_auth_key) {
    error_log("SSH Auth: Invalid API key provided. Expected: $expected_auth_key, Got: $auth_key");
    http_response_code(401);
    echo json_encode(['error' => 'Invalid API key']);
    exit;
}

$input = json_decode(file_get_contents('php://input'), true);
$action = $input['action'] ?? '';
$username = $input['username'] ?? '';
$token = $input['token'] ?? '';
$machine_id = $input['machine_id'] ?? '';

error_log("SSH Auth API called: action=$action, username=$username, machine_id=$machine_id");

if ($action === 'get_user_id') {
    $token = $input['token'] ?? '';
    if (!$token) {
        http_response_code(400);
        echo json_encode(['error' => 'Missing token']);
        exit;
    }
    $qUser = $db->query(
        "SELECT user_id FROM user_auth_strings WHERE auth_string = ?",
        $token
    );
    $result = $db->fetchArray($qUser);
    if (!$result) {
        http_response_code(401);
        echo json_encode(['error' => 'Invalid token']);
        exit;
    }
    $user_id = $result['user_id'];
    http_response_code(200);
    echo json_encode(['user_id' => $user_id]);
    exit;
}




if ($action === 'validate') {
    // Basic token validation only
    $qUser = $db->query(
        "SELECT u.id FROM users u
         JOIN user_auth_strings uat ON u.id = uat.user_id
         WHERE u.name = ? AND uat.auth_string = ?",
        $username, $token
    );
    $user = $db->fetchArray($qUser);

    if (!$user) {
        error_log("SSH Auth validate: Invalid token for $username");
        http_response_code(401);
        echo json_encode(['valid' => false]);
        exit;
    }

    echo json_encode(['valid' => true]);
    exit;
}

// All other actions require prior authentication
$qUser = $db->query(
    "SELECT u.id FROM users u
     JOIN user_auth_strings uat ON u.id = uat.user_id
     WHERE u.name = ? AND uat.auth_string = ?",
    $username, $token
);
$user = $db->fetchArray($qUser);

if (!$user) {
    error_log("SSH Auth: Invalid credentials for username=$username");
    http_response_code(401);
    echo json_encode(['error' => 'Invalid credentials']);
    exit;
}

$user_id = $user['id'];
error_log("User authenticated: user_id=$user_id");

if ($action === 'get_machines') {
    $qMachines = $db->query("SELECT id AS machine_id, name, hostname, port, has_passphrase FROM ssh_machines WHERE user_id = ?", $user_id);
    $machines = $db->fetchAll($qMachines);
    error_log("Found " . count($machines) . " machines for user_id=$user_id");
    echo json_encode($machines);

} elseif ($action === 'check_token') {
    $username = $input['username'] ?? null;
    $token = $input['token'] ?? null;

    if (!$username || !$token) {
        http_response_code(400);
        echo json_encode(['error' => 'Missing username or token']);
        exit;
    }

    // Verify user and token validity
    $result = $db->query("
        SELECT id 
        FROM users 
        WHERE username = ? 
        AND token = ? 
        AND token_expires > NOW()
    ", $username, $token)->fetchArray();

    if (!empty($result['id'])) {
        echo json_encode(['valid' => true]);
    } else {
        echo json_encode(['valid' => false]);
    }

    exit;

} elseif ($action === 'check_group') {
    $groups = $input['groups'] ?? [];

    if (empty($groups) || !is_array($groups)) {
        http_response_code(400);
        echo json_encode(['error' => 'Missing or invalid groups parameter']);
        exit;
    }

    // Get all role names for this user
    $roles = $db->query("
        SELECT r.name
        FROM roles r
        INNER JOIN user_roles ur ON ur.role_id = r.id
        WHERE ur.user_id = ?
    ", $user_id)->fetchAll();

    $user_roles = [];
    foreach ($roles as $r) {
        $user_roles[] = $r['name'];
    }

    // Check for any match between user roles and requested groups
    $has_match = false;
    foreach ($groups as $group) {
        if (in_array($group, $user_roles, true)) {
            $has_match = true;
            break;
        }
    }

    echo json_encode(['match' => $has_match]);
    exit;

} elseif ($action === 'get_credentials') {
    if (empty($machine_id)) {
        error_log("SSH Auth: Missing machine_id parameter");
        http_response_code(400);
        echo json_encode(['error' => 'Missing machine_id parameter']);
        exit;
    }

    error_log("Getting credentials for machine_id: $machine_id, user_id: $user_id");
    
    $qCreds = $db->query("SELECT id, private_key, hostname, username, port, has_passphrase, name FROM ssh_machines WHERE user_id = ?", $user_id);
    $all_machines = $db->fetchAll($qCreds);
    
    $target_machine = null;
    foreach ($all_machines as $machine) {
        if ($machine['id'] == $machine_id || $machine['name'] == $machine_id) {
            $target_machine = $machine;
            break;
        }
    }

    if (!$target_machine) {
        error_log("SSH Auth: Machine not found - machine_id=$machine_id, user_id=$user_id");
        http_response_code(404);
        echo json_encode(['error' => 'Machine not found or no access']);
        exit;
    }

    error_log("Found machine: " . $target_machine['name'] . " (ID: " . $target_machine['id'] . ")");

    try {
        $decrypted_private_key = decrypt_data($target_machine['private_key']);
    } catch (Exception $e) {
        error_log("Failed to decrypt private key: " . $e->getMessage());
        http_response_code(500);
        echo json_encode(['error' => 'Failed to decrypt private key.']);
        exit;
    }

    $response = [
        'host' => $target_machine['hostname'],
        'port' => $target_machine['port'],
        'privateKey' => $decrypted_private_key,
        'username' => $target_machine['username'],
        'name' => $target_machine['name'],
        'actual_machine_id' => $target_machine['id']
    ];

    if ($target_machine['has_passphrase']) {
        $encrypted_passphrase = getPasswordFromRedis($user_id, $target_machine['id']);
        if ($encrypted_passphrase) {
            try {
                $decrypted_passphrase = decrypt_data($encrypted_passphrase);
                $response['passphrase'] = $decrypted_passphrase;
                removePasswordFromRedis($user_id, $target_machine['id']);
                error_log("Passphrase retrieved and removed from Redis");
            } catch (Exception $e) {
                error_log("Failed to decrypt Redis passphrase: " . $e->getMessage());
            }
        } else {
            error_log("No passphrase found in Redis for user_id=$user_id, machine_id=" . $target_machine['id']);
        }
    }

    error_log("Successfully returning credentials for machine: " . $target_machine['name']);
    echo json_encode($response);

} else {
    error_log("SSH Auth: Invalid action requested: $action");
    http_response_code(400);
    echo json_encode(['error' => 'Invalid action']);
}
?>
