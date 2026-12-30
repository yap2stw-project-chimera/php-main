<?php
require_once __DIR__ . '/../include.php';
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
