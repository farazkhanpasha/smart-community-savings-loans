<?php
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/projects_repo.php';
require_once __DIR__ . '/../../includes/allocations_repo.php';

$id = (int)input('id', 0);
$project = projects_find($id);
if (!$project) {
    http_response_code(404);
    $pageTitle = 'Not found';
    require __DIR__ . '/../../includes/header.php';
    echo '<div class="card"><h2>Project not found</h2><p><a href="list.php">Back to projects</a></p></div>';
    require __DIR__ . '/../../includes/footer.php';
    exit;
}

$fin     = project_financials($id);
$raised  = $fin['contributions'] + $fin['allocations'];
$target  = (float)$project['target_amount'];
$pct     = $target > 0 ? min(100, round($raised / $target * 100)) : 0;
$allocs  = allocations_for_project($id);

$pageTitle = $project['title'];
require __DIR__ . '/../../includes/header.php';
?>
<p>
  <a href="list.php">← All projects</a>
  <?php if (in_array(current_user()['role'] ?? '', ['super_admin','category_admin'], true)): ?>
    · <a href="report.php?id=<?= (int)$project['id'] ?>">📊 Financial Report</a>
  <?php endif; ?>
</p>
<h1><?= e($project['title']) ?> <span class="pill"><?= e($project['status']) ?></span></h1>
<p style="color:var(--text-dim);">
  Managed by: <b><?= e($project['admin_name'] ?? '— unassigned —') ?></b>
  · Created by: <?= e($project['creator_name'] ?? '—') ?>
  · <?= e(date('d M Y', strtotime($project['created_at']))) ?>
</p>

<div class="grid" style="margin:20px 0;">
  <div class="stat"><div class="label">Target</div>     <div class="value"><?= money($target) ?></div></div>
  <div class="stat"><div class="label">Contributions</div><div class="value" style="color:var(--success);"><?= money($fin['contributions']) ?></div></div>
  <div class="stat"><div class="label">Allocations</div><div class="value" style="color:var(--primary);"><?= money($fin['allocations']) ?></div></div>
  <div class="stat"><div class="label">Expenses</div>    <div class="value" style="color:var(--warning);"><?= money($fin['expenses']) ?></div></div>
</div>

<div class="card">
  <div style="background:var(--bg); border-radius:8px; overflow:hidden; height:12px; margin-bottom:10px;">
    <div style="background:var(--primary); height:100%; width:<?= $pct ?>%;"></div>
  </div>
  <p style="text-align:center; color:var(--text-dim); margin:0;">
    <?= $pct ?>% funded
    · Available for project: <b><?= money($fin['available']) ?></b>
  </p>
</div>

<div class="card">
  <h2 style="margin-top:0;">About this project</h2>
  <p><?= nl2br(e($project['description'] ?? '—')) ?></p>
</div>

<div class="card">
  <h2 style="margin-top:0;">Allocations from Central Fund</h2>
  <?php if (empty($allocs)): ?>
    <p style="color:var(--text-dim);">No allocations yet.</p>
  <?php else: ?>
    <table style="width:100%; border-collapse:collapse; font-size:14px;">
      <thead>
        <tr style="text-align:left; border-bottom:1px solid var(--border);">
          <th style="padding:8px;">Date</th>
          <th style="padding:8px;">Amount</th>
          <th style="padding:8px;">Allocated by</th>
          <th style="padding:8px;">Note</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($allocs as $a): ?>
          <tr style="border-bottom:1px solid var(--border);">
            <td style="padding:8px; color:var(--text-dim); font-size:12px;">
              <?= e(date('d M Y', strtotime($a['created_at']))) ?>
            </td>
            <td style="padding:8px; font-weight:600;"><?= money($a['amount']) ?></td>
            <td style="padding:8px;"><?= e($a['admin_name']) ?></td>
            <td style="padding:8px; color:var(--text-dim);"><?= e($a['note'] ?? '—') ?></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  <?php endif; ?>
</div>

<?php if (current_user()): ?>
  <div class="card" style="text-align:center;">
    <p style="color:var(--text-dim);">Want to help fund this project?</p>
    <a class="btn btn-primary"
       href="<?= e(BASE_URL) ?>public/contributions/add.php?project_id=<?= (int)$project['id'] ?>">
      Contribute to this project
    </a>
  </div>
<?php else: ?>
  <div class="card" style="text-align:center;">
    <p style="color:var(--text-dim);">Sign in to contribute to this project.</p>
    <a class="btn btn-primary" href="<?= e(BASE_URL) ?>public/login.php">Sign in</a>
  </div>
<?php endif; ?>

<?php require __DIR__ . '/../../includes/footer.php'; ?>