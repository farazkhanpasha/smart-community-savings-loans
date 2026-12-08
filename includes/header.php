<?php
require_once __DIR__ . '/../config/constants.php';
require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/notifications_repo.php';

start_session();
$__user = current_user();
$__unread = $__user ? notifications_unread_count((int)$__user['id']) : 0;

$__roleLabels = [
    'super_admin'    => 'Super Admin',
    'category_admin' => 'Category Admin',
    'member'         => 'Member',
];
$__roleLabel = $__user ? ($__roleLabels[$__user['role']] ?? ucwords(str_replace('_', ' ', (string)$__user['role']))) : '';

$__reqPath = (string)($_SERVER['SCRIPT_NAME'] ?? $_SERVER['REQUEST_URI'] ?? '');
$__isActive = static function (string $suffix) use ($__reqPath): bool {
    return str_contains($__reqPath, $suffix);
};
$__communityActive = $__isActive('/projects/list.php') || $__isActive('/projects/view.php')
    || $__isActive('/projects/my.php') || $__isActive('/gallery/') || $__isActive('/activity.php');
$__financeActive = $__isActive('/funds.php') || $__isActive('/contributions/') || $__isActive('/expenses/')
    || $__isActive('/allocations/') || $__isActive('/loans/apply.php') || $__isActive('/loans/list.php')
    || $__isActive('/loans/view.php') || $__isActive('/loans/guarantor.php')
    || $__isActive('/complaints/new.php') || $__isActive('/complaints/my.php');
$__participationActive = $__isActive('/polls/') || $__isActive('/announcements/');
$__adminActive = $__isActive('/users/') || $__isActive('/projects/manage.php') || $__isActive('/projects/edit.php')
    || $__isActive('/projects/settle.php') || $__isActive('/loans/manage.php') || $__isActive('/loans/evaluate.php')
    || $__isActive('/loans/verify_repayments.php') || $__isActive('/complaints/manage.php') || $__isActive('/audit/');

$__chevronSvg = '<svg class="chevron" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="6 9 12 15 18 9"/></svg>';

$pageTitle = $pageTitle ?? APP_NAME;
?><!doctype html>
<html lang="en" data-theme="dark"<?= !empty($__htmlClass) ? ' class="' . e($__htmlClass) . '"' : '' ?>>
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="csrf-token" content="<?= csrf_token() ?>">
  <title><?= e($pageTitle) ?> — <?= e(APP_NAME) ?></title>
  <script>
    (function() {
      try {
        var saved = localStorage.getItem('sc-theme');
        if (saved === 'light' || saved === 'dark') {
          document.documentElement.setAttribute('data-theme', saved);
        }
      } catch (e) {}
    })();
  </script>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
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

    <div class="nav-controls">
      <button type="button" class="icon-btn theme-toggle" id="themeToggle"
              aria-label="Toggle light or dark theme" title="Switch theme">
        <svg class="icon-sun" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
          <circle cx="12" cy="12" r="4"/><path d="M12 2v2"/><path d="M12 20v2"/><path d="m4.93 4.93 1.41 1.41"/><path d="m17.66 17.66 1.41 1.41"/><path d="M2 12h2"/><path d="M20 12h2"/><path d="m6.34 17.66-1.41 1.41"/><path d="m19.07 4.93-1.41 1.41"/>
        </svg>
        <svg class="icon-moon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
          <path d="M12 3a6 6 0 0 0 9 9 9 9 0 1 1-9-9Z"/>
        </svg>
      </button>

      <?php if ($__user): ?>
        <a href="<?= e(BASE_URL) ?>public/notifications.php" class="nav-bell" title="Notifications" aria-label="Notifications">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <path d="M6 8a6 6 0 0 1 12 0c0 7 3 9 3 9H3s3-2 3-9"/><path d="M10.3 21a1.94 1.94 0 0 0 3.4 0"/>
          </svg>
          <?php if ($__unread > 0): ?>
            <span class="nav-bell-badge"><?= $__unread ?></span>
          <?php endif; ?>
        </a>
      <?php endif; ?>

      <button type="button" class="icon-btn nav-toggle" id="navToggle"
              aria-label="Toggle navigation menu" aria-expanded="false" aria-controls="mainNav">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
          <line x1="4" x2="20" y1="6" y2="6"/><line x1="4" x2="20" y1="12" y2="12"/><line x1="4" x2="20" y1="18" y2="18"/>
        </svg>
      </button>
    </div>

    <?php if ($__user): ?>
      <nav class="nav-links" id="mainNav">
        <div class="nav-dropdown">
          <button class="nav-drop-btn<?= $__communityActive ? ' is-active' : '' ?>" type="button" aria-expanded="false">
            Community <?= $__chevronSvg ?>
          </button>
          <div class="nav-drop-menu">
            <a class="<?= $__isActive('/projects/list.php') ? 'active' : '' ?>" href="<?= e(BASE_URL) ?>public/projects/list.php">Projects</a>
            <?php if ($__user['role'] === 'category_admin'): ?>
              <a class="<?= $__isActive('/projects/my.php') ? 'active' : '' ?>" href="<?= e(BASE_URL) ?>public/projects/my.php">My Projects</a>
            <?php endif; ?>
            <a class="<?= $__isActive('/gallery/') ? 'active' : '' ?>" href="<?= e(BASE_URL) ?>public/gallery/list.php">Gallery</a>
            <a class="<?= $__isActive('/activity.php') ? 'active' : '' ?>" href="<?= e(BASE_URL) ?>public/activity.php">Activity Feed</a>
          </div>
        </div>

        <div class="nav-dropdown">
          <button class="nav-drop-btn<?= $__financeActive ? ' is-active' : '' ?>" type="button" aria-expanded="false">
            Finance <?= $__chevronSvg ?>
          </button>
          <div class="nav-drop-menu">
            <a class="<?= $__isActive('/funds.php') ? 'active' : '' ?>" href="<?= e(BASE_URL) ?>public/funds.php">Central Fund</a>
            <?php if ($__user['role'] === 'member'): ?>
              <a class="<?= $__isActive('/contributions/add.php') ? 'active' : '' ?>" href="<?= e(BASE_URL) ?>public/contributions/add.php">Make Contribution</a>
              <a class="<?= $__isActive('/contributions/list.php') ? 'active' : '' ?>" href="<?= e(BASE_URL) ?>public/contributions/list.php">My Contributions</a>
              <hr>
              <a class="<?= $__isActive('/loans/apply.php') ? 'active' : '' ?>" href="<?= e(BASE_URL) ?>public/loans/apply.php">Apply for Loan</a>
              <a class="<?= $__isActive('/loans/list.php') ? 'active' : '' ?>" href="<?= e(BASE_URL) ?>public/loans/list.php">My Loans</a>
              <hr>
              <a class="<?= $__isActive('/complaints/new.php') ? 'active' : '' ?>" href="<?= e(BASE_URL) ?>public/complaints/new.php">Submit Complaint</a>
              <a class="<?= $__isActive('/complaints/my.php') ? 'active' : '' ?>" href="<?= e(BASE_URL) ?>public/complaints/my.php">My Complaints</a>
            <?php elseif ($__user['role'] === 'category_admin'): ?>
              <a class="<?= $__isActive('/projects/my.php') ? 'active' : '' ?>" href="<?= e(BASE_URL) ?>public/projects/my.php">My Projects</a>
              <a class="<?= $__isActive('/allocations/my.php') ? 'active' : '' ?>" href="<?= e(BASE_URL) ?>public/allocations/my.php">Project Allocations</a>
              <hr>
              <a class="<?= $__isActive('/contributions/add.php') ? 'active' : '' ?>" href="<?= e(BASE_URL) ?>public/contributions/add.php">Make Contribution</a>
              <a class="<?= $__isActive('/contributions/list.php') ? 'active' : '' ?>" href="<?= e(BASE_URL) ?>public/contributions/list.php">My Contributions</a>
              <a class="<?= $__isActive('/contributions/verify.php') ? 'active' : '' ?>" href="<?= e(BASE_URL) ?>public/contributions/verify.php">Verify Contributions</a>
              <a class="<?= $__isActive('/contributions/history.php') ? 'active' : '' ?>" href="<?= e(BASE_URL) ?>public/contributions/history.php">Contribution History</a>
              <hr>
              <a class="<?= $__isActive('/expenses/add.php') ? 'active' : '' ?>" href="<?= e(BASE_URL) ?>public/expenses/add.php">Submit Expense</a>
              <a class="<?= $__isActive('/expenses/list.php') ? 'active' : '' ?>" href="<?= e(BASE_URL) ?>public/expenses/list.php">My Expenses</a>
              <hr>
              <a class="<?= $__isActive('/loans/apply.php') ? 'active' : '' ?>" href="<?= e(BASE_URL) ?>public/loans/apply.php">Apply for Loan</a>
              <a class="<?= $__isActive('/loans/list.php') ? 'active' : '' ?>" href="<?= e(BASE_URL) ?>public/loans/list.php">My Loans & Guarantor Requests</a>
              <hr>
              <a class="<?= $__isActive('/complaints/new.php') ? 'active' : '' ?>" href="<?= e(BASE_URL) ?>public/complaints/new.php">Submit Complaint</a>
              <a class="<?= $__isActive('/complaints/my.php') ? 'active' : '' ?>" href="<?= e(BASE_URL) ?>public/complaints/my.php">My Complaints</a>
            <?php elseif ($__user['role'] === 'super_admin'): ?>
              <a class="<?= $__isActive('/contributions/add.php') ? 'active' : '' ?>" href="<?= e(BASE_URL) ?>public/contributions/add.php">Make Contribution</a>
              <a class="<?= $__isActive('/contributions/list.php') ? 'active' : '' ?>" href="<?= e(BASE_URL) ?>public/contributions/list.php">My Contributions</a>
              <a class="<?= $__isActive('/contributions/verify.php') ? 'active' : '' ?>" href="<?= e(BASE_URL) ?>public/contributions/verify.php">Verify Contributions</a>
              <a class="<?= $__isActive('/contributions/manage.php') ? 'active' : '' ?>" href="<?= e(BASE_URL) ?>public/contributions/manage.php">All Contributions</a>
              <hr>
              <a class="<?= $__isActive('/expenses/verify.php') ? 'active' : '' ?>" href="<?= e(BASE_URL) ?>public/expenses/verify.php">Verify Expenses</a>
              <a class="<?= $__isActive('/expenses/manage.php') ? 'active' : '' ?>" href="<?= e(BASE_URL) ?>public/expenses/manage.php">All Expenses</a>
              <hr>
              <a class="<?= $__isActive('/allocations/add.php') ? 'active' : '' ?>" href="<?= e(BASE_URL) ?>public/allocations/add.php">Allocate Funds</a>
            <?php endif; ?>
          </div>
        </div>

        <div class="nav-dropdown">
          <button class="nav-drop-btn<?= $__participationActive ? ' is-active' : '' ?>" type="button" aria-expanded="false">
            Participation <?= $__chevronSvg ?>
          </button>
          <div class="nav-drop-menu">
            <a class="<?= $__isActive('/polls/') ? 'active' : '' ?>" href="<?= e(BASE_URL) ?>public/polls/list.php">Polls</a>
            <a class="<?= $__isActive('/announcements/') ? 'active' : '' ?>" href="<?= e(BASE_URL) ?>public/announcements/list.php">Announcements</a>
          </div>
        </div>

        <?php if ($__user['role'] === 'super_admin'): ?>
          <div class="nav-dropdown">
            <button class="nav-drop-btn<?= $__adminActive ? ' is-active' : '' ?>" type="button" aria-expanded="false">
              Admin <?= $__chevronSvg ?>
            </button>
            <div class="nav-drop-menu">
              <a class="<?= $__isActive('/users/') ? 'active' : '' ?>" href="<?= e(BASE_URL) ?>public/users/list.php">Manage Users</a>
              <a class="<?= $__isActive('/projects/manage.php') ? 'active' : '' ?>" href="<?= e(BASE_URL) ?>public/projects/manage.php">Manage Projects</a>
              <hr>
              <a class="<?= $__isActive('/loans/manage.php') ? 'active' : '' ?>" href="<?= e(BASE_URL) ?>public/loans/manage.php">Manage Loans</a>
              <a class="<?= $__isActive('/loans/verify_repayments.php') ? 'active' : '' ?>" href="<?= e(BASE_URL) ?>public/loans/verify_repayments.php">Verify Repayments</a>
              <a class="<?= $__isActive('/complaints/manage.php') ? 'active' : '' ?>" href="<?= e(BASE_URL) ?>public/complaints/manage.php">Manage Complaints</a>
              <hr>
              <a class="<?= $__isActive('/audit/') ? 'active' : '' ?>" href="<?= e(BASE_URL) ?>public/audit/list.php">Audit Log</a>
            </div>
          </div>
        <?php endif; ?>

        <div class="nav-dropdown">
          <button class="nav-drop-btn nav-user-btn" type="button" aria-expanded="false">
            <span class="pill">
              <?= e($__user['full_name']) ?>
              <span class="nav-user-role">· <?= e($__roleLabel) ?></span>
            </span>
          </button>
          <div class="nav-drop-menu nav-drop-right">
            <a class="<?= $__isActive('/profile.php') ? 'active' : '' ?>" href="<?= e(BASE_URL) ?>public/profile.php">
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <path d="M19 21v-2a4 4 0 0 0-4-4H9a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/>
              </svg>
              My Profile
            </a>
            <hr>
            <a href="<?= e(BASE_URL) ?>public/logout.php">
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" x2="9" y1="12" y2="12"/>
              </svg>
              Logout
            </a>
          </div>
        </div>
      </nav>
    <?php else: ?>
      <nav class="nav-links" id="mainNav">
        <a href="<?= e(BASE_URL) ?>public/login.php">Sign In</a>
        <a class="btn btn-primary btn-sm" href="<?= e(BASE_URL) ?>public/register.php">Register</a>
      </nav>
    <?php endif; ?>
  </div>
</header>

<main class="<?= !empty($__fullWidthMain) ? 'main-full' : 'container' ?>">
<?php if ($msg = flash('success')): ?>
  <div class="alert alert-success"><?= e($msg) ?></div>
<?php endif; ?>
<?php if ($msg = flash('error')): ?>
  <div class="alert alert-error"><?= e($msg) ?></div>
<?php endif; ?>
<?php if ($msg = flash('info')): ?>
  <div class="alert alert-info"><?= e($msg) ?></div>
<?php endif; ?>
