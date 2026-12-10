<?php
/**
 * Access checks for the web pages.
 *
 * The decision is separated from the response so it can be tested: the pages
 * call require_role(), which ends the request, while session_role_allowed()
 * just answers yes or no for a given session array.
 */

/**
 * May this session act in one of these designations?
 *
 * An empty $designations list means "any signed-in employee".
 *
 * Both halves are always checked — a signed-in employee session and a
 * matching designation — because the page-by-page guards this replaced did
 * not agree on that. Some tested only employee_id, some never tested
 * user_type, and those pages were correspondingly easier to reach.
 *
 * @param array $session usually $_SESSION
 * @param string[] $designations
 */
function session_role_allowed(array $session, array $designations = []): bool
{
    if (($session['user_type'] ?? '') !== 'employee') {
        return false;
    }
    if (!isset($session['employee_id'])) {
        return false;
    }
    if ($designations === []) {
        return true;
    }
    return in_array($session['designation'] ?? '', $designations, true);
}

/** Is this a signed-in company (admin) session rather than an employee one? */
function session_is_company(array $session): bool
{
    return ($session['user_type'] ?? '') === 'company';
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

/** Require a signed-in employee, optionally in one of the given designations. */
function require_role(string ...$designations): void
{
    if (!session_role_allowed($_SESSION ?? [], $designations)) {
        deny_access();
    }
}

/** Require any signed-in employee, whatever their designation. */
function require_login(): void
{
    require_role();
}

/** Require a signed-in company (admin) session. */
function require_company_session(): void
{
    if (!session_is_company($_SESSION ?? [])) {
        deny_access();
    }
}
