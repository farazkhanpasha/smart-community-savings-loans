<?php
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/contributions_repo.php';

$user = require_login();

$my = contributions_all(['member_id' => (int)$user['id']]);
$totals = member_contribution_totals((int)$user['id']);

$pageTitle = 'My Contributions';
require __DIR__ . '/../../includes/header.php';
?>
<h1>My Contributions</h1>

<div class="grid" style="margin:20px 0;">
  <div class="stat"><div class="label">Verified</div>  <div class="value" style="color:var(--success);"><?= money($totals['verified']) ?></div></div>
  <div class="stat"><div class="label">Pending</div>   <div class="value" style="color:var(--warning);"><?= money($totals['pending']) ?></div></div>
  <div class="stat"><div class="label">Total entries</div><div class="value"><?= (int)$totals['total_count'] ?></div></div>
</div>

<div class="card">
  <div style="display:flex; justify-content:space-between; align-items:center;">
    <h2 style="margin:0;">History</h2>
    <a class="btn btn-primary" href="add.php">+ New contribution</a>
  </div>

  <?php if (empty($my)): ?>
    <p style="color:var(--text-dim); margin-top:16px;">You have not made any contributions yet.</p>
  <?php else: ?>
    <div style="overflow-x:auto; margin-top:16px;">
      <table style="width:100%; border-collapse:collapse; font-size:14px;">
        <thead>
          <tr style="text-align:left; border-bottom:1px solid var(--border);">
            <th style="padding:8px;">Date</th>
            <th style="padding:8px;">To</th>
            <th style="padding:8px;">Amount</th>
            <th style="padding:8px;">Method</th>
            <th style="padding:8px;">Receipt</th>
            <th style="padding:8px;">Status</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($my as $c):
            $color = match($c['status']) {
                'verified' => 'var(--success)',
                'pending'  => 'var(--warning)',
                'rejected' => 'var(--danger)',
                default    => 'var(--text)',
            };
          ?>
            <tr style="border-bottom:1px solid var(--border);">
              <td style="padding:8px; color:var(--text-dim); font-size:12px;">
                <?= e(date('d M Y H:i', strtotime($c['created_at']))) ?>
              </td>
              <td style="padding:8px;">
                <?= $c['project_id']
                    ? '<a href="' . e(BASE_URL) . 'public/projects/view.php?id=' . (int)$c['project_id'] . '">' . e($c['project_title']) . '</a>'
                    : '<span style="color:var(--text-dim);">General Fund</span>' ?>
              </td>
              <td style="padding:8px;"><?= money($c['amount']) ?></td>
              <td style="padding:8px;"><?= e(ucfirst($c['method'])) ?></td>
              <td style="padding:8px;">
                <a href="<?= e(BASE_URL . 'public/file.php?path=' . rawurlencode($c['proof_image'])) ?>" target="_blank">View</a>
              </td>
              <td style="padding:8px; color:<?= $color ?>; font-weight:600;">
                <?= e($c['status']) ?>
                <?php if ($c['status'] === 'rejected' && $c['rejection_note']): ?>
                  <div style="font-size:11px; color:var(--text-dim); font-weight:400;">
                    <?= e($c['rejection_note']) ?>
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