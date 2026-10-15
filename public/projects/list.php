<?php
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/projects_repo.php';

$projects = projects_all();
$pageTitle = 'Projects';
require __DIR__ . '/../../includes/header.php';
?>
<p><a href="<?= e(BASE_URL) ?>public/dashboard.php">← Back to Dashboard</a></p>
<h1>Community Projects</h1>
<p style="color:var(--text-dim);">
  Browse community projects and see live progress. Sign in to contribute.
</p>

<?php if (empty($projects)): ?>
  <div class="card"><p style="color:var(--text-dim);">No projects yet.</p></div>
<?php else: ?>
  <div class="grid" style="margin-top:20px;">
    <?php foreach ($projects as $p):
      $fin = project_financials((int)$p['id']);
      $raised = $fin['contributions'] + $fin['allocations'];
      $target = (float)$p['target_amount'];
      $pct    = $target > 0 ? min(100, round($raised / $target * 100)) : 0;
    ?>
      <div class="card" style="margin:0;">
        <div style="display:flex; justify-content:space-between; align-items:center;">
          <h3 style="margin:0;"><?= e($p['title']) ?></h3>
          <span class="pill"><?= e($p['status']) ?></span>
        </div>
        <p style="color:var(--text-dim); font-size:13px; min-height:40px;">
          <?= e(mb_strimwidth($p['description'] ?? '', 0, 120, '…')) ?>
        </p>
        <div style="background:var(--bg); border-radius:6px; overflow:hidden; height:8px; margin:10px 0;">
          <div style="background:var(--primary); height:100%; width:<?= $pct ?>%;"></div>
        </div>
        <div style="display:flex; justify-content:space-between; font-size:13px;">
          <span style="color:var(--success);"><?= money($raised) ?></span>
          <span style="color:var(--text-dim);">of <?= money($target) ?> · <?= $pct ?>%</span>
        </div>
        <a class="btn btn-primary" style="margin-top:14px; width:100%; text-align:center;"
           href="view.php?id=<?= (int)$p['id'] ?>">View details</a>
      </div>
    <?php endforeach; ?>
  </div>
<?php endif; ?>

<?php require __DIR__ . '/../../includes/footer.php'; ?>