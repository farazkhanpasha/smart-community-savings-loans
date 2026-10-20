<?php
require_once __DIR__ . '/../config/db.php';

function contributions_all(array $filters = []): array
{
    $sql = 'SELECT c.*,
                   u.full_name  AS member_name,
                   u.email      AS member_email,
                   u.role       AS member_role,
                   p.title      AS project_title,
                   p.category_admin_id AS project_admin_id,
                   v.full_name  AS verifier_name
            FROM contributions c
            JOIN users u      ON u.id = c.member_id
            LEFT JOIN projects p ON p.id = c.project_id
            LEFT JOIN users v    ON v.id = c.verified_by
            WHERE 1=1';
    $args = [];

    if (!empty($filters['member_id'])) {
        $sql .= ' AND c.member_id = ?';
        $args[] = (int)$filters['member_id'];
    }
    if (!empty($filters['project_id'])) {
        $sql .= ' AND c.project_id = ?';
        $args[] = (int)$filters['project_id'];
    }
    if (!empty($filters['status'])) {
        $sql .= ' AND c.status = ?';
        $args[] = $filters['status'];
    }
    if (array_key_exists('general_only', $filters) && $filters['general_only']) {
        $sql .= ' AND c.project_id IS NULL';
    }
    
    // FIX: The 1=0 guard must be reachable even if the array is empty
    if (array_key_exists('admin_project_ids', $filters) && is_array($filters['admin_project_ids'])) {
        $ids = array_map('intval', $filters['admin_project_ids']);
        if ($ids) {
            $place = implode(',', array_fill(0, count($ids), '?'));
            $sql .= " AND c.project_id IN ($place)";
            $args = array_merge($args, $ids);
        } else {
            // Admin with no projects sees nothing
            $sql .= ' AND 1=0'; 
        }
    }

    $sql .= ' ORDER BY c.created_at DESC';

    $stmt = db()->prepare($sql);
    $stmt->execute($args);
    return $stmt->fetchAll();
}

function contribution_find(int $id): ?array
{
    $stmt = db()->prepare(
        'SELECT c.*, u.full_name AS member_name, u.role AS member_role,
                p.title AS project_title, p.category_admin_id AS project_admin_id
         FROM contributions c
         JOIN users u ON u.id = c.member_id
         LEFT JOIN projects p ON p.id = c.project_id
         WHERE c.id = ? LIMIT 1'
    );
    $stmt->execute([$id]);
    return $stmt->fetch() ?: null;
}

function contribution_create(array $data): int
{
    $stmt = db()->prepare(
        'INSERT INTO contributions
           (member_id, project_id, amount, method, reference_no, proof_image, note, status)
         VALUES (?, ?, ?, ?, ?, ?, ?, "pending")'
    );
    $stmt->execute([
        $data['member_id'],
        $data['project_id'] ?: null,
        $data['amount'],
        $data['method'],
        $data['reference_no'] ?: null,
        $data['proof_image'],
        $data['note'] ?: null,
    ]);
    return (int)db()->lastInsertId();
}

function contribution_verify(int $id, int $adminId, string $decision, ?string $note = null): bool
{
    if (!in_array($decision, ['verified', 'rejected'], true)) return false;

    $stmt = db()->prepare(
        'UPDATE contributions
         SET status = ?, verified_by = ?, verified_at = NOW(), rejection_note = ?
         WHERE id = ? AND status = "pending"'
    );
    $stmt->execute([$decision, $adminId, $note, $id]);
    return $stmt->rowCount() > 0;
}

function contributions_pending_count(?array $projectIds = null): int
{
    $sql = 'SELECT COUNT(*) FROM contributions WHERE status = "pending"';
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

function admin_project_ids(int $adminId): array
{
    $stmt = db()->prepare('SELECT id FROM projects WHERE category_admin_id = ?');
    $stmt->execute([$adminId]);
    return array_map('intval', array_column($stmt->fetchAll(), 'id'));
}

function member_contribution_totals(int $memberId): array
{
    $pdo = db();
    $stmt = $pdo->prepare(
        'SELECT
            COALESCE(SUM(CASE WHEN status="verified" THEN amount END),0) AS verified,
            COALESCE(SUM(CASE WHEN status="pending"  THEN amount END),0) AS pending,
            COUNT(*) AS total_count
         FROM contributions WHERE member_id = ?'
    );
    $stmt->execute([$memberId]);
    return $stmt->fetch() ?: ['verified' => 0, 'pending' => 0, 'total_count' => 0];
}