<?php
/**
 * Small helper functions used everywhere.
 */

require_once __DIR__ . '/../config/constants.php';
require_once __DIR__ . '/../config/db.php';

/** Start session safely. */
function start_session(): void
{
    if (session_status() === PHP_SESSION_NONE) {
        // FIX: Secure session cookies
        session_set_cookie_params([
            'lifetime' => 0,
            'path' => '/',
            'domain' => '',
            'secure' => false, // Set to true if using HTTPS
            'httponly' => true, // Prevents JS reading the cookie
            'samesite' => 'Lax' // Prevents cross-site POST
        ]);
        session_start();
    }
}

/** Escape output for HTML. */
function e(?string $value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** Redirect and exit. */
function redirect(string $path): void
{
    header('Location: ' . $path);
    exit;
}

/** Set a flash message (shown on next page load). */
function flash(string $key, ?string $message = null): ?string
{
    start_session();
    if ($message !== null) {
        $_SESSION['flash'][$key] = $message;
        return null;
    }
    if (!empty($_SESSION['flash'][$key])) {
        $msg = $_SESSION['flash'][$key];
        unset($_SESSION['flash'][$key]);
        return $msg;
    }
    return null;
}

/** Format amount as PKR. */
function money(float $amount): string
{
    return 'Rs. ' . number_format((float)$amount, 2);
}

/** Current logged-in user (array) or null. */
function current_user(): ?array
{
    start_session();
    return $_SESSION['user'] ?? null;
}

/** Require login or bounce to login page. */
function require_login(): array
{
    start_session();
    $u = $_SESSION['user'] ?? null;
    
    if (!$u) {
        flash('error', 'Please log in first.');
        redirect(BASE_URL . 'public/login.php');
    }

    // FIX: Check for inactivity timeout
    if (isset($_SESSION['last_activity']) && (time() - $_SESSION['last_activity'] > SESSION_TIMEOUT)) {
        auth_logout();
        flash('error', 'Your session expired. Please log in again.');
        redirect(BASE_URL . 'public/login.php');
    }
    $_SESSION['last_activity'] = time(); // Update last activity time

    // FIX: Re-fetch from DB to enforce suspension/demotion immediately
    $stmt = db()->prepare('SELECT id, full_name, email, role, status FROM users WHERE id = ? LIMIT 1');
    $stmt->execute([(int)$u['id']]);
    $dbUser = $stmt->fetch();

    if (!$dbUser || $dbUser['status'] !== 'active') {
        auth_logout();
        flash('error', 'Your account is no longer active.');
        redirect(BASE_URL . 'public/login.php');
    }

    // Update session in case their role changed
    $_SESSION['user'] = [
        'id'        => (int)$dbUser['id'],
        'full_name' => $dbUser['full_name'],
        'email'     => $dbUser['email'],
        'role'      => $dbUser['role'],
    ];

    return $_SESSION['user'];
}

/** Require a specific role (or array of roles). */
function require_role(array|string $roles): array
{
    $u = require_login();
    $roles = is_array($roles) ? $roles : [$roles];
    if (!in_array($u['role'], $roles, true)) {
        http_response_code(403);
        die('403 Forbidden — you do not have access to this page.');
    }
    return $u;
}

/** Get a POST/GET value with default. */
function input(string $key, $default = null)
{
    if (isset($_POST[$key])) return trim((string)$_POST[$key]);
    if (isset($_GET[$key]))  return trim((string)$_GET[$key]);
    return $default;
}

/** Handle a file upload safely. */
function handle_upload(array $file, string $subfolder): string
{
    if (!isset($file['error']) || $file['error'] !== UPLOAD_ERR_OK) {
        throw new RuntimeException('Upload failed (code ' . ($file['error'] ?? '?') . ').');
    }
    if ($file['size'] > MAX_UPLOAD_SIZE) {
        throw new RuntimeException('File too large. Max ' . (MAX_UPLOAD_SIZE / 1024 / 1024) . ' MB.');
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime  = $finfo->file($file['tmp_name']);

    if (!array_key_exists($mime, ALLOWED_IMAGE_TYPES)) {
        throw new RuntimeException('Unsupported file type: ' . $mime);
    }

    $ext      = ALLOWED_IMAGE_TYPES[$mime];
    $subdir   = trim($subfolder, '/\\');
    $targetDir = UPLOAD_PATH . $subdir . DIRECTORY_SEPARATOR;

    if (!is_dir($targetDir)) {
        mkdir($targetDir, 0775, true);
    }

    $filename = date('Ymd_His') . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
    $target   = $targetDir . $filename;

    if (!move_uploaded_file($file['tmp_name'], $target)) {
        throw new RuntimeException('Could not save uploaded file.');
    }

    return $subdir . '/' . $filename;
}

/** Generate a 6-digit OTP */
function generate_and_store_otp(int $userId): string
{
    $otp     = str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    $expires = date('Y-m-d H:i:s', time() + 10 * 60); 

    $stmt = db()->prepare(
        'UPDATE users SET otp_code = ?, otp_expires_at = ?, email_verified = 0 WHERE id = ?'
    );
    $stmt->execute([$otp, $expires, $userId]);

    if (DEBUG_MODE) {
        $log = BASE_PATH . 'uploads' . DIRECTORY_SEPARATOR . 'otp_dev.log';
        @file_put_contents($log, date('Y-m-d H:i:s') . " | user#$userId | OTP: $otp\n", FILE_APPEND);
    }
    return $otp;
}

/** Verify OTP */
function verify_otp(int $userId, string $submitted): bool
{
    $stmt = db()->prepare('SELECT otp_code, otp_expires_at FROM users WHERE id = ? LIMIT 1');
    $stmt->execute([$userId]);
    $row = $stmt->fetch();

    if (!$row || !$row['otp_code']) return false;
    if (strtotime($row['otp_expires_at']) < time()) return false;
    if (!hash_equals((string)$row['otp_code'], (string)$submitted)) return false;

    db()->prepare('UPDATE users SET otp_code = NULL, otp_expires_at = NULL, email_verified = 1 WHERE id = ?')->execute([$userId]);
    return true;
}

/** Handle media uploads */
function handle_media_upload(array $file, string $subfolder): array
{
    if (!isset($file['error']) || $file['error'] !== UPLOAD_ERR_OK) {
        throw new RuntimeException('Upload failed.');
    }
    if ($file['size'] > 25 * 1024 * 1024) {
        throw new RuntimeException('File too large. Max 25 MB.');
    }
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime  = $finfo->file($file['tmp_name']);
    $allowed = [
        'image/jpeg'      => ['jpg',  'image'],
        'image/png'       => ['png',  'image'],
        'image/webp'      => ['webp', 'image'],
        'image/gif'       => ['gif',  'image'],
        'video/mp4'       => ['mp4',  'video'],
        'video/webm'      => ['webm', 'video'],
        'video/quicktime' => ['mov',  'video'],
    ];
    if (!isset($allowed[$mime])) {
        throw new RuntimeException('Unsupported file type: ' . $mime);
    }
    [$ext, $type] = $allowed[$mime];
    $subdir = trim($subfolder, '/\\');
    $targetDir = UPLOAD_PATH . $subdir . DIRECTORY_SEPARATOR;
    if (!is_dir($targetDir)) mkdir($targetDir, 0775, true);
    $filename = date('Ymd_His') . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
    $target = $targetDir . $filename;
    if (!move_uploaded_file($file['tmp_name'], $target)) {
        throw new RuntimeException('Could not save uploaded file.');
    }
    return [$subdir . '/' . $filename, $type];
}
function csrf_token(): string {
    start_session();
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/**
 * Verify the CSRF token sent with the current request.
 *
 * NOTE: start_session() is called first so that $_SESSION is populated with
 * the token generated when the form was rendered. Without it the comparison
 * below would always fail.
 */
function verify_csrf(): void {
    start_session();
    $token    = $_POST['csrf_token'] ?? '';
    $expected = $_SESSION['csrf_token'] ?? '';

    if ($token === '' || $expected === '' || !hash_equals($expected, $token)) {
        // Send the user back where they came from instead of showing a
        // raw 403 page, so a stale/expired session is easy to recover from.
        $back = $_SERVER['HTTP_REFERER'] ?? '';
        if ($back === '' || strpos($back, BASE_URL) !== 0) {
            $back = BASE_URL . 'public/dashboard.php';
        }
        flash('error', 'Your session expired or the security token was invalid. Please try again.');
        redirect($back);
    }
}

/**
 * AUTO-CSRF PROTECTION
 * Automatically verifies the CSRF token on every POST request.
 *
 * This runs as soon as functions.php is loaded (i.e. before any page logic),
 * so the request is rejected before it can change any data.
 *
 * Pages that legitimately have no session yet (login, register, OTP
 * verification, forgot password) opt out by defining SKIP_CSRF at the very
 * top of the file, before it includes auth.php.
 */
if (
    ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST'
    && !defined('SKIP_CSRF')
) {
    verify_csrf();
}
