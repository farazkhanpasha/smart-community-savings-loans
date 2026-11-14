<?php
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/polls_repo.php';

$user = require_login();

$id = (int)input('id', 0);
$poll = poll_find($id);
if (!$poll) {
    flash('error', 'Poll not found.');
    redirect(BASE_URL . 'public/polls/list.php');
}

$isClosed = !$poll['is_active'] || ($poll['closes_at'] && strtotime($poll['closes_at']) <= time());

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $user['role'] === 'super_admin' && input('action') === 'toggle') {
    poll_toggle_active($id);
    flash('success', 'Poll status toggled.');
    redirect(BASE_URL . 'public/polls/view.php?id=' . $id);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$isClosed && input('action') !== 'toggle') {
    $optionId = (int)input('option_id', 0);
    if (poll_user_vote($id, (int)$user['id']) !== null) {
        flash('error', 'You have already voted.');
    } elseif (poll_vote($id, $optionId, (int)$user['id'])) {
        flash('success', 'Your vote has been recorded.');
    } else {
        flash('error', 'Could not record your vote.');
    }
    redirect(BASE_URL . 'public/polls/view.php?id=' . $id);
}

$options  = poll_options_with_counts($id);
$total    = poll_total_votes($id);
$myVote   = poll_user_vote($id, (int)$user['id']);

$pageTitle = 'Poll';
require __DIR__ . '/../../includes/header.php';
?>
<p><a href="list.php">← All polls</a></p>

<?php if ($poll['is_active'] === 0 || $poll['closes_at']): ?>
  <div style="display:flex; align-items:center; gap:10px; margin-bottom:8px;">
    <?php if ($isClosed): ?>
      <span class="pill" style="background:rgba(148,163,184,.2); color:#94a3b8;">Closed</span>
    <?php else: ?>
      <span class="pill" style="background:rgba(34,197,94,.2); color:#86efac;">Open</span>
    <?php endif; ?>
    <?php if ($poll['closes_at']): ?>
      <span style="color:var(--text-dim); font-size:13px;">
        Closes <?= e(date('d M Y H:i', strtotime($poll['closes_at']))) ?>
      </span>
    <?php endif; ?>
  </div>
<?php endif; ?>

<h1><?= e($poll['question']) ?></h1>
<p style="color:var(--text-dim);">
  by <?= e($poll['creator_name']) ?>
  · <?= e(date('d M Y', strtotime($poll['created_at']))) ?>
</p>

<?php if ($poll['description']): ?>
  <div class="card">
    <p style="margin:0;"><?= nl2br(e($poll['description'])) ?></p>
  </div>
<?php endif; ?>

<div class="card">
  <h2 style="margin-top:0;"><?= $total ?> vote<?= $total == 1 ? '' : 's' ?></h2>

  <?php if ($myVote === null && !$isClosed): ?>
    <p style="color:var(--text-dim);">Cast your vote:</p>
    <form method="post">
      <?php foreach ($options as $o): ?>
        <label style="display:flex; align-items:center; gap:10px; padding:12px; margin-bottom:8px;
                      border:1px solid var(--border); border-radius:var(--radius); cursor:pointer;">
          <input type="radio" name="option_id" value="<?= (int)$o['id'] ?>" required>
          <span><?= e($o['option_text']) ?></span>
        </label>
      <?php endforeach; ?>
      <button class="btn btn-primary" type="submit" style="margin-top:10px;">Submit vote</button>
    </form>

  <?php else: ?>
    <?php foreach ($options as $o):
      $pct = $total > 0 ? round(((int)$o['votes'] / $total) * 100) : 0;
      $isMine = $myVote === (int)$o['id'];
    ?>
      <div style="margin-bottom:14px;">
        <div style="display:flex; justify-content:space-between; font-size:14px; margin-bottom:4px;">
          <span>
            <?= e($o['option_text']) ?>
            <?php if ($isMine): ?>
              <span style="color:var(--success); font-size:12px;">✓ your vote</span>
            <?php endif; ?>
          </span>
          <span style="color:var(--text-dim);"><?= (int)$o['votes'] ?> · <?= $pct ?>%</span>
        </div>
        <div style="background:var(--bg); border-radius:6px; overflow:hidden; height:10px;">
          <div style="background:<?= $isMine ? 'var(--success)' : 'var(--primary)' ?>; height:100%; width:<?= $pct ?>%;"></div>
        </div>
      </div>
    <?php endforeach; ?>

    <?php if ($myVote !== null): ?>
      <p style="color:var(--success); font-size:13px; margin-top:16px;">✓ You have voted on this poll.</p>
    <?php elseif ($isClosed): ?>
      <p style="color:var(--text-dim); font-size:13px; margin-top:16px;">This poll is closed.</p>
    <?php endif; ?>
  <?php endif; ?>
</div>

<?php if ($user['role'] === 'super_admin'): ?>
  <div class="card">
    <h3 style="margin-top:0;">Admin actions</h3>
    <div style="display:flex; gap:10px; flex-wrap:wrap;">
      <form method="post" style="display:inline;">
        <input type="hidden" name="action" value="toggle">
        <button class="btn btn-ghost" type="submit">
          <?= $poll['is_active'] ? 'Close poll' : 'Reopen poll' ?>
        </button>
      </form>

      <a class="btn btn-primary" href="edit.php?id=<?= (int)$poll['id'] ?>">Edit poll</a>

      <form method="post" action="delete.php" style="display:inline;"
            onsubmit="return confirm('Delete this poll permanently? All votes will be lost. This cannot be undone.');">
        <input type="hidden" name="id" value="<?= (int)$poll['id'] ?>">
        <button class="btn btn-danger" type="submit">Delete poll</button>
      </form>
    </div>
  </div>
<?php endif; ?>

<?php require __DIR__ . '/../../includes/footer.php'; ?>