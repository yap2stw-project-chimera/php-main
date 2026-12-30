<?php
// ssh_copy_id.php
require_once __DIR__ . "/include.php";
checkRoles('aurum_connected');

header('Content-Type: text/html; charset=utf-8');

// Use the same temp dir as kali script
$sshTempDir = '/var/webssh_temp';
if (!is_dir($sshTempDir)) {
    // Fallback to home directory if main temp dir doesn't exist
    $sshTempDir = '/home/yap2stw/tmp';
    if (!is_dir($sshTempDir)) mkdir($sshTempDir, 0700, true);
}

function dbg($msg){ 
    echo "<pre>DEBUG: " . htmlspecialchars($msg) . "</pre>\n";
    flush();
    ob_flush();
}

dbg("SSH COPY ID START: " . date('c'));

// Check if we have the required POST parameters
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    die("This script must be called via POST from ssh_manager.php");
}

$machine_id = intval($_POST['machine_id'] ?? 0);
$remote_password = $_POST['remote_password'] ?? '';
$key_passphrase = $_POST['key_passphrase'] ?? '';
$user_id = $_SESSION['user']['id'];

dbg("Parameters received - Machine ID: $machine_id, User ID: $user_id");

// Fetch the machine
$q = $db->query("SELECT * FROM ssh_machines WHERE id=? AND user_id=?", $machine_id, $user_id);
$machine = $db->fetch($q);
if(!$machine) {
    dbg("Machine not found or permission denied");
    $_SESSION['error'] = 'Machine not found or permission denied.';
    header("Location: ssh_manager.php");
    exit;
}

dbg("Machine info: ".json_encode([
    'id'=>$machine['id'],
    'name'=>$machine['name'],
    'hostname'=>$machine['hostname'],
    'username'=>$machine['username'],
    'port'=>$machine['port'],
    'has_passphrase'=>$machine['has_passphrase']
], JSON_PRETTY_PRINT));

// Check if temp dir exists and is writable
dbg("Temp dir: $sshTempDir");
dbg("Temp dir exists: ".(is_dir($sshTempDir)?'yes':'no'));
dbg("Temp dir writable: ".(is_writable($sshTempDir)?'yes':'no'));

// Check binaries
dbg("which expect: ".trim(shell_exec('which expect 2>/dev/null')));
dbg("which ssh-copy-id: ".trim(shell_exec('which ssh-copy-id 2>/dev/null')));
dbg("which ssh-keygen: ".trim(shell_exec('which ssh-keygen 2>/dev/null')));

// Create temp files for BOTH private and public keys
$session_id = session_id();
$tmpBase = $sshTempDir . '/key_' . $session_id . '_' . time();

// 1. Create PRIVATE key file
$privatePem = decrypt_data($machine['private_key']);
file_put_contents($tmpBase, $privatePem);
chmod($tmpBase, 0600); // Private key must be read-only
dbg("Temp private key file created: $tmpBase");
dbg("Private key file exists: ".(file_exists($tmpBase)?'yes':'no'));

// 2. Extract PUBLIC key from private key using ssh-keygen (RELIABLE METHOD)
dbg("Extracting public key from private key using ssh-keygen...");
$pubFile = $tmpBase . '.pub';

// Use ssh-keygen to extract the public key from the private key
$passphraseArg = $machine['has_passphrase'] ? "-P " . escapeshellarg($key_passphrase) : "-P ''";
$cmd = "ssh-keygen -y " . $passphraseArg . " -f " . escapeshellarg($tmpBase) . " > " . escapeshellarg($pubFile) . " 2>&1";
dbg("Running ssh-keygen command");

$output = [];
$returnCode = 0;
exec($cmd, $output, $returnCode);

if ($returnCode !== 0 || !file_exists($pubFile)) {
    dbg("ssh-keygen failed with return code: $returnCode");
    dbg("ssh-keygen output: " . implode("\n", $output));
    $_SESSION['error'] = "Failed to extract public key from private key using ssh-keygen";
    header("Location: ssh_manager.php");
    exit;
}

$public_key_from_private = trim(file_get_contents($pubFile));
dbg("Successfully extracted public key from private key");
dbg("Extracted public key: " . $public_key_from_private);

// Create expect script
$hostname = $machine['hostname'];
$username = $machine['username'];
$port = $machine['port'] ?: 22;
$pwEsc = addslashes($remote_password);

$expectScript = <<<EOD
#!/usr/bin/expect -f
set timeout 30
spawn ssh-copy-id -i $tmpBase -p $port $username@$hostname
expect {
    -re ".*yes/no.*" { 
        send "yes\r"
        exp_continue 
    }
    -re ".*passphrase.*" { 
        send "{$key_passphrase}\r"
        exp_continue
    }
    -re ".*assword:.*" { 
        send "{$pwEsc}\r" 
    }
}
expect {
    eof { exit 0 }
    timeout { exit 1 }
}
EOD;

$scriptFile = $sshTempDir . '/sshcopy_dbg_' . $session_id . '_' . time();
file_put_contents($scriptFile, $expectScript);
chmod($scriptFile, 0700);
dbg("Expect script file created: $scriptFile");

// Run expect with HOME set to temp dir
$cmd = "HOME=" . escapeshellarg($sshTempDir) . " expect " . escapeshellarg($scriptFile) . " 2>&1";
dbg("Running command: $cmd");
$execOutput = [];
$returnVar = 0;
exec($cmd, $execOutput, $returnVar);
dbg("Return code: $returnVar");
dbg("Command output:\n" . implode("\n", $execOutput));

// DEBUG: LIST ALL FILES IN TEMP DIR
dbg("FILES Cleaning up temp files.");


unlink($tmpBase);
unlink($pubFile);
unlink($scriptFile);

// Set result message
if ($returnVar === 0) {
    $_SESSION['message'] = "✓ Success! SSH key copied to {$machine['name']} ({$machine['hostname']})";
} else {
    $_SESSION['error'] = "✗ Failed to copy SSH key to {$machine['name']}. Check debug output above.";
}

dbg("SSH COPY ID END: " . date('c'));

echo "<h2>Copy ID Process Complete</h2>";
echo "<p><a href='ssh_manager.php'>Return to SSH Manager</a></p>";

?>
