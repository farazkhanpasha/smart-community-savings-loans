<?php
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/projects_repo.php';

$projects = projects_all();
$pageTitle = 'Projects';
require __DIR__ . '/../../includes/header.php';
?>
<?php if (current_user()): ?>
  <p><a href="<?= e(BASE_URL) ?>public/dashboard.php">← Back to Dashboard</a></p>
<?php else: ?>
  <p><a href="<?= e(BASE_URL) ?>public/landing.php">← Back to Home</a></p>
<?php endif; ?>
<h1>Community Projects</h1>
<p style="color:var(--text-dim);">
  Browse community projects and see live progress.<?= current_user() ? '' : ' Sign in to contribute.' ?>
</p>

<?php if (empty($projects)): ?>
  <div class="card"><p style="color:var(--text-dim); margin:0;">No projects yet.</p></div>
<?php else: ?>
  <div class="grid" style="margin-top:20px; grid-template-columns: repeat(auto-fit, minmax(290px, 1fr));">
    <?php foreach ($projects as $p):
      $fin = project_financials((int)$p['id']);
      $raised = $fin['contributions'] + $fin['allocations'];
      $target = (float)$p['target_amount'];
      $pct    = $target > 0 ? min(100, round($raised / $target * 100)) : 0;
      $badgeCls = $p['status'] === 'completed' ? 'badge-success' : ($p['status'] === 'open' ? 'badge-info' : 'badge-neutral');
    ?>
      <div class="card card-interactive" style="margin:0;">
        <div style="display:flex; justify-content:space-between; align-items:flex-start; gap:10px;">
          <h3 style="margin:0;"><?= e($p['title']) ?></h3>
          <span class="badge <?= $badgeCls ?>"><?= e(ucfirst((string)$p['status'])) ?></span>
        </div>
        <p style="color:var(--text-dim); font-size:13.5px; min-height:42px; margin:10px 0 14px;">
          <?= e(mb_strimwidth($p['description'] ?? '', 0, 120, '…')) ?>
        </p>
        <div class="progress-track" style="margin:0 0 10px;">
          <div class="progress-fill" style="width:<?= $pct ?>%;"></div>
        </div>
        <div style="display:flex; justify-content:space-between; font-size:13px; margin-bottom:16px;">
          <span class="num" style="color:var(--success); font-weight:700;"><?= money($raised) ?></span>
          <span class="num" style="color:var(--text-dim);">of <?= money($target) ?> · <?= $pct ?>%</span>
        </div>
        <a class="btn btn-primary btn-block" style="margin-top:auto;"
           href="view.php?id=<?= (int)$p['id'] ?>">View details</a>
      </div>
    <?php endforeach; ?>
  </div>
<?php endif; ?>

<?php require __DIR__ . '/../../includes/footer.php'; ?>