<?php
/**
 * Authentication helpers: login, logout, register, session handling.
 */

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/functions.php';

function auth_login(string $email, string $password): array
{
    $email = strtolower(trim($email));
    $ip = (string)($_SERVER['REMOTE_ADDR'] ?? 'unknown');
    $emailKey = 'login-email:' . $email;
    $ipKey = 'login-ip:' . $ip;
    // Reserve each attempt atomically before checking the password: 5 per email,
    // and a higher shared-IP threshold to reduce lockouts on shared networks.
    if (!auth_rate_consume_many([[$emailKey, 5, 900], [$ipKey, 40, 900]])) {
        return ['ok' => false, 'error' => 'Too many login attempts. Try again in 15 minutes.'];
    }
    $pdo  = db();
    $stmt = $pdo->prepare('SELECT * FROM users WHERE email = ? LIMIT 1');
    $stmt->execute([$email]);
    $user = $stmt->fetch();

    if (!$user || !password_verify($password, $user['password_hash'])) {
        return ['ok' => false, 'error' => 'Invalid email or password.'];
    }
    // Clear only the account-specific counter; keep the shared IP counter intact.
    auth_rate_clear($emailKey);
        // Email verification check
    if ((int)$user['email_verified'] !== 1) {
        start_session();
        $_SESSION['pending_otp_user_id'] = (int)$user['id'];
        return ['ok' => false, 'error' => 'Please verify your email first.', 'needs_otp' => true];
    }

    if ($user['status'] !== 'active') {
        return ['ok' => false, 'error' => 'Your account is ' . $user['status'] . '. Contact the admin.'];
    }

    // Store minimal info in session (don't store password hash)
    start_session();
    session_regenerate_id(true);
    $_SESSION['user'] = [
        'id'        => (int)$user['id'],
        'full_name' => $user['full_name'],
        'email'     => $user['email'],
        'role'      => $user['role'],
    ];
    $_SESSION['last_activity'] = time();

    return ['ok' => true, 'user' => $_SESSION['user']];
}

function auth_logout(): void
{
    start_session();
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000,
            $p['path'], $p['domain'], $p['secure'], $p['httponly']);
    }
    session_destroy();
}

/**
 * Initiate a password reset for the given email.
 * Always returns ok => true so we don't reveal whether an email exists.
 * Stores only a hash of the reset token; delivery is delegated to app_send_email().
 */
function auth_request_password_reset(string $email): array
{
    $pdo = db();
    $stmt = $pdo->prepare('SELECT id, email FROM users WHERE email = ? LIMIT 1');
    $stmt->execute([strtolower(trim($email))]);
    $user = $stmt->fetch();

    if (!$user) {
        // Don't reveal whether the email is registered.
        return ['ok' => true, 'error' => null];
    }

    $token  = bin2hex(random_bytes(32)); // send raw token only to the user
    $tokenHash = hash('sha256', $token);
    $expires = date('Y-m-d H:i:s', time() + 60 * 60); // valid for 1 hour

    $pdo->prepare(
        'UPDATE users SET password_reset_token = ?, password_reset_expires_at = ? WHERE id = ?'
    )->execute([$tokenHash, $expires, (int)$user['id']]);

    $resetUrl = BASE_URL . 'public/reset_password.php?token=' . rawurlencode($token);
    app_send_email((string)$user['email'], 'Password reset', "Use this link within one hour to reset your password:\n\n$resetUrl\n\nIf you did not request this, ignore this email.");

    return ['ok' => true, 'error' => null];
}

/**
 * Reset the user's password using a valid, unexpired reset token.
 * The token is single-use and is cleared on success.
 */
function auth_reset_password(string $token, string $newPassword): array
{
    if (strlen($newPassword) < 8) {
        return ['ok' => false, 'error' => 'Password must be at least 8 characters.'];
    }

    $pdo = db();
    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare(
            'SELECT id, password_reset_expires_at FROM users
             WHERE password_reset_token = ? LIMIT 1 FOR UPDATE'
        );
        $stmt->execute([hash('sha256', $token)]);
        $row = $stmt->fetch();
        if (!$row || empty($row['password_reset_expires_at']) || strtotime($row['password_reset_expires_at']) < time()) {
            $pdo->rollBack();
            return ['ok' => false, 'error' => 'Invalid or expired reset link.'];
        }

        $hash = password_hash($newPassword, PASSWORD_BCRYPT);
        $update = $pdo->prepare(
            'UPDATE users SET password_hash = ?, password_reset_token = NULL, password_reset_expires_at = NULL
             WHERE id = ? AND password_reset_token = ?'
        );
        $update->execute([$hash, (int)$row['id'], hash('sha256', $token)]);
        if ($update->rowCount() !== 1) {
            $pdo->rollBack();
            return ['ok' => false, 'error' => 'Invalid or expired reset link.'];
        }
        $pdo->commit();
        return ['ok' => true, 'error' => null];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log('Password reset failed: ' . $e->getMessage());
        return ['ok' => false, 'error' => 'Unable to reset password right now. Please try again.'];
    }
}

function auth_register(array $data): array
{
    $pdo = db();

    $name  = trim($data['full_name'] ?? '');
    $email = strtolower(trim($data['email'] ?? ''));
    $phone = trim($data['phone'] ?? '');
    $pass  = $data['password'] ?? '';
    $pass2 = $data['password_confirm'] ?? '';

    if ($name === '' || $email === '' || $pass === '') {
        return ['ok' => false, 'error' => 'Name, email and password are required.'];
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return ['ok' => false, 'error' => 'Please enter a valid email address.'];
    }
    if (strlen($pass) < 8) {
        return ['ok' => false, 'error' => 'Password must be at least 8 characters.'];
    }
    if ($pass !== $pass2) {
        return ['ok' => false, 'error' => 'Passwords do not match.'];
    }

    $ip = (string)($_SERVER['REMOTE_ADDR'] ?? 'unknown');
    $regEmailKey = 'register-email:' . $email;
    $regIpKey    = 'register-ip:' . $ip;
    if (!auth_rate_consume_many([[$regEmailKey, 5, 900], [$regIpKey, 10, 900]])) {
        return ['ok' => false, 'error' => 'Too many registration attempts. Try again in 15 minutes.'];
    }

    $stmt = $pdo->prepare('SELECT id FROM users WHERE email = ?');
    $stmt->execute([$email]);
    if ($stmt->fetch()) {
        return ['ok' => false, 'error' => 'That email is already registered.'];
    }

    $hash = password_hash($pass, PASSWORD_BCRYPT);

    $stmt = $pdo->prepare(
        'INSERT INTO users (full_name, email, phone, password_hash, role, status, email_verified)
         VALUES (?, ?, ?, ?, "member", "pending", 0)'
    );
    $stmt->execute([$name, $email, $phone, $hash]);

    return ['ok' => true, 'id' => (int)$pdo->lastInsertId()];
}