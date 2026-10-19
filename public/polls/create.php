<?php
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/polls_repo.php';
require_once __DIR__ . '/../../includes/audit.php';

$user = require_role('super_admin');

$errors = [];
$old = ['question' => '', 'description' => '', 'options' => ['', ''], 'closes_at' => ''];

verify_csrf();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $old['question']    = input('question', '');
    $old['description'] = input('description', '');
    $old['options']     = array_map('trim', $_POST['options'] ?? []);
    $old['closes_at']   = input('closes_at', '');

    if (mb_strlen($old['question']) < 5)  $errors[] = 'Question must be at least 5 characters.';
    $validOptions = array_values(array_filter($old['options'], fn($o) => $o !== ''));
    if (count($validOptions) < 2)          $errors[] = 'At least 2 options are required.';
    if (count($validOptions) > 10)         $errors[] = 'At most 10 options allowed.';

        if (!$errors) {
        $closesAt = $old['closes_at'] ? date('Y-m-d H:i:s', strtotime($old['closes_at'])) : null;
        $id = poll_create($old['question'], $old['description'], $validOptions, (int)$user['id'], $closesAt);
        audit('poll.create', 'poll', $id, ['question' => $old['question']]);

        // Notify all active users except the creator
        require_once __DIR__ . '/../../includes/notifications_repo.php';
        $usersStmt = db()->prepare(
            'SELECT id FROM users WHERE status = "active" AND id <> ?'
        );
        $usersStmt->execute([(int)$user['id']]);
        foreach ($usersStmt->fetchAll() as $u) {
            notify(
                (int)$u['id'],
                'New community poll',
                $old['question'],
                BASE_URL . 'public/polls/view.php?id=' . $id
            );
        }

        flash('success', 'Poll created.');
        redirect(BASE_URL . 'public/polls/view.php?id=' . $id);
    }
}

$pageTitle = 'New Poll';
require __DIR__ . '/../../includes/header.php';
?>
<h1>Create a Poll</h1>

<div class="card">
  <?php foreach ($errors as $err): ?>
    <div class="alert alert-error"><?= e($err) ?></div>
  <?php endforeach; ?>

  <form method="post">
    <div class="form-group">
      <label>Question</label>
      <input class="form-control" type="text" name="question"
             value="<?= e($old['question']) ?>" required
             placeholder="e.g. Should we repair the community hall this year?">
    </div>

    <div class="form-group">
      <label>Description (optional)</label>
      <textarea class="form-control" name="description" rows="3"><?= e($old['description']) ?></textarea>
    </div>

    <div class="form-group">
      <label>Options</label>
      <div id="optionsContainer">
        <?php foreach ($old['options'] as $i => $opt): ?>
          <input class="form-control" type="text" name="options[]"
                 value="<?= e($opt) ?>" placeholder="Option <?= $i + 1 ?>"
                 style="margin-bottom:8px;">
        <?php endforeach; ?>
      </div>
      <button type="button" class="btn btn-ghost" onclick="addOption()">+ Add option</button>
      <div class="form-help">Minimum 2, maximum 10.</div>
    </div>

    <div class="form-group">
      <label>Closes at (optional)</label>
      <input class="form-control" type="datetime-local" name="closes_at"
             value="<?= e($old['closes_at']) ?>">
      <div class="form-help">Leave empty to keep the poll open until manually closed.</div>
    </div>

    <button class="btn btn-primary" type="submit">Create poll</button>
    <a class="btn btn-ghost" href="list.php">Cancel</a>
  </form>
</div>

<script>
  function addOption() {
    const c = document.getElementById('optionsContainer');
    if (c.children.length >= 10) return alert('Maximum 10 options.');
    const i = document.createElement('input');
    i.className = 'form-control';
    i.type = 'text';
    i.name = 'options[]';
    i.placeholder = 'Option ' + (c.children.length + 1);
    i.style.marginBottom = '8px';
    c.appendChild(i);
  }
</script>

<?php require __DIR__ . '/../../includes/footer.php'; ?>