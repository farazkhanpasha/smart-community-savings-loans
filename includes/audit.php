<?php
/**
 * Simple audit log helper.
 * Call audit('action', 'entity_type', $id, [...meta]) anywhere important happens.
 */

require_once __DIR__ . '/../config/db.php';

function audit(string $action, ?string $entityType = null, ?int $entityId = null, array $meta = []): void
{
    try {
        $user = $_SESSION['user']['id'] ?? null;
        $pdo  = db();
        $stmt = $pdo->prepare(
            'INSERT INTO audit_log (user_id, action, entity_type, entity_id, meta)
             VALUES (?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            $user,
            $action,
            $entityType,
            $entityId,
            $meta ? json_encode($meta, JSON_UNESCAPED_UNICODE) : null,
        ]);
    } catch (Throwable $e) {
        // Never let audit failure break the app
        if (DEBUG_MODE) error_log('audit() failed: ' . $e->getMessage());
    }
}