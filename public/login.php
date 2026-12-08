<?php define('SKIP_CSRF', true); ?>
<?php
require_once __DIR__ . '/../includes/auth.php';

if (current_user()) {
    redirect(BASE_URL . 'public/dashboard.php');
}

$error = null;
$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email    = input('email', '');
    $password = input('password', '');

    $result = auth_login($email, $password);
    if ($result['ok']) {
        flash('success', 'Welcome back, ' . $result['user']['full_name'] . '!');
        redirect(BASE_URL . 'public/dashboard.php');
    } else {
        // If the user needs to verify their email, send them to OTP page
        if (!empty($result['needs_otp'])) {
            redirect(BASE_URL . 'public/verify_otp.php');
        }
        $error = $result['error'];
    }
}

$__fullWidthMain = true;
$pageTitle       = 'Login';
require __DIR__ . '/../includes/header.php';

$authAsideKicker = 'WELCOME BACK';
$authAsideTitle  = 'Your community finances, always transparent.';
$authAsideText   = 'Sign in to check your contributions, track project funding, vote on community polls, or manage micro-loan repayments.';
?>

<div class="auth-shell">
  <?php require __DIR__ . '/../includes/auth_aside.php'; ?>

  <section class="auth-panel">
    <div class="auth-card">
      <a class="auth-mobile-back" href="<?= e(BASE_URL) ?>public/landing.php">← Back to home</a>

      <div class="auth-tabs" role="tablist" aria-label="Authentication mode">
        <a class="auth-tab is-active" href="<?= e(BASE_URL) ?>public/login.php" aria-current="page">Sign In</a>
        <a class="auth-tab" href="<?= e(BASE_URL) ?>public/register.php">Create Account</a>
      </div>

      <div class="auth-head">
        <h1>Welcome back</h1>
        <p>Sign in to your community account</p>
      </div>

      <?php if ($error): ?>
        <div class="alert alert-error"><?= e($error) ?></div>
      <?php endif; ?>

      <form method="post" novalidate>
        <div class="form-group">
          <label for="loginEmail">Email</label>
          <div class="input-wrap">
            <span class="input-icon" aria-hidden="true">
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect width="20" height="16" x="2" y="4" rx="2"/><path d="m22 7-8.97 5.7a1.94 1.94 0 0 1-2.06 0L2 7"/></svg>
            </span>
            <input id="loginEmail" class="form-control" type="email" name="email"
                   placeholder="you@example.com" autocomplete="email"
                   value="<?= e($email) ?>" required autofocus>
          </div>
        </div>

        <div class="form-group">
          <label for="loginPassword">Password</label>
          <div class="input-wrap has-toggle">
            <span class="input-icon" aria-hidden="true">
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect width="18" height="11" x="3" y="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
            </span>
            <input id="loginPassword" class="form-control" type="password" name="password"
                   placeholder="Enter your password" autocomplete="current-password" required>
            <button type="button" class="pw-toggle" aria-label="Show password" title="Show/hide password">
              <svg class="eye-on" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M2 12s3-7 10-7 10 7 10 7-3 7-10 7-10-7-10-7Z"/><circle cx="12" cy="12" r="3"/></svg>
              <svg class="eye-off" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M9.88 9.88a3 3 0 1 0 4.24 4.24"/><path d="M10.73 5.08A10.43 10.43 0 0 1 12 5c7 0 10 7 10 7a13.16 13.16 0 0 1-1.67 2.68"/><path d="M6.61 6.61A13.526 13.526 0 0 0 2 12s3 7 10 7a9.74 9.74 0 0 0 5.39-1.61"/><line x1="2" x2="22" y1="2" y2="22"/></svg>
            </button>
          </div>
        </div>

        <div class="auth-meta-row">
          <a href="<?= e(BASE_URL) ?>public/forgot_password.php">Forgot your password?</a>
        </div>

        <button type="submit" class="btn btn-primary btn-block auth-submit">Sign in</button>
      </form>

      <p class="auth-foot">
        New here? <a href="<?= e(BASE_URL) ?>public/register.php">Create an account</a>
      </p>
    </div>
  </section>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
