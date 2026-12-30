<?php
require_once __DIR__ . '/config.php';
session_start();
checkRoles('awoawo_hassAdmin', 'awoawo_admin');

$hass_url = rtrim(getenv('HASS_URL') ?: 'http://127.0.0.1:8123', '/');
$hass_token = getenv('HASS_TOKEN') ?: '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $db->query(
        "INSERT INTO temple_hass_interfaces (temple_id, entity_id, ha_domain, ha_service_on, ha_service_off, label, description)
         VALUES (?, ?, ?, ?, ?, ?, ?)",
        (int)$_POST['temple_id'], trim($_POST['entity_id']), trim($_POST['ha_domain']),
        trim($_POST['ha_service_on']), trim($_POST['ha_service_off']) ?: null,
        trim($_POST['label']), trim($_POST['description'])
    );
}
$temples = $db->fetchAll($db->query("SELECT id, god_name FROM temples ORDER BY god_name"));
$assigned = $db->fetchAll($db->query("SELECT i.*, t.god_name FROM temple_hass_interfaces i JOIN temples t ON i.temple_id = t.id ORDER BY t.god_name"));
function hass_get($url, $token) {
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_HTTPHEADER, ["Authorization: Bearer $token", "Content-Type: application/json"]);
    $res = curl_exec($ch); curl_close($ch);
    return json_decode($res, true) ?: [];
}
$states = $hass_token ? hass_get("$hass_url/api/states", $hass_token) : [];
?>
<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><title>HASS Temple Admin</title>
<style>body{font-family:system-ui,sans-serif;background:#0b0d12;color:#eef1f6;padding:1.5rem;}input,select,textarea{width:100%;padding:.5rem;margin:.25rem 0 .7rem;background:#161a24;color:#fff;border:1px solid #2a2f3a;border-radius:8px;}button{background:#e0b354;color:#0b0d12;border:0;padding:.55rem 1rem;border-radius:8px;font-weight:700;cursor:pointer;}</style>
</head><body>
<h1>HASS Temple Admin (awoawo_hassAdmin)</h1>
<input id="filter" placeholder="Search HA entities (e.g. light., media_player.)..." oninput="filterEntities()">
<select id="entity_picker" size="6" onchange="pickEntity(this.value)">
  <?php foreach ($states as $s): ?><option value="<?= htmlspecialchars($s['entity_id']) ?>"><?= htmlspecialchars($s['entity_id'].' — '.($s['attributes']['friendly_name'] ?? '')) ?></option><?php endforeach; ?>
</select>
<form method="post">
  <label>Temple</label><select name="temple_id"><?php foreach ($temples as $t): ?><option value="<?= (int)$t['id'] ?>"><?= htmlspecialchars($t['god_name']) ?></option><?php endforeach; ?></select>
  <label>Entity ID</label><input id="entity_id" name="entity_id" required>
  <label>HA Domain</label><input id="ha_domain" name="ha_domain" required>
  <label>Service ON</label><input name="ha_service_on" value="turn_on" required>
  <label>Service OFF</label><input name="ha_service_off" value="turn_off">
  <label>Label</label><input name="label" required>
  <label>Description</label><textarea name="description"></textarea>
  <button type="submit">Bind Interface to Temple</button>
</form>
<h2>Assigned Interfaces</h2>
<ul><?php foreach ($assigned as $i): ?><li><strong><?= htmlspecialchars($i['god_name']) ?></strong>: <?= htmlspecialchars($i['label'].' ('.$i['entity_id'].')') ?></li><?php endforeach; ?></ul>
<script>
function filterEntities(){const q=document.getElementById('filter').value.toLowerCase();for(const o of document.getElementById('entity_picker').options){o.hidden=!o.text.toLowerCase().includes(q);}}
function pickEntity(v){document.getElementById('entity_id').value=v;document.getElementById('ha_domain').value=v.split('.')[0]||'';}
</script></body></html>
