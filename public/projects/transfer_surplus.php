<?php
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/projects_repo.php';
require_once __DIR__ . '/../../includes/audit.php';

$user = require_role('super_admin');

$projectId = (int)input('id', 0);
$project = projects_find($projectId);
if (!$project) {
    flash('error', 'Project not found.');
    redirect(BASE_URL . 'public/projects/manage.php');
}

$pos = project_surplus_position($projectId);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $amount = (float)input('amount', 0);
    $note   = trim(input('note', ''));

    if ($amount <= 0 || $amount > $pos['available'] + 0.001) {
        flash('error', 'Invalid amount. Available surplus: ' . money($pos['available']));
    } else {
        try {
            $id = surplus_transfer($projectId, $amount, (int)$user['id'], $note ?: null);
            audit('project.surplus_transfer', 'project', $projectId, [
                'amount' => $amount, 'note' => $note,
            ]);

            require_once __DIR__ . '/../../includes/notifications_repo.php';
            if ($project['category_admin_id']) {
                notify(
                    (int)$project['category_admin_id'],
                    'Surplus transferred from your project',
                    money($amount) . ' surplus from "' . $project['title'] . '" moved to Central Fund.',
                    BASE_URL . 'public/projects/view.php?id=' . $projectId
                );
            }
            flash('success', money($amount) . ' surplus transferred to Central Fund.');
        } catch (Throwable $e) {
            flash('error', $e->getMessage());
        }
    }
    redirect(BASE_URL . 'public/projects/view.php?id=' . $projectId);
}

$pageTitle = 'Transfer Surplus';
require __DIR__ . '/../../includes/header.php';
?>
<p><a href="view.php?id=<?= (int)$projectId ?>">← Back to project</a></p>
<h1>Transfer Surplus — <?= e($project['title']) ?></h1>

<div class="grid" style="margin:20px 0;">
  <div class="stat"><div class="label">Target</div>              <div class="value"><?= money($pos['target']) ?></div></div>
  <div class="stat"><div class="label">Raised</div>              <div class="value" style="color:var(--success);"><?= money($pos['raised']) ?></div></div>
  <div class="stat"><div class="label">Total Surplus</div>       <div class="value" style="color:var(--warning);"><?= money($pos['total_surplus']) ?></div></div>
  <div class="stat"><div class="label">Already Transferred</div><div class="value"><?= money($pos['transferred']) ?></div></div>
  <div class="stat"><div class="label">Available to Transfer</div><div class="value" style="color:var(--primary);"><?= money($pos['available']) ?></div></div>
</div>

<div class="card">
  <?php if ($pos['available'] <= 0): ?>
    <p style="color:var(--text-dim);">No surplus available to transfer for this project.</p>
  <?php else: ?>
    <p style="color:var(--text-dim);">
      This project has collected <?= money($pos['available']) ?> beyond its target.
      Transferring the surplus moves it into the Central Fund, where it can be
      reallocated to other projects or used for loans.
    </p>

    <form method="post">
      <div class="form-group">
        <label>Amount to transfer (Rs.)</label>
        <input class="form-control" type="number" step="0.01" min="0.01"
               max="<?= (float)$pos['available'] ?>"
               name="amount" value="<?= (float)$pos['available'] ?>" required>
        <div class="form-help">Max: <?= money($pos['available']) ?></div>
      </div>
      <div class="form-group">
        <label>Note (optional)</label>
        <textarea class="form-control" name="note" rows="2"
                  placeholder="Why this surplus is being transferred"></textarea>
      </div>
      <button class="btn btn-primary" type="submit"
              onclick="return confirm('Transfer surplus to Central Fund?');">
        Transfer to Central Fund
      </button>
      <a class="btn btn-ghost" href="view.php?id=<?= (int)$projectId ?>">Cancel</a>
    </form>
  <?php endif; ?>
</div>

<?php require __DIR__ . '/../../includes/footer.php'; ?>