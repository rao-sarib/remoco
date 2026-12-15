<?php
/**
 * Role-scoped analytics for the mobile client.
 *
 * Mirrors the web client's reporting: status and priority distribution, the
 * completion rate, overdue work, delivery broken down by Team Lead, and — for a
 * company token — workforce composition. Scope is derived from the token.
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

$joins = "FROM tasks t
          LEFT JOIN employees pm ON t.assigned_by  = pm.employee_id
          LEFT JOIN employees tl ON t.team_lead_id = tl.employee_id
          LEFT JOIN employees m1 ON t.tm1 = m1.employee_id
          LEFT JOIN employees m2 ON t.tm2 = m2.employee_id
          LEFT JOIN employees m3 ON t.tm3 = m3.employee_id";

try {
    // Headline counts, status split, priority split, overdue — one pass.
    $stmt = $pdo->prepare(
        "SELECT
            COUNT(*) AS total,
            SUM(t.task_status = 'Not Started') AS not_started,
            SUM(t.task_status = 'In Progress') AS in_progress,
            SUM(t.task_status = 'Completed')   AS completed,
            SUM(t.task_priority = 'High')      AS high,
            SUM(t.task_priority = 'Medium')    AS medium,
            SUM(t.task_priority = 'Low')       AS low,
            SUM(t.due_date IS NOT NULL AND t.due_date < CURDATE() AND t.task_status <> 'Completed') AS overdue,
            SUM(t.due_date IS NOT NULL AND t.due_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 7 DAY)
                AND t.task_status <> 'Completed') AS due_this_week
         $joins WHERE $where"
    );
    $stmt->execute($params);
    $s = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];

    // Delivery by Team Lead.
    $stmt = $pdo->prepare(
        "SELECT COALESCE(tl.employee_name,'Unassigned') AS lead_name,
                COUNT(*) AS total,
                SUM(t.task_status = 'Completed')   AS completed,
                SUM(t.task_status = 'In Progress') AS in_progress,
                SUM(t.task_status = 'Not Started') AS not_started
         $joins WHERE $where
         GROUP BY COALESCE(tl.employee_name,'Unassigned')
         ORDER BY total DESC, lead_name ASC"
    );
    $stmt->execute($params);
    $byLead = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Checkpoint progress across the scope.
    $stmt = $pdo->prepare(
        "SELECT COUNT(*) AS cp_total,
                SUM(c.status = 'Completed') AS cp_done
         FROM checkpoints c
         WHERE c.task_id IN (SELECT t.task_id $joins WHERE $where)"
    );
    $stmt->execute($params);
    $cp = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];

    // Workforce composition — company scope only.
    $workforce = null;
    if ($isCompany) {
        $stmt = $pdo->prepare(
            "SELECT COUNT(*) AS total,
                    SUM(designation = 'Project Manager') AS project_managers,
                    SUM(designation = 'Team Lead')       AS team_leads,
                    SUM(designation = 'Team Member')     AS team_members
             FROM employees WHERE company_id = ?"
        );
        $stmt->execute([$company_id]);
        $w = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
        $workforce = [
            'total'            => (int) ($w['total'] ?? 0),
            'project_managers' => (int) ($w['project_managers'] ?? 0),
            'team_leads'       => (int) ($w['team_leads'] ?? 0),
            'team_members'     => (int) ($w['team_members'] ?? 0),
        ];
    }
} catch (PDOException $e) {
    api_error('Could not build the report.', 500, $e);
}

$total     = (int) ($s['total'] ?? 0);
$completed = (int) ($s['completed'] ?? 0);
$cpTotal   = (int) ($cp['cp_total'] ?? 0);
$cpDone    = (int) ($cp['cp_done'] ?? 0);

api_respond([
    'status' => 'success',
    'scope'  => $isCompany ? 'company' : $designation,
    'summary' => [
        'total'           => $total,
        'not_started'     => (int) ($s['not_started'] ?? 0),
        'in_progress'     => (int) ($s['in_progress'] ?? 0),
        'completed'       => $completed,
        'completion_rate' => $total > 0 ? round($completed / $total * 100) : 0,
        'overdue'         => (int) ($s['overdue'] ?? 0),
        'due_this_week'   => (int) ($s['due_this_week'] ?? 0),
    ],
    'priority' => [
        'High'   => (int) ($s['high'] ?? 0),
        'Medium' => (int) ($s['medium'] ?? 0),
        'Low'    => (int) ($s['low'] ?? 0),
    ],
    'checkpoints' => [
        'total'    => $cpTotal,
        'done'     => $cpDone,
        'progress' => $cpTotal > 0 ? round($cpDone / $cpTotal * 100) : 0,
    ],
    'by_team_lead' => array_map(static fn($r) => [
        'lead_name'   => $r['lead_name'],
        'total'       => (int) $r['total'],
        'completed'   => (int) $r['completed'],
        'in_progress' => (int) $r['in_progress'],
        'not_started' => (int) $r['not_started'],
    ], $byLead),
    'workforce' => $workforce,
]);
