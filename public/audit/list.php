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
<div class="audit-page">

  <header class="audit-page-header">
    <div>
      <span class="audit-eyebrow">SYSTEM SECURITY</span>
      <h1>Audit Activity</h1>
      <p>A chronological record of important actions performed across the community system.</p>
    </div>
  </header>

  <section class="audit-panel">
    <div class="audit-toolbar">
      <div class="audit-toolbar-top">
        <div>
          <h2>Activity Records</h2>
          <p>Review user actions and system events.</p>
        </div>
        <div class="audit-total audit-total-inline">
          <span>Matching entries</span>
          <strong><?= number_format($total) ?></strong>
        </div>
      </div>

      <div class="audit-filter-row">
        <a class="audit-filter <?= !$actionFilter ? 'is-active' : '' ?>" href="list.php">All Activity</a>

        <form method="GET" class="audit-filter-form">
          <label for="audit-action-filter">Filter by action</label>
          <select id="audit-action-filter" name="action" onchange="this.form.submit()">
            <option value="">All actions</option>
            <?php foreach ($actions as $a): ?>
              <option value="<?= e($a) ?>" <?= $actionFilter === $a ? 'selected' : '' ?>>
                <?= e($a) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </form>
      </div>
    </div>

    <?php if (empty($rows)): ?>
      <div class="audit-empty">
        <strong>No audit entries found</strong>
        <p>No records match the selected filter.</p>
      </div>
    <?php else: ?>
      <div class="audit-table-wrap">
        <table class="audit-table">
          <thead>
            <tr>
              <th>When</th>
              <th>User</th>
              <th>Action</th>
              <th>Entity</th>
              <th>Details</th>
            </tr>
          </thead>
          <tbody>
          <?php foreach ($rows as $r): ?>
            <tr>
              <td class="audit-time">
                <?= e(date('d M Y H:i:s', strtotime($r['created_at']))) ?>
              </td>
              <td class="audit-user">
                <?= e($r['user_name'] ?? '— system —') ?>
              </td>
              <td>
                <span class="audit-action"><?= e($r['action']) ?></span>
              </td>
              <td class="audit-entity">
                <?= e($r['entity_type'] ?? '') ?>
                <?= $r['entity_id'] ? '#' . (int)$r['entity_id'] : '' ?>
              </td>
              <td class="audit-details">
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
        <nav class="audit-pagination" aria-label="Audit log pages">
          <span class="audit-page-info">Page <?= $page ?> of <?= $pages ?></span>
          <div class="audit-page-links">
            <?php if ($page > 1): ?>
              <a class="audit-page-link"
                 href="?page=<?= $page - 1 ?><?= $actionFilter ? '&action=' . e($actionFilter) : '' ?>">
                ← Previous
              </a>
            <?php endif; ?>

            <?php
              $start = max(1, $page - 2);
              $end   = min($pages, $page + 2);
              for ($i = $start; $i <= $end; $i++):
            ?>
              <a class="audit-page-link <?= $i === $page ? 'is-current' : '' ?>"
                 href="?page=<?= $i ?><?= $actionFilter ? '&action=' . e($actionFilter) : '' ?>">
                <?= $i ?>
              </a>
            <?php endfor; ?>

            <?php if ($page < $pages): ?>
              <a class="audit-page-link"
                 href="?page=<?= $page + 1 ?><?= $actionFilter ? '&action=' . e($actionFilter) : '' ?>">
                Next →
              </a>
            <?php endif; ?>
          </div>
        </nav>
      <?php endif; ?>
    <?php endif; ?>
  </section>
</div>


<?php require __DIR__ . '/../../includes/footer.php'; ?>
