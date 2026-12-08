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

$roleLabels = [
    'super_admin'    => 'Super Admin',
    'category_admin' => 'Category Admin',
    'member'         => 'Member',
];
$roleDisplay = $roleLabels[$user['role']] ?? ucwords(str_replace('_', ' ', (string)$user['role']));
?>

<div class="dashboard-header">
    <div>
        <h1>Hello, <?= e($user['full_name']) ?></h1>
        <p class="dashboard-subtitle">
            Welcome to your <span class="dashboard-role-badge"><?= e($roleDisplay) ?></span> dashboard.
        </p>
    </div>
    <?php if ($pendingGuaranteesCount > 0): ?>
        <a href="<?= e(BASE_URL) ?>public/loans/list.php#guarantor-requests" class="guarantor-alert-pill">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <path d="m21.73 18-8-14a2 2 0 0 0-3.48 0l-8 14A2 2 0 0 0 4 21h16a2 2 0 0 0 1.73-3Z"/><path d="M12 9v4"/><path d="M12 17h.01"/>
            </svg>
            <?= $pendingGuaranteesCount ?> Pending Guarantor Request<?= $pendingGuaranteesCount > 1 ? 's' : '' ?>
        </a>
    <?php endif; ?>
</div>

<div class="dashboard-layout">

    <!-- MAIN CONTENT -->
    <div class="dashboard-main">

        <!-- TOP STATS GRID -->
        <div class="grid">
            <?php if ($user['role'] === 'super_admin'): ?>
                <a class="stat" href="<?= e(BASE_URL) ?>public/users/list.php">
                    <div class="stat-top">
                        <div class="label">Total Members</div>
                        <span class="stat-icon" aria-hidden="true">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>
                        </span>
                    </div>
                    <div class="value"><?= $userStats['total_members'] ?></div>
                </a>
                <a class="stat stat-success" href="<?= e(BASE_URL) ?>public/funds.php">
                    <div class="stat-top">
                        <div class="label">Central Fund</div>
                        <span class="stat-icon" aria-hidden="true">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M19 7V4a1 1 0 0 0-1-1H5a2 2 0 0 0 0 4h15a1 1 0 0 1 1 1v4h-3a2 2 0 0 0 0 4h3a1 1 0 0 0 1-1v-2a1 1 0 0 0-1-1"/><path d="M3 5v14a2 2 0 0 0 2 2h15a1 1 0 0 0 1-1v-4"/></svg>
                        </span>
                    </div>
                    <div class="value" style="color:var(--success);"><?= money($centralPos['available']) ?></div>
                </a>
                <a class="stat" href="<?= e(BASE_URL) ?>public/loans/manage.php">
                    <div class="stat-top">
                        <div class="label">Active Loans</div>
                        <span class="stat-icon" aria-hidden="true">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect width="20" height="14" x="2" y="5" rx="2"/><line x1="2" x2="22" y1="10" y2="10"/></svg>
                        </span>
                    </div>
                    <div class="value"><?= $loanStats['active'] ?></div>
                </a>
                <a class="stat stat-warning" href="<?= e(BASE_URL) ?>public/contributions/verify.php">
                    <div class="stat-top">
                        <div class="label">Pending Actions</div>
                        <span class="stat-icon" aria-hidden="true">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
                        </span>
                    </div>
                    <div class="value" style="color:var(--warning);"><?= $pendingContrib + $pendingExpense + $userStats['pending_users'] ?></div>
                </a>

            <?php elseif ($user['role'] === 'category_admin'): ?>
                <a class="stat" href="<?= e(BASE_URL) ?>public/projects/my.php">
                    <div class="stat-top">
                        <div class="label">My Projects</div>
                        <span class="stat-icon" aria-hidden="true">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M20 20a2 2 0 0 0 2-2V8a2 2 0 0 0-2-2h-7.9a2 2 0 0 1-1.69-.9L9.6 3.9A2 2 0 0 0 7.93 3H4a2 2 0 0 0-2 2v13a2 2 0 0 0 2 2Z"/></svg>
                        </span>
                    </div>
                    <div class="value"><?= count($projectIds) ?></div>
                </a>
                <a class="stat stat-warning" href="<?= e(BASE_URL) ?>public/contributions/verify.php">
                    <div class="stat-top">
                        <div class="label">Pending Contributions</div>
                        <span class="stat-icon" aria-hidden="true">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
                        </span>
                    </div>
                    <div class="value" style="color:var(--warning);"><?= $pendingContrib ?></div>
                </a>
                <a class="stat stat-warning" href="<?= e(BASE_URL) ?>public/expenses/list.php">
                    <div class="stat-top">
                        <div class="label">Pending Expenses</div>
                        <span class="stat-icon" aria-hidden="true">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 2v20l2-1 2 1 2-1 2 1 2-1 2 1 2-1 2 1V2l-2 1-2-1-2 1-2-1-2 1-2-1-2 1Z"/><path d="M8 7h8"/><path d="M8 11h8"/><path d="M8 15h5"/></svg>
                        </span>
                    </div>
                    <div class="value" style="color:var(--warning);"><?= $pendingExpense ?></div>
                </a>

            <?php else: ?>
                <a class="stat stat-success" href="<?= e(BASE_URL) ?>public/contributions/list.php">
                    <div class="stat-top">
                        <div class="label">My Contributions</div>
                        <span class="stat-icon" aria-hidden="true">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 2v20"/><path d="M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"/></svg>
                        </span>
                    </div>
                    <div class="value" style="color:var(--success);"><?= money($myTotals['verified']) ?></div>
                </a>
                <a class="stat stat-warning" href="<?= e(BASE_URL) ?>public/contributions/list.php">
                    <div class="stat-top">
                        <div class="label">Pending Verification</div>
                        <span class="stat-icon" aria-hidden="true">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
                        </span>
                    </div>
                    <div class="value" style="color:var(--warning);"><?= money($myTotals['pending']) ?></div>
                </a>
                <a class="stat" href="<?= e(BASE_URL) ?>public/loans/list.php">
                    <div class="stat-top">
                        <div class="label">My Active Loans</div>
                        <span class="stat-icon" aria-hidden="true">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect width="20" height="14" x="2" y="5" rx="2"/><line x1="2" x2="22" y1="10" y2="10"/></svg>
                        </span>
                    </div>
                    <div class="value"><?= count($myActiveLoans) ?></div>
                </a>
            <?php endif; ?>
        </div>

        <!-- CHART CARD -->
        <div class="card">
            <div class="chart-card-head">
                <div>
                    <?php if ($user['role'] === 'super_admin'): ?>
                        <h2 style="margin:0 0 4px;">Community Fund Activity</h2>
                        <p style="color:var(--text-dim); font-size:13.5px; margin:0;">Verified contributions, expenses, and loans (Last 6 Months).</p>
                    <?php elseif ($user['role'] === 'category_admin'): ?>
                        <h2 style="margin:0 0 4px;">Project Funding Status</h2>
                        <p style="color:var(--text-dim); font-size:13.5px; margin:0;">Budget vs Expenses for your assigned projects.</p>
                    <?php else: ?>
                        <h2 style="margin:0 0 4px;">My Contribution History</h2>
                        <p style="color:var(--text-dim); font-size:13.5px; margin:0;">Your verified contributions over the last 6 months.</p>
                    <?php endif; ?>
                </div>
            </div>
            <div class="chart-wrap"><canvas id="mainChart"></canvas></div>
        </div>

        <!-- PENDING TASKS FOR ADMINS -->
        <?php if ($user['role'] !== 'member' && ($pendingContrib > 0 || $pendingExpense > 0)): ?>
            <div class="card pending-tasks-card">
                <h3 style="margin:0;">Pending Tasks</h3>
                <ul class="pending-task-list">
                    <?php if ($pendingContrib > 0): ?>
                        <li>
                            <a href="<?= e(BASE_URL) ?>public/contributions/verify.php">
                                <span><?= $pendingContrib ?> Contribution<?= $pendingContrib > 1 ? 's' : '' ?> awaiting verification</span>
                                <span aria-hidden="true">→</span>
                            </a>
                        </li>
                    <?php endif; ?>
                    <?php if ($pendingExpense > 0): ?>
                        <li>
                            <a href="<?= e(BASE_URL) ?>public/expenses/verify.php">
                                <span><?= $pendingExpense ?> Expense<?= $pendingExpense > 1 ? 's' : '' ?> awaiting verification</span>
                                <span aria-hidden="true">→</span>
                            </a>
                        </li>
                    <?php endif; ?>
                </ul>
            </div>
        <?php endif; ?>
    </div>

    <!-- SIDEBAR -->
    <div class="dashboard-sidebar">

        <!-- COMPLAINTS CARD -->
        <div class="card support-card">
            <h3 style="margin:0 0 8px;">Help &amp; Support</h3>
            <?php if ($user['role'] === 'super_admin'): ?>
                <p style="font-size: 13.5px; color: var(--text-dim); margin: 0 0 14px;"><?= $complaintCounts['open'] ?> open complaint<?= $complaintCounts['open'] === 1 ? '' : 's' ?>.</p>
                <a href="<?= e(BASE_URL) ?>public/complaints/manage.php" class="btn btn-primary btn-block">Manage Complaints</a>
            <?php else: ?>
                <p style="font-size: 13.5px; color: var(--text-dim); margin: 0 0 14px;">Got a question or issue? Reach out to community admins.</p>
                <a href="<?= e(BASE_URL) ?>public/complaints/new.php" class="btn btn-block btn-primary">Submit Complaint</a>
                <a href="<?= e(BASE_URL) ?>public/complaints/my.php" class="btn btn-block btn-ghost" style="margin-top: 8px;">My History</a>
            <?php endif; ?>
        </div>

        <!-- QUICK LINKS -->
        <div class="card">
            <h3 style="margin:0 0 12px;">Quick Links</h3>
            <div class="sidebar-links">
                <a href="<?= e(BASE_URL) ?>public/projects/list.php" class="sidebar-link">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 20a2 2 0 0 0 2-2V8a2 2 0 0 0-2-2h-7.9a2 2 0 0 1-1.69-.9L9.6 3.9A2 2 0 0 0 7.93 3H4a2 2 0 0 0-2 2v13a2 2 0 0 0 2 2Z"/></svg>
                    Browse Projects
                </a>
                <a href="<?= e(BASE_URL) ?>public/funds.php" class="sidebar-link">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M19 7V4a1 1 0 0 0-1-1H5a2 2 0 0 0 0 4h15a1 1 0 0 1 1 1v4h-3a2 2 0 0 0 0 4h3a1 1 0 0 0 1-1v-2a1 1 0 0 0-1-1"/><path d="M3 5v14a2 2 0 0 0 2 2h15a1 1 0 0 0 1-1v-4"/></svg>
                    Community Fund
                </a>
                <a href="<?= e(BASE_URL) ?>public/announcements/list.php" class="sidebar-link">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m3 11 18-5v12L3 14v-3z"/><path d="M11.6 16.8a3 3 0 1 1-5.8-1.6"/></svg>
                    Announcements
                </a>
                <a href="<?= e(BASE_URL) ?>public/polls/list.php" class="sidebar-link">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 20V10"/><path d="M12 20V4"/><path d="M6 20v-6"/></svg>
                    Community Polls
                </a>
                <a href="<?= e(BASE_URL) ?>public/gallery/list.php" class="sidebar-link">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect width="18" height="18" x="3" y="3" rx="2" ry="2"/><circle cx="9" cy="9" r="2"/><path d="m21 15-3.086-3.086a2 2 0 0 0-2.828 0L6 21"/></svg>
                    Media Gallery
                </a>
                <a href="<?= e(BASE_URL) ?>public/activity.php" class="sidebar-link">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="22 12 18 12 15 21 9 3 6 12 2 12"/></svg>
                    Activity Feed
                </a>
                <hr class="sidebar-divider">

                <?php if ($user['role'] === 'member'): ?>
                    <a href="<?= e(BASE_URL) ?>public/contributions/add.php" class="sidebar-link">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><path d="M8 12h8"/><path d="M12 8v8"/></svg>
                        Make Contribution
                    </a>
                    <a href="<?= e(BASE_URL) ?>public/loans/apply.php" class="sidebar-link">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect width="20" height="14" x="2" y="5" rx="2"/><line x1="2" x2="22" y1="10" y2="10"/></svg>
                        Apply for Loan
                    </a>
                <?php elseif ($user['role'] === 'category_admin'): ?>
                    <a href="<?= e(BASE_URL) ?>public/expenses/add.php" class="sidebar-link">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 2v20l2-1 2 1 2-1 2 1 2-1 2 1 2-1 2 1V2l-2 1-2-1-2 1-2-1-2 1-2-1-2 1Z"/><path d="M8 7h8"/><path d="M8 11h8"/></svg>
                        Submit Expense
                    </a>
                    <a href="<?= e(BASE_URL) ?>public/projects/my.php" class="sidebar-link">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 20a2 2 0 0 0 2-2V8a2 2 0 0 0-2-2h-7.9a2 2 0 0 1-1.69-.9L9.6 3.9A2 2 0 0 0 7.93 3H4a2 2 0 0 0-2 2v13a2 2 0 0 0 2 2Z"/></svg>
                        My Projects
                    </a>
                    <a href="<?= e(BASE_URL) ?>public/allocations/my.php" class="sidebar-link">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 2v20"/><path d="M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"/></svg>
                        Project Allocations
                    </a>
                <?php else: ?>
                    <a href="<?= e(BASE_URL) ?>public/users/list.php" class="sidebar-link">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>
                        Manage Users
                    </a>
                    <a href="<?= e(BASE_URL) ?>public/loans/manage.php" class="sidebar-link">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect width="20" height="14" x="2" y="5" rx="2"/><line x1="2" x2="22" y1="10" y2="10"/></svg>
                        Manage Loans
                    </a>
                    <a href="<?= e(BASE_URL) ?>public/audit/list.php" class="sidebar-link">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10"/></svg>
                        Audit Log
                    </a>
                <?php endif; ?>
            </div>
        </div>
    </div>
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
