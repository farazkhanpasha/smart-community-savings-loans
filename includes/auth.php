<?php
/**
 * Authentication helpers: login, logout, register, session handling.
 */

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/functions.php';

function auth_login(string $email, string $password): array
{
    $pdo  = db();
    $stmt = $pdo->prepare('SELECT * FROM users WHERE email = ? LIMIT 1');
    $stmt->execute([$email]);
    $user = $stmt->fetch();

    if (!$user) {
        return ['ok' => false, 'error' => 'No account found with that email.'];
    }
    if (!password_verify($password, $user['password_hash'])) {
        return ['ok' => false, 'error' => 'Incorrect password.'];
    }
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