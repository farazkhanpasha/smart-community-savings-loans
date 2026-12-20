<?php
/**
 * Simple audit log helper.
 * Call audit('action', 'entity_type', $id, [...meta]) anywhere important happens.
 */

require_once __DIR__ . '/../config/db.php';

function audit(string $action, ?string $entityType = null, ?int $entityId = null, array $meta = []): void
{
    try {
        audit_write($action, $entityType, $entityId, $meta);
    } catch (Throwable $e) {
        // Never let audit failure break the app
        if (DEBUG_MODE) error_log('audit() failed: ' . $e->getMessage());
    }
}

/** Insert an audit record and surface failures to callers that require atomic auditing. */
function audit_required(string $action, ?string $entityType = null, ?int $entityId = null, array $meta = []): void
{
    audit_write($action, $entityType, $entityId, $meta);
}

function audit_write(string $action, ?string $entityType, ?int $entityId, array $meta): void
{
    $user = $_SESSION['user']['id'] ?? null;
    $stmt = db()->prepare(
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
}
