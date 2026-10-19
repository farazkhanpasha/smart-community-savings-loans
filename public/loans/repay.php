<?php
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/loans_repo.php';
require_once __DIR__ . '/../../includes/audit.php';

$user = require_login();

$id = (int)input('id', 0);
$loan = loan_find($id);
if (!$loan) {
    flash('error', 'Loan not found.');
    redirect(BASE_URL . 'public/loans/list.php');
}

if ((int)$loan['member_id'] !== (int)$user['id']) {
    http_response_code(403);
    die('403 Forbidden');
}

verify_csrf();

// FIX: Only allow repayment on actual disbursed/repaying loans
if (!in_array($loan['status'], ['disbursed','repaying'], true)) {
    flash('info', 'This loan is not currently repayable.');
    redirect(BASE_URL . 'public/loans/view.php?id=' . $id);
}

$repaid    = loan_repaid_total($id);
$pending   = loan_pending_repayment_total($id); // Needed for the fix
$remaining = max(0, (float)$loan['total_payable'] - $repaid);

// FIX: Calculate the actual maximum they can pay (Remaining minus what is already pending)
$maxPayable = max(0, $remaining - $pending);

$errors = [];
$old = ['amount' => '', 'method' => 'easypaisa', 'reference_no' => ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $old['amount']       = input('amount', '');
    $old['method']       = input('method', 'easypaisa');
    $old['reference_no'] = input('reference_no', '');

    if (!is_numeric($old['amount']) || (float)$old['amount'] <= 0) {
        $errors[] = 'Amount must be a positive number.';
    }
    // FIX: Use $maxPayable instead of $remaining
    if ((float)$old['amount'] > $maxPayable + 0.001) {
        $errors[] = 'Amount exceeds the remaining allowable balance (' . money($maxPayable) . '). You already have ' . money($pending) . ' pending verification.';
    }
    if (!in_array($old['method'], ['easypaisa','bank','cash','other'], true)) {
        $errors[] = 'Invalid payment method.';
    }
    if (!isset($_FILES['proof']) || $_FILES['proof']['error'] !== UPLOAD_ERR_OK) {
        $errors[] = 'Please upload proof of payment.';
    }

    if (!$errors) {
        try {
            $stored = handle_upload($_FILES['proof'], 'repayments');

            $stmt = db()->prepare(
                'INSERT INTO loan_repayments
                   (loan_id, amount, method, reference_no, proof_image, status)
                 VALUES (?, ?, ?, ?, ?, "pending")'
            );
            $stmt->execute([
                $id,
                (float)$old['amount'],
                $old['method'],
                $old['reference_no'] ?: null,
                $stored,
            ]);
            $repayId = (int)db()->lastInsertId();

            audit('loan.repayment.create', 'loan_repayment', $repayId, [
                'loan_id' => $id,
                'amount'  => $old['amount'],
            ]);

            db()->prepare(
                'UPDATE loans SET status = "repaying"
                 WHERE id = ? AND status IN ("approved","disbursed")'
            )->execute([$id]);

            flash('success', 'Repayment submitted. Super Admin will verify it.');
            redirect(BASE_URL . 'public/loans/view.php?id=' . $id);
        } catch (Throwable $e) {
            $errors[] = $e->getMessage();
        }
    }
}

$pageTitle = 'Repay Loan #' . $id;
require __DIR__ . '/../../includes/header.php';
?>
<p><a href="view.php?id=<?= (int)$id ?>">← Back to loan</a></p>
<h1>Repay Loan #<?= (int)$loan['id'] ?></h1>

<div class="grid" style="margin:20px 0;">
  <div class="stat"><div class="label">Total Payable</div>  <div class="value"><?= money($loan['total_payable']) ?></div></div>
  <div class="stat"><div class="label">Verified Repaid</div><div class="value" style="color:var(--success);"><?= money($repaid) ?></div></div>
  <div class="stat"><div class="label">Pending</div>         <div class="value" style="color:var(--warning);"><?= money($pending) ?></div></div>
  <div class="stat"><div class="label">Allowable Payment</div>       <div class="value" style="color:var(--primary);"><?= money($maxPayable) ?></div></div>
</div>

<div class="card">
  <?php foreach ($errors as $err): ?>
    <div class="alert alert-error"><?= e($err) ?></div>
  <?php endforeach; ?>

  <form method="post" enctype="multipart/form-data">
    <div class="grid" style="grid-template-columns: 1fr 1fr;">
      <div class="form-group">
        <label>Amount (Rs.)</label>
        <input class="form-control" type="number" step="0.01" min="1"
               name="amount" value="<?= e($old['amount']) ?>"
               max="<?= $maxPayable ?>" required>
        <div class="form-help">Maximum allowable: <?= money($maxPayable) ?></div>
      </div>
      <div class="form-group">
        <label>Payment method</label>
        <select class="form-control" name="method" required>
          <?php foreach (['easypaisa','bank','cash','other'] as $m): ?>
            <option value="<?= $m ?>" <?= $old['method']===$m?'selected':'' ?>>
              <?= ucfirst($m) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>
    </div>

    <div class="form-group">
      <label>Reference / Transaction ID (optional)</label>
      <input class="form-control" type="text" name="reference_no"
             value="<?= e($old['reference_no']) ?>">
    </div>

    <div class="form-group">
      <label>Upload proof (receipt / screenshot)</label>
      <input class="form-control" type="file" name="proof"
             accept="image/*,application/pdf" required>
    </div>

    <button class="btn btn-primary" type="submit">Submit repayment</button>
    <a class="btn btn-ghost" href="view.php?id=<?= (int)$id ?>">Cancel</a>
  </form>
</div>

<?php require __DIR__ . '/../../includes/footer.php'; ?>