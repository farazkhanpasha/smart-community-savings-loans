<?php
/**
 * Application-wide constants.
 * Load this before anything else touches the DB or filesystem.
 */

// ---------- App identity ----------
define('APP_NAME', 'Smart Community Savings & Micro-Loan System');
define('APP_VERSION', '1.0.0');

// ---------- Paths ----------
// Filesystem paths (with trailing slash)
define('BASE_PATH',       dirname(__DIR__) . DIRECTORY_SEPARATOR);
define('UPLOAD_PATH',     BASE_PATH . 'uploads' . DIRECTORY_SEPARATOR);

// URL paths (relative to http://localhost/)
// Adjust BASE_URL if your project folder name changes.
define('BASE_URL',        'http://localhost/smart-community/');
define('UPLOAD_URL',      BASE_URL . 'uploads/');
define('ASSETS_URL',      BASE_URL . 'assets/');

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
// Set to false when you go to production.
define('DEBUG_MODE', true);

if (DEBUG_MODE) {
    error_reporting(E_ALL);
    ini_set('display_errors', '1');
} else {
    error_reporting(0);
    ini_set('display_errors', '0');
}

// ---------- Timezone ----------
date_default_timezone_set('Asia/Karachi');