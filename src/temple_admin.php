<?php
require_once __DIR__ . '/include.php';
session_start();

$slug = trim($_GET['god'] ?? '');
$temple = $db->query("SELECT * FROM temples WHERE god_slug = ? LIMIT 1", $slug)->fetchArray();
if (!$temple) {
    http_response_code(404);
    die("Temple not found.");
}
checkRoles($temple['admin_role_name'], 'awoawo_admin');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $interface_id = ($_POST['interface_id'] ?? '') !== '' ? (int)$_POST['interface_id'] : null;
    $duration_minutes = ($_POST['duration_minutes'] ?? '') !== '' ? (int)$_POST['duration_minutes'] : null;
    $payload_json = ($_POST['payload_json'] ?? '') !== '' ? $_POST['payload_json'] : null;
    $mantra_text = ($_POST['mantra_text'] ?? '') !== '' ? $_POST['mantra_text'] : null;

    $db->query(
        "INSERT INTO temple_actions
            (temple_id, interface_id, command_slug, display_name, action_type, karma_cost, duration_minutes, payload_json, mantra_text)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
         ON DUPLICATE KEY UPDATE
            display_name = VALUES(display_name),
            karma_cost = VALUES(karma_cost),
            duration_minutes = VALUES(duration_minutes),
            payload_json = VALUES(payload_json),
            mantra_text = VALUES(mantra_text)",
        (int)$temple['id'],
        $interface_id,
        trim($_POST['command_slug']),
        trim($_POST['display_name']),
        $_POST['action_type'],
        (int)$_POST['karma_cost'],
        $duration_minutes,
        $payload_json,
        $mantra_text
    );
}

$interfaces = $db->query("SELECT * FROM temple_hass_interfaces WHERE temple_id = ?", (int)$temple['id'])->fetchAll();
$actions = $db->query("SELECT * FROM temple_actions WHERE temple_id = ? ORDER BY id DESC", (int)$temple['id'])->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>Temple Admin — <?= htmlspecialchars($temple['god_name']) ?></title>
<style>
body { font-family: system-ui, sans-serif; background: #0b0d12; color: #eef1f6; padding: 1.5rem; max-width: 760px; margin: 0 auto; }
input, select, textarea { width: 100%; padding: .5rem; margin: .25rem 0 .7rem; background: #161a24; color: #fff; border: 1px solid #2a2f3a; border-radius: 8px; box-sizing: border-box; }
button { background: #e0b354; color: #0b0d12; border: 0; padding: .55rem 1rem; border-radius: 8px; font-weight: 700; cursor: pointer; }
a { color: #e0b354; }
</style>
</head>
<body>
<h1>Temple Admin — <?= htmlspecialchars($temple['god_name']) ?></h1>
<p><a href="./temples/temple.php?god=<?= urlencode($temple['god_slug']) ?>">← Open Living Temple Panel</a></p>
<form method="post">
  <label>Command Slug</label><input name="command_slug" required placeholder="light_candle">
  <label>Display Name</label><input name="display_name" required placeholder="Light candle for 15 min">
  <label>Action Type</label>
  <select name="action_type">
    <option value="timed_hass">timed_hass</option>
    <option value="mpd_audio">mpd_audio</option>
    <option value="mantra_check">mantra_check</option>
    <option value="void_ritual">void_ritual</option>
  </select>
  <label>HASS Interface</label>
  <select name="interface_id">
    <option value="">(None / Void)</option>
    <?php foreach ($interfaces as $i): ?>
      <option value="<?= (int)$i['id'] ?>"><?= htmlspecialchars($i['label'] . ' — ' . $i['entity_id']) ?></option>
    <?php endforeach; ?>
  </select>
  <label>Karma Cost</label><input type="number" name="karma_cost" value="5" min="0">
  <label>Duration Minutes</label><input type="number" name="duration_minutes" min="1">
  <label>Payload JSON</label><textarea name="payload_json" placeholder='{"brightness":255}'></textarea>
  <label>Mantra Text</label><textarea name="mantra_text"></textarea>
  <button type="submit">Save Action</button>
</form>
<h2>Existing Actions</h2>
<ul>
<?php foreach ($actions as $a): ?>
  <li><?= htmlspecialchars($a['command_slug'] . ' — ' . $a['display_name'] . ' (' . $a['karma_cost'] . ' karma)') ?></li>
<?php endforeach; ?>
</ul>
</body>
</html>
