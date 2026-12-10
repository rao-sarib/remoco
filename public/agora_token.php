<?php
/**
 * Agora credentials for a chat's video call (web session).
 *
 * The token used to be printed into every chat page, so anyone who could load
 * the page — or read its source — held a long-lived credential for the whole
 * project. It is now issued here, only to a signed-in employee who is a
 * participant of the chat being joined.
 */
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/agora.php';

header('Content-Type: application/json; charset=utf-8');

require_login();

$chat_id = (int) ($_GET['chat_id'] ?? 0);
if ($chat_id <= 0) {
    http_response_code(400);
    echo json_encode(['status' => 'error', 'message' => 'Missing chat_id.']);
    exit;
}

$employee_id = (int) $_SESSION['employee_id'];

require_once __DIR__ . '/../includes/db_connect.php';
if (!chat_participant($conn, $chat_id, $employee_id)) {
    http_response_code(404);
    echo json_encode(['status' => 'error', 'message' => 'Chat not found']);
    exit;
}

try {
    $creds = agora_credentials('chat_' . $chat_id, $employee_id);
} catch (RuntimeException $e) {
    error_log('[remoco] agora: ' . $e->getMessage());
    http_response_code(503);
    echo json_encode(['status' => 'error', 'message' => 'Video calling is unavailable.']);
    exit;
}

echo json_encode(['status' => 'success'] + $creds);
