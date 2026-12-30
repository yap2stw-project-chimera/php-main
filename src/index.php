<?php
require_once __DIR__ . '/include.php';

// Set page title and start HTML
echo '<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>System Menu - Yet Another Project To Save The World</title>
    <style>
        body { font-family: Arial, sans-serif; max-width: 1200px; margin: 0 auto; padding: 20px; background-color: #f5f5f5; }
        .header { background: var(--ast-global-color-0, #046bd2); color: white; padding: 20px; border-radius: 8px; margin-bottom: 20px; }
        .user-info { background: white; padding: 15px; border-radius: 8px; margin-bottom: 20px; box-shadow: 0 2px 4px rgba(0,0,0,0.1); }
        .menu-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(300px, 1fr)); gap: 20px; }
        .menu-item { background: white; padding: 20px; border-radius: 8px; box-shadow: 0 2px 4px rgba(0,0,0,0.1); border-left: 4px solid var(--ast-global-color-0, #046bd2); transition: transform 0.2s, box-shadow 0.2s; }
        .menu-item:hover { transform: translateY(-2px); box-shadow: 0 4px 8px rgba(0,0,0,0.15); }
        .menu-item h3 { margin-top: 0; color: var(--ast-global-color-2, #1e293b); }
        .menu-item a { display: inline-block; background: var(--ast-global-color-0, #046bd2); color: white; padding: 10px 15px; text-decoration: none; border-radius: 4px; margin-top: 10px; transition: background-color 0.2s; }
        .menu-item a:hover { background: var(--ast-global-color-1, #045cb4); }
        .role-badge { display: inline-block; background: #e2e8f0; color: #475569; padding: 4px 8px; border-radius: 12px; font-size: 12px; margin: 2px; }
    </style>
</head>
<body>';

echo '<div class="header">';
echo '<h1>System Control Panel</h1>';
echo '<p>Welcome to the Yet Another Project To Save The World system menu</p>';
echo '</div>';

// Display user info
if (!empty($_SESSION['user_uid'])) {
    echo '<div class="user-info">';
    echo '<h3>Logged in as: ' . htmlspecialchars($_SESSION['user_uid']) . '</h3>';
    echo '<div><strong>Your roles:</strong> ';
    if (!empty($_SESSION['user']['roles'])) {
        foreach ($_SESSION['user']['roles'] as $role) {
            echo '<span class="role-badge">' . htmlspecialchars($role) . '</span>';
        }
    } else {
        echo '<em>No roles assigned</em>';
    }
    echo '</div></div>';
}

// Define files with descriptions and required roles
$files = [
    'login.php' => ['roles' => [], 'desc' => 'Login page'],
    'logout.php' => ['roles' => [], 'desc' => 'Logout from system'],
    'deleteAccount.php' => ['roles' => [], 'desc' => 'Delete your account'],
    'heppy_chat.php' => ['roles' => ['aurum_connected'], 'desc' => 'Heppy AI agent webclient'],
    'discord_bind.php' => ['roles' => ['aurum_connected'], 'desc' => 'Bind your Discord account'],
    'get_password.php' => ['roles' => ['aurum_connected'], 'desc' => 'Get a new random password'],
    'hass_actions.php' => ['roles' => ['aurum_connected'], 'desc' => 'Home Assistant actions'],
    'hass_publish_members.php' => ['roles' => ['aurum_connected'], 'desc' => 'Publish Home assistant items'],
    'hass_manager.php' => ['roles' => ['awoawo_hassAdmin'], 'desc' => 'Manage Home Assistant actions'],
    'hass_publish_manager.php' => ['roles' => ['hassAdmin'], 'desc' => 'Publish configurations'],
    'ssh_manager.php' => ['roles' => ['aurum_connected'], 'desc' => 'SSH Connection Manager'],
    'irc_manager.php' => ['roles' => ['awoawo_admin'], 'desc' => 'IRC management panel'],
    'admin_ai_library.php' => ['roles' => ['awoawo_hassAdmin'], 'desc' => 'AI library for admin tasks'],
    'agent_manager.php' => ['roles' => ['awoawo_admin'], 'desc' => 'Manage agents and workflows'],
];

// Render accessible menu items
echo '<div class="menu-grid">';
foreach ($files as $file => $info) {
    $requiredRoles = $info['roles'];
    $description = $info['desc'] ?? 'System function';
    
    $hasAccess = empty($requiredRoles); // public access
    if (!empty($requiredRoles) && !empty($_SESSION['user']['roles'])) {
        foreach ($requiredRoles as $role) {
            if (in_array($role, $_SESSION['user']['roles'], true)) {
                $hasAccess = true;
                break;
            }
        }
    }

    if (!$hasAccess) continue; // skip files user can't access

    echo '<div class="menu-item">';
    echo '<h3>' . htmlspecialchars($file) . '</h3>';
    echo '<p>' . htmlspecialchars($description) . '</p>';
    echo '<div><strong>Required roles:</strong> ';
    if (empty($requiredRoles)) {
        echo '<span class="role-badge">Public</span>';
    } else {
        foreach ($requiredRoles as $role) {
            echo '<span class="role-badge">' . htmlspecialchars($role) . '</span>';
        }
    }
    echo '</div>';
    echo '<a href="' . htmlspecialchars($file) . '">Access</a>';
    echo '</div>';
}
echo '</div>';

// Footer
echo '<div style="margin-top: 40px; padding: 20px; text-align: center; color: #64748b;">';
echo '<p>Yet Another Project To Save The World - System Control Panel</p>';
echo '</div>';

echo '</body></html>';
?>
