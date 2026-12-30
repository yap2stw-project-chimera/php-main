<?php
require_once 'include.php';
checkRoles('awoawo_admin'); // Only superAdmins can manage channels

global $db;

// ---------------- Handle form submissions ----------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Add channel
    if (isset($_POST['action']) && $_POST['action'] === 'add_channel' && !empty($_POST['channel_name'])) {
        $active = !empty($_POST['active']) ? 1 : 0;
        $db->query("INSERT INTO irc_channels (name, active) VALUES (?, ?)", [$_POST['channel_name'], $active]);
        header("Location: irc_manager.php");
        exit;
    }

    // Edit channel
    if (isset($_POST['action']) && $_POST['action'] === 'edit_channel' && !empty($_POST['channel_id']) && !empty($_POST['channel_name'])) {
        $active = !empty($_POST['active']) ? 1 : 0;
        $db->query("UPDATE irc_channels SET name = ?, active = ? WHERE id = ?", [$_POST['channel_name'], $active, $_POST['channel_id']]);
        header("Location: irc_manager.php");
        exit;
    }

    // Delete channel
    if (isset($_POST['action']) && $_POST['action'] === 'delete_channel' && !empty($_POST['channel_id'])) {
        $db->query("DELETE FROM irc_channels WHERE id = ?", [$_POST['channel_id']]);
        $db->query("DELETE FROM irc_channel_modes_roles WHERE channel_id = ?", [$_POST['channel_id']]);
        header("Location: irc_manager.php");
        exit;
    }

    // Add role to channel
    if (isset($_POST['action']) && $_POST['action'] === 'add_role'
        && !empty($_POST['channel_id']) && !empty($_POST['role_id']) && !empty($_POST['mode'])) {

        $mode = $_POST['mode'];
        if (!in_array($mode, ['n', 'v', 'o'])) $mode = 'n';

        $channel = $db->query("SELECT active FROM irc_channels WHERE id = ?", [$_POST['channel_id']])->fetch();

        if ($channel && $channel['active']) {
            // Active channel: enforce one role per mode
            $exists = $db->query(
                "SELECT 1 FROM irc_channel_modes_roles WHERE channel_id = ? AND mode = ?",
                [$_POST['channel_id'], $mode]
            )->fetch();

            if ($exists) {
                // Overwrite existing mapping
                $db->query(
                    "UPDATE irc_channel_modes_roles SET role_id = ? WHERE channel_id = ? AND mode = ?",
                    [$_POST['role_id'], $_POST['channel_id'], $mode]
                );
            } else {
                $db->query(
                    "INSERT INTO irc_channel_modes_roles (channel_id, role_id, mode) VALUES (?, ?, ?)",
                    [$_POST['channel_id'], $_POST['role_id'], $mode]
                );
            }
        } else {
            // Normal channel: allow multiple, block only exact duplicates
            $exists = $db->query(
                "SELECT 1 FROM irc_channel_modes_roles WHERE channel_id = ? AND role_id = ? AND mode = ?",
                [$_POST['channel_id'], $_POST['role_id'], $mode]
            )->fetch();

            if (!$exists) {
                $db->query(
                    "INSERT INTO irc_channel_modes_roles (channel_id, role_id, mode) VALUES (?, ?, ?)",
                    [$_POST['channel_id'], $_POST['role_id'], $mode]
                );
            }
        }

        header("Location: irc_manager.php");
        exit;
    }

    // Remove role from channel
    if (isset($_POST['action']) && $_POST['action'] === 'remove_role' && !empty($_POST['channel_id']) && !empty($_POST['role_id'])) {
        $db->query("DELETE FROM irc_channel_modes_roles WHERE channel_id = ? AND role_id = ?", [$_POST['channel_id'], $_POST['role_id']]);
        header("Location: irc_manager.php");
        exit;
    }
}

// ---------------- Fetch data ----------------
$channels = $db->query("SELECT * FROM irc_channels")->fetchAll();
$roles = [];
foreach ($db->query("SELECT id, name FROM roles")->fetchAll() as $r) {
    $roles[$r['id']] = $r['name'];
}

// Roles per channel
$channel_roles = [];
foreach ($channels as $c) {
    $channel_roles[$c['id']] = [];
    foreach ($db->query("SELECT role_id, mode FROM irc_channel_modes_roles WHERE channel_id = ?", [$c['id']])->fetchAll() as $rm) {
        $channel_roles[$c['id']][$rm['role_id']] = $rm['mode'];
    }
}
?>

<!DOCTYPE html>
<html>
<head>
    <title>IRC Channel Manager</title>
    <style>
        body { font-family: sans-serif; }
        table { border-collapse: collapse; width: 80%; margin-bottom: 20px; }
        th, td { border: 1px solid #ccc; padding: 6px; text-align: left; }
        th { background-color: #eee; }
        form { margin-bottom: 10px; }
        select, input[type=text] { padding: 4px; }
    </style>
</head>
<body>
<h1>IRC Channel Manager</h1>

<h2>Add Channel</h2>
<form method="post">
    <input type="hidden" name="action" value="add_channel">
    <input type="text" name="channel_name" placeholder="Channel name" required>
    <label>
        <input type="checkbox" name="active" value="1"> Active
    </label>
    <button type="submit">Add</button>
</form>

<h2>Channels</h2>
<?php foreach ($channels as $c): ?>
    <form method="post">
        <input type="hidden" name="action" value="edit_channel">
        <input type="hidden" name="channel_id" value="<?= $c['id'] ?>">
        <input type="text" name="channel_name" value="<?= htmlspecialchars($c['name']) ?>" required>
        <label>
            <input type="checkbox" name="active" value="1" <?= $c['active'] ? 'checked' : '' ?>> Active
        </label>
        <button type="submit">Save</button>
    </form>

    <form method="post" style="display:inline">
        <input type="hidden" name="action" value="delete_channel">
        <input type="hidden" name="channel_id" value="<?= $c['id'] ?>">
        <button type="submit" onclick="return confirm('Delete channel?')">Delete Channel</button>
    </form>

    <h4>Roles for this channel (<?= $c['active'] ? 'Active' : 'Normal' ?>)</h4>
    <table>
        <tr><th>Role</th><th>Mode</th><th>Action</th></tr>
        <?php if (!empty($channel_roles[$c['id']])): ?>
            <?php foreach ($channel_roles[$c['id']] as $role_id => $mode): ?>
            <tr>
                <td><?= htmlspecialchars($roles[$role_id] ?? $role_id) ?></td>
                <td><?= htmlspecialchars($mode) ?></td>
                <td>
                    <form method="post" style="display:inline">
                        <input type="hidden" name="action" value="remove_role">
                        <input type="hidden" name="channel_id" value="<?= $c['id'] ?>">
                        <input type="hidden" name="role_id" value="<?= $role_id ?>">
                        <button type="submit">Remove</button>
                    </form>
                </td>
            </tr>
            <?php endforeach; ?>
        <?php else: ?>
            <tr><td colspan="3">No roles assigned</td></tr>
        <?php endif; ?>
    </table>

    <form method="post">
        <input type="hidden" name="action" value="add_role">
        <input type="hidden" name="channel_id" value="<?= $c['id'] ?>">
        <select name="role_id" required>
            <option value="">Select role</option>
            <?php foreach ($roles as $rid => $rname): ?>
                <option value="<?= $rid ?>"><?= htmlspecialchars($rname) ?></option>
            <?php endforeach; ?>
        </select>
        <select name="mode" required>
            <option value="n">Normal</option>
            <option value="v">Voice</option>
            <option value="o">Op</option>
        </select>
        <button type="submit">Add Role</button>
    </form>
    <hr>
<?php endforeach; ?>

</body>
</html>
