<?php
require_once 'include.php';
checkRoles('awoawo_hassAdmin');

// --- Handle template & attribute CRUD ---
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json');

    // Create template
    if (isset($_POST['create_template'])) {
        $name = trim($_POST['template_name'] ?? '');
        $public = isset($_POST['public']) ? 1 : 0;
        $description = trim($_POST['template_description'] ?? '');
        if ($name === '') {
            echo json_encode(['success' => false, 'error' => 'Template name is required']);
            exit;
        }
        $db->query("INSERT INTO hass_publish_templates (name, public, description) VALUES (?,?,?)", $name, $public, $description);
        $tid = $db->lastInsertID();

        // Optional one-click presets
        $preset = $_POST['preset'] ?? '';
        $presets = [
            'gps' => [
                ['latitude', 'number', null, null],
                ['longitude', 'number', null, null],
                ['gps_accuracy', 'number', null, null],
                ['battery_level', 'number', null, null],
                ['source_type', 'text', null, null],
            ],
            'sensor' => [
                ['unit_of_measurement', 'text', null, null],
                ['device_class', 'text', null, null],
                ['state_class', 'text', null, null],
                ['friendly_name', 'text', null, null],
            ],
            'media_player' => [
                ['media_title', 'text', null, null],
                ['media_artist', 'text', null, null],
                ['volume_level', 'number', null, null],
                ['entity_picture', 'text', null, null],
                ['friendly_name', 'text', null, null],
            ],
        ];
        if (isset($presets[$preset])) {
            foreach ($presets[$preset] as $p) {
                $db->query(
                    "INSERT INTO hass_publish_template_attributes (template_id, name, type, options, regex) VALUES (?,?,?,?,?)",
                    $tid, $p[0], $p[1], $p[2], $p[3]
                );
            }
        }

        echo json_encode(['success' => true, 'template_id' => $tid]);
        exit;
    }

    // Edit template
    if (isset($_POST['edit_template'])) {
        $template_id = (int)$_POST['template_id'];
        $name = trim($_POST['template_name'] ?? '');
        $public = isset($_POST['public']) ? 1 : 0;
        $description = trim($_POST['template_description'] ?? '');
        if ($name === '') {
            echo json_encode(['success' => false, 'error' => 'Template name is required']);
            exit;
        }
        $db->query("UPDATE hass_publish_templates SET name=?, public=?, description=? WHERE id=?", $name, $public, $description, $template_id);
        echo json_encode(['success' => true]);
        exit;
    }

    // Delete template (and its attributes)
    if (isset($_POST['delete_template'])) {
        $template_id = (int)$_POST['template_id'];
        $db->query("DELETE FROM hass_publish_template_attributes WHERE template_id=?", $template_id);
        $db->query("DELETE FROM hass_publish_templates WHERE id=?", $template_id);
        echo json_encode(['success' => true]);
        exit;
    }

    // Create attribute
    if (isset($_POST['create_attribute'])) {
        $template_id = (int)$_POST['template_id'];
        $name = trim($_POST['name'] ?? '');
        $type = $_POST['type'] ?? 'text';
        $options = trim($_POST['options'] ?? '') ?: null;
        $regex = trim($_POST['regex'] ?? '') ?: null;
        if ($name === '') {
            echo json_encode(['success' => false, 'error' => 'Attribute name is required']);
            exit;
        }
        $db->query(
            "INSERT INTO hass_publish_template_attributes (template_id, name, type, options, regex) VALUES (?,?,?,?,?)",
            $template_id, $name, $type, $options, $regex
        );
        $attr_id = $db->lastInsertID();
        echo json_encode([
            'success' => true,
            'attribute' => [
                'id' => $attr_id,
                'name' => $name,
                'type' => $type,
                'options' => $options ?? '',
                'regex' => $regex ?? '',
            ]
        ]);
        exit;
    }

    // Edit attribute
    if (isset($_POST['edit_attribute'])) {
        $attr_id = (int)$_POST['attribute_id'];
        $name = trim($_POST['name'] ?? '');
        $type = $_POST['type'] ?? 'text';
        $options = trim($_POST['options'] ?? '') ?: null;
        $regex = trim($_POST['regex'] ?? '') ?: null;
        $db->query(
            "UPDATE hass_publish_template_attributes SET name=?, type=?, options=?, regex=? WHERE id=?",
            $name, $type, $options, $regex, $attr_id
        );
        echo json_encode(['success' => true]);
        exit;
    }

    // Test regex
    if (isset($_POST['test_regex'])) {
        $attr_id = (int)$_POST['attribute_id'];
        $value = $_POST['test_value'] ?? '';
        $attr = $db->query("SELECT regex FROM hass_publish_template_attributes WHERE id=?", $attr_id)->fetch();
        $regex = $attr['regex'] ?? '';
        if ($regex) {
            $ok = @preg_match('/' . $regex . '/', $value);
            if ($ok === false) {
                echo json_encode(['success' => false, 'result' => 'Invalid regex']);
            } else {
                echo json_encode(['success' => true, 'result' => $ok ? 'Match' : 'No match']);
            }
        } else {
            echo json_encode(['success' => false, 'result' => 'No regex']);
        }
        exit;
    }

    // Delete attribute
    if (isset($_POST['delete_attribute'])) {
        $attr_id = (int)$_POST['attribute_id'];
        $db->query("DELETE FROM hass_publish_template_attributes WHERE id=?", $attr_id);
        echo json_encode(['success' => true]);
        exit;
    }

    // Create template from JSON
    if (isset($_POST['create_from_json'])) {
        $json_input = trim($_POST['entity_json'] ?? '');
        $template_name = trim($_POST['template_name'] ?? '');
        $template_description = trim($_POST['template_description'] ?? '');
        $public = isset($_POST['public']) ? 1 : 0;

        if ($template_name === '') {
            echo json_encode(['success' => false, 'error' => 'Template name is required']);
            exit;
        }

        // Strip any leading entity_id line if present
        $lines = explode("\n", $json_input);
        if (count($lines) > 1 && strpos($lines[0], '{') === false) {
            array_shift($lines);
            $json_input = implode("\n", $lines);
        }

        $data = json_decode($json_input, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            echo json_encode(['success' => false, 'error' => 'Invalid JSON: ' . json_last_error_msg()]);
            exit;
        }

        $attrs = (isset($data['attributes']) && is_array($data['attributes'])) ? $data['attributes'] : $data;
        if (!is_array($attrs) || empty($attrs)) {
            echo json_encode(['success' => false, 'error' => 'No attributes found in JSON']);
            exit;
        }

        try {
            $db->query("INSERT INTO hass_publish_templates (name, public, description) VALUES (?,?,?)", $template_name, $public, $template_description);
            $template_id = $db->lastInsertID();

            $count = 0;
            foreach ($attrs as $attr_name => $value) {
                if (is_array($value)) {
                    $attr_type = 'select';
                    $attr_options = implode(',', array_map('strval', $value));
                } elseif (is_bool($value)) {
                    $attr_type = 'checkbox';
                    $attr_options = null;
                } elseif (is_numeric($value)) {
                    $attr_type = 'number';
                    $attr_options = null;
                } else {
                    $attr_type = 'text';
                    $attr_options = null;
                }

                $db->query(
                    "INSERT INTO hass_publish_template_attributes (template_id, name, type, options, regex) VALUES (?,?,?,?,?)",
                    $template_id, $attr_name, $attr_type, $attr_options, null
                );
                $count++;
            }

            echo json_encode(['success' => true, 'template_id' => $template_id, 'attributes_count' => $count]);
            exit;
        } catch (Exception $e) {
            echo json_encode(['success' => false, 'error' => 'Database error: ' . $e->getMessage()]);
            exit;
        }
    }

    echo json_encode(['success' => false, 'error' => 'Unknown action']);
    exit;
}

// Fetch templates and attributes
$templates = $db->fetchAll($db->query("SELECT * FROM hass_publish_templates ORDER BY id DESC"));
$attributes = $db->fetchAll($db->query("SELECT * FROM hass_publish_template_attributes ORDER BY template_id, id"));
$attr_map = [];
foreach ($attributes as $a) {
    $attr_map[$a['template_id']][] = $a;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>HA Publish Manager</title>
<style>
  :root {
    --bg: #111317;
    --card: #1b1f27;
    --input: #0f1217;
    --border: #2b313d;
    --text: #e6e8ec;
    --muted: #9aa3b2;
    --accent: #2f6feb;
    --danger: #7f2929;
    --ok: #2ea043;
  }
  * { box-sizing: border-box; }
  body { font-family: system-ui, -apple-system, sans-serif; background: var(--bg); color: var(--text); margin: 0; padding: 20px; }
  .wrap { max-width: 1120px; margin: 0 auto; }
  h1 { margin: 0 0 4px; font-size: 22px; }
  .sub { color: var(--muted); font-size: 13px; margin-bottom: 18px; }
  .grid { display: grid; grid-template-columns: 1fr 1fr; gap: 16px; margin-bottom: 20px; }
  @media (max-width: 820px) { .grid { grid-template-columns: 1fr; } }
  .card { background: var(--card); border: 1px solid var(--border); border-radius: 8px; padding: 16px; margin-bottom: 16px; }
  .card h2 { margin: 0 0 12px; font-size: 16px; }
  .row { display: flex; gap: 8px; flex-wrap: wrap; align-items: center; margin-bottom: 10px; }
  label.inline { display: inline-flex; align-items: center; gap: 6px; font-size: 13px; color: var(--muted); }
  input, select, textarea, button {
    background: var(--input); color: var(--text); border: 1px solid #353c4a;
    border-radius: 6px; padding: 7px 10px; font-size: 13px;
  }
  textarea { width: 100%; min-height: 92px; font-family: ui-monospace, monospace; font-size: 12px; }
  button { background: var(--accent); border-color: var(--accent); cursor: pointer; font-weight: 600; }
  button:hover { filter: brightness(1.1); }
  button.sec { background: #2b313d; border-color: #3a4252; }
  button.del { background: var(--danger); border-color: #9e3333; }
  .tpl-head { display: flex; gap: 10px; align-items: center; flex-wrap: wrap; margin-bottom: 10px; }
  .pill { font-size: 11px; padding: 2px 8px; border-radius: 999px; background: #2b313d; color: #c7ceda; }
  table { width: 100%; border-collapse: collapse; font-size: 13px; margin-top: 8px; }
  th, td { border-bottom: 1px solid var(--border); padding: 6px; text-align: left; }
  th { color: var(--muted); font-weight: 600; font-size: 12px; }
  td input, td select { width: 100%; padding: 5px 7px; font-size: 12px; }
  .toast {
    position: fixed; right: 20px; bottom: 20px; padding: 10px 14px; border-radius: 6px;
    background: #1f2937; border: 1px solid var(--ok); color: var(--text); font-size: 13px;
    display: none; z-index: 999;
  }
  .toast.err { border-color: #ef4444; }
</style>
</head>
<body>
<div class="wrap">
  <h1>HA Publish Manager</h1>
  <div class="sub">Manage Chimera publish templates and allowed attributes. Names must match what your feed server sends.</div>

  <div class="grid">
    <div class="card">
      <h2>Create Template</h2>
      <form id="create_template_form">
        <div class="row">
          <input name="template_name" placeholder="Template name (e.g. gli_tracker)" style="flex:1" required>
          <select name="preset" title="Optional attribute preset">
            <option value="">No preset</option>
            <option value="gps">Preset: GPS Tracker</option>
            <option value="sensor">Preset: Sensor</option>
            <option value="media_player">Preset: Media Player</option>
          </select>
        </div>
        <div class="row">
          <input name="template_description" placeholder="Description (optional)" style="flex:1">
          <label class="inline"><input type="checkbox" name="public" checked> Public</label>
          <button type="submit">Create</button>
        </div>
      </form>
    </div>

    <div class="card">
      <h2>Create Template from Entity JSON</h2>
      <form id="create_from_json_form">
        <div class="row">
          <input name="template_name" placeholder="Template name" style="flex:1" required>
          <label class="inline"><input type="checkbox" name="public" checked> Public</label>
          <button type="submit">Import JSON</button>
        </div>
        <textarea name="entity_json" placeholder='Paste HA entity JSON: {"state":"home","attributes":{"latitude":52.38,"longitude":4.64}}'></textarea>
      </form>
    </div>
  </div>

  <div class="row" style="margin-bottom:12px;">
    <input id="filter_tpl" placeholder="Filter templates..." style="flex:1">
    <span class="pill"><?= count($templates) ?> template(s)</span>
  </div>

  <?php foreach ($templates as $t): $tid = (int)$t['id']; ?>
  <div class="card tpl-card" id="template_<?= $tid ?>" data-name="<?= htmlspecialchars(strtolower($t['name'])) ?>">
    <div class="tpl-head">
      <span class="pill">#<?= $tid ?></span>
      <input class="tpl-name" value="<?= htmlspecialchars($t['name']) ?>" style="min-width:180px;font-weight:600;">
      <input class="tpl-desc" value="<?= htmlspecialchars($t['description'] ?? '') ?>" placeholder="Description" style="flex:1;min-width:160px;">
      <label class="inline"><input type="checkbox" class="tpl-public" <?= $t['public'] ? 'checked' : '' ?>> Public</label>
      <button class="sec save_template" data-id="<?= $tid ?>">Save</button>
      <button class="del delete_template" data-id="<?= $tid ?>">Delete</button>
    </div>

    <table>
      <thead>
        <tr>
          <th style="width:20%">Attribute</th>
          <th style="width:12%">Type</th>
          <th style="width:18%">Options</th>
          <th style="width:18%">Regex</th>
          <th style="width:16%">Test Regex</th>
          <th style="width:16%">Actions</th>
        </tr>
      </thead>
      <tbody id="attr_list_<?= $tid ?>">
        <?php foreach ($attr_map[$tid] ?? [] as $a): $aid = (int)$a['id']; ?>
        <tr id="attr_<?= $aid ?>">
          <td><input class="edit_name" value="<?= htmlspecialchars($a['name']) ?>"></td>
          <td>
            <select class="edit_type">
              <option value="text" <?= $a['type']=='text'?'selected':'' ?>>text</option>
              <option value="number" <?= $a['type']=='number'?'selected':'' ?>>number</option>
              <option value="select" <?= $a['type']=='select'?'selected':'' ?>>select</option>
              <option value="checkbox" <?= $a['type']=='checkbox'?'selected':'' ?>>checkbox</option>
            </select>
          </td>
          <td><input class="edit_options" value="<?= htmlspecialchars($a['options'] ?? '') ?>"></td>
          <td><input class="edit_regex" value="<?= htmlspecialchars($a['regex'] ?? '') ?>"></td>
          <td>
            <div style="display:flex;gap:4px;align-items:center;">
              <input class="test_value" placeholder="value">
              <button type="button" class="sec test_regex" data-id="<?= $aid ?>" style="padding:5px 8px;">Test</button>
            </div>
            <span class="test_result" id="test_result_<?= $aid ?>" style="font-size:11px;color:#9aa3b2;"></span>
          </td>
          <td>
            <button type="button" class="sec save_attr" data-id="<?= $aid ?>" style="padding:5px 8px;">Save</button>
            <button type="button" class="del delete_attr" data-id="<?= $aid ?>" style="padding:5px 8px;">Del</button>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>

    <div class="row" style="margin-top:10px;margin-bottom:0;">
      <input id="new_name_<?= $tid ?>" placeholder="New attribute name" style="flex:1">
      <select id="new_type_<?= $tid ?>">
        <option value="text">text</option>
        <option value="number">number</option>
        <option value="select">select</option>
        <option value="checkbox">checkbox</option>
      </select>
      <input id="new_options_<?= $tid ?>" placeholder="Options (comma-sep)">
      <input id="new_regex_<?= $tid ?>" placeholder="Regex (optional)">
      <button type="button" class="add_attr" data-template="<?= $tid ?>">Add Attribute</button>
    </div>
  </div>
  <?php endforeach; ?>
</div>

<div id="toast" class="toast"></div>

<script>
function toast(msg, isErr = false) {
  const el = document.getElementById('toast');
  el.textContent = msg;
  el.className = 'toast' + (isErr ? ' err' : '');
  el.style.display = 'block';
  clearTimeout(window._t);
  window._t = setTimeout(() => { el.style.display = 'none'; }, 2600);
}

async function postForm(data) {
  const body = new URLSearchParams(data);
  const res = await fetch('', { method: 'POST', body });
  return res.json();
}

document.getElementById('create_template_form').addEventListener('submit', async (e) => {
  e.preventDefault();
  const fd = new FormData(e.target);
  fd.append('create_template', '1');
  const res = await fetch('', { method: 'POST', body: fd });
  const out = await res.json();
  if (out.success) {
    toast('Template created');
    setTimeout(() => location.reload(), 400);
  } else {
    toast(out.error || 'Failed to create template', true);
  }
});

document.getElementById('create_from_json_form').addEventListener('submit', async (e) => {
  e.preventDefault();
  const fd = new FormData(e.target);
  fd.append('create_from_json', '1');
  const res = await fetch('', { method: 'POST', body: fd });
  const out = await res.json();
  if (out.success) {
    toast(`Imported template with ${out.attributes_count} attribute(s)`);
    setTimeout(() => location.reload(), 600);
  } else {
    toast(out.error || 'Import failed', true);
  }
});

document.getElementById('filter_tpl').addEventListener('input', (e) => {
  const q = e.target.value.trim().toLowerCase();
  document.querySelectorAll('.tpl-card').forEach(card => {
    card.style.display = (!q || card.dataset.name.includes(q)) ? '' : 'none';
  });
});

document.addEventListener('click', async (e) => {
  const btn = e.target;

  if (btn.classList.contains('save_template')) {
    const id = btn.dataset.id;
    const card = document.getElementById('template_' + id);
    const out = await postForm({
      edit_template: 1,
      template_id: id,
      template_name: card.querySelector('.tpl-name').value.trim(),
      template_description: card.querySelector('.tpl-desc').value.trim(),
      ...(card.querySelector('.tpl-public').checked ? { public: 1 } : {})
    });
    out.success ? toast('Template saved') : toast(out.error || 'Save failed', true);
  }

  if (btn.classList.contains('delete_template')) {
    if (!confirm('Delete this template and all its attributes?')) return;
    const id = btn.dataset.id;
    const out = await postForm({ delete_template: 1, template_id: id });
    if (out.success) {
      document.getElementById('template_' + id).remove();
      toast('Template deleted');
    }
  }

  if (btn.classList.contains('add_attr')) {
    const tid = btn.dataset.template;
    const nameEl = document.getElementById('new_name_' + tid);
    const typeEl = document.getElementById('new_type_' + tid);
    const optEl = document.getElementById('new_options_' + tid);
    const regEl = document.getElementById('new_regex_' + tid);
    const out = await postForm({
      create_attribute: 1,
      template_id: tid,
      name: nameEl.value.trim(),
      type: typeEl.value,
      options: optEl.value.trim(),
      regex: regEl.value.trim()
    });
    if (!out.success) return toast(out.error || 'Failed to add attribute', true);
    const a = out.attribute;
    const tr = document.createElement('tr');
    tr.id = 'attr_' + a.id;
    tr.innerHTML = `
      <td><input class="edit_name" value="${a.name}"></td>
      <td>
        <select class="edit_type">
          <option value="text"${a.type==='text'?' selected':''}>text</option>
          <option value="number"${a.type==='number'?' selected':''}>number</option>
          <option value="select"${a.type==='select'?' selected':''}>select</option>
          <option value="checkbox"${a.type==='checkbox'?' selected':''}>checkbox</option>
        </select>
      </td>
      <td><input class="edit_options" value="${a.options}"></td>
      <td><input class="edit_regex" value="${a.regex}"></td>
      <td>
        <div style="display:flex;gap:4px;align-items:center;">
          <input class="test_value" placeholder="value">
          <button type="button" class="sec test_regex" data-id="${a.id}" style="padding:5px 8px;">Test</button>
        </div>
        <span class="test_result" id="test_result_${a.id}" style="font-size:11px;color:#9aa3b2;"></span>
      </td>
      <td>
        <button type="button" class="sec save_attr" data-id="${a.id}" style="padding:5px 8px;">Save</button>
        <button type="button" class="del delete_attr" data-id="${a.id}" style="padding:5px 8px;">Del</button>
      </td>
    `;
    document.getElementById('attr_list_' + tid).appendChild(tr);
    nameEl.value = '';
    optEl.value = '';
    regEl.value = '';
    toast('Attribute added');
  }

  if (btn.classList.contains('save_attr')) {
    const id = btn.dataset.id;
    const row = document.getElementById('attr_' + id);
    const out = await postForm({
      edit_attribute: 1,
      attribute_id: id,
      name: row.querySelector('.edit_name').value.trim(),
      type: row.querySelector('.edit_type').value,
      options: row.querySelector('.edit_options').value.trim(),
      regex: row.querySelector('.edit_regex').value.trim()
    });
    out.success ? toast('Attribute saved') : toast(out.error || 'Save failed', true);
  }

  if (btn.classList.contains('delete_attr')) {
    if (!confirm('Delete attribute?')) return;
    const id = btn.dataset.id;
    const out = await postForm({ delete_attribute: 1, attribute_id: id });
    if (out.success) {
      document.getElementById('attr_' + id).remove();
      toast('Attribute deleted');
    }
  }

  if (btn.classList.contains('test_regex')) {
    const id = btn.dataset.id;
    const row = document.getElementById('attr_' + id);
    const out = await postForm({
      test_regex: 1,
      attribute_id: id,
      test_value: row.querySelector('.test_value').value
    });
    document.getElementById('test_result_' + id).textContent = out.result || '';
  }
});
</script>
</body>
</html>
