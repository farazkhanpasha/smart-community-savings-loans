<?php
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/contributions_repo.php';
require_once __DIR__ . '/../../includes/projects_repo.php';

$user = require_role('super_admin');

$statusFilter  = $_GET['status']     ?? null;
$projectFilter = $_GET['project_id'] ?? null;
$memberFilter  = (int)($_GET['member_id'] ?? 0);
$search        = trim($_GET['q'] ?? '');

$filters = [];
if ($statusFilter) $filters['status'] = $statusFilter;
if ($projectFilter === 'general') {
    $filters['general_only'] = true;
} elseif (is_numeric($projectFilter) && $projectFilter > 0) {
    $filters['project_id'] = (int)$projectFilter;
}
if ($memberFilter) $filters['member_id'] = $memberFilter;

$rows     = contributions_all($filters);
$projects = projects_all();

// Search
if ($search !== '') {
    $needle = mb_strtolower($search);
    $rows = array_values(array_filter($rows, function ($c) use ($needle) {
        return str_contains(mb_strtolower($c['member_name']),   $needle)
            || str_contains(mb_strtolower($c['member_email']),  $needle)
            || str_contains(mb_strtolower((string)($c['reference_no'] ?? '')), $needle);
    }));
}

// Totals
$all = contributions_all(array_diff_key($filters, ['status' => 1]));
$totals = ['pending' => 0.0, 'verified' => 0.0, 'rejected' => 0.0];
foreach ($all as $c) {
    if (isset($totals[$c['status']])) $totals[$c['status']] += (float)$c['amount'];
}

$pageTitle = 'All Contributions';
require __DIR__ . '/../../includes/header.php';
?>
<h1>All Contributions</h1>
<p style="color:var(--text-dim);">Complete ledger of member contributions (general fund + project-specific).</p>

<div class="grid" style="margin:20px 0;">
  <div class="stat"><div class="label">Pending</div>
    <div class="value" style="color:var(--warning);"><?= money($totals['pending']) ?></div></div>
  <div class="stat"><div class="label">Verified</div>
    <div class="value" style="color:var(--success);"><?= money($totals['verified']) ?></div></div>
  <div class="stat"><div class="label">Rejected</div>
    <div class="value" style="color:var(--danger);"><?= money($totals['rejected']) ?></div></div>
  <div class="stat"><div class="label">Total entries</div>
    <div class="value"><?= count($all) ?></div></div>
</div>

<div class="card">
  <form method="get" style="display:flex; gap:8px; flex-wrap:wrap; margin-bottom:16px;">
    <input class="form-control" type="text" name="q"
           value="<?= e($search) ?>"
           placeholder="Search by member name, email, or reference #..."
           style="flex:1; min-width:220px;">
    <?php if ($statusFilter): ?><input type="hidden" name="status" value="<?= e($statusFilter) ?>"><?php endif; ?>
    <?php if ($projectFilter): ?><input type="hidden" name="project_id" value="<?= e($projectFilter) ?>"><?php endif; ?>
    <button class="btn btn-primary" type="submit">Search</button>
    <?php if ($search !== ''): ?>
      <a class="btn btn-ghost" href="?">Clear</a>
    <?php endif; ?>
  </form>

  <div style="display:flex; gap:10px; flex-wrap:wrap; align-items:center; margin-bottom:16px;">
    <strong>Filter:</strong>
    <a class="btn btn-ghost" href="manage.php<?= $search !== '' ? '?q='.urlencode($search) : '' ?>">All</a>
    <a class="btn btn-ghost" href="?status=pending<?= $search !== '' ? '&q='.urlencode($search) : '' ?>">Pending</a>
    <a class="btn btn-ghost" href="?status=verified<?= $search !== '' ? '&q='.urlencode($search) : '' ?>">Verified</a>
    <a class="btn btn-ghost" href="?status=rejected<?= $search !== '' ? '&q='.urlencode($search) : '' ?>">Rejected</a>
    <span style="flex:1"></span>
    <form method="get" style="display:flex; gap:6px; align-items:center;">
      <?php if ($statusFilter): ?><input type="hidden" name="status" value="<?= e($statusFilter) ?>"><?php endif; ?>
      <?php if ($search !== ''): ?><input type="hidden" name="q" value="<?= e($search) ?>"><?php endif; ?>
      <select class="form-control" name="project_id" style="padding:6px 10px; font-size:13px;">
        <option value="">All destinations</option>
        <option value="general" <?= $projectFilter==='general'?'selected':'' ?>>General Fund</option>
        <?php foreach ($projects as $p): ?>
          <option value="<?= (int)$p['id'] ?>"
            <?= (string)$projectFilter === (string)$p['id'] ? 'selected' : '' ?>>
            <?= e($p['title']) ?>
          </option>
        <?php endforeach; ?>
      </select>
      <button class="btn btn-ghost" type="submit">Apply</button>
    </form>
  </div>

  <?php if ($search !== ''): ?>
    <div class="alert alert-info">
      Showing <b><?= count($rows) ?></b> result<?= count($rows) == 1 ? '' : 's' ?>
      for "<b><?= e($search) ?></b>"
    </div>
  <?php endif; ?>

  <?php if (empty($rows)): ?>
    <p style="color:var(--text-dim);">No contributions match the filter.</p>
  <?php else: ?>
    <div style="overflow-x:auto;">
      <table style="width:100%; border-collapse:collapse; font-size:14px;">
        <thead>
          <tr style="text-align:left; border-bottom:1px solid var(--border);">
            <th style="padding:8px;">Date</th>
            <th style="padding:8px;">Member</th>
            <th style="padding:8px;">To</th>
            <th style="padding:8px;">Amount</th>
            <th style="padding:8px;">Method</th>
            <th style="padding:8px;">Receipt</th>
            <th style="padding:8px;">Status</th>
            <th style="padding:8px;">Verified by</th>
          </tr>
        </thead>
        <tbody>
        <?php foreach ($rows as $c):
          $color = match($c['status']) {
            'verified' => 'var(--success)',
            'pending'  => 'var(--warning)',
            'rejected' => 'var(--danger)',
            default    => 'var(--text)',
          };
        ?>
          <tr style="border-bottom:1px solid var(--border);">
            <td style="padding:8px; color:var(--text-dim); font-size:12px;">
              <?= e(date('d M Y', strtotime($c['created_at']))) ?>
            </td>
            <td style="padding:8px;">
              <?= e($c['member_name']) ?>
              <div style="font-size:11px; color:var(--text-dim);"><?= e($c['member_email']) ?></div>
            </td>
            <td style="padding:8px;">
              <?php if ($c['project_id']): ?>
                <a href="<?= e(BASE_URL) ?>public/projects/view.php?id=<?= (int)$c['project_id'] ?>">
                  <?= e($c['project_title']) ?>
                </a>
              <?php else: ?>
                <span class="pill">General Fund</span>
              <?php endif; ?>
            </td>
            <td style="padding:8px; font-weight:600;"><?= money($c['amount']) ?></td>
            <td style="padding:8px;"><?= e(ucfirst($c['method'])) ?></td>
            <td style="padding:8px;">
              <a href="<?= e(BASE_URL . 'public/file.php?path=' . rawurlencode($c['proof_image'])) ?>" target="_blank">View</a>
            </td>
            <td style="padding:8px; color:<?= $color ?>; font-weight:600;"><?= e($c['status']) ?></td>
            <td style="padding:8px; color:var(--text-dim); font-size:12px;">
              <?= e($c['verifier_name'] ?? '—') ?>
            </td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</div>

<?php require __DIR__ . '/../../includes/footer.php'; ?>