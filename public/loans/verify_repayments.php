<?php
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/loans_repo.php';
require_once __DIR__ . '/../../includes/audit.php';

$user = require_role('super_admin');

verify_csrf();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id       = (int)input('id', 0);
    $decision = input('decision', '');
    $note     = input('note', '');
    $redirect = BASE_URL . 'public/loans/verify_repayments.php';

    if (!in_array($decision, ['verified','rejected'], true)) {
        flash('error', 'Invalid decision.');
        redirect($redirect);
    }
    if ($decision === 'rejected' && $note === '') {
        flash('error', 'Please provide a reason for rejection.');
        redirect($redirect);
    }

    $stmt = db()->prepare(
        'SELECT r.*, l.id AS loan_id, l.total_payable
         FROM loan_repayments r
         JOIN loans l ON l.id = r.loan_id
         WHERE r.id = ? AND r.status = "pending" LIMIT 1'
    );
    $stmt->execute([$id]);
    $rep = $stmt->fetch();
    if (!$rep) {
        flash('error', 'Repayment not found or already processed.');
        redirect($redirect);
    }

    // Update repayment status
    db()->prepare(
        'UPDATE loan_repayments
         SET status = ?, verified_by = ?, verified_at = NOW(), rejection_note = ?
         WHERE id = ?'
    )->execute([$decision, (int)$user['id'], $note ?: null, $id]);

    audit('loan.repayment.' . $decision, 'loan_repayment', $id, ['note' => $note]);
        require_once __DIR__ . '/../../includes/notifications_repo.php';
    $memberIdStmt = db()->prepare('SELECT member_id FROM loans WHERE id = ?');
    $memberIdStmt->execute([(int)$rep['loan_id']]);
    $memberId = (int)$memberIdStmt->fetchColumn();
    if ($memberId) {
        if ($decision === 'verified') {
            notify(
                $memberId,
                'Repayment verified',
                'Your repayment of ' . money($rep['amount']) . ' has been verified.',
                BASE_URL . 'public/loans/view.php?id=' . (int)$rep['loan_id']
            );
        } else {
            notify(
                $memberId,
                'Repayment rejected',
                'Your repayment of ' . money($rep['amount']) . ' was rejected. ' .
                    ($note ? 'Reason: ' . $note : ''),
                BASE_URL . 'public/loans/view.php?id=' . (int)$rep['loan_id']
            );
        }
    }

    // If verified, check whether loan is fully repaid → mark completed
    if ($decision === 'verified') {
        $loanId = (int)$rep['loan_id'];
        $totalPayable = (float)$rep['total_payable'];
        $repaid = loan_repaid_total($loanId);

        if ($repaid + 0.001 >= $totalPayable) {
            db()->prepare(
                'UPDATE loans SET status = "completed" WHERE id = ? AND status = "repaying"'
            )->execute([$loanId]);
            audit('loan.completed', 'loan', $loanId);
                        notify(
                $memberId,
                'Loan fully repaid 🎉',
                'Congratulations! Your loan #' . $loanId . ' has been fully repaid and closed.',
                BASE_URL . 'public/loans/view.php?id=' . $loanId
            );
            flash('success', 'Repayment verified. Loan is now fully repaid and marked completed. 🎉');
            redirect($redirect);
        }
    }

    flash('success', 'Repayment ' . $decision . '.');
    redirect($redirect);
}

// Pending queue
$stmt = db()->prepare(
    'SELECT r.*, l.id AS loan_id, l.total_payable, l.amount AS principal,
            u.full_name AS member_name, u.email AS member_email
     FROM loan_repayments r
     JOIN loans l ON l.id = r.loan_id
     JOIN users u ON u.id = l.member_id
     WHERE r.status = "pending"
     ORDER BY r.created_at ASC'
);
$stmt->execute();
$rows = $stmt->fetchAll();

$pageTitle = 'Verify Repayments';
require __DIR__ . '/../../includes/header.php';
?>
<h1>Repayments to Verify</h1>
<p style="color:var(--text-dim);">Confirm member repayments before they reduce the loan balance.</p>

<div class="card">
  <?php if (empty($rows)): ?>
    <p style="color:var(--text-dim);">Nothing pending. 🎉</p>
  <?php else: ?>
    <div style="overflow-x:auto;">
      <table style="width:100%; border-collapse:collapse; font-size:14px;">
        <thead>
          <tr style="text-align:left; border-bottom:1px solid var(--border);">
            <th style="padding:8px;">Date</th>
            <th style="padding:8px;">Loan</th>
            <th style="padding:8px;">Member</th>
            <th style="padding:8px;">Amount</th>
            <th style="padding:8px;">Method</th>
            <th style="padding:8px;">Proof</th>
            <th style="padding:8px;">Action</th>
          </tr>
        </thead>
        <tbody>
        <?php foreach ($rows as $r):
          $repaidSoFar = loan_repaid_total((int)$r['loan_id']);
          $remaining   = max(0, (float)$r['total_payable'] - $repaidSoFar);
          $willComplete = ((float)$r['amount'] + 0.001) >= $remaining;
        ?>
          <tr style="border-bottom:1px solid var(--border);">
            <td style="padding:8px; color:var(--text-dim); font-size:12px;">
              <?= e(date('d M Y H:i', strtotime($r['created_at']))) ?>
            </td>
            <td style="padding:8px;">
              <a href="view.php?id=<?= (int)$r['loan_id'] ?>">#<?= (int)$r['loan_id'] ?></a>
              <div style="font-size:11px; color:var(--text-dim);">
                Total: <?= money($r['total_payable']) ?>
              </div>
            </td>
            <td style="padding:8px;">
              <?= e($r['member_name']) ?>
              <div style="font-size:11px; color:var(--text-dim);"><?= e($r['member_email']) ?></div>
            </td>
            <td style="padding:8px; font-weight:600;">
              <?= money($r['amount']) ?>
              <?php if ($willComplete): ?>
                <div style="font-size:11px; color:var(--success);">Final repayment</div>
              <?php endif; ?>
            </td>
            <td style="padding:8px;">
              <?= e(ucfirst($r['method'])) ?>
              <?php if ($r['reference_no']): ?>
                <div style="font-size:11px; color:var(--text-dim);"><?= e($r['reference_no']) ?></div>
              <?php endif; ?>
            </td>
            <td style="padding:8px;">
              <a class="btn btn-ghost" style="padding:4px 10px; font-size:12px;"
                 href="<?= e(UPLOAD_URL . $r['proof_image']) ?>" target="_blank">Open</a>
            </td>
            <td style="padding:8px;">
              <form method="post" style="display:flex; gap:6px; flex-wrap:wrap;">
                <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
                <input class="form-control" type="text" name="note"
                       placeholder="reason (if rejecting)"
                       style="padding:4px 8px; font-size:12px; width:160px;">
                <button class="btn btn-success" name="decision" value="verified"
                        style="padding:4px 10px; font-size:12px;">✓ Verify</button>
                <button class="btn btn-danger" name="decision" value="rejected"
                        style="padding:4px 10px; font-size:12px;">✗ Reject</button>
              </form>
            </td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</div>

<?php require __DIR__ . '/../../includes/footer.php'; ?>