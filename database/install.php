<?php
/**
 * Create the REMOCO database and tables. Run once, from the command line:
 *
 *     php database/install.php
 *
 * Installing used to happen over HTTP — public/api/initialize.php answered to
 * anyone, and public/main.php ran the whole schema on every visit to the site
 * root. Neither needed a login, so an unauthenticated request could create a
 * database on the server. Installing is a deployment step, so it lives here
 * and refuses to run from a web request.
 *
 * Safe to run again: every statement is CREATE ... IF NOT EXISTS, so it adds
 * what is missing and leaves existing tables and their data alone. It never
 * migrates and never drops.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    header('Content-Type: text/plain; charset=utf-8');
    echo "This installer runs from the command line only.\n";
    exit(1);
}

require_once __DIR__ . '/../includes/schema.php';

$configs = [
    __DIR__ . '/../includes/config.php',
    __DIR__ . '/../includes/api_config.php',
];
$loaded = null;
foreach ($configs as $candidate) {
    if (is_file($candidate)) {
        require_once $candidate;
        $loaded = $candidate;
        break;
    }
}
if ($loaded === null) {
    fwrite(STDERR, "No configuration found. Copy includes/config.example.php to\n"
        . "includes/config.php and fill it in, then run this again.\n");
    exit(1);
}

/** @var string $host @var string $username @var string $password @var string $dbname */
fwrite(STDOUT, "Using {$loaded}\n");
fwrite(STDOUT, "Installing schema into '{$dbname}' on {$host}\n");

try {
    // No dbname in the DSN: the database may not exist yet.
    $pdo = new PDO(
        "mysql:host={$host}",
        $username,
        $password,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );
    schema_apply($pdo, $dbname);
} catch (Throwable $e) {
    fwrite(STDERR, "Install failed: " . $e->getMessage() . "\n");
    exit(1);
}

$count = count(schema_statements());
fwrite(STDOUT, "Applied {$count} statements. Database ready.\n");
exit(0);
