<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("Run this script from CLI only.\n");
}

$baseDir = __DIR__;
require_once $baseDir . '/include.php';

// 1. Verify salt daemon is reachable before touching anything
$saltCheck = get_master_salt();
if (strlen($saltCheck) < 32) {
    exit("ABORT: Salt daemon returned invalid/short salt.\n");
}
echo "[OK] Salt daemon connected.\n";

// 2. Backup file (chmod 600)
$backupFile = $baseDir . '/keys_backup_' . date('Ymd_His') . '.txt';
$backupLines = [
    "# AwoAwo Plaintext Key Backup - " . date('Y-m-d H:i:s'),
    "# DELETE THIS FILE once you have verified everything works!",
    "",
];

$targets = [
    ['table' => 'user_song_auths',         'id' => 'id', 'col' => 'api_key'],
    ['table' => 'hass_remote_connections', 'id' => 'id', 'col' => 'ha_token'],
    ['table' => 'user_nextcloud_auths',    'id' => 'id', 'col' => 'app_password'],
    ['table' => 'users',                   'id' => 'id', 'col' => 'nc_app_password'],
];

// Dump plaintext values first
foreach ($targets as $t) {
    $rows = $db->query("SELECT `{$t['id']}`, `{$t['col']}` FROM `{$t['table']}`")->fetchAll();
    foreach ($rows as $r) {
        $val = (string)($r[$t['col']] ?? '');
        if ($val !== '' && !str_starts_with($val, 'v1:')) {
            $backupLines[] = "{$t['table']}.{$t['col']}[id={$r[$t['id']]}] = {$val}";
        }
    }
}

file_put_contents($backupFile, implode("\n", $backupLines) . "\n", LOCK_EX);
chmod($backupFile, 0600);
echo "[OK] Plaintext backup written to: {$backupFile} (chmod 600)\n";

// 3. Widen varchar(255) columns to TEXT so v1:... never truncates
$alters = [
    "ALTER TABLE `user_song_auths` MODIFY `api_key` text NOT NULL",
    "ALTER TABLE `user_nextcloud_auths` MODIFY `app_password` text NOT NULL",
    "ALTER TABLE `users` MODIFY `nc_app_password` text DEFAULT NULL",
];
foreach ($alters as $sql) {
    $db->query($sql);
}
echo "[OK] Column widths updated to TEXT.\n";

// 4. Encrypt all unencrypted rows in MariaDB
foreach ($targets as $t) {
    $rows = $db->query("SELECT `{$t['id']}`, `{$t['col']}` FROM `{$t['table']}`")->fetchAll();
    $count = 0;
    foreach ($rows as $r) {
        $val = (string)($r[$t['col']] ?? '');
        if ($val !== '' && !str_starts_with($val, 'v1:')) {
            $enc = encrypt_data($val);
            $db->query(
                "UPDATE `{$t['table']}` SET `{$t['col']}` = ? WHERE `{$t['id']}` = ?",
                $enc,
                (int)$r[$t['id']]
            );
            $count++;
        }
    }
    echo "[OK] Encrypted {$count} row(s) in {$t['table']}.{$t['col']}\n";
}

// 5. Patch PHP files (with .bak backup)
$patches = [
    $baseDir . '/music.php' => [
        [
            "treblo_generate_song(\$TREBLO_API_URL, \$auth['api_key'], \$SONG_DIR, \$job_id, \$spec);",
            "treblo_generate_song(\$TREBLO_API_URL, decrypt_data(\$auth['api_key']), \$SONG_DIR, \$job_id, \$spec);",
        ],
    ],
    $baseDir . '/music_auth.php' => [
        [
            "\$api_key,\n                    \$output_format,\n                    \$default_instrumental,\n                    (int)\$existing['id']",
            "encrypt_data(\$api_key),\n                    \$output_format,\n                    \$default_instrumental,\n                    (int)\$existing['id']",
        ],
        [
            "\$current_user_id,\n                    \$api_key,\n                    \$output_format,\n                    \$default_instrumental",
            "\$current_user_id,\n                    encrypt_data(\$api_key),\n                    \$output_format,\n                    \$default_instrumental",
        ],
        [
            "\$k = \$auth['api_key'];",
            "\$k = decrypt_data(\$auth['api_key']);",
        ],
    ],
    $baseDir . '/hass_remote_connect.php' => [
        [
            "\$current_user_id, \$name, \$ha_url, \$ha_token",
            "\$current_user_id, \$name, \$ha_url, encrypt_data(\$ha_token)",
        ],
        [
            "remote_ha_request(\$bconn['ha_url'], \$bconn['ha_token'], '/api/states')",
            "remote_ha_request(\$bconn['ha_url'], decrypt_data(\$bconn['ha_token']), '/api/states')",
        ],
    ],
];

foreach ($patches as $file => $replacements) {
    if (!is_file($file)) {
        echo "[SKIP] File not found: {$file}\n";
        continue;
    }
    $orig = file_get_contents($file);
    $updated = $orig;
    $applied = 0;

    foreach ($replacements as [$search, $replace]) {
        if (str_contains($updated, $replace)) {
            continue; // Already patched
        }
        if (str_contains($updated, $search)) {
            $updated = str_replace($search, $replace, $updated);
            $applied++;
        } else {
            echo "[WARN] Pattern not found in " . basename($file) . ": " . strtok($search, "\n") . "\n";
        }
    }

    if ($applied > 0) {
        copy($file, $file . '.bak');
        file_put_contents($file, $updated, LOCK_EX);
        echo "[OK] Patched " . basename($file) . " ({$applied} change(s), backup: " . basename($file) . ".bak)\n";
    } else {
        echo "[OK] " . basename($file) . " already up to date.\n";
    }
}

echo "\nDone! Test your pages, then securely delete:\n  shred -u {$backupFile}\n";
