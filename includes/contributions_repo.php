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
                   pa.full_name AS project_admin_name,
                   pa.role      AS project_admin_role,
                   pa.status    AS project_admin_status,
                   v.full_name  AS verifier_name
            FROM contributions c
            JOIN users u      ON u.id = c.member_id
            LEFT JOIN projects p ON p.id = c.project_id
            LEFT JOIN users pa   ON pa.id = p.category_admin_id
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
                p.title AS project_title, p.category_admin_id AS project_admin_id,
                pa.full_name AS project_admin_name, pa.role AS project_admin_role,
                pa.status AS project_admin_status
         FROM contributions c
         JOIN users u ON u.id = c.member_id
         LEFT JOIN projects p ON p.id = c.project_id
         LEFT JOIN users pa ON pa.id = p.category_admin_id
         WHERE c.id = ? LIMIT 1'
    );
    $stmt->execute([$id]);
    return $stmt->fetch() ?: null;
}

function contribution_create(array $data): int
{
    if (!money_amount_is_valid($data['amount'] ?? null)) {
        throw new InvalidArgumentException('Contribution amount must be positive and use no more than two decimal places.');
    }

    $pdo = db();
    $projectId = !empty($data['project_id']) ? (int)$data['project_id'] : null;

    $pdo->beginTransaction();

    try {
        // Project contributions must be synchronized with project settlement.
        if ($projectId !== null) {
            $projectStmt = $pdo->prepare(
                'SELECT status FROM projects WHERE id = ? FOR UPDATE'
            );
            $projectStmt->execute([$projectId]);
            $project = $projectStmt->fetch();

            if (!$project) {
                throw new RuntimeException('Project not found.');
            }

            if (!in_array($project['status'], ['open', 'ongoing'], true)) {
                throw new RuntimeException('Contributions cannot be added to a project that is not open or ongoing.');
            }
        }

        $stmt = $pdo->prepare(
            'INSERT INTO contributions
               (member_id, project_id, amount, method, reference_no, proof_image, note, status)
             VALUES (?, ?, ?, ?, ?, ?, ?, "pending")'
        );

        $stmt->execute([
            $data['member_id'],
            $projectId,
            $data['amount'],
            $data['method'],
            $data['reference_no'] ?: null,
            $data['proof_image'],
            $data['note'] ?: null,
        ]);

        $contributionId = (int)$pdo->lastInsertId();

        $pdo->commit();

        return $contributionId;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

function contribution_verify(int $id, int $adminId, string $decision, ?string $note = null): bool
{
    if (!in_array($decision, ['verified', 'rejected'], true)) {
        return false;
    }

    $pdo = db();
    $pdo->beginTransaction();

    try {
        // Find the project associated with this contribution.
        $projectLookup = $pdo->prepare(
            'SELECT project_id FROM contributions WHERE id = ?'
        );
        $projectLookup->execute([$id]);
        $projectId = $projectLookup->fetchColumn();

        if ($projectId === false) {
            $pdo->rollBack();
            return false;
        }

        // Lock the project before checking or changing the contribution.
        if ($projectId !== null) {
            $projectStmt = $pdo->prepare(
                'SELECT status FROM projects WHERE id = ? FOR UPDATE'
            );
            $projectStmt->execute([(int)$projectId]);
            $project = $projectStmt->fetch();

            if (!$project || !in_array($project['status'], ['open', 'ongoing'], true)) {
                $pdo->rollBack();
                return false;
            }
        }

        // Lock and re-read the contribution after acquiring the project lock.
        $contributionStmt = $pdo->prepare(
            'SELECT c.*, u.full_name AS member_name, u.role AS member_role,
                    p.title AS project_title, p.category_admin_id AS project_admin_id,
                    pa.full_name AS project_admin_name,
                    pa.role AS project_admin_role,
                    pa.status AS project_admin_status
             FROM contributions c
             JOIN users u ON u.id = c.member_id
             LEFT JOIN projects p ON p.id = c.project_id
             LEFT JOIN users pa ON pa.id = p.category_admin_id
             WHERE c.id = ?
             FOR UPDATE'
        );
        $contributionStmt->execute([$id]);
        $contribution = $contributionStmt->fetch();

        if (!$contribution || $contribution['status'] !== 'pending') {
            $pdo->rollBack();
            return false;
        }

        // Repeat the authorization policy so alternate callers cannot bypass it.
        $actorStmt = $pdo->prepare(
            'SELECT role, status FROM users WHERE id = ? LIMIT 1'
        );
        $actorStmt->execute([$adminId]);
        $actor = $actorStmt->fetch();

        if (!$actor || $actor['status'] !== 'active') {
            $pdo->rollBack();
            return false;
        }

        $isOwn = (int)$contribution['member_id'] === $adminId;

        if ($actor['role'] === 'category_admin') {
            if (
                $isOwn ||
                (int)($contribution['project_admin_id'] ?? 0) !== $adminId ||
                ($contribution['project_admin_role'] ?? '') !== 'category_admin' ||
                ($contribution['project_admin_status'] ?? '') !== 'active'
            ) {
                $pdo->rollBack();
                return false;
            }
        } elseif ($actor['role'] === 'super_admin') {
            if ($isOwn) {
                $hasActiveOtherProjectAdmin = project_has_active_category_admin($contribution)
                    && (int)$contribution['project_admin_id'] !== $adminId;

                $proofRel = ltrim(
                    str_replace('\\', '/', (string)($contribution['proof_image'] ?? '')),
                    '/'
                );

                $proofExists = $proofRel !== ''
                    && !str_contains($proofRel, '..')
                    && is_file(UPLOAD_PATH . str_replace('/', DIRECTORY_SEPARATOR, $proofRel));

                if (
                    has_other_active_super_admin($adminId) ||
                    $hasActiveOtherProjectAdmin ||
                    !$proofExists
                ) {
                    $pdo->rollBack();
                    return false;
                }
            }
        } else {
            $pdo->rollBack();
            return false;
        }

        $stmt = $pdo->prepare(
            'UPDATE contributions
             SET status = ?, verified_by = ?, verified_at = NOW(), rejection_note = ?
             WHERE id = ? AND status = "pending"'
        );
        $stmt->execute([$decision, $adminId, $note, $id]);

        if ($stmt->rowCount() !== 1) {
            $pdo->rollBack();
            return false;
        }

        $pdo->commit();
        return true;

    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

function contributions_pending_count(?array $projectIds = null, ?int $userId = null): int
{
    if ($userId === null && !empty($_SESSION['user']['id'])) {
        $userId = (int)$_SESSION['user']['id'];
    }

    if ($projectIds !== null) {
        $ids = array_map('intval', $projectIds);
        if (!$ids) return 0;
        $place = implode(',', array_fill(0, count($ids), '?'));
        $sql = "SELECT COUNT(*) FROM contributions WHERE status = 'pending' AND project_id IN ($place)";
        $args = $ids;
        if ($userId !== null && $userId > 0) {
            $sql .= ' AND member_id <> ?';
            $args[] = $userId;
        }
        $stmt = db()->prepare($sql);
        $stmt->execute($args);
        return (int)$stmt->fetchColumn();
    }

    if ($userId !== null && $userId > 0) {
        $hasOtherSuper = has_other_active_super_admin($userId);
        $allPending    = contributions_all(['status' => 'pending']);
        $verifiable    = array_filter($allPending, static function (array $c) use ($userId, $hasOtherSuper): bool {
            $hasActiveCatAdmin = project_has_active_category_admin($c);
            $isOwn = (int)$c['member_id'] === $userId;
            if ($isOwn) {
                if ($c['project_id'] !== null && $hasActiveCatAdmin && (int)$c['project_admin_id'] !== $userId) {
                    return false;
                }
                if ($hasOtherSuper || empty($c['proof_image'])) {
                    return false;
                }
            }
            return true;
        });
        return count($verifiable);
    }

    $stmt = db()->prepare('SELECT COUNT(*) FROM contributions WHERE status = "pending"');
    $stmt->execute();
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

function project_has_active_category_admin(array $contribRow): bool
{
    return !empty($contribRow['project_id'])
        && !empty($contribRow['project_admin_id'])
        && ($contribRow['project_admin_role'] ?? '') === 'category_admin'
        && ($contribRow['project_admin_status'] ?? '') === 'active';
}

function has_other_active_super_admin(int $excludeUserId): bool
{
    $stmt = db()->prepare(
        'SELECT COUNT(*) FROM users WHERE role = "super_admin" AND status = "active" AND id <> ?'
    );
    $stmt->execute([$excludeUserId]);
    return (int)$stmt->fetchColumn() > 0;
}
