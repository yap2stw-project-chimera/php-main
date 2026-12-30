<?php
require_once 'include.php';
header('Content-Type: application/json');

// Read input JSON
$input = json_decode(file_get_contents('php://input'), true);

// Also handle direct form POST from member page
if (!$input && !empty($_POST)) {
    $input = $_POST;
}

$token = $input['token'] ?? '';
$send_items = $input['send_items'] ?? [];

// If it's a manual form submit, wrap into send_items
if (isset($input['template_id']) && isset($input['entity_json'])) {
    $entity_data = json_decode($input['entity_json'], true);
    if (!$entity_data) {
        die("Invalid JSON.");
    }
    $send_items[] = [
        'entity_id'  => $entity_data['entity_id'] ?? '',
        'name'       => $db->query("SELECT name FROM hass_publish_templates WHERE id=?", (int)$input['template_id'])->fetchColumn(),
        'data'       => $entity_data,
        'visibility' => $input['visibility'] ?? 'private'
    ];
}

// Validate token if provided
$token_row = null;
if ($token) {
    $token_row = $db->query("SELECT * FROM hass_publish_tokens WHERE token=?", $token)->fetch();
} else {
    if (!empty($_SESSION['user_id'])) {
        $token_row = ['user_id' => $_SESSION['user_id']];
    }
}

if (!$token_row) {
    http_response_code(403);
    echo json_encode(['error' => 'Invalid token']);
    exit;
}

if (empty($send_items)) {
    echo json_encode(['success' => true, 'message' => 'Token valid, no items to send']);
    exit;
}

$inserted = [];
$debug_filtered = [];

foreach ($send_items as $item) {
    $entity_id  = $item['entity_id'] ?? '';
    $name       = $item['name'] ?? '';
    $visibility = $item['visibility'] ?? 'private';
    if (!$entity_id || !$name) continue;

    // Load template
    $template = $db->query("SELECT * FROM hass_publish_templates WHERE name=?", $name)->fetch();
    if (!$template) continue;
    $template_id = $template['id'];

    // Load attributes
    $attributes = $db->fetchAll($db->query(
        "SELECT * FROM hass_publish_template_attributes WHERE template_id=?", $template_id
    ));

    // Flatten incoming data
    $flat_data = $item['data'] ?? [];
    $state = $flat_data['state'] ?? null;
    if (isset($flat_data['attributes']) && is_array($flat_data['attributes'])) {
        foreach ($flat_data['attributes'] as $k => $v) {
            $flat_data[$k] = $v;
        }
        unset($flat_data['attributes']);
    }

    $filtered_data = [];
    foreach ($attributes as $attr) {
        $attr_name = $attr['name'];
        if (!isset($flat_data[$attr_name])) continue;
        $value = $flat_data[$attr_name];

        if (!empty($attr['regex'])) {
            if (is_numeric($value)) {
                if (preg_match('/\\\\\.\\\d\{1,(\d+)\}/', $attr['regex'], $m)) {
                    $decimals = (int)$m[1];
                    $value = round((float)$value, $decimals);
                }
            } else {
                if (!preg_match('/'.$attr['regex'].'/', $value)) continue;
            }
        }
        $filtered_data[$attr_name] = $value;
    }
    if (empty($filtered_data)) continue;

    // Insert or update entry
    $db->query(
        "INSERT INTO hass_publish_user_items (user_id, template_id, state, entity_id, data, visibility) 
         VALUES (?,?,?,?,?,?)
         ON DUPLICATE KEY UPDATE state=VALUES(state), data=VALUES(data), visibility=VALUES(visibility)",
        $token_row['user_id'], $template_id, $state, $entity_id, json_encode($filtered_data), $visibility
    );
    $user_item_id = $db->lastInsertId();

    // Handle restricted triggers
    if ($visibility === 'restricted') {
        // Day/Time triggers
        if (!empty($_POST['days'])) {
            foreach ($_POST['days'] as $i => $day) {
                $start = $_POST['start_times'][$i] ?? null;
                $end   = $_POST['end_times'][$i] ?? null;
                if ($start && $end) {
                    $db->query(
                        "INSERT INTO hass_publish_restricted_schedules (user_item_id, day_of_week, start_time, end_time)
                         VALUES (?,?,?,?)",
                        $user_item_id, $day, $start, $end
                    );
                }
            }
        }
        // Calendar triggers
        if (!empty($_POST['calendar_ids'])) {
            foreach ($_POST['calendar_ids'] as $cal_id) {
                $db->query(
                    "INSERT INTO hass_publish_restricted_calendar (user_item_id, calendar_id) VALUES (?,?)",
                    $user_item_id, $cal_id
                );
            }
        }
    }

    $inserted[] = [
        'entity_id'   => $entity_id,
        'name'        => $name,
        'template_id' => $template_id,
        'visibility'  => $visibility
    ];
    $debug_filtered[$entity_id] = $filtered_data;
}

echo json_encode(['success' => true, 'inserted' => $inserted, 'debug_filtered' => $debug_filtered]);
