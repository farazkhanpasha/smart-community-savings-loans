<?php
require_once __DIR__ . '/../config/db.php';

function media_all(?int $projectId = null): array
{
    $sql = 'SELECT m.*, p.title AS project_title, u.full_name AS uploader_name
            FROM project_media m
            JOIN projects p ON p.id = m.project_id
            JOIN users u    ON u.id = m.uploaded_by
            WHERE 1=1';
    $args = [];
    if ($projectId) {
        $sql .= ' AND m.project_id = ?';
        $args[] = $projectId;
    }
    $sql .= ' ORDER BY m.created_at DESC';

    $stmt = db()->prepare($sql);
    $stmt->execute($args);
    return $stmt->fetchAll();
}

function media_find(int $id): ?array
{
    $stmt = db()->prepare(
        'SELECT m.*, p.title AS project_title, u.full_name AS uploader_name
         FROM project_media m
         JOIN projects p ON p.id = m.project_id
         JOIN users u    ON u.id = m.uploaded_by
         WHERE m.id = ? LIMIT 1'
    );
    $stmt->execute([$id]);
    return $stmt->fetch() ?: null;
}

function media_create(array $data): int
{
    $stmt = db()->prepare(
        'INSERT INTO project_media (project_id, uploaded_by, title, description, file_path, file_type)
         VALUES (?, ?, ?, ?, ?, ?)'
    );
    $stmt->execute([
        $data['project_id'],
        $data['uploaded_by'],
        $data['title'],
        $data['description'] ?: null,
        $data['file_path'],
        $data['file_type'],
    ]);
    return (int)db()->lastInsertId();
}

function media_delete(int $id): void
{
    $m = media_find($id);
    if ($m) {
        $full = UPLOAD_PATH . $m['file_path'];
        if (is_file($full)) @unlink($full);
        db()->prepare('DELETE FROM project_media WHERE id = ?')->execute([$id]);
    }
}