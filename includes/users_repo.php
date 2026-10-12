<?php
require_once __DIR__ . '/../config/db.php';

function users_all(?string $status = null, ?string $role = null): array
{
    $sql = 'SELECT id, full_name, email, phone, role, status, created_at
            FROM users WHERE 1=1';
    $args = [];
    if ($status) { $sql .= ' AND status = ?'; $args[] = $status; }
    if ($role)   { $sql .= ' AND role = ?';   $args[] = $role; }
    $sql .= ' ORDER BY created_at DESC';

    $stmt = db()->prepare($sql);
    $stmt->execute($args);
    return $stmt->fetchAll();
}

function users_find(int $id): ?array
{
    $stmt = db()->prepare('SELECT * FROM users WHERE id = ? LIMIT 1');
    $stmt->execute([$id]);
    return $stmt->fetch() ?: null;
}

function users_active_members(): array
{
    $stmt = db()->prepare(
        'SELECT id, full_name, email FROM users
         WHERE role = "member" AND status = "active" ORDER BY full_name'
    );
    $stmt->execute();
    return $stmt->fetchAll();
}

function users_category_admins(): array
{
    $stmt = db()->prepare(
        'SELECT id, full_name, email FROM users
         WHERE role = "category_admin" AND status = "active" ORDER BY full_name'
    );
    $stmt->execute();
    return $stmt->fetchAll();
}

function users_set_status(int $id, string $status): void
{
    $stmt = db()->prepare('UPDATE users SET status = ? WHERE id = ?');
    $stmt->execute([$status, $id]);
}

function users_set_role(int $id, string $role): void
{
    $stmt = db()->prepare('UPDATE users SET role = ? WHERE id = ?');
    $stmt->execute([$role, $id]);
}

function users_stats(): array
{
    $pdo = db();
    return [
        'total_members'   => (int)$pdo->query('SELECT COUNT(*) FROM users WHERE role="member"')->fetchColumn(),
        'pending_users'   => (int)$pdo->query('SELECT COUNT(*) FROM users WHERE status="pending"')->fetchColumn(),
        'active_users'    => (int)$pdo->query('SELECT COUNT(*) FROM users WHERE status="active"')->fetchColumn(),
        'category_admins' => (int)$pdo->query('SELECT COUNT(*) FROM users WHERE role="category_admin" AND status="active"')->fetchColumn(),
    ];
}