<?php
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/polls_repo.php';
require_once __DIR__ . '/../../includes/audit.php';

$user = require_role('super_admin');

$id = (int)input('id', 0);
$poll = poll_find($id);
if (!$poll) {
    flash('error', 'Poll not found.');
    redirect(BASE_URL . 'public/polls/list.php');
}

$options         = poll_options($id);
$existingOptions = array_values(array_map(static fn(array $o): string => trim((string)$o['option_text']), $options));
$hasVotes        = poll_has_votes($id);

$errors = [];
$old = [
    'question'    => $poll['question'],
    'description' => $poll['description'] ?? '',
    'options'     => $existingOptions,
    'closes_at'   => $poll['closes_at'] ? date('Y-m-d\TH:i', strtotime($poll['closes_at'])) : '',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $hasVotes           = poll_has_votes($id);
    $old['question']    = input('question', '');
    $old['description'] = input('description', '');
    $old['closes_at']   = input('closes_at', '');

    $rawOptions       = is_array($_POST['options'] ?? null) ? $_POST['options'] : [];
    $submittedOptions = array_map(static fn($o): string => is_string($o) ? trim($o) : '', $rawOptions);
    $validOptions     = array_values(array_filter($submittedOptions, static fn(string $o): bool => $o !== ''));

    if (mb_strlen($old['question']) < 5) $errors[] = 'Question must be at least 5 characters.';

    if ($hasVotes) {
        if (isset($_POST['options']) && $validOptions !== $existingOptions) {
            $errors[] = 'Poll options cannot be changed after votes have been cast. Close this poll and create a new one if you need different options.';
        }
        $old['options'] = $existingOptions;
        $validOptions   = $existingOptions;
    } else {
        $old['options'] = $submittedOptions;
        if (count($validOptions) < 2)  $errors[] = 'At least 2 options are required.';
        if (count($validOptions) > 10) $errors[] = 'At most 10 options allowed.';
    }

    if (!$errors) {
        $closesAt = $old['closes_at'] ? date('Y-m-d H:i:s', strtotime($old['closes_at'])) : null;

        poll_update($id, $old['question'], $old['description'], $closesAt);
        if (!$hasVotes && $validOptions !== $existingOptions) {
            poll_replace_options($id, $validOptions);
        }

        audit('poll.update', 'poll', $id, ['question' => $old['question']]);
        flash('success', 'Poll updated.');
        redirect(BASE_URL . 'public/polls/view.php?id=' . $id);
    }
}

$pageTitle = 'Edit Poll';
require __DIR__ . '/../../includes/header.php';
?>
<p><a href="view.php?id=<?= (int)$id ?>">← Back to poll</a></p>
<h1>Edit Poll</h1>

<?php if ($hasVotes): ?>
  <div class="alert alert-info">
    ℹ️ <b>Note:</b> This poll already has votes, so its options are locked to preserve existing votes.
    You can safely edit the question, description, or closing time.
    If you need different options, <b>create a new poll instead</b> and close this one.
  </div>
<?php endif; ?>

<div class="card">
  <?php foreach ($errors as $err): ?>
    <div class="alert alert-error"><?= e($err) ?></div>
  <?php endforeach; ?>

  <form method="post">
    <div class="form-group">
      <label>Question</label>
      <input class="form-control" type="text" name="question"
             value="<?= e($old['question']) ?>" required>
    </div>

    <div class="form-group">
      <label>Description (optional)</label>
      <textarea class="form-control" name="description" rows="3"><?= e($old['description']) ?></textarea>
    </div>

    <div class="form-group">
      <label>Options</label>
      <div id="optionsContainer">
        <?php foreach ($old['options'] as $i => $opt): ?>
          <div style="display:flex; gap:8px; margin-bottom:8px;" class="option-row">
            <input class="form-control" type="text" name="options[]"
                   value="<?= e($opt) ?>" placeholder="Option <?= $i + 1 ?>"
                   <?= $hasVotes ? 'readonly style="opacity:0.7; cursor:not-allowed;"' : '' ?>>
            <?php if (!$hasVotes): ?>
              <button type="button" class="btn btn-ghost"
                      style="padding:6px 12px; white-space:nowrap;"
                      onclick="removeOption(this);">✕</button>
            <?php endif; ?>
          </div>
        <?php endforeach; ?>
      </div>
      <?php if ($hasVotes): ?>
        <div class="form-help">Options are locked because votes have already been cast.</div>
      <?php else: ?>
        <button type="button" class="btn btn-ghost" onclick="addOption()">+ Add option</button>
        <div class="form-help">Minimum 2, maximum 10.</div>
      <?php endif; ?>
    </div>

    <div class="form-group">
      <label>Closes at (optional)</label>
      <input class="form-control" type="datetime-local" name="closes_at"
             value="<?= e($old['closes_at']) ?>">
      <div class="form-help">Leave empty to keep the poll open until manually closed.</div>
    </div>

    <button class="btn btn-primary" type="submit">Save changes</button>
    <a class="btn btn-ghost" href="view.php?id=<?= (int)$id ?>">Cancel</a>
  </form>
</div>

<script>
  function addOption() {
    const c = document.getElementById('optionsContainer');
    if (c.children.length >= 10) return alert('Maximum 10 options.');
    const div = document.createElement('div');
    div.className = 'option-row';
    div.style.cssText = 'display:flex; gap:8px; margin-bottom:8px;';
    div.innerHTML = `
      <input class="form-control" type="text" name="options[]"
             placeholder="Option ${c.children.length + 1}">
      <button type="button" class="btn btn-ghost"
              style="padding:6px 12px; white-space:nowrap;"
              onclick="removeOption(this);">✕</button>
    `;
    c.appendChild(div);
  }
  function removeOption(btn) {
    const c = document.getElementById('optionsContainer');
    if (c.children.length <= 2) return alert('At least 2 options are required.');
    btn.parentElement.remove();
  }
</script>

<?php require __DIR__ . '/../../includes/footer.php'; ?>