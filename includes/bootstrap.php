<?php
/**
 * Shared bootstrap for the web pages.
 *
 * Before this existed, each page opened its own PDO connection and wrote its
 * own copy of the access check. Twenty-eight connections and fourteen guards,
 * all slightly different: some set ERRMODE_EXCEPTION and some did not, none
 * set a charset, and the guards disagreed about whether to check
 * $_SESSION['employee_id'] as well as the designation. A page that got its
 * copy wrong failed open, and fixing one copy fixed only that page.
 *
 * Requiring this file gives a page three things:
 *
 *   1. the session, already started and hardened (via session_bootstrap.php),
 *   2. $pdo — one connection, ERRMODE_EXCEPTION, utf8mb4,
 *   3. require_role() / require_login() / require_company() guards.
 *
 * Requiring it more than once in a request is safe.
 */

require_once __DIR__ . '/session_bootstrap.php';
require_once __DIR__ . '/config.php';

/**
 * The shared database connection, opened once per request.
 *
 * ERRMODE_EXCEPTION so a failed statement raises instead of returning false
 * and letting the page carry on with bad data. utf8mb4 so names and messages
 * outside the BMP round-trip; without it MySQL assumes the server default,
 * which on a stock install mangles them.
 */
function db(): PDO
{
    static $pdo = null;
    if ($pdo !== null) {
        return $pdo;
    }

    global $host, $username, $password, $dbname;
    try {
        $pdo = new PDO(
            "mysql:host={$host};dbname={$dbname};charset=utf8mb4",
            $username,
            $password,
            [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
            ]
        );
    } catch (PDOException $e) {
        // The reason goes to the log; the visitor gets nothing that describes
        // the server, since a connection error can name the host and user.
        error_log('[remoco] database connection failed: ' . $e->getMessage());
        http_response_code(503);
        die('Database connection error. Please try again later.');
    }

    return $pdo;
}

/**
 * The shared connection, or null when the database is unreachable.
 *
 * For pages that must still render without it — the public landing page says
 * so in the console rather than showing a 503. Everything else should use
 * db(), which fails loudly.
 */
function db_optional(): ?PDO
{
    global $host, $username, $password, $dbname;
    try {
        return new PDO(
            "mysql:host={$host};dbname={$dbname};charset=utf8mb4",
            $username,
            $password,
            [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
            ]
        );
    } catch (PDOException $e) {
        error_log('[remoco] database unavailable: ' . $e->getMessage());
        return null;
    }
}

/**
 * Refuse the request with the generic message the pages have always used.
 *
 * The 403 is new: die() alone answered 200, so a denied page looked like a
 * successful one to anything reading the status rather than the body. The
 * visible text is unchanged.
 */
function deny_access(): void
{
    http_response_code(403);
    die('Access denied');
}

/** True when someone is signed in as an employee. */
function is_employee_session(): bool
{
    return ($_SESSION['user_type'] ?? '') === 'employee'
        && isset($_SESSION['employee_id']);
}

/**
 * Require a signed-in employee, optionally in one of the given designations.
 *
 * require_role() with no arguments means "any signed-in employee".
 * require_role('Team Lead') means that designation only.
 * require_role('Team Lead', 'Project Manager') means either.
 *
 * Both halves are always checked — a signed-in session and a matching
 * designation — because some of the replaced guards tested only one.
 */
function require_role(string ...$designations): void
{
    if (!is_employee_session()) {
        deny_access();
    }
    if ($designations !== []
        && !in_array($_SESSION['designation'] ?? '', $designations, true)) {
        deny_access();
    }
}

/** Require any signed-in employee, whatever their designation. */
function require_login(): void
{
    require_role();
}

/** Require a signed-in company (admin) session rather than an employee one. */
function require_company_session(): void
{
    if (($_SESSION['user_type'] ?? '') !== 'company') {
        deny_access();
    }
}
