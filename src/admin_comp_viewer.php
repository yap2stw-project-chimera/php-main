<?php
require_once __DIR__ . '/include.php';
require_once __DIR__ . '/competency_matrix_class.php';

checkRoles('awoawo_hassAdmin'); // Require admin role

$cm = new CompetencyMatrix($db);
$message = '';

// Fetch all users for the dropdown
$users = $db->query("SELECT id, name FROM users ORDER BY name")->fetchAll();

$user_id = filter_input(INPUT_GET, 'user_id', FILTER_VALIDATE_INT);
$user = null;
$competencies = [];

if ($user_id) {
    // Validate user id exists
    $user = $db->query("SELECT id, name FROM users WHERE id = ?", $user_id)->fetchArray();
    if ($user) {
        // Fetch competencies for the selected user
        $competencies = $db->query("
            SELECT 
                c.name AS competency_name,
                c.description AS competency_description,
                g.name AS group_name,
                uc.actual_level,
                uc.assessed_at,
                uc.notes
            FROM comp_matrix_user_competencies uc
            JOIN comp_matrix_competencies c ON uc.competency_id = c.id
            JOIN comp_matrix_groups g ON c.group_id = g.id
            WHERE uc.user_id = ?
            ORDER BY g.name, c.name
        ", $user_id)->fetchAll();
    } else {
        $message = "User not found.";
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8" />
<title>Competency Matrix Viewer</title>
<style>
    body { font-family: Arial, sans-serif; margin: 2em; }
    h1 { margin-bottom: 1em; }
    form { margin-bottom: 2em; }
    table { border-collapse: collapse; width: 100%; margin-top: 1em; }
    th, td { padding: 0.5em; border: 1px solid #ccc; }
    th { background-color: #eee; }
</style>
</head>
<body>
<h1>View User Competency Matrix</h1>

<?php if ($message): ?>
    <p style="color: red;"><?= htmlspecialchars($message) ?></p>
<?php endif; ?>

<form method="GET" action="">
    <label for="user_id">Select User:</label>
    <select name="user_id" id="user_id" required>
        <option value="">-- Select a user --</option>
        <?php foreach ($users as $u): ?>
            <option value="<?= htmlspecialchars($u['id']) ?>" <?= ($user_id == $u['id']) ? 'selected' : '' ?>>
                <?= htmlspecialchars($u['name']) ?>
            </option>
        <?php endforeach; ?>
    </select>
    <button type="submit">View Competencies</button>
</form>

<?php if ($user): ?>
    <h2>Competency Matrix for <?= htmlspecialchars($user['name']) ?></h2>

    <?php if (empty($competencies)): ?>
        <p>No competencies found for this user.</p>
    <?php else: ?>
        <table>
            <thead>
                <tr>
                    <th>Group</th>
                    <th>Competency</th>
                    <th>Description</th>
                    <th>Actual Level</th>
                    <th>Assessed At</th>
                    <th>Notes</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($competencies as $comp): ?>
                <tr>
                    <td><?= htmlspecialchars($comp['group_name']) ?></td>
                    <td><?= htmlspecialchars($comp['competency_name']) ?></td>
                    <td><?= htmlspecialchars($comp['competency_description']) ?></td>
                    <td><?= htmlspecialchars($comp['actual_level']) ?></td>
                    <td><?= htmlspecialchars($comp['assessed_at']) ?></td>
                    <td><?= nl2br(htmlspecialchars($comp['notes'])) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
<?php endif; ?>
</body>
</html>
