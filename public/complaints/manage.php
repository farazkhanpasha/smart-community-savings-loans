<?php
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/complaints_repo.php';
require_once __DIR__ . '/../../includes/audit.php';

$user = require_role('super_admin');

// Reply
verify_csrf();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && input('action') === 'reply') {
    $id    = (int)input('id', 0);
    $reply = trim(input('reply', ''));
    if ($id && $reply !== '') {
        $c = complaint_find($id);
        if ($c) {
            complaint_reply($id, (int)$user['id'], $reply);
            audit('complaint.reply', 'complaint', $id);
            require_once __DIR__ . '/../../includes/notifications_repo.php';
            notify(
                (int)$c['member_id'],
                'Admin replied to your complaint',
                '"' . $c['subject'] . '"',
                BASE_URL . 'public/complaints/my.php'
            );
            flash('success', 'Reply sent.');
        }
    }
    redirect(BASE_URL . 'public/complaints/manage.php');
}

// Close
if ($_SERVER['REQUEST_METHOD'] === 'POST' && input('action') === 'close') {
    $id = (int)input('id', 0);
    if ($id) {
        complaint_close($id, (int)$user['id'], true);
        audit('complaint.close', 'complaint', $id);
        flash('success', 'Ticket closed.');
    }
    redirect(BASE_URL . 'public/complaints/manage.php');
}

$statusFilter = $_GET['status'] ?? null;
$items = complaints_all($statusFilter);
$counts = complaints_counts();

$pageTitle = 'Manage Complaints';
require __DIR__ . '/../../includes/header.php';
?>
<h1>Complaints & Queries</h1>
<p style="color:var(--text-dim);">Review member complaints and reply.</p>

<div class="grid" style="margin:20px 0;">
  <div class="stat"><div class="label">Open</div>     <div class="value" style="color:var(--warning);"><?= $counts['open'] ?></div></div>
  <div class="stat"><div class="label">Answered</div> <div class="value" style="color:var(--success);"><?= $counts['answered'] ?></div></div>
  <div class="stat"><div class="label">Closed</div>   <div class="value" style="color:var(--text-dim);"><?= $counts['closed'] ?></div></div>
  <div class="stat"><div class="label">Total</div>    <div class="value"><?= $counts['total'] ?></div></div>
</div>

<div class="card">
  <div style="display:flex; gap:10px; flex-wrap:wrap; align-items:center; margin-bottom:16px;">
    <strong>Filter:</strong>
    <a class="btn btn-ghost" href="manage.php">All</a>
    <a class="btn btn-ghost" href="?status=open">Open</a>
    <a class="btn btn-ghost" href="?status=answered">Answered</a>
    <a class="btn btn-ghost" href="?status=closed">Closed</a>
  </div>

  <?php if (empty($items)): ?>
    <p style="color:var(--text-dim);">No complaints found.</p>
  <?php else: ?>
    <?php foreach ($items as $c):
      $color = match($c['status']) {
          'open'     => 'var(--warning)',
          'answered' => 'var(--success)',
          'closed'   => 'var(--text-dim)',
          default    => 'var(--text)',
      };
    ?>
      <div style="border:1px solid var(--border); border-radius:10px; padding:16px; margin-bottom:14px;">
        <div style="display:flex; justify-content:space-between; align-items:flex-start; gap:12px; flex-wrap:wrap;">
          <div>
            <h3 style="margin:0;"><?= e($c['subject']) ?></h3>
            <div style="color:var(--text-dim); font-size:12px; margin-top:4px;">
              <span class="pill"><?= e($c['category']) ?></span> ·
              From <b><?= e($c['member_name']) ?></b> (<?= e($c['member_email']) ?>) ·
              <?= e(date('d M Y H:i', strtotime($c['created_at']))) ?>
            </div>
          </div>
          <div style="color:<?= $color ?>; font-weight:700; text-transform:uppercase; font-size:12px;">
            <?= e($c['status']) ?>
          </div>
        </div>

        <p style="margin:14px 0; white-space:pre-wrap;"><?= e($c['message']) ?></p>

        <?php if ($c['admin_reply']): ?>
          <div style="background: rgba(34,197,94,.06); border-left: 3px solid var(--success); padding:12px 14px; border-radius:6px; margin-top:12px;">
            <div style="font-weight:600; color:var(--success); font-size:13px; margin-bottom:4px;">
              Your reply — <?= e(date('d M Y H:i', strtotime($c['replied_at']))) ?>
            </div>
            <div style="white-space:pre-wrap;"><?= e($c['admin_reply']) ?></div>
          </div>
        <?php endif; ?>

        <?php if ($c['status'] === 'open'): ?>
          <form method="post" style="margin-top:14px;">
            <input type="hidden" name="action" value="reply">
            <input type="hidden" name="id" value="<?= (int)$c['id'] ?>">
            <textarea class="form-control" name="reply" rows="3" required
                      placeholder="Type your reply here..."></textarea>
            <div style="margin-top:10px; display:flex; gap:8px;">
              <button class="btn btn-primary" type="submit">Send reply</button>
              <button class="btn btn-ghost" name="action" value="close" type="submit"
                      onclick="return confirm('Close without replying?');">Close</button>
            </div>
          </form>
        <?php elseif ($c['status'] === 'answered'): ?>
          <form method="post" style="margin-top:14px;" onsubmit="return confirm('Close this ticket?');">
            <input type="hidden" name="action" value="close">
            <input type="hidden" name="id" value="<?= (int)$c['id'] ?>">
            <button class="btn btn-ghost" style="font-size:13px; padding:6px 12px;">Close ticket</button>
          </form>
        <?php endif; ?>
      </div>
    <?php endforeach; ?>
  <?php endif; ?>
</div>

<?php require __DIR__ . '/../../includes/footer.php'; ?>