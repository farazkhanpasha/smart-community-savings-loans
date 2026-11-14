<?php
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/projects_repo.php';
require_once __DIR__ . '/../../includes/users_repo.php';
require_once __DIR__ . '/../../includes/audit.php';

$user = require_role('super_admin');

$id = (int)input('id', 0);
$project = projects_find($id);
if (!$project) {
    flash('error', 'Project not found.');
    redirect(BASE_URL . 'public/projects/manage.php');
}

$oldStatus = $project['status'];
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $data = [
        'title'             => input('title', ''),
        'description'       => input('description', ''),
        'target_amount'     => input('target_amount', '0'),
        'status'            => input('status', 'open'),
        'category_admin_id' => input('category_admin_id', ''),
    ];

    if ($data['title'] === '')  $errors[] = 'Title is required.';
    if (!is_numeric($data['target_amount']) || (float)$data['target_amount'] < 0)
        $errors[] = 'Target amount must be a positive number.';
    if (!in_array($data['status'], ['open','ongoing','completed','cancelled'], true)) {
        $errors[] = 'Invalid status.';
    } elseif ($oldStatus === 'completed' && $data['status'] !== 'completed') {
        $errors[] = 'Completed projects have already been settled and cannot be reopened.';
    } elseif ($oldStatus !== 'completed' && $data['status'] === 'completed') {
        $errors[] = 'To complete a project, use "Settle & Close Project" so remaining funds are returned to the Central Fund.';
    } elseif ($data['status'] === 'cancelled' && $oldStatus !== 'cancelled') {
        $fin = project_financials($id);
        if ((float)$fin['available'] > 0.001) {
            $errors[] = 'Cannot cancel a project with remaining available funds (' . money((float)$fin['available']) . '). Use "Settle & Close Project" first to return funds to the Central Fund.';
        }
    }

    if (!$errors) {
        // Capture OLD admin state BEFORE we touch anything
        $oldAdminId = (int)($project['category_admin_id'] ?? 0);

        // If a member is being assigned, promote them to category_admin
        $newAdminId = $data['category_admin_id'] ? (int)$data['category_admin_id'] : null;
        if ($newAdminId) {
            $selectedUser = users_find($newAdminId);
            if ($selectedUser && $selectedUser['role'] === 'member') {
                users_set_role($newAdminId, 'category_admin');
                audit('user.promote', 'user', $newAdminId, ['reason' => 'assigned as project admin']);
                flash('info', $selectedUser['full_name'] . ' has been promoted to Category Admin.');
            }
        }

        projects_update($id, [
            'title'             => $data['title'],
            'description'       => $data['description'],
            'target_amount'     => (float)$data['target_amount'],
            'status'            => $data['status'],
            'category_admin_id' => $newAdminId,
        ]);

        require_once __DIR__ . '/../../includes/notifications_repo.php';

        // Notify the newly assigned Category Admin if the assignment changed
        if ($newAdminId && $oldAdminId !== (int)$newAdminId) {
            notify(
                (int)$newAdminId,
                'You have been assigned to a project',
                'You are now the Category Admin for "' . $data['title'] . '".',
                BASE_URL . 'public/projects/view.php?id=' . $id
            );
        }

        // Notify Category Admin if the status changed
        if ($newAdminId && $oldStatus !== $data['status']) {
            notify(
                (int)$newAdminId,
                'Project status updated',
                '"' . $data['title'] . '" is now marked as: ' . $data['status'] . '.',
                BASE_URL . 'public/projects/view.php?id=' . $id
            );
        }

        audit('project.update', 'project', $id, ['title' => $data['title']]);
        flash('success', 'Project updated.');
        redirect(BASE_URL . 'public/projects/view.php?id=' . $id);
    }

    // Re-populate form with submitted values (only if there were errors)
    $project = array_merge($project, $data);
}

// Show both existing Category Admins AND eligible members
$admins = array_merge(
    users_category_admins(),
    users_active_members()
);
// Deduplicate by id
$seen = [];
$admins = array_values(array_filter($admins, function ($u) use (&$seen) {
    if (isset($seen[(int)$u['id']])) return false;
    $seen[(int)$u['id']] = true;
    return true;
}));

$pageTitle = 'Edit Project';
require __DIR__ . '/../../includes/header.php';
?>
<h1>Edit project</h1>

<div class="card">
  <?php foreach ($errors as $err): ?>
    <div class="alert alert-error"><?= e($err) ?></div>
  <?php endforeach; ?>

  <form method="post">
    <div class="grid" style="grid-template-columns: 2fr 1fr;">
      <div class="form-group">
        <label>Title</label>
        <input class="form-control" type="text" name="title"
               value="<?= e($project['title']) ?>" required>
      </div>
      <div class="form-group">
        <label>Target amount (Rs.)</label>
        <input class="form-control" type="number" step="0.01" min="0"
               name="target_amount" value="<?= e($project['target_amount']) ?>" required>
      </div>
    </div>
    <div class="form-group">
      <label>Description</label>
      <textarea class="form-control" name="description" rows="3"><?= e($project['description']) ?></textarea>
    </div>
    <div class="grid" style="grid-template-columns: 1fr 1fr;">
      <div class="form-group">
        <label>Category Admin</label>
        <select class="form-control" name="category_admin_id">
          <option value="">— none (assign later) —</option>
          <?php foreach ($admins as $a): ?>
            <option value="<?= (int)$a['id'] ?>"
              <?= $project['category_admin_id'] == $a['id'] ? 'selected' : '' ?>>
              <?= e($a['full_name']) ?> (<?= e($a['email']) ?>)
              <?php if (isset($a['role']) && $a['role'] === 'member'): ?>
                — will be promoted
              <?php endif; ?>
            </option>
          <?php endforeach; ?>
        </select>
        <div class="form-help">
          Selecting a <b>member</b> here will automatically promote them to Category Admin.
        </div>
      </div>
      <div class="form-group">
        <label>Status</label>
        <?php if ($oldStatus === 'completed'): ?>
          <select class="form-control" name="status">
            <option value="completed" selected>completed (settled)</option>
          </select>
          <div class="form-help">This project is settled and completed; its status is locked.</div>
        <?php else: ?>
          <select class="form-control" name="status">
            <?php foreach (['open','ongoing','cancelled'] as $s): ?>
              <option value="<?= $s ?>" <?= $project['status'] === $s ? 'selected' : '' ?>><?= $s ?></option>
            <?php endforeach; ?>
          </select>
          <div class="form-help">
            To mark as <b>completed</b> and return leftover funds, use
            <a href="settle.php?id=<?= (int)$project['id'] ?>">Settle &amp; Close Project</a>.
          </div>
        <?php endif; ?>
      </div>
    </div>
    <button class="btn btn-primary" type="submit">Save changes</button>
    <a class="btn btn-ghost" href="view.php?id=<?= (int)$project['id'] ?>">Cancel</a>
  </form>
</div>

<?php require __DIR__ . '/../../includes/footer.php'; ?>