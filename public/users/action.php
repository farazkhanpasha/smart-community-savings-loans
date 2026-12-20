<?php
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/users_repo.php';
require_once __DIR__ . '/../../includes/audit.php';

$admin = require_role('super_admin');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect(BASE_URL . 'public/users/list.php');
}

$id     = (int)input('id', 0);
$action = input('action', '');

$target = users_find($id);
if (!$target) {
    flash('error', 'User not found.');
    redirect(BASE_URL . 'public/users/list.php');
}
if ($id === (int)$admin['id']) {
    flash('error', 'You cannot modify your own account.');
    redirect(BASE_URL . 'public/users/list.php');
}
if (($target['role'] ?? '') === 'super_admin') {
    flash('error', 'Super Admin accounts cannot be suspended, demoted, or changed through this action.');
    redirect(BASE_URL . 'public/users/list.php');
}

switch ($action) {
    case 'approve':
        users_set_status($id, 'active');
        audit('user.approve', 'user', $id);
        require_once __DIR__ . '/../../includes/notifications_repo.php';
        notify(
            $id,
            'Your account has been approved',
            'You can now log in and start contributing to community projects.',
            BASE_URL . 'public/dashboard.php'
        );
        flash('success', "Approved {$target['full_name']}.");
        break;

    case 'reject':
        users_set_status($id, 'rejected');
        audit('user.reject', 'user', $id);
        require_once __DIR__ . '/../../includes/notifications_repo.php';
        notify(
            $id,
            'Your account application was rejected',
            'If you believe this is a mistake, please contact the Super Admin.'
        );
        flash('success', "Rejected {$target['full_name']}.");
        break;

    case 'suspend':
        users_set_status($id, 'suspended');
        audit('user.suspend', 'user', $id);
        require_once __DIR__ . '/../../includes/notifications_repo.php';
        notify(
            $id,
            'Your account has been suspended',
            'Please contact the Super Admin for more information.'
        );
        flash('success', "Suspended {$target['full_name']}.");
        break;

    case 'promote_category_admin':
        users_set_role($id, 'category_admin');
        audit('user.promote', 'user', $id);
        require_once __DIR__ . '/../../includes/notifications_repo.php';
        notify(
            $id,
            'You are now a Category Admin',
            'You have been promoted to Category Admin. When a project is assigned to you, ' .
            'you will be able to verify contributions and submit expenses for it.',
            BASE_URL . 'public/dashboard.php'
        );
        flash('success',
            "{$target['full_name']} has been promoted to Category Admin. " .
            "You can now assign them to a project from the Projects page."
        );
        break;

    case 'demote_member':
        $pdo = db();
        $pdo->beginTransaction();
        try {
            users_set_role($id, 'member');
            $stmt = $pdo->prepare('UPDATE projects SET category_admin_id = NULL WHERE category_admin_id = ?');
            $stmt->execute([$id]);
            $unassignedProjects = $stmt->rowCount();

            audit('user.demote', 'user', $id, ['unassigned_projects' => $unassignedProjects]);
            require_once __DIR__ . '/../../includes/notifications_repo.php';
            notify(
                $id,
                'Your role has changed',
                'You have been moved back to a regular Member. Projects assigned to you have been unassigned for Super Admin review.',
                BASE_URL . 'public/dashboard.php'
            );
            $pdo->commit();
            flash('success',
                "{$target['full_name']} has been demoted back to Member. " .
                'Their projects are now unassigned for Super Admin review.'
            );
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            flash('error', 'Could not demote this user. No role or project assignments were changed.');
        }
        break;

    default:
        flash('error', 'Unknown action.');
}
redirect(BASE_URL . 'public/users/list.php');
