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

$__fullWidthMain = true;
$pageTitle       = 'Verify Email';
require __DIR__ . '/../includes/header.php';

$authAsideKicker = 'ACCOUNT SECURITY';
$authAsideTitle  = 'Confirm your email address.';
$authAsideText   = 'We verify every new member email before admin approval to keep community accounts and records trustworthy.';
$authBackHref    = BASE_URL . 'public/login.php';
$authBackLabel   = 'Back to sign in';
?>

<div class="auth-shell">
  <?php require __DIR__ . '/../includes/auth_aside.php'; ?>

  <section class="auth-panel">
    <div class="auth-card">
      <a class="auth-mobile-back" href="<?= e(BASE_URL) ?>public/login.php">← Back to sign in</a>

      <div class="auth-head">
        <h1>Verify your email</h1>
        <p>Enter the 6-digit code sent to <b><?= e($userRow['email']) ?></b></p>
      </div>

      <?php foreach ($errors as $err): ?>
        <div class="alert alert-error"><?= e($err) ?></div>
      <?php endforeach; ?>

      <form method="post" id="otpForm">
        <div class="form-group">
          <label for="otpInput">6-digit code</label>
          <input id="otpInput" class="form-control" type="text" name="otp" inputmode="numeric"
                 pattern="\d{6}" maxlength="6" autocomplete="one-time-code" required autofocus
                 style="letter-spacing:6px; font-size:20px; text-align:center;">
          <div class="otp-boxes" id="otpBoxes" style="display:none;" aria-label="6-digit verification code">
            <input type="text" class="otp-box" inputmode="numeric" maxlength="1" autocomplete="one-time-code" aria-label="Digit 1">
            <input type="text" class="otp-box" inputmode="numeric" maxlength="1" aria-label="Digit 2">
            <input type="text" class="otp-box" inputmode="numeric" maxlength="1" aria-label="Digit 3">
            <input type="text" class="otp-box" inputmode="numeric" maxlength="1" aria-label="Digit 4">
            <input type="text" class="otp-box" inputmode="numeric" maxlength="1" aria-label="Digit 5">
            <input type="text" class="otp-box" inputmode="numeric" maxlength="1" aria-label="Digit 6">
          </div>
          <div class="form-help">Tip: You can paste all 6 digits at once.</div>
        </div>
        <button class="btn btn-primary btn-block auth-submit" type="submit">Verify email</button>
      </form>

      <form method="post" class="auth-foot" style="border-top:1px solid var(--border);">
        <input type="hidden" name="action" value="resend">
        <span style="display:block; margin-bottom:10px;">Didn't receive a code?</span>
        <button class="btn btn-ghost btn-block" type="submit">Resend code</button>
      </form>
    </div>
  </section>
</div>

<script>
(function() {
  var hidden = document.getElementById('otpInput');
  var boxWrap = document.getElementById('otpBoxes');
  if (!hidden || !boxWrap) return;
  var boxes = Array.prototype.slice.call(boxWrap.querySelectorAll('.otp-box'));

  hidden.classList.add('otp-fallback-hidden');
  hidden.removeAttribute('autofocus');
  boxWrap.style.display = 'grid';
  boxes[0].focus();

  function sync() {
    hidden.value = boxes.map(function(b) { return b.value.replace(/\D/g, ''); }).join('');
  }

  boxes.forEach(function(box, idx) {
    box.addEventListener('input', function() {
      var digits = box.value.replace(/\D/g, '');
      if (digits.length > 1) {
        digits.slice(0, 6).split('').forEach(function(d, j) {
          if (boxes[j]) boxes[j].value = d;
        });
        sync();
        var nextIdx = Math.min(digits.length, 5);
        boxes[nextIdx].focus();
        return;
      }
      box.value = digits;
      sync();
      if (digits && idx < boxes.length - 1) {
        boxes[idx + 1].focus();
      }
    });

    box.addEventListener('keydown', function(e) {
      if (e.key === 'Backspace' && !box.value && idx > 0) {
        boxes[idx - 1].value = '';
        boxes[idx - 1].focus();
        sync();
      } else if (e.key === 'ArrowLeft' && idx > 0) {
        boxes[idx - 1].focus();
      } else if (e.key === 'ArrowRight' && idx < boxes.length - 1) {
        boxes[idx + 1].focus();
      }
    });

    box.addEventListener('paste', function(e) {
      var text = (e.clipboardData || window.clipboardData).getData('text') || '';
      var digits = text.replace(/\D/g, '').slice(0, 6);
      if (digits.length > 0) {
        e.preventDefault();
        digits.split('').forEach(function(d, j) {
          if (boxes[j]) boxes[j].value = d;
        });
        sync();
        boxes[Math.min(digits.length, 5)].focus();
      }
    });
  });
})();
</script>

<?php require __DIR__ . '/../includes/footer.php'; ?>
