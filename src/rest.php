<?php
require_once __DIR__ . "/include.php"; 
header("Content-Type: application/json");

// Alleen GET toegestaan
if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405);
    echo json_encode(['error' => 'Only GET allowed']);
    exit;
}

// GET parameters
$email = $_GET['email'] ?? null;
$token = $_GET['token'] ?? null;

if (!$email || !$token) {
    echo json_encode(['status' => 'error', 'message' => 'Email and token required']);
    exit;
}

// Controleer token in de database
$stmt = $db->query("SELECT * FROM api_tokens WHERE token = ? AND active = 1", $token);
$token_row = $db->fetchArray($stmt);

if (!$token_row) {
    http_response_code(403);
    echo json_encode(['status' => 'error', 'message' => 'Invalid token']);
    exit;
}

// Discord ID ophalen
$discord_id = get_discord_id_by_email($email);

if ($discord_id !== null) {
    echo json_encode([
        'status' => 'success',
        'email' => $email,
        'discord_id' => $discord_id
    ], JSON_PRETTY_PRINT);
} else {
    echo json_encode([
        'status' => 'error',
        'message' => 'No Discord ID found for this email'
    ], JSON_PRETTY_PRINT);
}
