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
    if (!auth_rate_check($emailKey, 5, 900) || !auth_rate_check($ipKey, 10, 900)) {
        $message = 'If an account exists for that email, a password reset link has been sent.';
    } else {
        auth_rate_fail($emailKey, 5, 900); auth_rate_fail($ipKey, 10, 900);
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

$pageTitle = 'Forgot Password';
require __DIR__ . '/../includes/header.php';
?>
<div class="auth-wrap">
  <p style="text-align:center; margin-bottom:12px;">
    <a href="<?= e(BASE_URL) ?>public/login.php" style="color:var(--text-dim); font-size:13px;">
      ← Back to sign in
    </a>
  </p>
  <div class="brand-line">
    <h1>Forgot password</h1>
    <p>Enter your email to reset your password</p>
  </div>

  <div class="card">
    <?php if ($message): ?>
      <div class="alert alert-info"><?= e($message) ?></div>
    <?php endif; ?>

    <form method="post" novalidate>
      <div class="form-group">
        <label>Email address</label>
        <input class="form-control" type="email" name="email"
               value="<?= e($email) ?>" required autofocus>
      </div>
      <button type="submit" class="btn btn-primary btn-block">Send reset link</button>
    </form>

    <p style="margin-top:16px; text-align:center; color:var(--text-dim); font-size:14px;">
      Remember your password? <a href="<?= e(BASE_URL) ?>public/login.php">Sign in</a>
    </p>
  </div>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
