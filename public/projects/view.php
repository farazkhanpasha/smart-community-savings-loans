<?php
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/projects_repo.php';
require_once __DIR__ . '/../../includes/allocations_repo.php';
require_once __DIR__ . '/../../includes/expenses_repo.php';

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
$expenses = expenses_public_for_project($id);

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
    <?php if ((current_user()['role'] ?? '') === 'super_admin' && $project['status'] !== 'completed'): ?>
      · <a href="settle.php?id=<?= (int)$id ?>" class="btn btn-small btn-primary" style="padding: 2px 8px; font-size: 11px;">Settle & Close</a>
    <?php endif; ?>
  </p>

<div class="grid" style="margin:20px 0;">
  <div class="stat"><div class="label">Target</div>
    <div class="value"><?= money($target) ?></div></div>

  <div class="stat"><div class="label">Member Contributions</div>
    <div class="value" style="color:var(--success);"><?= money($fin['contributions']) ?></div>
    <div style="font-size:11px; color:var(--text-dim); margin-top:4px;">
      From community members
    </div>
  </div>

  <div class="stat"><div class="label">Allocations</div>
    <div class="value" style="color:var(--primary);"><?= money($fin['allocations']) ?></div>
    <div style="font-size:11px; color:var(--text-dim); margin-top:4px;">
      From Central Fund
    </div>
  </div>

  <div class="stat"><div class="label">Expenses</div>
    <div class="value" style="color:var(--warning);"><?= money($fin['expenses']) ?></div></div>
</div>

<?php
  require_once __DIR__ . '/../../includes/projects_repo.php';
  $surplusPos = project_surplus_position($id);
?>
<?php if ($surplusPos['total_surplus'] > 0): ?>
  <div class="card" style="border-color: rgba(245,158,11,.4); background: rgba(245,158,11,.06);">
    <h3 style="margin-top:0; color:var(--warning);">💰 Project Surplus</h3>
    <p style="margin:0 0 12px;">
      This project has raised <b><?= money($surplusPos['total_surplus']) ?></b>
      beyond its target of <?= money($surplusPos['target']) ?>.
    </p>
    <div class="grid" style="grid-template-columns: repeat(auto-fit, minmax(160px, 1fr)); gap:12px;">
      <div>
        <div style="color:var(--text-dim); font-size:11px; text-transform:uppercase;">Total Surplus</div>
        <div style="font-size:20px; font-weight:700; color:var(--warning);"><?= money($surplusPos['total_surplus']) ?></div>
      </div>
      <div>
        <div style="color:var(--text-dim); font-size:11px; text-transform:uppercase;">Transferred to Central Fund</div>
        <div style="font-size:20px; font-weight:700;"><?= money($surplusPos['transferred']) ?></div>
      </div>
      <div>
        <div style="color:var(--text-dim); font-size:11px; text-transform:uppercase;">Available to Transfer</div>
        <div style="font-size:20px; font-weight:700; color:var(--primary);"><?= money($surplusPos['available']) ?></div>
      </div>
    </div>
    <?php if ((current_user()['role'] ?? '') === 'super_admin' && $surplusPos['available'] > 0): ?>
      <a class="btn btn-primary" style="margin-top:14px;"
         href="transfer_surplus.php?id=<?= (int)$id ?>">
        Transfer surplus to Central Fund
      </a>
    <?php endif; ?>
  </div>
<?php endif; ?>

<?php
  $memberPct = $target > 0 ? min(100, round($fin['contributions'] / $target * 100)) : 0;
  $allocPct  = $target > 0 ? min(100 - $memberPct, round($fin['allocations'] / $target * 100)) : 0;
  $totalPct  = $target > 0 ? round($raised / $target * 100) : 0;
  $over      = max(0, $raised - $target);
?>

<div class="card">
  <div style="display:flex; justify-content:space-between; font-size:13px; margin-bottom:8px;">
    <span><b>Funding progress</b></span>
    <span style="color:var(--text-dim);"><?= $totalPct ?>% of target</span>
  </div>

  <!-- Stacked bar: green = member contributions, blue = allocations -->
  <div style="background:var(--bg); border-radius:8px; overflow:hidden; height:16px; display:flex;">
    <div style="background:var(--success); height:100%; width:<?= $memberPct ?>%;"
         title="Member contributions: <?= money($fin['contributions']) ?>"></div>
    <div style="background:var(--primary); height:100%; width:<?= $allocPct ?>%;"
         title="Allocations from Central Fund: <?= money($fin['allocations']) ?>"></div>
  </div>

  <!-- Legend -->
  <div style="display:flex; gap:16px; flex-wrap:wrap; margin-top:12px; font-size:13px;">
    <div>
      <span style="display:inline-block; width:10px; height:10px; background:var(--success); border-radius:2px; margin-right:6px;"></span>
      Members: <b><?= money($fin['contributions']) ?></b>
      <span style="color:var(--text-dim);">(<?= $memberPct ?>%)</span>
    </div>
    <div>
      <span style="display:inline-block; width:10px; height:10px; background:var(--primary); border-radius:2px; margin-right:6px;"></span>
      Central Fund: <b><?= money($fin['allocations']) ?></b>
      <span style="color:var(--text-dim);">(<?= $allocPct ?>%)</span>
    </div>
  </div>

  <!-- Summary -->
  <div style="margin-top:14px; padding-top:14px; border-top:1px solid var(--border); display:flex; justify-content:space-between; flex-wrap:wrap; gap:12px; font-size:14px;">
    <div>
      <span style="color:var(--text-dim);">Total funding:</span>
      <b><?= money($raised) ?></b>
      <span style="color:var(--text-dim);">of target <?= money($target) ?></span>
    </div>
    <div>
      <span style="color:var(--text-dim);">Available for project:</span>
      <b style="color:var(--primary);"><?= money($fin['available']) ?></b>
    </div>
  </div>

  <?php if ($over > 0): ?>
    <div style="margin-top:14px; padding:10px 14px;
                background: rgba(245,158,11,.08);
                border-left: 3px solid var(--warning);
                border-radius: 6px; font-size:13px;">
      ⚠️ <b>Over-funded by <?= money($over) ?></b> — this project has received more than its target.
      The surplus remains in the project's available balance for future expenses.
    </div>
  <?php endif; ?>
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

<div class="card">
  <h2 style="margin-top:0;">Project expense history</h2>
  <p style="color:var(--text-dim);">Verified expenses are included in the expense total and available balance. Pending expenses are shown for transparency and do not affect either figure. Rejected expenses are omitted. Supporting proof files are not publicly exposed.</p>
  <?php if (empty($expenses)): ?>
    <p style="color:var(--text-dim);">No public expense records yet.</p>
  <?php else: ?>
    <table style="width:100%; border-collapse:collapse; font-size:14px;">
      <thead><tr style="text-align:left; border-bottom:1px solid var(--border);"><th style="padding:8px;">Expense</th><th style="padding:8px;">Category</th><th style="padding:8px;">Amount</th><th style="padding:8px;">Date</th><th style="padding:8px;">Status</th></tr></thead>
      <tbody><?php foreach ($expenses as $expense): ?><tr style="border-bottom:1px solid var(--border);">
        <td style="padding:8px;"><?= e($expense['title']) ?></td><td style="padding:8px;"><?= e(ucfirst($expense['expense_type'])) ?></td>
        <td style="padding:8px;"><?= money($expense['amount']) ?></td><td style="padding:8px;"><?= e(date('d M Y', strtotime($expense['created_at']))) ?></td>
        <td style="padding:8px;"><span class="pill"><?= e(ucfirst($expense['status'])) ?></span></td>
      </tr><?php endforeach; ?></tbody>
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
