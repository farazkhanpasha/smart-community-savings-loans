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

/**
 * Compute a project's financial position:
 *   verified_contributions = SUM of verified project contributions
 *   allocations            = SUM of allocations
 *   verified_expenses      = SUM of verified expenses
 *   available              = contributions + allocations - expenses
 */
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

    return [
        'contributions' => $contributions,
        'allocations'   => $allocations,
        'expenses'      => $expenses,
        'available'     => $contributions + $allocations - $expenses,
    ];
}

/** Total money verified into the general/central fund (project_id IS NULL). */
function central_fund_total(): float
{
    $stmt = db()->prepare(
        'SELECT COALESCE(SUM(amount),0) FROM contributions
         WHERE project_id IS NULL AND status = "verified"'
    );
    $stmt->execute();
    return (float)$stmt->fetchColumn();
}

/** Total verified project contributions (project_id IS NOT NULL). */
function project_contributions_total(): float
{
    $stmt = db()->prepare(
        'SELECT COALESCE(SUM(amount),0) FROM contributions
         WHERE project_id IS NOT NULL AND status = "verified"'
    );
    $stmt->execute();
    return (float)$stmt->fetchColumn();
}