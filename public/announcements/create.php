<?php
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/announcements_repo.php';
require_once __DIR__ . '/../../includes/audit.php';

$user = require_role('super_admin');

$errors = [];
$old = ['title' => '', 'body' => ''];

verify_csrf();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $old['title'] = input('title', '');
    $old['body']  = input('body', '');

    if (mb_strlen($old['title']) < 3) $errors[] = 'Title is required.';
    if (mb_strlen($old['body']) < 5)  $errors[] = 'Body is required.';

       if (!$errors) {
        $id = announcement_create($old['title'], $old['body'], (int)$user['id']);
        audit('announcement.create', 'announcement', $id, ['title' => $old['title']]);

        // Notify all active users
        require_once __DIR__ . '/../../includes/notifications_repo.php';
        $usersStmt = db()->prepare(
            'SELECT id FROM users WHERE status = "active"'
        );
        $usersStmt->execute();
        foreach ($usersStmt->fetchAll() as $u) {
            notify(
                (int)$u['id'],
                'New announcement: ' . $old['title'],
                mb_strimwidth($old['body'], 0, 120, '…'),
                BASE_URL . 'public/announcements/list.php'
            );
        }

        flash('success', 'Announcement posted.');
        redirect(BASE_URL . 'public/announcements/list.php');
    }
}

$pageTitle = 'New Announcement';
require __DIR__ . '/../../includes/header.php';
?>
<h1>New Announcement</h1>

<div class="card">
  <?php foreach ($errors as $err): ?>
    <div class="alert alert-error"><?= e($err) ?></div>
  <?php endforeach; ?>

  <form method="post">
    <div class="form-group">
      <label>Title</label>
      <input class="form-control" type="text" name="title"
             value="<?= e($old['title']) ?>" required>
    </div>
    <div class="form-group">
      <label>Body</label>
      <textarea class="form-control" name="body" rows="6" required><?= e($old['body']) ?></textarea>
    </div>
    <button class="btn btn-primary" type="submit">Post</button>
    <a class="btn btn-ghost" href="list.php">Cancel</a>
  </form>
</div>

<?php require __DIR__ . '/../../includes/footer.php'; ?>