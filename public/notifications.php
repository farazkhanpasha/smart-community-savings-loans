<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/notifications_repo.php';

$user = require_login();

// Mark single as read
verify_csrf();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (input('action') === 'mark_all') {
        notifications_mark_all_read((int)$user['id']);
        flash('success', 'All notifications marked as read.');
        redirect(BASE_URL . 'public/notifications.php');
    }
    if (input('action') === 'mark_one') {
        $id = (int)input('id', 0);
        notification_mark_read($id, (int)$user['id']);
        redirect(BASE_URL . 'public/notifications.php');
    }
}

// Auto-mark as read on GET (viewing the page = read)
if (isset($_GET['auto_read'])) {
    notifications_mark_all_read((int)$user['id']);
    redirect(BASE_URL . 'public/notifications.php');
}

$items = notifications_for_user((int)$user['id']);
$unread = notifications_unread_count((int)$user['id']);

$pageTitle = 'Notifications';
require __DIR__ . '/../includes/header.php';
?>
<div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:10px;">
  <h1 style="margin:0;">Notifications</h1>
  <?php if ($unread > 0): ?>
    <form method="post" style="display:inline;">
      <input type="hidden" name="action" value="mark_all">
      <button class="btn btn-ghost" type="submit">Mark all as read</button>
    </form>
  <?php endif; ?>
</div>
<p style="color:var(--text-dim);">
  <?= $unread > 0 ? "You have <b style=\"color:var(--warning);\">$unread</b> unread." : 'You are all caught up. 🎉' ?>
</p>

<div class="card">
  <?php if (empty($items)): ?>
    <p style="color:var(--text-dim);">No notifications yet.</p>
  <?php else: ?>
    <ul style="list-style:none; padding:0; margin:0;">
      <?php foreach ($items as $n): ?>
        <li style="padding:14px 0; border-bottom:1px solid var(--border);
                   <?= !$n['is_read'] ? 'background:rgba(56,189,248,.05); padding-left:10px; border-radius:6px;' : '' ?>">
          <div style="display:flex; justify-content:space-between; align-items:flex-start; gap:10px;">
            <div style="flex:1;">
              <div style="font-weight:<?= $n['is_read'] ? '500' : '700' ?>;">
                <?php if (!$n['is_read']): ?>
                  <span style="color:var(--primary);">●</span>
                <?php endif; ?>
                <?= e($n['title']) ?>
              </div>
              <?php if ($n['body']): ?>
                <div style="color:var(--text-dim); font-size:13px; margin-top:4px;">
                  <?= nl2br(e($n['body'])) ?>
                </div>
              <?php endif; ?>
              <?php if ($n['link']): ?>
                <div style="margin-top:8px;">
                  <a class="btn btn-ghost" style="padding:3px 10px; font-size:12px;"
                     href="<?= e($n['link']) ?>">Open</a>
                </div>
              <?php endif; ?>
              <div style="color:var(--text-dim); font-size:11px; margin-top:6px;">
                <?= e(date('d M Y H:i', strtotime($n['created_at']))) ?>
              </div>
            </div>
            <?php if (!$n['is_read']): ?>
              <form method="post" style="display:inline; flex-shrink:0;">
                <input type="hidden" name="action" value="mark_one">
                <input type="hidden" name="id" value="<?= (int)$n['id'] ?>">
                <button class="btn btn-ghost" style="padding:3px 10px; font-size:11px;"
                        title="Mark as read">✓ Read</button>
              </form>
            <?php endif; ?>
          </div>
        </li>
      <?php endforeach; ?>
    </ul>
  <?php endif; ?>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>