<?php
require_once __DIR__ . '/include.php';
require_once __DIR__ . '/ai_library.php';


checkRoles('awoawo_hassAdmin');

$ai = new ai_library($db);

$editItem = null;

// Handle POST
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $name = $_POST['name'] ?? '';
    $desc = $_POST['description'] ?? '';
    $type = $_POST['source_type'] ?? '';
    $path = $_POST['source_path'] ?? '';

    // Replace spaces with underscores for the name
    $name = str_replace(' ', '_', $name);

    if ($action === 'add') $ai->add($name, $desc, $type, $path);
    if ($action === 'remove') $ai->remove($name);
    if ($action === 'drop_cache') $ai->dropCache($name);
    if ($action === 'update') $ai->update($name, $desc, $type, $path);
    if ($action === 'edit') {
        // Load for editing
        $row = $db->query("SELECT * FROM ai_library WHERE name=?", $name)->fetchArray();
        if ($row) $editItem = $row;
    }

    if ($action !== 'edit') {
        header("Location: admin_ai_library.php");
        exit;
    }
}

$items = $ai->listAll();
?>
<!DOCTYPE html>
<html>
<head>
<title>AI Library Admin</title>
<script>
function toggleSourceInput() {
    const type = document.querySelector('select[name="source_type"]').value;
    document.getElementById('source_text_area').style.display = (type === 'fixed') ? 'block' : 'none';
    document.getElementById('source_text_input').style.display = (type === 'fixed') ? 'none' : 'block';
}
function syncSourcePath(form) {
    const type = form.querySelector('select[name="source_type"]').value;
    const hidden = form.querySelector('#source_hidden');
    if (type === 'fixed') {
        hidden.value = form.querySelector('#source_text_area').value;
    } else {
        hidden.value = form.querySelector('#source_text_input').value;
    }
}
</script>
</head>
<body>
<h1>AI Library</h1>
<table border="1">
<tr><th>Name</th><th>Description</th><th>Type</th><th>Actions</th></tr>
<?php foreach ($items as $item): ?>
<tr>
<td><?=htmlspecialchars($item['name'])?></td>
<td><?=htmlspecialchars($item['description'])?></td>
<td><?=htmlspecialchars($item['source_type'])?></td>
<td>
<form method="post" style="display:inline">
<input type="hidden" name="name" value="<?=htmlspecialchars($item['name'])?>">
<button name="action" value="remove">Remove</button>
<button name="action" value="drop_cache">Drop Cache</button>
<button name="action" value="edit">Edit</button>
</form>
</td>
</tr>
<?php endforeach; ?>
</table>

<h2><?= $editItem ? 'Edit Item' : 'Add Item' ?></h2>
<form method="post" onsubmit="syncSourcePath(this)">
<input type="hidden" name="action" value="<?= $editItem ? 'update' : 'add' ?>">
<label>Name: <input name="name" value="<?=htmlspecialchars($editItem['name'] ?? '')?>" required <?= $editItem ? 'readonly' : '' ?>></label><br>
<label>Description: <input name="description" value="<?=htmlspecialchars($editItem['description'] ?? '')?>"></label><br>
<label>Source Type:
<select name="source_type" onchange="toggleSourceInput()">
    <?php
    $types = ['fixed','file','wiki','http','blog'];
    foreach ($types as $t) {
        $sel = ($editItem && $editItem['source_type']===$t) ? 'selected' : '';
        echo "<option value=\"$t\" $sel>$t</option>";
    }
    ?>
</select>
</label><br>
<label>Source Path / Text:</label><br>
<textarea id="source_text_area" style="width:400px; height:150px; display:none;"><?=htmlspecialchars(($editItem && $editItem['source_type']==='fixed') ? $editItem['source_path'] : '')?></textarea>
<input type="text" id="source_text_input" style="width:400px; display:none;" value="<?=htmlspecialchars(($editItem && $editItem['source_type']!=='fixed') ? $editItem['source_path'] : '')?>">
<input type="hidden" name="source_path" id="source_hidden">
<br>
<button type="submit"><?= $editItem ? 'Update Item' : 'Add Item' ?></button>
</form>

<script>
// Initialize display based on current selection
toggleSourceInput();
</script>
</body>
</html>
