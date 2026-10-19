<?php
require_once __DIR__ . '/../config/db.php';

function expense_create(array $data): int
{
    $stmt = db()->prepare(
        'INSERT INTO expenses
           (project_id, submitted_by, title, expense_type, amount, description, proof_image, status)
         VALUES (?, ?, ?, ?, ?, ?, ?, "pending")'
    );
    $stmt->execute([
        $data['project_id'],
        $data['submitted_by'],
        $data['title'],
        $data['expense_type'],
        $data['amount'],
        $data['description'] ?: null,
        $data['proof_image'],
    ]);
    return (int)db()->lastInsertId();
}

function expenses_all(array $filters = []): array
{
    $sql = 'SELECT e.*,
                   p.title      AS project_title,
                   s.full_name  AS submitter_name,
                   v.full_name  AS verifier_name
            FROM expenses e
            JOIN projects p   ON p.id = e.project_id
            JOIN users s      ON s.id = e.submitted_by
            LEFT JOIN users v ON v.id = e.verified_by
            WHERE 1=1';
    $args = [];

    if (!empty($filters['project_id'])) {
        $sql .= ' AND e.project_id = ?';
        $args[] = (int)$filters['project_id'];
    }
    if (!empty($filters['status'])) {
        $sql .= ' AND e.status = ?';
        $args[] = $filters['status'];
    }
    if (!empty($filters['submitted_by'])) {
        $sql .= ' AND e.submitted_by = ?';
        $args[] = (int)$filters['submitted_by'];
    }
    
    // FIX: The 1=0 guard must be reachable even if the array is empty
    if (array_key_exists('admin_project_ids', $filters) && is_array($filters['admin_project_ids'])) {
        $ids = array_map('intval', $filters['admin_project_ids']);
        if ($ids) {
            $place = implode(',', array_fill(0, count($ids), '?'));
            $sql .= " AND e.project_id IN ($place)";
            $args = array_merge($args, $ids);
        } else {
            $sql .= ' AND 1=0';
        }
    }

    $sql .= ' ORDER BY e.created_at DESC';

    $stmt = db()->prepare($sql);
    $stmt->execute($args);
    return $stmt->fetchAll();
}

function expense_find(int $id): ?array
{
    $stmt = db()->prepare(
        'SELECT e.*, p.title AS project_title, s.full_name AS submitter_name
         FROM expenses e
         JOIN projects p ON p.id = e.project_id
         JOIN users s    ON s.id = e.submitted_by
         WHERE e.id = ? LIMIT 1'
    );
    $stmt->execute([$id]);
    return $stmt->fetch() ?: null;
}

function expense_verify(int $id, int $adminId, string $decision, ?string $note = null): bool
{
    if (!in_array($decision, ['verified','rejected'], true)) return false;

    $stmt = db()->prepare(
        'UPDATE expenses
         SET status = ?, verified_by = ?, verified_at = NOW(), rejection_note = ?
         WHERE id = ? AND status = "pending"'
    );
    $stmt->execute([$decision, $adminId, $note, $id]);
    return $stmt->rowCount() > 0;
}

function expenses_pending_count(?array $projectIds = null): int
{
    $sql = 'SELECT COUNT(*) FROM expenses WHERE status = "pending"';
    $args = [];
    if ($projectIds !== null) {
        $ids = array_map('intval', $projectIds);
        if (!$ids) return 0;
        $place = implode(',', array_fill(0, count($ids), '?'));
        $sql .= " AND project_id IN ($place)";
        $args = $ids;
    }
    $stmt = db()->prepare($sql);
    $stmt->execute($args);
    return (int)$stmt->fetchColumn();
}