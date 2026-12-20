<?php
require_once __DIR__ . '/../config/db.php';

function projects_all(?string $status = null): array
{
    $sql = 'SELECT p.*, u.full_name AS admin_name
            FROM projects p
            LEFT JOIN users u ON u.id = p.category_admin_id
            WHERE 1=1';
    $args = [];
    if ($status) { $sql .= ' AND p.status = ?'; $args[] = $status; }
    $sql .= ' ORDER BY p.created_at DESC';

    $stmt = db()->prepare($sql);
    $stmt->execute($args);
    return $stmt->fetchAll();
}

function projects_find(int $id): ?array
{
    $stmt = db()->prepare(
        'SELECT p.*, u.full_name AS admin_name, c.full_name AS creator_name
         FROM projects p
         LEFT JOIN users u ON u.id = p.category_admin_id
         LEFT JOIN users c ON c.id = p.created_by
         WHERE p.id = ? LIMIT 1'
    );
    $stmt->execute([$id]);
    return $stmt->fetch() ?: null;
}

function projects_create(array $data): int
{
    if (!money_amount_is_valid($data['target_amount'] ?? null, true)) {
        throw new InvalidArgumentException('Project target must be non-negative and use no more than two decimal places.');
    }
    $stmt = db()->prepare(
        'INSERT INTO projects (title, description, target_amount, status, category_admin_id, created_by)
         VALUES (?, ?, ?, ?, ?, ?)'
    );
    $stmt->execute([
        $data['title'],
        $data['description'] ?? null,
        $data['target_amount'],
        $data['status'] ?? 'open',
        $data['category_admin_id'] ?: null,
        $data['created_by'],
    ]);
    return (int)db()->lastInsertId();
}

function projects_update(int $id, array $data): void
{
    if (!money_amount_is_valid($data['target_amount'] ?? null, true)) {
        throw new InvalidArgumentException('Project target must be non-negative and use no more than two decimal places.');
    }
    $stmt = db()->prepare(
        'UPDATE projects
         SET title = ?, description = ?, target_amount = ?,
             status = ?, category_admin_id = ?
         WHERE id = ?'
    );
    $stmt->execute([
        $data['title'],
        $data['description'] ?? null,
        $data['target_amount'],
        $data['status'],
        $data['category_admin_id'] ?: null,
        $id,
    ]);
}

function project_financials(int $projectId): array
{
    $pdo = db();

    $stmt = $pdo->prepare(
        'SELECT COALESCE(SUM(amount),0) FROM contributions
         WHERE project_id = ? AND status = "verified"'
    );
    $stmt->execute([$projectId]);
    $contributions = (float)$stmt->fetchColumn();

    $stmt = $pdo->prepare(
        'SELECT COALESCE(SUM(amount),0) FROM allocations WHERE project_id = ?'
    );
    $stmt->execute([$projectId]);
    $allocations = (float)$stmt->fetchColumn();

    $stmt = $pdo->prepare(
        'SELECT COALESCE(SUM(amount),0) FROM expenses
         WHERE project_id = ? AND status = "verified"'
    );
    $stmt->execute([$projectId]);
    $expenses = (float)$stmt->fetchColumn();

    // FIX: Subtract surplus transferred so we don't count it twice in the project balance
    $stmt = $pdo->prepare(
        'SELECT COALESCE(SUM(amount),0) FROM project_surplus WHERE project_id = ?'
    );
    $stmt->execute([$projectId]);
    $surplusTransferred = (float)$stmt->fetchColumn();

    return [
        'contributions'       => $contributions,
        'allocations'         => $allocations,
        'expenses'            => $expenses,
        'surplus_transferred' => $surplusTransferred,
        'available'           => $contributions + $allocations - $expenses - $surplusTransferred,
    ];
}

function central_fund_total(): float
{
    $stmt = db()->prepare(
        'SELECT COALESCE(SUM(amount),0) FROM contributions
         WHERE project_id IS NULL AND status = "verified"'
    );
    $stmt->execute();
    return (float)$stmt->fetchColumn();
}

function project_contributions_total(): float
{
    $stmt = db()->prepare(
        'SELECT COALESCE(SUM(amount),0) FROM contributions
         WHERE project_id IS NOT NULL AND status = "verified"'
    );
    $stmt->execute();
    return (float)$stmt->fetchColumn();
}

function surplus_transferred_total(): float
{
    return (float)db()->query(
        'SELECT COALESCE(SUM(amount),0) FROM project_surplus'
    )->fetchColumn();
}

function project_surplus_for_project(int $projectId): array
{
    $stmt = db()->prepare(
        'SELECT ps.*, u.full_name AS admin_name
         FROM project_surplus ps
         JOIN users u ON u.id = ps.recorded_by
         WHERE ps.project_id = ?
         ORDER BY ps.created_at ASC, ps.id ASC'
    );
    $stmt->execute([$projectId]);
    return $stmt->fetchAll();
}

function project_surplus_position(int $projectId): array
{
    $pdo = db();
    $stmt = $pdo->prepare('SELECT target_amount FROM projects WHERE id = ?');
    $stmt->execute([$projectId]);
    $project = $stmt->fetch();
    if (!$project) {
        throw new RuntimeException('Project not found.');
    }

    $stmt = $pdo->prepare(
        'SELECT COALESCE(SUM(amount),0) FROM contributions
         WHERE project_id = ? AND status = "verified"'
    );
    $stmt->execute([$projectId]);
    $raised = (float)$stmt->fetchColumn();

    $stmt = $pdo->prepare(
        'SELECT COALESCE(SUM(amount),0) FROM project_surplus WHERE project_id = ?'
    );
    $stmt->execute([$projectId]);
    $transferred = (float)$stmt->fetchColumn();

    // A target-based surplus is only a ceiling. Actual available project cash is the hard limit.
    $financials = project_financials($projectId);
    $targetSurplus = max(0, $raised - (float)$project['target_amount'] - $transferred);
    $available = min($targetSurplus, max(0, (float)$financials['available']));

    return [
        'raised' => $raised,
        'target' => (float)$project['target_amount'],
        'total_surplus' => max(0, $raised - (float)$project['target_amount']),
        'transferred' => $transferred,
        'available' => $available,
        'project_available' => max(0, (float)$financials['available']),
    ];
}

function surplus_transfer(int $projectId, float $amount, int $userId, ?string $note = null): int
{
    if (!money_amount_is_valid($amount)) {
        throw new InvalidArgumentException('Surplus transfer amount must be positive and use no more than two decimal places.');
    }

    $pdo = db();
    $started = !$pdo->inTransaction();
    if ($started) $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare('SELECT status FROM projects WHERE id = ? FOR UPDATE');
        $stmt->execute([$projectId]);
        $project = $stmt->fetch();
        if (!$project) throw new RuntimeException('Project not found.');
        if (!in_array($project['status'], ['open', 'ongoing'], true)) {
            throw new RuntimeException('Surplus can only be transferred from an open or ongoing project.');
        }

        $position = project_surplus_position($projectId);
        if (round($amount, 2) > round((float)$position['available'], 2)) {
            throw new RuntimeException('Transfer exceeds the available project surplus.');
        }

        $stmt = $pdo->prepare(
            'INSERT INTO project_surplus (project_id, amount, note, recorded_by)
             VALUES (?, ?, ?, ?)'
        );
        $stmt->execute([$projectId, $amount, $note, $userId]);
        $id = (int)$pdo->lastInsertId();
        if ($started) $pdo->commit();
        return $id;
    } catch (Throwable $e) {
        if ($started && $pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}

function project_settle(int $projectId, int $adminId, string $note = ''): array
{
    $pdo = db();
    $pdo->beginTransaction();
    try {
        // Lock the project row so concurrent settlement/transfer attempts serialize.
        $stmt = $pdo->prepare('SELECT status FROM projects WHERE id = ? FOR UPDATE');
        $stmt->execute([$projectId]);
        $project = $stmt->fetch();
        if (!$project) throw new RuntimeException('Project not found.');
        if ($project['status'] === 'completed') {
            throw new RuntimeException('Project has already been settled.');
        }
        if ($project['status'] === 'cancelled') {
            throw new RuntimeException('Cancelled projects cannot be settled.');
        }
        // Pending contributions must be resolved before project settlement.
        $pendingStmt = $pdo->prepare(
            'SELECT COUNT(*) FROM contributions
             WHERE project_id = ? AND status = "pending"'
        );
        $pendingStmt->execute([$projectId]);

        if ((int)$pendingStmt->fetchColumn() > 0) {
            throw new RuntimeException(
                'Project cannot be settled while pending contributions remain. Verify or reject them first.'
            );
        }

        // Recalculate only after acquiring the lock; do not trust page-load totals.
        $fin = project_financials($projectId);
        if ((float)$fin['available'] < -0.001) {
            throw new RuntimeException('Project balance is negative. Reconcile its financial records before settlement.');
        }
        $leftover = max(0, (float)$fin['available']);
        $surplusPos = project_surplus_position($projectId);
        $surplusToReturn = min($leftover, max(0, (float)$surplusPos['available']));
        $remainingToReturn = max(0, $leftover - $surplusToReturn);

        if ($surplusToReturn > 0) {
            $stmt = $pdo->prepare(
                'INSERT INTO project_surplus (project_id, amount, note, recorded_by)
                 VALUES (?, ?, ?, ?)'
            );
            $stmt->execute([$projectId, $surplusToReturn, 'Project Settlement: ' . $note, $adminId]);
        }
        if ($remainingToReturn > 0) {
            // Negative allocation is the existing ledger convention for unused allocation returned centrally.
            $stmt = $pdo->prepare(
                'INSERT INTO allocations (project_id, amount, note, allocated_by)
                 VALUES (?, ?, ?, ?)'
            );
            $stmt->execute([$projectId, -$remainingToReturn, 'Project Settlement Return: ' . $note, $adminId]);
        }

        $stmt = $pdo->prepare('UPDATE projects SET status = "completed" WHERE id = ? AND status <> "completed"');
        $stmt->execute([$projectId]);
        if ($stmt->rowCount() !== 1) throw new RuntimeException('Project settlement could not be completed.');

        $pdo->commit();
        return ['surplus' => $surplusToReturn, 'allocation_returned' => $remainingToReturn];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}

function total_community_money(): array
{
    $pdo = db();
    $generalContrib  = central_fund_total();
    $projectContrib  = project_contributions_total();
    $repaid          = (float)$pdo->query(
        'SELECT COALESCE(SUM(amount),0) FROM loan_repayments WHERE status = "verified"'
    )->fetchColumn();
    
    // Disbursed principal remains part of historical community outflow through completion/default.
    $loansOut        = (float)$pdo->query(
        'SELECT COALESCE(SUM(amount),0) FROM loans WHERE status IN ("disbursed", "repaying", "completed", "defaulted")'
    )->fetchColumn();
    
    $allocatedToProj = allocations_total();
    $spentOnProj     = (float)$pdo->query(
        'SELECT COALESCE(SUM(amount),0) FROM expenses WHERE status = "verified"'
    )->fetchColumn();

    return [
        'general_contrib'  => $generalContrib,
        'project_contrib'  => $projectContrib,
        'loan_repaid'      => $repaid,
        'loans_out'        => $loansOut,
        'allocated'        => $allocatedToProj,
        'spent'            => $spentOnProj,
        'total_in'         => $generalContrib + $projectContrib + $repaid,
        'total_out'        => $spentOnProj + $loansOut,
    ];
}
