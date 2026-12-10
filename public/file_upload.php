<?php
/**
 * Upload a file into a chat (web session).
 *
 * Validation and storage are shared with the mobile API endpoint — see
 * includes/uploads.php. Only the database write differs, because this side
 * uses mysqli and the API side uses PDO.
 *
 * Files are stored outside the web root and are reachable only through
 * download.php, which re-checks chat membership on every fetch.
 */
require_once __DIR__ . '/../includes/db_connect.php';
require_once __DIR__ . '/../includes/uploads.php';

header('Content-Type: application/json');

function upload_fail(string $message, int $status = 400): void
{
    http_response_code($status);
    echo json_encode(['status' => 'error', 'message' => $message]);
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    upload_fail('Invalid request method.', 405);
}

csrf_require_json();

$chat_id = (int) ($_POST['chat_id'] ?? 0);
$user_id = (int) $_SESSION['employee_id'];

// Only participants of this chat may upload into it.
require_chat_participant($conn, $chat_id);

if (!isset($_FILES['file'])) {
    upload_fail('No file was received.');
}

$file = $_FILES['file'];
$problem = upload_validation_error($file);
if ($problem !== null) {
    upload_fail($problem);
}

$display = upload_display_name((string) $file['name']);
try {
    $stored = upload_store($file);
} catch (RuntimeException $e) {
    error_log('[remoco] upload failed: ' . $e->getMessage());
    upload_fail('Could not store the file.', 500);
}

$stmt = $conn->prepare(
    "INSERT INTO shared_files (chat_id, uploaded_by, file_name, file_path)
     VALUES (?, ?, ?, ?)"
);
$stmt->bind_param("iiss", $chat_id, $user_id, $display, $stored);

if (!$stmt->execute()) {
    upload_discard($stored);   // roll back the bytes if the row fails
    error_log('[remoco] could not record upload: ' . $stmt->error);
    upload_fail('Could not record the file.', 500);
}

$file_id = (int) $stmt->insert_id;
$stmt->close();

echo json_encode([
    'status' => 'success',
    'file'   => [
        'id'   => $file_id,
        'name' => $display,
        'path' => 'download.php?file_id=' . $file_id,
    ],
]);
