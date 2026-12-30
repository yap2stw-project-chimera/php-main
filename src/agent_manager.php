<?php
require_once 'include.php';
checkRoles('awoawo_admin'); // Only superAdmins can access

global $db, $assist;

$agents = get_agents();

// ---------------- Handle form submissions ----------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Add group agent
    if ($_POST['action'] === 'add_group_agent') {
        $role_id = $_POST['role_id'] ?? null;
        $agent_id = $_POST['agent_id'] ?? '';
        $priority = min(max(intval($_POST['priority'] ?? 1),1),999);
        $description = trim($_POST['description'] ?? '');

        if ($role_id) {
            $db->query("INSERT INTO group_agents (role_id, agent_id, priority, description) VALUES (?, ?, ?, ?)",
                [$role_id, $agent_id, $priority, $description]);
        }
        header("Location: agent_manager.php"); exit;
    }

    // Update group agent
    if ($_POST['action'] === 'update_group_agent') {
        $id = $_POST['id'];
        $agent_id = $_POST['agent_id'] ?? '';
        $priority = min(max(intval($_POST['priority'] ?? 1),1),999);
        $description = trim($_POST['description'] ?? '');
        $db->query("UPDATE group_agents SET agent_id=?, priority=?, description=? WHERE id=?",
            [$agent_id, $priority, $description, $id]);
        header("Location: agent_manager.php"); exit;
    }

    // Delete group agent
    if ($_POST['action'] === 'delete_group_agent') {
        $id = $_POST['id'];
        $db->query("DELETE FROM group_agents WHERE id=?", [$id]);
        header("Location: agent_manager.php"); exit;
    }

    // Update user's agent
    if ($_POST['action'] === 'update_user_agent') {
        $user_id = $_POST['user_id'];
        $agent_id = $_POST['agent_id'] ?? '';
        $db->query("UPDATE users SET agent=? WHERE id=?", [$agent_id, $user_id]);
        header("Location: agent_manager.php"); exit;
    }

    // Assign agent to user without agent
    if ($_POST['action'] === 'assign_agent_to_user') {
        $user_id = $_POST['user_id'];
        $agent_id = $_POST['agent_id'];
        $db->query("UPDATE users SET agent=? WHERE id=?", [$agent_id, $user_id]);
        header("Location: agent_manager.php"); exit;
    }
}

// ---------------- Fetch data ----------------

// Group agents with group names
$group_agents = $db->query("
    SELECT ga.id, ga.priority, ga.agent_id, ga.description, r.name AS group_name
    FROM group_agents ga
    LEFT JOIN roles r ON ga.role_id = r.id
    ORDER BY r.name, ga.priority
")->fetchAll();

// Users with agent
$users_with_agent = $db->query("SELECT id, name, agent FROM users WHERE agent IS NOT NULL AND agent != '' ORDER BY name")->fetchAll();

// Users without agent
$unassigned_users = $db->query("SELECT id, name FROM users WHERE agent IS NULL OR agent = '' ORDER BY name")->fetchAll();

// Roles for dropdown
$roles = $db->query("SELECT id, name FROM roles ORDER BY name")->fetchAll();
?>
<!DOCTYPE html>
<html>
<head>
    <title>Agent Manager</title>
    <style>
        body { font-family: sans-serif; }
        table { border-collapse: collapse; width: 90%; margin-bottom: 20px; }
        th, td { border: 1px solid #ccc; padding: 6px; text-align: left; }
        th { background-color: #eee; }
        form { margin-bottom: 10px; }
        select, input[type=text], input[type=number] { padding: 4px; }
    </style>
</head>
<body>
<h1>Agent Manager</h1>

<!-- ---------------- Group Agents ---------------- -->
<h2>Group Agents</h2>
<form method="post">
    <input type="hidden" name="action" value="add_group_agent">
    <label>Group:
        <select name="role_id" required>
            <option value="">Select group</option>
            <?php foreach ($roles as $r): ?>
                <option value="<?= $r['id'] ?>"><?= htmlspecialchars($r['name']) ?></option>
            <?php endforeach; ?>
        </select>
    </label>
    <label>Priority: <input type="number" name="priority" min="1" max="999" value="1" required></label>
    <label>Description: <input type="text" name="description" size="30"></label>
    <label>Agent:
        <select name="agent_id" required>
            <option value="">Select agent</option>
            <?php foreach ($agents as $a): ?>
                <option value="<?= $a['id'] ?>"><?= htmlspecialchars($a['name']) ?></option>
            <?php endforeach; ?>
        </select>
    </label>
    <button type="submit">Add</button>
</form>

<table>
    <tr><th>Group</th><th>Priority</th><th>Agent</th><th>Description</th><th>Actions</th></tr>
    <?php if ($group_agents): foreach ($group_agents as $ga): ?>
        <tr>
            <td><?= htmlspecialchars($ga['group_name']) ?></td>
            <td>
                <form method="post" style="display:inline">
                    <input type="hidden" name="action" value="update_group_agent">
                    <input type="hidden" name="id" value="<?= $ga['id'] ?>">
                    <input type="number" name="priority" min="1" max="999" value="<?= $ga['priority'] ?>">
            </td>
            <td>
                    <select name="agent_id" required>
                        <option value="">Select agent</option>
                        <?php foreach ($agents as $a): ?>
                            <option value="<?= $a['id'] ?>" <?= $a['id']==$ga['agent_id']?'selected':'' ?>><?= htmlspecialchars($a['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
            </td>
            <td>
                <input type="text" name="description" value="<?= htmlspecialchars($ga['description']) ?>" size="30">
            </td>
            <td>
                    <button type="submit">Update</button>
                </form>
                <form method="post" style="display:inline">
                    <input type="hidden" name="action" value="delete_group_agent">
                    <input type="hidden" name="id" value="<?= $ga['id'] ?>">
                    <button type="submit" onclick="return confirm('Delete?')">Delete</button>
                </form>
            </td>
        </tr>
    <?php endforeach; else: ?>
        <tr><td colspan="5">No group agents defined.</td></tr>
    <?php endif; ?>
</table>

<!-- ---------------- Users with Agent ---------------- -->
<h2>Users with Assigned Agent</h2>
<table>
    <tr><th>User</th><th>Agent</th><th>Action</th></tr>
    <?php if ($users_with_agent): foreach ($users_with_agent as $u): ?>
        <tr>
            <td><?= htmlspecialchars($u['name']) ?></td>
            <td>
                <form method="post">
                    <input type="hidden" name="action" value="update_user_agent">
                    <input type="hidden" name="user_id" value="<?= $u['id'] ?>">
                    <select name="agent_id">
                        <option value="">No agent</option>
                        <?php foreach ($agents as $a): ?>
                            <option value="<?= $a['id'] ?>" <?= $a['id']==$u['agent']?'selected':'' ?>><?= htmlspecialchars($a['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <button type="submit">Update</button>
                </form>
            </td>
        </tr>
    <?php endforeach; else: ?>
        <tr><td colspan="3">No users assigned to agents.</td></tr>
    <?php endif; ?>
</table>

<!-- ---------------- Assign Agent to User ---------------- -->
<h2>Assign Agent to User</h2>
<form method="post">
    <input type="hidden" name="action" value="assign_agent_to_user">
    <label>User:
        <select name="user_id" required>
            <option value="">Select user</option>
            <?php foreach ($unassigned_users as $u): ?>
                <option value="<?= $u['id'] ?>"><?= htmlspecialchars($u['name']) ?></option>
            <?php endforeach; ?>
        </select>
    </label>
    <label>Agent:
        <select name="agent_id" required>
            <option value="">Select agent</option>
            <?php foreach ($agents as $a): ?>
                <option value="<?= $a['id'] ?>"><?= htmlspecialchars($a['name']) ?></option>
            <?php endforeach; ?>
        </select>
    </label>
    <button type="submit">Assign</button>
</form>

</body>
</html>
