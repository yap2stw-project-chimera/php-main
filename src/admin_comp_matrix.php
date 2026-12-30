<?php
require_once __DIR__ . '/include.php';
require_once __DIR__ . '/competency_matrix_class.php';

checkRoles('awoawo_hassAdmin');

$cm = new CompetencyMatrix($db);
$message = '';

// Handle POST: add, edit, delete
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    try {
        if ($action === 'add_group') {
            $parentGroupId = !empty($_POST['parent_group_id']) ? (int)$_POST['parent_group_id'] : null;
            $cm->createGroup($_POST['group_name'], $_POST['group_description'], $parentGroupId);
            $message = 'Group added.';
        } elseif ($action === 'delete_group') {
            $cm->deleteGroup((int)$_POST['group_id']);
            $message = 'Group deleted.';
        } elseif ($action === 'add_competency') {
            $groupId = (int)$_POST['group_id'];
            $isGroupCompetency = isset($_POST['is_group_competency']);
            $cm->createCompetency($groupId, $_POST['competency_name'], $_POST['competency_description'], $isGroupCompetency);
            $message = 'Competency added.';
        } elseif ($action === 'delete_competency') {
            $cm->deleteCompetency((int)$_POST['competency_id']);
            $message = 'Competency deleted.';
        } elseif ($action === 'add_template') {
            $templateId = $cm->createTemplate($_POST['template_name'], $_POST['template_description']);
            $cm->clearTemplateGroups($templateId);
            if (!empty($_POST['groups'])) {
                foreach ($_POST['groups'] as $groupId) {
                    $groupId = (int)$groupId;
                    $cm->addGroupToTemplate($templateId, $groupId);
                    $competencies = $cm->getCompetencies($groupId);
                    foreach ($competencies as $competency) {
                        $cm->addCompetencyToTemplate($templateId, $groupId, $competency['id'], 1, 3, 5);
                    }
                }
            }
            $message = 'Template created with selected groups and competencies.';
        } elseif ($action === 'delete_template') {
            $cm->deleteTemplate((int)$_POST['template_id']);
            $message = 'Template deleted.';
        }
    } catch (Exception $e) {
        $message = "Error: " . htmlspecialchars($e->getMessage());
    }
}

// Fetch data
$groupsRoot = $cm->getGroups(null);
$competencies = $cm->getCompetencies();
$templates = $cm->getTemplates();

?>
<!DOCTYPE html>
<html>
<head>
    <title>Competency Matrix Administration</title>
    <style>
        body { font-family: Arial, sans-serif; max-width: 1100px; margin: auto; }
        section { border: 1px solid #ccc; margin-bottom: 20px; padding: 10px; }
        table { width: 100%; border-collapse: collapse; margin-top: 10px; }
        th, td { border: 1px solid #ccc; padding: 6px; vertical-align: top; }
        th { background-color: #eee; }
        button { padding: 4px 8px; }
        form { display: inline; }
        label { display: block; margin: 5px 0; }
        .examples { font-size: 0.9em; color: #444; margin-top: 6px; }
        .example-level { margin-bottom: 4px; }
    </style>
    <script>
        function confirmDelete() {
            return confirm('Are you sure you want to delete this item?');
        }
    </script>
</head>
<body>

<h1>Competency Matrix Administration</h1>
<?php if ($message): ?>
    <div style="padding:10px; background:#dfd; margin-bottom:20px;"><?= htmlspecialchars($message) ?></div>
<?php endif; ?>

<section>
    <h2>Groups</h2>
    <form method="post">
        <input type="hidden" name="action" value="add_group">
        <label>Name: <input type="text" name="group_name" required></label>
        <label>Description: <input type="text" name="group_description"></label>
        <button type="submit">Add Group</button>
    </form>
    <table>
        <tr><th>ID</th><th>Name</th><th>Description</th><th>Actions</th></tr>
        <?php foreach ($groupsRoot as $group): ?>
            <tr>
                <td><?= $group['id'] ?></td>
                <td><?= htmlspecialchars($group['name']) ?></td>
                <td><?= htmlspecialchars($group['description']) ?></td>
                <td>
                    <form method="post" style="display:inline">
                        <input type="hidden" name="action" value="delete_group">
                        <input type="hidden" name="group_id" value="<?= $group['id'] ?>">
                        <button type="submit" onclick="return confirmDelete()">Delete</button>
                    </form>
                </td>
            </tr>
        <?php endforeach; ?>
    </table>
</section>

<section>
    <h2>Competencies</h2>
    <form method="post">
        <input type="hidden" name="action" value="add_competency">
        <label>Group:
            <select name="group_id" required>
                <?php foreach ($groupsRoot as $group): ?>
                    <option value="<?= $group['id'] ?>"><?= htmlspecialchars($group['name']) ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <label>Name: <input type="text" name="competency_name" required></label>
        <label>Description: <input type="text" name="competency_description"></label>
        <label><input type="checkbox" name="is_group_competency"> Group-Level Competency</label>
        <button type="submit">Add Competency</button>
    </form>
    <table>
        <tr><th>ID</th><th>Group</th><th>Name</th><th>Description</th><th>Group Competency</th><th>Examples (Levels 1-5)</th><th>Actions</th></tr>
        <?php foreach ($competencies as $competency):
            $examples = $cm->getAllLevelExamplesForCompetency($competency['id']);
            ?>
            <tr>
                <td><?= $competency['id'] ?></td>
                <td><?= htmlspecialchars($competency['group_name']) ?></td>
                <td><?= htmlspecialchars($competency['name']) ?></td>
                <td><?= htmlspecialchars($competency['description']) ?></td>
                <td><?= $competency['is_group_competency'] ? 'Yes' : 'No' ?></td>
                <td class="examples">
                    <?php for ($level=1; $level<=5; $level++): ?>
                        <div class="example-level"><strong>Level <?= $level ?>:</strong> <?= htmlspecialchars($examples[$level] ?? 'No example set') ?></div>
                    <?php endfor; ?>
                </td>
                <td>
                    <form method="post" style="display:inline">
                        <input type="hidden" name="action" value="delete_competency">
                        <input type="hidden" name="competency_id" value="<?= $competency['id'] ?>">
                        <button type="submit" onclick="return confirmDelete()">Delete</button>
                    </form>
                </td>
            </tr>
        <?php endforeach; ?>
    </table>
</section>

<section>
    <h2>Templates (Based on Groups)</h2>
    <form method="post">
        <input type="hidden" name="action" value="add_template">
        <label>Name: <input type="text" name="template_name" required></label>
        <label>Description: <input type="text" name="template_description"></label>
        <h3>Select Groups to Include</h3>
        <?php foreach ($groupsRoot as $group): ?>
            <label>
                <input type="checkbox" name="groups[]" value="<?= $group['id'] ?>"> <?= htmlspecialchars($group['name']) ?>
            </label><br>
        <?php endforeach; ?>
        <button type="submit">Create Template</button>
    </form>
    <table>
        <tr><th>ID</th><th>Name</th><th>Description</th><th>Actions</th></tr>
        <?php foreach ($templates as $template): ?>
            <tr>
                <td><?= $template['id'] ?></td>
                <td><?= htmlspecialchars($template['name']) ?></td>
                <td><?= htmlspecialchars($template['description']) ?></td>
                <td>
                    <form method="post" style="display:inline">
                        <input type="hidden" name="action" value="delete_template">
                        <input type="hidden" name="template_id" value="<?= $template['id'] ?>">
                        <button type="submit" onclick="return confirmDelete()">Delete</button>
                    </form>
                </td>
            </tr>
        <?php endforeach; ?>
    </table>
</section>

</body>
</html>

