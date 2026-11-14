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

$user = require_login();
$userId = (int)$user['id'];

// ---------- Data Preparation ----------
$pendingContrib = 0;
$pendingExpense = 0;
$chartLabels = $chartData1 = $chartData2 = $chartData3 = [];
$__loadChartJs = true;

if ($user['role'] === 'super_admin') {
    $userStats = users_stats();
    $centralPos = central_fund_position();
    $loanStats = loans_stats();
    $pendingContrib = contributions_pending_count(null, $userId);
    $pendingExpense = expenses_pending_count();
    $complaintCounts = complaints_counts();
    
    // Global Chart
    $cData = monthly_fund_activity(6);
    $chartLabels = array_column($cData, 'month');
    $chartData1  = array_map(fn($r) => round($r['contributions'], 2), $cData);
    $chartData2  = array_map(fn($r) => round($r['expenses'], 2), $cData);
    $chartData3  = array_map(fn($r) => round($r['loans'], 2), $cData);
} elseif ($user['role'] === 'category_admin') {
    $projectIds = admin_project_ids($userId);
    $pendingContrib = contributions_pending_count($projectIds, $userId);
    $pendingExpense = expenses_pending_count($projectIds);
    
    // Project Stats Chart
    $cData = admin_project_funding_stats($userId);
    $chartLabels = array_column($cData, 'title');
    $chartData1  = array_map(fn($r) => (float)$r['contributions'] + (float)$r['allocations'], $cData);
    $chartData2  = array_map(fn($r) => (float)$r['expenses'], $cData);
} else {
    // Member
    $myTotals = member_contribution_totals($userId);
    $myActiveLoans = loans_all([
        'member_id' => $userId,
        'status' => ['pending','guarantor_pending','under_review','approved','disbursed','repaying'],
    ]);
    
    // Personal Contribution Chart
    $cData = member_monthly_activity($userId, 6);
    $chartLabels = array_column($cData, 'month');
    $chartData1  = array_map(fn($r) => round($r['total'], 2), $cData);
}

// Guarantor Requests
$pendingGuaranteesCount = 0;
if ($user['role'] !== 'super_admin') {
    $pendingGuaranteesCount = count(loans_as_guarantor($userId, 'pending'));
}

$pageTitle = 'Dashboard';
require __DIR__ . '/../includes/header.php';
?>

<div style="display: flex; justify-content: space-between; align-items: baseline; margin-bottom: 24px; flex-wrap: wrap;">
    <div>
        <h1 style="margin: 0;">Hello, <?= e($user['full_name']) ?> 👋</h1>
        <p style="color:var(--text-dim); margin-top: 4px;">Welcome to your <b><?= e($user['role']) ?></b> dashboard.</p>
    </div>
    <?php if ($pendingGuaranteesCount > 0): ?>
        <a href="<?= e(BASE_URL) ?>public/loans/list.php#guarantor-requests" 
           class="pill" style="background: var(--warning); color: #000; text-decoration: none; font-weight: 600;">
            ⚠️ <?= $pendingGuaranteesCount ?> Pending Guarantor Request<?= $pendingGuaranteesCount > 1 ? 's' : '' ?>
        </a>
    <?php endif; ?>
</div>

<div class="dashboard-layout" style="display: grid; grid-template-columns: 1fr 300px; gap: 24px;">
    
    <!-- MAIN CONTENT -->
    <div class="dashboard-main">
        
        <!-- TOP STATS GRID -->
        <div class="grid" style="grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 16px;">
            <?php if ($user['role'] === 'super_admin'): ?>
                <div class="stat"><div class="label">Total Members</div><div class="value"><?= $userStats['total_members'] ?></div></div>
                <div class="stat"><div class="label">Central Fund</div><div class="value" style="color:var(--success);"><?= money($centralPos['available']) ?></div></div>
                <div class="stat"><div class="label">Active Loans</div><div class="value"><?= $loanStats['active'] ?></div></div>
                <div class="stat"><div class="label">Pending Actions</div><div class="value" style="color:var(--warning);"><?= $pendingContrib + $pendingExpense + $userStats['pending_users'] ?></div></div>
            
            <?php elseif ($user['role'] === 'category_admin'): ?>
                <div class="stat"><div class="label">My Projects</div><div class="value"><?= count($projectIds) ?></div></div>
                <div class="stat"><div class="label">Pending Contributions</div><div class="value" style="color:var(--warning);"><?= $pendingContrib ?></div></div>
                <div class="stat"><div class="label">Pending Expenses</div><div class="value" style="color:var(--warning);"><?= $pendingExpense ?></div></div>
            
            <?php else: ?>
                <div class="stat"><div class="label">My Contributions</div><div class="value" style="color:var(--success);"><?= money($myTotals['verified']) ?></div></div>
                <div class="stat"><div class="label">Pending Verification</div><div class="value" style="color:var(--warning);"><?= money($myTotals['pending']) ?></div></div>
                <div class="stat"><div class="label">My Active Loans</div><div class="value"><?= count($myActiveLoans) ?></div></div>
            <?php endif; ?>
        </div>

        <!-- CHART CARD -->
        <div class="card" style="margin-top: 24px;">
            <?php if ($user['role'] === 'super_admin'): ?>
                <h2 style="margin-top:0;">Community Fund Activity</h2>
                <p style="color:var(--text-dim); font-size:13px;">Verified contributions, expenses, and loans (Last 6 Months).</p>
                <div style="height: 300px; margin-top: 16px;"><canvas id="mainChart"></canvas></div>
            <?php elseif ($user['role'] === 'category_admin'): ?>
                <h2 style="margin-top:0;">Project Funding Status</h2>
                <p style="color:var(--text-dim); font-size:13px;">Budget vs Expenses for your assigned projects.</p>
                <div style="height: 300px; margin-top: 16px;"><canvas id="mainChart"></canvas></div>
            <?php else: ?>
                <h2 style="margin-top:0;">My Contribution History</h2>
                <p style="color:var(--text-dim); font-size:13px;">Your verified contributions over the last 6 months.</p>
                <div style="height: 300px; margin-top: 16px;"><canvas id="mainChart"></canvas></div>
            <?php endif; ?>
        </div>

        <!-- PENDING TASKS FOR ADMINS -->
        <?php if ($user['role'] !== 'member' && ($pendingContrib > 0 || $pendingExpense > 0)): ?>
            <div class="card" style="margin-top: 24px; border-left: 4px solid var(--warning);">
                <h3 style="margin-top:0;">📝 Pending Tasks</h3>
                <ul style="padding-left: 20px; margin: 0;">
                    <?php if ($pendingContrib > 0): ?>
                        <li><a href="<?= e(BASE_URL) ?>public/contributions/verify.php"><?= $pendingContrib ?> Contributions awaiting verification</a></li>
                    <?php endif; ?>
                    <?php if ($pendingExpense > 0): ?>
                        <li><a href="<?= e(BASE_URL) ?>public/expenses/verify.php"><?= $pendingExpense ?> Expenses awaiting verification</a></li>
                    <?php endif; ?>
                </ul>
            </div>
        <?php endif; ?>
    </div>

    <!-- SIDEBAR -->
    <div class="dashboard-sidebar">
        
        <!-- COMPLAINTS CARD -->
        <div class="card" style="background: rgba(56,189,248,.05); margin-bottom: 16px;">
            <h3 style="margin-top:0;">💬 Help & Support</h3>
            <?php if ($user['role'] === 'super_admin'): ?>
                <p style="font-size: 13px;"><?= $complaintCounts['open'] ?> open complaints.</p>
                <a href="<?= e(BASE_URL) ?>public/complaints/manage.php" class="btn btn-block">Manage Complaints</a>
            <?php else: ?>
                <p style="font-size: 13px;">Got a question or issue?</p>
                <a href="<?= e(BASE_URL) ?>public/complaints/new.php" class="btn btn-block btn-primary">Submit Complaint</a>
                <a href="<?= e(BASE_URL) ?>public/complaints/my.php" class="btn btn-block btn-ghost" style="margin-top: 8px;">My History</a>
            <?php endif; ?>
        </div>

        <!-- QUICK LINKS -->
        <div class="card">
            <h3 style="margin-top:0;">🔗 Quick Links</h3>
            <div style="display: flex; flex-direction: column; gap: 8px;">
                <a href="<?= e(BASE_URL) ?>public/projects/list.php" class="sidebar-link">📂 Browse Projects</a>
                <a href="<?= e(BASE_URL) ?>public/funds.php" class="sidebar-link">💰 Community Fund</a>
                <a href="<?= e(BASE_URL) ?>public/announcements/list.php" class="sidebar-link">📣 Announcements</a>
                <a href="<?= e(BASE_URL) ?>public/polls/list.php" class="sidebar-link">🗳 Community Polls</a>
                <a href="<?= e(BASE_URL) ?>public/gallery/list.php" class="sidebar-link">🖼 Media Gallery</a>
                <a href="<?= e(BASE_URL) ?>public/activity.php" class="sidebar-link">📰 Activity Feed</a>
                <hr style="margin: 8px 0; border: 0; border-top: 1px solid var(--border);">
                
                <?php if ($user['role'] === 'member'): ?>
                    <a href="<?= e(BASE_URL) ?>public/contributions/add.php" class="sidebar-link">💸 Make Contribution</a>
                    <a href="<?= e(BASE_URL) ?>public/loans/apply.php" class="sidebar-link">💵 Apply for Loan</a>
                <?php elseif ($user['role'] === 'category_admin'): ?>
                    <a href="<?= e(BASE_URL) ?>public/expenses/add.php" class="sidebar-link">🧾 Submit Expense</a>
                    <a href="<?= e(BASE_URL) ?>public/projects/my.php" class="sidebar-link">📁 My Projects</a>
                    <a href="<?= e(BASE_URL) ?>public/allocations/my.php" class="sidebar-link">💰 Project Allocations</a>
                <?php else: ?>
                    <a href="<?= e(BASE_URL) ?>public/users/list.php" class="sidebar-link">👥 Manage Users</a>
                    <a href="<?= e(BASE_URL) ?>public/loans/manage.php" class="sidebar-link">💳 Manage Loans</a>
                    <a href="<?= e(BASE_URL) ?>public/audit/list.php" class="sidebar-link">🛡 Audit Log</a>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<style>
.sidebar-link {
    text-decoration: none;
    color: var(--text);
    font-size: 14px;
    padding: 8px;
    border-radius: 6px;
    transition: background 0.2s;
}
.sidebar-link:hover {
    background: var(--bg-elev);
    color: var(--primary);
}
@media (max-width: 900px) {
    .dashboard-layout { grid-template-columns: 1fr; }
}
</style>

<script>
window.addEventListener('load', function() {
    const ctx = document.getElementById('mainChart');
    if (!ctx) return;
    if (typeof Chart === 'undefined') {
        console.error('Chart.js not loaded');
        return;
    }

    const role = '<?= $user['role'] ?>';
    const labels = <?= json_encode($chartLabels) ?>;
    const data1 = <?= json_encode($chartData1) ?>;
    const data2 = <?= json_encode($chartData2) ?>;
    const data3 = <?= json_encode($chartData3) ?>;

    const datasets = [];
    if (role === 'super_admin') {
        datasets.push({ label: 'Contributions', data: data1, backgroundColor: '#22c55e', borderRadius: 4 });
        datasets.push({ label: 'Expenses', data: data2, backgroundColor: '#ef4444', borderRadius: 4 });
        datasets.push({ label: 'Loans', data: data3, backgroundColor: '#f59e0b', borderRadius: 4 });
    } else if (role === 'category_admin') {
        datasets.push({ label: 'Funding (Contrib + Alloc)', data: data1, backgroundColor: '#38bdf8', borderRadius: 4 });
        datasets.push({ label: 'Expenses', data: data2, backgroundColor: '#ef4444', borderRadius: 4 });
    } else {
        datasets.push({ label: 'My Contributions', data: data1, backgroundColor: '#22c55e', borderRadius: 4 });
    }

    new Chart(ctx, {
        type: role === 'member' ? 'line' : 'bar',
        data: { labels, datasets },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: { 
                legend: { position: 'bottom', labels: { color: '#94a3b8' } },
                tooltip: { backgroundColor: '#1e293b' }
            },
            scales: {
                x: { ticks: { color: '#94a3b8' }, grid: { display: false } },
                y: { ticks: { color: '#94a3b8' }, grid: { color: 'rgba(148,163,184,0.1)' } }
            }
        }
    });
});
</script>

<?php require __DIR__ . '/../includes/footer.php'; ?>
