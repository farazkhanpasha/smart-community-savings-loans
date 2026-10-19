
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

$pageTitle = 'Login';
require __DIR__ . '/../includes/header.php';
?>
<div class="auth-wrap">
  <p style="text-align:center; margin-bottom:12px;">
    <a href="<?= e(BASE_URL) ?>public/landing.php" style="color:var(--text-dim); font-size:13px;">
      ← Back to home
    </a>
  </p>
  <div class="brand-line">
    <h1>Welcome back</h1>
    <p>Sign in to your community account</p>
  </div>

  <div class="card">
    <?php if ($error): ?>
      <div class="alert alert-error"><?= e($error) ?></div>
    <?php endif; ?>

    <form method="post" novalidate>
      <div class="form-group">
        <label>Email</label>
        <input class="form-control" type="email" name="email"
               value="<?= e($email) ?>" required autofocus>
      </div>
      <div class="form-group">
        <label>Password</label>
        <input class="form-control" type="password" name="password" required>
      </div>
      <button type="submit" class="btn btn-primary btn-block">Sign in</button>
    </form>

    <p style="margin-top:10px; text-align:center; color:var(--text-dim); font-size:14px;">
      <a href="<?= e(BASE_URL) ?>public/forgot_password.php">Forgot your password?</a>
    </p>
    <p style="margin-top:6px; text-align:center; color:var(--text-dim); font-size:14px;">
      New here? <a href="<?= e(BASE_URL) ?>public/register.php">Create an account</a>
    </p>
  </div>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>