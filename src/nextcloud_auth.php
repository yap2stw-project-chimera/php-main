<?php
require_once 'include.php';
checkRoles('aurum_connected');

// Resolve current logged-in user's ID from include.php session/auth context.
$current_user_id = null;
if (isset($user['id'])) {
    $current_user_id = (int)$user['id'];
} elseif (isset($_SESSION['user_id'])) {
    $current_user_id = (int)$_SESSION['user_id'];
} elseif (isset($_SESSION['user']['id'])) {
    $current_user_id = (int)$_SESSION['user']['id'];
}

if (!$current_user_id) {
    http_response_code(403);
    die('Unable to determine logged-in user ID.');
}

// --- Handle AJAX CRUD ---
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json');

    // Save / Update Nextcloud credentials
    if (isset($_POST['save_nc_auth'])) {
        $nextcloud_url = rtrim(trim($_POST['nextcloud_url'] ?? ''), '/');
        $nc_username = trim($_POST['nc_username'] ?? '');
        $app_password = trim($_POST['app_password'] ?? '');
        $default_folder = trim($_POST['default_folder'] ?? '/Aurum');
        if ($default_folder === '') {
            $default_folder = '/Aurum';
        }
        if ($default_folder[0] !== '/') {
            $default_folder = '/' . $default_folder;
        }

        if ($nextcloud_url === '' || $nc_username === '' || $app_password === '') {
            echo json_encode(['success' => false, 'error' => 'Nextcloud URL, username, and app password are required.']);
            exit;
        }

        if (!preg_match('#^https?://#i', $nextcloud_url)) {
            echo json_encode(['success' => false, 'error' => 'Nextcloud URL must start with http:// or https://']);
            exit;
        }

        try {
            $existing = $db->query(
                "SELECT id FROM user_nextcloud_auths WHERE user_id = ?",
                $current_user_id
            )->fetchArray();

            if (!empty($existing['id'])) {
                $db->query(
                    "UPDATE user_nextcloud_auths
                     SET nextcloud_url = ?, nc_username = ?, app_password = ?, default_folder = ?
                     WHERE id = ?",
                    $nextcloud_url,
                    $nc_username,
                    $app_password,
                    $default_folder,
                    (int)$existing['id']
                );
            } else {
                $db->query(
                    "INSERT INTO user_nextcloud_auths (user_id, nextcloud_url, nc_username, app_password, default_folder)
                     VALUES (?, ?, ?, ?, ?)",
                    $current_user_id,
                    $nextcloud_url,
                    $nc_username,
                    $app_password,
                    $default_folder
                );
            }

            echo json_encode(['success' => true]);
            exit;
        } catch (Exception $e) {
            echo json_encode(['success' => false, 'error' => 'Database error: ' . $e->getMessage()]);
            exit;
        }
    }

    // Delete Nextcloud credentials
    if (isset($_POST['delete_nc_auth'])) {
        try {
            $db->query(
                "DELETE FROM user_nextcloud_auths WHERE user_id = ?",
                $current_user_id
            );
            $deleted = $db->affectedRows();
            echo json_encode(['success' => true, 'deleted' => $deleted]);
            exit;
        } catch (Exception $e) {
            echo json_encode(['success' => false, 'error' => 'Database error: ' . $e->getMessage()]);
            exit;
        }
    }

    echo json_encode(['success' => false, 'error' => 'Unknown action.']);
    exit;
}

// Fetch current saved config
$auth = $db->query(
    "SELECT nextcloud_url, nc_username, app_password, default_folder, updated_at
     FROM user_nextcloud_auths
     WHERE user_id = ?",
    $current_user_id
)->fetchArray();

$has_auth = !empty($auth['app_password']);
$masked_pw = '';
if ($has_auth) {
    $k = $auth['app_password'];
    $masked_pw = strlen($k) > 8
        ? substr($k, 0, 4) . str_repeat('*', max(4, strlen($k) - 8)) . substr($k, -4)
        : '********';
}
$cur_url = $auth['nextcloud_url'] ?? 'https://nextcloud.awoawo.org';
$cur_user = $auth['nc_username'] ?? '';
$cur_folder = $auth['default_folder'] ?? '/Aurum';
?>

<h1>Aurum Nextcloud Auth (WebDAV)</h1>
<p>Configure your personal Nextcloud app password so <code>@aurum</code> can upload, list, read, and delete files in <strong>your own</strong> Nextcloud account.</p>

<div style="border:1px solid #ccc; padding:15px; max-width:600px;">
    <?php if ($has_auth): ?>
        <p style="color:green;">
            ✅ Configured for <code><?= htmlspecialchars($cur_user) ?></code> @
            <code><?= htmlspecialchars($cur_url) ?></code>
            (token: <code><?= htmlspecialchars($masked_pw) ?></code>, updated <?= htmlspecialchars($auth['updated_at']) ?>)
        </p>
    <?php else: ?>
        <p style="color:#666;">No Nextcloud app password saved yet. Create one in Nextcloud under <em>Settings → Security → Devices &amp; sessions</em>.</p>
    <?php endif; ?>

    <form id="nc_auth_form">
        <div style="margin-bottom:10px;">
            <label for="nextcloud_url"><strong>Nextcloud URL:</strong></label><br>
            <input
                type="url"
                id="nextcloud_url"
                name="nextcloud_url"
                size="50"
                value="<?= htmlspecialchars($cur_url) ?>"
                required
            >
        </div>

        <div style="margin-bottom:10px;">
            <label for="nc_username"><strong>Nextcloud Username:</strong></label><br>
            <input
                type="text"
                id="nc_username"
                name="nc_username"
                size="50"
                value="<?= htmlspecialchars($cur_user) ?>"
                placeholder="Your Nextcloud login name"
                required
            >
        </div>

        <div style="margin-bottom:10px;">
            <label for="app_password"><strong>Nextcloud App Password / Token:</strong></label><br>
            <input
                type="password"
                id="app_password"
                name="app_password"
                size="50"
                placeholder="Paste your Nextcloud app password"
                required
            >
        </div>

        <div style="margin-bottom:15px;">
            <label for="default_folder"><strong>Default Upload Folder:</strong></label><br>
            <input
                type="text"
                id="default_folder"
                name="default_folder"
                size="50"
                value="<?= htmlspecialchars($cur_folder) ?>"
                placeholder="/Aurum"
            >
        </div>

        <button type="submit">Save Nextcloud Auth</button>
        <?php if ($has_auth): ?>
            <button type="button" id="delete_nc_btn" style="margin-left:10px;">Delete Auth</button>
        <?php endif; ?>
    </form>

    <div id="auth_result" style="margin-top:10px;"></div>
</div>

<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script>
$(function(){
    $('#nc_auth_form').submit(function(e){
        e.preventDefault();
        $('#auth_result').html('<p>Saving...</p>');
        $.post('', $(this).serialize() + '&save_nc_auth=1', function(resp){
            if (resp.success) {
                $('#auth_result').html('<p style="color:green">✅ Saved! Reloading...</p>');
                setTimeout(() => location.reload(), 800);
            } else {
                $('#auth_result').html('<p style="color:red">❌ ' + (resp.error || 'Failed to save') + '</p>');
            }
        }, 'json').fail(function(xhr, status, err){
            $('#auth_result').html('<p style="color:red">❌ Request failed: ' + err + '</p>');
        });
    });

    $('#delete_nc_btn').click(function(){
        if (!confirm('Remove your saved Nextcloud credentials?')) return;
        $.post('', { delete_nc_auth: 1 }, function(resp){
            if (resp.success) {
                location.reload();
            } else {
                $('#auth_result').html('<p style="color:red">❌ ' + (resp.error || 'Failed to delete') + '</p>');
            }
        }, 'json');
    });
});
</script>
