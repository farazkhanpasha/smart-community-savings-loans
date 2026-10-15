<?php
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/polls_repo.php';

$user = require_login();
$polls = polls_all();

$pageTitle = 'Polls';
require __DIR__ . '/../../includes/header.php';
?>
<p><a href="<?= e(BASE_URL) ?>public/dashboard.php">← Back to Dashboard</a></p>
<div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:10px;">
  <h1 style="margin:0;">Community Polls</h1>
  <?php if ($user['role'] === 'super_admin'): ?>
    <a class="btn btn-primary" href="create.php">+ New poll</a>
  <?php endif; ?>
</div>
<p style="color:var(--text-dim);">Democratic voting on community decisions. One vote per member per poll.</p>

<?php if (empty($polls)): ?>
  <div class="card"><p style="color:var(--text-dim); margin:0;">No polls yet.</p></div>
<?php else: ?>
  <div class="grid" style="margin-top:20px;">
    <?php foreach ($polls as $p):
      $isOpen = $p['is_active'] && (!$p['closes_at'] || strtotime($p['closes_at']) > time());
      $myVote = poll_user_vote((int)$p['id'], (int)$user['id']);
    ?>
      <div class="card" style="margin:0;">
        <div style="display:flex; justify-content:space-between; align-items:flex-start; gap:10px;">
          <h3 style="margin:0;"><?= e($p['question']) ?></h3>
          <span class="pill" style="background:<?= $isOpen ? 'rgba(34,197,94,.2); color:#86efac;' : 'rgba(148,163,184,.2); color:#94a3b8;' ?>;">
            <?= $isOpen ? 'Open' : 'Closed' ?>
          </span>
        </div>
        <?php if ($p['description']): ?>
          <p style="color:var(--text-dim); font-size:13px; margin:8px 0;">
            <?= e(mb_strimwidth($p['description'], 0, 120, '…')) ?>
          </p>
        <?php endif; ?>
        <p style="color:var(--text-dim); font-size:12px; margin:8px 0;">
          by <?= e($p['creator_name']) ?> · <?= (int)$p['vote_count'] ?> vote<?= $p['vote_count'] == 1 ? '' : 's' ?>
          <?php if ($p['closes_at']): ?>
            · closes <?= e(date('d M Y', strtotime($p['closes_at']))) ?>
          <?php endif; ?>
        </p>
        <?php if ($myVote !== null): ?>
          <p style="color:var(--success); font-size:12px; margin:4px 0;">✓ You voted</p>
        <?php endif; ?>
        <a class="btn btn-primary" style="width:100%; text-align:center; margin-top:10px;"
           href="view.php?id=<?= (int)$p['id'] ?>">
          <?= $myVote !== null ? 'View results' : 'Vote now' ?>
        </a>

                <?php if ($user['role'] === 'super_admin'): ?>
          <div style="display:flex; gap:6px; margin-top:8px;">
            <a class="btn btn-ghost" style="flex:1; text-align:center; padding:5px 10px; font-size:13px;"
               href="edit.php?id=<?= (int)$p['id'] ?>">Edit</a>
            <form method="post" action="delete.php" style="flex:1;"
                  onsubmit="return confirm('Delete this poll permanently?');">
              <input type="hidden" name="id" value="<?= (int)$p['id'] ?>">
              <button class="btn btn-danger" style="width:100%; padding:5px 10px; font-size:13px;"
                      type="submit">Delete</button>
            </form>
          </div>
        <?php endif; ?>
      </div>
    <?php endforeach; ?>
  </div>
<?php endif; ?>

<?php require __DIR__ . '/../../includes/footer.php'; ?>