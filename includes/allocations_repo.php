<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/projects_repo.php';

function allocation_create(int $projectId, float $amount, ?string $note, int $adminId): int
{
    if (!money_amount_is_valid($amount)) {
        throw new InvalidArgumentException('Allocation amount must be positive and use no more than two decimal places.');
    }

    $pdo = db();
    // A named lock serializes central-fund spending across allocations and loan disbursements.
    $lock = $pdo->query("SELECT GET_LOCK('smart_community_central_fund', 10)")->fetchColumn();
    if ((int)$lock !== 1) throw new RuntimeException('Could not secure the central fund. Please retry.');

    try {
        $pdo->beginTransaction();
        $stmt = $pdo->prepare('SELECT status FROM projects WHERE id = ? FOR UPDATE');
        $stmt->execute([$projectId]);
        $project = $stmt->fetch();
        if (!$project) throw new RuntimeException('Project not found.');
        if (!in_array($project['status'], ['open', 'ongoing'], true)) {
            throw new RuntimeException('Funds can only be allocated to open or ongoing projects.');
        }

        $position = central_fund_position();
        if ($position['available'] < 0 || round($amount, 2) > round((float)$position['available'], 2)) {
            throw new RuntimeException('Insufficient central funds. Available: ' . number_format(max(0, $position['available']), 2));
        }

        $stmt = $pdo->prepare(
            'INSERT INTO allocations (project_id, amount, note, allocated_by)
             VALUES (?, ?, ?, ?)'
        );
        $stmt->execute([$projectId, $amount, $note, $adminId]);
        $id = (int)$pdo->lastInsertId();
        $pdo->commit();
        return $id;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    } finally {
        $pdo->query("SELECT RELEASE_LOCK('smart_community_central_fund')");
    }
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
    
    // A disbursed principal remains out of the fund through repayment, completion, or default.
    $totalOutLoans  = (float)$pdo->query(
        'SELECT COALESCE(SUM(amount),0) FROM loans WHERE status IN ("disbursed", "repaying", "completed", "defaulted")'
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
