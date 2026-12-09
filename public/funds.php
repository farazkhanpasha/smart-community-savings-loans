<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/projects_repo.php';
require_once __DIR__ . '/../includes/allocations_repo.php';
require_once __DIR__ . '/../includes/contributions_repo.php';
require_once __DIR__ . '/../includes/loans_repo.php';
require_once __DIR__ . '/../includes/users_repo.php';

$user = require_login();

$pos         = central_fund_position();
$totalMoney = total_community_money();
$outstanding = $pos['total_out_loans'];   // now provided by central_fund_position()
$lendable    = loans_lendable_amount();
$totalRepaid = $pos['total_repaid'];

// Project-level totals
$projects = projects_all();
$projectTotalContrib = 0;
$projectTotalAlloc   = 0;
$projectTotalExpense = 0;
$totalUntransferredSurplus = 0;
foreach ($projects as $p) {
    $fin = project_financials((int)$p['id']);
    $projectTotalContrib += $fin['contributions'];
    $projectTotalAlloc   += $fin['allocations'];
    $projectTotalExpense += $fin['expenses'];
    
    $surplusPos = project_surplus_position((int)$p['id']);
    $totalUntransferredSurplus += $surplusPos['available'];
}

$allVerifiedContribs = contributions_all(['status' => 'verified']);
$adminVerifiedContribs = array_values(array_filter($allVerifiedContribs, static fn(array $c): bool =>
    ($c['member_role'] ?? '') === 'super_admin' || (int)$c['member_id'] === (int)($c['verified_by'] ?? 0)
));

$pageTitle = 'Community Fund';
require __DIR__ . '/../includes/header.php';
?>
<p><a href="<?= e(BASE_URL) ?>public/dashboard.php">← Back to Dashboard</a></p>
<h1>Community Fund Transparency</h1>
<p style="color:var(--text-dim);">
  Live snapshot of community money — where it came from and where it went.
  Only <b>verified</b> transactions are counted.
</p>

<div class="grid" style="margin:20px 0;">
  <div class="stat">
    <div class="label">Total Community Funds (all locations)</div>
    <div class="value" style="color:var(--primary);"><?= money($totalMoney['total_in'] - $totalMoney['total_out']) ?></div>
    <div style="font-size:11px; color:var(--text-dim); margin-top:6px;">
      Total money currently held in Central Fund and all projects.
    </div>
  </div>
  <div class="stat">
    <div class="label">Central Fund (available)</div>
    <div class="value" style="color:var(--success);"><?= money($pos['available']) ?></div>
    <div style="font-size:11px; color:var(--text-dim); margin-top:6px;">
      Free cash ready to be allocated or lent out.
    </div>
  </div>
  <div class="stat">
    <div class="label">Untransferred Project Surplus</div>
    <div class="value" style="color:var(--warning);"><?= money($totalUntransferredSurplus) ?></div>
    <div style="font-size:11px; color:var(--text-dim); margin-top:6px;">
      Extra funds sitting in projects beyond their targets.
    </div>
  </div>
  <div class="stat">
    <div class="label">Total Contributions (general)</div>
    <div class="value"><?= money($pos['total_in']) ?></div>
    <div style="font-size:11px; color:var(--text-dim); margin-top:6px;">
      Verified by Super Admin
    </div>
  </div>
  <div class="stat">
    <div class="label">Loan Repayments Received</div>
    <div class="value" style="color:var(--success);"><?= money($totalRepaid) ?></div>
    <div style="font-size:11px; color:var(--text-dim); margin-top:6px;">
      Returned to Central Fund
    </div>
  </div>
  <div class="stat">
    <div class="label">Allocated to Projects</div>
    <div class="value" style="color:var(--primary);"><?= money($pos['total_out']) ?></div>
    <div style="font-size:11px; color:var(--text-dim); margin-top:6px;">
      Net amount moved from Central Fund to projects.
    </div>
  </div>
  <div class="stat">
    <div class="label">Currently Out as Loans</div>
    <div class="value" style="color:var(--warning);"><?= money($outstanding) ?></div>
    <div style="font-size:11px; color:var(--text-dim); margin-top:6px;">
      Borrowed, awaiting repayment
    </div>
  </div>
  <div class="stat">
    <div class="label">Available to Lend</div>
    <div class="value" style="color:var(--primary);"><?= money($lendable) ?></div>
    <div style="font-size:11px; color:var(--text-dim); margin-top:6px;">
      Same as Central Fund available
    </div>
  </div>
</div>

<div class="card" style="background: rgba(56,189,248,.05); border-left: 4px solid var(--primary); font-size: 14px;">
    <b>Accounting Note:</b> Allocations sent to a project stay in that project's balance until the project is 
    <b>Completed and Settled</b>. If a project ends up with excess funds (from contributions exceeding target 
    or unused allocations), the Super Admin can return the excess to the Central Fund via <b>Project Settlement</b>.
</div>

<div class="card">
  <h2 style="margin-top:0;">Project-level breakdown</h2>
  <div class="grid" style="grid-template-columns: repeat(auto-fit, minmax(140px, 1fr)); gap:12px; margin-bottom:16px;">
    <div>
      <div class="label" style="color:var(--text-dim); font-size:11px;">Direct Contributions to Projects</div>
      <div style="font-size:20px; font-weight:700; color:var(--success);"><?= money($projectTotalContrib) ?></div>
    </div>
    <div>
      <div class="label" style="color:var(--text-dim); font-size:11px;">Allocations</div>
      <div style="font-size:20px; font-weight:700; color:var(--primary);"><?= money($projectTotalAlloc) ?></div>
    </div>
    <div>
      <div class="label" style="color:var(--text-dim); font-size:11px;">Verified Expenses</div>
      <div style="font-size:20px; font-weight:700; color:var(--danger);"><?= money($projectTotalExpense) ?></div>
    </div>
  </div>

  <?php if (empty($projects)): ?>
    <p style="color:var(--text-dim);">No projects yet.</p>
  <?php else: ?>
    <div style="overflow-x:auto;">
      <table style="width:100%; border-collapse:collapse; font-size:14px;">
        <thead>
          <tr style="text-align:left; border-bottom:1px solid var(--border);">
            <th style="padding:8px;">Project</th>
            <th style="padding:8px; text-align:right;">Target</th>
            <th style="padding:8px; text-align:right;">Contributions</th>
            <th style="padding:8px; text-align:right;">Allocations</th>
            <th style="padding:8px; text-align:right;">Expenses</th>
            <th style="padding:8px; text-align:right;">Available</th>
            <th style="padding:8px;">Status</th>
          </tr>
        </thead>
        <tbody>
        <?php foreach ($projects as $p):
          $fin = project_financials((int)$p['id']);
        ?>
          <tr style="border-bottom:1px solid var(--border);">
            <td style="padding:8px;">
              <a href="<?= e(BASE_URL) ?>public/projects/view.php?id=<?= (int)$p['id'] ?>">
                <?= e($p['title']) ?>
              </a>
            </td>
            <td style="padding:8px; text-align:right; color:var(--text-dim);"><?= money($p['target_amount']) ?></td>
            <td style="padding:8px; text-align:right; color:var(--success);"><?= money($fin['contributions']) ?></td>
            <td style="padding:8px; text-align:right; color:var(--primary);"><?= money($fin['allocations']) ?></td>
            <td style="padding:8px; text-align:right; color:var(--danger);"><?= money($fin['expenses']) ?></td>
            <td style="padding:8px; text-align:right; font-weight:600;"><?= money($fin['available']) ?></td>
            <td style="padding:8px;"><span class="pill"><?= e($p['status']) ?></span></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</div>

<div class="card">
  <h2 style="margin-top:0;">Admin Contributions &amp; Public Proofs</h2>
  <p style="color:var(--text-dim); font-size:13px; margin-top:0;">
    Verified Super Admin and self-verified admin contributions with publicly viewable payment proofs for full community transparency.
  </p>
  <?php if (empty($adminVerifiedContribs)): ?>
    <p style="color:var(--text-dim);">No verified Super Admin contributions yet.</p>
  <?php else: ?>
    <div style="overflow-x:auto;">
      <table style="width:100%; border-collapse:collapse; font-size:14px;">
        <thead>
          <tr style="text-align:left; border-bottom:1px solid var(--border);">
            <th style="padding:8px;">Date</th>
            <th style="padding:8px;">Admin</th>
            <th style="padding:8px;">To</th>
            <th style="padding:8px; text-align:right;">Amount</th>
            <th style="padding:8px;">Method</th>
            <th style="padding:8px;">Verified by</th>
            <th style="padding:8px;">Receipt</th>
          </tr>
        </thead>
        <tbody>
        <?php foreach ($adminVerifiedContribs as $ac): ?>
          <tr style="border-bottom:1px solid var(--border);">
            <td style="padding:8px; color:var(--text-dim); font-size:12px;">
              <?= e(date('d M Y', strtotime($ac['created_at']))) ?>
            </td>
            <td style="padding:8px;"><?= e($ac['member_name']) ?></td>
            <td style="padding:8px;">
              <?php if ($ac['project_id']): ?>
                <a href="<?= e(BASE_URL) ?>public/projects/view.php?id=<?= (int)$ac['project_id'] ?>">
                  <?= e($ac['project_title']) ?>
                </a>
              <?php else: ?>
                <span class="pill">General Fund</span>
              <?php endif; ?>
            </td>
            <td style="padding:8px; text-align:right; font-weight:600; color:var(--success);"><?= money($ac['amount']) ?></td>
            <td style="padding:8px;">
              <?= e(ucfirst($ac['method'])) ?>
              <?php if ($ac['reference_no']): ?>
                <div style="font-size:11px; color:var(--text-dim);"><?= e($ac['reference_no']) ?></div>
              <?php endif; ?>
            </td>
            <td style="padding:8px; color:var(--text-dim); font-size:12px;">
              <?= e($ac['verifier_name'] ?? '—') ?>
              <?php if ((int)$ac['member_id'] === (int)($ac['verified_by'] ?? 0)): ?>
                <span class="pill" style="font-size:10px; color:var(--warning);">Self-verified</span>
              <?php endif; ?>
            </td>
            <td style="padding:8px;">
              <a class="btn btn-ghost" style="padding:4px 10px; font-size:12px;"
                 href="<?= e(BASE_URL . 'public/file.php?path=' . rawurlencode($ac['proof_image'])) ?>" target="_blank">
                View Receipt
              </a>
            </td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</div>

<!-- ================= MONEY FLOW DIAGRAM ================= -->
<div class="card">
  <h2 style="margin-top:0;">How the money flows</h2>
  <p style="color:var(--text-dim); font-size:13px; margin-top:0;">
    Every rupee enters the system through a verified contribution. From there it either
    funds a project directly or sits in the Central Fund, ready to be allocated or lent out.
    Loan repayments return to the Central Fund and become available again.
  </p>

  <div class="mf-diagram">

    <!-- 1. Members -->
    <div class="mf-node mf-members">
      <div class="mf-icon">👥</div>
      <div class="mf-title">Community Members</div>
      <div class="mf-sub"><?= count(users_active_members()) ?> active</div>
    </div>

    <!-- Fork connector -->
    <div class="mf-fork"></div>

    <!-- 2. Two contribution branches -->
    <div class="mf-branches">

      <!-- LEFT branch: Project contributions -->
      <div class="mf-col">
        <div class="mf-badge mf-badge-green">Contribution (project)</div>
        <div class="mf-arrow-down"></div>
        <div class="mf-node mf-node-project">
          <div class="mf-icon">🏗</div>
          <div class="mf-title">Specific Project</div>
          <div class="mf-sub">Direct funding</div>
        </div>

        <div class="mf-arrow-down"></div>

        <!-- Bottom outflow from the project -->
        <div class="mf-badge mf-badge-red">Expense</div>
        <div class="mf-arrow-down"></div>
        <div class="mf-node mf-node-expense">
          <div class="mf-icon">🧾</div>
          <div class="mf-title">Project Expenses</div>
          <div class="mf-sub"><?= money($projectTotalExpense) ?> spent</div>
        </div>
      </div>

      <!-- RIGHT branch: General contributions → Central Fund -->
      <div class="mf-col">
        <div class="mf-badge mf-badge-green">Contribution (general)</div>
        <div class="mf-arrow-down"></div>
                <div class="mf-node mf-central-node">
          <div class="mf-icon">🏦</div>
          <div class="mf-title">Central Fund</div>
          <div class="mf-sub">
            <?= money($pos['available']) ?> available
            <?php if ($pos['total_surplus'] > 0): ?>
              <br><span style="font-size:11px; color:var(--warning);">
                incl. <?= money($pos['total_surplus']) ?> project surplus
              </span>
            <?php endif; ?>
          </div>
        </div>

        <!-- Fork: Central Fund splits into two outflow paths -->
        <div class="mf-fork-small"></div>

        <div class="mf-branches-nested">
          <div class="mf-col-narrow">
            <div class="mf-badge mf-badge-blue">Allocation</div>
            <div class="mf-arrow-down"></div>
            <div class="mf-node mf-node-small">
              <div class="mf-icon">📤</div>
              <div class="mf-title">To Projects</div>
              <div class="mf-sub"><?= money($pos['total_out']) ?></div>
            </div>
          </div>

          <div class="mf-col-narrow">
            <div class="mf-badge mf-badge-orange">Loan Disbursement</div>
            <div class="mf-arrow-down"></div>
            <div class="mf-node mf-node-small">
              <div class="mf-icon">💳</div>
              <div class="mf-title">To Borrowers</div>
              <div class="mf-sub"><?= money($outstanding) ?></div>
            </div>
          </div>
        </div>

        <!-- Return arrow (repayments) -->
        <div class="mf-return">
          <div class="mf-arrow-up"></div>
          <div class="mf-badge mf-badge-green">Repayment (verified)</div>
          <div class="mf-return-note">
            <?= money($totalRepaid) ?> returned to Central Fund
          </div>
        </div>
      </div>

    </div>

    <!-- Legend -->
    <div class="mf-legend">
      <div><span class="mf-dot" style="background:#22c55e;"></span> Contribution</div>
      <div><span class="mf-dot" style="background:#38bdf8;"></span> Allocation</div>
      <div><span class="mf-dot" style="background:#f59e0b;"></span> Loan / Repayment</div>
      <div><span class="mf-dot" style="background:#ef4444;"></span> Expense</div>
    </div>

  </div>

  <p style="color:var(--text-dim); font-size:12px; margin-top:16px; margin-bottom:0;">
    All balances are computed from <b>verified</b> transactions only.
    Unverified contributions, allocations pending approval, and rejected expenses do not affect these numbers.
  </p>
</div>

<style>
/* ============ Money Flow Diagram ============ */
.mf-diagram {
  background: linear-gradient(180deg, rgba(56,189,248,.04), transparent 70%);
  border-radius: 12px;
  padding: 28px 16px 20px;
  margin: 16px 0;
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 0;
}

/* Nodes */
.mf-node {
  background: var(--bg-elev);
  border: 1px solid var(--border);
  border-radius: 10px;
  padding: 14px 22px;
  text-align: center;
  min-width: 200px;
  box-shadow: var(--shadow-sm);
  transition: transform .15s, border-color .15s;
}
.mf-node:hover { transform: translateY(-2px); border-color: var(--primary); }

.mf-node.mf-members       { border-left: 4px solid #a855f7; }
.mf-node.mf-node-project  { border-left: 4px solid var(--primary); }
.mf-node.mf-node-central  { border-left: 4px solid var(--success); }
.mf-node.mf-node-expense  { border-left: 4px solid var(--danger); }
.mf-node.mf-node-small    { min-width: 150px; padding: 12px 16px; }

.mf-icon { font-size: 26px; line-height: 1; margin-bottom: 4px; }
.mf-title { font-weight: 700; font-size: 14px; color: var(--text); }
.mf-sub   { font-size: 12px; color: var(--text-dim); margin-top: 4px; }

/* Badges */
.mf-badge {
  display: inline-block;
  padding: 3px 10px;
  border-radius: 999px;
  font-size: 10px;
  font-weight: 700;
  text-transform: uppercase;
  letter-spacing: .05em;
  white-space: nowrap;
}
.mf-badge-green  { background: var(--success-soft); color: var(--success-text); }
.mf-badge-blue   { background: var(--info-soft);    color: var(--info-text); }
.mf-badge-orange { background: var(--warning-soft); color: var(--warning-text); }
.mf-badge-red    { background: var(--danger-soft);  color: var(--danger-text); }

/* Fork connector beneath Members node */
.mf-fork {
  width: 60%;
  max-width: 520px;
  height: 24px;
  position: relative;
  margin: 0 auto;
}
.mf-fork::before {
  /* horizontal bar */
  content: "";
  position: absolute;
  top: 0; left: 0; right: 0;
  height: 2px;
  background: var(--border);
}
.mf-fork::after {
  /* vertical down the middle — from members into the fork bar */
  content: "";
  position: absolute;
  top: 0; left: 50%;
  width: 2px; height: 24px;
  background: var(--border);
  transform: translateX(-1px);
}

/* Branches container (two columns) */
.mf-branches {
  display: flex;
  justify-content: center;
  align-items: flex-start;
  gap: 60px;
  flex-wrap: wrap;
  width: 100%;
  position: relative;
  padding-top: 8px;
}

/* Column layout inside a branch */
.mf-col {
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 6px;
  flex: 1;
  max-width: 320px;
  min-width: 220px;
}

/* Two side-by-side sub-columns under Central Fund */
.mf-branches-nested {
  display: flex;
  gap: 20px;
  justify-content: center;
  flex-wrap: wrap;
  margin-top: 4px;
}
.mf-col-narrow {
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 6px;
}

/* Small fork below Central Fund splitting into two */
.mf-fork-small {
  width: 80%;
  height: 20px;
  position: relative;
  margin: 4px auto 0;
}
.mf-fork-small::before {
  content: "";
  position: absolute;
  top: 0; left: 0; right: 0;
  height: 2px;
  background: var(--border);
}
.mf-fork-small::after {
  content: "";
  position: absolute;
  top: 0; left: 50%;
  width: 2px; height: 20px;
  background: var(--border);
  transform: translateX(-1px);
}

/* Arrows */
.mf-arrow-down {
  width: 2px;
  height: 26px;
  background: linear-gradient(180deg, var(--border), var(--primary));
  position: relative;
  margin: 2px 0;
}
.mf-arrow-down::after {
  content: "";
  position: absolute;
  bottom: -5px; left: -4px;
  width: 0; height: 0;
  border-left: 5px solid transparent;
  border-right: 5px solid transparent;
  border-top: 8px solid var(--primary);
}

.mf-arrow-up {
  width: 0; height: 0;
  border-left: 6px solid transparent;
  border-right: 6px solid transparent;
  border-bottom: 10px solid var(--success);
  margin: 6px auto 0;
}

/* Return block (repayment) */
.mf-return {
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 4px;
  margin-top: 16px;
  padding: 12px 20px;
  border: 1px dashed var(--border);
  border-radius: 10px;
  background: rgba(34,197,94,.04);
  text-align: center;
}
.mf-return-note { color: var(--text-dim); font-size: 12px; }

/* Legend */
.mf-legend {
  display: flex;
  justify-content: center;
  flex-wrap: wrap;
  gap: 20px;
  margin-top: 28px;
  padding-top: 16px;
  border-top: 1px solid var(--border);
  font-size: 12px;
  color: var(--text-dim);
  width: 100%;
}
.mf-dot {
  display: inline-block;
  width: 10px; height: 10px;
  border-radius: 50%;
  margin-right: 6px;
  vertical-align: middle;
}

/* Responsive */
@media (max-width: 720px) {
  .mf-branches { gap: 30px; }
  .mf-col { max-width: 100%; }
  .mf-branches-nested { gap: 12px; }
}

/* Print-friendly */
@media print {
  .mf-diagram { background: none !important; }
  .mf-node    { box-shadow: none !important; border: 1px solid #ccc !important; }
  .mf-arrow-down { background: #999 !important; }
  .mf-arrow-down::after { border-top-color: #999 !important; }
  .mf-arrow-up { border-bottom-color: #999 !important; }
  .mf-fork::before, .mf-fork::after,
  .mf-fork-small::before, .mf-fork-small::after { background: #999 !important; }
}
</style>

<?php require __DIR__ . '/../includes/footer.php'; ?>