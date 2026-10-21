<?php
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/loans_repo.php';

$user = require_login();

$id = (int)input('id', 0);
$loan = loan_find($id);
if (!$loan) {
    flash('error', 'Loan not found.');
    redirect(BASE_URL . 'public/loans/list.php');
}

// Access control:
$isOwner     = (int)$loan['member_id'] === (int)$user['id'];
$isAdmin     = $user['role'] === 'super_admin';
$isGuarantor = false;
foreach (loan_guarantors($id) as $g) {
    if ((int)$g['guarantor_id'] === (int)$user['id']) $isGuarantor = true;
}
if (!$isOwner && !$isAdmin && !$isGuarantor) {
    http_response_code(403);
    die('403 Forbidden');
}

$guarantors = loan_guarantors($id);
$repaid     = loan_repaid_total($id);
$pendingRep = loan_pending_repayment_total($id);
$remaining  = max(0, (float)$loan['total_payable'] - $repaid);

$pageTitle = 'Loan #' . $id;
require __DIR__ . '/../../includes/header.php';
?>
<p><a href="list.php">← Back to loans</a></p>
<h1>Loan #<?= (int)$loan['id'] ?>
  <span class="pill"><?= e(str_replace('_',' ', $loan['status'])) ?></span>
</h1>

<div class="grid" style="margin:20px 0;">
  <div class="stat"><div class="label">Principal</div>     <div class="value"><?= money($loan['amount']) ?></div></div>
  <div class="stat"><div class="label">Interest %</div>    <div class="value"><?= (float)$loan['interest_percent'] ?>%</div></div>
  <div class="stat"><div class="label">Total Payable</div> <div class="value"><?= money($loan['total_payable']) ?></div></div>
  <div class="stat"><div class="label">Repaid</div>        <div class="value" style="color:var(--success);"><?= money($repaid) ?></div></div>
  <div class="stat"><div class="label">Remaining</div>     <div class="value" style="color:var(--warning);"><?= money($remaining) ?></div></div>
</div>

<div class="card">
  <h2 style="margin-top:0;">Application</h2>
  <table style="width:100%; font-size:14px;">
    <tr><td style="padding:6px 0; color:var(--text-dim); width:180px;">Applicant</td>
        <td><?= e($loan['member_name']) ?> (<?= e($loan['member_email']) ?>)</td></tr>
    <tr><td style="padding:6px 0; color:var(--text-dim);">Applied</td>
        <td><?= e(date('d M Y H:i', strtotime($loan['created_at']))) ?></td></tr>
    <tr><td style="padding:6px 0; color:var(--text-dim);">Reason</td>
        <td><?= nl2br(e($loan['reason'])) ?></td></tr>
        <?php if (!empty($loan['document_path'])): ?>
      <tr><td style="padding:6px 0; color:var(--text-dim);">Supporting document</td>
          <td>
            <a class="btn btn-ghost" style="padding:4px 10px; font-size:12px;"
               href="<?= e(BASE_URL . 'public/file.php?path=' . rawurlencode($loan['document_path'])) ?>" target="_blank">
              📎 View document
            </a>
          </td></tr>
    <?php endif; ?>
    <?php if ($loan['approved_at']): ?>
      <tr><td style="padding:6px 0; color:var(--text-dim);">Approved by</td>
          <td><?= e($loan['approver_name'] ?? '—') ?> on
              <?= e(date('d M Y', strtotime($loan['approved_at']))) ?></td></tr>
    <?php endif; ?>
    <?php if ($loan['disbursed_at']): ?>
      <tr><td style="padding:6px 0; color:var(--text-dim);">Disbursed on</td>
          <td><?= e(date('d M Y', strtotime($loan['disbursed_at']))) ?></td></tr>
    <?php endif; ?>
    <?php if ($loan['rejection_note']): ?>
      <tr><td style="padding:6px 0; color:var(--danger);">Rejection reason</td>
          <td style="color:var(--danger);"><?= nl2br(e($loan['rejection_note'])) ?></td></tr>
    <?php endif; ?>
  </table>
</div>

<div class="card">
  <h2 style="margin-top:0;">Guarantors</h2>
  <?php if (empty($guarantors)): ?>
    <p style="color:var(--text-dim);">No guarantors.</p>
  <?php else: ?>
    <table style="width:100%; border-collapse:collapse; font-size:14px;">
      <thead>
        <tr style="text-align:left; border-bottom:1px solid var(--border);">
          <th style="padding:8px;">Name</th>
          <th style="padding:8px;">Email</th>
          <th style="padding:8px;">Status</th>
          <th style="padding:8px;">Responded</th>
          <th style="padding:8px;"></th>
        </tr>
      </thead>
      <tbody>
      <?php foreach ($guarantors as $g):
        $gcolor = match($g['status']) {
            'accepted' => 'var(--success)',
            'rejected' => 'var(--danger)',
            default    => 'var(--warning)',
        };
      ?>
        <tr style="border-bottom:1px solid var(--border);">
          <td style="padding:8px;"><?= e($g['full_name']) ?></td>
          <td style="padding:8px; color:var(--text-dim);"><?= e($g['email']) ?></td>
          <td style="padding:8px; color:<?= $gcolor ?>; font-weight:600;"><?= e($g['status']) ?></td>
          <td style="padding:8px; color:var(--text-dim); font-size:12px;">
            <?= $g['responded_at'] ? e(date('d M Y H:i', strtotime($g['responded_at']))) : '—' ?>
          </td>
          <td style="padding:8px;">
            <?php if ($g['status'] === 'pending' && (int)$g['guarantor_id'] === (int)$user['id']): ?>
              <a class="btn btn-primary" style="padding:4px 10px; font-size:12px;"
                 href="guarantor.php?id=<?= (int)$g['id'] ?>">Respond</a>
            <?php endif; ?>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  <?php endif; ?>
</div>

<?php
  // Repayment history
  $repayStmt = db()->prepare(
    'SELECT r.*, u.full_name AS verifier_name
     FROM loan_repayments r
     LEFT JOIN users u ON u.id = r.verified_by
     WHERE r.loan_id = ?
     ORDER BY r.created_at DESC'
  );
  $repayStmt->execute([$id]);
  $repayments = $repayStmt->fetchAll();
?>
<?php if (!empty($repayments)): ?>
  <div class="card">
    <h2 style="margin-top:0;">Repayment history</h2>
    <table style="width:100%; border-collapse:collapse; font-size:14px;">
      <thead>
        <tr style="text-align:left; border-bottom:1px solid var(--border);">
          <th style="padding:8px;">Date</th>
          <th style="padding:8px;">Amount</th>
          <th style="padding:8px;">Method</th>
          <th style="padding:8px;">Proof</th>
          <th style="padding:8px;">Status</th>
          <th style="padding:8px;">Verified by</th>
        </tr>
      </thead>
      <tbody>
      <?php foreach ($repayments as $r):
        $rcolor = match($r['status']) {
            'verified' => 'var(--success)',
            'pending'  => 'var(--warning)',
            'rejected' => 'var(--danger)',
            default    => 'var(--text)',
        };
      ?>
        <tr style="border-bottom:1px solid var(--border);">
          <td style="padding:8px; color:var(--text-dim); font-size:12px;">
            <?= e(date('d M Y', strtotime($r['created_at']))) ?>
          </td>
          <td style="padding:8px; font-weight:600;"><?= money($r['amount']) ?></td>
          <td style="padding:8px;"><?= e(ucfirst($r['method'])) ?></td>
          <td style="padding:8px;">
            <a href="<?= e(BASE_URL . 'public/file.php?path=' . rawurlencode($r['proof_image'])) ?>" target="_blank">View</a>
          </td>
          <td style="padding:8px; color:<?= $rcolor ?>; font-weight:600;">
            <?= e($r['status']) ?>
            <?php if ($r['status'] === 'rejected' && $r['rejection_note']): ?>
              <div style="font-size:11px; color:var(--text-dim); font-weight:400;">
                <?= e($r['rejection_note']) ?>
              </div>
            <?php endif; ?>
          </td>
          <td style="padding:8px; color:var(--text-dim); font-size:12px;">
            <?= e($r['verifier_name'] ?? '—') ?>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
<?php endif; ?>
<?php if ($isOwner && in_array($loan['status'], ['repaying','disbursed'], true)): ?>
  <div class="card" style="text-align:center;">
    <p style="color:var(--text-dim);">You can now make a repayment.</p>
    <a class="btn btn-primary" href="repay.php?id=<?= (int)$loan['id'] ?>">Make a repayment</a>
  </div>
<?php endif; ?>

<?php if ($isAdmin && $loan['status'] === 'under_review'): ?>
  <div class="card" style="text-align:center;">
    <a class="btn btn-primary" href="manage.php?focus=<?= (int)$loan['id'] ?>">Evaluate this loan</a>
  </div>
<?php endif; ?>

<?php require __DIR__ . '/../../includes/footer.php'; ?>