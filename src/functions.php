<?php
declare(strict_types=1);

// Token from `api_tokens` where description = 'salt_daemon'
if (!defined('SALT_DAEMON_URL')) {
    define('SALT_DAEMON_URL', 'http://127.0.0.1:8765/salt');
}
if (!defined('SALT_DAEMON_TOKEN')) {
    define('SALT_DAEMON_TOKEN', getenv('SALT_DAEMON_TOKEN') ?: '7625b1a965c2c6f8e51f9771f16467263b7fdd27afa49fdba75be0f2db12c3b7');
}

function get_master_salt(): string
{
    static $cached = null;
    if ($cached !== null) {
        return $cached;
    }

    $ch = curl_init(SALT_DAEMON_URL);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 5,
        CURLOPT_HTTPHEADER => [
            'Authorization: Bearer ' . SALT_DAEMON_TOKEN,
        ],
    ]);
    $response = curl_exec($ch);
    $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($httpCode !== 200 || $response === false) {
        throw new RuntimeException("Salt daemon error (HTTP {$httpCode}): {$response}");
    }

    $data = json_decode($response, true);
    if (empty($data['salt'])) {
        throw new RuntimeException('Salt daemon returned empty salt.');
    }

    $cached = (string)$data['salt'];
    return $cached;
}

function _salt_enc_key(): string
{
    return hash_hkdf('sha256', get_master_salt(), 32, 'awoawo-encrypt-v1');
}

function _salt_hmac_key(): string
{
    return hash_hkdf('sha256', get_master_salt(), 32, 'awoawo-hmac-v1');
}

/**
 * Reversible authenticated encryption (XChaCha20-Poly1305) for outbound API keys & SSH keys.
 */
function salt_encrypt(string $plaintext): string
{
    if ($plaintext === '' || str_starts_with($plaintext, 'v1:')) {
        return $plaintext;
    }
    $nonce = random_bytes(SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES);
    $cipher = sodium_crypto_aead_xchacha20poly1305_ietf_encrypt(
        $plaintext,
        '',
        $nonce,
        _salt_enc_key()
    );
    return 'v1:' . base64_encode($nonce . $cipher);
}

/**
 * Decrypts v1:... values; returns legacy plaintext untouched so you can migrate gradually.
 */
function salt_decrypt(?string $stored): string
{
    if ($stored === null || $stored === '' || !str_starts_with($stored, 'v1:')) {
        return (string)$stored;
    }
    $raw = base64_decode(substr($stored, 3), true);
    if ($raw === false) {
        throw new RuntimeException('Invalid encrypted payload.');
    }
    $nonceLen = SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES;
    $nonce = substr($raw, 0, $nonceLen);
    $cipher = substr($raw, $nonceLen);
    $plain = sodium_crypto_aead_xchacha20poly1305_ietf_decrypt($cipher, '', $nonce, _salt_enc_key());
    if ($plain === false) {
        throw new RuntimeException('Decryption failed (wrong master salt or tampered data).');
    }
    return $plain;
}

/**
 * One-way salted HMAC-SHA256 for inbound tokens you only verify (e.g. api_tokens.token).
 */
function hash_api_token(string $plainToken): string
{
    return hash_hmac('sha256', $plainToken, _salt_hmac_key());
}



function discordInvite() {
    $invite = "https://discord.gg/D3xwCnt86Y";
    echo "<p>Please join the Discord server to continue:<br><a href=\"$invite\" target=\"_blank\">yap2stw discord</a></p>";
}


function apiRequest($url, $post=FALSE, $headers=array()) {
  $ch = curl_init($url);
  curl_setopt($ch, CURLOPT_IPRESOLVE, CURL_IPRESOLVE_V4);
  curl_setopt($ch, CURLOPT_RETURNTRANSFER, TRUE);

  $response = curl_exec($ch);


  if($post)
    curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($post));

  $headers[] = 'Accept: application/json';

  if(session('access_token'))
    $headers[] = 'Authorization: Bearer ' . session('access_token');

  curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);

  $response = curl_exec($ch);
  return json_decode($response);
}

function get($key, $default=NULL) {
  return array_key_exists($key, $_GET) ? $_GET[$key] : $default;
}

function session($key, $default=NULL) {
  return array_key_exists($key, $_SESSION) ? $_SESSION[$key] : $default;
}

/**
 * Haalt de encryptiesleutel op van de veilige locatie.
 * @return string De binaire encryptiesleutel.
 * @throws Exception Als het sleutelbestand niet kan worden gelezen.
 */
function get_encryption_key() {
    $key_path = "/var/www/ssh_secret.key";
    if (!file_exists($key_path) || !is_readable($key_path)) {
        throw new Exception("Encryption key file not found or not readable!");
    }
    $key = base64_decode(trim(file_get_contents($key_path)), true);
    if ($key === false || strlen($key) !== 32) {
        throw new Exception("Invalid key length. Expected 32 bytes for AES-256-CBC.");
    }
    return $key;
}


/**
 * Versleutelt data met AES-256-CBC.
 * De Initialisatie Vector (IV) wordt meegestuurd en is uniek per versleuteling.
 * Dit is de 'salt' in dit encryptieproces.
 * @param string $data De te versleutelen string.
 * @return string De Base64-gecodeerde versleutelde data inclusief IV.
 */
function encrypt_data($data) {
    if (empty($data)) {
        return '';
    }
    $key = get_encryption_key();
    $iv_size = openssl_cipher_iv_length('aes-256-cbc');
    $iv = openssl_random_pseudo_bytes($iv_size); // Creëer een willekeurige IV
    $encrypted = openssl_encrypt($data, 'aes-256-cbc', $key, OPENSSL_RAW_DATA, $iv);

    // Combineer de IV met de versleutelde data en encodeer het geheel
    return base64_encode($iv . $encrypted);
}

/**
 * Ontsleutelt data die is versleuteld met de encrypt_data functie.
 * @param string $encrypted_data_b64 De Base64-gecodeerde versleutelde data.
 * @return string De ontsleutelde data.
 */
function decrypt_data($encrypted_data_b64) {
    if (empty($encrypted_data_b64)) {
        return '';
    }
    $key = get_encryption_key();
    $data = base64_decode($encrypted_data_b64);
    $iv_size = openssl_cipher_iv_length('aes-256-cbc');
    
    // Extra controle om te voorkomen dat er een fout optreedt als de data corrupt is
    if (strlen($data) <= $iv_size) {
        return false; // Of gooi een error
    }

    $iv = substr($data, 0, $iv_size);
    $encrypted_data = substr($data, $iv_size);

    return openssl_decrypt($encrypted_data, 'aes-256-cbc', $key, OPENSSL_RAW_DATA, $iv);
}

function get_agents() {
    global $assist;

    if (!file_exists($assist)) {
        throw new Exception("Assist script not found at $assist");
    }

    // Call the script with --list-agents and --cli for plain output
    $cmd = escapeshellcmd("python3 $assist --list-agents");
    exec($cmd, $output, $return_var);

    if ($return_var !== 0) {
        throw new Exception("Assist.py failed: " . implode("\n", $output));
    }

    $agents = [];
    foreach ($output as $line) {
        // Expected format: "Agent Name (ID: agent_id)" OR "agent_id" if CLI simplified
        if (preg_match('/^(.*) \(ID: (.*)\)$/', $line, $matches)) {
            $agents[] = [
                'name' => trim($matches[1]),
                'id' => trim($matches[2])
            ];
        } else {
            // fallback: line is ID, use it as name too
            $agents[] = [
                'name' => trim($line),
                'id' => trim($line)
            ];
        }
    }

    return $agents;
}

function get_user_selected_agent($user) {
    global $db;

    // Resolve user id + roles first
    if (is_numeric($user)) {
        $stmt = $db->query("SELECT id, agent,selected_agent FROM users WHERE id = ? LIMIT 1", [$user]);
    } else {
        $stmt = $db->query("SELECT id, agent,selected_agent FROM users WHERE name = ? LIMIT 1", [$user]);
    }

    $userRow = $db->fetchArray($stmt);
    if (!$userRow) {
        return null; // user not found
    }

    $user_id = $userRow['id'];
    $selected_agent = $userRow['selected_agent'] ?? null;

    $direct_agent = $userRow['agent'] ?? null;

    // 1. Selected agent
    if (!empty($selected_agent)) {
        return $selected_agent;
    }

    // 2. Direct user agent
    if (!empty($direct_agent)) {
        return $direct_agent;
    }

    // 3. Check group agents
    $stmt = $db->query("
        SELECT ga.agent_id
        FROM user_roles ur
        JOIN group_agents ga ON ur.role_id = ga.role_id
        WHERE ur.user_id = ?
        ORDER BY ga.priority ASC
        LIMIT 1
    ", [$user_id]);

    $groupRow = $db->fetchArray($stmt);
    if ($groupRow && !empty($groupRow['agent_id'])) {
        return $groupRow['agent_id'];
    }

    // 3. Nothing found
    return null;
}



/**
 * Get a user's roles by their username (uid) instead of Discord ID.
 * Returns an array of role IDs.
 */
function get_roles_ids_by_uid(string $uid): array {
    global $db;

    $user = $db->query("SELECT id FROM users WHERE name = ?", $uid)->fetchArray();
    if (!$user) return [];

    $stmt = $db->query("
        SELECT r.role_id
        FROM roles r
        INNER JOIN user_roles ur ON r.id = ur.role_id
        WHERE ur.user_id = ?
    ", $user['id']);

    $roles = $db->fetchAll($stmt);
    return array_map(fn($r) => $r['role_id'], $roles);
}

/**
 * Fetch Home Assistant actions accessible by a given username (uid)
 */
function ai_auth_string(): string {
    global $db;

    // Get username
    $db->query("SELECT name FROM users WHERE id = ?", $_SESSION['user_id']);
    $row = $db->fetchArray();

    if (!$row) {
        throw new Exception("No user");
    }

    $username = $row['name'];

    // Generate auth string
    $auth_string = bin2hex(random_bytes(16));

    // Store auth string in user_auth_strings table
    $db->query(
        "INSERT INTO user_auth_strings (user_id, auth_string) VALUES (?, ?)",
        $_SESSION['user_id'],
        $auth_string
    );

    return $username . '@' . $auth_string;
}

/**
 * Delete an auth string for the current user
 */
function ai_delete_auth_string(string $user_auth): bool {
    global $db;

    // Split username@auth_string
    $parts = explode("@", $user_auth, 2);
    if (count($parts) !== 2) {
      return 0;
    }

    list($username, $auth_string) = $parts;

    // Delete the auth string from the DB for this user
    $db->query(
        "DELETE uas FROM user_auth_strings uas
         JOIN users u ON uas.user_id = u.id
         WHERE u.name = ? AND uas.auth_string = ?",
        $username,
        $auth_string
    );

    return 1;
}



function get_hass_actions_by_uid(string $uid): array {
    global $db;

    $role_ids = get_roles_ids_by_uid($uid);
    if (empty($role_ids)) {
        // Only return public actions (required_role IS NULL)
        return $db->fetchAll($db->query("
            SELECT a.*, NULL AS role_name
            FROM hass_actions a
            WHERE a.required_role IS NULL
            ORDER BY a.name
        "));
    }

    $placeholders = implode(',', array_fill(0, count($role_ids), '?'));
    $stmt = $db->query("
        SELECT a.*, r.name AS role_name
        FROM hass_actions a
        LEFT JOIN roles r ON a.required_role = r.role_id
        WHERE a.required_role IS NULL OR a.required_role IN ($placeholders)
        ORDER BY a.required_role, a.name
    ", ...$role_ids);

    return $db->fetchAll($stmt);
}

/**
 * Populate session for uid and include roles array.
 */
function set_user_session_by_uid(string $uid): void {
    global $db;

    // Fetch user by uid
    $qUser = $db->query("SELECT * FROM users WHERE name = ?", $uid);
    $user = $db->fetchArray($qUser);

    if (!$user) {
        die("User not found for uid: " . htmlspecialchars($uid));
    }

    // Fetch roles for this user
    $qRoles = $db->query("
        SELECT r.id, r.name,discord_id
        FROM roles r
        INNER JOIN user_roles ur ON r.id = ur.role_id
        INNER JOIN users u ON ur.user_id = u.id
        WHERE u.id = ?
    ", $user['id']);
    $roles = $db->fetchAll($qRoles);

    // Extract ids and names
    $role_ids   = array_column($roles, 'id');
    $role_names = array_column($roles, 'name');

    // Store in session
    $_SESSION['user'] = [
        'id'        => $user['id'],
        'user_uid'  => $user['name'],
        'email'     => $user['email'],
        'roles_ids' => $role_ids,
        'roles'     => $role_names,   // ✅ added role names
    ];
}


/**
 * Set the user session using DB row.
 */
function set_user_session(array $user) {
    $_SESSION['user_id'] = $user['id'];
    $_SESSION['user_uid'] = $user['name']; // username in DB
    $_SESSION['email'] = $user['email'];
    $_SESSION['bot'] = $user['bot'];
    $_SESSION['discord_id'] = $user['discord_id'];
    $_SESSION['webonly'] = $user['webonly'];
    $_SESSION['banned'] = $user['banned'];
    $_SESSION['last_pass_generated'] = $user['last_pass_generated'] ?? null;

    // Maintain old cookie-based session if needed
    if (function_exists('set_cookieSession')) {
        set_cookieSession($user['name']); // pass uid instead of discord_id
    }
}

/**
 * Populate session by DB username
 */
function login_by_username(string $uid): bool {
    global $db;
    $user = $db->query("SELECT * FROM users WHERE name = ?", $uid)->fetchArray();
    if (!$user) return false;

    set_user_session($user);
    return true;
}

/**
 * Sets a persistent cookie session using the username
 */
function set_cookieSession($uid) {
    global $db;
    $qUser = $db->query("SELECT * FROM users WHERE name = ? AND banned = 0", $uid);
    $user = $db->fetchArray($qUser);
    if (!$user) return false;

    $cookietoken = bin2hex(random_bytes(40));
    setcookie("token", $cookietoken, time() + 30*24*60*60, '/', 'www.awoawo.org');

    $db->query("INSERT INTO sessions (token, user_id) VALUES (?, ?)", $cookietoken, $user['id']);
    return $user;
}

/**
 * Retrieves a user session via cookie and returns DB row
 */
function get_cookieSession() {
    global $db;
    $token = $_COOKIE['token'] ?? null;
    if (!$token || !ctype_xdigit($token)) return false;

    $qSession = $db->query("SELECT * FROM sessions WHERE token = ?", $token);
    $session = $db->fetchArray($qSession);
    if (!$session) return false;

    $qUser = $db->query("SELECT * FROM users WHERE id = ? AND banned = 0", $session['user_id']);
    return $db->fetchArray($qUser);
}

/**
 * Delete a cookie session
 */
function del_cookieSession() {
    global $db;
    $token = $_COOKIE['token'] ?? null;
    if ($token && ctype_xdigit($token)) {
        $db->query("DELETE FROM sessions WHERE token = ?", $token);
        setcookie("token", "", time() - 3600, '/', 'www.awoawo.org');
        return true;
    }
    return false;
}

/**
 * Get roles by username
 */
function get_roles_by_uid(string $uid) {
    if ($uid) {
    global $db;
    $stmt = $db->query("
        SELECT r.name
        FROM roles r
        INNER JOIN user_roles ur ON r.id = ur.role_id
        INNER JOIN users u ON ur.user_id = u.id
        WHERE u.name = ?
    ", $uid);
    $roles = $db->fetchAll($stmt);
    return array_column($roles, 'name');
    } else { 
    return false;
    }
}

/**
 * Get user email by username
 */
function get_user_email_by_uid(string $uid): ?string {
    global $db;
    $stmt = $db->query("SELECT email FROM users WHERE name = ? LIMIT 1", $uid);
    $row = $db->fetchArray($stmt);
    return $row['email'] ?? null;
}

function get_ldap_connection() {
    $ldap = ldap_connect(LDAP_HOST);
    ldap_set_option($ldap, LDAP_OPT_PROTOCOL_VERSION, 3);
    if (!ldap_bind($ldap, LDAP_ADMIN_DN, LDAP_ADMIN_PASS)) {
        die("LDAP bind failed");
    }
    return $ldap;
}

#Page access function
/**
 * Check if the current Discord user has at least one of the required roles.
 * Usage: checkDiscordRole('role1', 'role2', 'role3');
 */

function checkRoles(string ...$requiredRoles): bool {
    global $_SESSION;

    $currentUrl = $_SERVER['REQUEST_URI'];

    // --- 1. Check login ---
    if (empty($_SESSION['user_uid'])) {
        // Redirect to login with after-login URL
        $loginUrl = './login.php?url=' . urlencode($currentUrl);
        echo "<script>setTimeout(() => { window.location.href = '".htmlspecialchars($loginUrl, ENT_QUOTES)."'; }, 200);</script>";
        echo "<noscript>Please <a href='".htmlspecialchars($loginUrl, ENT_QUOTES)."'>click here to login</a>.</noscript>";
        die();
    }

    $uid = $_SESSION['user_uid'];

    // --- 2. Ensure roles are in session ---
    if (!isset($_SESSION['user']['roles'])) {
        set_user_session_by_uid($uid);
    }

    $roleNames = $_SESSION['user']['roles'] ?? [];
    // --- 3. Role check ---
    foreach ($requiredRoles as $role) {
        if (in_array(trim($role),$roleNames, true)) {
            return true;
        }
    }

    die("no access");
}


function checkDiscordRole(string ...$requiredRoles): bool {
    global $apiURLBase;
    global $_SESSION;

#print_r($_SESSION);
#die();
    // Not logged in → redirect to login with ?url=current
   $currentUrl = $_SERVER['REQUEST_URI'];


    if (!(@$_SESSION['access_token'] or @$_SESSION['discord_id'])) {
        $loginUrl = './login.php?url=' . urlencode($currentUrl);
        echo "<script>setTimeout(() => { window.location.href = '".htmlspecialchars($loginUrl, ENT_QUOTES)."'; }, 200);</script>";
        echo "<noscript>Please <a href='".htmlspecialchars($loginUrl, ENT_QUOTES)."'>click here to login</a>.</noscript>";
        die();
    } else {
            $discorduser = $_SESSION['discord_id'];
            $aUser = set_cookieSession($discorduser);
            $aRoles = get_roles($discorduser);
            $roleNames = array_column($aRoles, 'name');
            // Check if user has any of the required roles
            foreach ($requiredRoles as $role) {
                if (in_array($role,$roleNames)) {
                    return true;
                }
            }
    }
die("no access");
}

function get_roles_ids($discord_id) {
    global $db;

    if (!is_numeric($discord_id)) return [];

    $stmt = $db->query("
        SELECT r.role_id
        FROM roles r
        INNER JOIN user_roles ur ON r.id = ur.role_id
        INNER JOIN users u ON ur.user_id = u.id
        WHERE u.discord_id = ?
    ", $discord_id);

    $roles = $db->fetchAll($stmt);

    // Flatten array to just IDs
    return array_map(fn($r) => $r['role_id'], $roles);
}







function get_user_discord_roles($discord_id) {
    global $db;
    $roles = $db->query("
        SELECT r.discord_role_id
        FROM hass_roles r
        INNER JOIN user_roles ur ON r.id = ur.role_id
        INNER JOIN users u ON ur.user_id = u.id
        WHERE u.discord_id = ?
    ", $discord_id);
    
    $result = $db->fetchAll($roles);
    return array_column($result, 'discord_role_id'); // simple array of IDs
}



//EAGLE SCRIPTS
function call_api($endpoint, $token, $method = 'GET', $data = []) {
    $url = 'http://127.0.0.1:5500' . $endpoint;
    $ch = curl_init();

    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, 1);
    curl_setopt($ch, CURLOPT_CUSTOMREQUEST, $method);

    // Set the custom header for the API token
    $headers = [
        'X-API-Key: ' . $token,
    ];

    if ($method === 'POST' && !empty($data)) {
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
        $headers[] = 'Content-Type: application/json';
    }

    curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);

    $response = curl_exec($ch);
    $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    return [
        'body' => json_decode($response, true),
        'http_code' => $http_code
    ];
}
/**
 * Retrieves the roles of a Discord user via the bot's API.
 *
 * @param int $user_id The Discord user's ID.
 * @param string $api_token The API key for authentication.
 * @return array|false An array of roles on success, or false on failure.
 */
function eagle_get_roles($user_id, $token = null) {
    global $api_token;
    // use the global token if none is provided
    if ($token === null) {
        $token = $api_token;
    }

    if (!is_numeric($user_id)) {
        return false;
    }

    $endpoint = '/api/get_roles/' . $user_id;
    $response = call_api($endpoint, $token, 'GET');

    if ($response['http_code'] === 200 && isset($response['body']['roles'])) {
        return $response['body']['roles'];
    }

    return false;
}


/**
 * Soft-bans a Discord user via the bot's API.
 *
 * @param int|string $identifier The Discord user's ID or username.
 * @param string $api_token The API key for authentication.
 * @return array|false The API response on success, or false on failure.
 */
function eagle_soft_ban($identifier, $token = null) {
    global $api_token;
    // use the global token if none is provided
    if ($token === null) {
        $token = $api_token;
    }
    $endpoint = '/api/soft_ban/' . urlencode($identifier);
    $response = call_api($endpoint, $api_token, 'POST');

    if ($response['http_code'] === 200 && isset($response['body']['status']) && $response['body']['status'] === 'success') {
        return $response['body'];
    }

    return false;
}


/**
 * Adds a role to a Discord user via the bot's API.
 *
 * @param int $user_id The Discord user's ID.
 * @param string $role_name The name of the role to add.
 * @param string $api_token The API key for authentication.
 * @return array|false The API response on success, or false on failure.
 */
function add_roles($user_id, $role_name,$token = null) {
    global $api_token;
    // use the global token if none is provided
    if ($token === null) {
        $token = $api_token;
    }

    if (!is_numeric($user_id)) {
        return false;
    }

    $endpoint = '/api/add_roles/' . $user_id . '/' . urlencode($role_name);
    $response = call_api($endpoint, $token, 'POST');

    // Check for a successful HTTP status code and a "success" status in the body.
    if ($response['http_code'] === 200 && isset($response['body']['status']) && $response['body']['status'] === 'success') {
        return $response['body'];
    }

    return false;
}

//----------------------------------------------------------------------------------------------------

/**
 * Removes a role from a Discord user via the bot's API.
 *
 * @param int $user_id The Discord user's ID.
 * @param string $role_name The name of the role to remove.
 * @param string $api_token The API key for authentication.
 * @return array|false The API response on success, or false on failure.
 */
function del_roles($user_id, $role_name, $token = null) {
    global $api_token;
    // use the global token if none is provided
    if ($token === null) {
        $token = $api_token;
    }

    if (!is_numeric($user_id)) {
        return false;
    }

    $endpoint = '/api/del_roles/' . $user_id . '/' . urlencode($role_name);
    $response = call_api($endpoint, $token, 'POST');

    if ($response['http_code'] === 200 && isset($response['body']['status']) && $response['body']['status'] === 'success') {
        return $response['body'];
    }

    return false;
}

//----------------------------------------------------------------------------------------------------

/**
 * Kicks a Discord user from the guild via the bot's API.
 *
 * @param int $user_id The Discord user's ID.
 * @param string $api_token The API key for authentication.
 * @return array|false The API response on success, or false on failure.
 */
function kick($user_id, $token = null) {
    global $api_token;
    // use the global token if none is provided
    if ($token === null) {
        $token = $api_token;
    }

    if (!is_numeric($user_id)) {
        return false;
    }

    $endpoint = '/api/kick/' . $user_id;
    $response = call_api($endpoint, $token, 'POST');

    if ($response['http_code'] === 200 && isset($response['body']['status']) && $response['body']['status'] === 'success') {
        return $response['body'];
    }

    return false;
}


//DB
/**
 * Haalt de Discord ID op van een gebruiker via hun e-mailadres.
 *
 * @param string $email Het e-mailadres van de gebruiker.
 * @return int|null Discord ID als gevonden, anders null.
 */
function get_discord_id_by_email(string $email): ?int {
    global $db;

    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return null; // Ongeldig e-mailadres
    }

    $stmt = $db->query("SELECT discord_id FROM users WHERE email = ? LIMIT 1", $email);
    $row = $db->fetchArray($stmt);

    return isset($row['discord_id']) ? (int)$row['discord_id'] : null;
}

function get_discord_id(string $user_id): ?int {
    global $db;

    $stmt = $db->query("SELECT discord_id FROM users WHERE id = ? LIMIT 1", $user_id);
    $row = $db->fetchArray($stmt);

    return isset($row['discord_id']) ? (int)$row['discord_id'] : null;
}

function get_username($user_id) {
    if (!is_numeric($user_id)) return false;
    global $db;
    $qUser = $db->query("SELECT name FROM users WHERE id = ?", $user_id);
    $aUser = $db->fetchArray($qUser);
    return $aUser['name'] ?? false;
}

function get_banned_username($user_id) {
    if (!is_numeric($user_id)) return false;
    global $db;
    $qUser = $db->query("SELECT name FROM users WHERE discord_id = ? AND banned = 1", $user_id);
    $aUser = $db->fetchArray($qUser);
    return $aUser['name'] ?? false;
}

function get_user_email_by_discord_id($discord_id) {
    if (!is_numeric($discord_id)) return null;
    global $db;
    $stmt = $db->query("SELECT email FROM users WHERE discord_id = ? LIMIT 1", $discord_id);
    $row = $db->fetchArray($stmt);
    return $row['email'] ?? null;
}

function set_username($username, $user_id, $email) {
    if (!is_numeric($user_id)) return false;
    if (!preg_match('/^[A-Za-z]{1}[A-Za-z0-9\-_]{2,49}[A-Za-z0-9]{1}$/', $username)) {
        echo 'create a better username this one is not accepted minimal 4 characters not beginning with a number. A-z/0-9/-_ allowed';
        return false;
    }

    global $db;
    $qUser = $db->query("SELECT name FROM users WHERE UPPER(name) = UPPER(?)", $username);
    $aUser = $db->fetchArray($qUser);
    if ($aUser) {
        echo "Cant use $username that username exists";
        return false;
    }

    $db->query("INSERT INTO users (discord_id, name, email) VALUES (?, ?, ?)", $user_id, $username, $email);
    if ($db->affectedRows() > 0) {
      return true;
    } else {
      //  Optional: log the error
      print("Insert failed: " . $db->connection->error);
      return false;
    }

}

function get_roles($discord_id = null) {
    global $db;

    if ($discord_id !== null) {
        if (!is_numeric($discord_id)) return [];
        // Fetch roles assigned to a specific user
        $stmt = $db->query("
            SELECT r.name
            FROM roles r
            INNER JOIN user_roles ur ON r.id = ur.role_id
            INNER JOIN users u ON ur.user_id = u.id
            WHERE u.discord_id = ?
        ", $discord_id);
    } else {
        // Fetch all roles
        $stmt = $db->query("SELECT role_name FROM roles");
    }

    return $db->fetchAll($stmt);
}


//WORDPRESS
function create_wordpress_user($username, $email, $role = "subscriber") {
    global $wordpress_enabled, $wordpress_api_url, $wordpress_api_token;

    if (!$wordpress_enabled) {
        return false;
    }

    $post_data = json_encode([
        "username" => $username,
        "email" => $email,
        "role" => $role
    ]);

    $url = $wordpress_api_url . '/create-user';
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        "Content-Type: application/json",
        "X-API-Token: $wordpress_api_token"
    ]);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, $post_data);

    $response = curl_exec($ch);
    $httpcode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

  #  if ($httpcode == 200) {
  #      return json_decode($response, true); // return response as array
  #  } else {
  #      error_log("WordPress user creation failed: HTTP $httpcode - $response");
  #      return false;
  #  }
}

function call_wp_role_api($email, $role, $action = 'add') {
    global $wordpress_api_url, $wordpress_api_token;

    $url = $wordpress_api_url . ($action === 'add' ? '/add-role' : '/remove-role');
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        'Content-Type: application/json',
        'X-API-Token: ' . $wordpress_api_token
    ]);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode([
        'email' => $email,
        'role'  => $role
    ]));

    $response = curl_exec($ch);
    curl_close($ch);

    echo "[DEBUG] WP {$action} role {$role} for {$email}\n";
    return true;
}

function call_bbpress_role_api($email, $role) {
    global $wordpress_api_url, $wordpress_api_token;

    $ch = curl_init("{$wordpress_api_url}/bbpress-set-role");
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        'Content-Type: application/json',
        'X-API-Token: ' . $wordpress_api_token
    ]);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode([
        'email' => $email,
        'role'  => $role
    ]));

    $response = curl_exec($ch);
    curl_close($ch);

    echo "[DEBUG] bbPress role set {$role} for {$email}\n";
    return true;
}

function get_bbpress_role($email) {
    global $wordpress_api_url, $wordpress_api_token;

    $ch = curl_init("{$wordpress_api_url}/bbpress-get-role?email={$email}");
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        'X-API-Token: ' . $wordpress_api_token
    ]);

    $response = curl_exec($ch);
    curl_close($ch);

    $data = json_decode($response, true);
    return $data['bbpress_role'] ?? null;
}
