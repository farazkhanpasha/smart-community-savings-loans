<?php
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/expenses_repo.php';
require_once __DIR__ . '/../../includes/projects_repo.php';

$user = require_role('super_admin');

$statusFilter  = $_GET['status']  ?? null;   // pending | verified | rejected
$projectFilter = (int)($_GET['project_id'] ?? 0);

$filters = [];
if ($statusFilter)   $filters['status']     = $statusFilter;
if ($projectFilter)  $filters['project_id'] = $projectFilter;

$rows     = expenses_all($filters);
$projects = projects_all();

// Totals per status (unfiltered by status so the header always shows everything)
$all = expenses_all($projectFilter ? ['project_id' => $projectFilter] : []);
$totals = ['pending' => 0.0, 'verified' => 0.0, 'rejected' => 0.0];
foreach ($all as $e) {
    if (isset($totals[$e['status']])) $totals[$e['status']] += (float)$e['amount'];
}

$pageTitle = 'All Expenses';
require __DIR__ . '/../../includes/header.php';
?>
<h1>All Project Expenses</h1>
<p style="color:var(--text-dim);">Complete expense ledger across all projects.</p>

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
    <a class="btn btn-ghost" href="?<?= $projectFilter ? 'project_id='.$projectFilter : '' ?>">All</a>
    <a class="btn btn-ghost" href="?status=pending<?= $projectFilter ? '&project_id='.$projectFilter : '' ?>">Pending</a>
    <a class="btn btn-ghost" href="?status=verified<?= $projectFilter ? '&project_id='.$projectFilter : '' ?>">Verified</a>
    <a class="btn btn-ghost" href="?status=rejected<?= $projectFilter ? '&project_id='.$projectFilter : '' ?>">Rejected</a>
    <span style="flex:1"></span>
    <form method="get" style="display:flex; gap:6px; align-items:center;">
      <?php if ($statusFilter): ?>
        <input type="hidden" name="status" value="<?= e($statusFilter) ?>">
      <?php endif; ?>
      <select class="form-control" name="project_id" style="padding:6px 10px; font-size:13px;">
        <option value="">All projects</option>
        <?php foreach ($projects as $p): ?>
          <option value="<?= (int)$p['id'] ?>" <?= $projectFilter === (int)$p['id'] ? 'selected' : '' ?>>
            <?= e($p['title']) ?>
          </option>
        <?php endforeach; ?>
      </select>
      <button class="btn btn-ghost" type="submit">Apply</button>
    </form>
  </div>

  <?php if (empty($rows)): ?>
    <p style="color:var(--text-dim);">No expenses match the current filter.</p>
  <?php else: ?>
    <div style="overflow-x:auto;">
      <table style="width:100%; border-collapse:collapse; font-size:14px;">
        <thead>
          <tr style="text-align:left; border-bottom:1px solid var(--border);">
            <th style="padding:8px;">Date</th>
            <th style="padding:8px;">Project</th>
            <th style="padding:8px;">Submitted by</th>
            <th style="padding:8px;">Title</th>
            <th style="padding:8px;">Type</th>
            <th style="padding:8px;">Amount</th>
            <th style="padding:8px;">Proof</th>
            <th style="padding:8px;">Status</th>
            <th style="padding:8px;">Verified by</th>
          </tr>
        </thead>
        <tbody>
        <?php foreach ($rows as $e):
          $color = match($e['status']) {
            'verified' => 'var(--success)',
            'pending'  => 'var(--warning)',
            'rejected' => 'var(--danger)',
            default    => 'var(--text)',
          };
        ?>
          <tr style="border-bottom:1px solid var(--border);">
            <td style="padding:8px; color:var(--text-dim); font-size:12px;">
              <?= e(date('d M Y', strtotime($e['created_at']))) ?>
            </td>
            <td style="padding:8px;">
              <a href="<?= e(BASE_URL) ?>public/projects/view.php?id=<?= (int)$e['project_id'] ?>">
                <?= e($e['project_title']) ?>
              </a>
            </td>
            <td style="padding:8px;"><?= e($e['submitter_name']) ?></td>
            <td style="padding:8px;"><?= e($e['title']) ?></td>
            <td style="padding:8px;"><span class="pill"><?= e($e['expense_type']) ?></span></td>
            <td style="padding:8px; font-weight:600;"><?= money($e['amount']) ?></td>
            <td style="padding:8px;">
              <a href="<?= e(BASE_URL . 'public/file.php?path=' . rawurlencode($e['proof_image'])) ?>" target="_blank">View</a>
            </td>
            <td style="padding:8px; color:<?= $color ?>; font-weight:600;">
              <?= e($e['status']) ?>
              <?php if ($e['status'] === 'rejected' && $e['rejection_note']): ?>
                <div style="font-size:11px; color:var(--text-dim); font-weight:400;">
                  <?= e($e['rejection_note']) ?>
                </div>
              <?php endif; ?>
            </td>
            <td style="padding:8px; color:var(--text-dim); font-size:12px;">
              <?= e($e['verifier_name'] ?? '—') ?>
            </td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</div>

<?php require __DIR__ . '/../../includes/footer.php'; ?>