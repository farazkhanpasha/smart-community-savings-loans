<?php
require_once __DIR__ . '/../config/db.php';

function complaint_create(array $data): int
{
    $stmt = db()->prepare(
        'INSERT INTO complaints (member_id, subject, message, category, related_id, status)
         VALUES (?, ?, ?, ?, ?, "open")'
    );
    $stmt->execute([
        $data['member_id'],
        $data['subject'],
        $data['message'],
        $data['category'],
        $data['related_id'] ?: null,
    ]);
    return (int)db()->lastInsertId();
}

function complaint_find(int $id): ?array
{
    $stmt = db()->prepare(
        'SELECT c.*, u.full_name AS member_name, u.email AS member_email,
                r.full_name AS replier_name
         FROM complaints c
         JOIN users u        ON u.id = c.member_id
         LEFT JOIN users r   ON r.id = c.replied_by
         WHERE c.id = ? LIMIT 1'
    );
    $stmt->execute([$id]);
    return $stmt->fetch() ?: null;
}

function complaints_for_member(int $memberId): array
{
    $stmt = db()->prepare(
        'SELECT c.*, r.full_name AS replier_name
         FROM complaints c
         LEFT JOIN users r ON r.id = c.replied_by
         WHERE c.member_id = ?
         ORDER BY c.created_at DESC'
    );
    $stmt->execute([$memberId]);
    return $stmt->fetchAll();
}

function complaints_all(?string $status = null): array
{
    $sql = 'SELECT c.*, u.full_name AS member_name, u.email AS member_email
            FROM complaints c
            JOIN users u ON u.id = c.member_id
            WHERE 1=1';
    $args = [];
    if ($status) {
        $sql .= ' AND c.status = ?';
        $args[] = $status;
    }
    $sql .= ' ORDER BY
                CASE c.status WHEN "open" THEN 1 WHEN "answered" THEN 2 ELSE 3 END,
                c.created_at DESC';

    $stmt = db()->prepare($sql);
    $stmt->execute($args);
    return $stmt->fetchAll();
}

function complaint_reply(int $id, int $adminId, string $reply): bool
{
    $stmt = db()->prepare(
        'UPDATE complaints
         SET admin_reply = ?, replied_by = ?, replied_at = NOW(), status = "answered"
         WHERE id = ? AND status = "open"'
    );
    $stmt->execute([$reply, $adminId, $id]);
    return $stmt->rowCount() > 0;
}

function complaint_close(int $id, int $userId, bool $isAdmin = false): bool
{
    if ($isAdmin) {
        $stmt = db()->prepare('UPDATE complaints SET status = "closed" WHERE id = ?');
        $stmt->execute([$id]);
    } else {
        // member can close their own ticket
        $stmt = db()->prepare(
            'UPDATE complaints SET status = "closed" WHERE id = ? AND member_id = ?'
        );
        $stmt->execute([$id, $userId]);
    }
    return $stmt->rowCount() > 0;
}

function complaints_counts(): array
{
    $pdo = db();
    return [
        'open'     => (int)$pdo->query('SELECT COUNT(*) FROM complaints WHERE status = "open"')->fetchColumn(),
        'answered' => (int)$pdo->query('SELECT COUNT(*) FROM complaints WHERE status = "answered"')->fetchColumn(),
        'closed'   => (int)$pdo->query('SELECT COUNT(*) FROM complaints WHERE status = "closed"')->fetchColumn(),
        'total'    => (int)$pdo->query('SELECT COUNT(*) FROM complaints')->fetchColumn(),
    ];
}