<?php define('SKIP_CSRF', true); ?>
<?php

require_once __DIR__ . '/../includes/auth.php';

start_session();

$userId = $_SESSION['pending_otp_user_id'] ?? 0;
if (!$userId) {
    flash('error', 'No pending verification. Please register or log in.');
    redirect(BASE_URL . 'public/login.php');
}

// Look up the user
$stmt = db()->prepare('SELECT id, email, email_verified FROM users WHERE id = ? LIMIT 1');
$stmt->execute([$userId]);
$userRow = $stmt->fetch();

if (!$userRow) {
    unset($_SESSION['pending_otp_user_id']);
    flash('error', 'User not found.');
    redirect(BASE_URL . 'public/register.php');
}
if ((int)$userRow['email_verified'] === 1) {
    unset($_SESSION['pending_otp_user_id']);
    flash('info', 'Email already verified. Please log in.');
    redirect(BASE_URL . 'public/login.php');
}

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $ip = (string)($_SERVER['REMOTE_ADDR'] ?? 'unknown');
    if (input('action') === 'resend') {
        // Resend ONLY — never fall through into OTP verification
        $resendKey   = 'otp-resend:' . $userId;
        $resendIpKey = 'otp-resend-ip:' . $ip;
        if (!auth_rate_consume_many([[$resendKey, 3, 900], [$resendIpKey, 10, 900]])) {
            $errors[] = 'Too many resend requests. Try again in 15 minutes.';
        } else {
            $code = generate_and_store_otp($userId);
            app_send_email((string)$userRow['email'], 'Email verification code', "Your verification code is $code. It expires in 10 minutes.");
            flash('info', 'If delivery is configured, a new code has been sent.');
            redirect(BASE_URL . 'public/verify_otp.php');
        }
    } else {
        // Verify
        $otp = input('otp', '');
        $attemptKey = 'otp-verify:' . $userId;
        if (!auth_rate_consume_many([[$attemptKey, 5, 900]])) {
            db()->prepare('UPDATE users SET otp_code = NULL, otp_expires_at = NULL WHERE id = ?')->execute([$userId]);
            $errors[] = 'Too many incorrect codes. Request a new code.';
        } elseif (!preg_match('/^\d{6}$/', $otp)) {
            if (!auth_rate_check($attemptKey, 5, 900)) {
                db()->prepare('UPDATE users SET otp_code = NULL, otp_expires_at = NULL WHERE id = ?')->execute([$userId]);
            }
            $errors[] = 'Please enter the 6-digit code.';
        } elseif (verify_otp($userId, $otp)) {
            auth_rate_clear($attemptKey);
            unset($_SESSION['pending_otp_user_id']);
            flash('success', 'Email verified! Your account is now awaiting admin approval.');
            redirect(BASE_URL . 'public/login.php');
        } else {
            if (!auth_rate_check($attemptKey, 5, 900)) {
                db()->prepare('UPDATE users SET otp_code = NULL, otp_expires_at = NULL WHERE id = ?')->execute([$userId]);
            }
            $errors[] = 'Invalid or expired code. Try again or resend.';
        }
    }
}

$pageTitle = 'Verify Email';
require __DIR__ . '/../includes/header.php';
?>
<div class="auth-wrap">
  <div class="brand-line">
    <h1>Verify your email</h1>
    <p>Enter the 6-digit code sent to <b><?= e($userRow['email']) ?></b></p>
  </div>

  <div class="card">
    <?php foreach ($errors as $err): ?>
      <div class="alert alert-error"><?= e($err) ?></div>
    <?php endforeach; ?>


    <form method="post">
      <div class="form-group">
        <label>6-digit code</label>
        <input class="form-control" type="text" name="otp" inputmode="numeric"
               pattern="\d{6}" maxlength="6" required autofocus
               style="letter-spacing:6px; font-size:20px; text-align:center;">
      </div>
      <button class="btn btn-primary btn-block" type="submit">Verify</button>
    </form>

    <form method="post" style="margin-top:14px; text-align:center;">
      <input type="hidden" name="action" value="resend">
      <button class="btn btn-ghost" type="submit">Resend code</button>
    </form>
  </div>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>