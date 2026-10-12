<?php
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/projects_repo.php';
require_once __DIR__ . '/../../includes/allocations_repo.php';
require_once __DIR__ . '/../../includes/contributions_repo.php';

$user = require_role('category_admin');

$myIds = admin_project_ids((int)$user['id']);
if (!$myIds) {
    flash('info', 'You have not been assigned to any projects yet.');
    redirect(BASE_URL . 'public/dashboard.php');
}

$allProjects = projects_all();
$myProjects  = array_filter($allProjects, fn($p) => in_array((int)$p['id'], $myIds, true));

// Aggregate totals
$totals = ['contrib'=>0, 'alloc'=>0, 'exp'=>0, 'avail'=>0, 'target'=>0];
foreach ($myProjects as $p) {
    $fin = project_financials((int)$p['id']);
    $totals['contrib'] += $fin['contributions'];
    $totals['alloc']   += $fin['allocations'];
    $totals['exp']     += $fin['expenses'];
    $totals['avail']   += $fin['available'];
    $totals['target']  += (float)$p['target_amount'];
}

$pageTitle = 'My Projects';
require __DIR__ . '/../../includes/header.php';
?>
<h1>My Projects</h1>
<p style="color:var(--text-dim);">All projects assigned to you, with consolidated financial totals.</p>

<div class="grid" style="margin:20px 0;">
  <div class="stat"><div class="label">Assigned Projects</div>   <div class="value"><?= count($myProjects) ?></div></div>
  <div class="stat"><div class="label">Total Target</div>        <div class="value"><?= money($totals['target']) ?></div></div>
  <div class="stat"><div class="label">Total Contributions</div> <div class="value" style="color:var(--success);"><?= money($totals['contrib']) ?></div></div>
  <div class="stat"><div class="label">Total Allocations</div>   <div class="value" style="color:var(--primary);"><?= money($totals['alloc']) ?></div></div>
  <div class="stat"><div class="label">Total Expenses</div>      <div class="value" style="color:var(--danger);"><?= money($totals['exp']) ?></div></div>
  <div class="stat"><div class="label">Total Available</div>     <div class="value" style="color:var(--warning);"><?= money($totals['avail']) ?></div></div>
</div>

<?php if (empty($myProjects)): ?>
  <div class="card"><p style="color:var(--text-dim);">No projects assigned.</p></div>
<?php else: ?>
  <div class="grid" style="grid-template-columns: repeat(auto-fit, minmax(320px, 1fr)); gap:16px;">
    <?php foreach ($myProjects as $p):
      $fin    = project_financials((int)$p['id']);
      $raised = $fin['contributions'] + $fin['allocations'];
      $target = (float)$p['target_amount'];
      $pct    = $target > 0 ? min(100, round($raised / $target * 100)) : 0;
    ?>
      <div class="card" style="margin:0;">
        <div style="display:flex; justify-content:space-between; align-items:flex-start; gap:10px;">
          <h3 style="margin:0;"><?= e($p['title']) ?></h3>
          <span class="pill"><?= e($p['status']) ?></span>
        </div>

        <div style="background:var(--bg); border-radius:6px; overflow:hidden; height:8px; margin:12px 0;">
          <div style="background:var(--primary); height:100%; width:<?= $pct ?>%;"></div>
        </div>

        <table style="width:100%; font-size:13px; margin-top:6px;">
          <tr>
            <td style="padding:4px 0; color:var(--text-dim);">Target</td>
            <td style="padding:4px 0; text-align:right;"><?= money($target) ?></td>
          </tr>
          <tr>
            <td style="padding:4px 0; color:var(--text-dim);">Contributions</td>
            <td style="padding:4px 0; text-align:right; color:var(--success);"><?= money($fin['contributions']) ?></td>
          </tr>
          <tr>
            <td style="padding:4px 0; color:var(--text-dim);">Allocations</td>
            <td style="padding:4px 0; text-align:right; color:var(--primary);"><?= money($fin['allocations']) ?></td>
          </tr>
          <tr>
            <td style="padding:4px 0; color:var(--text-dim);">Expenses</td>
            <td style="padding:4px 0; text-align:right; color:var(--danger);"><?= money($fin['expenses']) ?></td>
          </tr>
          <tr style="border-top:1px solid var(--border);">
            <td style="padding:6px 0; color:var(--text-dim);"><b>Available</b></td>
            <td style="padding:6px 0; text-align:right; font-weight:700;"><?= money($fin['available']) ?></td>
          </tr>
        </table>

        <div style="display:flex; gap:8px; margin-top:14px;">
          <a class="btn btn-primary" style="flex:1; text-align:center; padding:6px 10px; font-size:13px;"
             href="view.php?id=<?= (int)$p['id'] ?>">View</a>
          <a class="btn btn-ghost" style="flex:1; text-align:center; padding:6px 10px; font-size:13px;"
             href="report.php?id=<?= (int)$p['id'] ?>">Report</a>
        </div>
      </div>
    <?php endforeach; ?>
  </div>
<?php endif; ?>

<?php require __DIR__ . '/../../includes/footer.php'; ?>