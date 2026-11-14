<?php
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/projects_repo.php';
require_once __DIR__ . '/../../includes/contributions_repo.php';
require_once __DIR__ . '/../../includes/allocations_repo.php';
require_once __DIR__ . '/../../includes/expenses_repo.php';

$user = require_role(['super_admin', 'category_admin']);

$id = (int)input('id', 0);
$project = projects_find($id);
if (!$project) {
    flash('error', 'Project not found.');
    redirect(BASE_URL . 'public/projects/list.php');
}

// Category Admin can only see their own project reports
if ($user['role'] === 'category_admin') {
    $myIds = admin_project_ids((int)$user['id']);
    if (!in_array($id, $myIds, true)) {
        http_response_code(403);
        die('403 Forbidden — you can only view reports for your own projects.');
    }
}

$fin       = project_financials($id);
$contribs  = contributions_all(['project_id' => $id]);
$allocs    = allocations_for_project($id);
$exps      = expenses_all(['project_id' => $id]);
$surpluses = project_surplus_for_project($id);

// Build timeline from verified transactions only, tracking actual dates + deterministic tie-breakers
$timeline = [];
foreach ($contribs as $c) {
    if ($c['status'] !== 'verified') continue;
    $txDate = (string)$c['created_at'];
    $timeline[] = [
        'id'       => (int)$c['id'],
        'date'     => $txDate,
        'ts'       => strtotime($txDate) ?: 0,
        'priority' => 1,
        'kind'     => 'Contribution',
        'detail'   => $c['member_name'] . ' — ' . ucfirst($c['method'])
                     . ($c['reference_no'] ? ' · ' . $c['reference_no'] : ''),
        'amount'   => +(float)$c['amount'],
        'color'    => 'var(--success)',
        'proof'    => $c['proof_image'],
    ];
}
foreach ($allocs as $a) {
    $amt = (float)$a['amount'];
    $txDate = (string)$a['created_at'];
    $isReturn = $amt < 0;
    $timeline[] = [
        'id'       => (int)$a['id'],
        'date'     => $txDate,
        'ts'       => strtotime($txDate) ?: 0,
        'priority' => $isReturn ? 5 : 2,
        'kind'     => $isReturn ? 'Allocation Return' : 'Allocation',
        'detail'   => ($isReturn ? 'Returned to Central Fund — ' : 'From Central Fund — ')
                     . $a['admin_name']
                     . ($a['note'] ? ' · ' . $a['note'] : ''),
        'amount'   => $amt,
        'color'    => 'var(--primary)',
        'proof'    => null,
    ];
}
foreach ($exps as $e) {
    if ($e['status'] !== 'verified') continue;
    $txDate = (string)$e['created_at'];
    $timeline[] = [
        'id'       => (int)$e['id'],
        'date'     => $txDate,
        'ts'       => strtotime($txDate) ?: 0,
        'priority' => 3,
        'kind'     => 'Expense',
        'detail'   => $e['title'] . ' — ' . ucfirst($e['expense_type'])
                     . ' (submitted by ' . $e['submitter_name'] . ')',
        'amount'   => -(float)$e['amount'],
        'color'    => 'var(--danger)',
        'proof'    => $e['proof_image'],
    ];
}
foreach ($surpluses as $s) {
    $txDate = (string)$s['created_at'];
    $timeline[] = [
        'id'       => (int)$s['id'],
        'date'     => $txDate,
        'ts'       => strtotime($txDate) ?: 0,
        'priority' => 4,
        'kind'     => 'Surplus Transfer',
        'detail'   => 'To Central Fund — ' . $s['admin_name']
                     . ($s['note'] ? ' · ' . $s['note'] : ''),
        'amount'   => -(float)$s['amount'],
        'color'    => 'var(--warning)',
        'proof'    => null,
    ];
}

usort($timeline, static function (array $a, array $b): int {
    // 1. Compare calendar date (Y-m-d) of the transaction
    $dayA = substr($a['date'], 0, 10);
    $dayB = substr($b['date'], 0, 10);
    if ($dayA !== $dayB) {
        return $dayA <=> $dayB;
    }
    // 2. On the same date, process inflows (amount >= 0) before outflows (amount < 0)
    //    so same-day expenses or settlement transfers never produce a false negative dip
    $inflowOrderA = $a['amount'] >= 0 ? 0 : 1;
    $inflowOrderB = $b['amount'] >= 0 ? 0 : 1;
    if ($inflowOrderA !== $inflowOrderB) {
        return $inflowOrderA <=> $inflowOrderB;
    }
    // 3. Compare exact timestamp (H:i:s)
    if ($a['ts'] !== $b['ts']) {
        return $a['ts'] <=> $b['ts'];
    }
    // 4. Deterministic tie-breakers: transaction kind priority, then database ID ascending
    if ($a['priority'] !== $b['priority']) {
        return $a['priority'] <=> $b['priority'];
    }
    return $a['id'] <=> $b['id'];
});

// Pending items for reference (not in running balance)
$pendingContribs = array_filter($contribs, fn($c) => $c['status'] === 'pending');
$pendingExpenses = array_filter($exps,     fn($e) => $e['status'] === 'pending');

$pageTitle = 'Report — ' . $project['title'];
require __DIR__ . '/../../includes/header.php';
?>
<p class="no-print">
  <a href="view.php?id=<?= (int)$id ?>">← Back to project</a>
  <?php if ($user['role'] === 'category_admin'): ?>
    · <a href="my.php">My Projects</a>
  <?php endif; ?>
</p>

<!-- Print header (only visible when printing) -->
<div class="print-only" style="display:none;">
  <div style="text-align:center; margin-bottom:20px;">
    <div style="font-size:18px; font-weight:700;"><?= e(APP_NAME) ?></div>
    <div style="font-size:12px; color:#666;">Financial Report</div>
  </div>
</div>

<div style="display:flex; justify-content:space-between; align-items:flex-start; flex-wrap:wrap; gap:12px;">
  <div>
    <h1 style="margin-bottom:4px;">Financial Report — <?= e($project['title']) ?></h1>
    <p style="color:var(--text-dim); margin:0;">
      Generated <?= e(date('d M Y H:i')) ?> ·
      Managed by <b><?= e($project['admin_name'] ?? '—') ?></b> ·
      Status: <span class="pill"><?= e($project['status']) ?></span>
    </p>
  </div>
  <button type="button" class="btn btn-primary no-print" onclick="window.print();">
    🖨 Print / Save as PDF
  </button>
</div>

<!-- ============ SUMMARY ============ -->
<div class="grid" style="margin:20px 0;">
  <div class="stat">
    <div class="label">Target</div>
    <div class="value"><?= money($project['target_amount']) ?></div>
  </div>
  <div class="stat">
    <div class="label">Contributions</div>
    <div class="value" style="color:var(--success);"><?= money($fin['contributions']) ?></div>
  </div>
  <div class="stat">
    <div class="label">Allocations</div>
    <div class="value" style="color:var(--primary);"><?= money($fin['allocations']) ?></div>
  </div>
  <div class="stat">
    <div class="label">Expenses</div>
    <div class="value" style="color:var(--danger);"><?= money($fin['expenses']) ?></div>
  </div>
  <div class="stat">
    <div class="label">Surplus Transferred</div>
    <div class="value" style="color:var(--warning);"><?= money($fin['surplus_transferred']) ?></div>
  </div>
  <div class="stat">
    <div class="label">Available</div>
    <div class="value" style="color:var(--warning);"><?= money($fin['available']) ?></div>
  </div>
</div>

<!-- ============ TIMELINE ============ -->
<div class="card">
  <h2 style="margin-top:0;">Verified transaction timeline</h2>
  <p style="color:var(--text-dim); font-size:13px; margin-top:0;">
    Only <b>verified</b> contributions, allocations, expenses, and surplus transfers are included here.
    Pending items are shown separately below.
  </p>

  <?php if (empty($timeline)): ?>
    <p style="color:var(--text-dim);">No verified transactions yet.</p>
  <?php else: ?>
    <div style="overflow-x:auto;">
      <table style="width:100%; border-collapse:collapse; font-size:14px;">
        <thead>
          <tr style="text-align:left; border-bottom:1px solid var(--border);">
            <th style="padding:8px;">Date</th>
            <th style="padding:8px;">Type</th>
            <th style="padding:8px;">Details</th>
            <th style="padding:8px;">Proof</th>
            <th style="padding:8px; text-align:right;">Amount</th>
            <th style="padding:8px; text-align:right;">Running Balance</th>
          </tr>
        </thead>
        <tbody>
        <?php
          $running = 0;
          foreach ($timeline as $t):
            $running += $t['amount'];
        ?>
          <tr style="border-bottom:1px solid var(--border);">
            <td style="padding:8px; color:var(--text-dim); font-size:12px; white-space:nowrap;">
              <?= e(date('d M Y H:i', strtotime($t['date']))) ?>
            </td>
            <td style="padding:8px;">
              <span class="pill" style="color:<?= $t['color'] ?>;"><?= e($t['kind']) ?></span>
            </td>
            <td style="padding:8px;"><?= e($t['detail']) ?></td>
            <td style="padding:8px;">
              <?php if ($t['proof']): ?>
                <a href="<?= e(BASE_URL . 'public/file.php?path=' . rawurlencode($t['proof'])) ?>" target="_blank">View</a>
              <?php else: ?>
                <span style="color:var(--text-dim);">—</span>
              <?php endif; ?>
            </td>
            <td style="padding:8px; text-align:right; color:<?= $t['color'] ?>; font-weight:600;">
              <?= $t['amount'] >= 0 ? '+' : '−' ?><?= money(abs($t['amount'])) ?>
            </td>
            <td style="padding:8px; text-align:right; color:var(--text-dim); font-variant-numeric: tabular-nums;">
              <?= money($running) ?>
            </td>
          </tr>
        <?php endforeach; ?>
        </tbody>
        <tfoot>
          <tr style="border-top:2px solid var(--border);">
            <td colspan="4" style="padding:10px 8px; text-align:right; color:var(--text-dim);">
              <b>Closing balance (verified)</b>
            </td>
            <td style="padding:10px 8px; text-align:right; font-weight:700; color:var(--warning);">
              <?= money($running) ?>
            </td>
            <td></td>
          </tr>
        </tfoot>
      </table>
    </div>
  <?php endif; ?>
</div>

<!-- ============ PENDING ============ -->
<?php if (count($pendingContribs) > 0 || count($pendingExpenses) > 0): ?>
  <div class="card">
    <h2 style="margin-top:0;">Pending (not yet verified)</h2>
    <p style="color:var(--text-dim); font-size:13px; margin-top:0;">
      These items will enter the running balance once verified by the appropriate admin.
    </p>

    <div style="overflow-x:auto;">
      <table style="width:100%; border-collapse:collapse; font-size:14px;">
        <thead>
          <tr style="text-align:left; border-bottom:1px solid var(--border);">
            <th style="padding:8px;">Date</th>
            <th style="padding:8px;">Type</th>
            <th style="padding:8px;">Details</th>
            <th style="padding:8px; text-align:right;">Amount</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($pendingContribs as $c): ?>
            <tr style="border-bottom:1px solid var(--border);">
              <td style="padding:8px; color:var(--text-dim); font-size:12px;">
                <?= e(date('d M Y H:i', strtotime($c['created_at']))) ?>
              </td>
              <td style="padding:8px;">
                <span class="pill" style="color:var(--warning);">Contribution (pending)</span>
              </td>
              <td style="padding:8px;"><?= e($c['member_name']) ?> — <?= e(ucfirst($c['method'])) ?></td>
              <td style="padding:8px; text-align:right; color:var(--warning);">
                <?= money($c['amount']) ?>
              </td>
            </tr>
          <?php endforeach; ?>

          <?php foreach ($pendingExpenses as $e): ?>
            <tr style="border-bottom:1px solid var(--border);">
              <td style="padding:8px; color:var(--text-dim); font-size:12px;">
                <?= e(date('d M Y H:i', strtotime($e['created_at']))) ?>
              </td>
              <td style="padding:8px;">
                <span class="pill" style="color:var(--warning);">Expense (pending)</span>
              </td>
              <td style="padding:8px;"><?= e($e['title']) ?> — <?= e(ucfirst($e['expense_type'])) ?></td>
              <td style="padding:8px; text-align:right; color:var(--warning);">
                <?= money($e['amount']) ?>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
<?php endif; ?>

<!-- ============ FORMULA NOTE ============ -->
<div class="card">
  <h2 style="margin-top:0;">How this report is calculated</h2>
  <?php
  // Detect if any interim running balance went negative
  $runningCheck = 0;
  $wentNegative = false;
  foreach ($timeline as $t) {
      $runningCheck += $t['amount'];
      if ($runningCheck < -0.001) { $wentNegative = true; break; }
  }
?>
<?php if ($wentNegative): ?>
  <div class="card" style="border-color: rgba(245,158,11,.4); background: rgba(245,158,11,.06);">
    <h3 style="margin-top:0; color: var(--warning);">⚠️ Running balance briefly negative</h3>
    <p style="margin:0; color: var(--text); font-size:14px;">
      Some expenses were recorded <b>before</b> the corresponding income (contributions or
      allocations) arrived. The running balance column shows this chronologically.
      The <b>final available balance is accurate</b> — this is a timing artifact of
      when events were entered, not an error in the totals.
    </p>
  </div>
<?php endif; ?>
  <pre style="background:var(--bg); padding:16px; border-radius:8px; color:var(--text-dim);
              font-size:13px; overflow-x:auto; line-height:1.7; margin:0;">
Available = Verified Contributions
          + Allocations from Central Fund
          − Verified Expenses
          − Surplus Transferred to Central Fund

Only <b>verified</b> events affect the running balance.
Pending and rejected events are excluded from calculations.
  </pre>
</div>

<?php require __DIR__ . '/../../includes/footer.php'; ?>