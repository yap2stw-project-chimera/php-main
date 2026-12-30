<?php

require_once __DIR__ . "/include.php"; 
require_once __DIR__ . "/redis_functions.php"; 

checkRoles('aurum_connected');

$user_id = $_SESSION['user']['id'];
$message = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $machine_id = $_POST['machine_id'] ?? 0;

    if ($action === 'add_password') {
        $password = $_POST['password'] ?? '';
        if (!empty($machine_id) && !empty($password)) {
            $qCheck = $db->query("SELECT id FROM ssh_machines WHERE id = ? AND user_id = ?", $machine_id, $user_id);
            if ($db->numRows() > 0) {
                if (savePasswordInRedis($user_id, $machine_id, encrypt_data($password))) {
                    $message = "Password saved for 15 minutes.";
                } else {
                    $message = "Error saving password.";
                }
            } else {
                $message = "Fout: Machine not found or no access";
            }
        } else {
            $message = "Fout: Machine ID or password is missing.";
        }
    } elseif ($action === 'remove_password') {
        if (!empty($machine_id)) {
            removePasswordFromRedis($user_id, $machine_id);
            $message = "Password removed from Redis.";
        } else {
            $message = "Fout: Machine ID is missing";
        }
    }
}

$qMachines = $db->query("SELECT id, name, hostname FROM ssh_machines WHERE user_id = ? AND has_passphrase = 1", $user_id);
$machines = $db->fetchAll($qMachines);

$machinesWithPasswords = [];
foreach ($machines as $machine) {
    if (checkPasswordInRedis($user_id, $machine['id'])) {
        $redis = connectRedis();
        $ttl = $redis ? $redis->ttl("pass:{$user_id}:{$machine['id']}") : 0;
        $expires_in_seconds = $ttl > 0 ? $ttl : 0;
        $expires_at = date('Y-m-d H:i:s', time() + $expires_in_seconds);

        $machinesWithPasswords[] = [
            'id' => $machine['id'],
            'name' => $machine['name'],
            'hostname' => $machine['hostname'],
            'expires_at' => $expires_at
        ];
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Manage SSH Passphrases</title>
</head>
<body>
    <h1>Manage SSH Passphrases</h1>

    <?php if ($message): ?>
        <p style="color: green;"><?= htmlspecialchars($message) ?></p>
    <?php endif; ?>

    <h2>Add new passphrase</h2>
    <p>Select a machine and enter the passphrase. The passphrase will be stored for 15 minutes.</p>

    <form action="ssh_password.php" method="POST">
        <input type="hidden" name="action" value="add_password">
        <label for="machine_id">Select Machine:</label>
        <select name="machine_id" id="machine_id" required>
            <?php foreach ($machines as $machine): ?>
                <option value="<?= $machine['id'] ?>">
                    <?= htmlspecialchars($machine['name']) ?> (<?= htmlspecialchars($machine['hostname']) ?>)
                </option>
            <?php endforeach; ?>
        </select>
        <br><br>
        <label for="password">Passphrase: <input type="password" name="password" required></label>
        <button type="submit">Save</button>
    </form>

    <hr>

    <h2>Active Passphrases</h2>
    <?php if (empty($machinesWithPasswords)): ?>
        <p>There are no active passphrases stored.</p>
    <?php else: ?>
        <table>
            <thead>
                <tr>
                    <th>Machine</th>
                    <th>Expires At</th>
                    <th>Action</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($machinesWithPasswords as $machine): ?>
                    <tr>
                        <td><?= htmlspecialchars($machine['name']) ?> (<?= htmlspecialchars($machine['hostname']) ?>)</td>
                        <td><?= htmlspecialchars($machine['expires_at']) ?></td>
                        <td>
                            <form action="ssh_password.php" method="POST">
                                <input type="hidden" name="action" value="remove_password">
                                <input type="hidden" name="machine_id" value="<?= $machine['id'] ?>">
                                <button type="submit">Remove</button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
</body>
</html>
