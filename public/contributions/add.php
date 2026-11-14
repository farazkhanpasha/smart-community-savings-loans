<?php
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/contributions_repo.php';
require_once __DIR__ . '/../../includes/projects_repo.php';
require_once __DIR__ . '/../../includes/audit.php';

$user = require_login();
// Only members submit contributions.
if (!in_array($user['role'], ['member', 'category_admin', 'super_admin'], true)) {
    flash('error', 'You do not have permission.');
    redirect(BASE_URL . 'public/dashboard.php');
}

$presetProjectId = (int)input('project_id', 0);
$projects = projects_all();
// Filter out cancelled/completed projects from the dropdown
$projects = array_filter($projects, fn($p) => in_array($p['status'], ['open','ongoing'], true));
$openProjectIds = array_values(array_map(static fn(array $p): int => (int)$p['id'], $projects));

$errors = [];
$old = [
    'amount'       => '',
    'method'       => 'easypaisa',
    'reference_no' => '',
    'note'         => '',
    'project_id'   => $presetProjectId ?: '',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $old['amount']       = input('amount', '');
    $old['method']       = input('method', 'easypaisa');
    $old['reference_no'] = input('reference_no', '');
    $old['note']         = input('note', '');
    $old['project_id']   = input('project_id', '');

    if ($old['project_id'] !== '') {
        if (!ctype_digit((string)$old['project_id']) || !in_array((int)$old['project_id'], $openProjectIds, true)) {
            $errors[] = 'Please select an open or ongoing project (or General Fund).';
        }
    }
    if (!is_numeric($old['amount']) || (float)$old['amount'] <= 0) {
        $errors[] = 'Amount must be a positive number.';
    }
    if (!in_array($old['method'], ['easypaisa','bank','cash','other'], true)) {
        $errors[] = 'Invalid payment method.';
    }
    if (!isset($_FILES['proof']) || $_FILES['proof']['error'] !== UPLOAD_ERR_OK) {
        $errors[] = 'Please upload proof of payment (image or PDF).';
    }

    if (!$errors) {
        try {
            $storedName = handle_upload($_FILES['proof'], 'contributions');

            $id = contribution_create([
                'member_id'    => (int)$user['id'],
                'project_id'   => $old['project_id'] ? (int)$old['project_id'] : null,
                'amount'       => (float)$old['amount'],
                'method'       => $old['method'],
                'reference_no' => $old['reference_no'],
                'proof_image'  => $storedName,
                'note'         => $old['note'],
            ]);

                        audit('contribution.create', 'contribution', $id, [
                'amount'     => $old['amount'],
                'project_id' => $old['project_id'] ?: null,
            ]);

            // Notify the correct verifier
            require_once __DIR__ . '/../../includes/notifications_repo.php';

            $projId = $old['project_id'] ? (int)$old['project_id'] : null;
            $contribRow = contribution_find($id);

            if ($projId) {
                $proj = projects_find($projId);
                $hasActiveCatAdmin = $contribRow && project_has_active_category_admin($contribRow);

                if ($proj && $hasActiveCatAdmin && (int)$proj['category_admin_id'] !== (int)$user['id']) {
                    // Assigned active Category Admin handles ordinary member contributions
                    notify(
                        (int)$proj['category_admin_id'],
                        'New contribution awaiting verification',
                        money((float)$old['amount']) . ' was contributed to "' .
                        $proj['title'] . '". Review it in Verify Contributions.',
                        BASE_URL . 'public/contributions/verify.php'
                    );
                } elseif ($proj) {
                    // Unassigned/inactive-admin project OR the assigned Category Admin's own contribution → notify Super Admins
                    $notifyTitle = !$hasActiveCatAdmin
                        ? 'Project contribution awaiting Super Admin review'
                        : 'Category Admin contribution awaiting verification';
                    $notifyBody = !$hasActiveCatAdmin
                        ? $user['full_name'] . ' contributed ' . money((float)$old['amount']) .
                          ' to "' . $proj['title'] . '" (no active Category Admin assigned).'
                        : $user['full_name'] . ' submitted ' . money((float)$old['amount']) .
                          ' to their assigned project, "' . $proj['title'] . '". Super Admin verification is required.';
                    notify_role(
                        'super_admin',
                        $notifyTitle,
                        $notifyBody,
                        BASE_URL . 'public/contributions/verify.php'
                    );
                }
            } else {
                // General fund contribution → notify all Super Admins
                notify_role(
                    'super_admin',
                    'New general fund contribution',
                    money((float)$old['amount']) . ' was contributed to the Central Fund. Review it in Verify Contributions.',
                    BASE_URL . 'public/contributions/verify.php'
                );
            }

            flash('success', 'Contribution submitted! It is now pending admin verification.');
            redirect(BASE_URL . 'public/contributions/list.php');
        } catch (Throwable $e) {
            $errors[] = $e->getMessage();
        }
    }
}

$pageTitle = 'Submit Contribution';
require __DIR__ . '/../../includes/header.php';
?>
<h1>Submit Contribution</h1>
<p style="color:var(--text-dim);">
  Send your payment via Easypaisa / bank, then upload the receipt here for verification.
</p>

<div class="card">
  <?php foreach ($errors as $err): ?>
    <div class="alert alert-error"><?= e($err) ?></div>
  <?php endforeach; ?>

  <form method="post" enctype="multipart/form-data">
    <div class="form-group">
      <label>Contribute to</label>
      <select class="form-control" name="project_id">
        <option value="">General / Central Fund</option>
        <?php foreach ($projects as $p): ?>
          <option value="<?= (int)$p['id'] ?>"
            <?= (string)$old['project_id'] === (string)$p['id'] ? 'selected' : '' ?>>
            <?= e($p['title']) ?> — target <?= money($p['target_amount']) ?>
          </option>
        <?php endforeach; ?>
      </select>
      <div class="form-help">
        Leave as "General / Central Fund" to contribute to the community pool
        (Super Admin will allocate to projects later). Choose a project to fund it directly.
      </div>
    </div>

    <div class="grid" style="grid-template-columns: 1fr 1fr;">
      <div class="form-group">
        <label>Amount (Rs.)</label>
        <input class="form-control" type="number" step="0.01" min="1"
               name="amount" value="<?= e($old['amount']) ?>" required>
      </div>
      <div class="form-group">
        <label>Payment Method</label>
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
             value="<?= e($old['reference_no']) ?>"
             placeholder="e.g. TXN1234567890 from Easypaisa">
    </div>

    <div class="form-group">
      <label>Upload receipt / screenshot</label>
      <input class="form-control" type="file" name="proof"
             accept="image/*,application/pdf" required>
      <div class="form-help">
        JPG / PNG / WEBP / PDF · max <?= (int)(MAX_UPLOAD_SIZE / 1024 / 1024) ?> MB
      </div>
    </div>

    <div class="form-group">
      <label>Note (optional)</label>
      <textarea class="form-control" name="note" rows="2"><?= e($old['note']) ?></textarea>
    </div>

    <button class="btn btn-primary" type="submit">Submit for verification</button>
    <a class="btn btn-ghost" href="list.php">Cancel</a>
  </form>
</div>

<?php require __DIR__ . '/../../includes/footer.php'; ?>