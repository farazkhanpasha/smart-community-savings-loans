<?php
require_once __DIR__ . '/../config/db.php';

/** Public-safe project expense history. Proof paths and personal submitter data are omitted. */
function expenses_public_for_project(int $projectId): array
{
    $stmt = db()->prepare(
        'SELECT title, expense_type, amount, status, created_at
         FROM expenses WHERE project_id = ? AND status IN ("verified", "pending")
         ORDER BY created_at DESC, id DESC'
    );
    $stmt->execute([$projectId]);
    return $stmt->fetchAll();
}

function expense_create(array $data): int
{
    if (!money_amount_is_valid($data['amount'] ?? null)) {
        throw new InvalidArgumentException('Expense amount must be positive and use no more than two decimal places.');
    }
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
    if (!in_array($decision, ['verified', 'rejected'], true)) return false;

    $pdo = db();
    // Look the project up BEFORE the transaction starts. A plain SELECT inside the transaction
    // would freeze its data snapshot before the lock below is granted, so the balance check
    // would not see another admin's just-committed expense (REPEATABLE READ).
    $stmt = $pdo->prepare('SELECT project_id FROM expenses WHERE id = ?');
    $stmt->execute([$id]);
    $projectId = $stmt->fetchColumn();
    if ($projectId === false) {
        throw new RuntimeException('Expense not found.');
    }

    $pdo->beginTransaction();
    try {
        // The project-row lock must be the FIRST statement of the transaction.
        // Surplus transfers and settlement use this same lock.

        $stmt = $pdo->prepare('SELECT id, status FROM projects WHERE id = ? FOR UPDATE');
        $stmt->execute([(int)$projectId]);
        $project = $stmt->fetch();
        if (!$project) {
            throw new RuntimeException('Project not found.');
        }
        if (!in_array($project['status'], ['open', 'ongoing'], true)) {
            throw new RuntimeException('Expenses can only be verified for open or ongoing projects.');
        }

        // Re-read the expense after acquiring the project lock. This also prevents
        // two admins from processing the same pending expense twice.
        $stmt = $pdo->prepare('SELECT * FROM expenses WHERE id = ? FOR UPDATE');
        $stmt->execute([$id]);
        $expense = $stmt->fetch();
        if (!$expense || $expense['status'] !== 'pending') {
            throw new RuntimeException('Expense not found or already processed.');
        }

        if ($decision === 'verified') {
            require_once __DIR__ . '/projects_repo.php';
            $financials = project_financials((int)$expense['project_id']);
            if (round((float)$expense['amount'], 2) > round((float)$financials['available'], 2)) {
                throw new RuntimeException(
                    'Cannot verify: expense amount (' . number_format((float)$expense['amount'], 2) .
                    ') exceeds project available funds (' . number_format((float)$financials['available'], 2) . ').'
                );
            }
        }

        $stmt = $pdo->prepare(
            'UPDATE expenses
             SET status = ?, verified_by = ?, verified_at = NOW(), rejection_note = ?
             WHERE id = ? AND status = "pending"'
        );
        $stmt->execute([$decision, $adminId, $note, $id]);
        if ($stmt->rowCount() !== 1) {
            throw new RuntimeException('Expense was already processed.');
        }

        $pdo->commit();
        return true;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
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
