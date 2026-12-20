<?php define('SKIP_CSRF', true); ?>
<?php
require_once __DIR__ . '/../includes/auth.php';

start_session();

$token = input('token', '');
if ($token === '') {
    flash('error', 'No reset token provided.');
    redirect(BASE_URL . 'public/forgot_password.php');
}

$errors = [];
$password = '';
$passwordConfirm = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $password        = input('password', '');
    $passwordConfirm = input('password_confirm', '');

    if ($password === '' || $passwordConfirm === '') {
        $errors[] = 'Please enter your new password and confirm it.';
    } elseif (strlen($password) < 8) {
        $errors[] = 'Password must be at least 8 characters.';
    } elseif ($password !== $passwordConfirm) {
        $errors[] = 'Passwords do not match.';
    } else {
        $result = auth_reset_password($token, $password);
        if ($result['ok']) {
            flash('success', 'Your password has been reset. You can now sign in.');
            redirect(BASE_URL . 'public/login.php');
        } else {
            $errors[] = $result['error'];
            // If the link is invalid/expired, stop showing the form
            if (strpos($result['error'], 'expired') !== false || strpos($result['error'], 'Invalid') !== false) {
                redirect(BASE_URL . 'public/forgot_password.php');
            }
        }
    }
}

$__fullWidthMain = true;
$pageTitle       = 'Reset Password';
require __DIR__ . '/../includes/header.php';

$authAsideKicker = 'ACCOUNT RECOVERY';
$authAsideTitle  = 'Set a strong new password.';
$authAsideText   = 'Choose a password with at least 8 characters to protect your community savings and loan records.';
$authBackHref    = BASE_URL . 'public/login.php';
$authBackLabel   = 'Back to sign in';
?>

<div class="auth-shell">
  <?php require __DIR__ . '/../includes/auth_aside.php'; ?>

  <section class="auth-panel">
    <div class="auth-card">
      <a class="auth-mobile-back" href="<?= e(BASE_URL) ?>public/login.php">← Back to sign in</a>

      <div class="auth-head">
        <h1>Reset your password</h1>
        <p>Choose a new password for your account</p>
      </div>

      <?php foreach ($errors as $err): ?>
        <div class="alert alert-error"><?= e($err) ?></div>
      <?php endforeach; ?>

      <form method="post" novalidate>
        <input type="hidden" name="token" value="<?= e($token) ?>">
        <div class="form-group">
          <label for="resetPw">New password</label>
          <div class="input-wrap has-toggle">
            <span class="input-icon" aria-hidden="true">
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect width="18" height="11" x="3" y="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
            </span>
            <input id="resetPw" class="form-control" type="password" name="password"
                   placeholder="Minimum 8 characters" minlength="8" autocomplete="new-password" required autofocus>
            <button type="button" class="pw-toggle" aria-label="Show password" title="Show/hide password">
              <svg class="eye-on" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M2 12s3-7 10-7 10 7 10 7-3 7-10 7-10-7-10-7Z"/><circle cx="12" cy="12" r="3"/></svg>
              <svg class="eye-off" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M9.88 9.88a3 3 0 1 0 4.24 4.24"/><path d="M10.73 5.08A10.43 10.43 0 0 1 12 5c7 0 10 7 10 7a13.16 13.16 0 0 1-1.67 2.68"/><path d="M6.61 6.61A13.526 13.526 0 0 0 2 12s3 7 10 7a9.74 9.74 0 0 0 5.39-1.61"/><line x1="2" x2="22" y1="2" y2="22"/></svg>
            </button>
          </div>
          <div class="form-help">At least 8 characters.</div>
        </div>

        <div class="form-group">
          <label for="resetPw2">Confirm new password</label>
          <div class="input-wrap has-toggle">
            <span class="input-icon" aria-hidden="true">
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10"/><path d="m9 12 2 2 4-4"/></svg>
            </span>
            <input id="resetPw2" class="form-control" type="password" name="password_confirm"
                   placeholder="Re-enter new password" minlength="8" autocomplete="new-password" required>
            <button type="button" class="pw-toggle" aria-label="Show password" title="Show/hide password">
              <svg class="eye-on" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M2 12s3-7 10-7 10 7 10 7-3 7-10 7-10-7-10-7Z"/><circle cx="12" cy="12" r="3"/></svg>
              <svg class="eye-off" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M9.88 9.88a3 3 0 1 0 4.24 4.24"/><path d="M10.73 5.08A10.43 10.43 0 0 1 12 5c7 0 10 7 10 7a13.16 13.16 0 0 1-1.67 2.68"/><path d="M6.61 6.61A13.526 13.526 0 0 0 2 12s3 7 10 7a9.74 9.74 0 0 0 5.39-1.61"/><line x1="2" x2="22" y1="2" y2="22"/></svg>
            </button>
          </div>
        </div>

        <button type="submit" class="btn btn-primary btn-block auth-submit">Reset password</button>
      </form>

      <p class="auth-foot">
        Don't have a reset link? <a href="<?= e(BASE_URL) ?>public/forgot_password.php">Request one</a>
      </p>
    </div>
  </section>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
