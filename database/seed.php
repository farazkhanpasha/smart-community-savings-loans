<?php
/**
 * Create the first Super Admin from the command line.
 * Set SC_ADMIN_NAME, SC_ADMIN_EMAIL and SC_ADMIN_PASSWORD in the environment.
 * Run from the project root: php database/seed.php
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("This script can only be run from the command line.\n");
}

require_once __DIR__ . '/../config/db.php';

$name = trim((string)getenv('SC_ADMIN_NAME'));
$email = strtolower(trim((string)getenv('SC_ADMIN_EMAIL')));
$password = (string)getenv('SC_ADMIN_PASSWORD');

if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($password) < 12) {
    fwrite(STDERR, "Set SC_ADMIN_NAME, SC_ADMIN_EMAIL and SC_ADMIN_PASSWORD first.\n");
    fwrite(STDERR, "The email must be valid and the password must be at least 12 characters.\n");
    exit(1);
}

try {
    $pdo = db();
    $check = $pdo->prepare('SELECT id FROM users WHERE email = ? LIMIT 1');
    $check->execute([$email]);
    if ($check->fetchColumn()) {
        fwrite(STDERR, "An account with that email already exists; no changes made.\n");
        exit(1);
    }

    $stmt = $pdo->prepare(
        "INSERT INTO users (full_name, email, password_hash, role, status, email_verified)
         VALUES (?, ?, ?, 'super_admin', 'active', 1)"
    );
    $stmt->execute([$name, $email, password_hash($password, PASSWORD_DEFAULT)]);
    fwrite(STDOUT, "Super Admin created successfully (user ID " . $pdo->lastInsertId() . ").\n");
} catch (Throwable $e) {
    fwrite(STDERR, "Could not create Super Admin: " . $e->getMessage() . "\n");
    exit(1);
}
