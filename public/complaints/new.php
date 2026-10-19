<?php
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/complaints_repo.php';
require_once __DIR__ . '/../../includes/audit.php';

$user = require_login();

$errors = [];
$old = ['subject' => '', 'message' => '', 'category' => 'general', 'related_id' => ''];

verify_csrf();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $old['subject']    = input('subject', '');
    $old['message']    = input('message', '');
    $old['category']   = input('category', 'general');
    $old['related_id'] = input('related_id', '');

    if (mb_strlen(trim($old['subject'])) < 5)   $errors[] = 'Subject must be at least 5 characters.';
    if (mb_strlen(trim($old['message'])) < 10)  $errors[] = 'Please describe your issue (at least 10 characters).';
    if (!in_array($old['category'], ['contribution','loan','expense','project','general'], true))
        $errors[] = 'Invalid category.';

    if (!$errors) {
        $id = complaint_create([
            'member_id'  => (int)$user['id'],
            'subject'    => trim($old['subject']),
            'message'    => trim($old['message']),
            'category'   => $old['category'],
            'related_id' => $old['related_id'] ? (int)$old['related_id'] : null,
        ]);
        audit('complaint.create', 'complaint', $id, ['subject' => $old['subject']]);

        // Notify all Super Admins
        require_once __DIR__ . '/../../includes/notifications_repo.php';
        $supers = db()->prepare('SELECT id FROM users WHERE role = "super_admin" AND status = "active"');
        $supers->execute();
        foreach ($supers->fetchAll() as $s) {
            notify(
                (int)$s['id'],
                'New complaint submitted',
                $user['full_name'] . ': ' . $old['subject'],
                BASE_URL . 'public/complaints/manage.php'
            );
        }

        flash('success', 'Your complaint has been submitted. You will be notified when an admin replies.');
        redirect(BASE_URL . 'public/complaints/my.php');
    }
}

$pageTitle = 'Submit Complaint';
require __DIR__ . '/../../includes/header.php';
?>
<h1>Submit a Complaint or Query</h1>
<p style="color:var(--text-dim);">
  Ask a question, report an issue, or request clarification. The Super Admin will review and reply.
</p>

<div class="card">
  <?php foreach ($errors as $err): ?>
    <div class="alert alert-error"><?= e($err) ?></div>
  <?php endforeach; ?>

  <form method="post">
    <div class="grid" style="grid-template-columns: 2fr 1fr;">
      <div class="form-group">
        <label>Subject</label>
        <input class="form-control" type="text" name="subject"
               value="<?= e($old['subject']) ?>" required maxlength="200"
               placeholder="e.g. Contribution not verified for 3 days">
      </div>
      <div class="form-group">
        <label>Category</label>
        <select class="form-control" name="category" required>
          <option value="contribution" <?= $old['category']==='contribution'?'selected':'' ?>>Contribution</option>
          <option value="loan"         <?= $old['category']==='loan'?'selected':'' ?>>Loan</option>
          <option value="expense"      <?= $old['category']==='expense'?'selected':'' ?>>Expense</option>
          <option value="project"      <?= $old['category']==='project'?'selected':'' ?>>Project</option>
          <option value="general"      <?= $old['category']==='general'?'selected':'' ?>>General</option>
        </select>
      </div>
    </div>

    <div class="form-group">
      <label>Message</label>
      <textarea class="form-control" name="message" rows="6" required
                placeholder="Explain your issue or question clearly. Include dates, amounts, or IDs if relevant."
                ><?= e($old['message']) ?></textarea>
      <div class="form-help">The more context you give, the faster the admin can help.</div>
    </div>

    <button class="btn btn-primary" type="submit">Submit complaint</button>
    <a class="btn btn-ghost" href="my.php">Cancel</a>
  </form>
</div>

<?php require __DIR__ . '/../../includes/footer.php'; ?>