<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/projects_repo.php';

function allocation_create(int $projectId, float $amount, ?string $note, int $adminId): int
{
    $stmt = db()->prepare(
        'INSERT INTO allocations (project_id, amount, note, allocated_by)
         VALUES (?, ?, ?, ?)'
    );
    $stmt->execute([$projectId, $amount, $note, $adminId]);
    return (int)db()->lastInsertId();
}

function allocations_for_project(int $projectId): array
{
    $stmt = db()->prepare(
        'SELECT a.*, u.full_name AS admin_name
         FROM allocations a
         JOIN users u ON u.id = a.allocated_by
         WHERE a.project_id = ?
         ORDER BY a.created_at DESC'
    );
    $stmt->execute([$projectId]);
    return $stmt->fetchAll();
}

function allocations_total(): float
{
    return (float)db()->query('SELECT COALESCE(SUM(amount),0) FROM allocations')->fetchColumn();
}

/**
 * Central Fund position:
 *   total_in     = verified contributions to general fund
 *   total_out    = all allocations (money moved into projects)
 *   available    = total_in - total_out
 *
 * Also returns project-scoped contribution totals for clarity.
 */
function central_fund_position(): array
{
    $pdo = db();

    // Money IN
    $totalIn          = central_fund_total();       // verified general contributions only
    $totalRepaid      = (float)$pdo->query(
        'SELECT COALESCE(SUM(amount),0) FROM loan_repayments WHERE status = "verified"'
    )->fetchColumn();
    $totalSurplus     = surplus_transferred_total();// surplus moved from projects

    // Money OUT
    $totalAllocated = allocations_total();
    $totalOutLoans  = (float)$pdo->query(
        'SELECT COALESCE(SUM(amount),0) FROM loans WHERE status = "repaying"'
    )->fetchColumn();

    // Available = IN − OUT
    $available = $totalIn + $totalRepaid + $totalSurplus - $totalAllocated - $totalOutLoans;

    return [
        'total_in'          => $totalIn,
        'total_repaid'      => $totalRepaid,
        'total_surplus'     => $totalSurplus,
        'total_out'         => $totalAllocated,
        'total_out_loans'   => $totalOutLoans,
        'available'         => $available,
        'project_contrib'   => project_contributions_total(),
    ];
}