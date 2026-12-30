#!/usr/bin/env bash
set -euo pipefail

CH_SYS="/var/www/awoawo/wordpress/ch_sys"
TEMPLES_DIR="${CH_SYS}/temples"
TEMPLATES_DIR="${TEMPLES_DIR}/templates"
BACKUP_DIR="${CH_SYS}/_backup_temples_$(date +%Y%m%d_%H%M%S)"

echo "[1/5] Backing up old temple files to ${BACKUP_DIR}..."
mkdir -p "${BACKUP_DIR}"
[ -f "${CH_SYS}/temple_admin.php" ] && cp -a "${CH_SYS}/temple_admin.php" "${BACKUP_DIR}/"
[ -d "${TEMPLES_DIR}" ] && cp -a "${TEMPLES_DIR}" "${BACKUP_DIR}/"

echo "[2/5] Wiping old temple PHP files..."
rm -f "${CH_SYS}/temple_admin.php"
rm -f "${TEMPLES_DIR}/temple.php" "${TEMPLES_DIR}/api_temple_state.php" "${TEMPLES_DIR}/index.php"
mkdir -p "${TEMPLES_DIR}" "${TEMPLATES_DIR}" "${TEMPLES_DIR}/banners"

echo "[3/5] Writing ${CH_SYS}/temple_admin.php (using \$db->query()->fetchArray/fetchAll)..."
cat <<'PHP' > "${CH_SYS}/temple_admin.php"
<?php
require_once __DIR__ . '/config.php';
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
PHP

echo "[4/5] Writing ${TEMPLES_DIR}/api_temple_state.php and ${TEMPLES_DIR}/temple.php..."
cat <<'PHP' > "${TEMPLES_DIR}/api_temple_state.php"
<?php
require_once __DIR__ . '/../config.php';
session_start();
header('Content-Type: application/json');

$slug = trim($_GET['god'] ?? '');
$temple = $db->query("SELECT id FROM temples WHERE god_slug = ? LIMIT 1", $slug)->fetchArray();
if (!$temple) {
    http_response_code(404);
    echo json_encode(['error' => 'Not found']);
    exit;
}

$user_id = (int)($_SESSION['user']['id'] ?? 0);
$balRow = $user_id ? $db->query("SELECT balance FROM user_karma WHERE user_id = ?", $user_id)->fetchArray() : [];
$bal = (int)($balRow['balance'] ?? 0);

$activeRows = $db->query(
    "SELECT action_id, run_at FROM temple_scheduled_tasks
     WHERE temple_id = ? AND status = 'pending' AND run_at > NOW() AND action_id IS NOT NULL",
    (int)$temple['id']
)->fetchAll();

$activity = $db->query(
    "SELECT reason, delta, source, created_at FROM karma_ledger
     WHERE temple_id = ? ORDER BY created_at DESC LIMIT 12",
    (int)$temple['id']
)->fetchAll();

echo json_encode([
    'karma' => $bal,
    'active_tasks' => $activeRows,
    'activity' => $activity,
]);
PHP

cat <<'PHP' > "${TEMPLES_DIR}/temple.php"
<?php
require_once __DIR__ . '/../config.php';
session_start();

$slug = trim($_GET['god'] ?? $_GET['slug'] ?? '');
$temple = $db->query("SELECT * FROM temples WHERE god_slug = ? LIMIT 1", $slug)->fetchArray();
if (!$temple) {
    http_response_code(404);
    die("Temple not found.");
}

$user_id = (int)($_SESSION['user']['id'] ?? 0);
$balRow = $user_id ? $db->query("SELECT balance FROM user_karma WHERE user_id = ?", $user_id)->fetchArray() : [];
$user_karma = (int)($balRow['balance'] ?? 0);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json');
    if (!$user_id) {
        http_response_code(401);
        echo json_encode(['ok' => false, 'message' => 'Please log in.']);
        exit;
    }
    $input = json_decode(file_get_contents('php://input'), true) ?: $_POST;
    $act = $db->query(
        "SELECT a.*, i.entity_id, i.ha_domain, i.ha_service_on, i.ha_service_off
         FROM temple_actions a
         LEFT JOIN temple_hass_interfaces i ON a.interface_id = i.id
         WHERE a.id = ? AND a.temple_id = ? LIMIT 1",
        (int)($input['action_id'] ?? 0),
        (int)$temple['id']
    )->fetchArray();

    if (!$act) {
        http_response_code(404);
        echo json_encode(['ok' => false, 'message' => 'Action not found.']);
        exit;
    }
    if ($act['action_type'] === 'mantra_check' && !empty($act['mantra_text']) && strcasecmp(trim($input['mantra'] ?? ''), trim($act['mantra_text'])) !== 0) {
        echo json_encode(['ok' => false, 'message' => 'Mantra does not match.']);
        exit;
    }
    $cost = (int)$act['karma_cost'];
    if ($user_karma < $cost) {
        echo json_encode(['ok' => false, 'message' => "Need {$cost} karma (have {$user_karma})."]);
        exit;
    }
    $delta = -$cost;
    if ($cost > 0) {
        $db->query(
            "INSERT INTO user_karma (user_id, balance) VALUES (?, ?) ON DUPLICATE KEY UPDATE balance = balance + ?",
            $user_id, $delta, $delta
        );
    }
    $db->query(
        "INSERT INTO karma_ledger (user_id, temple_id, delta, reason, source) VALUES (?, ?, ?, ?, 'website')",
        $user_id, (int)$temple['id'], $delta, "Ritual: {$act['display_name']}"
    );
    if (!empty($act['ha_domain']) && !empty($act['entity_id'])) {
        $payload = $act['payload_json'] ? (json_decode($act['payload_json'], true) ?: []) : [];
        $payload['entity_id'] = $act['entity_id'];
        $db->query(
            "INSERT INTO temple_scheduled_tasks
                (temple_id, action_id, interface_id, user_id, ha_domain, ha_service, payload_json, run_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, NOW())",
            (int)$temple['id'], (int)$act['id'], (int)$act['interface_id'], $user_id,
            $act['ha_domain'], $act['ha_service_on'], json_encode($payload)
        );
        if ($act['action_type'] === 'timed_hass' && !empty($act['ha_service_off']) && !empty($act['duration_minutes'])) {
            $db->query(
                "INSERT INTO temple_scheduled_tasks
                    (temple_id, action_id, interface_id, user_id, ha_domain, ha_service, payload_json, run_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, DATE_ADD(NOW(), INTERVAL ? MINUTE))",
                (int)$temple['id'], (int)$act['id'], (int)$act['interface_id'], $user_id,
                $act['ha_domain'], $act['ha_service_off'], json_encode(['entity_id' => $act['entity_id']]), (int)$act['duration_minutes']
            );
        }
    }
    echo json_encode(['ok' => true, 'message' => "Invoked: {$act['display_name']}", 'karma' => $user_karma + $delta]);
    exit;
}

$actions = $db->query(
    "SELECT a.*, i.entity_id, i.ha_domain, i.ha_service_on, i.ha_service_off
     FROM temple_actions a
     LEFT JOIN temple_hass_interfaces i ON a.interface_id = i.id
     WHERE a.temple_id = ? ORDER BY a.display_name",
    (int)$temple['id']
)->fetchAll();

$activeRows = $db->query(
    "SELECT action_id, run_at FROM temple_scheduled_tasks
     WHERE temple_id = ? AND status = 'pending' AND run_at > NOW() AND action_id IS NOT NULL",
    (int)$temple['id']
)->fetchAll();
$activeMap = [];
foreach ($activeRows as $r) {
    $activeMap[(int)$r['action_id']] = $r['run_at'];
}

$activity = $db->query(
    "SELECT reason, delta, source, created_at FROM karma_ledger
     WHERE temple_id = ? ORDER BY created_at DESC LIMIT 12",
    (int)$temple['id']
)->fetchAll();

$page_title = "Temple of {$temple['god_name']}";
ob_start();
?>
<section class="hero">
  <?php if (!empty($temple['banner_image_path'])): ?>
    <img src="./banners/<?= htmlspecialchars($temple['god_slug']) ?>.png" alt="<?= htmlspecialchars($temple['god_name']) ?>">
  <?php endif; ?>
  <div class="hero-overlay">
    <h1>Temple of <?= htmlspecialchars($temple['god_name']) ?></h1>
    <p><?= nl2br(htmlspecialchars($temple['summary'] ?? '')) ?></p>
    <div class="hero-badges">
      <a class="badge" href="<?= htmlspecialchars($temple['wikipedia_url']) ?>" target="_blank">Wikipedia ↗</a>
      <span class="badge">Role: <?= htmlspecialchars($temple['devotee_role_name']) ?></span>
      <?php if (!empty($temple['nextcloud_path'])): ?>
        <span class="badge">Nextcloud: <?= htmlspecialchars($temple['nextcloud_path']) ?></span>
      <?php endif; ?>
    </div>
  </div>
</section>
<div class="grid-main">
  <section class="tiles-grid">
    <?php foreach ($actions as $action):
      $is_active = isset($activeMap[(int)$action['id']]);
      $ends_at = $activeMap[(int)$action['id']] ?? null;
      include __DIR__ . '/templates/card_action.php';
    endforeach; ?>
  </section>
  <?php include __DIR__ . '/templates/panel_activity.php'; ?>
</div>
<script>
const GOD_SLUG = <?= json_encode($temple['god_slug']) ?>;
function toast(m,ok=true){const e=document.getElementById('toast');e.textContent=m;e.style.borderColor=ok?'var(--gold)':'var(--danger)';e.classList.add('show');setTimeout(()=>e.classList.remove('show'),3200);}
async function invokeAction(id,type){const p={action_id:id};if(type==='mantra_check'){const i=document.getElementById('mantra-'+id);p.mantra=i?i.value:'';}const r=await fetch(location.href,{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify(p)});const d=await r.json();toast(d.message||'Done',!!d.ok);if(d.ok){document.getElementById('karmaBalance').textContent=d.karma;refreshState();}}
async function refreshState(){try{const r=await fetch(`./api_temple_state.php?god=${encodeURIComponent(GOD_SLUG)}`);if(!r.ok)return;const d=await r.json();document.getElementById('karmaBalance').textContent=d.karma;const m={};for(const t of d.active_tasks||[])m[t.action_id]=t.run_at;document.querySelectorAll('.tile').forEach(el=>{const id=el.dataset.actionId;if(m[id]){el.classList.add('active');el.dataset.endsAt=m[id];}else{el.classList.remove('active');el.dataset.endsAt='';}});const f=document.getElementById('activityFeed');if(f&&d.activity){f.innerHTML=d.activity.length?d.activity.map(x=>`<div class="feed-item"><div><div>${x.reason}</div><div class="tile-meta">${x.source} · ${x.created_at}</div></div><span class="${x.delta>=0?'delta-pos':'delta-neg'}">${x.delta>=0?'+':''}${x.delta}</span></div>`).join(''):'<p class="tile-meta">No rituals yet.</p>';}}catch(e){}}
function tickCountdowns(){const n=Date.now();document.querySelectorAll('.tile').forEach(el=>{const e=el.dataset.endsAt,t=document.getElementById('timer-'+el.dataset.actionId);if(!t||!e)return;const s=Math.max(0,Math.floor((new Date(e.replace(' ','T')).getTime()-n)/1000));t.textContent=s>0?`⏳ Active · ${Math.floor(s/60)}:${String(s%60).padStart(2,'0')} remaining`:'';});}
setInterval(tickCountdowns,1000);setInterval(refreshState,5000);tickCountdowns();
</script>
<?php
$content_html = ob_get_clean();
include __DIR__ . '/templates/layout.php';
PHP

echo "[5/5] Running php -l syntax checks..."
php -l "${CH_SYS}/temple_admin.php"
php -l "${TEMPLES_DIR}/api_temple_state.php"
php -l "${TEMPLES_DIR}/temple.php"
echo "Done. Backup saved in ${BACKUP_DIR}"
