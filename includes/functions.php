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
            'secure' => filter_var(getenv('COOKIE_SECURE') !== false ? getenv('COOKIE_SECURE') : (!empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off'), FILTER_VALIDATE_BOOLEAN),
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

/**
 * File-locked rate limiter for small single-server deployments.
 * Keys are hashed; the store lives outside the uploads directory and is denied by .htaccess.
 */
function _auth_rate_is_expired($entry, int $now, int $defaultWindow = 900): bool
{
    if (!is_array($entry)) {
        return true;
    }
    $until = (int)($entry['until'] ?? 0);
    if ($until > $now) {
        return false;
    }
    if ($until > 0 && $until <= $now) {
        return true;
    }
    $window = max(1, (int)($entry['window'] ?? $defaultWindow));
    $first  = (int)($entry['first'] ?? 0);
    return ($first + $window) <= $now;
}

function auth_rate_state(string $key, int $windowSeconds = 900): array
{
    $dir = BASE_PATH . 'storage' . DIRECTORY_SEPARATOR;
    if (!is_dir($dir) && !mkdir($dir, 0700, true) && !is_dir($dir)) {
        throw new RuntimeException('Rate-limit storage is unavailable.');
    }
    $file = $dir . 'auth_rate_limits.json';
    $fp = fopen($file, 'c+');
    if (!$fp) throw new RuntimeException('Rate-limit storage is unavailable.');
    try {
        if (!flock($fp, LOCK_EX)) throw new RuntimeException('Rate-limit storage is unavailable.');
        rewind($fp); $raw = stream_get_contents($fp);
        $data = json_decode($raw ?: '{}', true);
        if (!is_array($data)) $data = [];
        $now = time();
        $defaultPurgeWindow = max(900, $windowSeconds);
        foreach ($data as $k => $v) {
            if (_auth_rate_is_expired($v, $now, $defaultPurgeWindow)) {
                unset($data[$k]);
            }
        }
        $hash  = hash('sha256', $key);
        $entry = $data[$hash] ?? ['count' => 0, 'first' => $now, 'until' => 0];
        if (_auth_rate_is_expired($entry, $now, $windowSeconds)) {
            $entry = ['count' => 0, 'first' => $now, 'until' => 0];
            unset($data[$hash]);
        }
        ftruncate($fp, 0); rewind($fp); fwrite($fp, json_encode($data, JSON_UNESCAPED_SLASHES)); fflush($fp);
        return $entry;
    } finally { flock($fp, LOCK_UN); fclose($fp); }
}

function auth_rate_check(string $key, int $maxAttempts = 5, int $windowSeconds = 900): bool
{
    $entry = auth_rate_state($key, $windowSeconds);
    return (int)($entry['until'] ?? 0) <= time() && (int)($entry['count'] ?? 0) < $maxAttempts;
}

/** Atomically reserve an authentication attempt for each supplied key.
 * Each item is [key, maxAttempts, windowSeconds]. This prevents concurrent
 * requests from all passing a separate check before any failure is recorded.
 */
function auth_rate_consume_many(array $limits): bool
{
    $dir = BASE_PATH . 'storage' . DIRECTORY_SEPARATOR;
    if (!is_dir($dir) && !mkdir($dir, 0700, true) && !is_dir($dir)) {
        throw new RuntimeException('Rate-limit storage is unavailable.');
    }
    $file = $dir . 'auth_rate_limits.json';
    $fp = fopen($file, 'c+');
    if (!$fp) throw new RuntimeException('Rate-limit storage is unavailable.');

    try {
        if (!flock($fp, LOCK_EX)) throw new RuntimeException('Rate-limit storage is unavailable.');
        rewind($fp);
        $data = json_decode(stream_get_contents($fp) ?: '{}', true);
        if (!is_array($data)) $data = [];
        $now = time();
        $maxWindow = 900;
        foreach ($limits as $limit) {
            $maxWindow = max($maxWindow, (int)($limit[2] ?? 900));
        }
        foreach ($data as $hash => $entry) {
            if (_auth_rate_is_expired($entry, $now, $maxWindow)) {
                unset($data[$hash]);
            }
        }

        // Check every key before incrementing any of them.
        foreach ($limits as $limit) {
            [$key, $maxAttempts, $windowSeconds] = $limit;
            $windowSeconds = (int)$windowSeconds;
            $hash = hash('sha256', (string)$key);
            $entry = $data[$hash] ?? ['count' => 0, 'first' => $now, 'until' => 0, 'window' => $windowSeconds];
            if (_auth_rate_is_expired($entry, $now, $windowSeconds)) {
                $entry = ['count' => 0, 'first' => $now, 'until' => 0, 'window' => $windowSeconds];
                unset($data[$hash]);
            }
            if ((int)($entry['until'] ?? 0) > $now || (int)($entry['count'] ?? 0) >= (int)$maxAttempts) {
                ftruncate($fp, 0); rewind($fp);
                fwrite($fp, json_encode($data, JSON_UNESCAPED_SLASHES)); fflush($fp);
                return false;
            }
        }

        // Reserve this request while still holding the lock. The request that
        // reaches the threshold is allowed; subsequent concurrent requests are not.
        foreach ($limits as $limit) {
            [$key, $maxAttempts, $windowSeconds] = $limit;
            $windowSeconds = (int)$windowSeconds;
            $hash = hash('sha256', (string)$key);
            $entry = $data[$hash] ?? ['count' => 0, 'first' => $now, 'until' => 0, 'window' => $windowSeconds];
            if (_auth_rate_is_expired($entry, $now, $windowSeconds)) {
                $entry = ['count' => 0, 'first' => $now, 'until' => 0, 'window' => $windowSeconds];
            }
            $entry['count']  = (int)($entry['count'] ?? 0) + 1;
            $entry['window'] = (int)($entry['window'] ?? $windowSeconds);
            if ($entry['count'] >= (int)$maxAttempts) {
                $entry['until'] = max((int)($entry['until'] ?? 0), $now + $windowSeconds);
            }
            $data[$hash] = $entry;
        }
        ftruncate($fp, 0); rewind($fp);
        fwrite($fp, json_encode($data, JSON_UNESCAPED_SLASHES)); fflush($fp);
        return true;
    } finally {
        flock($fp, LOCK_UN);
        fclose($fp);
    }
}

function auth_rate_fail(string $key, int $maxAttempts = 5, int $windowSeconds = 900): void
{
    $dir = BASE_PATH . 'storage' . DIRECTORY_SEPARATOR;
    if (!is_dir($dir)) mkdir($dir, 0700, true);
    $file = $dir . 'auth_rate_limits.json'; $fp = fopen($file, 'c+');
    if (!$fp) throw new RuntimeException('Rate-limit storage is unavailable.');
    try {
        flock($fp, LOCK_EX); rewind($fp); $raw = stream_get_contents($fp); $data = json_decode($raw ?: '{}', true); if (!is_array($data)) $data = [];
        $now = time();
        $defaultPurgeWindow = max(900, $windowSeconds);
        foreach ($data as $k => $v) {
            if (_auth_rate_is_expired($v, $now, $defaultPurgeWindow)) unset($data[$k]);
        }
        $hash = hash('sha256', $key);
        $entry = $data[$hash] ?? ['count' => 0, 'first' => $now, 'until' => 0, 'window' => $windowSeconds];
        if (_auth_rate_is_expired($entry, $now, $windowSeconds)) {
            $entry = ['count' => 0, 'first' => $now, 'until' => 0, 'window' => $windowSeconds];
        }
        $entry['count']  = (int)($entry['count'] ?? 0) + 1;
        $entry['window'] = (int)($entry['window'] ?? $windowSeconds);
        if ($entry['count'] >= $maxAttempts) {
            $entry['until'] = max((int)($entry['until'] ?? 0), $now + $windowSeconds);
        }
        $data[$hash] = $entry; ftruncate($fp,0); rewind($fp); fwrite($fp,json_encode($data, JSON_UNESCAPED_SLASHES)); fflush($fp);
    } finally { flock($fp, LOCK_UN); fclose($fp); }
}

function auth_rate_clear(string $key): void
{
    $dir = BASE_PATH . 'storage' . DIRECTORY_SEPARATOR; $file = $dir . 'auth_rate_limits.json';
    if (!is_file($file)) return;
    $fp = fopen($file, 'c+'); if (!$fp) return;
    try { flock($fp, LOCK_EX); rewind($fp); $data = json_decode(stream_get_contents($fp) ?: '{}', true); if (!is_array($data)) $data=[]; unset($data[hash('sha256',$key)]); ftruncate($fp,0); rewind($fp); fwrite($fp,json_encode($data, JSON_UNESCAPED_SLASHES)); fflush($fp); }
    finally { flock($fp, LOCK_UN); fclose($fp); }
}

/** Send mail through configured PHPMailer SMTP, or log links for local development only. */
function app_send_email(string $to, string $subject, string $body): bool
{
    if (MAIL_MODE === 'log' && APP_ENV === 'development') {
        $dir = BASE_PATH . 'storage' . DIRECTORY_SEPARATOR;
        if (!is_dir($dir)) mkdir($dir, 0700, true);
        return file_put_contents($dir . 'mail_dev.log', date('c') . ' | ' . $to . ' | ' . $subject . ' | ' . $body . PHP_EOL, FILE_APPEND | LOCK_EX) !== false;
    }
    if (MAIL_MODE !== 'smtp' || !is_file(BASE_PATH . 'vendor/autoload.php')) {
        error_log('Email unavailable: configure MAIL_MODE=smtp and install PHPMailer.');
        return false;
    }
    require_once BASE_PATH . 'vendor/autoload.php';
    try {
        $mail = new PHPMailer\PHPMailer\PHPMailer(true);
        $mail->isSMTP(); $mail->Host = (string)getenv('SMTP_HOST');
        $mail->SMTPAuth = true; $mail->Username = (string)getenv('SMTP_USER'); $mail->Password = (string)getenv('SMTP_PASS');
        $mail->SMTPSecure = (string)(getenv('SMTP_SECURE') ?: 'tls'); $mail->Port = (int)(getenv('SMTP_PORT') ?: 587);
        $mail->CharSet = 'UTF-8'; $mail->setFrom((string)getenv('SMTP_FROM_EMAIL'), (string)(getenv('SMTP_FROM_NAME') ?: APP_NAME));
        $mail->addAddress($to); $mail->Subject = $subject; $mail->Body = $body; $mail->isHTML(false); $mail->send(); return true;
    } catch (Throwable $e) { error_log('Email delivery failed: ' . $e->getMessage()); return false; }
}

/** Generate a 6-digit OTP */
function generate_and_store_otp(int $userId): string
{
    $otp     = str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    $expires = date('Y-m-d H:i:s', time() + 10 * 60); 

    $stmt = db()->prepare(
        'UPDATE users SET otp_code = ?, otp_expires_at = ?, email_verified = 0 WHERE id = ?'
    );
    $stmt->execute([hash('sha256', $otp), $expires, $userId]);

    return $otp;
}

/** Verify OTP */
function verify_otp(int $userId, string $submitted): bool
{
    $stmt = db()->prepare('SELECT otp_code, otp_expires_at FROM users WHERE id = ? LIMIT 1');
    $stmt->execute([$userId]);
    $row = $stmt->fetch();

    if (!$row || !$row['otp_code']) return false;
    if (empty($row['otp_expires_at']) || strtotime($row['otp_expires_at']) < time()) return false;
    if (!hash_equals((string)$row['otp_code'], hash('sha256', (string)$submitted))) return false;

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
    if (!current_user()) {
        flash('error', 'Please log in first.');
        redirect(BASE_URL . 'public/login.php');
    }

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
