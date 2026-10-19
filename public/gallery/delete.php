<?php
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/media_repo.php';
require_once __DIR__ . '/../../includes/audit.php';

$user = require_role('super_admin');

verify_csrf();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect(BASE_URL . 'public/gallery/list.php');
}

$id = (int)input('id', 0);
if ($id) {
    media_delete($id);
    audit('media.delete', 'media', $id);
    flash('success', 'Media deleted.');
}
redirect(BASE_URL . 'public/gallery/list.php');