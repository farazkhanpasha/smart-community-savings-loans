<?php
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/projects_repo.php';
require_once __DIR__ . '/../../includes/users_repo.php';
require_once __DIR__ . '/../../includes/audit.php';

$user = require_role('super_admin');

$errors = [];
$old = [
    'title' => '', 'description' => '',
    'target_amount' => '', 'status' => 'open',
    'category_admin_id' => '',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $old = array_merge($old, [
        'title'             => input('title', ''),
        'description'       => input('description', ''),
        'target_amount'     => input('target_amount', '0'),
        'status'            => input('status', 'open'),
        'category_admin_id' => input('category_admin_id', ''),
    ]);

    if ($old['title'] === '')  $errors[] = 'Title is required.';
    if (!is_numeric($old['target_amount']) || (float)$old['target_amount'] < 0)
        $errors[] = 'Target amount must be a positive number.';
    if (!in_array($old['status'], ['open','ongoing','completed','cancelled'], true))
        $errors[] = 'Invalid status.';

        if (!$errors) {
        $newAdminId = $old['category_admin_id'] ? (int)$old['category_admin_id'] : null;
        if ($newAdminId) {
            $selectedUser = users_find($newAdminId);
            if ($selectedUser && $selectedUser['role'] === 'member') {
                users_set_role($newAdminId, 'category_admin');
                audit('user.promote', 'user', $newAdminId, ['reason' => 'assigned as project admin']);
            }
        }

        $id = projects_create([
            'title'             => $old['title'],
            'description'       => $old['description'],
            'target_amount'     => (float)$old['target_amount'],
            'status'            => $old['status'],
            'category_admin_id' => $newAdminId,
            'created_by'        => (int)$user['id'],
        ]);
                // Notify the assigned Category Admin
        if ($newAdminId) {
            require_once __DIR__ . '/../../includes/notifications_repo.php';
            notify(
                (int)$newAdminId,
                'You have been assigned to a project',
                'You are now the Category Admin for "' . $old['title'] . '". ' .
                'You can verify contributions and submit expenses for this project.',
                BASE_URL . 'public/projects/view.php?id=' . $id
            );
        }

                // Notify all active members about the new project
        require_once __DIR__ . '/../../includes/notifications_repo.php';
        $membersStmt = db()->prepare(
            'SELECT id FROM users
             WHERE status = "active" AND role IN ("member","category_admin")'
        );
        $membersStmt->execute();
        foreach ($membersStmt->fetchAll() as $m) {
            if ((int)$m['id'] === (int)$newAdminId) continue; // already notified
            notify(
                (int)$m['id'],
                'New project: ' . $old['title'],
                'A new community project has been created. Target: Rs. ' .
                number_format((float)$old['target_amount']),
                BASE_URL . 'public/projects/view.php?id=' . $id
            );
        }

        require_once __DIR__ . '/../../includes/audit.php';
        audit('project.create', 'project', $id, ['title' => $old['title']]);

        flash('success', 'Project created: ' . $old['title']);
        redirect(BASE_URL . 'public/projects/view.php?id=' . $id);
    }
}

$projects = projects_all();
$admins = array_merge(
    users_category_admins(),
    users_active_members()
);
$seen = [];
$admins = array_values(array_filter($admins, function ($u) use (&$seen) {
    if (isset($seen[(int)$u['id']])) return false;
    $seen[(int)$u['id']] = true;
    return true;
}));
$pageTitle = 'Manage Projects';
require __DIR__ . '/../../includes/header.php';
?>
<h1>Projects</h1>

<div class="card">
  <h2 style="margin-top:0;">Create a new project</h2>

  <?php foreach ($errors as $err): ?>
    <div class="alert alert-error"><?= e($err) ?></div>
  <?php endforeach; ?>

  <form method="post">
    <div class="grid" style="grid-template-columns: 2fr 1fr;">
      <div class="form-group">
        <label>Title</label>
        <input class="form-control" type="text" name="title"
               value="<?= e($old['title']) ?>" required
               placeholder="e.g. Water Tank Installation">
      </div>
      <div class="form-group">
        <label>Target amount (Rs.)</label>
        <input class="form-control" type="number" step="0.01" min="0"
               name="target_amount" value="<?= e($old['target_amount']) ?>" required>
      </div>
    </div>

    <div class="form-group">
      <label>Description</label>
      <textarea class="form-control" name="description" rows="3"
                placeholder="Short description of the project"><?= e($old['description']) ?></textarea>
    </div>

    <div class="grid" style="grid-template-columns: 1fr 1fr;">
      <div class="form-group">
        <label>Assign Category Admin</label>
        <select class="form-control" name="category_admin_id">
          <option value="">— none (assign later) —</option>
          <?php foreach ($admins as $a): ?>
            <option value="<?= (int)$a['id'] ?>"
              <?= $old['category_admin_id'] == $a['id'] ? 'selected' : '' ?>>
              <?= e($a['full_name']) ?> (<?= e($a['email']) ?>)
            </option>
          <?php endforeach; ?>
        </select>
                <div class="form-help">
          Selecting a <b>member</b> here will automatically promote them to Category Admin.
        </div>
      </div>
      <div class="form-group">
        <label>Status</label>
        <select class="form-control" name="status">
          <?php foreach (['open','ongoing','completed','cancelled'] as $s): ?>
            <option value="<?= $s ?>" <?= $old['status']===$s?'selected':'' ?>><?= $s ?></option>
          <?php endforeach; ?>
        </select>
      </div>
    </div>

    <button type="submit" class="btn btn-primary">Create project</button>
  </form>
</div>

<div class="card">
  <h2 style="margin-top:0;">All projects (<?= count($projects) ?>)</h2>
  <?php if (empty($projects)): ?>
    <p style="color:var(--text-dim);">No projects yet.</p>
  <?php else: ?>
    <table style="width:100%; border-collapse:collapse; font-size:14px;">
      <thead>
        <tr style="text-align:left; border-bottom:1px solid var(--border);">
          <th style="padding:8px;">Title</th>
          <th style="padding:8px;">Target</th>
          <th style="padding:8px;">Raised</th>
          <th style="padding:8px;">Admin</th>
          <th style="padding:8px;">Status</th>
          <th style="padding:8px;"></th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($projects as $p):
          $fin = project_financials((int)$p['id']); ?>
          <tr style="border-bottom:1px solid var(--border);">
            <td style="padding:8px;"><?= e($p['title']) ?></td>
            <td style="padding:8px;"><?= money($p['target_amount']) ?></td>
            <td style="padding:8px; color:var(--success);">
              <?= money($fin['contributions'] + $fin['allocations']) ?>
            </td>
            <td style="padding:8px;"><?= e($p['admin_name'] ?? '—') ?></td>
            <td style="padding:8px;"><span class="pill"><?= e($p['status']) ?></span></td>
            <td style="padding:8px; white-space:nowrap;">
              <a class="btn btn-ghost" style="padding:4px 10px; font-size:12px;"
                 href="view.php?id=<?= (int)$p['id'] ?>">View</a>
              <a class="btn btn-ghost" style="padding:4px 10px; font-size:12px;"
                 href="edit.php?id=<?= (int)$p['id'] ?>">Edit</a>
              <?php if (!empty($p['category_admin_id'])): ?>
                <form method="post" action="<?= e(BASE_URL) ?>public/users/action.php" style="display:inline;">
                  <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                  <input type="hidden" name="id" value="<?= (int)$p['category_admin_id'] ?>">
                  <input type="hidden" name="project_id" value="<?= (int)$p['id'] ?>">
                  <input type="hidden" name="action" value="unassign_project">
                  <button class="btn btn-ghost" style="padding:4px 10px; font-size:12px;" type="submit">Unassign admin</button>
                </form>
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  <?php endif; ?>
</div>

<?php require __DIR__ . '/../../includes/footer.php'; ?>
