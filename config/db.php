<?php
/**
 * PDO database connection (singleton).
 * Usage: $pdo = db();
 */

require_once __DIR__ . '/constants.php';

function db(): PDO
{
    static $pdo = null;

    if ($pdo !== null) {
        return $pdo;
    }

    $host   = getenv('DB_HOST') ?: '127.0.0.1';
    $port   = getenv('DB_PORT') ?: '3306';
    $dbname = getenv('DB_NAME') ?: 'smart_community';
    $user   = getenv('DB_USER') ?: (APP_ENV === 'development' ? 'root' : '');
    $pass   = getenv('DB_PASS') !== false ? (string)getenv('DB_PASS') : (APP_ENV === 'development' ? '' : '');
    if (APP_ENV !== 'development' && ($user === '' || $user === 'root' || $pass === '')) {
        error_log('Database credentials are missing or unsafe. Configure DB_USER and DB_PASS.');
        http_response_code(500);
        die('Application configuration error.');
    }
    $charset = 'utf8mb4';

    $dsn = "mysql:host=$host;port=$port;dbname=$dbname;charset=$charset";

    $options = [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
        PDO::ATTR_PERSISTENT         => false,
    ];

    try {
        $pdo = new PDO($dsn, $user, $pass, $options);
    } catch (PDOException $e) {
        if (DEBUG_MODE) {
            die('Database connection failed: ' . $e->getMessage());
        }
        die('Database connection failed. Please try again later.');
    }

    return $pdo;
}