<?php
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/loans_repo.php';
require_once __DIR__ . '/../../includes/audit.php';

$user = require_login();

$rowId = (int)input('id', 0);
if (!$rowId) {
    flash('error', 'Invalid request.');
    redirect(BASE_URL . 'public/loans/list.php');
}

// Find the guarantor row
$stmt = db()->prepare(
    'SELECT g.*, l.amount, l.reason, l.document_path, l.status AS loan_status, u.full_name AS member_name
     FROM loan_guarantors g
     JOIN loans l ON l.id = g.loan_id
     JOIN users u ON u.id = l.member_id
     WHERE g.id = ? LIMIT 1'
);
$stmt->execute([$rowId]);
$g = $stmt->fetch();

if (!$g) {
    flash('error', 'Guarantor request not found.');
    redirect(BASE_URL . 'public/loans/list.php');
}
if ((int)$g['guarantor_id'] !== (int)$user['id']) {
    http_response_code(403);
    die('403 Forbidden — this request is not for you.');
}
if ($g['loan_status'] !== 'guarantor_pending') {
    flash('info', 'This loan is no longer awaiting guarantor responses.');
    redirect(BASE_URL . 'public/loans/view.php?id=' . (int)$g['loan_id']);
}
if ($g['status'] !== 'pending') {
    flash('info', 'You have already responded to this request.');
    redirect(BASE_URL . 'public/loans/view.php?id=' . (int)$g['loan_id']);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $decision = input('decision', '');
    if (!in_array($decision, ['accepted','rejected'], true)) {
        flash('error', 'Invalid decision.');
    } else {
        $ok = loan_guarantor_respond($rowId, (int)$user['id'], $decision);
                if ($ok) {
            audit('loan.guarantor.' . $decision, 'loan_guarantor', $rowId);
            require_once __DIR__ . '/../../includes/notifications_repo.php';
            $ownerStmt = db()->prepare('SELECT member_id FROM loans WHERE id = ?');
            $ownerStmt->execute([(int)$g['loan_id']]);
            $ownerId = (int)$ownerStmt->fetchColumn();
            if ($ownerId) {
                notify(
                    $ownerId,
                    'Guarantor ' . $decision,
                    $user['full_name'] . ' has ' . $decision . ' your guarantor request.',
                    BASE_URL . 'public/loans/view.php?id=' . (int)$g['loan_id']
                );
            }
            flash('success', 'You ' . $decision . ' the guarantor request.');
        } else {
            flash('error', 'Could not process your decision.');
        }
    }
    redirect(BASE_URL . 'public/loans/list.php');
}

$pageTitle = 'Guarantor Request';
require __DIR__ . '/../../includes/header.php';
?>
<h1>Guarantor Request</h1>

<div class="card">
  <p style="color:var(--text-dim); margin-top:0;">
    <b style="color:var(--text);"><?= e($g['member_name']) ?></b>
    has requested you as a guarantor for their loan application.
  </p>

  <table style="width:100%; font-size:14px; margin:16px 0;">
    <tr><td style="padding:6px 0; color:var(--text-dim); width:180px;">Loan amount</td>
        <td style="font-weight:600;"><?= money($g['amount']) ?></td></tr>
    <tr><td style="padding:6px 0; color:var(--text-dim);">Reason</td>
        <td><?= nl2br(e($g['reason'])) ?></td></tr>
    <?php if (!empty($g['document_path'])): ?>
      <tr><td style="padding:6px 0; color:var(--text-dim);">Supporting document</td>
          <td>
            <a class="btn btn-ghost" style="padding:4px 10px; font-size:12px;"
               href="<?= e(BASE_URL . 'public/file.php?path=' . rawurlencode($g['document_path'])) ?>" target="_blank">
              📎 View document
            </a>
          </td></tr>
    <?php endif; ?>
  </table>

  <p style="color:var(--text-dim); font-size:13px;">
    By accepting, you confirm that you trust this member will repay the loan as agreed.
    If the loan is approved by the Super Admin, you may be contacted regarding the borrower's obligations.
  </p>

  <form method="post" style="display:flex; gap:10px; flex-wrap:wrap; margin-top:16px;">
    <button class="btn btn-success" name="decision" value="accepted" type="submit">✓ Accept</button>
    <button class="btn btn-danger" name="decision" value="rejected" type="submit">✗ Reject</button>
    <a class="btn btn-ghost" href="list.php">Cancel</a>
  </form>
</div>

<?php require __DIR__ . '/../../includes/footer.php'; ?>