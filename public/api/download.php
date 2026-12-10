<?php
/**
 * Download a shared file (mobile API, bearer token).
 *
 * The web app has its own download.php, which authenticates by session; this
 * one authenticates by token. Both confirm the caller is a participant of the
 * chat the file belongs to before streaming, and both read from the shared
 * storage directory outside the web root.
 */
require_once __DIR__ . '/_bootstrap.php';
require_once __DIR__ . '/../../includes/uploads.php';

$claims = require_employee();
$employee_id = (int) $claims['sub'];

$file_id = isset($_GET['file_id']) ? (int) $_GET['file_id'] : 0;
if ($file_id <= 0) {
    api_error('Missing file_id parameter.');
}

try {
    $stmt = $pdo->prepare(
        "SELECT chat_id, file_name, file_path FROM shared_files WHERE file_id = ?"
    );
    $stmt->execute([$file_id]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    api_error('Could not load the file.', 500, $e);
}

if (!$row) {
    api_error('File not found.', 404);
}

// Answers 404 for a chat the caller is not in, so this cannot be used to
// probe which file ids exist.
require_chat_participant($pdo, (int) $row['chat_id'], $employee_id);

// Leaves JSON behind: from here the response is the file itself.
header_remove('Content-Type');
upload_stream((string) $row['file_path'], (string) $row['file_name']);
