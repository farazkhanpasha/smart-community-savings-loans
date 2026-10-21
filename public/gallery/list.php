<?php
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/media_repo.php';
require_once __DIR__ . '/../../includes/projects_repo.php';

$user = require_login();

$projectFilter = (int)($_GET['project_id'] ?? 0);
$items    = media_all($projectFilter ?: null);
$projects = projects_all();

$pageTitle = 'Media Gallery';
require __DIR__ . '/../../includes/header.php';
?>
<p><a href="<?= e(BASE_URL) ?>public/dashboard.php">← Back to Dashboard</a></p>
<div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:10px;">
  <h1 style="margin:0;">Media Gallery</h1>
  <?php if (in_array($user['role'], ['super_admin','category_admin'], true)): ?>
    <a class="btn btn-primary" href="upload.php">+ Upload media</a>
  <?php endif; ?>
</div>
<p style="color:var(--text-dim);">Visual progress of community projects.</p>

<div class="card">
  <strong>Filter by project:</strong>
  <a class="btn btn-ghost" href="list.php">All</a>
  <?php foreach ($projects as $p): ?>
    <a class="btn btn-ghost" href="?project_id=<?= (int)$p['id'] ?>">
      <?= e($p['title']) ?>
    </a>
  <?php endforeach; ?>
</div>

<?php if (empty($items)): ?>
  <div class="card"><p style="color:var(--text-dim); margin:0;">No media uploaded yet.</p></div>
<?php else: ?>
  <div class="grid" style="grid-template-columns: repeat(auto-fill, minmax(240px, 1fr)); gap:16px;">
    <?php foreach ($items as $m): ?>
      <div class="card" style="margin:0; padding:12px;">
        <?php if ($m['file_type'] === 'image'): ?>
          <a href="<?= e(BASE_URL . 'public/file.php?path=' . rawurlencode($m['file_path'])) ?>" target="_blank">
            <img src="<?= e(BASE_URL . 'public/file.php?path=' . rawurlencode($m['file_path'])) ?>" alt=""
                 style="width:100%; height:180px; object-fit:cover; border-radius:6px;">
          </a>
        <?php else: ?>
          <video controls style="width:100%; height:180px; border-radius:6px; background:#000;">
            <source src="<?= e(BASE_URL . 'public/file.php?path=' . rawurlencode($m['file_path'])) ?>">
          </video>
        <?php endif; ?>

        <div style="margin-top:10px;">
          <div style="font-weight:600;"><?= e($m['title']) ?></div>
          <div style="color:var(--text-dim); font-size:12px; margin-top:2px;">
            <?= e($m['project_title']) ?> ·
            <?= e(date('d M Y', strtotime($m['created_at']))) ?>
          </div>
          <?php if ($m['description']): ?>
            <div style="color:var(--text-dim); font-size:12px; margin-top:6px;">
              <?= nl2br(e(mb_strimwidth($m['description'], 0, 100, '…'))) ?>
            </div>
          <?php endif; ?>
          <div style="font-size:11px; color:var(--text-dim); margin-top:6px;">
            by <?= e($m['uploader_name']) ?>
          </div>

          <?php if ($user['role'] === 'super_admin'): ?>
            <form method="post" action="delete.php" style="margin-top:8px;"
                  onsubmit="return confirm('Delete this media?');">
              <input type="hidden" name="id" value="<?= (int)$m['id'] ?>">
              <button class="btn btn-danger" style="padding:3px 8px; font-size:11px;">Delete</button>
            </form>
          <?php endif; ?>
        </div>
      </div>
    <?php endforeach; ?>
  </div>
<?php endif; ?>

<?php require __DIR__ . '/../../includes/footer.php'; ?>