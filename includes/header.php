<?php
require_once __DIR__ . '/../config/constants.php';
require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/notifications_repo.php';

start_session();
$__user = current_user();
$__unread = $__user ? notifications_unread_count((int)$__user['id']) : 0;

$pageTitle = $pageTitle ?? APP_NAME;
?><!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="csrf-token" content="<?= csrf_token() ?>">
  <title><?= e($pageTitle) ?> — <?= e(APP_NAME) ?></title>
  <link rel="stylesheet" href="<?= e(ASSETS_URL) ?>css/style.css">
</head>
<body>
<script>
  document.addEventListener('DOMContentLoaded', function() {
    const token = document.querySelector('meta[name="csrf-token"]').content;
    document.querySelectorAll('form[method="POST"], form[method="post"]').forEach(form => {
      if (!form.querySelector('input[name="csrf_token"]')) {
        const input = document.createElement('input');
        input.type = 'hidden';
        input.name = 'csrf_token';
        input.value = token;
        form.appendChild(input);
      }
    });
  });
</script>

<header class="app-header">
  <div class="container nav">
    <?php $__brandHref = $__user ? BASE_URL . 'public/dashboard.php' : BASE_URL . 'public/landing.php'; ?>
    <a class="brand" href="<?= e($__brandHref) ?>">
      <span class="brand-dot"></span> Smart Community
    </a>

    <?php if ($__user): ?>
      <nav class="nav-links">
        <div class="nav-dropdown">
          <button class="nav-drop-btn" type="button">Community ▾</button>
          <div class="nav-drop-menu">
            <a href="<?= e(BASE_URL) ?>public/projects/list.php">Projects</a>
            <?php if ($__user['role'] === 'category_admin'): ?>
              <a href="<?= e(BASE_URL) ?>public/projects/my.php">My Projects</a>
            <?php endif; ?>
            <a href="<?= e(BASE_URL) ?>public/gallery/list.php">Gallery</a>
            <a href="<?= e(BASE_URL) ?>public/activity.php">Activity Feed</a>
          </div>
        </div>

        <div class="nav-dropdown">
          <button class="nav-drop-btn" type="button">Finance ▾</button>
          <div class="nav-drop-menu">
            <a href="<?= e(BASE_URL) ?>public/funds.php">Central Fund</a>
            <?php if ($__user['role'] === 'member'): ?>
              <a href="<?= e(BASE_URL) ?>public/contributions/add.php">Make Contribution</a>
              <a href="<?= e(BASE_URL) ?>public/contributions/list.php">My Contributions</a>
              <hr>
              <a href="<?= e(BASE_URL) ?>public/loans/apply.php">Apply for Loan</a>
              <a href="<?= e(BASE_URL) ?>public/loans/list.php">My Loans</a>
              <hr>
              <a href="<?= e(BASE_URL) ?>public/complaints/new.php">Submit Complaint</a>
              <a href="<?= e(BASE_URL) ?>public/complaints/my.php">My Complaints</a>
            <?php elseif ($__user['role'] === 'category_admin'): ?>
              <a href="<?= e(BASE_URL) ?>public/projects/my.php">My Projects</a>
              <a href="<?= e(BASE_URL) ?>public/allocations/my.php">Project Allocations</a>
              <hr>
              <a href="<?= e(BASE_URL) ?>public/contributions/add.php">Make Contribution</a>
              <a href="<?= e(BASE_URL) ?>public/contributions/list.php">My Contributions</a>
              <a href="<?= e(BASE_URL) ?>public/contributions/verify.php">Verify Contributions</a>
              <a href="<?= e(BASE_URL) ?>public/contributions/history.php">Contribution History</a>
              <hr>
              <a href="<?= e(BASE_URL) ?>public/expenses/add.php">Submit Expense</a>
              <a href="<?= e(BASE_URL) ?>public/expenses/list.php">My Expenses</a>
              <hr>
              <a href="<?= e(BASE_URL) ?>public/loans/apply.php">Apply for Loan</a>
              <a href="<?= e(BASE_URL) ?>public/loans/list.php">My Loans & Guarantor Requests</a>
              <hr>
              <a href="<?= e(BASE_URL) ?>public/complaints/new.php">Submit Complaint</a>
              <a href="<?= e(BASE_URL) ?>public/complaints/my.php">My Complaints</a>
            <?php elseif ($__user['role'] === 'super_admin'): ?>
              <a href="<?= e(BASE_URL) ?>public/contributions/add.php">Make Contribution</a>
              <a href="<?= e(BASE_URL) ?>public/contributions/list.php">My Contributions</a>
              <a href="<?= e(BASE_URL) ?>public/contributions/verify.php">Verify Contributions</a>
              <a href="<?= e(BASE_URL) ?>public/contributions/manage.php">All Contributions</a>
              <hr>
              <a href="<?= e(BASE_URL) ?>public/expenses/verify.php">Verify Expenses</a>
              <a href="<?= e(BASE_URL) ?>public/expenses/manage.php">All Expenses</a>
              <hr>
              <a href="<?= e(BASE_URL) ?>public/allocations/add.php">Allocate Funds</a>
            <?php endif; ?>
          </div>
        </div>

        <div class="nav-dropdown">
          <button class="nav-drop-btn" type="button">Participation ▾</button>
          <div class="nav-drop-menu">
            <a href="<?= e(BASE_URL) ?>public/polls/list.php">Polls</a>
            <a href="<?= e(BASE_URL) ?>public/announcements/list.php">Announcements</a>
          </div>
        </div>

        <?php if ($__user['role'] === 'super_admin'): ?>
          <div class="nav-dropdown">
            <button class="nav-drop-btn" type="button">Admin ▾</button>
            <div class="nav-drop-menu">
              <a href="<?= e(BASE_URL) ?>public/users/list.php">Manage Users</a>
              <a href="<?= e(BASE_URL) ?>public/projects/manage.php">Manage Projects</a>
              <hr>
              <a href="<?= e(BASE_URL) ?>public/loans/manage.php">Manage Loans</a>
              <a href="<?= e(BASE_URL) ?>public/loans/verify_repayments.php">Verify Repayments</a>
              <a href="<?= e(BASE_URL) ?>public/complaints/manage.php">Manage Complaints</a>
              <hr>
              <a href="<?= e(BASE_URL) ?>public/audit/list.php">Audit Log</a>
            </div>
          </div>
        <?php endif; ?>

        <a href="<?= e(BASE_URL) ?>public/notifications.php" class="nav-bell" title="Notifications">
          🔔
          <?php if ($__unread > 0): ?>
            <span class="nav-bell-badge"><?= $__unread ?></span>
          <?php endif; ?>
        </a>

        <div class="nav-dropdown">
          <button class="nav-drop-btn nav-user-btn" type="button">
            <span class="pill"><?= e($__user['full_name']) ?> · <?= e($__user['role']) ?></span>
          </button>
          <div class="nav-drop-menu nav-drop-right">
            <a href="<?= e(BASE_URL) ?>public/profile.php">👤 My Profile</a>
            <hr>
            <a href="<?= e(BASE_URL) ?>public/logout.php">🚪 Logout</a>
          </div>
        </div>
      </nav>
    <?php else: ?>
      <nav class="nav-links">
        <a href="<?= e(BASE_URL) ?>public/login.php">Sign In</a>
        <a class="btn btn-primary" href="<?= e(BASE_URL) ?>public/register.php">Register</a>
      </nav>
    <?php endif; ?>
  </div>
</header>

<main class="container">
<?php if ($msg = flash('success')): ?>
  <div class="alert alert-success"><?= e($msg) ?></div>
<?php endif; ?>
<?php if ($msg = flash('error')): ?>
  <div class="alert alert-error"><?= e($msg) ?></div>
<?php endif; ?>
<?php if ($msg = flash('info')): ?>
  <div class="alert alert-info"><?= e($msg) ?></div>
<?php endif; ?>