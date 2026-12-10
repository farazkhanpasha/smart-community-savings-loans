<?php define('SKIP_CSRF', true); ?>
<?php
require_once __DIR__ . '/../includes/auth.php';

// If already logged in, go to dashboard
if (current_user()) {
    redirect(BASE_URL . 'public/dashboard.php');
}

$message = null;
$email   = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = strtolower(trim(input('email', '')));
    $ip = (string)($_SERVER['REMOTE_ADDR'] ?? 'unknown');
    $emailKey = 'reset-email:' . $email; $ipKey = 'reset-ip:' . $ip;
    // Reserve both limits atomically so concurrent requests cannot bypass them.
    if (!auth_rate_consume_many([[$emailKey, 5, 900], [$ipKey, 10, 900]])) {
        $message = 'If an account exists for that email, a password reset link has been sent.';
    } else {
        $result = auth_request_password_reset($email);
        if ($result['ok']) {
            // Always show a generic success message to prevent email enumeration.
            $message = 'If an account exists for that email, a password reset link has been sent.';
            $email = '';
        } else {
            $message = $result['error'];
        }
    }
}

$__fullWidthMain = true;
$pageTitle       = 'Forgot Password';
require __DIR__ . '/../includes/header.php';

$authAsideKicker = 'ACCOUNT RECOVERY';
$authAsideTitle  = 'Recover access safely and quickly.';
$authAsideText   = 'Enter your registered email address and we will send a time-limited, single-use password reset link.';
$authBackHref    = BASE_URL . 'public/login.php';
$authBackLabel   = 'Back to sign in';
?>

<div class="auth-shell">
  <?php require __DIR__ . '/../includes/auth_aside.php'; ?>

  <section class="auth-panel">
    <div class="auth-card">
      <a class="auth-mobile-back" href="<?= e(BASE_URL) ?>public/login.php">← Back to sign in</a>

      <div class="auth-head">
        <h1>Forgot password</h1>
        <p>Enter your email to receive a reset link</p>
      </div>

      <?php if ($message): ?>
        <div class="alert alert-info"><?= e($message) ?></div>
      <?php endif; ?>

      <form method="post" novalidate>
        <div class="form-group">
          <label for="forgotEmail">Email address</label>
          <div class="input-wrap">
            <span class="input-icon" aria-hidden="true">
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect width="20" height="16" x="2" y="4" rx="2"/><path d="m22 7-8.97 5.7a1.94 1.94 0 0 1-2.06 0L2 7"/></svg>
            </span>
            <input id="forgotEmail" class="form-control" type="email" name="email"
                   placeholder="you@example.com" autocomplete="email"
                   value="<?= e($email) ?>" required autofocus>
          </div>
        </div>
        <button type="submit" class="btn btn-primary btn-block auth-submit">Send reset link</button>
      </form>

      <p class="auth-foot">
        Remember your password? <a href="<?= e(BASE_URL) ?>public/login.php">Sign in</a>
      </p>
    </div>
  </section>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
