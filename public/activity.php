<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/activity_repo.php';

$user = require_login();
$items = activity_feed(50);

$pageTitle = 'Activity Feed';
require __DIR__ . '/../includes/header.php';
?>
<p><a href="<?= e(BASE_URL) ?>public/dashboard.php">← Back to Dashboard</a></p>
<h1>Community Activity</h1>
<p style="color:var(--text-dim);">Recent happenings across the community — contributions, projects, expenses, loans, and new members.</p>

<div class="card">
  <?php if (empty($items)): ?>
    <p style="color:var(--text-dim);">No activity yet.</p>
  <?php else: ?>
    <ul style="list-style:none; padding:0; margin:0;">
      <?php foreach ($items as $item): ?>
        <li style="display:flex; gap:14px; padding:14px 0; border-bottom:1px solid var(--border);">
          <div style="font-size:24px; line-height:1;"><?= $item['icon'] ?></div>
          <div style="flex:1;">
            <div style="color:<?= $item['color'] ?>; font-size:14px;">
              <?php if ($item['link']): ?>
                <a href="<?= e($item['link']) ?>" style="color:inherit; text-decoration:none;">
                  <?= e($item['text']) ?>
                </a>
              <?php else: ?>
                <?= e($item['text']) ?>
              <?php endif; ?>
            </div>
            <div style="color:var(--text-dim); font-size:12px; margin-top:4px;">
              <?= e(date('d M Y H:i', strtotime($item['when']))) ?>
            </div>
          </div>
        </li>
      <?php endforeach; ?>
    </ul>
  <?php endif; ?>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>