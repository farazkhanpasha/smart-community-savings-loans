<?php
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/complaints_repo.php';

$user = require_login();

// Optional close action
if ($_SERVER['REQUEST_METHOD'] === 'POST' && input('action') === 'close') {
    $id = (int)input('id', 0);
    $c = complaint_find($id);
verify_csrf();

    if ($c && (int)$c['member_id'] === (int)$user['id']) {
        complaint_close($id, (int)$user['id']);
        flash('success', 'Ticket closed.');
    }
    redirect(BASE_URL . 'public/complaints/my.php');
}

$items = complaints_for_member((int)$user['id']);

$pageTitle = 'My Complaints';
require __DIR__ . '/../../includes/header.php';
?>
<div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:10px;">
  <h1 style="margin:0;">My Complaints</h1>
  <a class="btn btn-primary" href="new.php">+ New complaint</a>
</div>
<p style="color:var(--text-dim);">Track your submitted complaints and admin replies.</p>

<?php if (empty($items)): ?>
  <div class="card"><p style="color:var(--text-dim); margin:0;">You have not submitted any complaints yet.</p></div>
<?php else: ?>
  <?php foreach ($items as $c):
    $color = match($c['status']) {
        'open'     => 'var(--warning)',
        'answered' => 'var(--success)',
        'closed'   => 'var(--text-dim)',
        default    => 'var(--text)',
    };
  ?>
    <div class="card">
      <div style="display:flex; justify-content:space-between; align-items:flex-start; gap:12px; flex-wrap:wrap;">
        <div>
          <h3 style="margin:0;"><?= e($c['subject']) ?></h3>
          <div style="color:var(--text-dim); font-size:12px; margin-top:4px;">
            <span class="pill"><?= e($c['category']) ?></span> ·
            Submitted <?= e(date('d M Y H:i', strtotime($c['created_at']))) ?>
          </div>
        </div>
        <div style="color:<?= $color ?>; font-weight:700; text-transform:uppercase; font-size:12px;">
          <?= e($c['status']) ?>
        </div>
      </div>

      <p style="margin:14px 0 8px; white-space:pre-wrap;"><?= e($c['message']) ?></p>

      <?php if ($c['admin_reply']): ?>
        <div style="background: rgba(34,197,94,.06); border-left: 3px solid var(--success); padding:12px 14px; border-radius:6px; margin-top:12px;">
          <div style="font-weight:600; color:var(--success); font-size:13px; margin-bottom:4px;">
            Admin reply
            <?php if ($c['replier_name']): ?>
              <span style="color:var(--text-dim); font-weight:400;">
                — <?= e($c['replier_name']) ?>,
                <?= e(date('d M Y H:i', strtotime($c['replied_at']))) ?>
              </span>
            <?php endif; ?>
          </div>
          <div style="white-space:pre-wrap;"><?= e($c['admin_reply']) ?></div>
        </div>
      <?php endif; ?>

      <?php if ($c['status'] !== 'closed'): ?>
        <form method="post" style="margin-top:14px;" onsubmit="return confirm('Close this ticket?');">
          <input type="hidden" name="action" value="close">
          <input type="hidden" name="id" value="<?= (int)$c['id'] ?>">
          <button class="btn btn-ghost" style="font-size:13px; padding:6px 12px;">Close ticket</button>
        </form>
      <?php endif; ?>
    </div>
  <?php endforeach; ?>
<?php endif; ?>

<?php require __DIR__ . '/../../includes/footer.php'; ?>