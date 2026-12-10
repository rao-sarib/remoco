<?php
/**
 * Shared files for a chat. The caller must be a participant of that chat.
 */
require_once __DIR__ . '/_bootstrap.php';

$claims = require_employee();
$employee_id = (int) $claims['sub'];

$chat_id = isset($_GET['chat_id']) ? (int) $_GET['chat_id'] : 0;
if (!$chat_id) {
    api_error('Missing chat_id parameter.');
}

try {
    require_chat_participant($pdo, $chat_id, $employee_id);

    // file_path is the on-disk name and is deliberately not returned:
    // clients fetch through download.php, which re-checks membership.
    $stmt = $pdo->prepare("SELECT file_id, file_name, uploaded_by
                           FROM shared_files WHERE chat_id = ?");
    $stmt->execute([$chat_id]);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $files = [];
    foreach ($rows as $row) {
        $files[] = [
            'id'          => (int) $row['file_id'],
            'file_name'   => $row['file_name'],
            'uploaded_by' => (int) $row['uploaded_by'],
            'path'        => 'download.php?file_id=' . (int) $row['file_id'],
        ];
    }
} catch (PDOException $e) {
    api_error('Could not load files.', 500, $e);
}

api_respond(['status' => 'success', 'files' => $files]);
