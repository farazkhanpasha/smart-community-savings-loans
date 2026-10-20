<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/functions.php';

/**
 * Create a notification for a user.
 * Also writes to uploads/notifications.log in dev mode.
 */
function notify(int $userId, string $title, ?string $body = null, ?string $link = null): int
{
    $stmt = db()->prepare(
        'INSERT INTO notifications (user_id, title, body, link)
         VALUES (?, ?, ?, ?)'
    );
    $stmt->execute([$userId, $title, $body, $link]);
    $id = (int)db()->lastInsertId();

    // Dev log
    if (DEBUG_MODE) {
        try {
            $email = db()->prepare('SELECT email FROM users WHERE id = ?');
            $email->execute([$userId]);
            $to = $email->fetchColumn() ?: "user#$userId";

            $log = BASE_PATH . 'uploads' . DIRECTORY_SEPARATOR . 'notifications.log';
            @file_put_contents(
                $log,
                sprintf(
                    "[%s] → %s | %s | %s%s\n",
                    date('Y-m-d H:i:s'),
                    $to,
                    $title,
                    $body ?? '',
                    $link ? " ({$link})" : ''
                ),
                FILE_APPEND
            );
        } catch (Throwable $e) { /* ignore */ }
    }

    // Upgrade path: replace the DEBUG block above with real email sending later.

    return $id;
}

/** Notify every user currently assigned a role (for example, all Super Admins). */
function notify_role(string $role, string $title, ?string $body = null, ?string $link = null): int
{
    $allowedRoles = ['super_admin', 'category_admin', 'member'];
    if (!in_array($role, $allowedRoles, true)) {
        throw new InvalidArgumentException('Invalid notification recipient role.');
    }

    $stmt = db()->prepare('SELECT id FROM users WHERE role = ? ORDER BY id');
    $stmt->execute([$role]);
    $count = 0;
    foreach ($stmt->fetchAll() as $recipient) {
        notify((int)$recipient['id'], $title, $body, $link);
        $count++;
    }
    return $count;
}

function notifications_for_user(int $userId, int $limit = 50): array
{
    $stmt = db()->prepare(
        'SELECT * FROM notifications
         WHERE user_id = ?
         ORDER BY created_at DESC
         LIMIT ' . (int)$limit
    );
    $stmt->execute([$userId]);
    return $stmt->fetchAll();
}

function notifications_unread_count(int $userId): int
{
    $stmt = db()->prepare(
        'SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0'
    );
    $stmt->execute([$userId]);
    return (int)$stmt->fetchColumn();
}

function notification_mark_read(int $id, int $userId): bool
{
    $stmt = db()->prepare(
        'UPDATE notifications SET is_read = 1 WHERE id = ? AND user_id = ?'
    );
    $stmt->execute([$id, $userId]);
    return $stmt->rowCount() > 0;
}

function notifications_mark_all_read(int $userId): int
{
    $stmt = db()->prepare(
        'UPDATE notifications SET is_read = 1 WHERE user_id = ? AND is_read = 0'
    );
    $stmt->execute([$userId]);
    return $stmt->rowCount();
}