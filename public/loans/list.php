<?php
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/loans_repo.php';

$user = require_login();

$myLoans        = loans_all(['member_id' => (int)$user['id']]);
$myGuarantees   = loans_as_guarantor((int)$user['id']);
$pendingGuarantees = array_filter($myGuarantees, fn($g) => $g['g_status'] === 'pending');

$pageTitle = 'My Loans';
require __DIR__ . '/../../includes/header.php';
?>
<h1>My Loans</h1>

<?php if (count($pendingGuarantees) > 0): ?>
  <div class="alert alert-info">
    You have <b><?= count($pendingGuarantees) ?></b> pending guarantor request(s).
    <a href="#guarantor-requests" style="color:inherit; text-decoration:underline;">Review now</a>
  </div>
<?php endif; ?>

<div class="card">
  <div style="display:flex; justify-content:space-between; align-items:center;">
    <h2 style="margin:0;">My Loan Applications</h2>
    <?php if (in_array($user['role'], ['member', 'category_admin'], true)): ?>
  <a class="btn btn-primary" href="apply.php">+ Apply for loan</a>
<?php endif; ?>
  </div>

  <?php if (empty($myLoans)): ?>
    <p style="color:var(--text-dim); margin-top:16px;">You have not applied for any loan yet.</p>
  <?php else: ?>
    <div style="overflow-x:auto; margin-top:16px;">
      <table style="width:100%; border-collapse:collapse; font-size:14px;">
        <thead>
          <tr style="text-align:left; border-bottom:1px solid var(--border);">
            <th style="padding:8px;">Date</th>
            <th style="padding:8px;">Amount</th>
            <th style="padding:8px;">Total Payable</th>
            <th style="padding:8px;">Remaining</th>
            <th style="padding:8px;">Status</th>
            <th style="padding:8px;"></th>
          </tr>
        </thead>
        <tbody>
        <?php foreach ($myLoans as $l):
          $color = match(true) {
            in_array($l['status'], ['rejected','defaulted'])      => 'var(--danger)',
            $l['status'] === 'completed'                          => 'var(--success)',
            in_array($l['status'], ['approved','disbursed','repaying']) => 'var(--primary)',
            default                                               => 'var(--warning)',
          };
          $lwb = loan_with_balance((int)$l['id']);
        ?>
          <tr style="border-bottom:1px solid var(--border);">
            <td style="padding:8px; color:var(--text-dim); font-size:12px;">
              <?= e(date('d M Y', strtotime($l['created_at']))) ?>
            </td>
            <td style="padding:8px;"><?= money($l['amount']) ?></td>
            <td style="padding:8px;"><?= money($l['total_payable']) ?></td>
            <td style="padding:8px;">
              <?= $lwb['remaining'] > 0 ? money($lwb['remaining']) : '—' ?>
            </td>
            <td style="padding:8px; color:<?= $color ?>; font-weight:600;">
              <?= e(str_replace('_',' ', $l['status'])) ?>
            </td>
            <td style="padding:8px; white-space:nowrap;">
              <a class="btn btn-ghost" style="padding:4px 10px; font-size:12px;"
                 href="view.php?id=<?= (int)$l['id'] ?>">View</a>
              <?php if (in_array($l['status'], ['repaying','disbursed'], true)): ?>
                <a class="btn btn-primary" style="padding:4px 10px; font-size:12px;"
                   href="repay.php?id=<?= (int)$l['id'] ?>">Repay</a>
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</div>

<div class="card" id="guarantor-requests">
  <h2 style="margin-top:0;">Guarantor Requests (for me)</h2>
  <?php if (empty($myGuarantees)): ?>
    <p style="color:var(--text-dim);">No guarantor requests.</p>
  <?php else: ?>
    <div style="overflow-x:auto;">
      <table style="width:100%; border-collapse:collapse; font-size:14px;">
        <thead>
          <tr style="text-align:left; border-bottom:1px solid var(--border);">
            <th style="padding:8px;">Applicant</th>
            <th style="padding:8px;">Amount</th>
            <th style="padding:8px;">Reason</th>
            <th style="padding:8px;">My response</th>
            <th style="padding:8px;">Loan status</th>
            <th style="padding:8px;"></th>
          </tr>
        </thead>
        <tbody>
        <?php foreach ($myGuarantees as $g):
          $gcolor = match($g['g_status']) {
            'accepted' => 'var(--success)',
            'rejected' => 'var(--danger)',
            default    => 'var(--warning)',
          };
        ?>
          <tr style="border-bottom:1px solid var(--border);">
            <td style="padding:8px;"><?= e($g['member_name']) ?></td>
            <td style="padding:8px;"><?= money($g['amount']) ?></td>
            <td style="padding:8px; color:var(--text-dim); font-size:12px; max-width:260px;">
              <?= e(mb_strimwidth($g['reason'], 0, 80, '…')) ?>
            </td>
            <td style="padding:8px; color:<?= $gcolor ?>; font-weight:600;">
              <?= e($g['g_status']) ?>
            </td>
            <td style="padding:8px;"><span class="pill"><?= e(str_replace('_',' ', $g['status'])) ?></span></td>
            <td style="padding:8px;">
              <?php if ($g['g_status'] === 'pending'): ?>
                <a class="btn btn-primary" style="padding:4px 10px; font-size:12px;"
                   href="guarantor.php?id=<?= (int)$g['g_id'] ?>">Respond</a>
              <?php else: ?>
                <a class="btn btn-ghost" style="padding:4px 10px; font-size:12px;"
                   href="view.php?id=<?= (int)$g['id'] ?>">View loan</a>
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</div>

<?php require __DIR__ . '/../../includes/footer.php'; ?>