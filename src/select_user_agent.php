#!/usr/bin/php
<?php
if (PHP_SAPI !== 'cli') {
    exit("This script can only be run from the CLI.\n");
}

require 'include.php';

if ($argc < 3) {
    exit("Usage: php select_user_agent.php <user> <agent_id>\n");
}

$user_input = $argv[1];
$agent_id   = $argv[2];

// Determine if input is numeric (ID) or string (username)
if (is_numeric($user_input)) {
    $user = $db->query("SELECT id, name FROM users WHERE id = ?", $user_input)->fetch();
} else {
    $user = $db->query("SELECT id, name FROM users WHERE name = ?", $user_input)->fetch();
}

if (!$user) {
    exit("User not found.\n");
}

// Check if the agent exists and belongs to one of the user's roles
$agent = $db->query("
    SELECT ga.agent_id, ga.description
    FROM group_agents ga
    INNER JOIN user_roles ur ON ur.role_id = ga.role_id
    WHERE ur.user_id = ? AND ga.agent_id = ?
", $user['id'], $agent_id)->fetch();

if (!$agent) {
    exit("Agent not available for this user.\n");
}

// Update the user's selected agent
$db->query("UPDATE users SET selected_agent = ? WHERE id = ?", $agent_id, $user['id']);

echo "Selected agent '{$agent_id}' for user '{$user['name']}'.\n";
