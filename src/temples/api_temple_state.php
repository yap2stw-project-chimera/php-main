<?php
require_once __DIR__ . '/../include.php';
session_start();
header('Content-Type: application/json');

$slug = trim($_GET['god'] ?? '');
$temple = $db->query("SELECT id FROM temples WHERE god_slug = ? LIMIT 1", $slug)->fetchArray();
if (!$temple) {
    http_response_code(404);
    echo json_encode(['error' => 'Not found']);
    exit;
}

$user_id = (int)($_SESSION['user']['id'] ?? 0);
$balRow = $user_id ? $db->query("SELECT balance FROM user_karma WHERE user_id = ?", $user_id)->fetchArray() : [];
$bal = (int)($balRow['balance'] ?? 0);

$activeRows = $db->query(
    "SELECT action_id, run_at FROM temple_scheduled_tasks
     WHERE temple_id = ? AND status = 'pending' AND run_at > NOW() AND action_id IS NOT NULL",
    (int)$temple['id']
)->fetchAll();

$activity = $db->query(
    "SELECT reason, delta, source, created_at FROM karma_ledger
     WHERE temple_id = ? ORDER BY created_at DESC LIMIT 12",
    (int)$temple['id']
)->fetchAll();

echo json_encode([
    'karma' => $bal,
    'active_tasks' => $activeRows,
    'activity' => $activity,
]);
