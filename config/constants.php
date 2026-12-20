<?php
/**
 * Application-wide constants.
 * Load this before anything else touches the DB or filesystem.
 */
// Load environment variables from .env
$autoload = dirname(__DIR__) . '/vendor/autoload.php';

if (is_file($autoload)) {
    require_once $autoload;

    $dotenv = Dotenv\Dotenv::createUnsafeImmutable(dirname(__DIR__));
    $dotenv->safeLoad();
}
// ---------- App identity ----------
define('APP_NAME', 'Smart Community Savings & Micro-Loan System');
define('APP_VERSION', '1.0.0');

/** Validate a money value against the application's DECIMAL(12,2) storage scale. */
function money_amount_is_valid(mixed $value, bool $allowZero = false): bool
{
    if (is_string($value)) {
        $value = trim($value);
        if (!preg_match('/^\d{1,10}(?:\.\d{1,2})?$/D', $value)) return false;
        $amount = (float)$value;
    } elseif (is_int($value) || is_float($value)) {
        $amount = (float)$value;
        if (!is_finite($amount) || abs($amount - round($amount, 2)) > 0.0000001) return false;
    } else {
        return false;
    }

    return is_finite($amount)
        && $amount <= 9999999999.99
        && ($allowZero ? $amount >= 0 : $amount > 0);
}

// ---------- Paths ----------
// Filesystem paths (with trailing slash)
define('BASE_PATH',       dirname(__DIR__) . DIRECTORY_SEPARATOR);
define('UPLOAD_PATH',     BASE_PATH . 'uploads' . DIRECTORY_SEPARATOR);

// URL paths (relative to http://localhost/)
// Adjust BASE_URL if your project folder name changes.
define('BASE_URL', rtrim((string)(getenv('APP_BASE_URL') ?: 'http://localhost/smart-community/'), '/') . '/');
define('UPLOAD_URL',      BASE_URL . 'uploads/'); // Legacy; private files must use public/file.php
define('ASSETS_URL',      BASE_URL . 'assets/');
$rawAppEnv = getenv('APP_ENV');
$appEnv = strtolower(trim((string)$rawAppEnv));
if ($rawAppEnv === false || $appEnv === '' || !in_array($appEnv, ['development', 'production'], true)) {
    error_log('APP_ENV must be explicitly set to development or production.');
    http_response_code(500);
    die('Application configuration error.');
}
define('APP_ENV', $appEnv);
define('MAIL_MODE', strtolower((string)(getenv('MAIL_MODE') ?: (APP_ENV === 'development' ? 'log' : 'smtp'))));
define('APP_DEBUG', APP_ENV === 'development' && filter_var(getenv('APP_DEBUG') ?: '0', FILTER_VALIDATE_BOOLEAN));

// Shared headers are sent before page output, including redirects and private file responses.
if (PHP_SAPI !== 'cli' && !headers_sent()) {
    header("Content-Security-Policy: default-src 'self'; base-uri 'self'; object-src 'none'; frame-ancestors 'none'; form-action 'self'; img-src 'self' data:; font-src 'self' data: https://fonts.gstatic.com; style-src 'self' 'unsafe-inline' https://fonts.googleapis.com; script-src 'self' 'unsafe-inline' https://cdn.jsdelivr.net; connect-src 'self'");
    header('X-Frame-Options: DENY');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: strict-origin-when-cross-origin');
}

// ---------- Upload rules ----------
define('MAX_UPLOAD_SIZE', 5 * 1024 * 1024); // 5 MB
define('ALLOWED_IMAGE_TYPES', [
    'image/jpeg' => 'jpg',
    'image/png'  => 'png',
    'image/webp' => 'webp',
    'application/pdf' => 'pdf',   // allow PDF receipts too
]);

// ---------- Session ----------
define('SESSION_TIMEOUT', 60 * 60 * 2); // 2 hours

// ---------- Environment ----------
// Debug output is off by default; enable only on a local development machine via APP_DEBUG=1.
define('DEBUG_MODE', APP_DEBUG);

if (DEBUG_MODE) {
    error_reporting(E_ALL);
    ini_set('display_errors', '1');
} else {
    error_reporting(0);
    ini_set('display_errors', '0');
}

// ---------- Timezone ----------
date_default_timezone_set('Asia/Karachi');
