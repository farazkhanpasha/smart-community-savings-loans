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
        'contributions' => $contributions,
        'allocations'   => $allocations,
        'expenses'      => $expenses,
        'available'     => $contributions + $allocations - $expenses - $surplusTransferred,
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

function project_surplus_position(int $projectId): array
{
    $pdo = db();

    $stmt = $pdo->prepare(
        'SELECT COALESCE(SUM(amount),0) FROM contributions
         WHERE project_id = ? AND status = "verified"'
    );
    $stmt->execute([$projectId]);
    $raised = (float)$stmt->fetchColumn();

    $stmt = $pdo->prepare('SELECT target_amount FROM projects WHERE id = ?');
    $stmt->execute([$projectId]);
    $target = (float)$stmt->fetchColumn();

    $stmt = $pdo->prepare(
        'SELECT COALESCE(SUM(amount),0) FROM project_surplus WHERE project_id = ?'
    );
    $stmt->execute([$projectId]);
    $transferred = (float)$stmt->fetchColumn();

    $totalSurplus = max(0, $raised - $target);
    $available    = max(0, $totalSurplus - $transferred);

    return [
        'raised'      => $raised,
        'target'      => $target,
        'total_surplus' => $totalSurplus,
        'transferred' => $transferred,
        'available'   => $available,
    ];
}

function surplus_transfer(int $projectId, float $amount, int $userId, ?string $note = null): int
{
    $stmt = db()->prepare(
        'INSERT INTO project_surplus (project_id, amount, note, recorded_by)
         VALUES (?, ?, ?, ?)'
    );
    $stmt->execute([$projectId, $amount, $note, $userId]);
    return (int)db()->lastInsertId();
}

function project_settle(int $projectId, int $adminId, string $note = ''): array
{
    $pdo = db();
    $fin = project_financials($projectId);
    $surplusPos = project_surplus_position($projectId);
    
    $leftover = $fin['available'];
    if ($leftover <= 0) {
        $stmt = $pdo->prepare('UPDATE projects SET status = "completed" WHERE id = ?');
        $stmt->execute([$projectId]);
        return ['surplus' => 0, 'allocation_returned' => 0];
    }

    $pdo->beginTransaction();
    try {
        $surplusToReturn = $surplusPos['available'];
        if ($surplusToReturn > 0) {
            surplus_transfer($projectId, $surplusToReturn, $adminId, 'Project Settlement: ' . $note);
        }

        $remainingToReturn = $leftover - $surplusToReturn;
        if ($remainingToReturn > 0) {
            require_once __DIR__ . '/allocations_repo.php';
            allocation_create($projectId, -$remainingToReturn, 'Project Settlement Return: ' . $note, $adminId);
        }

        $stmt = $pdo->prepare('UPDATE projects SET status = "completed" WHERE id = ?');
        $stmt->execute([$projectId]);

        $pdo->commit();
        return [
            'surplus' => $surplusToReturn,
            'allocation_returned' => $remainingToReturn
        ];
    } catch (Exception $e) {
        $pdo->rollBack();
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
    
    // FIX: Include completed loans here too
    $loansOut        = (float)$pdo->query(
        'SELECT COALESCE(SUM(amount),0) FROM loans WHERE status IN ("repaying", "completed", "defaulted")'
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