<?php
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/announcements_repo.php';
require_once __DIR__ . '/../../includes/audit.php';

$user = require_role('super_admin');

verify_csrf();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect(BASE_URL . 'public/announcements/list.php');
}

$id = (int)input('id', 0);
if ($id) {
    announcement_delete($id);
    audit('announcement.delete', 'announcement', $id);
    flash('success', 'Announcement deleted.');
}
redirect(BASE_URL . 'public/announcements/list.php');