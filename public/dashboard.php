<?php
require_once __DIR__ . '/../includes/charts_repo.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/users_repo.php';
require_once __DIR__ . '/../includes/projects_repo.php';
require_once __DIR__ . '/../includes/contributions_repo.php';
require_once __DIR__ . '/../includes/expenses_repo.php';
require_once __DIR__ . '/../includes/allocations_repo.php';
require_once __DIR__ . '/../includes/loans_repo.php';

$user = require_login();

// ---------- Super Admin stats ----------
$userStats   = ($user['role'] === 'super_admin') ? users_stats() : null;
$centralPos  = ($user['role'] === 'super_admin') ? central_fund_position() : null;
$loanStats   = ($user['role'] === 'super_admin') ? loans_stats() : null;

// ---------- Pending approvals ----------
$pendingContrib = 0;
$pendingExpense = 0;
if ($user['role'] === 'super_admin') {
    $pendingContrib = contributions_pending_count();
    $pendingExpense = expenses_pending_count();
} elseif ($user['role'] === 'category_admin') {
    $ids = admin_project_ids((int)$user['id']);
    $pendingContrib = contributions_pending_count($ids);
    $pendingExpense = expenses_pending_count($ids);
}

// ---------- Member stats ----------
$myTotals      = null;
$myActiveLoans = [];
if ($user['role'] === 'member') {
    $myTotals = member_contribution_totals((int)$user['id']);
    $myActiveLoans = loans_all([
        'member_id' => (int)$user['id'],
        'status'    => ['pending','guarantor_pending','under_review','approved','disbursed','repaying'],
    ]);
}

// ---------- Chart data (Super Admin only) ----------
$chartLabels = $chartContrib = $chartExpenses = $chartLoans = [];
if ($user['role'] === 'super_admin') {
    $__loadChartJs = true;
    $chartData     = monthly_fund_activity(6);
    $chartLabels   = array_column($chartData, 'month');
    $chartContrib  = array_map(fn($r) => round($r['contributions'], 2), $chartData);
    $chartExpenses = array_map(fn($r) => round($r['expenses'], 2), $chartData);
    $chartLoans    = array_map(fn($r) => round($r['loans'], 2), $chartData);
}

$pageTitle = 'Dashboard';
require __DIR__ . '/../includes/header.php';
?>
<h1>Hello, <?= e($user['full_name']) ?> 👋</h1>
<p style="color:var(--text-dim);">You are signed in as <b><?= e($user['role']) ?></b>.</p>

<!-- ================= STATS ================= -->
<div class="grid" style="margin-top:24px;">
  <?php if ($user['role'] === 'member'): ?>
    <div class="stat">
      <div class="label">My Contributions (verified)</div>
      <div class="value" style="color:var(--success);"><?= money($myTotals['verified']) ?></div>
    </div>
    <div class="stat">
      <div class="label">Pending Verification</div>
      <div class="value" style="color:var(--warning);"><?= money($myTotals['pending']) ?></div>
    </div>
    <div class="stat">
      <div class="label">My Active Loans</div>
      <div class="value"><?= count($myActiveLoans) ?></div>
    </div>
      <a class="card" href="<?= e(BASE_URL) ?>public/complaints/new.php" style="text-decoration:none; color:inherit;">
    <h3 style="margin-top:0;">💬 Submit a Complaint</h3>
    <p style="color:var(--text-dim); margin:0;">Ask a question or report an issue to the admin.</p>
  </a>
  <a class="card" href="<?= e(BASE_URL) ?>public/complaints/my.php" style="text-decoration:none; color:inherit;">
    <h3 style="margin-top:0;">📨 My Complaints</h3>
    <p style="color:var(--text-dim); margin:0;">Track your submitted complaints and replies.</p>
  </a>

  <?php elseif ($user['role'] === 'category_admin'): ?>
    <div class="stat">
      <div class="label">Pending Contributions</div>
      <div class="value" style="color:var(--warning);"><?= $pendingContrib ?></div>
    </div>
    <div class="stat">
      <div class="label">Pending Expenses</div>
      <div class="value" style="color:var(--warning);"><?= $pendingExpense ?></div>
    </div>
    <div class="stat">
      <div class="label">Assigned Projects</div>
      <div class="value"><?= count(admin_project_ids((int)$user['id'])) ?></div>
    </div>
      <a class="card" href="<?= e(BASE_URL) ?>public/complaints/new.php" style="text-decoration:none; color:inherit;">
    <h3 style="margin-top:0;">💬 Submit a Complaint</h3>
    <p style="color:var(--text-dim); margin:0;">Ask a question or report an issue to the admin.</p>
  </a>
  <a class="card" href="<?= e(BASE_URL) ?>public/complaints/my.php" style="text-decoration:none; color:inherit;">
    <h3 style="margin-top:0;">📨 My Complaints</h3>
    <p style="color:var(--text-dim); margin:0;">Track your submitted complaints and replies.</p>
  </a>

  <?php else: /* super_admin */ ?>
    <div class="stat"><div class="label">Total Members</div>
      <div class="value"><?= $userStats['total_members'] ?></div></div>
    <div class="stat"><div class="label">Pending Users</div>
      <div class="value" style="color:var(--warning);"><?= $userStats['pending_users'] ?></div></div>
    <div class="stat"><div class="label">Central Fund</div>
      <div class="value" style="color:var(--success);"><?= money($centralPos['available']) ?></div>
      <div style="font-size:11px; color:var(--text-dim); margin-top:4px;">Available to allocate</div></div>
    <div class="stat"><div class="label">Available to Lend</div>
      <div class="value" style="color:var(--primary);"><?= money(loans_lendable_amount()) ?></div>
      <div style="font-size:11px; color:var(--text-dim); margin-top:4px;">After outstanding loans</div></div>
    <div class="stat"><div class="label">Loans Under Review</div>
      <div class="value" style="color:var(--warning);"><?= $loanStats['pending_review'] ?></div></div>
    <div class="stat"><div class="label">Active Loans</div>
      <div class="value"><?= $loanStats['active'] ?></div></div>
    <div class="stat"><div class="label">Pending Contributions + Expenses</div>
      <div class="value" style="color:var(--warning);"><?= $pendingContrib + $pendingExpense ?></div></div>
        <?php
    require_once __DIR__ . '/../includes/complaints_repo.php';
    $complaintCounts = complaints_counts();
  ?>
  <a class="card" href="<?= e(BASE_URL) ?>public/complaints/manage.php" style="text-decoration:none; color:inherit;
    <?= $complaintCounts['open'] > 0 ? 'border-color: var(--warning);' : '' ?>">
    <h3 style="margin-top:0;">💬 Complaints</h3>
    <p style="color:var(--text-dim); margin:0;">
      <?= $complaintCounts['open'] ?> open · <?= $complaintCounts['answered'] ?> answered
    </p>
  </a>
  <?php endif; ?>
</div>

<!-- ================= FUND ACTIVITY CHART (Super Admin only) ================= -->
<?php if ($user['role'] === 'super_admin'): ?>
  <div class="card" style="margin-top:24px;">
    <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:10px;">
      <div>
        <h2 style="margin:0;">Fund Activity — Last 6 Months</h2>
        <p style="color:var(--text-dim); font-size:13px; margin:4px 0 0;">
          Verified contributions, expenses, and loan disbursements per month.
        </p>
      </div>
    </div>

    <div style="position:relative; height:340px; margin-top:16px;">
      <canvas id="fundActivityChart"></canvas>
    </div>

    <div style="display:flex; justify-content:center; gap:24px; flex-wrap:wrap; margin-top:16px; font-size:13px;">
      <div><span style="display:inline-block; width:12px; height:12px; background:#22c55e; border-radius:2px; margin-right:6px; vertical-align:middle;"></span> Contributions</div>
      <div><span style="display:inline-block; width:12px; height:12px; background:#ef4444; border-radius:2px; margin-right:6px; vertical-align:middle;"></span> Expenses</div>
      <div><span style="display:inline-block; width:12px; height:12px; background:#f59e0b; border-radius:2px; margin-right:6px; vertical-align:middle;"></span> Loans Disbursed</div>
    </div>
  </div>
<?php endif; ?>

<!-- ================= QUICK ACTIONS ================= -->
<div class="grid" style="margin-top:16px;">

  <a class="card" href="<?= e(BASE_URL) ?>public/projects/list.php" style="text-decoration:none; color:inherit;">
    <h3 style="margin-top:0;">📁 Browse Projects</h3>
    <p style="color:var(--text-dim); margin:0;">View all community projects and progress.</p>
  </a>

  <a class="card" href="<?= e(BASE_URL) ?>public/gallery/list.php" style="text-decoration:none; color:inherit;">
    <h3 style="margin-top:0;">🖼 Media Gallery</h3>
    <p style="color:var(--text-dim); margin:0;">See project progress in pictures and videos.</p>
  </a>

  <a class="card" href="<?= e(BASE_URL) ?>public/activity.php" style="text-decoration:none; color:inherit;">
    <h3 style="margin-top:0;">📰 Activity Feed</h3>
    <p style="color:var(--text-dim); margin:0;">Recent community happenings in one timeline.</p>
  </a>

  <a class="card" href="<?= e(BASE_URL) ?>public/funds.php" style="text-decoration:none; color:inherit;">
    <h3 style="margin-top:0;">💰 Community Fund</h3>
    <p style="color:var(--text-dim); margin:0;">Full transparency — see where the money is.</p>
  </a>

  <a class="card" href="<?= e(BASE_URL) ?>public/polls/list.php" style="text-decoration:none; color:inherit;">
    <h3 style="margin-top:0;">🗳 Community Polls</h3>
    <p style="color:var(--text-dim); margin:0;">Vote on community decisions.</p>
  </a>

  <a class="card" href="<?= e(BASE_URL) ?>public/announcements/list.php" style="text-decoration:none; color:inherit;">
    <h3 style="margin-top:0;">📣 Announcements</h3>
    <p style="color:var(--text-dim); margin:0;">News and updates from the community.</p>
  </a>

  <a class="card" href="<?= e(BASE_URL) ?>public/profile.php" style="text-decoration:none; color:inherit;">
    <h3 style="margin-top:0;">👤 My Profile</h3>
    <p style="color:var(--text-dim); margin:0;">View or edit your info and change your password.</p>
  </a>

  <?php if ($user['role'] === 'member'): ?>
    <a class="card" href="<?= e(BASE_URL) ?>public/contributions/add.php" style="text-decoration:none; color:inherit;">
      <h3 style="margin-top:0;">💰 Make a Contribution</h3>
      <p style="color:var(--text-dim); margin:0;">Contribute to a project or the general fund.</p>
    </a>
    <a class="card" href="<?= e(BASE_URL) ?>public/contributions/list.php" style="text-decoration:none; color:inherit;">
      <h3 style="margin-top:0;">📜 My Contributions</h3>
      <p style="color:var(--text-dim); margin:0;">See your contribution history.</p>
    </a>
    <a class="card" href="<?= e(BASE_URL) ?>public/loans/apply.php" style="text-decoration:none; color:inherit;">
      <h3 style="margin-top:0;">💵 Apply for Loan</h3>
      <p style="color:var(--text-dim); margin:0;">Submit a new loan application with guarantors.</p>
    </a>
    <a class="card" href="<?= e(BASE_URL) ?>public/loans/list.php" style="text-decoration:none; color:inherit;">
      <h3 style="margin-top:0;">📋 My Loans</h3>
      <p style="color:var(--text-dim); margin:0;">Track your loans and guarantor requests.</p>
    </a>
  <?php endif; ?>

  <?php if (in_array($user['role'], ['category_admin','super_admin'], true)): ?>
    <?php
      $myGuarantees = loans_as_guarantor((int)$user['id'], 'pending');
      $pendingGuaranteesCount = count($myGuarantees);
    ?>
    <?php if ($pendingGuaranteesCount > 0): ?>
      <a class="card" href="<?= e(BASE_URL) ?>public/loans/list.php#guarantor-requests"
         style="text-decoration:none; color:inherit; border-color: var(--warning);">
        <h3 style="margin-top:0;">⚠️ Guarantor Requests</h3>
        <p style="color:var(--warning); margin:0;">
          <?= $pendingGuaranteesCount ?> pending — click to respond.
        </p>
      </a>
    <?php endif; ?>
  <?php endif; ?>

  <?php if ($user['role'] === 'category_admin'): ?>
    <a class="card" href="<?= e(BASE_URL) ?>public/projects/my.php" style="text-decoration:none; color:inherit;">
      <h3 style="margin-top:0;">📁 My Projects</h3>
      <p style="color:var(--text-dim); margin:0;">Consolidated view of your assigned projects.</p>
    </a>
    <a class="card" href="<?= e(BASE_URL) ?>public/allocations/my.php" style="text-decoration:none; color:inherit;">
      <h3 style="margin-top:0;">💸 Allocations Received</h3>
      <p style="color:var(--text-dim); margin:0;">Money the Super Admin has allocated to your projects.</p>
    </a>
    <a class="card" href="<?= e(BASE_URL) ?>public/contributions/verify.php" style="text-decoration:none; color:inherit;">
      <h3 style="margin-top:0;">✔️ Verify Contributions</h3>
      <p style="color:var(--text-dim); margin:0;"><?= $pendingContrib ?> pending for your projects.</p>
    </a>
    <a class="card" href="<?= e(BASE_URL) ?>public/contributions/history.php" style="text-decoration:none; color:inherit;">
      <h3 style="margin-top:0;">📚 Contribution History</h3>
      <p style="color:var(--text-dim); margin:0;">Verified, pending, and rejected contributions.</p>
    </a>
    <a class="card" href="<?= e(BASE_URL) ?>public/expenses/add.php" style="text-decoration:none; color:inherit;">
      <h3 style="margin-top:0;">🧾 Submit Expense</h3>
      <p style="color:var(--text-dim); margin:0;">Record a project expense with proof.</p>
    </a>
    <a class="card" href="<?= e(BASE_URL) ?>public/expenses/list.php" style="text-decoration:none; color:inherit;">
      <h3 style="margin-top:0;">📋 My Expenses</h3>
      <p style="color:var(--text-dim); margin:0;">Track submitted expenses.</p>
    </a>
      <a class="card" href="<?= e(BASE_URL) ?>public/loans/apply.php" style="text-decoration:none; color:inherit;">
    <h3 style="margin-top:0;">💵 Apply for Loan</h3>
    <p style="color:var(--text-dim); margin:0;">Submit a new loan application with guarantors.</p>
  </a>
  <a class="card" href="<?= e(BASE_URL) ?>public/loans/list.php" style="text-decoration:none; color:inherit;">
    <h3 style="margin-top:0;">📋 My Loans & Guarantor Requests</h3>
    <p style="color:var(--text-dim); margin:0;">Track your loans and any guarantor requests assigned to you.</p>
  </a>
  <?php endif; ?>

  <?php if ($user['role'] === 'super_admin'): ?>
    <a class="card" href="<?= e(BASE_URL) ?>public/users/list.php" style="text-decoration:none; color:inherit;">
      <h3 style="margin-top:0;">👥 Manage Users</h3>
      <p style="color:var(--text-dim); margin:0;">Approve, reject, promote, or suspend users.</p>
    </a>
    <a class="card" href="<?= e(BASE_URL) ?>public/projects/manage.php" style="text-decoration:none; color:inherit;">
      <h3 style="margin-top:0;">🏗 Manage Projects</h3>
      <p style="color:var(--text-dim); margin:0;">Create projects and assign Category Admins.</p>
    </a>
    <a class="card" href="<?= e(BASE_URL) ?>public/loans/manage.php" style="text-decoration:none; color:inherit;">
      <h3 style="margin-top:0;">💳 Manage Loans</h3>
      <p style="color:var(--text-dim); margin:0;">
        <?= $loanStats['pending_review'] ?> under review ·
        <?= $loanStats['active'] ?> active
      </p>
    </a>
    <a class="card" href="<?= e(BASE_URL) ?>public/loans/verify_repayments.php" style="text-decoration:none; color:inherit;">
      <h3 style="margin-top:0;">✔️ Verify Repayments</h3>
      <p style="color:var(--text-dim); margin:0;">Confirm member repayment receipts.</p>
    </a>
    <a class="card" href="<?= e(BASE_URL) ?>public/contributions/verify.php" style="text-decoration:none; color:inherit;">
      <h3 style="margin-top:0;">✔️ Verify Contributions</h3>
      <p style="color:var(--text-dim); margin:0;"><?= $pendingContrib ?> pending general-fund contributions.</p>
    </a>
    <a class="card" href="<?= e(BASE_URL) ?>public/contributions/manage.php" style="text-decoration:none; color:inherit;">
      <h3 style="margin-top:0;">📚 All Contributions</h3>
      <p style="color:var(--text-dim); margin:0;">Complete ledger of general + project contributions.</p>
    </a>
    <a class="card" href="<?= e(BASE_URL) ?>public/expenses/verify.php" style="text-decoration:none; color:inherit;">
      <h3 style="margin-top:0;">🧾 Verify Expenses</h3>
      <p style="color:var(--text-dim); margin:0;"><?= $pendingExpense ?> pending.</p>
    </a>
    <a class="card" href="<?= e(BASE_URL) ?>public/expenses/manage.php" style="text-decoration:none; color:inherit;">
      <h3 style="margin-top:0;">📚 All Expenses</h3>
      <p style="color:var(--text-dim); margin:0;">Complete verified + pending + rejected ledger.</p>
    </a>
    <a class="card" href="<?= e(BASE_URL) ?>public/allocations/add.php" style="text-decoration:none; color:inherit;">
      <h3 style="margin-top:0;">💸 Allocate Funds</h3>
      <p style="color:var(--text-dim); margin:0;">Move money from Central Fund to a project.</p>
    </a>
    <a class="card" href="<?= e(BASE_URL) ?>public/audit/list.php" style="text-decoration:none; color:inherit;">
      <h3 style="margin-top:0;">🛡 Audit Log</h3>
      <p style="color:var(--text-dim); margin:0;">Complete system action history.</p>
    </a>
  <?php endif; ?>

</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>

<?php if ($user['role'] === 'super_admin'): ?>
<script>
  (function () {
    const ctx = document.getElementById('fundActivityChart');
    if (!ctx) return;

    const gridColor = 'rgba(148,163,184,0.15)';
    const tickColor = '#94a3b8';

    new Chart(ctx, {
      type: 'bar',
      data: {
        labels: <?= json_encode($chartLabels) ?>,
        datasets: [
          { label: 'Contributions', data: <?= json_encode($chartContrib) ?>,
            backgroundColor: '#22c55e', borderRadius: 4, maxBarThickness: 42 },
          { label: 'Expenses', data: <?= json_encode($chartExpenses) ?>,
            backgroundColor: '#ef4444', borderRadius: 4, maxBarThickness: 42 },
          { label: 'Loans Disbursed', data: <?= json_encode($chartLoans) ?>,
            backgroundColor: '#f59e0b', borderRadius: 4, maxBarThickness: 42 },
        ],
      },
      options: {
        responsive: true,
        maintainAspectRatio: false,
        animation: { duration: 600 },
        plugins: {
          legend: { display: false },
          tooltip: {
            backgroundColor: '#1e293b',
            titleColor: '#e2e8f0',
            bodyColor: '#e2e8f0',
            borderColor: '#334155',
            borderWidth: 1,
            padding: 10,
            callbacks: {
              label: function (context) {
                return context.dataset.label + ': Rs. ' +
                       Number(context.parsed.y).toLocaleString(undefined, { minimumFractionDigits: 2 });
              }
            }
          }
        },
        scales: {
          x: {
            grid:   { display: false },
            ticks:  { color: tickColor, font: { size: 12 } },
            border: { color: gridColor },
          },
          y: {
            beginAtZero: true,
            grid:   { color: gridColor },
            ticks:  {
              color: tickColor,
              font:   { size: 12 },
              callback: function (v) {
                if (v >= 1000) return 'Rs. ' + (v / 1000) + 'k';
                return 'Rs. ' + v;
              }
            },
            border: { color: gridColor },
          }
        }
      }
    });
  })();
</script>
<?php endif; ?>