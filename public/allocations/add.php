<?php
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/allocations_repo.php';
require_once __DIR__ . '/../../includes/projects_repo.php';
require_once __DIR__ . '/../../includes/audit.php';

$user = require_role('super_admin');

$projects = projects_all();
$projects = array_filter($projects, fn($p) => in_array($p['status'], ['open','ongoing'], true));

$position = central_fund_position();

$errors = [];
$old = ['project_id' => (int)input('project_id', 0), 'amount' => '', 'note' => ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $old['project_id'] = (int)input('project_id', 0);
    $old['amount']     = input('amount', '');
    $old['note']       = input('note', '');

    if (!$old['project_id']) {
        $errors[] = 'Please select a project.';
    }
        if (!is_numeric($old['amount']) || (float)$old['amount'] <= 0) {
        $errors[] = 'Amount must be a positive number.';
    }

    $amount = (float)$old['amount'];

    // Refresh position right before checking
    $position = central_fund_position();

    // Guard: cannot allocate more than available
    if ($amount > $position['available'] + 0.001) {
        $errors[] = 'Insufficient Central Fund. Available to allocate: ' . money($position['available'])
                  . '. You are trying to allocate: ' . money($amount) . '.';
    }

    // Guard: cannot allocate if available is zero or negative
    if ($position['available'] <= 0) {
        $errors[] = 'No funds available to allocate. '
                  . 'Central Fund available: ' . money($position['available']) . '. '
                  . 'Please wait for more contributions to be verified.';
    }

    if (!$errors) {
        try {
            $id = allocation_create($old['project_id'], $amount, $old['note'], (int)$user['id']);
            audit('allocation.create', 'allocation', $id, [
                'project_id' => $old['project_id'],
                'amount'     => $amount,
            ]);

            $proj = projects_find((int)$old['project_id']);
            if ($proj && $proj['category_admin_id']) {
                require_once __DIR__ . '/../../includes/notifications_repo.php';
                notify(
                    (int)$proj['category_admin_id'],
                    'Funds allocated to your project',
                    money($amount) . ' has been allocated to "' . $proj['title'] . '".' .
                    ($old['note'] ? ' Note: ' . $old['note'] : ''),
                    BASE_URL . 'public/projects/view.php?id=' . (int)$old['project_id']
                );
            }
            flash('success', 'Allocated ' . money($amount) . ' to project.');
            redirect(BASE_URL . 'public/projects/view.php?id=' . $old['project_id']);
        } catch (Throwable $e) {
            $errors[] = $e->getMessage();
            $position = central_fund_position();
        }
    }
}

$pageTitle = 'New Allocation';
require __DIR__ . '/../../includes/header.php';
?>
<h1>Allocate Central Fund to a Project</h1>

<div class="grid" style="margin:20px 0;">
  <div class="stat"><div class="label">Total into Central Fund</div>
    <div class="value" style="color:var(--success);"><?= money($position['total_in']) ?></div></div>
  <div class="stat"><div class="label">Already Allocated</div>
    <div class="value" style="color:var(--warning);"><?= money($position['total_out']) ?></div></div>
  <div class="stat"><div class="label">Available to Allocate</div>
    <div class="value" style="color:var(--primary);"><?= money($position['available']) ?></div></div>
</div>

<div class="card">
  <?php foreach ($errors as $err): ?>
    <div class="alert alert-error"><?= e($err) ?></div>
  <?php endforeach; ?>

  <?php if (empty($projects)): ?>
    <p style="color:var(--text-dim);">
      No open projects available. <a href="<?= e(BASE_URL) ?>public/projects/manage.php">Create one first.</a>
    </p>
  <?php else: ?>
    <form method="post">
      <div class="form-group">
        <label>Project</label>
        <select class="form-control" name="project_id" required>
          <option value="">— select —</option>
          <?php foreach ($projects as $p): ?>
            <option value="<?= (int)$p['id'] ?>"
              <?= $old['project_id'] === (int)$p['id'] ? 'selected' : '' ?>>
              <?= e($p['title']) ?> — target <?= money($p['target_amount']) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>

      <div class="form-group">
        <label>Amount (Rs.)</label>
                <?php $maxAttr = max(1, (float)$position['available']); ?>
        <input class="form-control" type="number" step="0.01" min="1"
               name="amount" value="<?= e($old['amount']) ?>" required
               max="<?= $maxAttr ?>">
                <div class="form-help">
          <?php if ($position['available'] > 0): ?>
            Max available: <?= money($position['available']) ?>
          <?php else: ?>
            <span style="color:var(--danger);">
              No funds available to allocate. Wait for more verified contributions.
            </span>
          <?php endif; ?>
        </div>
      </div>

      <div class="form-group">
        <label>Note (optional)</label>
        <textarea class="form-control" name="note" rows="2"
                  placeholder="e.g. Initial release for materials"><?= e($old['note']) ?></textarea>
      </div>

      <button class="btn btn-primary" type="submit">Allocate</button>
      <a class="btn btn-ghost" href="<?= e(BASE_URL) ?>public/projects/manage.php">Cancel</a>
    </form>
  <?php endif; ?>
</div>

<?php require __DIR__ . '/../../includes/footer.php'; ?>