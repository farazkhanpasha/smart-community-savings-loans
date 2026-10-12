<?php
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/allocations_repo.php';
require_once __DIR__ . '/../../includes/projects_repo.php';
require_once __DIR__ . '/../../includes/contributions_repo.php';

$user = require_role('category_admin');

$myIds = admin_project_ids((int)$user['id']);
if (!$myIds) {
    flash('info', 'You have not been assigned to any projects yet.');
    redirect(BASE_URL . 'public/dashboard.php');
}

// Load all projects for filter dropdown
$allProjects = projects_all();
$myProjects  = array_filter($allProjects, fn($p) => in_array((int)$p['id'], $myIds, true));

// Project filter
$projectFilter = (int)($_GET['project_id'] ?? 0);
$targets = $projectFilter && in_array($projectFilter, $myIds, true)
    ? [$projectFilter]
    : $myIds;

// Gather allocations across all my projects
$allAllocs = [];
foreach ($targets as $pid) {
    foreach (allocations_for_project($pid) as $a) {
        $a['project_title'] = '';
        foreach ($myProjects as $p) {
            if ((int)$p['id'] === (int)$a['project_id']) {
                $a['project_title'] = $p['title'];
                break;
            }
        }
        $allAllocs[] = $a;
    }
}
usort($allAllocs, fn($a, $b) => strcmp($b['created_at'], $a['created_at']));

$totalAllocated = array_sum(array_column($allAllocs, 'amount'));

$pageTitle = 'Project Allocations';
require __DIR__ . '/../../includes/header.php';
?>
<h1>Allocations to My Projects</h1>
<p style="color:var(--text-dim);">
  Money allocated from the Central Fund by the Super Admin to projects you manage.
</p>

<div class="grid" style="margin:20px 0;">
  <div class="stat"><div class="label">Total Allocated</div>
    <div class="value" style="color:var(--primary);"><?= money($totalAllocated) ?></div></div>
  <div class="stat"><div class="label">Allocation Entries</div>
    <div class="value"><?= count($allAllocs) ?></div></div>
</div>

<div class="card">
  <div style="display:flex; gap:10px; flex-wrap:wrap; align-items:center; margin-bottom:16px;">
    <strong>Filter by project:</strong>
    <a class="btn btn-ghost" href="my.php">All</a>
    <?php foreach ($myProjects as $p): ?>
      <a class="btn btn-ghost" href="?project_id=<?= (int)$p['id'] ?>">
        <?= e($p['title']) ?>
      </a>
    <?php endforeach; ?>
  </div>

  <?php if (empty($allAllocs)): ?>
    <p style="color:var(--text-dim);">No allocations received yet.</p>
  <?php else: ?>
    <div style="overflow-x:auto;">
      <table style="width:100%; border-collapse:collapse; font-size:14px;">
        <thead>
          <tr style="text-align:left; border-bottom:1px solid var(--border);">
            <th style="padding:8px;">Date</th>
            <th style="padding:8px;">Project</th>
            <th style="padding:8px; text-align:right;">Amount</th>
            <th style="padding:8px;">Allocated by</th>
            <th style="padding:8px;">Note</th>
          </tr>
        </thead>
        <tbody>
        <?php foreach ($allAllocs as $a): ?>
          <tr style="border-bottom:1px solid var(--border);">
            <td style="padding:8px; color:var(--text-dim); font-size:12px; white-space:nowrap;">
              <?= e(date('d M Y H:i', strtotime($a['created_at']))) ?>
            </td>
            <td style="padding:8px;">
              <a href="../projects/view.php?id=<?= (int)$a['project_id'] ?>">
                <?= e($a['project_title']) ?>
              </a>
            </td>
            <td style="padding:8px; text-align:right; font-weight:600; color:var(--primary);">
              <?= money($a['amount']) ?>
            </td>
            <td style="padding:8px;"><?= e($a['admin_name']) ?></td>
            <td style="padding:8px; color:var(--text-dim); font-size:13px;">
              <?= e($a['note'] ?? '—') ?>
            </td>
          </tr>
        <?php endforeach; ?>
        </tbody>
        <tfoot>
          <tr style="border-top:2px solid var(--border);">
            <td colspan="2" style="padding:10px 8px; text-align:right; color:var(--text-dim);">
              <b>Total</b>
            </td>
            <td style="padding:10px 8px; text-align:right; font-weight:700; color:var(--primary);">
              <?= money($totalAllocated) ?>
            </td>
            <td colspan="2"></td>
          </tr>
        </tfoot>
      </table>
    </div>
  <?php endif; ?>
</div>

<?php require __DIR__ . '/../../includes/footer.php'; ?>