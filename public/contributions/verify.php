<?php
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/contributions_repo.php';
require_once __DIR__ . '/../../includes/audit.php';

$user = require_role(['super_admin', 'category_admin']);

$scope = input('scope', 'all');
if (!in_array($scope, ['all', 'direct'], true)) {
    $scope = 'all';
}

if ($user['role'] === 'category_admin') {
    $projectIds = admin_project_ids((int)$user['id']);
    $pending    = contributions_all(['status' => 'pending', 'admin_project_ids' => $projectIds]);
    $pending = array_values(array_filter($pending, static fn(array $c): bool =>
        (int)$c['member_id'] !== (int)$user['id']
    ));
} else {
    // Super Admin handles general-fund, unassigned/inactive-admin project contributions,
    // Category Admins' own contributions, and can override/verify any project contribution.
    $hasOtherSuper = has_other_active_super_admin((int)$user['id']);
    $allPending = contributions_all(['status' => 'pending']);
    $pending = array_values(array_filter($allPending, static function (array $c) use ($user, $hasOtherSuper, $scope): bool {
        $hasActiveCatAdmin = project_has_active_category_admin($c);
        $isOwn = (int)$c['member_id'] === (int)$user['id'];

        if ($isOwn) {
            if ($c['project_id'] !== null && $hasActiveCatAdmin && (int)$c['project_admin_id'] !== (int)$user['id']) {
                return false;
            }
            if ($hasOtherSuper || empty($c['proof_image'])) {
                return false;
            }
        }

        if ($scope === 'direct') {
            return $c['project_id'] === null
                || !$hasActiveCatAdmin
                || (int)$c['member_id'] === (int)($c['project_admin_id'] ?? 0);
        }

        return true;
    }));
}

// Handle verify / reject
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id       = (int)input('id', 0);
    $decision = input('decision', '');
    $note     = input('note', '');
    $redirect = BASE_URL . 'public/contributions/verify.php'
        . ($user['role'] === 'super_admin' && $scope === 'direct' ? '?scope=direct' : '');

    $contrib = contribution_find($id);
    if (!$contrib) {
        flash('error', 'Contribution not found.');
        redirect($redirect);
    }

    // Category Admin can only verify contributions to THEIR projects (never their own)
    if ($user['role'] === 'category_admin') {
        $myIds = admin_project_ids((int)$user['id']);
        if (!$contrib['project_id'] || !in_array((int)$contrib['project_id'], $myIds, true)) {
            flash('error', 'You can only verify contributions for your assigned projects.');
            redirect($redirect);
        }
        if ((int)$contrib['member_id'] === (int)$user['id']) {
            flash('error', 'You cannot verify your own contribution.');
            redirect($redirect);
        }
    } else {
        // Super Admin can verify General Fund, unassigned/inactive-admin projects,
        // Category Admins' own contributions, and override any project contribution.
        // Self-verification is allowed only for the sole active Super Admin with valid proof.
        if ((int)$contrib['member_id'] === (int)$user['id']) {
            $hasOtherSuper = has_other_active_super_admin((int)$user['id']);
            $hasActiveOtherProjectAdmin = project_has_active_category_admin($contrib)
                && (int)$contrib['project_admin_id'] !== (int)$user['id'];
            $proofRel = ltrim(str_replace('\\', '/', (string)($contrib['proof_image'] ?? '')), '/');
            $proofExists = $proofRel !== ''
                && !str_contains($proofRel, '..')
                && is_file(UPLOAD_PATH . str_replace('/', DIRECTORY_SEPARATOR, $proofRel));

            if ($hasOtherSuper || $hasActiveOtherProjectAdmin || !$proofExists) {
                flash('error', 'You cannot verify your own contribution (another admin is available to verify it, or proof is missing).');
                redirect($redirect);
            }
        }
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
    $isSelfVerified = (int)$contrib['member_id'] === (int)$user['id'];
    $isAdminOverride = $user['role'] === 'super_admin'
        && project_has_active_category_admin($contrib)
        && (int)$contrib['member_id'] !== (int)($contrib['project_admin_id'] ?? 0)
        && !$isSelfVerified;
    audit('contribution.' . $decision, 'contribution', $id, [
        'note'           => $note,
        'self_verified'  => $isSelfVerified ? 1 : 0,
        'admin_override' => $isAdminOverride ? 1 : 0,
    ]);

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
      ? 'Verify General Fund contributions, projects without an active Category Admin, Category Admins’ own contributions, or override any project contribution.'
      : 'Showing pending contributions for your assigned projects, excluding your own contributions.' ?>
</p>

<div class="card">
  <?php if ($user['role'] === 'super_admin'): ?>
    <div style="display:flex; gap:10px; flex-wrap:wrap; align-items:center; margin-bottom:16px;">
      <strong>View:</strong>
      <a class="btn <?= $scope === 'all' ? 'btn-primary' : 'btn-ghost' ?>" href="verify.php">All Pending</a>
      <a class="btn <?= $scope === 'direct' ? 'btn-primary' : 'btn-ghost' ?>" href="?scope=direct">Direct Queue (General &amp; Unassigned)</a>
    </div>
  <?php endif; ?>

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
                <?php if ((int)$c['member_id'] === (int)$user['id']): ?>
                  <div style="margin-top:4px;"><span class="badge badge-warning">Your contribution (proof visible to community)</span></div>
                <?php endif; ?>
                <div style="font-size:11px; color:var(--text-dim);"><?= e($c['member_email']) ?></div>
              </td>
              <td style="padding:8px;">
                <?php if ($c['project_id']): ?>
                  <?= e($c['project_title']) ?>
                  <?php if (!project_has_active_category_admin($c)): ?>
                    <div style="font-size:11px; color:var(--warning);">No active Category Admin</div>
                  <?php elseif ((int)$c['member_id'] === (int)($c['project_admin_id'] ?? 0)): ?>
                    <div style="font-size:11px; color:var(--primary);">Category Admin's own contribution</div>
                  <?php elseif ($user['role'] === 'super_admin'): ?>
                    <div style="font-size:11px; color:var(--text-dim);">Assigned to: <?= e($c['project_admin_name']) ?></div>
                  <?php endif; ?>
                <?php else: ?>
                  <span class="badge badge-info">General Fund</span>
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
                      onsubmit="if (event.submitter && event.submitter.value === 'rejected' && !this.elements.note.value.trim()) { alert('Please provide a reason when rejecting.'); this.elements.note.focus(); return false; } return true;">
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