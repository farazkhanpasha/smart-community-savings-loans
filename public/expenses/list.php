<?php
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/expenses_repo.php';
require_once __DIR__ . '/../../includes/contributions_repo.php';

$user = require_role(['category_admin','super_admin']);

if ($user['role'] === 'category_admin') {
    $myIds = admin_project_ids((int)$user['id']);
    $rows = expenses_all(['admin_project_ids' => $myIds]);
} else {
    $rows = expenses_all();
}

$pageTitle = 'Expenses';
require __DIR__ . '/../../includes/header.php';
?>
<h1>Project Expenses</h1>

<div class="card">
  <div style="display:flex; justify-content:space-between; align-items:center;">
    <h2 style="margin:0;">History</h2>
    <?php if ($user['role'] === 'category_admin'): ?>
      <a class="btn btn-primary" href="add.php">+ New expense</a>
    <?php endif; ?>
  </div>

  <?php if (empty($rows)): ?>
    <p style="color:var(--text-dim); margin-top:16px;">No expenses yet.</p>
  <?php else: ?>
    <div style="overflow-x:auto; margin-top:16px;">
      <table style="width:100%; border-collapse:collapse; font-size:14px;">
        <thead>
          <tr style="text-align:left; border-bottom:1px solid var(--border);">
            <th style="padding:8px;">Date</th>
            <th style="padding:8px;">Project</th>
            <th style="padding:8px;">Title</th>
            <th style="padding:8px;">Type</th>
            <th style="padding:8px;">Amount</th>
            <th style="padding:8px;">Proof</th>
            <th style="padding:8px;">Status</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($rows as $e):
            $color = match($e['status']) {
                'verified' => 'var(--success)',
                'pending'  => 'var(--warning)',
                'rejected' => 'var(--danger)',
                default    => 'var(--text)',
            };
          ?>
            <tr style="border-bottom:1px solid var(--border);">
              <td style="padding:8px; color:var(--text-dim); font-size:12px;">
                <?= e(date('d M Y', strtotime($e['created_at']))) ?>
              </td>
              <td style="padding:8px;"><?= e($e['project_title']) ?></td>
              <td style="padding:8px;"><?= e($e['title']) ?></td>
              <td style="padding:8px;"><span class="pill"><?= e($e['expense_type']) ?></span></td>
              <td style="padding:8px; font-weight:600;"><?= money($e['amount']) ?></td>
              <td style="padding:8px;">
                <a href="<?= e(BASE_URL . 'public/file.php?path=' . rawurlencode($e['proof_image'])) ?>" target="_blank">View</a>
              </td>
              <td style="padding:8px; color:<?= $color ?>; font-weight:600;">
                <?= e($e['status']) ?>
                <?php if ($e['status'] === 'rejected' && $e['rejection_note']): ?>
                  <div style="font-size:11px; color:var(--text-dim); font-weight:400;">
                    <?= e($e['rejection_note']) ?>
                  </div>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</div>

<?php require __DIR__ . '/../../includes/footer.php'; ?>