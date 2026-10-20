<?php
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/loans_repo.php';
require_once __DIR__ . '/../../includes/audit.php';

$user = require_role(['member', 'category_admin']);

// Block if active loan exists
$hasActive = member_has_active_loan((int)$user['id']);
$lendable  = loans_lendable_amount();

$guarantors = eligible_guarantors((int)$user['id']);

$errors = [];
$old = [
    'amount'        => '',


    'reason'        => '',
    'guarantor_ids' => [],
];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if ($hasActive) {
        $errors[] = 'You have an active loan. Repay it before applying for a new one.';
    }

    $old['amount']        = input('amount', '');
    $old['reason']        = input('reason', '');
    $old['guarantor_ids'] = array_map('intval', $_POST['guarantor_ids'] ?? []);

    // Amount validation
    if (!is_numeric($old['amount']) || (float)$old['amount'] <= 0) {
        $errors[] = 'Loan amount must be a positive number.';
    }
    if (is_numeric($old['amount']) && (float)$old['amount'] > $lendable) {
        $errors[] = 'Requested amount exceeds the currently lendable community funds (' . money($lendable) . ').';
    }

    // Reason validation
    if (strlen(trim($old['reason'])) < 10) {
        $errors[] = 'Please provide a reason (at least 10 characters).';
    }

    // Guarantor validation
    if (count($old['guarantor_ids']) < 1) {
        $errors[] = 'Please select at least one guarantor.';
    }
    if (count($old['guarantor_ids']) > 3) {
        $errors[] = 'You can select at most 3 guarantors.';
    }
    if (in_array((int)$user['id'], $old['guarantor_ids'], true)) {
        $errors[] = 'You cannot be your own guarantor.';
    }

    // Validate each guarantor exists, is active
    if (!$errors) {
        $place = implode(',', array_fill(0, count($old['guarantor_ids']), '?'));
        $stmt = db()->prepare(
            "SELECT id FROM users
             WHERE id IN ($place) AND status = 'active' AND id <> ?"
        );
        $stmt->execute(array_merge($old['guarantor_ids'], [$user['id']]));
        $valid = array_map('intval', array_column($stmt->fetchAll(), 'id'));
        if (count($valid) !== count($old['guarantor_ids'])) {
            $errors[] = 'One or more selected guarantors are invalid.';
        }
    }

    // Optional document upload
    $docPath = null;
    if (!$errors && !empty($_FILES['document']['name']) && $_FILES['document']['error'] === UPLOAD_ERR_OK) {
        try {
            $docPath = handle_upload($_FILES['document'], 'loans');
        } catch (Throwable $e) {
            $errors[] = 'Document upload failed: ' . $e->getMessage();
        }
    }

    // Create the loan
    if (!$errors) {
        $loanId = loan_create([
            'member_id'     => (int)$user['id'],
            'amount'        => (float)$old['amount'],
            'reason'        => trim($old['reason']),
            'document_path' => $docPath,
        ]);

                require_once __DIR__ . '/../../includes/notifications_repo.php';
        notify_role(
            'super_admin',
            'New loan application',
            $user['full_name'] . ' submitted a loan application for ' . money((float)$old['amount']) . '. Review it after guarantor responses.',
            BASE_URL . 'public/loans/manage.php'
        );

        foreach ($old['guarantor_ids'] as $gid) {
            loan_add_guarantor($loanId, (int)$gid);
        }
        // Notify each guarantor — link to their "My Loans" page where pending requests are visible
        foreach ($old['guarantor_ids'] as $gid) {
            notify(
                (int)$gid,
                'New guarantor request',
                'You have been requested as a guarantor for ' . $user['full_name'] .
                '\'s loan of ' . money((float)$old['amount']) . '.',
                BASE_URL . 'public/loans/list.php#guarantor-requests'
            );
        }

        audit('loan.create', 'loan', $loanId, [
            'amount'     => $old['amount'],
            'guarantors' => $old['guarantor_ids'],
            'has_doc'    => $docPath ? 1 : 0,
        ]);

        flash('success', 'Loan application submitted. Waiting for guarantor responses.');
        redirect(BASE_URL . 'public/loans/view.php?id=' . $loanId);
    }
}

$pageTitle = 'Apply for Loan';
require __DIR__ . '/../../includes/header.php';
?>
<h1>Apply for a Loan</h1>

<?php if ($hasActive): ?>
  <div class="alert alert-error">
    You already have an active loan. You cannot apply for another until it is fully repaid.
    <a href="list.php" style="color:inherit; text-decoration:underline;">View my loans</a>
  </div>
<?php endif; ?>

<div class="card">
  <?php foreach ($errors as $err): ?>
    <div class="alert alert-error"><?= e($err) ?></div>
  <?php endforeach; ?>

  <div class="alert alert-info" style="margin-bottom:16px;">
    💰 Available to lend right now: <b><?= money($lendable) ?></b>
    <div style="font-size:12px; color:var(--text-dim); margin-top:4px;">
      Requests above this amount cannot be approved by the Super Admin.
    </div>
  </div>

  <form method="post" enctype="multipart/form-data" <?= $hasActive ? 'onsubmit="return false;"' : '' ?>>
    <div class="form-group">
      <label>Loan amount (Rs.)</label>
      <input class="form-control" type="number" step="0.01" min="1"
             name="amount" value="<?= e($old['amount']) ?>" required>
    </div>

    <div class="form-group">
      <label>Reason / purpose of the loan</label>
      <textarea class="form-control" name="reason" rows="4" required
                placeholder="Explain why you need this loan and how you will use it. This helps the Super Admin evaluate your application."><?= e($old['reason']) ?></textarea>
      <div class="form-help">At least 10 characters.</div>
    </div>

    <div class="form-group">
      <label>Supporting document (optional)</label>
      <input class="form-control" type="file" name="document"
             accept="image/*,application/pdf">
      <div class="form-help">
        Attach a bill, quote, or photo supporting your request.
        JPG · PNG · WEBP · PDF · max <?= (int)(MAX_UPLOAD_SIZE / 1024 / 1024) ?> MB
      </div>
    </div>

    <div class="form-group">
      <label>Select guarantors (1–3)</label>
      <div style="border:1px solid var(--border); border-radius:var(--radius); padding:12px; max-height:280px; overflow-y:auto; background:var(--bg);">
        <?php if (empty($guarantors)): ?>
          <p style="color:var(--text-dim); margin:0;">No eligible guarantors found.</p>
        <?php else: ?>
          <?php foreach ($guarantors as $g): ?>
            <label style="display:flex; align-items:center; gap:8px; padding:6px 0; cursor:pointer;">
              <input type="checkbox" name="guarantor_ids[]" value="<?= (int)$g['id'] ?>"
                <?= in_array((int)$g['id'], $old['guarantor_ids'], true) ? 'checked' : '' ?>>
              <span><?= e($g['full_name']) ?></span>
              <span style="color:var(--text-dim); font-size:12px;">(<?= e($g['email']) ?>)</span>
            </label>
          <?php endforeach; ?>
        <?php endif; ?>
      </div>
      <div class="form-help">
        Each guarantor will receive a request and must accept before your loan is reviewed by the Super Admin.
      </div>
    </div>

    <button class="btn btn-primary" type="submit" <?= $hasActive ? 'disabled' : '' ?>>
      Submit application
    </button>
    <a class="btn btn-ghost" href="list.php">Cancel</a>
  </form>
</div>

<?php require __DIR__ . '/../../includes/footer.php'; ?>