<?php
require_once __DIR__ . '/../includes/auth.php';
$user = require_login();
$relative = str_replace('\\', '/', trim((string)input('path', '')));
if ($relative === '' || str_contains($relative, '..') || str_starts_with($relative, '/') || !preg_match('#^(contributions|expenses|loans|repayments|gallery)/[A-Za-z0-9_.-]+$#', $relative)) {
    http_response_code(404); exit('File not found.');
}
$pdo = db(); $uid = (int)$user['id']; $role = (string)$user['role']; $allowed = false; $found = false;

$stmt = $pdo->prepare(
    'SELECT c.member_id, c.project_id, c.verified_by, c.status, u.role AS member_role, p.category_admin_id
     FROM contributions c
     JOIN users u ON u.id = c.member_id
     LEFT JOIN projects p ON p.id = c.project_id
     WHERE c.proof_image = ? LIMIT 1'
);
$stmt->execute([$relative]);
if ($r = $stmt->fetch()) {
    $found = true;
    $isPublicAdminProof = $r['status'] === 'verified'
        && ($r['member_role'] === 'super_admin' || (int)$r['member_id'] === (int)($r['verified_by'] ?? 0));
    $allowed = $role === 'super_admin'
        || (int)$r['member_id'] === $uid
        || ($role === 'category_admin' && (int)($r['category_admin_id'] ?? 0) === $uid)
        || $isPublicAdminProof;
}
if (!$found) {
    $stmt = $pdo->prepare('SELECT e.submitted_by, e.project_id, p.category_admin_id FROM expenses e JOIN projects p ON p.id=e.project_id WHERE e.proof_image=? LIMIT 1'); $stmt->execute([$relative]);
    if ($r=$stmt->fetch()) { $found=true; $allowed=$role==='super_admin' || (int)$r['submitted_by']===$uid || ($role==='category_admin' && (int)$r['category_admin_id']===$uid); }
}
if (!$found) {
    $stmt = $pdo->prepare(
        'SELECT l.id, l.member_id,
                EXISTS (
                    SELECT 1 FROM loan_guarantors g
                    WHERE g.loan_id = l.id AND g.guarantor_id = ?
                ) AS is_guarantor
         FROM loans l
         WHERE l.document_path = ?
         LIMIT 1'
    );
    $stmt->execute([$uid, $relative]);
    if ($r = $stmt->fetch()) {
        $found   = true;
        $allowed = $role === 'super_admin'
            || (int)$r['member_id'] === $uid
            || (int)$r['is_guarantor'] === 1;
    }
}
if (!$found) {
    $stmt = $pdo->prepare('SELECT l.member_id FROM loan_repayments r JOIN loans l ON l.id=r.loan_id WHERE r.proof_image=? LIMIT 1'); $stmt->execute([$relative]);
    if ($r=$stmt->fetch()) { $found=true; $allowed=$role==='super_admin' || (int)$r['member_id']===$uid; }
}
if (!$found && str_starts_with($relative, 'gallery/')) {
    $stmt = $pdo->prepare('SELECT id FROM project_media WHERE file_path=? LIMIT 1'); $stmt->execute([$relative]);
    $found=(bool)$stmt->fetch(); $allowed=$found;
}
if (!$found || !$allowed) { http_response_code($allowed ? 404 : 403); exit('Access denied.'); }
$base = realpath(UPLOAD_PATH); $file = realpath(UPLOAD_PATH . str_replace('/', DIRECTORY_SEPARATOR, $relative));
if (!$base || !$file || !str_starts_with($file, $base . DIRECTORY_SEPARATOR) || !is_file($file)) { http_response_code(404); exit('File not found.'); }
$finfo = new finfo(FILEINFO_MIME_TYPE); $mime = $finfo->file($file) ?: 'application/octet-stream';
$allowedMime = ['image/jpeg','image/png','image/webp','application/pdf','image/gif','video/mp4','video/webm','video/quicktime'];
if (!in_array($mime, $allowedMime, true)) { http_response_code(415); exit('Unsupported file type.'); }
header('Content-Type: ' . $mime); header('X-Content-Type-Options: nosniff'); header('Cache-Control: private, no-store');
header('Content-Disposition: inline; filename="' . basename($file) . '"'); header('Content-Length: ' . filesize($file)); readfile($file); exit;
