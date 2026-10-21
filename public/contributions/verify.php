<?php
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/contributions_repo.php';
require_once __DIR__ . '/../../includes/audit.php';

$user = require_role(['super_admin', 'category_admin']);

if ($user['role'] === 'category_admin') {
    $projectIds = admin_project_ids((int)$user['id']);
    $pending    = contributions_all(['status' => 'pending', 'admin_project_ids' => $projectIds]);
    $pending = array_values(array_filter($pending, static fn(array $c): bool =>
        (int)$c['member_id'] !== (int)$user['id']
    ));
} else {
    // Super Admin handles general-fund contributions and the assigned Category Admin's
    // own contribution to their project. Ordinary member project contributions stay
    // with that project's Category Admin.
    $allPending = contributions_all(['status' => 'pending']);
    $pending = array_values(array_filter($allPending, static function (array $c) use ($user): bool {
        if ((int)$c['member_id'] === (int)$user['id']) return false;
        if ($c['project_id'] === null) return true; // General/Central Fund
        return ($c['member_role'] ?? '') === 'category_admin'
            && (int)$c['member_id'] === (int)($c['project_admin_id'] ?? 0);
    }));
}

// Handle verify / reject
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id       = (int)input('id', 0);
    $decision = input('decision', '');
    $note     = input('note', '');
    $redirect = BASE_URL . 'public/contributions/verify.php';

    $contrib = contribution_find($id);
    if (!$contrib) {
        flash('error', 'Contribution not found.');
        redirect($redirect);
    }

    // Category Admin can only verify contributions to THEIR projects
    if ($user['role'] === 'category_admin') {
        $myIds = admin_project_ids((int)$user['id']);
        if (!$contrib['project_id'] || !in_array((int)$contrib['project_id'], $myIds, true)) {
            flash('error', 'You can only verify contributions for your assigned projects.');
            redirect($redirect);
        }
    } else {
        // Super Admin may verify general-fund contributions, plus the assigned
        // Category Admin's own contribution to that project. Other project
        // contributions remain the assigned Category Admin's responsibility.
        $isGeneralFund = $contrib['project_id'] === null;
        $isAssignedAdminOwnContribution =
            ($contrib['member_role'] ?? '') === 'category_admin'
            && (int)$contrib['member_id'] === (int)($contrib['project_admin_id'] ?? 0);
        if (!$isGeneralFund && !$isAssignedAdminOwnContribution) {
            flash('error', 'Project contributions must be verified by the assigned Category Admin, except that the Super Admin can verify that Category Admin’s own contribution.');
            redirect($redirect);
        }
    }

    // NO ONE can verify their own contribution
    if ((int)$contrib['member_id'] === (int)$user['id']) {
        flash('error', 'You cannot verify your own contribution.');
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

    if (!contribution_verify($id, (int)$user['id'], $decision, $note ?: null)) {
        flash('error', 'This contribution has already been processed. Refresh the page and try again.');
        redirect($redirect);
    }
    audit('contribution.' . $decision, 'contribution', $id, ['note' => $note]);

    require_once __DIR__ . '/../../includes/notifications_repo.php';
    if ($decision === 'verified') {
        notify(
            (int)$contrib['member_id'],
            'Contribution verified',
            'Your contribution of ' . money($contrib['amount']) . ' has been verified.' .
                ($contrib['project_id'] ? ' Project: ' . ($contrib['project_title'] ?? '') : ' (General Fund)'),
            BASE_URL . 'public/contributions/list.php'
        );
    } else {
        notify(
            (int)$contrib['member_id'],
            'Contribution rejected',
            'Your contribution of ' . money($contrib['amount']) . ' was rejected. ' .
                ($note ? 'Reason: ' . $note : ''),
            BASE_URL . 'public/contributions/list.php'
        );
    }

    flash('success', 'Contribution ' . $decision . '.');
    redirect($redirect);
}

$pageTitle = 'Verify Contributions';
require __DIR__ . '/../../includes/header.php';
?>
<h1>Contributions to Verify</h1>
<p style="color:var(--text-dim);">
  <?= $user['role'] === 'super_admin'
      ? 'Showing pending general-fund contributions and assigned Category Admins’ own contributions to their projects. Other project contributions stay with the assigned Category Admin.'
      : 'Showing pending contributions for your assigned projects, excluding your own contributions.' ?>
</p>

<div class="card">
  <?php if (empty($pending)): ?>
    <p style="color:var(--text-dim);">Nothing pending. 🎉</p>
  <?php else: ?>
    <div style="overflow-x:auto;">
      <table style="width:100%; border-collapse:collapse; font-size:14px;">
        <thead>
          <tr style="text-align:left; border-bottom:1px solid var(--border);">
            <th style="padding:8px;">Date</th>
            <th style="padding:8px;">Member</th>
            <th style="padding:8px;">To</th>
            <th style="padding:8px;">Amount</th>
            <th style="padding:8px;">Method</th>
            <th style="padding:8px;">Receipt</th>
            <th style="padding:8px;">Action</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($pending as $c): ?>
            <tr style="border-bottom:1px solid var(--border);">
              <td style="padding:8px; color:var(--text-dim); font-size:12px;">
                <?= e(date('d M Y H:i', strtotime($c['created_at']))) ?>
              </td>
              <td style="padding:8px;">
                <?= e($c['member_name']) ?>
                <div style="font-size:11px; color:var(--text-dim);"><?= e($c['member_email']) ?></div>
              </td>
              <td style="padding:8px;">
                <?php if ($c['project_id']): ?>
                  <?= e($c['project_title']) ?>
                <?php else: ?>
                  <span class="pill">General Fund</span>
                <?php endif; ?>
              </td>
              <td style="padding:8px; font-weight:600;"><?= money($c['amount']) ?></td>
              <td style="padding:8px;">
                <?= e(ucfirst($c['method'])) ?>
                <?php if ($c['reference_no']): ?>
                  <div style="font-size:11px; color:var(--text-dim);"><?= e($c['reference_no']) ?></div>
                <?php endif; ?>
              </td>
              <td style="padding:8px;">
                <a href="<?= e(BASE_URL . 'public/file.php?path=' . rawurlencode($c['proof_image'])) ?>" target="_blank"
                   class="btn btn-ghost" style="padding:4px 10px; font-size:12px;">Open</a>
              </td>
              <td style="padding:8px;">
                <form method="post" style="display:flex; gap:6px; flex-wrap:wrap;"
                      onsubmit="return this.reject_note.value || !this.decision.value.includes('reject') || confirm('Reject without a reason?');">
                  <input type="hidden" name="id" value="<?= (int)$c['id'] ?>">
                  <input class="form-control" type="text" name="note" placeholder="reason (if rejecting)"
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