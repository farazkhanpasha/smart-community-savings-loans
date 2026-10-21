<?php
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/contributions_repo.php';
require_once __DIR__ . '/../../includes/projects_repo.php';

$user = require_role('category_admin');

$myProjectIds = admin_project_ids((int)$user['id']);
if (!$myProjectIds) {
    flash('info', 'You are not assigned to any project yet.');
    redirect(BASE_URL . 'public/dashboard.php');
}

$statusFilter  = $_GET['status']     ?? null;   // pending | verified | rejected
$projectFilter = (int)($_GET['project_id'] ?? 0);

// Only show contributions for MY projects, never general fund
$filters = ['admin_project_ids' => $myProjectIds];
if ($statusFilter)  $filters['status']     = $statusFilter;
if ($projectFilter && in_array($projectFilter, $myProjectIds, true)) {
    $filters['project_id'] = $projectFilter;
}

$rows = contributions_all($filters);

// Summary totals across all my projects (ignoring status filter)
$summaryFilters = ['admin_project_ids' => $myProjectIds];
if ($projectFilter && in_array($projectFilter, $myProjectIds, true)) {
    $summaryFilters['project_id'] = $projectFilter;
}
$all = contributions_all($summaryFilters);

$totals = ['pending' => 0.0, 'verified' => 0.0, 'rejected' => 0.0];
foreach ($all as $c) {
    if (isset($totals[$c['status']])) $totals[$c['status']] += (float)$c['amount'];
}

// Only my projects, for the filter dropdown
$allProjects = projects_all();
$myProjects  = array_filter($allProjects, fn($p) => in_array((int)$p['id'], $myProjectIds, true));

$pageTitle = 'Contribution History';
require __DIR__ . '/../../includes/header.php';
?>
<h1>Contribution History</h1>
<p style="color:var(--text-dim);">
  Verified, pending, and rejected contributions across your assigned projects.
</p>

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
  <div style="display:flex; gap:10px; flex-wrap:wrap; align-items:center; margin-bottom:16px;">
    <strong>Filter:</strong>
    <a class="btn btn-ghost" href="history.php<?= $projectFilter ? '?project_id='.$projectFilter : '' ?>">All</a>
    <a class="btn btn-ghost" href="?status=pending<?= $projectFilter ? '&project_id='.$projectFilter : '' ?>">Pending</a>
    <a class="btn btn-ghost" href="?status=verified<?= $projectFilter ? '&project_id='.$projectFilter : '' ?>">Verified</a>
    <a class="btn btn-ghost" href="?status=rejected<?= $projectFilter ? '&project_id='.$projectFilter : '' ?>">Rejected</a>
    <span style="flex:1"></span>
    <form method="get" style="display:flex; gap:6px; align-items:center;">
      <?php if ($statusFilter): ?>
        <input type="hidden" name="status" value="<?= e($statusFilter) ?>">
      <?php endif; ?>
      <select class="form-control" name="project_id" style="padding:6px 10px; font-size:13px;">
        <option value="">All my projects</option>
        <?php foreach ($myProjects as $p): ?>
          <option value="<?= (int)$p['id'] ?>"
            <?= $projectFilter === (int)$p['id'] ? 'selected' : '' ?>>
            <?= e($p['title']) ?>
          </option>
        <?php endforeach; ?>
      </select>
      <button class="btn btn-ghost" type="submit">Apply</button>
    </form>
  </div>

  <?php if (empty($rows)): ?>
    <p style="color:var(--text-dim);">No contributions match the current filter.</p>
  <?php else: ?>
    <div style="overflow-x:auto;">
      <table style="width:100%; border-collapse:collapse; font-size:14px;">
        <thead>
          <tr style="text-align:left; border-bottom:1px solid var(--border);">
            <th style="padding:8px;">Date</th>
            <th style="padding:8px;">Member</th>
            <th style="padding:8px;">Project</th>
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
            <td style="padding:8px;"><?= e($c['project_title'] ?? '—') ?></td>
            <td style="padding:8px; font-weight:600;"><?= money($c['amount']) ?></td>
            <td style="padding:8px;"><?= e(ucfirst($c['method'])) ?></td>
            <td style="padding:8px;">
              <a href="<?= e(BASE_URL . 'public/file.php?path=' . rawurlencode($c['proof_image'])) ?>" target="_blank">View</a>
            </td>
            <td style="padding:8px; color:<?= $color ?>; font-weight:600;">
              <?= e($c['status']) ?>
              <?php if ($c['status'] === 'rejected' && $c['rejection_note']): ?>
                <div style="font-size:11px; color:var(--text-dim); font-weight:400;">
                  <?= e($c['rejection_note']) ?>
                </div>
              <?php endif; ?>
            </td>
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