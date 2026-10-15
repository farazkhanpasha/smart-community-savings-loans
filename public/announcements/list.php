<?php
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/announcements_repo.php';

$user = require_login();
$rows = announcements_all();

$pageTitle = 'Announcements';
require __DIR__ . '/../../includes/header.php';
?>
<p><a href="<?= e(BASE_URL) ?>public/dashboard.php">← Back to Dashboard</a></p>
<div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:10px;">
  <h1 style="margin:0;">Announcements</h1>
  <?php if ($user['role'] === 'super_admin'): ?>
    <a class="btn btn-primary" href="create.php">+ New announcement</a>
  <?php endif; ?>
</div>

<?php if (empty($rows)): ?>
  <div class="card"><p style="color:var(--text-dim); margin:0;">No announcements yet.</p></div>
<?php else: ?>
  <div style="margin-top:20px;">
    <?php foreach ($rows as $a): ?>
      <div class="card">
        <div style="display:flex; justify-content:space-between; align-items:flex-start; gap:10px;">
          <h2 style="margin:0;"><?= e($a['title']) ?></h2>
          <span style="color:var(--text-dim); font-size:12px; white-space:nowrap;">
            <?= e(date('d M Y', strtotime($a['created_at']))) ?>
          </span>
        </div>
        <p style="color:var(--text-dim); font-size:13px; margin:4px 0 12px;">
          by <?= e($a['creator_name']) ?>
        </p>
        <p style="white-space:pre-wrap; margin:0;"><?= e($a['body']) ?></p>

        <?php if ($user['role'] === 'super_admin'): ?>
          <form method="post" action="delete.php" style="margin-top:12px;"
                onsubmit="return confirm('Delete this announcement?');">
            <input type="hidden" name="id" value="<?= (int)$a['id'] ?>">
            <button class="btn btn-danger" style="padding:4px 10px; font-size:12px;">Delete</button>
          </form>
        <?php endif; ?>
      </div>
    <?php endforeach; ?>
  </div>
<?php endif; ?>

<?php require __DIR__ . '/../../includes/footer.php'; ?>