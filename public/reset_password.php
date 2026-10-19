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
    verify_csrf();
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

$pageTitle = 'Reset Password';
require __DIR__ . '/../includes/header.php';
?>
<div class="auth-wrap">
  <div class="brand-line">
    <h1>Reset your password</h1>
    <p>Choose a new password for your account</p>
  </div>

  <div class="card">
    <?php foreach ($errors as $err): ?>
      <div class="alert alert-error"><?= e($err) ?></div>
    <?php endforeach; ?>

    <?php if (DEBUG_MODE): ?>
      <div class="alert alert-info">
        <b>DEV MODE:</b> The reset link/token is written to
        <code>uploads/password_reset_dev.log</code>.
        Open that file to copy the token.
      </div>
    <?php endif; ?>

    <form method="post" novalidate>
      <input type="hidden" name="token" value="<?= e($token) ?>">
      <div class="form-group">
        <label>New password</label>
        <input class="form-control" type="password" name="password" minlength="8" required autofocus>
      </div>
      <div class="form-group">
        <label>Confirm new password</label>
        <input class="form-control" type="password" name="password_confirm" minlength="8" required>
      </div>
      <button type="submit" class="btn btn-primary btn-block">Reset password</button>
    </form>

    <p style="margin-top:16px; text-align:center; color:var(--text-dim); font-size:14px;">
      Don't have a reset link? <a href="<?= e(BASE_URL) ?>public/forgot_password.php">Request one</a>
    </p>
  </div>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
