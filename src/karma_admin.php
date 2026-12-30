<?php
require_once __DIR__ . '/config.php';
session_start();
checkRoles('awoawo_admin');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $db->query(
        "INSERT INTO karma_rules (event_type, karma_amount, cooldown_seconds, description, enabled)
         VALUES (?, ?, ?, ?, ?)
         ON DUPLICATE KEY UPDATE karma_amount=VALUES(karma_amount), cooldown_seconds=VALUES(cooldown_seconds), description=VALUES(description), enabled=VALUES(enabled)",
        trim($_POST['event_type']), (int)$_POST['karma_amount'], (int)$_POST['cooldown_seconds'],
        trim($_POST['description']), isset($_POST['enabled']) ? 1 : 0
    );
}
$rules = $db->fetchAll($db->query("SELECT * FROM karma_rules ORDER BY event_type"));
?>
<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><title>Karma Rules Admin</title>
<style>body{font-family:system-ui,sans-serif;background:#0b0d12;color:#eef1f6;padding:1.5rem;}input{padding:.5rem;margin:.25rem;background:#161a24;color:#fff;border:1px solid #2a2f3a;border-radius:8px;}table{width:100%;border-collapse:collapse;margin-top:1rem;}td,th{border:1px solid #2a2f3a;padding:.55rem;}button{background:#e0b354;color:#0b0d12;border:0;padding:.55rem 1rem;border-radius:8px;font-weight:700;cursor:pointer;}</style>
</head><body>
<h1>Global Karma Rules (awoawo_admin)</h1>
<form method="post">
  <input name="event_type" placeholder="discord_message" required>
  <input type="number" name="karma_amount" value="1" required>
  <input type="number" name="cooldown_seconds" value="60" required>
  <input name="description" placeholder="Description">
  <label><input type="checkbox" name="enabled" checked> Enabled</label>
  <button type="submit">Save Rule</button>
</form>
<table><tr><th>Event</th><th>Karma</th><th>Cooldown (s)</th><th>Enabled</th><th>Description</th></tr>
<?php foreach ($rules as $r): ?>
<tr><td><?= htmlspecialchars($r['event_type']) ?></td><td><?= (int)$r['karma_amount'] ?></td><td><?= (int)$r['cooldown_seconds'] ?></td><td><?= $r['enabled'] ? 'Yes' : 'No' ?></td><td><?= htmlspecialchars($r['description']) ?></td></tr>
<?php endforeach; ?></table></body></html>
