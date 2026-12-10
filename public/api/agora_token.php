<?php
/**
 * Agora credentials for a chat's video call (mobile API, bearer token).
 *
 * Mirrors public/agora_token.php, authenticating by token instead of session.
 * Both scope the credentials to one channel and one user, and both refuse a
 * caller who is not a participant of the chat.
 */
require_once __DIR__ . '/_bootstrap.php';
require_once __DIR__ . '/../../includes/agora.php';

$claims = require_employee();
$employee_id = (int) $claims['sub'];

$chat_id = isset($_GET['chat_id']) ? (int) $_GET['chat_id'] : 0;
if ($chat_id <= 0) {
    api_error('Missing chat_id parameter.');
}

require_chat_participant($pdo, $chat_id, $employee_id);

try {
    $creds = agora_credentials('chat_' . $chat_id, $employee_id);
} catch (RuntimeException $e) {
    api_error('Video calling is unavailable.', 503, $e);
}

api_respond(['status' => 'success'] + $creds);
