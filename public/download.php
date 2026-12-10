<?php
/**
 * Download a shared file (web session).
 *
 * Files used to sit in public/uploads/ and be linked directly, so the URL was
 * the only thing standing between an outsider and the contents. They now live
 * outside the web root and are served only here, after confirming the signed-in
 * employee is a participant of the chat the file belongs to.
 *
 * The check is on the chat recorded against the file, not on anything the
 * caller sends, so changing file_id cannot reach another chat's files.
 */
require_once __DIR__ . '/../includes/db_connect.php';
require_once __DIR__ . '/../includes/uploads.php';

$file_id = (int) ($_GET['file_id'] ?? 0);
if ($file_id <= 0) {
    http_response_code(400);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Missing file_id.';
    exit;
}

$stmt = $conn->prepare(
    "SELECT chat_id, file_name, file_path FROM shared_files WHERE file_id = ?"
);
$stmt->bind_param("i", $file_id);
$stmt->execute();
$row = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$row) {
    // Same answer as "not yours", so the two cannot be told apart.
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'File not found.';
    exit;
}

if (!chat_participant($conn, (int) $row['chat_id'], (int) $_SESSION['employee_id'])) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'File not found.';
    exit;
}

upload_stream((string) $row['file_path'], (string) $row['file_name']);
