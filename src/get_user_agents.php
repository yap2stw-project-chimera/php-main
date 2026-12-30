#!/usr/bin/php
<?php
if (PHP_SAPI !== 'cli') {
    exit("This script can only be run from the CLI.\n");
}

require 'include.php';

if ($argc < 2) {
    exit("Usage: php get_user_agents.php <user>\n");
}

$user_input = $argv[1];

// Fetch user by ID or username
if (is_numeric($user_input)) {
    $user = $db->query("SELECT id, name, agent AS personal_agent FROM users WHERE id = ?", $user_input)->fetch();
} else {
    $user = $db->query("SELECT id, name, agent AS personal_agent FROM users WHERE name = ?", $user_input)->fetch();
}

if (!$user) {
    exit(json_encode([]));
}

// Get agents for this user (role mapping)
$agents = $db->query("
    SELECT ga.agent_id, ga.description
    FROM group_agents ga
    INNER JOIN user_roles ur ON ur.role_id = ga.role_id
    WHERE ur.user_id = ?
    ORDER BY ga.priority DESC
", $user['id'])->fetchAll();

// Include personal agent if not null and not already in the list
if (!empty($user['personal_agent'])) {
    $exists = false;
    foreach ($agents as $a) {
        if ($a['agent_id'] === $user['personal_agent']) {
            $exists = true;
            break;
        }
    }
    if (!$exists) {
        // Add personal agent with empty description (or fetch description from ai_library if needed)
        $agents[] = [
            'agent_id'   => $user['personal_agent'],
            'description'=> 'Personal agent'
        ];
    }
}

echo json_encode($agents, JSON_PRETTY_PRINT);
