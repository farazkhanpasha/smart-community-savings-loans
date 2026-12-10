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

$__fullWidthMain = true;
$pageTitle       = 'Register';
require __DIR__ . '/../includes/header.php';

$authAsideKicker = 'JOIN THE COMMUNITY';
$authAsideTitle  = 'Build collective savings and support local growth.';
$authAsideText   = 'Register in under a minute. Verify your email via OTP, get approved by a community admin, and start contributing transparently.';
?>

<div class="auth-shell">
  <?php require __DIR__ . '/../includes/auth_aside.php'; ?>

  <section class="auth-panel">
    <div class="auth-card">
      <a class="auth-mobile-back" href="<?= e(BASE_URL) ?>public/landing.php">← Back to home</a>

      <div class="auth-tabs" role="tablist" aria-label="Authentication mode">
        <a class="auth-tab" href="<?= e(BASE_URL) ?>public/login.php">Sign In</a>
        <a class="auth-tab is-active" href="<?= e(BASE_URL) ?>public/register.php" aria-current="page">Create Account</a>
      </div>

      <div class="auth-head">
        <h1>Create your account</h1>
        <p>Join the community savings platform</p>
      </div>

      <?php foreach ($errors as $err): ?>
        <div class="alert alert-error"><?= e($err) ?></div>
      <?php endforeach; ?>

      <form method="post" novalidate>
        <div class="form-row-2">
          <div class="form-group">
            <label for="regName">Full name</label>
            <div class="input-wrap">
              <span class="input-icon" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M19 21v-2a4 4 0 0 0-4-4H9a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
              </span>
              <input id="regName" class="form-control" type="text" name="full_name"
                     placeholder="Full name" autocomplete="name"
                     value="<?= e($old['full_name']) ?>" required autofocus>
            </div>
          </div>

          <div class="form-group">
            <label for="regPhone">Phone (optional)</label>
            <div class="input-wrap">
              <span class="input-icon" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72 12.84 12.84 0 0 0 .7 2.81 2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45 12.84 12.84 0 0 0 2.81.7A2 2 0 0 1 22 16.92z"/></svg>
              </span>
              <input id="regPhone" class="form-control" type="text" name="phone"
                     placeholder="03XX-XXXXXXX" autocomplete="tel"
                     value="<?= e($old['phone']) ?>">
            </div>
          </div>
        </div>

        <div class="form-group">
          <label for="regEmail">Email</label>
          <div class="input-wrap">
            <span class="input-icon" aria-hidden="true">
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect width="20" height="16" x="2" y="4" rx="2"/><path d="m22 7-8.97 5.7a1.94 1.94 0 0 1-2.06 0L2 7"/></svg>
            </span>
            <input id="regEmail" class="form-control" type="email" name="email"
                   placeholder="you@example.com" autocomplete="email"
                   value="<?= e($old['email']) ?>" required>
          </div>
        </div>

        <div class="form-group">
          <label for="regPassword">Password</label>
          <div class="input-wrap has-toggle">
            <span class="input-icon" aria-hidden="true">
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect width="18" height="11" x="3" y="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
            </span>
            <input id="regPassword" class="form-control" type="password" name="password"
                   placeholder="Minimum 8 characters" minlength="8" autocomplete="new-password" required>
            <button type="button" class="pw-toggle" aria-label="Show password" title="Show/hide password">
              <svg class="eye-on" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M2 12s3-7 10-7 10 7 10 7-3 7-10 7-10-7-10-7Z"/><circle cx="12" cy="12" r="3"/></svg>
              <svg class="eye-off" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M9.88 9.88a3 3 0 1 0 4.24 4.24"/><path d="M10.73 5.08A10.43 10.43 0 0 1 12 5c7 0 10 7 10 7a13.16 13.16 0 0 1-1.67 2.68"/><path d="M6.61 6.61A13.526 13.526 0 0 0 2 12s3 7 10 7a9.74 9.74 0 0 0 5.39-1.61"/><line x1="2" x2="22" y1="2" y2="22"/></svg>
            </button>
          </div>
          <div class="pw-meter" aria-hidden="true"><div class="pw-meter-fill" id="pwMeterFill"></div></div>
          <div class="pw-feedback">
            <span>At least 8 characters</span>
            <span id="pwStrengthLabel"></span>
          </div>
        </div>

        <div class="form-group">
          <label for="regPasswordConfirm">Confirm password</label>
          <div class="input-wrap has-toggle">
            <span class="input-icon" aria-hidden="true">
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10"/><path d="m9 12 2 2 4-4"/></svg>
            </span>
            <input id="regPasswordConfirm" class="form-control" type="password" name="password_confirm"
                   placeholder="Re-enter password" autocomplete="new-password" required>
            <button type="button" class="pw-toggle" aria-label="Show password" title="Show/hide password">
              <svg class="eye-on" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M2 12s3-7 10-7 10 7 10 7-3 7-10 7-10-7-10-7Z"/><circle cx="12" cy="12" r="3"/></svg>
              <svg class="eye-off" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M9.88 9.88a3 3 0 1 0 4.24 4.24"/><path d="M10.73 5.08A10.43 10.43 0 0 1 12 5c7 0 10 7 10 7a13.16 13.16 0 0 1-1.67 2.68"/><path d="M6.61 6.61A13.526 13.526 0 0 0 2 12s3 7 10 7a9.74 9.74 0 0 0 5.39-1.61"/><line x1="2" x2="22" y1="2" y2="22"/></svg>
            </button>
          </div>
          <div class="pw-match-hint" id="pwMatchHint"></div>
        </div>

        <button type="submit" class="btn btn-primary btn-block auth-submit">Register</button>
      </form>

      <p class="auth-foot">
        Already registered? <a href="<?= e(BASE_URL) ?>public/login.php">Sign in</a>
      </p>
    </div>
  </section>
</div>

<script>
(function() {
  var pw = document.getElementById('regPassword');
  var pw2 = document.getElementById('regPasswordConfirm');
  var fill = document.getElementById('pwMeterFill');
  var label = document.getElementById('pwStrengthLabel');
  var match = document.getElementById('pwMatchHint');

  function updateStrength() {
    var v = pw ? pw.value : '';
    if (!v) {
      fill.style.width = '0';
      label.textContent = '';
      return;
    }
    var score = 0;
    if (v.length >= 8) score++;
    if (v.length >= 12) score++;
    if (/[A-Z]/.test(v) && /[a-z]/.test(v)) score++;
    if (/\d/.test(v) || /[^A-Za-z0-9]/.test(v)) score++;

    if (score <= 1) {
      fill.style.width = '30%';
      fill.style.backgroundColor = 'var(--danger)';
      label.textContent = 'Weak';
      label.style.color = 'var(--danger-text)';
    } else if (score <= 2) {
      fill.style.width = '65%';
      fill.style.backgroundColor = 'var(--warning)';
      label.textContent = 'Fair';
      label.style.color = 'var(--warning-text)';
    } else {
      fill.style.width = '100%';
      fill.style.backgroundColor = 'var(--success)';
      label.textContent = 'Strong';
      label.style.color = 'var(--success-text)';
    }
  }

  function updateMatch() {
    if (!pw2 || !pw2.value) {
      match.textContent = '';
      return;
    }
    if (pw.value === pw2.value) {
      match.textContent = 'Passwords match';
      match.style.color = 'var(--success-text)';
    } else {
      match.textContent = 'Passwords do not match';
      match.style.color = 'var(--danger-text)';
    }
  }

  if (pw) pw.addEventListener('input', function() { updateStrength(); updateMatch(); });
  if (pw2) pw2.addEventListener('input', updateMatch);
})();
</script>

<?php require __DIR__ . '/../includes/footer.php'; ?>
