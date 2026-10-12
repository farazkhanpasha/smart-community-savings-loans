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
function money($amount): string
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
    $u = current_user();
    if (!$u) {
        flash('error', 'Please log in first.');
        redirect(BASE_URL . 'public/login.php');
    }
    return $u;
}

/** Require a specific role (or array of roles). */
function require_role($roles): array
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

/**
 * Handle a file upload safely.
 * Returns the stored filename (relative to UPLOAD_PATH) or throws on error.
 */
function handle_upload(array $file, string $subfolder): string
{
    if (!isset($file['error']) || $file['error'] !== UPLOAD_ERR_OK) {
        throw new RuntimeException('Upload failed (code ' . ($file['error'] ?? '?') . ').');
    }
    if ($file['size'] > MAX_UPLOAD_SIZE) {
        throw new RuntimeException('File too large. Max ' . (MAX_UPLOAD_SIZE / 1024 / 1024) . ' MB.');
    }

    // Verify MIME via finfo (not the client-provided type)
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

/**
 * Generate a 6-digit OTP for a user, store it, and "deliver" it.
 * In DEBUG_MODE, writes to uploads/otp_dev.log so you can test locally.
 * In production, replace the DEBUG branch with real email sending (SMTP/PHPMailer).
 */
function generate_and_store_otp(int $userId): string
{
    $otp     = str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    $expires = date('Y-m-d H:i:s', time() + 10 * 60); // 10 minutes

    $stmt = db()->prepare(
        'UPDATE users SET otp_code = ?, otp_expires_at = ?, email_verified = 0 WHERE id = ?'
    );
    $stmt->execute([$otp, $expires, $userId]);

    if (DEBUG_MODE) {
        // Append to a dev log so you can read the code without email setup
        $log = BASE_PATH . 'uploads' . DIRECTORY_SEPARATOR . 'otp_dev.log';
        @file_put_contents(
            $log,
            date('Y-m-d H:i:s') . " | user#$userId | OTP: $otp\n",
            FILE_APPEND
        );
    } else {
        // Production: send via email
        // Example (needs PHPMailer installed):
        // $mailer = new PHPMailer\PHPMailer\PHPMailer();
        // ... configure SMTP ...
        // $mailer->send();
    }

    return $otp;
}

/**
 * Verify an OTP submitted by a user.
 * On success: clears OTP, sets email_verified = 1.
 */
function verify_otp(int $userId, string $submitted): bool
{
    $stmt = db()->prepare(
        'SELECT otp_code, otp_expires_at FROM users WHERE id = ? LIMIT 1'
    );
    $stmt->execute([$userId]);
    $row = $stmt->fetch();

    if (!$row || !$row['otp_code']) return false;
    if (strtotime($row['otp_expires_at']) < time()) return false;
    if (!hash_equals((string)$row['otp_code'], (string)$submitted)) return false;

    // Success — clear OTP and mark verified
    db()->prepare(
        'UPDATE users SET otp_code = NULL, otp_expires_at = NULL, email_verified = 1
         WHERE id = ?'
    )->execute([$userId]);

    return true;
}

/**
 * Handle media uploads (image or video). Returns [relative_path, file_type].
 */
function handle_media_upload(array $file, string $subfolder): array
{
    if (!isset($file['error']) || $file['error'] !== UPLOAD_ERR_OK) {
        throw new RuntimeException('Upload failed.');
    }

    // Allow bigger media (25 MB)
    $maxSize = 25 * 1024 * 1024;
    if ($file['size'] > $maxSize) {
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

    $subdir    = trim($subfolder, '/\\');
    $targetDir = UPLOAD_PATH . $subdir . DIRECTORY_SEPARATOR;
    if (!is_dir($targetDir)) mkdir($targetDir, 0775, true);

    $filename = date('Ymd_His') . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
    $target   = $targetDir . $filename;

    if (!move_uploaded_file($file['tmp_name'], $target)) {
        throw new RuntimeException('Could not save uploaded file.');
    }

    return [$subdir . '/' . $filename, $type];
}