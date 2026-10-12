<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/users_repo.php';
require_once __DIR__ . '/../includes/audit.php';

$user = require_login();

// Reload fresh user row from DB
$me = users_find((int)$user['id']);
if (!$me) {
    auth_logout();
    redirect(BASE_URL . 'public/login.php');
}

$tab = $_GET['tab'] ?? 'info';   // 'info' or 'password'

$errors   = [];
$success  = null;

// ---------- POST handling ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = input('action', '');

    // Update profile info
    if ($action === 'update_info') {
        $fullName = trim(input('full_name', ''));
        $phone    = trim(input('phone', ''));

        if ($fullName === '') $errors[] = 'Full name is required.';
        if (mb_strlen($fullName) > 100) $errors[] = 'Full name too long.';
        if ($phone !== '' && !preg_match('/^[0-9+\-\s()]{5,20}$/', $phone)) {
            $errors[] = 'Phone number looks invalid.';
        }

        if (!$errors) {
            $stmt = db()->prepare(
                'UPDATE users SET full_name = ?, phone = ? WHERE id = ?'
            );
            $stmt->execute([$fullName, $phone ?: null, (int)$me['id']]);

            // Refresh session name
            $_SESSION['user']['full_name'] = $fullName;

            audit('user.profile_update', 'user', (int)$me['id']);
            flash('success', 'Profile updated.');
            redirect(BASE_URL . 'public/profile.php');
        }
        $tab = 'info';

    // Change password
    } elseif ($action === 'change_password') {
        $current  = input('current_password', '');
        $new      = input('new_password', '');
        $confirm  = input('confirm_password', '');

        if ($current === '' || $new === '' || $confirm === '') {
            $errors[] = 'All password fields are required.';
        }
        if (!$errors && !password_verify($current, $me['password_hash'])) {
            $errors[] = 'Current password is incorrect.';
        }
        if (!$errors && strlen($new) < 8) {
            $errors[] = 'New password must be at least 8 characters.';
        }
        if (!$errors && $new !== $confirm) {
            $errors[] = 'New password and confirmation do not match.';
        }

        if (!$errors) {
            $hash = password_hash($new, PASSWORD_BCRYPT);
            db()->prepare('UPDATE users SET password_hash = ? WHERE id = ?')
                ->execute([$hash, (int)$me['id']]);

            audit('user.password_change', 'user', (int)$me['id']);
            flash('success', 'Password changed successfully.');
            redirect(BASE_URL . 'public/profile.php');
        }
        $tab = 'password';
    }
}

// Optional: personal stats
$myStats = null;
if ($me['role'] === 'member') {
    require_once __DIR__ . '/../includes/contributions_repo.php';
    require_once __DIR__ . '/../includes/loans_repo.php';
    $myStats = [
        'contrib_total' => member_contribution_totals((int)$me['id']),
        'loans'         => loans_all([
            'member_id' => (int)$me['id'],
            'status'    => ['under_review','approved','disbursed','repaying'],
        ]),
    ];
}

$pageTitle = 'My Profile';
require __DIR__ . '/../includes/header.php';
?>
<h1>My Profile</h1>

<!-- Account summary card -->
<div class="card">
  <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:12px;">
    <div>
      <div style="font-size:22px; font-weight:700;"><?= e($me['full_name']) ?></div>
      <div style="color:var(--text-dim); font-size:13px; margin-top:4px;">
        <?= e($me['email']) ?> ·
        <span class="pill"><?= e(str_replace('_',' ', $me['role'])) ?></span>
        · Member since <?= e(date('d M Y', strtotime($me['created_at']))) ?>
      </div>
    </div>
    <div style="text-align:right; font-size:12px; color:var(--text-dim);">
      Status: <b style="color:var(--success);"><?= e($me['status']) ?></b><br>
      Email verified: <b style="color:var(--success);"><?= $me['email_verified'] ? 'Yes' : 'No' ?></b>
    </div>
  </div>
</div>

<?php if ($myStats): ?>
  <div class="grid" style="margin:20px 0;">
    <div class="stat">
      <div class="label">My Contributions (verified)</div>
      <div class="value" style="color:var(--success);"><?= money($myStats['contrib_total']['verified']) ?></div>
    </div>
    <div class="stat">
      <div class="label">Pending Verification</div>
      <div class="value" style="color:var(--warning);"><?= money($myStats['contrib_total']['pending']) ?></div>
    </div>
    <div class="stat">
      <div class="label">Active Loans</div>
      <div class="value"><?= count($myStats['loans']) ?></div>
    </div>
  </div>
<?php endif; ?>

<!-- Tabs -->
<div style="display:flex; gap:8px; margin:24px 0 16px;">
  <a class="btn <?= $tab === 'info' ? 'btn-primary' : 'btn-ghost' ?>" href="?tab=info">Edit Info</a>
  <a class="btn <?= $tab === 'password' ? 'btn-primary' : 'btn-ghost' ?>" href="?tab=password">Change Password</a>
</div>

<?php foreach ($errors as $err): ?>
  <div class="alert alert-error"><?= e($err) ?></div>
<?php endforeach; ?>

<!-- Info tab -->
<?php if ($tab === 'info'): ?>
  <div class="card">
    <h2 style="margin-top:0;">Edit Info</h2>
    <form method="post">
      <input type="hidden" name="action" value="update_info">

      <div class="form-group">
        <label>Full name</label>
        <input class="form-control" type="text" name="full_name"
               value="<?= e($me['full_name']) ?>" required maxlength="100">
      </div>

      <div class="form-group">
        <label>Email (read-only)</label>
        <input class="form-control" type="email" value="<?= e($me['email']) ?>" disabled>
        <div class="form-help">Email cannot be changed after registration.</div>
      </div>

      <div class="form-group">
        <label>Phone</label>
        <input class="form-control" type="text" name="phone"
               value="<?= e($me['phone'] ?? '') ?>" maxlength="20">
      </div>

      <div class="form-group">
        <label>CNIC (read-only)</label>
        <input class="form-control" type="text"
               value="<?= e($me['cnic'] ?? '— not provided —') ?>" disabled>
      </div>

      <button class="btn btn-primary" type="submit">Save changes</button>
    </form>
  </div>
<?php endif; ?>

<!-- Password tab -->
<?php if ($tab === 'password'): ?>
  <div class="card">
    <h2 style="margin-top:0;">Change Password</h2>
    <p style="color:var(--text-dim); font-size:13px; margin-top:0;">
      You will need your current password to set a new one.
    </p>
    <form method="post">
      <input type="hidden" name="action" value="change_password">

      <div class="form-group">
        <label>Current password</label>
        <input class="form-control" type="password" name="current_password" required>
      </div>

      <div class="form-group">
        <label>New password</label>
        <input class="form-control" type="password" name="new_password"
               required minlength="8">
        <div class="form-help">At least 8 characters.</div>
      </div>

      <div class="form-group">
        <label>Confirm new password</label>
        <input class="form-control" type="password" name="confirm_password" required>
      </div>

      <button class="btn btn-primary" type="submit">Change password</button>
    </form>
  </div>
<?php endif; ?>

<?php require __DIR__ . '/../includes/footer.php'; ?>