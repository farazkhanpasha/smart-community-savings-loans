<?php
require_once __DIR__ . '/../includes/charts_repo.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/users_repo.php';
require_once __DIR__ . '/../includes/projects_repo.php';
require_once __DIR__ . '/../includes/contributions_repo.php';
require_once __DIR__ . '/../includes/expenses_repo.php';
require_once __DIR__ . '/../includes/allocations_repo.php';
require_once __DIR__ . '/../includes/loans_repo.php';
require_once __DIR__ . '/../includes/complaints_repo.php';
require_once __DIR__ . '/../includes/activity_repo.php';

$user = require_login();
$userId = (int)$user['id'];

// ---------- Data Preparation ----------
$pendingContrib = 0;
$pendingExpense = 0;
$chartLabels = $chartData1 = $chartData2 = $chartData3 = [];
$__loadChartJs = true;

if ($user['role'] === 'super_admin') {
    $userStats       = users_stats();
    $centralPos      = central_fund_position();
    $loanStats       = loans_stats();
    $pendingContrib  = contributions_pending_count(null, $userId);
    $pendingExpense  = expenses_pending_count();
    $complaintCounts = complaints_counts();

    $cData       = monthly_fund_activity(6);
    $chartLabels = array_column($cData, 'month');
    $chartData1  = array_map(fn($r) => round($r['contributions'], 2), $cData);
    $chartData2  = array_map(fn($r) => round($r['expenses'], 2), $cData);
    $chartData3  = array_map(fn($r) => round($r['loans'], 2), $cData);
} elseif ($user['role'] === 'category_admin') {
    $projectIds     = admin_project_ids($userId);
    $pendingContrib = contributions_pending_count($projectIds, $userId);
    $pendingExpense = expenses_pending_count($projectIds);
    $myTotals       = member_contribution_totals($userId);

    $cData       = admin_project_funding_stats($userId);
    $chartLabels = array_column($cData, 'title');
    $chartData1  = array_map(fn($r) => (float)$r['contributions'] + (float)$r['allocations'], $cData);
    $chartData2  = array_map(fn($r) => (float)$r['expenses'], $cData);
} else {
    $myTotals      = member_contribution_totals($userId);
    $myActiveLoans = loans_all([
        'member_id' => $userId,
        'status'    => ['pending', 'guarantor_pending', 'under_review', 'approved', 'disbursed', 'repaying'],
    ]);

    $cData       = member_monthly_activity($userId, 6);
    $chartLabels = array_column($cData, 'month');
    $chartData1  = array_map(fn($r) => round($r['total'], 2), $cData);
}

$pendingGuaranteesCount = 0;
if ($user['role'] !== 'super_admin') {
    $pendingGuaranteesCount = count(loans_as_guarantor($userId, 'pending'));
}

$recentActivity = activity_feed(6);

$roleLabels = [
    'super_admin'    => 'Super Admin',
    'category_admin' => 'Category Admin',
    'member'         => 'Member',
];
$roleDisplay = $roleLabels[$user['role']] ?? ucwords(str_replace('_', ' ', (string)$user['role']));

$pageTitle = 'Dashboard';
require __DIR__ . '/../includes/header.php';
?>

<!-- ============ WELCOME & PRIMARY ACTIONS BAR ============ -->
<div class="dash-hero">
  <div>
    <h1>Hello, <?= e($user['full_name']) ?></h1>
    <p class="dashboard-subtitle">
      Signed in as <span class="dashboard-role-badge"><?= e($roleDisplay) ?></span>
      · Here is your live community finance overview.
    </p>
  </div>

  <div class="dash-hero-actions">
    <?php if ($pendingGuaranteesCount > 0): ?>
      <a href="<?= e(BASE_URL) ?>public/loans/list.php#guarantor-requests" class="guarantor-alert-pill">
        <?= $pendingGuaranteesCount ?> Pending Guarantor Request<?= $pendingGuaranteesCount > 1 ? 's' : '' ?>
      </a>
    <?php endif; ?>

    <?php if ($user['role'] === 'super_admin'): ?>
      <a href="<?= e(BASE_URL) ?>public/allocations/add.php" class="btn btn-primary">Allocate Funds</a>
      <a href="<?= e(BASE_URL) ?>public/loans/manage.php" class="btn btn-ghost">Manage Loans</a>
    <?php elseif ($user['role'] === 'category_admin'): ?>
      <a href="<?= e(BASE_URL) ?>public/expenses/add.php" class="btn btn-primary">Submit Expense</a>
      <a href="<?= e(BASE_URL) ?>public/projects/my.php" class="btn btn-ghost">My Projects</a>
    <?php else: ?>
      <a href="<?= e(BASE_URL) ?>public/contributions/add.php" class="btn btn-primary">Make Contribution</a>
      <a href="<?= e(BASE_URL) ?>public/loans/apply.php" class="btn btn-ghost">Apply for Loan</a>
    <?php endif; ?>
  </div>
</div>

<!-- ============ 4-COLUMN KPI SUMMARY ROW ============ -->
<div class="dash-kpi-grid">
  <?php if ($user['role'] === 'super_admin'): ?>
    <?php $totalPendingActions = $pendingContrib + $pendingExpense + (int)$userStats['pending_users']; ?>
    <a class="stat" href="<?= e(BASE_URL) ?>public/users/list.php">
      <div class="stat-top">
        <div class="label">Total Members</div>
        <span class="stat-icon" aria-hidden="true">M</span>
      </div>
      <div class="value"><?= (int)$userStats['total_members'] ?></div>
      <div class="dash-kpi-sub"><?= (int)$userStats['pending_users'] ?> awaiting approval</div>
    </a>

    <a class="stat stat-success" href="<?= e(BASE_URL) ?>public/funds.php">
      <div class="stat-top">
        <div class="label">Central Fund</div>
        <span class="stat-icon" aria-hidden="true">Rs</span>
      </div>
      <div class="value" style="color:var(--success);"><?= money($centralPos['available']) ?></div>
      <div class="dash-kpi-sub">Available balance</div>
    </a>

    <a class="stat" href="<?= e(BASE_URL) ?>public/loans/manage.php">
      <div class="stat-top">
        <div class="label">Active Loans</div>
        <span class="stat-icon" aria-hidden="true">L</span>
      </div>
      <div class="value"><?= (int)$loanStats['active'] ?></div>
      <div class="dash-kpi-sub">Disbursed &amp; repaying</div>
    </a>

    <a class="stat stat-warning" href="<?= e(BASE_URL) ?>public/contributions/verify.php">
      <div class="stat-top">
        <div class="label">Pending Actions</div>
        <span class="stat-icon" aria-hidden="true">!</span>
      </div>
      <div class="value" style="color:var(--warning);"><?= $totalPendingActions ?></div>
      <div class="dash-kpi-sub">Reviews &amp; approvals needed</div>
    </a>

  <?php elseif ($user['role'] === 'category_admin'): ?>
    <a class="stat" href="<?= e(BASE_URL) ?>public/projects/my.php">
      <div class="stat-top">
        <div class="label">My Projects</div>
        <span class="stat-icon" aria-hidden="true">P</span>
      </div>
      <div class="value"><?= count($projectIds) ?></div>
      <div class="dash-kpi-sub">Assigned to you</div>
    </a>

    <a class="stat stat-warning" href="<?= e(BASE_URL) ?>public/contributions/verify.php">
      <div class="stat-top">
        <div class="label">Pending Contributions</div>
        <span class="stat-icon" aria-hidden="true">C</span>
      </div>
      <div class="value" style="color:var(--warning);"><?= $pendingContrib ?></div>
      <div class="dash-kpi-sub">Awaiting verification</div>
    </a>

    <a class="stat stat-warning" href="<?= e(BASE_URL) ?>public/expenses/list.php">
      <div class="stat-top">
        <div class="label">Pending Expenses</div>
        <span class="stat-icon" aria-hidden="true">E</span>
      </div>
      <div class="value" style="color:var(--warning);"><?= $pendingExpense ?></div>
      <div class="dash-kpi-sub">Submitted for review</div>
    </a>

    <a class="stat stat-success" href="<?= e(BASE_URL) ?>public/contributions/list.php">
      <div class="stat-top">
        <div class="label">My Contributions</div>
        <span class="stat-icon" aria-hidden="true">Rs</span>
      </div>
      <div class="value" style="color:var(--success);"><?= money($myTotals['verified']) ?></div>
      <div class="dash-kpi-sub">Your verified total</div>
    </a>

  <?php else: ?>
    <a class="stat stat-success" href="<?= e(BASE_URL) ?>public/contributions/list.php">
      <div class="stat-top">
        <div class="label">My Contributions</div>
        <span class="stat-icon" aria-hidden="true">Rs</span>
      </div>
      <div class="value" style="color:var(--success);"><?= money($myTotals['verified']) ?></div>
      <div class="dash-kpi-sub">Verified contributions</div>
    </a>

    <a class="stat stat-warning" href="<?= e(BASE_URL) ?>public/contributions/list.php">
      <div class="stat-top">
        <div class="label">Pending Verification</div>
        <span class="stat-icon" aria-hidden="true">P</span>
      </div>
      <div class="value" style="color:var(--warning);"><?= money($myTotals['pending']) ?></div>
      <div class="dash-kpi-sub">Awaiting admin review</div>
    </a>

    <a class="stat" href="<?= e(BASE_URL) ?>public/loans/list.php">
      <div class="stat-top">
        <div class="label">My Active Loans</div>
        <span class="stat-icon" aria-hidden="true">L</span>
      </div>
      <div class="value"><?= count($myActiveLoans) ?></div>
      <div class="dash-kpi-sub">Open or repaying</div>
    </a>

    <a class="stat <?= $pendingGuaranteesCount > 0 ? 'stat-warning' : '' ?>" href="<?= e(BASE_URL) ?>public/loans/list.php#guarantor-requests">
      <div class="stat-top">
        <div class="label">Guarantor Requests</div>
        <span class="stat-icon" aria-hidden="true">G</span>
      </div>
      <div class="value" <?= $pendingGuaranteesCount > 0 ? 'style="color:var(--warning);"' : '' ?>><?= $pendingGuaranteesCount ?></div>
      <div class="dash-kpi-sub">Awaiting your decision</div>
    </a>
  <?php endif; ?>
</div>

<!-- ============ MAIN BENTO ROW (CHART + ACTION CENTER) ============ -->
<div class="dash-bento">
  <!-- Left: Interactive Chart -->
  <div class="card dash-chart-card">
    <div class="dash-card-header">
      <div>
        <?php if ($user['role'] === 'super_admin'): ?>
          <h2 style="margin:0 0 4px;">Community Fund Activity</h2>
          <p style="color:var(--text-dim); font-size:13.5px; margin:0;">Verified contributions, expenses, and loans over the last 6 months.</p>
        <?php elseif ($user['role'] === 'category_admin'): ?>
          <h2 style="margin:0 0 4px;">Project Funding Status</h2>
          <p style="color:var(--text-dim); font-size:13.5px; margin:0;">Contributions and allocations compared against expenses on your projects.</p>
        <?php else: ?>
          <h2 style="margin:0 0 4px;">My Contribution History</h2>
          <p style="color:var(--text-dim); font-size:13.5px; margin:0;">Your verified contributions over the last 6 months.</p>
        <?php endif; ?>
      </div>
      <a class="btn btn-ghost btn-sm" href="<?= e(BASE_URL) ?>public/funds.php">Central Fund →</a>
    </div>
    <div class="chart-wrap"><canvas id="mainChart"></canvas></div>
  </div>

  <!-- Right: Role-Specific Action Center & Summary -->
  <div class="dash-stack">
    <?php if ($user['role'] === 'super_admin'): ?>
      <div class="card">
        <div class="dash-card-header">
          <h3 style="margin:0;">Action Center</h3>
          <?php if ($pendingContrib === 0 && $pendingExpense === 0 && (int)$userStats['pending_users'] === 0 && (int)$complaintCounts['open'] === 0): ?>
            <span class="badge badge-success">All caught up</span>
          <?php else: ?>
            <span class="badge badge-warning">Needs review</span>
          <?php endif; ?>
        </div>

        <div class="action-list">
          <a class="action-row" href="<?= e(BASE_URL) ?>public/contributions/verify.php">
            <span>Contributions to verify</span>
            <span class="badge <?= $pendingContrib > 0 ? 'badge-warning' : 'badge-neutral' ?>"><?= $pendingContrib ?></span>
          </a>
          <a class="action-row" href="<?= e(BASE_URL) ?>public/expenses/verify.php">
            <span>Expenses to verify</span>
            <span class="badge <?= $pendingExpense > 0 ? 'badge-warning' : 'badge-neutral' ?>"><?= $pendingExpense ?></span>
          </a>
          <a class="action-row" href="<?= e(BASE_URL) ?>public/users/list.php">
            <span>Member approvals</span>
            <span class="badge <?= (int)$userStats['pending_users'] > 0 ? 'badge-warning' : 'badge-neutral' ?>"><?= (int)$userStats['pending_users'] ?></span>
          </a>
          <a class="action-row" href="<?= e(BASE_URL) ?>public/complaints/manage.php">
            <span>Open complaints</span>
            <span class="badge <?= (int)$complaintCounts['open'] > 0 ? 'badge-info' : 'badge-neutral' ?>"><?= (int)$complaintCounts['open'] ?></span>
          </a>
        </div>
      </div>

      <div class="card support-card">
        <h3 style="margin:0 0 6px;">Central Fund Snapshot</h3>
        <p style="font-size:13px; color:var(--text-dim); margin:0;">Live verified inflows and outflows across the community.</p>
        <div class="fund-mini-grid">
          <div class="fund-mini-box">
            <div class="fund-mini-label">General In</div>
            <div class="fund-mini-val num" style="color:var(--success);"><?= money($centralPos['total_in']) ?></div>
          </div>
          <div class="fund-mini-box">
            <div class="fund-mini-label">Allocated Out</div>
            <div class="fund-mini-val num" style="color:var(--primary);"><?= money($centralPos['total_out']) ?></div>
          </div>
        </div>
        <a href="<?= e(BASE_URL) ?>public/complaints/manage.php" class="btn btn-primary btn-block">Manage Complaints</a>
      </div>

    <?php elseif ($user['role'] === 'category_admin'): ?>
      <div class="card">
        <div class="dash-card-header">
          <h3 style="margin:0;">Project Admin Hub</h3>
          <span class="badge badge-info"><?= count($projectIds) ?> project<?= count($projectIds) === 1 ? '' : 's' ?></span>
        </div>

        <div class="action-list">
          <a class="action-row" href="<?= e(BASE_URL) ?>public/contributions/verify.php">
            <span>Pending contributions</span>
            <span class="badge <?= $pendingContrib > 0 ? 'badge-warning' : 'badge-neutral' ?>"><?= $pendingContrib ?></span>
          </a>
          <a class="action-row" href="<?= e(BASE_URL) ?>public/expenses/add.php">
            <span>Submit project expense</span>
            <span>→</span>
          </a>
          <a class="action-row" href="<?= e(BASE_URL) ?>public/projects/my.php">
            <span>My Projects</span>
            <span>→</span>
          </a>
          <a class="action-row" href="<?= e(BASE_URL) ?>public/allocations/my.php">
            <span>Project Allocations</span>
            <span>→</span>
          </a>
        </div>
      </div>

      <div class="card support-card">
        <h3 style="margin:0 0 8px;">Help &amp; Support</h3>
        <p style="font-size:13.5px; color:var(--text-dim); margin:0 0 14px;">Need assistance from the Super Admin?</p>
        <a href="<?= e(BASE_URL) ?>public/complaints/new.php" class="btn btn-primary btn-block">Submit Complaint</a>
        <a href="<?= e(BASE_URL) ?>public/complaints/my.php" class="btn btn-ghost btn-block" style="margin-top:8px;">My History</a>
      </div>

    <?php else: ?>
      <div class="card">
        <div class="dash-card-header">
          <h3 style="margin:0;">Quick Actions</h3>
          <span class="badge badge-info">Member</span>
        </div>

        <div class="action-list">
          <a class="action-row" href="<?= e(BASE_URL) ?>public/contributions/add.php">
            <span>Make a contribution</span>
            <span>→</span>
          </a>
          <a class="action-row" href="<?= e(BASE_URL) ?>public/loans/apply.php">
            <span>Apply for a micro-loan</span>
            <span>→</span>
          </a>
          <a class="action-row" href="<?= e(BASE_URL) ?>public/loans/list.php">
            <span>My Loans &amp; Repayments</span>
            <span class="badge badge-neutral"><?= count($myActiveLoans) ?></span>
          </a>
          <a class="action-row" href="<?= e(BASE_URL) ?>public/polls/list.php">
            <span>Vote in community polls</span>
            <span>→</span>
          </a>
        </div>
      </div>

      <div class="card support-card">
        <h3 style="margin:0 0 8px;">Help &amp; Support</h3>
        <p style="font-size:13.5px; color:var(--text-dim); margin:0 0 14px;">Have a question or issue? Reach out to the community admins.</p>
        <a href="<?= e(BASE_URL) ?>public/complaints/new.php" class="btn btn-primary btn-block">Submit Complaint</a>
        <a href="<?= e(BASE_URL) ?>public/complaints/my.php" class="btn btn-ghost btn-block" style="margin-top:8px;">My History</a>
      </div>
    <?php endif; ?>
  </div>
</div>

<!-- ============ RECENT COMMUNITY ACTIVITY ============ -->
<div class="card dash-activity-card">
  <div class="dash-card-header">
    <div>
      <h2 style="margin:0 0 3px;">Recent Community Activity</h2>
      <p style="margin:0; font-size:13.5px; color:var(--text-dim);">Latest verified contributions, expenses, loans, and projects.</p>
    </div>
    <a class="btn btn-ghost btn-sm" href="<?= e(BASE_URL) ?>public/activity.php">View Full Feed →</a>
  </div>

  <?php if (empty($recentActivity)): ?>
    <p style="margin:16px 0 0; color:var(--text-dim); font-size:14px;">No recent activity recorded yet.</p>
  <?php else: ?>
    <div class="activity-mini-grid">
      <?php foreach ($recentActivity as $act): ?>
        <div class="activity-mini-item">
          <span class="activity-dot" style="background: <?= e($act['color'] ?? 'var(--primary)') ?>;" aria-hidden="true"></span>
          <div style="min-width:0; flex:1;">
            <div class="activity-mini-text">
              <?php if (!empty($act['link'])): ?>
                <a href="<?= e($act['link']) ?>" style="color:var(--text); font-weight:500;"><?= e($act['text']) ?></a>
              <?php else: ?>
                <?= e($act['text']) ?>
              <?php endif; ?>
            </div>
            <div class="activity-mini-time"><?= e(date('d M Y · H:i', strtotime((string)$act['when']))) ?></div>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</div>

<script>
window.addEventListener('load', function() {
    const ctx = document.getElementById('mainChart');
    if (!ctx) return;
    if (typeof Chart === 'undefined') {
        console.error('Chart.js not loaded');
        return;
    }

    function readChartTheme() {
        const s = getComputedStyle(document.documentElement);
        return {
            tick: s.getPropertyValue('--chart-tick').trim() || '#94a3b8',
            grid: s.getPropertyValue('--chart-grid').trim() || 'rgba(148,163,184,0.12)',
            tooltipBg: s.getPropertyValue('--chart-tooltip-bg').trim() || '#1e293b',
            tooltipText: s.getPropertyValue('--chart-tooltip-text').trim() || '#f1f5f9',
            tooltipBorder: s.getPropertyValue('--chart-tooltip-border').trim() || '#334155',
        };
    }

    const role = '<?= $user['role'] ?>';
    const labels = <?= json_encode($chartLabels) ?>;
    const data1 = <?= json_encode($chartData1) ?>;
    const data2 = <?= json_encode($chartData2) ?>;
    const data3 = <?= json_encode($chartData3) ?>;

    const datasets = [];
    if (role === 'super_admin') {
        datasets.push({ label: 'Contributions', data: data1, backgroundColor: '#22c55e', borderRadius: 6, maxBarThickness: 36 });
        datasets.push({ label: 'Expenses', data: data2, backgroundColor: '#ef4444', borderRadius: 6, maxBarThickness: 36 });
        datasets.push({ label: 'Loans', data: data3, backgroundColor: '#f59e0b', borderRadius: 6, maxBarThickness: 36 });
    } else if (role === 'category_admin') {
        datasets.push({ label: 'Funding (Contrib + Alloc)', data: data1, backgroundColor: '#38bdf8', borderRadius: 6, maxBarThickness: 40 });
        datasets.push({ label: 'Expenses', data: data2, backgroundColor: '#ef4444', borderRadius: 6, maxBarThickness: 40 });
    } else {
        datasets.push({
            label: 'My Contributions',
            data: data1,
            borderColor: '#22c55e',
            backgroundColor: 'rgba(34, 197, 94, 0.16)',
            borderWidth: 2.5,
            pointRadius: 4,
            pointHoverRadius: 6,
            tension: 0.35,
            fill: true
        });
    }

    const t = readChartTheme();
    const chart = new Chart(ctx, {
        type: role === 'member' ? 'line' : 'bar',
        data: { labels, datasets },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            interaction: { mode: 'index', intersect: false },
            plugins: {
                legend: { position: 'bottom', labels: { color: t.tick, usePointStyle: true, padding: 16 } },
                tooltip: {
                    backgroundColor: t.tooltipBg,
                    titleColor: t.tooltipText,
                    bodyColor: t.tooltipText,
                    borderColor: t.tooltipBorder,
                    borderWidth: 1,
                    padding: 10,
                    callbacks: {
                        label: function(item) {
                            const val = Number(item.parsed.y || 0);
                            return ' ' + item.dataset.label + ': Rs. ' + val.toLocaleString();
                        }
                    }
                }
            },
            scales: {
                x: { ticks: { color: t.tick }, grid: { display: false } },
                y: {
                    beginAtZero: true,
                    ticks: {
                        color: t.tick,
                        callback: function(v) { return 'Rs. ' + Number(v).toLocaleString(); }
                    },
                    grid: { color: t.grid }
                }
            }
        }
    });

    window.addEventListener('themechange', function() {
        const next = readChartTheme();
        chart.options.plugins.legend.labels.color = next.tick;
        chart.options.plugins.tooltip.backgroundColor = next.tooltipBg;
        chart.options.plugins.tooltip.titleColor = next.tooltipText;
        chart.options.plugins.tooltip.bodyColor = next.tooltipText;
        chart.options.plugins.tooltip.borderColor = next.tooltipBorder;
        chart.options.scales.x.ticks.color = next.tick;
        chart.options.scales.y.ticks.color = next.tick;
        chart.options.scales.y.grid.color = next.grid;
        chart.update();
    });
});
</script>

<?php require __DIR__ . '/../includes/footer.php'; ?>
