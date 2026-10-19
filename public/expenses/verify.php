<?php
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/expenses_repo.php';
require_once __DIR__ . '/../../includes/projects_repo.php'; // Added to check funds
require_once __DIR__ . '/../../includes/audit.php';

$user = require_role('super_admin');

verify_csrf();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id       = (int)input('id', 0);
    $decision = input('decision', '');
    $note     = input('note', '');
    $redirect = BASE_URL . 'public/expenses/verify.php';

    $expense = expense_find($id);
    if (!$expense) {
        flash('error', 'Expense not found.');
        redirect($redirect);
    }

    if (!in_array($decision, ['verified','rejected'], true)) {
        flash('error', 'Invalid decision.');
        redirect($redirect);
    }
    if ($decision === 'rejected' && $note === '') {
        flash('error', 'Please provide a reason when rejecting.');
        redirect($redirect);
    }

    // FIX: Check if the project has enough funds before verifying
    if ($decision === 'verified') {
        $fin = project_financials((int)$expense['project_id']);
        if ((float)$expense['amount'] > $fin['available'] + 0.001) {
            flash('error', 'Cannot verify: Expense amount (' . money($expense['amount']) . ') exceeds project available funds (' . money($fin['available']) . ').');
            redirect($redirect);
        }
    }

    expense_verify($id, (int)$user['id'], $decision, $note ?: null);
    audit('expense.' . $decision, 'expense', $id, ['note' => $note]);

    flash('success', 'Expense ' . $decision . '.');
    redirect($redirect);
}

$pending = expenses_all(['status' => 'pending']);

$pageTitle = 'Verify Expenses';
require __DIR__ . '/../../includes/header.php';
?>
<h1>Expenses Awaiting Verification</h1>

<div class="card">
  <?php if (empty($pending)): ?>
    <p style="color:var(--text-dim);">Nothing pending. 🎉</p>
  <?php else: ?>
    <div style="overflow-x:auto;">
      <table style="width:100%; border-collapse:collapse; font-size:14px;">
        <thead>
          <tr style="text-align:left; border-bottom:1px solid var(--border);">
            <th style="padding:8px;">Date</th>
            <th style="padding:8px;">Project</th>
            <th style="padding:8px;">Submitted by</th>
            <th style="padding:8px;">Title</th>
            <th style="padding:8px;">Type</th>
            <th style="padding:8px;">Amount</th>
            <th style="padding:8px;">Proof</th>
            <th style="padding:8px;">Action</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($pending as $e): ?>
            <tr style="border-bottom:1px solid var(--border);">
              <td style="padding:8px; color:var(--text-dim); font-size:12px;">
                <?= e(date('d M Y H:i', strtotime($e['created_at']))) ?>
              </td>
              <td style="padding:8px;"><?= e($e['project_title']) ?></td>
              <td style="padding:8px;"><?= e($e['submitter_name']) ?></td>
              <td style="padding:8px;"><?= e($e['title']) ?></td>
              <td style="padding:8px;"><span class="pill"><?= e($e['expense_type']) ?></span></td>
              <td style="padding:8px; font-weight:600;"><?= money($e['amount']) ?></td>
              <td style="padding:8px;">
                <a class="btn btn-ghost" style="padding:4px 10px; font-size:12px;"
                   href="<?= e(UPLOAD_URL . $e['proof_image']) ?>" target="_blank">Open</a>
              </td>
              <td style="padding:8px;">
                <form method="post" style="display:flex; gap:6px; flex-wrap:wrap;">
                  <input type="hidden" name="id" value="<?= (int)$e['id'] ?>">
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