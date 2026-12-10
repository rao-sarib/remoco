<?php
/**
 * Shared upload validation and storage.
 *
 * public/file_upload.php (session, mysqli) and public/api/file_upload.php
 * (bearer token, PDO) had near-identical copies of this logic that had already
 * drifted apart — different allowlists, different sanitising, different size
 * handling. The rules live here once so a fix applies to both; the database
 * write stays in each endpoint, since the two use different drivers.
 *
 * Files are stored OUTSIDE the web root. Previously they landed in
 * public/uploads/ and public/api/uploads/, so anyone who guessed or was given
 * a URL could fetch any file without being a participant of the chat it
 * belonged to. They are now served only through download.php, which checks
 * membership first.
 */

/** Largest accepted upload, in bytes. */
const UPLOAD_MAX_BYTES = 10 * 1024 * 1024;

/**
 * Accepted extensions mapped to the MIME types finfo may report for them.
 *
 * The extension alone is not trusted: a .png that is really a PHP script would
 * pass an extension check. The stored file is given a random name with no
 * executable extension and lives outside the web root, so even a mislabelled
 * file cannot be run — the MIME check is the second of those three defences.
 */
const UPLOAD_ALLOWED_TYPES = [
    'jpg'  => ['image/jpeg'],
    'jpeg' => ['image/jpeg'],
    'png'  => ['image/png'],
    'gif'  => ['image/gif'],
    'pdf'  => ['application/pdf'],
    'txt'  => ['text/plain'],
    'csv'  => ['text/plain', 'text/csv', 'application/csv'],
    'doc'  => ['application/msword', 'application/CDFV2'],
    'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip'],
    'xls'  => ['application/vnd.ms-excel', 'application/CDFV2'],
    'xlsx' => ['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'application/zip'],
    'ppt'  => ['application/vnd.ms-powerpoint', 'application/CDFV2'],
    'pptx' => ['application/vnd.openxmlformats-officedocument.presentationml.presentation', 'application/zip'],
    'zip'  => ['application/zip'],
];

/**
 * Absolute path of the directory uploads are stored in.
 *
 * Outside the web root by design. Override with REMOCO_UPLOAD_DIR when the
 * deployment puts it elsewhere (a shared disk, for example).
 */
function upload_storage_dir(): string
{
    $configured = getenv('REMOCO_UPLOAD_DIR');
    $dir = ($configured !== false && trim($configured) !== '')
        ? rtrim(trim($configured), '/\\')
        : dirname(__DIR__) . '/storage/uploads';

    if (!is_dir($dir)) {
        mkdir($dir, 0750, true);
    }
    return $dir;
}

/**
 * Check one entry of $_FILES. Returns a message to show the user, or null when
 * the file is acceptable.
 *
 * Returning the reason rather than echoing it keeps this usable from both the
 * JSON endpoints and the tests.
 */
function upload_validation_error(array $file): ?string
{
    $error = $file['error'] ?? UPLOAD_ERR_NO_FILE;
    if ($error === UPLOAD_ERR_INI_SIZE || $error === UPLOAD_ERR_FORM_SIZE) {
        return 'File is too large (10 MB maximum).';
    }
    if ($error !== UPLOAD_ERR_OK) {
        return 'File upload failed.';
    }
    if (($file['size'] ?? 0) <= 0) {
        return 'File is empty.';
    }
    if (($file['size'] ?? 0) > UPLOAD_MAX_BYTES) {
        return 'File is too large (10 MB maximum).';
    }

    $ext = strtolower(pathinfo((string) ($file['name'] ?? ''), PATHINFO_EXTENSION));
    if ($ext === '' || !array_key_exists($ext, UPLOAD_ALLOWED_TYPES)) {
        return 'File type not allowed.';
    }

    // What the bytes actually are, not what the name claims.
    $tmp = $file['tmp_name'] ?? '';
    if ($tmp === '' || !is_readable($tmp)) {
        return 'File upload failed.';
    }
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    // Silenced because the false return is handled on the next line: an
    // unreadable or malformed path should be refused, not warned about into
    // whatever the response happens to be.
    $detected = @$finfo->file($tmp);
    if ($detected === false || !in_array($detected, UPLOAD_ALLOWED_TYPES[$ext], true)) {
        return 'File contents do not match its extension.';
    }

    return null;
}

/**
 * The name a validated upload is stored under.
 *
 * Random, so one chat's files cannot be enumerated from another's, and the
 * uploader's original filename never reaches the filesystem. The extension is
 * kept only so downloads carry a sensible type.
 */
function upload_stored_name(string $original_name): string
{
    $ext = strtolower(pathinfo($original_name, PATHINFO_EXTENSION));
    if (!array_key_exists($ext, UPLOAD_ALLOWED_TYPES)) {
        $ext = 'bin';
    }
    return bin2hex(random_bytes(16)) . '.' . $ext;
}

/**
 * The original filename, reduced to something safe to store and redisplay.
 * Kept for showing in the UI only; it is never used as a path.
 */
function upload_display_name(string $original_name): string
{
    $clean = preg_replace('/[^A-Za-z0-9._-]/', '_', basename($original_name));
    $clean = ltrim((string) $clean, '.');
    if ($clean === '') {
        $clean = 'file';
    }
    return substr($clean, 0, 120);
}

/**
 * Move a validated upload into storage. Returns the stored name.
 *
 * @throws RuntimeException when the file cannot be stored.
 */
function upload_store(array $file): string
{
    $stored = upload_stored_name((string) ($file['name'] ?? ''));
    $target = upload_storage_dir() . DIRECTORY_SEPARATOR . $stored;

    // move_uploaded_file also confirms the file really came from an upload.
    if (!move_uploaded_file($file['tmp_name'], $target)) {
        throw new RuntimeException('Could not store the uploaded file.');
    }
    chmod($target, 0640);
    return $stored;
}

/**
 * Remove a stored file, ignoring one that is already gone. Used to roll back
 * when the database row fails after the bytes have landed.
 */
function upload_discard(string $stored_name): void
{
    $path = upload_path($stored_name);
    if ($path !== null && is_file($path)) {
        @unlink($path);
    }
}

/**
 * Absolute path of a stored file, or null if the name is not one we wrote.
 *
 * The name must look exactly like upload_stored_name() output. That rejects
 * "../../includes/api_config.php" and anything else aimed outside storage,
 * which matters because the name reaching download.php comes from the
 * database and the database is reachable by every endpoint.
 */
function upload_path(string $stored_name): ?string
{
    if (!preg_match('/^[a-f0-9]{32}\.[a-z0-9]{1,5}$/', $stored_name)) {
        return null;
    }
    return upload_storage_dir() . DIRECTORY_SEPARATOR . $stored_name;
}

/**
 * Stream a stored file to the client as an attachment.
 *
 * The caller is responsible for having checked that this person may see it.
 */
function upload_stream(string $stored_name, string $display_name): void
{
    $path = upload_path($stored_name);
    if ($path === null || !is_file($path)) {
        http_response_code(404);
        header('Content-Type: text/plain; charset=utf-8');
        echo 'File not found.';
        exit;
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($path) ?: 'application/octet-stream';

    // Always an attachment, and nosniff: a stored file is never rendered in
    // the browser, so a crafted upload cannot execute in another user's page.
    header('Content-Type: ' . $mime);
    header('Content-Length: ' . (string) filesize($path));
    header('Content-Disposition: attachment; filename="' . upload_display_name($display_name) . '"');
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: private, no-store');
    readfile($path);
    exit;
}
