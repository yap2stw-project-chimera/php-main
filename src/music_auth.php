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

    // Save / Update Treblo API key
    if (isset($_POST['save_song_auth'])) {
        $api_key = trim($_POST['api_key'] ?? '');
        $output_format = in_array($_POST['output_format'] ?? 'mp3', ['mp3', 'ogg', 'wav', 'flac', 'm4a'], true)
            ? $_POST['output_format']
            : 'mp3';
        $default_instrumental = isset($_POST['default_instrumental']) ? 1 : 0;

        if ($api_key === '') {
            echo json_encode(['success' => false, 'error' => 'API key cannot be empty.']);
            exit;
        }

        try {
            $existing = $db->query(
                "SELECT id FROM user_song_auths WHERE user_id = ? AND provider = 'treblo'",
                $current_user_id
            )->fetchArray();

            if (!empty($existing['id'])) {
                $db->query(
                    "UPDATE user_song_auths SET api_key = ?, output_format = ?, default_instrumental = ? WHERE id = ?",
                    encrypt_data($api_key),
                    $output_format,
                    $default_instrumental,
                    (int)$existing['id']
                );
            } else {
                $db->query(
                    "INSERT INTO user_song_auths (user_id, provider, api_key, output_format, default_instrumental)
                     VALUES (?, 'treblo', ?, ?, ?)",
                    $current_user_id,
                    encrypt_data($api_key),
                    $output_format,
                    $default_instrumental
                );
            }

            echo json_encode(['success' => true]);
            exit;
        } catch (Exception $e) {
            echo json_encode(['success' => false, 'error' => 'Database error: ' . $e->getMessage()]);
            exit;
        }
    }

    // Delete Treblo API key
    if (isset($_POST['delete_song_auth'])) {
        try {
            $db->query(
                "DELETE FROM user_song_auths WHERE user_id = ? AND provider = 'treblo'",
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

// Fetch current saved config using fetchArray()
$auth = $db->query(
    "SELECT api_key, output_format, default_instrumental, updated_at
     FROM user_song_auths
     WHERE user_id = ? AND provider = 'treblo'",
    $current_user_id
)->fetchArray();

$has_auth = !empty($auth['api_key']);
$masked_key = '';
if ($has_auth) {
    $k = decrypt_data($auth['api_key']);
    $masked_key = strlen($k) > 8
        ? substr($k, 0, 4) . str_repeat('*', max(4, strlen($k) - 8)) . substr($k, -4)
        : '********';
}
?>

<h1>Aurum Song Generation Auth (Treblo v3)</h1>
<p>Configure your personal Treblo API key so <code>@aurum</code> can generate songs for you in Discord using your own account/credits.</p>

<div style="border:1px solid #ccc; padding:15px; max-width:600px;">
    <?php if ($has_auth): ?>
        <p style="color:green;">
            ✅ Key configured: <code><?= htmlspecialchars($masked_key) ?></code>
            (updated <?= htmlspecialchars($auth['updated_at']) ?>)
        </p>
    <?php else: ?>
        <p style="color:#666;">No Treblo API key saved yet.</p>
    <?php endif; ?>

    <form id="song_auth_form">
        <div style="margin-bottom:10px;">
            <label for="api_key"><strong>Treblo API Key:</strong></label><br>
            <input
                type="password"
                id="api_key"
                name="api_key"
                size="50"
                placeholder="Paste your Treblo API key"
                required
            >
        </div>

        <div style="margin-bottom:10px;">
            <label for="output_format"><strong>Default Format:</strong></label>
            <select id="output_format" name="output_format">
                <?php
                $cur_fmt = $auth['output_format'] ?? 'mp3';
                foreach (['mp3', 'ogg', 'wav', 'flac', 'm4a'] as $fmt):
                ?>
                    <option value="<?= $fmt ?>" <?= $cur_fmt === $fmt ? 'selected' : '' ?>>
                        <?= strtoupper($fmt) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div style="margin-bottom:15px;">
            <label>
                <input
                    type="checkbox"
                    name="default_instrumental"
                    <?= !empty($auth['default_instrumental']) ? 'checked' : '' ?>
                >
                Default to instrumental (no vocals)
            </label>
        </div>

        <button type="submit">Save Treblo Key</button>
        <?php if ($has_auth): ?>
            <button type="button" id="delete_key_btn" style="margin-left:10px;">Delete Key</button>
        <?php endif; ?>
    </form>

    <div id="auth_result" style="margin-top:10px;"></div>
</div>

<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script>
$(function(){
    $('#song_auth_form').submit(function(e){
        e.preventDefault();
        $('#auth_result').html('<p>Saving...</p>');
        $.post('', $(this).serialize() + '&save_song_auth=1', function(resp){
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

    $('#delete_key_btn').click(function(){
        if (!confirm('Remove your saved Treblo API key?')) return;
        $.post('', { delete_song_auth: 1 }, function(resp){
            if (resp.success) {
                location.reload();
            } else {
                $('#auth_result').html('<p style="color:red">❌ ' + (resp.error || 'Failed to delete') + '</p>');
            }
        }, 'json');
    });
});
</script>
