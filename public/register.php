<?php define('SKIP_CSRF', true); ?>
<?php
require_once __DIR__ . '/../includes/auth.php';

// If already logged in, go to dashboard
if (current_user()) {
    redirect(BASE_URL . 'public/dashboard.php');
}

$errors = [];
$old = ['full_name' => '', 'email' => '', 'phone' => ''];



if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $old['full_name'] = input('full_name', '');
    $old['email']     = input('email', '');
    $old['phone']     = input('phone', '');

    $result = auth_register($_POST);

      if ($result['ok']) {
        // Generate OTP and store user id in session
        $code = generate_and_store_otp((int)$result['id']);
        app_send_email((string)$old['email'], 'Email verification code', "Your verification code is $code. It expires in 10 minutes.");
                require_once __DIR__ . '/../includes/notifications_repo.php';
        notify(
            (int)$result['id'],
            'Welcome to the community!',
            'Your account has been created. Please verify your email and wait for admin approval.'
        );
        notify_role(
            'super_admin',
            'New user registration',
            $old['full_name'] . ' (' . $old['email'] . ') registered and is awaiting email verification/admin approval.',
            BASE_URL . 'public/users/list.php'
        );
        start_session();
        $_SESSION['pending_otp_user_id'] = (int)$result['id'];
        flash('info', 'We have sent a 6-digit code. Please verify your email.');
        redirect(BASE_URL . 'public/verify_otp.php');
    } else {
        $errors[] = $result['error'];
    }
}

$pageTitle = 'Register';
require __DIR__ . '/../includes/header.php';
?>
<div class="auth-wrap">
  <p style="text-align:center; margin-bottom:12px;">
    <a href="<?= e(BASE_URL) ?>public/landing.php" style="color:var(--text-dim); font-size:13px;">
      ← Back to home
    </a>
  </p>
  <div class="brand-line">
    <h1>Create your account</h1>
    <p>Join the community savings platform</p>
  </div>

  <div class="card">
    <?php foreach ($errors as $err): ?>
      <div class="alert alert-error"><?= e($err) ?></div>
    <?php endforeach; ?>

    <form method="post" novalidate>
      <div class="form-group">
        <label>Full name</label>
        <input class="form-control" type="text" name="full_name"
               value="<?= e($old['full_name']) ?>" required autofocus>
      </div>
      <div class="form-group">
        <label>Email</label>
        <input class="form-control" type="email" name="email"
               value="<?= e($old['email']) ?>" required>
      </div>
      <div class="form-group">
        <label>Phone (optional)</label>
        <input class="form-control" type="text" name="phone"
               value="<?= e($old['phone']) ?>">
      </div>
      <div class="form-group">
        <label>Password</label>
        <input class="form-control" type="password" name="password" minlength="8" required>
        <div class="form-help">At least 8 characters.</div>
      </div>
      <div class="form-group">
        <label>Confirm password</label>
        <input class="form-control" type="password" name="password_confirm" required>
      </div>
      <button type="submit" class="btn btn-primary btn-block">Register</button>
    </form>

    <p style="margin-top:16px; text-align:center; color:var(--text-dim); font-size:14px;">
      Already registered? <a href="<?= e(BASE_URL) ?>public/login.php">Sign in</a>
    </p>
  </div>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>