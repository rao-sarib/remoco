<?php
/**
 * Upload a file into a chat.
 *
 * The caller must be a participant of that chat, and the uploader is the
 * token's employee id, never a client-supplied value. Validation and storage
 * are shared with the web endpoint — see includes/uploads.php.
 *
 * The response returns a download URL rather than a direct path: files are
 * stored outside the web root and served only through download.php, which
 * re-checks chat membership on every fetch.
 */
require_once __DIR__ . '/_bootstrap.php';
require_once __DIR__ . '/../../includes/uploads.php';

$claims = require_employee();
$employee_id = (int) $claims['sub'];

if (!isset($_POST['chat_id']) || !isset($_FILES['file'])) {
    api_error('Missing chat_id or file.');
}

$chat_id = (int) $_POST['chat_id'];
require_chat_participant($pdo, $chat_id, $employee_id);

$file = $_FILES['file'];
$problem = upload_validation_error($file);
if ($problem !== null) {
    api_error($problem);
}

$display = upload_display_name((string) $file['name']);
try {
    $stored = upload_store($file);
} catch (RuntimeException $e) {
    api_error('Could not store the file.', 500, $e);
}

try {
    $stmt = $pdo->prepare("INSERT INTO shared_files (chat_id, file_name, file_path, uploaded_by)
                           VALUES (?, ?, ?, ?)");
    $stmt->execute([$chat_id, $display, $stored, $employee_id]);
    $file_id = (int) $pdo->lastInsertId();
} catch (PDOException $e) {
    upload_discard($stored);   // roll the stored file back if the row fails
    api_error('Could not record the file.', 500, $e);
}

// A URL back to this api directory, derived from the request so it resolves
// wherever the API is served.
$scheme = (!empty($_SERVER['HTTPS']) && strtolower($_SERVER['HTTPS']) !== 'off') ? 'https' : 'http';
$host   = $_SERVER['HTTP_HOST'] ?? 'localhost';
$dir    = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/api/file_upload.php')), '/');
$fileUrl = $scheme . '://' . $host . $dir . '/download.php?file_id=' . $file_id;

api_respond([
    'status'  => 'success',
    'message' => 'File uploaded successfully',
    'file'    => [
        'id'          => $file_id,
        'name'        => $display,
        'path'        => $fileUrl,
        'uploaded_by' => $employee_id,
    ],
]);
