<?php
/**
 * At-risk work for the mobile client.
 *
 * Four derived buckets, scoped by the caller's token: work already overdue,
 * work falling due inside an adjustable horizon, high-priority work nobody has
 * started, and tasks with no Team Member attached.
 */
require_once __DIR__ . '/_bootstrap.php';

$claims     = require_auth();
$company_id = caller_company($claims);
if ($company_id === '') {
    api_error('Your account is not attached to a company.', 403);
}

$isCompany   = ($claims['type'] ?? '') === 'company';
$employee_id = $isCompany ? 0 : (int) $claims['sub'];
$designation = (string) ($claims['designation'] ?? '');

// Horizon for "due soon", in days. Clamped so the query stays sane.
$horizon = isset($_GET['days']) ? (int) $_GET['days'] : 7;
$horizon = max(1, min(90, $horizon));

$where  = "? IN (pm.company_id, tl.company_id, m1.company_id, m2.company_id, m3.company_id)";
$params = [$company_id];

if (!$isCompany) {
    switch ($designation) {
        case 'Project Manager':
            $where .= " AND t.assigned_by = ?";   $params[] = $employee_id; break;
        case 'Team Lead':
            $where .= " AND t.team_lead_id = ?";  $params[] = $employee_id; break;
        case 'Team Member':
            $where .= " AND ? IN (t.tm1, t.tm2, t.tm3)"; $params[] = $employee_id; break;
        default:
            api_error('This view is not available for your role.', 403);
    }
}

$select = "SELECT t.task_id, t.title, t.due_date, t.task_priority, t.task_status,
                  tl.employee_name AS team_lead_name
           FROM tasks t
           LEFT JOIN employees pm ON t.assigned_by  = pm.employee_id
           LEFT JOIN employees tl ON t.team_lead_id = tl.employee_id
           LEFT JOIN employees m1 ON t.tm1 = m1.employee_id
           LEFT JOIN employees m2 ON t.tm2 = m2.employee_id
           LEFT JOIN employees m3 ON t.tm3 = m3.employee_id
           WHERE $where";

/** Run one bucket and return its rows. */
function bucket(PDO $pdo, string $sql, array $params): array
{
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return array_map(static fn($r) => [
        'task_id'        => (int) $r['task_id'],
        'title'          => $r['title'],
        'due_date'       => $r['due_date'],
        'task_priority'  => $r['task_priority'],
        'task_status'    => $r['task_status'],
        'team_lead_name' => $r['team_lead_name'],
    ], $stmt->fetchAll(PDO::FETCH_ASSOC));
}

try {
    $overdue = bucket(
        $pdo,
        "$select AND t.due_date IS NOT NULL AND t.due_date < CURDATE()
                AND t.task_status <> 'Completed'
         ORDER BY t.due_date ASC",
        $params
    );

    $dueSoon = bucket(
        $pdo,
        "$select AND t.due_date IS NOT NULL
                AND t.due_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL $horizon DAY)
                AND t.task_status <> 'Completed'
         ORDER BY t.due_date ASC",
        $params
    );

    $unstartedHigh = bucket(
        $pdo,
        "$select AND t.task_priority = 'High' AND t.task_status = 'Not Started'
         ORDER BY t.due_date IS NULL, t.due_date ASC",
        $params
    );

    $unassigned = bucket(
        $pdo,
        "$select AND t.tm1 IS NULL AND t.tm2 IS NULL AND t.tm3 IS NULL
                AND t.task_status <> 'Completed'
         ORDER BY t.due_date IS NULL, t.due_date ASC",
        $params
    );
} catch (PDOException $e) {
    api_error('Could not load alerts.', 500, $e);
}

api_respond([
    'status'  => 'success',
    'scope'   => $isCompany ? 'company' : $designation,
    'horizon' => $horizon,
    'alerts'  => [
        'overdue'         => $overdue,
        'due_soon'        => $dueSoon,
        'unstarted_high'  => $unstartedHigh,
        'unassigned'      => $unassigned,
    ],
    'counts' => [
        'overdue'        => count($overdue),
        'due_soon'       => count($dueSoon),
        'unstarted_high' => count($unstartedHigh),
        'unassigned'     => count($unassigned),
    ],
]);
