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

$__initials = '';
if ($__user) {
    $__parts = preg_split('/\s+/', trim((string)$__user['full_name']));
    $__initials = strtoupper(substr($__parts[0] ?? 'U', 0, 1) . substr($__parts[1] ?? '', 0, 1));
}

$__reqPath = (string)($_SERVER['SCRIPT_NAME'] ?? $_SERVER['REQUEST_URI'] ?? '');
$__isActive = static function (string $suffix) use ($__reqPath): bool {
    return str_contains($__reqPath, $suffix);
};

$__navLink = static function (string $href, string $label, string $svgPath, bool $active = false): string {
    $cls = 'sidebar-nav-item' . ($active ? ' active' : '');
    return '<a class="' . $cls . '" href="' . e($href) . '" title="' . e($label) . '">'
         . '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $svgPath . '</svg>'
         . '<span class="sidebar-label">' . e($label) . '</span>'
         . '</a>';
};

// Crisp icon paths for sidebar navigation
$__ic = [
    'dashboard' => '<rect width="7" height="9" x="3" y="3" rx="1"/><rect width="7" height="5" x="14" y="3" rx="1"/><rect width="7" height="9" x="14" y="12" rx="1"/><rect width="7" height="5" x="3" y="16" rx="1"/>',
    'folder'    => '<path d="M20 20a2 2 0 0 0 2-2V8a2 2 0 0 0-2-2h-7.9a2 2 0 0 1-1.69-.9L9.6 3.9A2 2 0 0 0 7.93 3H4a2 2 0 0 0-2 2v13a2 2 0 0 0 2 2Z"/>',
    'gallery'   => '<rect width="18" height="18" x="3" y="3" rx="2" ry="2"/><circle cx="9" cy="9" r="2"/><path d="m21 15-3.086-3.086a2 2 0 0 0-2.828 0L6 21"/>',
    'activity'  => '<polyline points="22 12 18 12 15 21 9 3 6 12 2 12"/>',
    'wallet'    => '<path d="M19 7V4a1 1 0 0 0-1-1H5a2 2 0 0 0 0 4h15a1 1 0 0 1 1 1v4h-3a2 2 0 0 0 0 4h3a1 1 0 0 0 1-1v-2a1 1 0 0 0-1-1"/><path d="M3 5v14a2 2 0 0 0 2 2h15a1 1 0 0 0 1-1v-4"/>',
    'plus'      => '<circle cx="12" cy="12" r="10"/><path d="M8 12h8"/><path d="M12 8v8"/>',
    'list'      => '<line x1="8" x2="21" y1="6" y2="6"/><line x1="8" x2="21" y1="12" y2="12"/><line x1="8" x2="21" y1="18" y2="18"/><line x1="3" x2="3.01" y1="6" y2="6"/><line x1="3" x2="3.01" y1="12" y2="12"/><line x1="3" x2="3.01" y1="18" y2="18"/>',
    'check'     => '<path d="M9 11l3 3L22 4"/><path d="M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11"/>',
    'receipt'   => '<path d="M4 2v20l2-1 2 1 2-1 2 1 2-1 2 1 2-1 2 1V2l-2 1-2-1-2 1-2-1-2 1-2-1-2 1Z"/><path d="M8 7h8"/><path d="M8 11h8"/><path d="M8 15h5"/>',
    'card'      => '<rect width="20" height="14" x="2" y="5" rx="2"/><line x1="2" x2="22" y1="10" y2="10"/>',
    'dollar'    => '<path d="M12 2v20"/><path d="M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"/>',
    'msg'       => '<path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/>',
    'poll'      => '<path d="M18 20V10"/><path d="M12 20V4"/><path d="M6 20v-6"/>',
    'announce'  => '<path d="m3 11 18-5v12L3 14v-3z"/><path d="M11.6 16.8a3 3 0 1 1-5.8-1.6"/>',
    'users'     => '<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/>',
    'shield'    => '<path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10"/>',
    'clock'     => '<circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/>',
];

$pageTitle = $pageTitle ?? APP_NAME;
?><!doctype html>
<html lang="en" data-theme="light"<?= !empty($__htmlClass) ? ' class="' . e($__htmlClass) . '"' : '' ?>>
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
        if (localStorage.getItem('sc-sidebar') === 'collapsed') {
          document.documentElement.classList.add('sidebar-collapsed');
        }
      } catch (e) {}
    })();
  </script>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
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

<?php if ($__user): ?>
  <!-- ============ LOGGED-IN SIDEBAR APP SHELL ============ -->
  <div class="sidebar-backdrop" id="sidebarBackdrop"></div>
  <div class="app-shell">
    <aside class="app-sidebar" id="appSidebar" aria-label="Main navigation">
      <div class="sidebar-brand">
        <a class="brand" href="<?= e(BASE_URL) ?>public/dashboard.php">
          <span class="brand-dot"></span>
          <span class="sidebar-brand-text">Smart Community</span>
        </a>
      </div>

      <nav class="nav-links sidebar-nav" id="mainNav">
        <button type="button" class="sidebar-group-label" aria-expanded="false">Overview<span class="sidebar-group-chevron" aria-hidden="true">⌄</span></button>
        <?= $__navLink(BASE_URL . 'public/dashboard.php', 'Dashboard', $__ic['dashboard'], $__isActive('/dashboard.php')) ?>

        <button type="button" class="sidebar-group-label" aria-expanded="false">Community<span class="sidebar-group-chevron" aria-hidden="true">⌄</span></button>
        <?= $__navLink(BASE_URL . 'public/projects/list.php', 'Projects', $__ic['folder'], $__isActive('/projects/list.php') || $__isActive('/projects/view.php')) ?>
        <?php if ($__user['role'] === 'category_admin'): ?>
          <?= $__navLink(BASE_URL . 'public/projects/my.php', 'My Projects', $__ic['folder'], $__isActive('/projects/my.php')) ?>
        <?php endif; ?>
        <?= $__navLink(BASE_URL . 'public/gallery/list.php', 'Gallery', $__ic['gallery'], $__isActive('/gallery/')) ?>
        <?= $__navLink(BASE_URL . 'public/activity.php', 'Activity Feed', $__ic['activity'], $__isActive('/activity.php')) ?>

        <button type="button" class="sidebar-group-label" aria-expanded="false">Finance<span class="sidebar-group-chevron" aria-hidden="true">⌄</span></button>
        <?= $__navLink(BASE_URL . 'public/funds.php', 'Central Fund', $__ic['wallet'], $__isActive('/funds.php')) ?>
        <?= $__navLink(BASE_URL . 'public/contributions/add.php', 'Make Contribution', $__ic['plus'], $__isActive('/contributions/add.php')) ?>
        <?= $__navLink(BASE_URL . 'public/contributions/list.php', 'My Contributions', $__ic['list'], $__isActive('/contributions/list.php')) ?>

        <?php if ($__user['role'] === 'member'): ?>
          <?= $__navLink(BASE_URL . 'public/loans/apply.php', 'Apply for Loan', $__ic['card'], $__isActive('/loans/apply.php')) ?>
          <?= $__navLink(BASE_URL . 'public/loans/list.php', 'My Loans', $__ic['dollar'], $__isActive('/loans/list.php') || $__isActive('/loans/view.php') || $__isActive('/loans/guarantor.php')) ?>
          <?= $__navLink(BASE_URL . 'public/complaints/new.php', 'Submit Complaint', $__ic['msg'], $__isActive('/complaints/new.php')) ?>
          <?= $__navLink(BASE_URL . 'public/complaints/my.php', 'My Complaints', $__ic['list'], $__isActive('/complaints/my.php')) ?>
        <?php elseif ($__user['role'] === 'category_admin'): ?>
          <?= $__navLink(BASE_URL . 'public/allocations/my.php', 'Project Allocations', $__ic['dollar'], $__isActive('/allocations/my.php')) ?>
          <?= $__navLink(BASE_URL . 'public/contributions/verify.php', 'Verify Contributions', $__ic['check'], $__isActive('/contributions/verify.php')) ?>
          <?= $__navLink(BASE_URL . 'public/contributions/history.php', 'Contribution History', $__ic['clock'], $__isActive('/contributions/history.php')) ?>
          <?= $__navLink(BASE_URL . 'public/expenses/add.php', 'Submit Expense', $__ic['receipt'], $__isActive('/expenses/add.php')) ?>
          <?= $__navLink(BASE_URL . 'public/expenses/list.php', 'My Expenses', $__ic['list'], $__isActive('/expenses/list.php')) ?>
          <?= $__navLink(BASE_URL . 'public/loans/apply.php', 'Apply for Loan', $__ic['card'], $__isActive('/loans/apply.php')) ?>
          <?= $__navLink(BASE_URL . 'public/loans/list.php', 'My Loans & Guarantor Requests', $__ic['dollar'], $__isActive('/loans/list.php') || $__isActive('/loans/view.php') || $__isActive('/loans/guarantor.php')) ?>
          <?= $__navLink(BASE_URL . 'public/complaints/new.php', 'Submit Complaint', $__ic['msg'], $__isActive('/complaints/new.php')) ?>
          <?= $__navLink(BASE_URL . 'public/complaints/my.php', 'My Complaints', $__ic['list'], $__isActive('/complaints/my.php')) ?>
        <?php elseif ($__user['role'] === 'super_admin'): ?>
          <?= $__navLink(BASE_URL . 'public/contributions/verify.php', 'Verify Contributions', $__ic['check'], $__isActive('/contributions/verify.php')) ?>
          <?= $__navLink(BASE_URL . 'public/contributions/manage.php', 'All Contributions', $__ic['list'], $__isActive('/contributions/manage.php')) ?>
          <?= $__navLink(BASE_URL . 'public/expenses/verify.php', 'Verify Expenses', $__ic['check'], $__isActive('/expenses/verify.php')) ?>
          <?= $__navLink(BASE_URL . 'public/expenses/manage.php', 'All Expenses', $__ic['receipt'], $__isActive('/expenses/manage.php')) ?>
          <?= $__navLink(BASE_URL . 'public/allocations/add.php', 'Allocate Funds', $__ic['dollar'], $__isActive('/allocations/add.php')) ?>
          <?= $__navLink(BASE_URL . 'public/financial_insights.php', 'Financial Insights', $__ic['activity'], $__isActive('/financial_insights.php')) ?>
        <?php endif; ?>

        <button type="button" class="sidebar-group-label" aria-expanded="false">Participation<span class="sidebar-group-chevron" aria-hidden="true">⌄</span></button>
        <?= $__navLink(BASE_URL . 'public/polls/list.php', 'Polls', $__ic['poll'], $__isActive('/polls/')) ?>
        <?= $__navLink(BASE_URL . 'public/announcements/list.php', 'Announcements', $__ic['announce'], $__isActive('/announcements/')) ?>

        <?php if ($__user['role'] === 'super_admin'): ?>
          <button type="button" class="sidebar-group-label" aria-expanded="false">Admin<span class="sidebar-group-chevron" aria-hidden="true">⌄</span></button>
          <?= $__navLink(BASE_URL . 'public/users/list.php', 'Manage Users', $__ic['users'], $__isActive('/users/')) ?>
          <?= $__navLink(BASE_URL . 'public/projects/manage.php', 'Manage Projects', $__ic['folder'], $__isActive('/projects/manage.php') || $__isActive('/projects/edit.php') || $__isActive('/projects/settle.php')) ?>
          <?= $__navLink(BASE_URL . 'public/loans/manage.php', 'Manage Loans', $__ic['card'], $__isActive('/loans/manage.php') || $__isActive('/loans/evaluate.php')) ?>
          <?= $__navLink(BASE_URL . 'public/loans/verify_repayments.php', 'Verify Repayments', $__ic['check'], $__isActive('/loans/verify_repayments.php')) ?>
          <?= $__navLink(BASE_URL . 'public/complaints/manage.php', 'Manage Complaints', $__ic['msg'], $__isActive('/complaints/manage.php')) ?>
          <?= $__navLink(BASE_URL . 'public/audit/list.php', 'Audit Log', $__ic['shield'], $__isActive('/audit/')) ?>
        <?php endif; ?>
      </nav>

      <div class="sidebar-foot">
        <a class="sidebar-user" href="<?= e(BASE_URL) ?>public/profile.php" title="My Profile">
          <span class="sidebar-avatar"><?= e($__initials) ?></span>
          <div class="sidebar-user-meta">
            <div class="sidebar-user-name"><?= e($__user['full_name']) ?></div>
            <div class="sidebar-user-role"><?= e($__roleLabel) ?></div>
          </div>
        </a>
      </div>
    </aside>

    <div class="app-main-wrap">
      <header class="app-topbar">
        <div class="topbar-left">
          <button type="button" class="icon-btn mobile-menu-btn" id="sidebarMobileToggle"
                  aria-label="Open navigation menu" aria-expanded="false">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
              <line x1="4" x2="20" y1="6" y2="6"/><line x1="4" x2="20" y1="12" y2="12"/><line x1="4" x2="20" y1="18" y2="18"/>
            </svg>
          </button>

          <button type="button" class="icon-btn desktop-collapse-btn" id="sidebarCollapseToggle"
                  aria-label="Collapse or expand sidebar" title="Collapse sidebar">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
              <rect width="18" height="18" x="3" y="3" rx="2"/><path d="M9 3v18"/>
            </svg>
          </button>

          <div class="topbar-title"><?= e($pageTitle) ?></div>
        </div>

        <div class="topbar-right">
          <button type="button" class="icon-btn theme-toggle" id="themeToggle"
                  aria-label="Toggle light or dark theme" title="Switch theme">
            <svg class="icon-sun" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
              <circle cx="12" cy="12" r="4"/><path d="M12 2v2"/><path d="M12 20v2"/><path d="m4.93 4.93 1.41 1.41"/><path d="m17.66 17.66 1.41 1.41"/><path d="M2 12h2"/><path d="M20 12h2"/><path d="m6.34 17.66-1.41 1.41"/><path d="m19.07 4.93-1.41 1.41"/>
            </svg>
            <svg class="icon-moon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
              <path d="M12 3a6 6 0 0 0 9 9 9 9 0 1 1-9-9Z"/>
            </svg>
          </button>

          <a href="<?= e(BASE_URL) ?>public/notifications.php" class="nav-bell" title="Notifications" aria-label="Notifications">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
              <path d="M6 8a6 6 0 0 1 12 0c0 7 3 9 3 9H3s3-2 3-9"/><path d="M10.3 21a1.94 1.94 0 0 0 3.4 0"/>
            </svg>
            <?php if ($__unread > 0): ?>
              <span class="nav-bell-badge"><?= $__unread ?></span>
            <?php endif; ?>
          </a>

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
        </div>
      </header>

      <main class="app-content">
        <?php if ($msg = flash('success')): ?>
          <div class="alert alert-success"><?= e($msg) ?></div>
        <?php endif; ?>
        <?php if ($msg = flash('error')): ?>
          <div class="alert alert-error"><?= e($msg) ?></div>
        <?php endif; ?>
        <?php if ($msg = flash('info')): ?>
          <div class="alert alert-info"><?= e($msg) ?></div>
        <?php endif; ?>

<?php else: ?>
  <!-- ============ PUBLIC / GUEST TOP HEADER ============ -->
  <header class="app-header">
    <div class="container nav">
      <a class="brand" href="<?= e(BASE_URL) ?>public/landing.php">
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

        <button type="button" class="icon-btn nav-toggle" id="navToggle"
                aria-label="Toggle navigation menu" aria-expanded="false" aria-controls="mainNav">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <line x1="4" x2="20" y1="6" y2="6"/><line x1="4" x2="20" y1="12" y2="12"/><line x1="4" x2="20" y1="18" y2="18"/>
          </svg>
        </button>
      </div>

      <nav class="nav-links" id="mainNav">
        <a href="<?= e(BASE_URL) ?>public/login.php">Sign In</a>
        <a class="btn btn-primary btn-sm" href="<?= e(BASE_URL) ?>public/register.php">Register</a>
      </nav>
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
<?php endif; ?>
