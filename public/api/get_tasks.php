<?php
/**
 * Role-scoped task list for the mobile client.
 *
 * The caller's scope comes from the token, never the request:
 *   - company        → every task belonging to that company
 *   - Project Manager→ tasks this manager created
 *   - Team Lead      → tasks delegated to this lead
 *   - Team Member    → tasks this member is assigned to
 *
 * Each row carries the people attached to it and its checkpoint progress, so the
 * client renders a task list without a second round trip.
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

// Tenancy: a task belongs to a company through the employees attached to it.
$where  = "? IN (pm.company_id, tl.company_id, m1.company_id, m2.company_id, m3.company_id)";
$params = [$company_id];

if (!$isCompany) {
    switch ($designation) {
        case 'Project Manager':
            $where .= " AND t.assigned_by = ?";
            $params[] = $employee_id;
            break;
        case 'Team Lead':
            $where .= " AND t.team_lead_id = ?";
            $params[] = $employee_id;
            break;
        case 'Team Member':
            $where .= " AND ? IN (t.tm1, t.tm2, t.tm3)";
            $params[] = $employee_id;
            break;
        default:
            api_error('This view is not available for your role.', 403);
    }
}

try {
    $sql = "SELECT t.task_id, t.title, t.task_description, t.due_date,
                   t.task_priority, t.task_status, t.completion_date, t.created_date,
                   tl.employee_name AS team_lead_name,
                   pm.employee_name AS assigned_by_name,
                   m1.employee_name AS tm1_name,
                   m2.employee_name AS tm2_name,
                   m3.employee_name AS tm3_name,
                   (SELECT COUNT(*) FROM checkpoints c WHERE c.task_id = t.task_id) AS checkpoint_total,
                   (SELECT COUNT(*) FROM checkpoints c WHERE c.task_id = t.task_id AND c.status = 'Completed') AS checkpoint_done
            FROM tasks t
            LEFT JOIN employees pm ON t.assigned_by  = pm.employee_id
            LEFT JOIN employees tl ON t.team_lead_id = tl.employee_id
            LEFT JOIN employees m1 ON t.tm1 = m1.employee_id
            LEFT JOIN employees m2 ON t.tm2 = m2.employee_id
            LEFT JOIN employees m3 ON t.tm3 = m3.employee_id
            WHERE $where
            ORDER BY FIELD(t.task_status,'In Progress','Not Started','Completed'),
                     FIELD(t.task_priority,'High','Medium','Low'),
                     t.due_date IS NULL, t.due_date ASC, t.task_id DESC";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    api_error('Could not load tasks.', 500, $e);
}

$today = new DateTimeImmutable('today');
$tasks = [];
foreach ($rows as $r) {
    $members = array_values(array_filter([$r['tm1_name'], $r['tm2_name'], $r['tm3_name']]));
    $overdue = false;
    if (!empty($r['due_date']) && $r['task_status'] !== 'Completed') {
        $overdue = (new DateTimeImmutable($r['due_date'])) < $today;
    }
    $total = (int) $r['checkpoint_total'];
    $done  = (int) $r['checkpoint_done'];

    $tasks[] = [
        'task_id'          => (int) $r['task_id'],
        'title'            => $r['title'],
        'task_description' => $r['task_description'],
        'due_date'         => $r['due_date'],
        'task_priority'    => $r['task_priority'],
        'task_status'      => $r['task_status'],
        'completion_date'  => $r['completion_date'],
        'team_lead_name'   => $r['team_lead_name'],
        'assigned_by_name' => $r['assigned_by_name'],
        'members'          => $members,
        'checkpoint_total' => $total,
        'checkpoint_done'  => $done,
        'progress'         => $total > 0 ? round($done / $total * 100) : null,
        'is_overdue'       => $overdue,
    ];
}

api_respond(['status' => 'success', 'scope' => $isCompany ? 'company' : $designation, 'tasks' => $tasks]);
