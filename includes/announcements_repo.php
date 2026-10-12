<?php
require_once __DIR__ . '/../config/db.php';

function announcement_create(string $title, string $body, int $userId): int
{
    $stmt = db()->prepare(
        'INSERT INTO announcements (title, body, created_by) VALUES (?, ?, ?)'
    );
    $stmt->execute([$title, $body, $userId]);
    return (int)db()->lastInsertId();
}

function announcements_all(int $limit = 50): array
{
    $stmt = db()->prepare(
        'SELECT a.*, u.full_name AS creator_name
         FROM announcements a JOIN users u ON u.id = a.created_by
         ORDER BY a.created_at DESC
         LIMIT ' . (int)$limit
    );
    $stmt->execute();
    return $stmt->fetchAll();
}

function announcement_find(int $id): ?array
{
    $stmt = db()->prepare(
        'SELECT a.*, u.full_name AS creator_name
         FROM announcements a JOIN users u ON u.id = a.created_by
         WHERE a.id = ? LIMIT 1'
    );
    $stmt->execute([$id]);
    return $stmt->fetch() ?: null;
}

function announcement_delete(int $id): void
{
    db()->prepare('DELETE FROM announcements WHERE id = ?')->execute([$id]);
}