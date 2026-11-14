<?php
require_once __DIR__ . '/../../includes/contributions_repo.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/media_repo.php';
require_once __DIR__ . '/../../includes/projects_repo.php';
require_once __DIR__ . '/../../includes/audit.php';

$user = require_role(['super_admin','category_admin']);

// Category Admins can only upload to their own projects
$allProjects = projects_all();
if ($user['role'] === 'category_admin') {
    $myIds = admin_project_ids((int)$user['id']);
    $projects = array_filter($allProjects, fn($p) => in_array((int)$p['id'], $myIds, true));
} else {
    $projects = $allProjects;
}
$allowedProjectIds = array_map(static fn(array $p): int => (int)$p['id'], $projects);

$errors = [];
$old = ['project_id' => '', 'title' => '', 'description' => ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $old['project_id']  = (int)input('project_id', 0);
    $old['title']       = input('title', '');
    $old['description'] = input('description', '');

    if (!$old['project_id'] || !in_array($old['project_id'], $allowedProjectIds, true)) {
        $errors[] = $user['role'] === 'category_admin'
            ? 'You can only upload media for your assigned projects.'
            : 'Please select a valid project.';
    }
    if ($old['title'] === '') $errors[] = 'Title is required.';
    if (!isset($_FILES['media']) || $_FILES['media']['error'] !== UPLOAD_ERR_OK) {
        $errors[] = 'Please select an image or video.';
    }

    if (!$errors) {
        try {
            [$path, $type] = handle_media_upload($_FILES['media'], 'gallery');

            $id = media_create([
                'project_id'  => $old['project_id'],
                'uploaded_by' => (int)$user['id'],
                'title'       => $old['title'],
                'description' => $old['description'],
                'file_path'   => $path,
                'file_type'   => $type,
            ]);
            audit('media.create', 'media', $id, ['project_id' => $old['project_id']]);
            flash('success', 'Media uploaded.');
            redirect(BASE_URL . 'public/gallery/list.php?project_id=' . $old['project_id']);
        } catch (Throwable $e) {
            $errors[] = $e->getMessage();
        }
    }
}

$pageTitle = 'Upload Media';
require __DIR__ . '/../../includes/header.php';
?>
<p><a href="list.php">← Gallery</a></p>
<h1>Upload Media</h1>

<div class="card">
  <?php foreach ($errors as $err): ?>
    <div class="alert alert-error"><?= e($err) ?></div>
  <?php endforeach; ?>

  <form method="post" enctype="multipart/form-data">
    <div class="form-group">
      <label>Project</label>
      <select class="form-control" name="project_id" required>
        <option value="">— select —</option>
        <?php foreach ($projects as $p): ?>
          <option value="<?= (int)$p['id'] ?>"
            <?= (int)$old['project_id'] === (int)$p['id'] ? 'selected' : '' ?>>
            <?= e($p['title']) ?>
          </option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="form-group">
      <label>Title</label>
      <input class="form-control" type="text" name="title"
             value="<?= e($old['title']) ?>" required>
    </div>
    <div class="form-group">
      <label>Description (optional)</label>
      <textarea class="form-control" name="description" rows="2"><?= e($old['description']) ?></textarea>
    </div>
    <div class="form-group">
      <label>File (image or video)</label>
      <input class="form-control" type="file" name="media"
             accept="image/*,video/*" required>
      <div class="form-help">JPG · PNG · WEBP · GIF · MP4 · WEBM · MOV · max 25 MB</div>
    </div>
    <button class="btn btn-primary" type="submit">Upload</button>
    <a class="btn btn-ghost" href="list.php">Cancel</a>
  </form>
</div>

<?php require __DIR__ . '/../../includes/footer.php'; ?>