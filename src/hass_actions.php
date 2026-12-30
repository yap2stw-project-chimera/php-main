<?php
require_once 'include.php';
require_once 'hass_functions.php';

// Ensure logged in and session populated
if (!isset($_SESSION['user_uid'])) {
    die("Not logged in");
}
$uid = $_SESSION['user_uid'];

// Populate roles_ids if missing
if (!isset($_SESSION['user']['roles_ids'])) {
    set_user_session_by_uid($uid);
}

// Fetch all actions accessible by this uid
$actions = get_hass_actions_by_uid($uid);

// Group actions by role (or "No Role")
$groups = [];
foreach ($actions as $a) {
    $group_name = $a['role_name'] ?: 'No Role / Public';
    if (!isset($groups[$group_name])) $groups[$group_name] = [];
    $groups[$group_name][] = $a;
}
?>

<h1>Home Assistant Actions</h1>
<p>Actions you have access to are listed below. Only groups you belong to will appear.</p>

<?php foreach ($groups as $group_name => $group_actions): ?>
    <h2><?=htmlspecialchars($group_name)?></h2>
    <?php foreach ($group_actions as $action): ?>
        <div style="border:1px solid #ccc; padding:10px; margin-bottom:10px; background:#f9f9f9;">
            <?php hass_render_action($action['id']); ?>
        </div>
    <?php endforeach; ?>
<?php endforeach; ?>
