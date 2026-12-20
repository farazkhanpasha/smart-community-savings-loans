<?php
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/loans_repo.php';

$user = require_role('super_admin');

$rawStatus = is_string($_GET['status'] ?? null) ? trim($_GET['status']) : '';
$focusId   = (int)($_GET['focus'] ?? 0);
$search    = is_string($_GET['q'] ?? null) ? trim($_GET['q']) : '';

$statusGroups = [
    'review'    => ['under_review'],
    'active'    => ['approved','disbursed','repaying'],
    'completed' => ['completed'],
    'rejected'  => ['rejected'],
    'defaulted' => ['defaulted'],
];

$statusFilter = null;
$filters = [];
if ($rawStatus !== '' && isset($statusGroups[$rawStatus])) {
    $statusFilter = $rawStatus;
    $filters['status'] = $statusGroups[$rawStatus];
} elseif (in_array($rawStatus, ['pending','guarantor_pending'], true)) {
    $statusFilter = $rawStatus;
    $filters['status'] = $rawStatus;
}

$loans = loans_all($filters);

// Search filter
if ($search !== '') {
    $needle = mb_strtolower($search);
    $loans = array_values(array_filter($loans, function ($l) use ($needle, $search) {
        return str_contains(mb_strtolower($l['member_name']), $needle)
            || str_contains((string)$l['id'], $search);
    }));
}

// Counts
$all         = loans_all();
$countReview = count(array_filter($all, fn($l) => $l['status'] === 'under_review'));
$countActive = count(array_filter($all, fn($l) => in_array($l['status'], ['approved','disbursed','repaying'], true)));
$countDone   = count(array_filter($all, fn($l) => $l['status'] === 'completed'));
$countRej    = count(array_filter($all, fn($l) => $l['status'] === 'rejected'));

$pageTitle = 'Manage Loans';
require __DIR__ . '/../../includes/header.php';
?>
<h1>Loan Management</h1>
<p style="color:var(--text-dim);">Review applications, set interest, approve, and track repayment.</p>

<div class="grid" style="margin:20px 0;">
  <a class="stat stat-warning" href="?status=review"><div class="label">Under Review</div><div class="value" style="color:var(--warning);"><?= $countReview ?></div></a>
  <a class="stat" href="?status=active"><div class="label">Active</div><div class="value" style="color:var(--primary);"><?= $countActive ?></div></a>
  <a class="stat stat-success" href="?status=completed"><div class="label">Completed</div><div class="value" style="color:var(--success);"><?= $countDone ?></div></a>
  <a class="stat stat-danger" href="?status=rejected"><div class="label">Rejected</div><div class="value" style="color:var(--danger);"><?= $countRej ?></div></a>
</div>

<div class="card">
  <form method="get" style="display:flex; gap:8px; flex-wrap:wrap; margin-bottom:16px;">
    <input class="form-control" type="text" name="q"
           value="<?= e($search) ?>"
           placeholder="Search by member name or loan #..."
           style="flex:1; min-width:220px;">
    <?php if ($statusFilter): ?>
      <input type="hidden" name="status" value="<?= e($statusFilter) ?>">
    <?php endif; ?>
    <button class="btn btn-primary" type="submit">Search</button>
    <?php if ($search !== ''): ?>
      <a class="btn btn-ghost" href="?<?= e($statusFilter ? 'status=' . rawurlencode($statusFilter) : '') ?>">Clear</a>
    <?php endif; ?>
  </form>

  <div class="filter-bar">
    <strong>Filter:</strong>
    <a class="btn <?= $statusFilter === null ? 'btn-primary' : 'btn-ghost' ?>" href="manage.php<?= $search !== '' ? '?q='.urlencode($search) : '' ?>">All</a>
    <a class="btn <?= $statusFilter === 'guarantor_pending' ? 'btn-primary' : 'btn-ghost' ?>" href="?status=guarantor_pending<?= $search !== '' ? '&q='.urlencode($search) : '' ?>">Awaiting Guarantors</a>
    <a class="btn <?= $statusFilter === 'review' ? 'btn-primary' : 'btn-ghost' ?>" href="?status=review<?= $search !== '' ? '&q='.urlencode($search) : '' ?>">Under Review</a>
    <a class="btn <?= $statusFilter === 'active' ? 'btn-primary' : 'btn-ghost' ?>" href="?status=active<?= $search !== '' ? '&q='.urlencode($search) : '' ?>">Active</a>
    <a class="btn <?= $statusFilter === 'completed' ? 'btn-primary' : 'btn-ghost' ?>" href="?status=completed<?= $search !== '' ? '&q='.urlencode($search) : '' ?>">Completed</a>
    <a class="btn <?= $statusFilter === 'rejected' ? 'btn-primary' : 'btn-ghost' ?>" href="?status=rejected<?= $search !== '' ? '&q='.urlencode($search) : '' ?>">Rejected</a>
  </div>

  <?php if ($search !== ''): ?>
    <div class="alert alert-info">
      Showing <b><?= count($loans) ?></b> result<?= count($loans) == 1 ? '' : 's' ?>
      for "<b><?= e($search) ?></b>"
    </div>
  <?php endif; ?>

  <?php if (empty($loans)): ?>
    <p style="color:var(--text-dim);">No loans match the filter.</p>
  <?php else: ?>
    <div style="overflow-x:auto;">
      <table style="width:100%; border-collapse:collapse; font-size:14px;">
        <thead>
          <tr style="text-align:left; border-bottom:1px solid var(--border);">
            <th style="padding:8px;">#</th>
            <th style="padding:8px;">Member</th>
            <th style="padding:8px;">Amount</th>
            <th style="padding:8px;">Interest</th>
            <th style="padding:8px;">Total Payable</th>
            <th style="padding:8px;">Repaid</th>
            <th style="padding:8px;">Remaining</th>
            <th style="padding:8px;">Status</th>
            <th style="padding:8px;">Applied</th>
            <th style="padding:8px;">Actions</th>
          </tr>
        </thead>
        <tbody>
        <?php foreach ($loans as $l):
          $lwb = loan_with_balance((int)$l['id']);
          $badgeCls = match(true) {
            in_array($l['status'], ['rejected','defaulted'], true)            => 'badge-danger',
            $l['status'] === 'completed'                                      => 'badge-success',
            in_array($l['status'], ['approved','disbursed','repaying'], true) => 'badge-info',
            in_array($l['status'], ['under_review','pending','guarantor_pending'], true) => 'badge-warning',
            default                                                           => 'badge-neutral',
          };
        ?>
          <tr style="border-bottom:1px solid var(--border);
                     <?= $focusId === (int)$l['id'] ? 'background:var(--primary-soft);' : '' ?>">
            <td style="padding:8px; color:var(--text-dim);"><?= (int)$l['id'] ?></td>
            <td style="padding:8px; font-weight:500;"><?= e($l['member_name']) ?></td>
            <td style="padding:8px; font-weight:600;"><?= money($l['amount']) ?></td>
            <td style="padding:8px;"><?= (float)$l['interest_percent'] ?>%</td>
            <td style="padding:8px;"><?= money($l['total_payable']) ?></td>
            <td style="padding:8px; color:var(--success);"><?= money($lwb['repaid']) ?></td>
            <td style="padding:8px; color:var(--warning);">
              <?= $lwb['remaining'] > 0 ? money($lwb['remaining']) : '—' ?>
            </td>
            <td style="padding:8px;">
              <span class="badge <?= $badgeCls ?>"><?= e(ucwords(str_replace('_', ' ', $l['status']))) ?></span>
            </td>
            <td style="padding:8px; color:var(--text-dim); font-size:12px;">
              <?= e(date('d M Y', strtotime($l['created_at']))) ?>
            </td>
            <td style="padding:8px; white-space:nowrap;">
              <a class="btn btn-ghost" style="padding:4px 10px; font-size:12px;"
                 href="view.php?id=<?= (int)$l['id'] ?>">View</a>
              <?php if (in_array($l['status'], ['guarantor_pending', 'under_review'], true)): ?>
                <a class="btn btn-primary" style="padding:4px 10px; font-size:12px;"
                   href="evaluate.php?id=<?= (int)$l['id'] ?>">Evaluate</a>
              <?php endif; ?>
              <?php if ($l['status'] === 'approved'): ?>
                <form method="post" action="evaluate.php" style="display:inline;">
                  <input type="hidden" name="id" value="<?= (int)$l['id'] ?>">
                  <input type="hidden" name="decision" value="disburse">
                  <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                  <button class="btn btn-primary" style="padding:4px 10px; font-size:12px;"
                          onclick="return confirm('Mark this loan as disbursed?');">
                    Disburse
                  </button>
                </form>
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
