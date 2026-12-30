<?php
require_once 'include.php';

// Only members or new members can access
checkRoles('aurum_connected');

// Admin role name
$adminRole = 'awoawo_hassAdmin';


// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $name = trim($_POST['name'] ?? '');
    $description = trim($_POST['description'] ?? '');
    $token = trim($_POST['token'] ?? '');
    $user_id = $_SESSION['user_id'];

    if ($action === 'add' && $name && $description && $token) {
        $encrypted = encrypt_data($token);
        $db->query("INSERT INTO user_tokens (user_id, name, description, token) VALUES (?, ?, ?, ?)", $user_id, $name, $description, $encrypted);
    }

    if ($action === 'delete' && !empty($_POST['token_id'])) {
        $token_id = (int)$_POST['token_id'];
        // Delete only if user owns it or admin
        $isAdmin = in_array($adminRole, $_SESSION['user']['roles']);
        if ($isAdmin) {
            $db->query("DELETE FROM user_tokens WHERE id = ?", $token_id);
        } else {
            $db->query("DELETE FROM user_tokens WHERE id = ? AND user_id = ?", $token_id, $user_id);
        }
    }

    // Redirect to avoid resubmission
    header("Location: " . $_SERVER['PHP_SELF']);
    exit;
}

// Fetch tokens
$isAdmin = in_array($adminRole, $_SESSION['user']['roles']);
if ($isAdmin) {
    $tokens = $db->query("SELECT ut.id, ut.user_id, ut.name, ut.description, ut.token, u.name AS username 
                          FROM user_tokens ut
                          JOIN users u ON u.id = ut.user_id
                          ORDER BY u.name, ut.created_at DESC")->fetchAll();
} else {
    $tokens = $db->query("SELECT id, name, description FROM user_tokens WHERE user_id = ? ORDER BY created_at DESC", $_SESSION['user_id'])->fetchAll();
}
?>

<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>Manage Tokens</title>
    <style>
        table { border-collapse: collapse; width: 100%; }
        th, td { padding: 8px 12px; border: 1px solid #ccc; }
        th { background: #f4f4f4; }
        button.copy { cursor: pointer; }
    </style>
</head>
<body>
<h1>Manage Tokens</h1>

<?php if (!$isAdmin): ?>
<form method="POST">
    <input type="hidden" name="action" value="add">
    <label>Name: <input type="text" name="name" required></label>
    <label>Description: <input type="text" name="description" required></label>
    <label>Token: <input type="text" name="token" required></label>
    <button type="submit">Add Token</button>
</form>
<?php endif; ?>

<table>
    <thead>
        <tr>
            <?php if ($isAdmin): ?><th>User</th><?php endif; ?>
            <th>Name</th>
            <th>Description</th>
            <th>Action</th>
        </tr>
    </thead>
    <tbody>
        <?php foreach ($tokens as $t): ?>
        <tr>
            <?php if ($isAdmin): ?>
            <?php $token =  decrypt_data($t['token']); echo $token; ?>
            <td><?= htmlspecialchars($t['username']) ?></td><?php endif; ?>
            <td><?= htmlspecialchars($t['name']) ?></td>
            <td><?= htmlspecialchars($t['description']) ?></td>
            <td>
                <?php if ($isAdmin): ?>
                    <button class="copy" data-token="<?= htmlspecialchars($token) ?>">Copy Token</button>
                    <form method="POST" style="display:inline">
                        <input type="hidden" name="action" value="delete">
                        <input type="hidden" name="token_id" value="<?= $t['id'] ?>">
                        <button type="submit">Delete</button>
                    </form>
                <?php else: ?>
                    <form method="POST" style="display:inline">
                        <input type="hidden" name="action" value="delete">
                        <input type="hidden" name="token_id" value="<?= $t['id'] ?>">
                        <button type="submit">Delete</button>
                    </form>
                <?php endif; ?>
            </td>
        </tr>
        <?php endforeach; ?>
    </tbody>
</table>

<script>
document.querySelectorAll('button.copy').forEach(btn => {
    btn.addEventListener('click', () => {
        const token = btn.getAttribute('data-token');
        navigator.clipboard.writeText(token).then(() => alert('Token copied!'));
    });
});
</script>
</body>
</html>
