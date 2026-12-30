<?php
require_once 'include.php';
header('Content-Type: application/json');

// Read input JSON
$input = json_decode(file_get_contents('php://input'), true);
$token = $input['token'] ?? '';
$send_items = $input['send_items'] ?? [];

// Validate token
$token_row = $db->query("SELECT * FROM hass_publish_tokens WHERE token=?", $token)->fetch();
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
    $entity_id = $item['entity_id'] ?? '';
    $name = $item['name'] ?? '';
    if (!$entity_id || !$name) continue;

    // Load template
    $template = $db->query("SELECT * FROM hass_publish_templates WHERE name=?", $name)->fetch();
    if (!$template) continue;
    $template_id = $template['id'];

    // Load attributes
    $attributes = $db->fetchAll($db->query(
        "SELECT * FROM hass_publish_template_attributes WHERE template_id=?", $template_id
    ));

    // Flatten attributes for regex processing
    $flat_data = $item['data'];
    $state = $flat_data['state'];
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

        // Apply regex truncation/anonymization if defined
        if ($attr['regex']) {
            if (is_numeric($value)) {
                // Truncate numeric value according to regex decimal count
                if (preg_match('/\\\\\.\\\d\{1,(\d+)\}/', $attr['regex'], $m)) {
                    $decimals = (int)$m[1];
                    $value = round((float)$value, $decimals);
                }
            } else {
                // If string regex defined, check match; if no match, skip
                if (!preg_match('/'.$attr['regex'].'/', $value)) continue;
            }
        }

        $filtered_data[$attr_name] = $value;
    }

    if (empty($filtered_data)) continue;

    // Insert or update existing entry
    $db->query(
        "INSERT INTO hass_publish_user_items (user_id, template_id, state,entity_id, data) VALUES (?,?,?,?,?)
         ON DUPLICATE KEY UPDATE data=VALUES(data)",
        $token_row['user_id'], $template_id, $state,$entity_id, json_encode($filtered_data)
    );

    $inserted[] = [
        'entity_id' => $entity_id,
        'name' => $name,
        'template_id' => $template_id
    ];
    $debug_filtered[$entity_id] = $filtered_data;
}

echo json_encode(['success' => true, 'inserted' => $inserted, 'debug_filtered' => $debug_filtered]);
