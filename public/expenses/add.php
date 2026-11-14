<?php
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/expenses_repo.php';
require_once __DIR__ . '/../../includes/projects_repo.php';
require_once __DIR__ . '/../../includes/contributions_repo.php';
require_once __DIR__ . '/../../includes/audit.php';

$user = require_role('category_admin');

$myProjectIds = admin_project_ids((int)$user['id']);
if (!$myProjectIds) {
    flash('error', 'You are not assigned to any project yet.');
    redirect(BASE_URL . 'public/dashboard.php');
}

// Only my projects
$all = projects_all();
$myProjects = array_filter($all, fn($p) => in_array((int)$p['id'], $myProjectIds, true));
$myProjects = array_filter($myProjects, fn($p) => in_array($p['status'], ['open','ongoing'], true));
$activeProjectIds = array_values(array_map(static fn(array $p): int => (int)$p['id'], $myProjects));

$preset = (int)input('project_id', 0);
$errors = [];
$old = [
    'project_id'  => $preset ?: '',
    'title'       => '',
    'expense_type'=> 'material',
    'amount'      => '',
    'description' => '',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $old = array_merge($old, [
        'project_id'   => (int)input('project_id', 0),
        'title'        => input('title', ''),
        'expense_type' => input('expense_type', 'material'),
        'amount'       => input('amount', ''),
        'description'  => input('description', ''),
    ]);

    if (!in_array($old['project_id'], $myProjectIds, true)) {
        $errors[] = 'You can only submit expenses for your assigned projects.';
    } elseif (!in_array($old['project_id'], $activeProjectIds, true)) {
        $errors[] = 'Expenses can only be submitted for open or ongoing projects.';
    }
    if ($old['title'] === '') $errors[] = 'Title is required.';
    if (!in_array($old['expense_type'], ['material','labour','transport','other'], true))
        $errors[] = 'Invalid expense type.';
    if (!is_numeric($old['amount']) || (float)$old['amount'] <= 0)
        $errors[] = 'Amount must be a positive number.';
    if (!isset($_FILES['proof']) || $_FILES['proof']['error'] !== UPLOAD_ERR_OK)
        $errors[] = 'Please upload proof (receipt/bill).';

    if (!$errors) {
        try {
            $stored = handle_upload($_FILES['proof'], 'expenses');

            $id = expense_create([
                'project_id'   => (int)$old['project_id'],
                'submitted_by' => (int)$user['id'],
                'title'        => $old['title'],
                'expense_type' => $old['expense_type'],
                'amount'       => (float)$old['amount'],
                'description'  => $old['description'],
                'proof_image'  => $stored,
            ]);
                        audit('expense.create', 'expense', $id, [
                'project_id' => $old['project_id'],
                'amount'     => $old['amount'],
            ]);

            // Notify all Super Admins
            require_once __DIR__ . '/../../includes/notifications_repo.php';
            $supersStmt = db()->prepare(
                'SELECT id FROM users WHERE role = "super_admin" AND status = "active"'
            );
            $supersStmt->execute();
            foreach ($supersStmt->fetchAll() as $s) {
                notify(
                    (int)$s['id'],
                    'New expense awaiting verification',
                    'A project expense of ' . money((float)$old['amount']) .
                    ' was submitted. Review it in Verify Expenses.',
                    BASE_URL . 'public/expenses/verify.php'
                );
            }

            flash('success', 'Expense submitted. Super Admin will verify it.');
            redirect(BASE_URL . 'public/expenses/list.php');
        } catch (Throwable $e) {
            $errors[] = $e->getMessage();
        }
    }
}

$pageTitle = 'Submit Expense';
require __DIR__ . '/../../includes/header.php';
?>
<h1>Submit Project Expense</h1>
<p style="color:var(--text-dim);">Every expense needs a receipt/bill and will be verified by the Super Admin.</p>

<div class="card">
  <?php foreach ($errors as $err): ?>
    <div class="alert alert-error"><?= e($err) ?></div>
  <?php endforeach; ?>

  <form method="post" enctype="multipart/form-data">
    <div class="form-group">
      <label>Project</label>
      <select class="form-control" name="project_id" required>
        <option value="">— select project —</option>
        <?php foreach ($myProjects as $p): ?>
          <option value="<?= (int)$p['id'] ?>"
            <?= (int)$old['project_id'] === (int)$p['id'] ? 'selected' : '' ?>>
            <?= e($p['title']) ?>
          </option>
        <?php endforeach; ?>
      </select>
    </div>

    <div class="grid" style="grid-template-columns: 2fr 1fr;">
      <div class="form-group">
        <label>Title</label>
        <input class="form-control" type="text" name="title"
               value="<?= e($old['title']) ?>" required
               placeholder="e.g. Cement bags purchase">
      </div>
      <div class="form-group">
        <label>Type</label>
        <select class="form-control" name="expense_type" required>
          <?php foreach (['material','labour','transport','other'] as $t): ?>
            <option value="<?= $t ?>" <?= $old['expense_type']===$t?'selected':'' ?>><?= ucfirst($t) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
    </div>

    <div class="form-group">
      <label>Amount (Rs.)</label>
      <input class="form-control" type="number" step="0.01" min="1"
             name="amount" value="<?= e($old['amount']) ?>" required>
    </div>

    <div class="form-group">
      <label>Description (optional)</label>
      <textarea class="form-control" name="description" rows="2"><?= e($old['description']) ?></textarea>
    </div>

    <div class="form-group">
      <label>Upload proof (receipt / bill)</label>
      <input class="form-control" type="file" name="proof"
             accept="image/*,application/pdf" required>
    </div>

    <button class="btn btn-primary" type="submit">Submit expense</button>
    <a class="btn btn-ghost" href="list.php">Cancel</a>
  </form>
</div>

<?php require __DIR__ . '/../../includes/footer.php'; ?>