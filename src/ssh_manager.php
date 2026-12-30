<?php
require_once __DIR__ . "/include.php";
checkRoles('aurum_connected');

$user_id = (int)$_SESSION['user']['id'];

function generate_ed25519_keypair(): array {
    $tmp = tempnam(sys_get_temp_dir(), 'awoawo_key_');
    unlink($tmp);
    $cmd = "ssh-keygen -t ed25519 -N '' -f " . escapeshellarg($tmp) . " -q 2>&1";
    exec($cmd, $out, $code);
    if ($code !== 0 || !file_exists($tmp) || !file_exists($tmp . '.pub')) {
        return ['error' => 'ssh-keygen failed: ' . implode("\n", $out)];
    }
    $priv = file_get_contents($tmp);
    $pub  = trim(file_get_contents($tmp . '.pub'));
    unlink($tmp);
    unlink($tmp . '.pub');
    return ['private' => $priv, 'public' => $pub];
}

// Download self-contained awoawo_run_me.sh (embeds agent.py + panel.py)
if (isset($_GET['download_installer'])) {
    $machine_id = (int)$_GET['download_installer'];
    $row = $db->fetchArray($db->query(
        "SELECT id, name, private_key FROM ssh_machines WHERE id = ? AND user_id = ? LIMIT 1",
        $machine_id, $user_id
    ));
    if (!$row) {
        die("Machine not found.");
    }

    $agent_src = __DIR__ . "/agent_src/agent.py";
    $panel_src = __DIR__ . "/agent_src/panel.py";
    if (!is_readable($agent_src) || !is_readable($panel_src)) {
        die("Missing agent_src/agent.py or agent_src/panel.py on server.");
    }

    $tmp = tempnam(sys_get_temp_dir(), 'awoawo_pub_');
    file_put_contents($tmp, decrypt_data($row['private_key']));
    chmod($tmp, 0600);
    $pub = trim(shell_exec("ssh-keygen -y -f " . escapeshellarg($tmp) . " 2>/dev/null"));
    unlink($tmp);

    $agent_b64 = base64_encode(file_get_contents($agent_src));
    $panel_b64 = base64_encode(file_get_contents($panel_src));

    header('Content-Type: text/x-shellscript');
    header('Content-Disposition: attachment; filename="awoawo_run_me.sh"');
    echo "#!/usr/bin/env bash\n";
    echo "set -euo pipefail\n";
    echo "export AWOAWO_MACHINE_ID=" . escapeshellarg((string)$row['id']) . "\n";
    echo "export AWOAWO_PUBKEY=" . escapeshellarg($pub) . "\n";
    echo "export AWOAWO_AGENT_B64=" . escapeshellarg($agent_b64) . "\n";
    echo "export AWOAWO_PANEL_B64=" . escapeshellarg($panel_b64) . "\n\n";
    readfile(__DIR__ . "/awoawo_run_me.template.sh");
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'add') {
        $name     = trim($_POST['name'] ?? '');
        $hostname = trim($_POST['hostname'] ?? '');
        $username = trim($_POST['username'] ?? '');
        $port     = (int)($_POST['port'] ?? 22);

        $kp = generate_ed25519_keypair();
        if (isset($kp['error'])) {
            $_SESSION['error'] = $kp['error'];
        } else {
            $enc_priv = encrypt_data($kp['private']);
            $db->query(
                "INSERT INTO ssh_machines (user_id, name, hostname, username, port, private_key, has_passphrase) VALUES (?,?,?,?,?,?,0)",
                $user_id, $name, $hostname, $username, $port, $enc_priv
            );
            $_SESSION['message'] = "Server '$name' added. Download and run awoawo_run_me.sh on the host.";
        }
        header("Location: ssh_manager.php");
        exit;
    }

    if ($action === 'delete') {
        $machine_id = (int)($_POST['machine_id'] ?? 0);
        $db->query("DELETE FROM ssh_machines WHERE id = ? AND user_id = ?", $machine_id, $user_id);
        $_SESSION['message'] = "Server removed.";
        header("Location: ssh_manager.php");
        exit;
    }
}

$machines = $db->fetchAll($db->query(
    "SELECT id, name, hostname, username, port FROM ssh_machines WHERE user_id = ? ORDER BY name",
    $user_id
));
$message = $_SESSION['message'] ?? '';
$error = $_SESSION['error'] ?? '';
unset($_SESSION['message'], $_SESSION['error']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>AwoAwo SSH Manager</title>
<style>
body { font-family: sans-serif; max-width: 900px; margin: 24px auto; padding: 16px; }
table { width: 100%; border-collapse: collapse; margin-top: 12px; }
th, td { border: 1px solid #ccc; padding: 8px; text-align: left; }
.msg { background: #d4edda; color: #155724; padding: 10px; margin: 10px 0; }
.err { background: #f8d7da; color: #721c24; padding: 10px; margin: 10px 0; }
input[type=text], input[type=number] { padding: 6px; margin-right: 8px; }
</style>
</head>
<body>
<h1>AwoAwo SSH Manager</h1>
<?php if ($message): ?><div class="msg"><?= htmlspecialchars($message) ?></div><?php endif; ?>
<?php if ($error): ?><div class="err"><?= htmlspecialchars($error) ?></div><?php endif; ?>

<h2>Add Server</h2>
<form method="POST">
    <input type="hidden" name="action" value="add">
    <input type="text" name="name" placeholder="Friendly name" required>
    <input type="text" name="hostname" placeholder="Hostname or IP" required>
    <input type="text" name="username" placeholder="SSH username" required>
    <input type="number" name="port" value="22" style="width:70px;">
    <button type="submit">Add &amp; Generate Key</button>
</form>

<h2>Your Servers</h2>
<?php if (empty($machines)): ?>
    <p>No servers configured yet.</p>
<?php else: ?>
<table>
<thead><tr><th>Name</th><th>Host</th><th>User</th><th>Port</th><th>Actions</th></tr></thead>
<tbody>
<?php foreach ($machines as $m): ?>
<tr>
    <td><?= htmlspecialchars($m['name']) ?></td>
    <td><?= htmlspecialchars($m['hostname']) ?></td>
    <td><?= htmlspecialchars($m['username']) ?></td>
    <td><?= (int)$m['port'] ?></td>
    <td>
        <a href="ssh_manager.php?download_installer=<?= (int)$m['id'] ?>">Download awoawo_run_me.sh</a>
        |
        <form method="POST" style="display:inline;">
            <input type="hidden" name="action" value="delete">
            <input type="hidden" name="machine_id" value="<?= (int)$m['id'] ?>">
            <button type="submit" onclick="return confirm('Delete this server?');">Delete</button>
        </form>
    </td>
</tr>
<?php endforeach; ?>
</tbody>
</table>
<?php endif; ?>
</body>
</html>
