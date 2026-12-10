<?php
/**
 * Loader for database/schema.sql.
 *
 * The schema used to be written out by hand in four places. This reads the one
 * file instead, so there is nothing left to drift.
 */

/** Absolute path of the schema file. */
function schema_path(): string
{
    return dirname(__DIR__) . '/database/schema.sql';
}

/**
 * The schema as individual statements, comments and blank lines removed.
 *
 * PDO::exec() runs one statement at a time, so the file is split rather than
 * sent whole. Splitting on a semicolon at end of line is enough here because
 * the schema holds no stored routines and no semicolons inside string
 * literals — a constraint worth keeping if the file grows.
 *
 * @return string[]
 * @throws RuntimeException when the file is missing or unreadable.
 */
function schema_statements(): array
{
    $path = schema_path();
    $sql = @file_get_contents($path);
    if ($sql === false) {
        throw new RuntimeException('Cannot read the schema file at ' . $path);
    }

    // Strip whole-line SQL comments; none appear mid-statement.
    $sql = preg_replace('/^\s*--.*$/m', '', $sql);

    $statements = [];
    foreach (preg_split('/;\s*$/m', (string) $sql) as $chunk) {
        $chunk = trim((string) $chunk);
        if ($chunk !== '') {
            $statements[] = $chunk;
        }
    }
    return $statements;
}

/**
 * Create the database if absent, then apply every statement in the schema.
 *
 * Every statement is CREATE TABLE IF NOT EXISTS, so this is safe to run
 * against a database that already exists: it adds what is missing and leaves
 * the rest alone. It never migrates and never drops.
 *
 * The database name is interpolated because it cannot be a bound parameter.
 * It comes from configuration, never from a request, and is backquoted.
 */
function schema_apply(PDO $pdo, ?string $dbname = null): void
{
    if ($dbname !== null && $dbname !== '') {
        if (!preg_match('/^[A-Za-z0-9_]+$/', $dbname)) {
            throw new RuntimeException('Refusing to use an unexpected database name.');
        }
        $pdo->exec("CREATE DATABASE IF NOT EXISTS `{$dbname}` DEFAULT CHARSET=utf8mb4");
        $pdo->exec("USE `{$dbname}`");
    }

    foreach (schema_statements() as $statement) {
        $pdo->exec($statement);
    }
}
