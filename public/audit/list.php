<?php
require_once __DIR__ . '/../../includes/auth.php';

$user = require_role('super_admin');

$page    = max(1, (int)($_GET['page'] ?? 1));
$perPage = 50;
$offset  = ($page - 1) * $perPage;

$actionFilter = $_GET['action'] ?? null;

$where = 'WHERE 1=1';
$args  = [];
if ($actionFilter) {
    $where .= ' AND a.action LIKE ?';
    $args[] = $actionFilter . '%';
}

// Total count for pagination
$countStmt = db()->prepare("SELECT COUNT(*) FROM audit_log a $where");
$countStmt->execute($args);
$total = (int)$countStmt->fetchColumn();
$pages = max(1, (int)ceil($total / $perPage));

// Page rows
$stmt = db()->prepare(
    "SELECT a.*, u.full_name AS user_name
     FROM audit_log a
     LEFT JOIN users u ON u.id = a.user_id
     $where
     ORDER BY a.created_at DESC
     LIMIT " . (int)$perPage . " OFFSET " . (int)$offset
);
$stmt->execute($args);
$rows = $stmt->fetchAll();

// Distinct action prefixes for the filter bar
$actionsRaw = db()->query(
    'SELECT DISTINCT SUBSTRING_INDEX(action, ".", 1) AS grp
     FROM audit_log ORDER BY grp'
)->fetchAll();
$actions = array_column($actionsRaw, 'grp');

$pageTitle = 'Audit Log';
require __DIR__ . '/../../includes/header.php';
?>
<h1>Audit Log</h1>
<p style="color:var(--text-dim);">
  Complete record of every critical action performed in the system.
  Total entries: <b><?= $total ?></b>
</p>

<div class="card">
  <div style="display:flex; gap:10px; flex-wrap:wrap; align-items:center; margin-bottom:16px;">
    <strong>Filter:</strong>
    <a class="btn btn-ghost" href="list.php">All</a>
    <?php foreach ($actions as $a): ?>
      <a class="btn btn-ghost" href="?action=<?= e($a) ?>">
        <?= e($a) ?>
      </a>
    <?php endforeach; ?>
  </div>

  <?php if (empty($rows)): ?>
    <p style="color:var(--text-dim);">No entries match the filter.</p>
  <?php else: ?>
    <div style="overflow-x:auto;">
      <table style="width:100%; border-collapse:collapse; font-size:13px;">
        <thead>
          <tr style="text-align:left; border-bottom:1px solid var(--border);">
            <th style="padding:8px;">When</th>
            <th style="padding:8px;">User</th>
            <th style="padding:8px;">Action</th>
            <th style="padding:8px;">Entity</th>
            <th style="padding:8px;">Details</th>
          </tr>
        </thead>
        <tbody>
        <?php foreach ($rows as $r): ?>
          <tr style="border-bottom:1px solid var(--border);">
            <td style="padding:6px; color:var(--text-dim); white-space:nowrap;">
              <?= e(date('d M Y H:i:s', strtotime($r['created_at']))) ?>
            </td>
            <td style="padding:6px;">
              <?= e($r['user_name'] ?? '— system —') ?>
            </td>
            <td style="padding:6px;">
              <span class="pill"><?= e($r['action']) ?></span>
            </td>
            <td style="padding:6px; color:var(--text-dim); white-space:nowrap;">
              <?= e($r['entity_type'] ?? '') ?>
              <?= $r['entity_id'] ? '#' . (int)$r['entity_id'] : '' ?>
            </td>
            <td style="padding:6px; color:var(--text-dim); font-size:12px;
                       max-width:400px; word-break:break-word;">
              <?php
                if ($r['meta']) {
                    $decoded = json_decode($r['meta'], true);
                    if (is_array($decoded)) {
                        $parts = [];
                        foreach ($decoded as $k => $v) {
                            $parts[] = $k . '=' . (is_scalar($v) ? $v : json_encode($v));
                        }
                        echo e(implode(' · ', $parts));
                    } else {
                        echo e($r['meta']);
                    }
                } else {
                    echo '—';
                }
              ?>
            </td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>

    <?php if ($pages > 1): ?>
      <div style="margin-top:16px; display:flex; gap:6px; flex-wrap:wrap;">
        <?php if ($page > 1): ?>
          <a class="btn btn-ghost" style="padding:4px 10px; font-size:12px;"
             href="?page=<?= $page - 1 ?><?= $actionFilter ? '&action=' . e($actionFilter) : '' ?>">
            ← Prev
          </a>
        <?php endif; ?>

        <?php
          $start = max(1, $page - 2);
          $end   = min($pages, $page + 2);
          for ($i = $start; $i <= $end; $i++):
        ?>
          <a class="btn <?= $i === $page ? 'btn-primary' : 'btn-ghost' ?>"
             style="padding:4px 10px; font-size:12px;"
             href="?page=<?= $i ?><?= $actionFilter ? '&action=' . e($actionFilter) : '' ?>">
            <?= $i ?>
          </a>
        <?php endfor; ?>

        <?php if ($page < $pages): ?>
          <a class="btn btn-ghost" style="padding:4px 10px; font-size:12px;"
             href="?page=<?= $page + 1 ?><?= $actionFilter ? '&action=' . e($actionFilter) : '' ?>">
            Next →
          </a>
        <?php endif; ?>
      </div>
    <?php endif; ?>
  <?php endif; ?>
</div>

<?php require __DIR__ . '/../../includes/footer.php'; ?>