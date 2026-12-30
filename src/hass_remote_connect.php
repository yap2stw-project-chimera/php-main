<?php
require_once 'include.php';

checkRoles('aurum_connected');
// Adjust to match your session user variable in include.php
$current_user_id = (int)($_SESSION['user_id'] ?? $user_id ?? 1);

function remote_ha_request(string $ha_url, string $ha_token, string $endpoint, string $method = 'GET', ?array $payload = null): array {
    $url = rtrim($ha_url, '/') . $endpoint;
    $ch = curl_init($url);
    $headers = [
        "Authorization: Bearer " . trim($ha_token),
        "Content-Type: application/json",
    ];
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
    curl_setopt($ch, CURLOPT_TIMEOUT, 10);
    if ($method === 'POST') {
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload ?? new stdClass()));
    }
    $body = curl_exec($ch);
    $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err = curl_error($ch);
    curl_close($ch);

    return [
        'ok' => ($err === '' && $http_code >= 200 && $http_code < 300),
        'http_code' => $http_code,
        'error' => $err,
        'body' => $body ? json_decode($body, true) : null,
    ];
}

$msg = '';
$msg_type = 'info';

// --- Step 1: Connect / Add Remote Home Assistant ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['connect_ha'])) {
    $name = trim($_POST['conn_name'] ?? 'My Remote HA');
    $ha_url = rtrim(trim($_POST['ha_url'] ?? ''), '/');
    $ha_token = trim($_POST['ha_token'] ?? '');

    if ($ha_url === '' || $ha_token === '') {
        $msg = 'HA URL and Token are required.';
        $msg_type = 'error';
    } else {
        $test = remote_ha_request($ha_url, $ha_token, '/api/');
        if (!$test['ok']) {
            $msg = "Connection failed (HTTP {$test['http_code']}): " . ($test['error'] ?: 'Check URL or token.');
            $msg_type = 'error';
        } else {
            $db->query(
                "INSERT INTO hass_remote_connections (user_id, name, ha_url, ha_token, is_active) VALUES (?,?,?,?,1)",
                $current_user_id, $name, $ha_url, encrypt_data($ha_token)
            );
            $msg = "Connected to '$name' ($ha_url) successfully!";
            $msg_type = 'success';
        }
    }
}

// --- Delete Connection ---
if (isset($_GET['delete_conn'])) {
    $cid = (int)$_GET['delete_conn'];
    $db->query("DELETE FROM hass_remote_connections WHERE id=? AND user_id=?", $cid, $current_user_id);
    header("Location: hass_remote_connect.php");
    exit;
}

// --- Step 2: Add Item to MCP ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_item'])) {
    $connection_id = (int)$_POST['connection_id'];
    $label = trim($_POST['label'] ?? '');
    $entity_id = trim($_POST['entity_id'] ?? '');
    $domain = str_contains($entity_id, '.') ? strtolower(explode('.', $entity_id, 2)[0]) : 'unknown';
    $allowed_services = trim($_POST['allowed_services'] ?? 'turn_on,turn_off,toggle');
    $visibility = in_array($_POST['visibility'] ?? '', ['public', 'private', 'time_based'], true)
        ? $_POST['visibility']
        : 'private';
    $public_from = ($visibility === 'time_based' && !empty($_POST['public_from'])) ? $_POST['public_from'] : null;
    $public_until = ($visibility === 'time_based' && !empty($_POST['public_until'])) ? $_POST['public_until'] : null;
    $public_days = ($visibility === 'time_based' && !empty($_POST['public_days'])) ? trim($_POST['public_days']) : 'daily';
    $description = trim($_POST['description'] ?? '') ?: null;

    // Verify ownership of connection
    $conn = $db->query(
        "SELECT id FROM hass_remote_connections WHERE id=? AND user_id=?",
        $connection_id, $current_user_id
    )->fetchArray();

    if ($conn && $entity_id !== '' && $label !== '') {
        $db->query(
            "INSERT INTO hass_remote_items
             (connection_id, user_id, label, entity_id, domain, allowed_services, visibility, public_from, public_until, public_days, description)
             VALUES (?,?,?,?,?,?,?,?,?,?,?)",
            $connection_id, $current_user_id, $label, $entity_id, $domain, $allowed_services,
            $visibility, $public_from, $public_until, $public_days, $description
        );
        $msg = "Added '$label' ($entity_id) as $visibility.";
        $msg_type = 'success';
    } else {
        $msg = "Invalid connection or missing label/entity_id.";
        $msg_type = 'error';
    }
}

// --- Delete Item ---
if (isset($_GET['delete_item'])) {
    $iid = (int)$_GET['delete_item'];
    $db->query("DELETE FROM hass_remote_items WHERE id=? AND user_id=?", $iid, $current_user_id);
    header("Location: hass_remote_connect.php");
    exit;
}

// --- Load connections & items ---
$connections = $db->query(
    "SELECT * FROM hass_remote_connections WHERE user_id=? ORDER BY id DESC",
    $current_user_id
)->fetchAll();

$items = $db->query(
    "SELECT i.*, c.name AS conn_name, c.ha_url
     FROM hass_remote_items i
     INNER JOIN hass_remote_connections c ON c.id = i.connection_id
     WHERE i.user_id=?
     ORDER BY i.id DESC",
    $current_user_id
)->fetchAll();

// Optional: fetch live entities from a selected connection
$live_entities = [];
if (isset($_GET['browse_conn'])) {
    $bcid = (int)$_GET['browse_conn'];
    $bconn = $db->query(
        "SELECT * FROM hass_remote_connections WHERE id=? AND user_id=?",
        $bcid, $current_user_id
    )->fetchArray();
    if ($bconn) {
        $res = remote_ha_request($bconn['ha_url'], decrypt_data($bconn['ha_token']), '/api/states');
        if ($res['ok'] && is_array($res['body'])) {
            $live_entities = $res['body'];
            usort($live_entities, fn($a, $b) => strcmp($a['entity_id'] ?? '', $b['entity_id'] ?? ''));
        }
    }
}
?>
<!doctype html>
<html>
<head>
    <meta charset="utf-8">
    <title>HASS Remote Connect (MCP)</title>
    <style>
        body { font-family: system-ui, sans-serif; max-width: 1100px; margin: 20px auto; padding: 0 16px; background: #111418; color: #eaecef; }
        .card { background: #191d24; border: 1px solid #2c3340; border-radius: 8px; padding: 16px; margin-bottom: 18px; }
        input, select, textarea, button { padding: 8px; border-radius: 6px; border: 1px solid #394150; background: #0f1216; color: #eee; }
        button { background: #d4a017; color: #111; font-weight: 700; cursor: pointer; border: none; }
        table { width: 100%; border-collapse: collapse; margin-top: 10px; font-size: 14px; }
        th, td { border: 1px solid #2c3340; padding: 8px; text-align: left; }
        .msg-success { background: #173a28; border: 1px solid #2d7a52; padding: 10px; border-radius: 6px; margin-bottom: 14px; }
        .msg-error { background: #3f1d1d; border: 1px solid #8a3636; padding: 10px; border-radius: 6px; margin-bottom: 14px; }
        a { color: #e6b83a; }
    </style>
</head>
<body>
    <h1>HASS Remote Connect (MCP)</h1>

    <?php if ($msg): ?>
        <div class="msg-<?= $msg_type ?>"><?= htmlspecialchars($msg) ?></div>
    <?php endif; ?>

    <!-- STEP 1: Connect Remote HA -->
    <div class="card">
        <h2>1. Connect Remote Home Assistant</h2>
        <form method="POST">
            <input type="hidden" name="connect_ha" value="1">
            <label>Name: <input name="conn_name" placeholder="Home HA" required></label>
            <label>HA URL: <input name="ha_url" placeholder="https://ha.yourdomain.com" size="35" required></label>
            <label>Long-Lived Token: <input type="password" name="ha_token" size="35" required></label>
            <button type="submit">Test &amp; Connect</button>
        </form>

        <?php if ($connections): ?>
            <table>
                <tr><th>ID</th><th>Name</th><th>URL</th><th>Actions</th></tr>
                <?php foreach ($connections as $c): ?>
                    <tr>
                        <td><?= $c['id'] ?></td>
                        <td><?= htmlspecialchars($c['name']) ?></td>
                        <td><?= htmlspecialchars($c['ha_url']) ?></td>
                        <td>
                            <a href="?browse_conn=<?= $c['id'] ?>">Browse Entities</a> |
                            <a href="?delete_conn=<?= $c['id'] ?>" onclick="return confirm('Delete connection and all its items?')">Delete</a>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </table>
        <?php endif; ?>
    </div>

    <!-- STEP 2: Add Item to MCP -->
    <div class="card">
        <h2>2. Add Item to MCP (Public / Private / Time-Based)</h2>
        <?php if (!$connections): ?>
            <p>Connect a remote Home Assistant instance first.</p>
        <?php else: ?>
            <form method="POST">
                <input type="hidden" name="add_item" value="1">
                <label>Connection:
                    <select name="connection_id" required>
                        <?php foreach ($connections as $c): ?>
                            <option value="<?= $c['id'] ?>" <?= (isset($_GET['browse_conn']) && (int)$_GET['browse_conn'] === (int)$c['id']) ? 'selected' : '' ?>>
                                <?= htmlspecialchars($c['name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </label><br><br>

                <label>Label: <input name="label" id="item_label" placeholder="Living Room Lamp" required></label>
                <label>Entity ID: <input name="entity_id" id="item_entity" placeholder="light.living_room" size="30" required></label>
                <label>Allowed Services (comma-separated, or <code>*</code>):
                    <input name="allowed_services" value="turn_on,turn_off,toggle" size="25">
                </label><br><br>

                <label>Visibility:
                    <select name="visibility" id="vis_select" onchange="toggleTimeFields()">
                        <option value="private">Private (only you)</option>
                        <option value="public">Public (everyone)</option>
                        <option value="time_based">Time-Based (public during window)</option>
                    </select>
                </label>

                <span id="time_fields" style="display:none; margin-left:12px;">
                    <label>From: <input type="time" name="public_from"></label>
                    <label>Until: <input type="time" name="public_until"></label>
                    <label>Days: <input name="public_days" value="daily" placeholder="mon,tue,wed,thu,fri" size="20"></label>
                </span><br><br>

                <label>Description: <input name="description" size="60" placeholder="Optional note for the MCP/AI"></label>
                <button type="submit">Add to MCP</button>
            </form>
        <?php endif; ?>
    </div>

    <!-- Optional Entity Browser -->
    <?php if ($live_entities): ?>
        <div class="card">
            <h3>Live Entities (click Use to fill form)</h3>
            <div style="max-height:260px; overflow-y:auto;">
                <table>
                    <tr><th>Entity ID</th><th>Name</th><th>State</th><th>Pick</th></tr>
                    <?php foreach ($live_entities as $e):
                        $eid = $e['entity_id'] ?? '';
                        $fname = $e['attributes']['friendly_name'] ?? $eid;
                    ?>
                        <tr>
                            <td><?= htmlspecialchars($eid) ?></td>
                            <td><?= htmlspecialchars($fname) ?></td>
                            <td><?= htmlspecialchars((string)($e['state'] ?? '')) ?></td>
                            <td><button type="button" onclick="pickEntity('<?= htmlspecialchars($eid, ENT_QUOTES) ?>','<?= htmlspecialchars($fname, ENT_QUOTES) ?>')">Use</button></td>
                        </tr>
                    <?php endforeach; ?>
                </table>
            </div>
        </div>
    <?php endif; ?>

    <!-- Existing MCP Items -->
    <div class="card">
        <h2>3. Exposed MCP Items</h2>
        <table>
            <tr><th>ID</th><th>Connection</th><th>Label</th><th>Entity ID</th><th>Services</th><th>Visibility</th><th>Schedule</th><th>Action</th></tr>
            <?php foreach ($items as $it): ?>
                <tr>
                    <td><?= $it['id'] ?></td>
                    <td><?= htmlspecialchars($it['conn_name']) ?></td>
                    <td><?= htmlspecialchars($it['label']) ?></td>
                    <td><?= htmlspecialchars($it['entity_id']) ?></td>
                    <td><?= htmlspecialchars($it['allowed_services']) ?></td>
                    <td><?= htmlspecialchars($it['visibility']) ?></td>
                    <td>
                        <?php if ($it['visibility'] === 'time_based'): ?>
                            <?= htmlspecialchars(($it['public_from'] ?? '') . ' - ' . ($it['public_until'] ?? '') . ' (' . ($it['public_days'] ?? 'daily') . ')') ?>
                        <?php else: ?>
                            —
                        <?php endif; ?>
                    </td>
                    <td><a href="?delete_item=<?= $it['id'] ?>" onclick="return confirm('Remove item?')">Delete</a></td>
                </tr>
            <?php endforeach; ?>
        </table>
    </div>

    <script>
        function toggleTimeFields() {
            const v = document.getElementById('vis_select').value;
            document.getElementById('time_fields').style.display = (v === 'time_based') ? 'inline' : 'none';
        }
        function pickEntity(eid, fname) {
            document.getElementById('item_entity').value = eid;
            document.getElementById('item_label').value = fname;
            window.scrollTo({ top: 0, behavior: 'smooth' });
        }
    </script>
</body>
</html>
