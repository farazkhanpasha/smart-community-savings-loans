<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/projects_repo.php';
require_once __DIR__ . '/../includes/allocations_repo.php';
require_once __DIR__ . '/../includes/contributions_repo.php';
require_once __DIR__ . '/../includes/expenses_repo.php';
require_once __DIR__ . '/../includes/loans_repo.php';

$user = require_role('super_admin');

// Central fund position
$central = central_fund_position();

// Verified contribution totals
$verifiedCentralContributions = central_fund_total();
$verifiedProjectContributions = project_contributions_total();
$totalVerifiedContributions = $verifiedCentralContributions + $verifiedProjectContributions;

// Verified expenses across projects
$projects = projects_all();
$totalVerifiedExpenses = 0.0;
$projectInsights = [];

foreach ($projects as $project) {
    $projectId = (int)$project['id'];
    $financials = project_financials($projectId);

    $totalVerifiedExpenses += (float)$financials['expenses'];

    $pendingExpenses = expenses_all([
        'project_id' => $projectId,
        'status' => 'pending',
    ]);

    $pendingAmount = array_sum(array_map(
        static fn(array $expense): float => (float)$expense['amount'],
        $pendingExpenses
    ));

    $projectInsights[] = [
        'id' => $projectId,
        'title' => $project['title'],
        'available' => (float)$financials['available'],
        'verified_expenses' => (float)$financials['expenses'],
        'pending_expenses' => $pendingAmount,
        'pending_count' => count($pendingExpenses),
    ];
}

// Loan monitoring
$loanStats = loans_stats();
$outstandingPrincipal = loans_outstanding_principal();

// Pending review workload
$pendingContributions = contributions_pending_count(null, (int)$user['id']);
$pendingExpensesCount = expenses_pending_count();

// Loan workflow counts
$pdo = db();
$loanWaiting = [
    'pending' => (int)$pdo->query(
        'SELECT COUNT(*) FROM loans WHERE status = "pending"'
    )->fetchColumn(),
    'guarantor_pending' => (int)$pdo->query(
        'SELECT COUNT(*) FROM loans WHERE status = "guarantor_pending"'
    )->fetchColumn(),
    'under_review' => (int)$loanStats['pending_review'],
];

$pageTitle = 'Financial Insights';
require __DIR__ . '/../includes/header.php';
?>

<div class="fi-page">
  <div class="fi-header">
    <div>
      <span class="fi-eyebrow">SUPER ADMIN · FINANCIAL CONTROL</span>
      <h1>Financial Insights</h1>
      <p>Monitor community funds, loan exposure and pending financial activity.</p>
    </div>
    <a class="fi-back" href="<?= e(BASE_URL) ?>public/dashboard.php">← Dashboard</a>
  </div>

  <section class="fi-section">
    <div class="fi-section-heading">
      <div>
        <h2>Fund Health</h2>
        <p>Current financial position based on verified transactions.</p>
      </div>
    </div>

    <div class="fi-grid fi-grid-4">
      <article class="fi-card fi-card-primary">
        <span>Central Fund Available</span>
        <strong><?= money($central['available']) ?></strong>
        <small>Available after existing fund commitments</small>
      </article>

      <article class="fi-card">
        <span>Total Verified Contributions</span>
        <strong><?= money($totalVerifiedContributions) ?></strong>
        <small>Central and project contributions</small>
      </article>

      <article class="fi-card">
        <span>Total Verified Expenses</span>
        <strong><?= money($totalVerifiedExpenses) ?></strong>
        <small>Across all community projects</small>
      </article>

      <article class="fi-card">
        <span>Outstanding Loan Principal</span>
        <strong><?= money($outstandingPrincipal) ?></strong>
        <small>Principal currently disbursed and being repaid</small>
      </article>
    </div>
  </section>

  <section class="fi-section">
    <div class="fi-section-heading">
      <div>
        <h2>Loan Exposure</h2>
        <p>Current lending position and repayment activity.</p>
      </div>
    </div>

    <div class="fi-grid fi-grid-3">
      <article class="fi-card">
        <span>Total Loan Amount Disbursed</span>
        <strong><?= money($loanStats['total_disbursed']) ?></strong>
        <small>Loans disbursed, including completed and defaulted loans</small>
      </article>

      <article class="fi-card">
        <span>Total Verified Repayments</span>
        <strong><?= money($loanStats['total_repaid']) ?></strong>
        <small>Repayments received and verified</small>
      </article>

      <article class="fi-card">
        <span>Active Loans</span>
        <strong><?= (int)$loanStats['active'] ?></strong>
        <small>Approved, disbursed or repaying</small>
      </article>
    </div>
  </section>

  <section class="fi-section">
    <div class="fi-section-heading">
      <div>
        <h2>Pending Workload</h2>
        <p>Items awaiting action in the financial workflow.</p>
      </div>
    </div>

    <div class="fi-grid fi-grid-4">
      <article class="fi-card">
        <span>Pending Contributions</span>
        <strong><?= $pendingContributions ?></strong>
        <small>Awaiting contribution verification</small>
      </article>

      <article class="fi-card">
        <span>Pending Expenses</span>
        <strong><?= $pendingExpensesCount ?></strong>
        <small>Awaiting expense verification</small>
      </article>

      <article class="fi-card">
        <span>Awaiting Guarantors</span>
        <strong><?= $loanWaiting['guarantor_pending'] ?></strong>
        <small>Loan applications waiting for guarantor responses</small>
      </article>

      <article class="fi-card">
        <span>Loans Under Review</span>
        <strong><?= $loanWaiting['under_review'] ?></strong>
        <small>Awaiting Super Admin decision</small>
      </article>
    </div>
   </section>

  <!-- Project Monitoring -->
  <section class="fi-section">
    <div class="fi-section-heading">
      <div>
        <h2>Project Monitoring</h2>
        <p>Project balances and pending expense commitments.</p>
      </div>
    </div>

    <div class="fi-project-list">
      <?php if (!$projectInsights): ?>
        <div class="fi-empty">No projects available.</div>
      <?php else: ?>
        <?php foreach ($projectInsights as $project): ?>
          <?php
            $pendingExceeds = $project['pending_expenses'] > $project['available'];
          ?>
          <article class="fi-project-card">
            <div class="fi-project-top">
              <div>
                <h3><?= e($project['title']) ?></h3>
                <small>Project #<?= $project['id'] ?></small>
              </div>

              <?php if ($pendingExceeds): ?>
                <span class="fi-status fi-status-warning">Review required</span>
              <?php elseif ($project['pending_count'] > 0): ?>
                <span class="fi-status fi-status-pending">Pending review</span>
              <?php else: ?>
                <span class="fi-status fi-status-normal">No pending expenses</span>
              <?php endif; ?>
            </div>

            <div class="fi-project-stats">
              <div>
                <span>Available Balance</span>
                <strong><?= money($project['available']) ?></strong>
              </div>
              <div>
                <span>Verified Expenses</span>
                <strong><?= money($project['verified_expenses']) ?></strong>
              </div>
              <div>
                <span>Pending Expenses</span>
                <strong><?= money($project['pending_expenses']) ?></strong>
              </div>
            </div>

            <?php if ($pendingExceeds): ?>
              <p class="fi-warning-note">
                Combined pending expenses exceed the current available balance.
                Review these submissions before verification.
              </p>
            <?php endif; ?>
          </article>
        <?php endforeach; ?>
      <?php endif; ?>
    </div>
  </section>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
