<?php
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/loans_repo.php';
require_once __DIR__ . '/../../includes/audit.php';

$user = require_role('super_admin');

// Handle disburse POST (from manage.php quick action)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && input('decision') === 'disburse') {
    $id = (int)input('id', 0);
    $loanRow = loan_find($id);
    if (!$loanRow) {
        flash('error', 'Loan not found.');
        redirect(BASE_URL . 'public/loans/manage.php');
    }
    if ($loanRow['status'] !== 'approved' || !empty($loanRow['disbursed_at'])) {
        flash('error', 'Only approved, undistributed loans can be disbursed.');
        redirect(BASE_URL . 'public/loans/manage.php');
    }

    $ok = loan_evaluate($id, (int)$user['id'], 'disbursed',
        (float)$loanRow['interest_percent']);
    if ($ok) {
        $disbursedLoan = loan_find($id);
        audit('loan.disburse', 'loan', $id, [
            'approved_by'      => isset($loanRow['approved_by']) ? (int)$loanRow['approved_by'] : null,
            'approved_at'      => $loanRow['approved_at'] ?? null,
            'disbursed_by'     => (int)$user['id'],
            'disbursed_at'     => $disbursedLoan['disbursed_at'] ?? date('Y-m-d H:i:s'),
            'amount'           => (float)$loanRow['amount'],
            'interest_percent' => (float)$loanRow['interest_percent'],
            'total_payable'    => (float)$loanRow['total_payable'],
        ]);
        require_once __DIR__ . '/../../includes/notifications_repo.php';
        notify(
            (int)$loanRow['member_id'],
            'Loan disbursed',
            'Your loan of ' . money($loanRow['amount']) . ' has been disbursed. ' .
            'Total payable: ' . money($loanRow['total_payable']) . '. ' .
            'You can now start repayments.',
            BASE_URL . 'public/loans/view.php?id=' . $id
        );
    }
    flash($ok ? 'success' : 'error', $ok ? 'Loan marked as disbursed.' : 'Could not disburse.');
    redirect(BASE_URL . 'public/loans/manage.php');
}

$id = (int)input('id', 0);
$loan = loan_find($id);
if (!$loan) {
    flash('error', 'Loan not found.');
    redirect(BASE_URL . 'public/loans/manage.php');
}
if (!in_array($loan['status'], ['guarantor_pending','under_review'], true)) {
    flash('info', 'This loan is not pending evaluation.');
    redirect(BASE_URL . 'public/loans/view.php?id=' . $id);
}

$lendable = loans_lendable_amount();
$cred = borrower_credibility((int)$loan['member_id'], $id);
$guarantors = loan_guarantors($id);
$allAccepted = count(array_filter($guarantors, fn($g) => $g['status'] !== 'accepted')) === 0;
$anyRejected = count(array_filter($guarantors, fn($g) => $g['status'] === 'rejected')) > 0;

$guarantorsCred = [];
foreach ($guarantors as $g) {
    $guarantorsCred[(int)$g['guarantor_id']] = guarantor_credibility((int)$g['guarantor_id']);
}

$errors = [];
$old = ['interest_percent' => '0', 'decision' => 'approve', 'note' => ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $old['interest_percent'] = input('interest_percent', '0');
    $old['decision']         = input('decision', 'approve');
    $old['note']             = input('note', '');

    if (!is_numeric($old['interest_percent']) || (float)$old['interest_percent'] < 0) {
        $errors[] = 'Interest must be a non-negative number.';
    }

    if ($old['decision'] === 'approve' && (float)$loan['amount'] > $lendable) {
        $errors[] = 'Cannot approve: available community funds (' . money($lendable) . ') '
                  . 'are less than the loan amount (' . money($loan['amount']) . ').';
    }

    if ((float)$old['interest_percent'] > 100) {
        $errors[] = 'Interest seems unrealistic (>100%).';
    }
    if ($old['decision'] === 'reject' && strlen(trim($old['note'])) < 3) {
        $errors[] = 'Please provide a reason for rejection.';
    }

    if (!$errors) {
        require_once __DIR__ . '/../../includes/notifications_repo.php';

        if ($old['decision'] === 'reject') {
            $ok = loan_evaluate($id, (int)$user['id'], 'rejected', 0, $old['note']);
            if ($ok) {
                audit('loan.reject', 'loan', $id, ['note' => $old['note']]);
                notify(
                    (int)$loan['member_id'],
                    'Loan application rejected',
                    'Your loan application for ' . money($loan['amount']) . ' was rejected. ' .
                        ($old['note'] ? 'Reason: ' . $old['note'] : ''),
                    BASE_URL . 'public/loans/view.php?id=' . $id
                );
                flash('success', 'Loan rejected.');
            } else {
                flash('error', 'Could not reject this loan. It may have already been processed.');
            }
        } else {
            $ok = loan_evaluate($id, (int)$user['id'], 'approved', (float)$old['interest_percent']);
            if ($ok) {
                audit('loan.approve', 'loan', $id, [
                    'interest' => $old['interest_percent'],
                    'guarantor_override' => (!$allAccepted || $anyRejected) ? 1 : 0,
                ]);
                notify(
                    (int)$loan['member_id'],
                    'Loan approved',
                    'Your loan of ' . money($loan['amount']) .
                    ' has been approved with ' . (float)$old['interest_percent'] . '% interest. ' .
                    'It will be disbursed shortly.',
                    BASE_URL . 'public/loans/view.php?id=' . $id
                );
                flash('success', 'Loan approved. Set the interest and disburse when ready.');
            } else {
                flash('error', 'Could not approve this loan. It may have already been processed.');
            }
        }
        redirect(BASE_URL . 'public/loans/view.php?id=' . $id);
    }
}

// Preview calculation
$previewInterest = (float)($old['interest_percent'] ?: 0);
$previewTotal    = (float)$loan['amount'] * (1 + $previewInterest / 100);

$pageTitle = 'Evaluate Loan #' . $id;
require __DIR__ . '/../../includes/header.php';
?>
<p><a href="manage.php">← Back to loans</a></p>
<h1>Evaluate Loan #<?= (int)$loan['id'] ?></h1>

<div class="grid" style="margin:20px 0;">
  <div class="stat"><div class="label">Applicant</div>     <div class="value" style="font-size:16px;"><?= e($loan['member_name']) ?></div></div>
  <div class="stat"><div class="label">Amount Requested</div><div class="value"><?= money($loan['amount']) ?></div></div>
  <div class="stat"><div class="label">Guarantors</div>    <div class="value"><?= count($guarantors) ?></div></div>
  <div class="stat"><div class="label">All Accepted</div>  <div class="value" style="color:<?= $allAccepted ? 'var(--success)' : 'var(--warning)' ?>;"><?= $allAccepted ? 'Yes' : 'No' ?></div></div>
</div>

<div class="card">
  <h2 style="margin-top:0;">Application details</h2>
  <table style="width:100%; font-size:14px;">
    <tr><td style="padding:6px 0; color:var(--text-dim); width:180px;">Applied</td>
        <td><?= e(date('d M Y H:i', strtotime($loan['created_at']))) ?></td></tr>
    <tr><td style="padding:6px 0; color:var(--text-dim);">Reason</td>
        <td><?= nl2br(e($loan['reason'])) ?></td></tr>
  </table>
      <?php if (!empty($loan['document_path'])): ?>
      <tr><td style="padding:6px 0; color:var(--text-dim);">Document</td>
          <td>
            <a class="btn btn-ghost" style="padding:4px 10px; font-size:12px;"
               href="<?= e(BASE_URL . 'public/file.php?path=' . rawurlencode($loan['document_path'])) ?>" target="_blank">
              📎 Open supporting document
            </a>
          </td></tr>
    <?php endif; ?>
</div>

<div class="card">
  <h2 style="margin-top:0;">Borrower credibility</h2>

  <div class="grid" style="grid-template-columns: repeat(auto-fit, minmax(140px, 1fr)); gap:12px;">
    <div>
      <div style="color:var(--text-dim); font-size:11px; text-transform:uppercase;">Total loans</div>
      <div style="font-size:22px; font-weight:700;"><?= $cred['loans_total'] ?></div>
    </div>
    <div>
      <div style="color:var(--text-dim); font-size:11px; text-transform:uppercase;">Completed</div>
      <div style="font-size:22px; font-weight:700; color:var(--success);"><?= $cred['loans_completed'] ?></div>
    </div>
    <div>
      <div style="color:var(--text-dim); font-size:11px; text-transform:uppercase;">Active</div>
      <div style="font-size:22px; font-weight:700; color:var(--primary);"><?= $cred['loans_active'] ?></div>
    </div>
    <div>
      <div style="color:var(--text-dim); font-size:11px; text-transform:uppercase;">Rejected</div>
      <div style="font-size:22px; font-weight:700; color:var(--danger);"><?= $cred['loans_rejected'] ?></div>
    </div>
    <div>
      <div style="color:var(--text-dim); font-size:11px; text-transform:uppercase;">Contributed</div>
      <div style="font-size:20px; font-weight:700; color:var(--success);"><?= money($cred['contrib_verified']) ?></div>
    </div>
    <div>
      <div style="color:var(--text-dim); font-size:11px; text-transform:uppercase;">As guarantor</div>
      <div style="font-size:22px; font-weight:700;"><?= $cred['guar_accepted'] ?> / <?= $cred['guar_asked'] ?></div>
    </div>
  </div>

  <?php if (($cred['loans_defaulted'] ?? 0) > 0): ?>
    <p style="color:var(--danger); margin-top:14px; font-size:13px;">
      ⚠️ <b>Prior loan default on record (<?= (int)$cred['loans_defaulted'] ?>).</b> Evaluate with extreme caution.
    </p>
  <?php elseif ($cred['loans_total'] === 0): ?>
    <p style="color:var(--warning); margin-top:14px; font-size:13px;">
      ⚠️ <b>First-time borrower.</b> No prior loan history. Consider requesting additional context or a higher-trust guarantor.
    </p>
  <?php elseif ($cred['loans_completed'] === 0 && $cred['loans_active'] === 0): ?>
    <p style="color:var(--warning); margin-top:14px; font-size:13px;">
      ⚠️ Applicant has no successfully completed loans yet.
    </p>
  <?php elseif ($cred['repaid_ratio'] >= 0.5): ?>
    <p style="color:var(--success); margin-top:14px; font-size:13px;">
      ✓ <b>Reliable borrower.</b> <?= $cred['loans_completed'] ?> of <?= $cred['loans_total'] ?>
      loans completed successfully.
    </p>
  <?php endif; ?>
</div>

<div class="card">
  <h2 style="margin-top:0;">Guarantors</h2>

  <?php foreach ($guarantors as $g):
    $gcolor = match($g['status']) {
      'accepted' => 'var(--success)',
      'rejected' => 'var(--danger)',
      default    => 'var(--warning)',
    };
    $gc = $guarantorsCred[(int)$g['guarantor_id']] ?? null;
  ?>
    <div style="border:1px solid var(--border); border-radius:var(--radius); padding:14px; margin-bottom:12px;">
      <div style="display:flex; justify-content:space-between; align-items:flex-start; flex-wrap:wrap; gap:10px;">
        <div>
          <div style="font-weight:600; font-size:15px;"><?= e($g['full_name']) ?></div>
          <div style="color:var(--text-dim); font-size:12px;"><?= e($g['email']) ?></div>
        </div>
        <div style="text-align:right;">
          <div style="color:<?= $gcolor ?>; font-weight:600; font-size:13px;">
            <?= e(ucfirst($g['status'])) ?>
          </div>
          <?php if ($g['responded_at']): ?>
            <div style="color:var(--text-dim); font-size:11px;">
              <?= e(date('d M Y', strtotime($g['responded_at']))) ?>
            </div>
          <?php endif; ?>
        </div>
      </div>

      <?php if ($gc): ?>
        <div style="display:flex; gap:20px; flex-wrap:wrap; margin-top:12px;
                    padding-top:12px; border-top:1px solid var(--border); font-size:13px;">
          <div>
            <span style="color:var(--text-dim);">Contributed:</span>
            <b style="color:var(--success);"><?= money($gc['contributed']) ?></b>
          </div>
          <div>
            <span style="color:var(--text-dim);">Member for:</span>
            <b><?= $gc['age_days'] ?> days</b>
          </div>
          <div>
            <span style="color:var(--text-dim);">Loans completed:</span>
            <b><?= $gc['loans_completed'] ?> / <?= $gc['loans_total'] ?></b>
          </div>
          <div>
            <span style="color:var(--text-dim);">Guaranteed for others:</span>
            <b><?= $gc['guar_accepted'] ?> / <?= $gc['guar_asked'] ?></b>
          </div>
          <div>
            <span style="color:var(--text-dim);">Trust score:</span>
            <?php
              $sc = $gc['trust_score'];
              $scolor = $sc >= 70 ? 'var(--success)' : ($sc >= 40 ? 'var(--warning)' : 'var(--danger)');
            ?>
            <b style="color:<?= $scolor ?>;"><?= $sc ?> / 100</b>
          </div>
        </div>

        <?php if ($gc['has_active_loan']): ?>
          <div style="margin-top:10px; padding:8px 12px; background:rgba(239,68,68,.1);
                      border:1px solid rgba(239,68,68,.3); border-radius:6px;
                      color:#fca5a5; font-size:12px;">
            ⚠️ This guarantor currently has an active loan. Their ability to cover
            the borrower's obligations may be limited.
          </div>
        <?php endif; ?>

        <?php if (!empty($gc['has_defaulted_loan'])): ?>
          <div style="margin-top:10px; padding:8px 12px; background:rgba(239,68,68,.1);
                      border:1px solid rgba(239,68,68,.3); border-radius:6px;
                      color:#fca5a5; font-size:12px;">
            ⚠️ This guarantor has <?= (int)$gc['loans_defaulted'] ?> defaulted loan(s) on record.
          </div>
        <?php endif; ?>

        <?php if ($gc['contributed'] == 0 && $gc['age_days'] < 30): ?>
          <div style="margin-top:10px; padding:8px 12px; background:rgba(245,158,11,.1);
                      border:1px solid rgba(245,158,11,.3); border-radius:6px;
                      color:#fcd34d; font-size:12px;">
            ⚠️ Recent member with no contribution history. Consider requesting a
            more established guarantor.
          </div>
        <?php endif; ?>
      <?php endif; ?>
    </div>
  <?php endforeach; ?>
</div>

<div class="card">
  <h2 style="margin-top:0;">Decision</h2>

    <div class="alert alert-info">
    💰 Available to lend: <b><?= money($lendable) ?></b> ·
    Loan amount: <b><?= money($loan['amount']) ?></b>
    <?php if ((float)$loan['amount'] > $lendable): ?>
      <span style="color:var(--danger);"> — insufficient funds</span>
    <?php endif; ?>
  </div>

  <?php foreach ($errors as $err): ?>
    <div class="alert alert-error"><?= e($err) ?></div>
  <?php endforeach; ?>

  <?php if ($anyRejected): ?>
    <div class="alert alert-error">
      ⚠️ <b>Guarantor Rejected:</b> At least one guarantor has rejected this loan request. As Super Admin, you can reject the loan or override and approve it.
    </div>
  <?php elseif (!$allAccepted): ?>
    <div class="alert alert-info">
      ⚠️ <b>Pending Guarantors:</b> Not all guarantors have accepted this loan yet. As Super Admin, you can still evaluate and override if needed.
    </div>
  <?php endif; ?>

  <form method="post">
    <div class="form-group">
      <label>Interest (%)</label>
      <input class="form-control" type="number" step="0.01" min="0" max="100"
             name="interest_percent" id="interestInput"
             value="<?= e($old['interest_percent']) ?>">
      <div class="form-help">
        Set to <b>0</b> for interest-free loans. Example: <b>5</b> for 5%.
      </div>
    </div>

    <div class="card" style="background:var(--bg); margin:0;">
      <div style="display:flex; justify-content:space-between; font-size:14px;">
        <span style="color:var(--text-dim);">Principal</span>
        <span style="font-weight:600;"><?= money($loan['amount']) ?></span>
      </div>
      <div style="display:flex; justify-content:space-between; font-size:14px; margin-top:6px;">
        <span style="color:var(--text-dim);">Interest</span>
        <span id="previewInterest"><?= money(0) ?></span>
      </div>
      <div style="display:flex; justify-content:space-between; font-size:14px; margin-top:6px;
                  border-top:1px solid var(--border); padding-top:6px;">
        <span style="color:var(--text-dim);">Total payable</span>
        <span style="font-weight:700;" id="previewTotal"><?= money($loan['amount']) ?></span>
      </div>
    </div>

    <div class="form-group" style="margin-top:16px;">
      <label>Note (required if rejecting)</label>
      <textarea class="form-control" name="note" rows="2"
                placeholder="Optional for approval, required for rejection."><?= e($old['note']) ?></textarea>
    </div>

    <div style="display:flex; gap:10px;">
      <?php
        $approveConfirm = '';
        if ($anyRejected) {
            $approveConfirm = "return confirm('ALERT: One or more guarantors REJECTED this loan application. Are you sure you want to override their rejection and approve this loan?');";
        } elseif (!$allAccepted) {
            $approveConfirm = "return confirm('ALERT: Not all guarantors have accepted this loan yet. Are you sure you want to override and approve this loan?');";
        }
      ?>
      <button class="btn btn-success" name="decision" value="approve" type="submit"
              <?= $approveConfirm ? 'onclick="' . e($approveConfirm) . '"' : '' ?>>
        ✓ Approve
      </button>
      <button class="btn btn-danger" name="decision" value="reject" type="submit">
        ✗ Reject
      </button>
      <a class="btn btn-ghost" href="manage.php">Cancel</a>
    </div>
  </form>
</div>

<script>
  // Live preview of interest + total as the user types
  (function () {
    const principal = <?= json_encode((float)$loan['amount']) ?>;
    const inputI = document.getElementById('interestInput');
    const outI   = document.getElementById('previewInterest');
    const outT   = document.getElementById('previewTotal');
    const fmt    = (n) => 'Rs. ' + n.toLocaleString(undefined, {minimumFractionDigits:2, maximumFractionDigits:2});
    const update = () => {
      const pct = parseFloat(inputI.value) || 0;
      const int = principal * pct / 100;
      outI.textContent = fmt(int);
      outT.textContent = fmt(principal + int);
    };
    inputI.addEventListener('input', update);
    update();
  })();
</script>

<?php require __DIR__ . '/../../includes/footer.php'; ?>