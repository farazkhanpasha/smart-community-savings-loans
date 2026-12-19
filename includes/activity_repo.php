<?php
require_once __DIR__ . '/../config/db.php';

/**
 * Recent activity for the community feed.
 * Aggregates verified contributions, verified expenses, active loans, new members, new projects.
 */
function activity_feed(int $limit = 30): array
{
    $limit = max(1, min(100, $limit));
    $items = [];

    $pdo = db();

    // Verified contributions
    $stmt = $pdo->prepare(
        "SELECT c.id, c.amount, c.created_at, u.full_name AS user_name, p.title AS project_title
         FROM contributions c
         JOIN users u      ON u.id = c.member_id
         LEFT JOIN projects p ON p.id = c.project_id
         WHERE c.status = 'verified'
         ORDER BY c.created_at DESC
         LIMIT $limit"
    );
    $stmt->execute();
    foreach ($stmt->fetchAll() as $r) {
        $target = $r['project_title'] ? "to {$r['project_title']}" : 'to the General Fund';
        $items[] = [
            'when'   => $r['created_at'],
            'icon'   => '💰',
            'text'   => "{$r['user_name']} contributed Rs. " . number_format((float)$r['amount']) . " $target",
            'color'  => 'var(--success)',
            'link'   => null,
        ];
    }

    // Verified expenses
    $stmt = $pdo->prepare(
        "SELECT e.id, e.project_id, e.title, e.amount, e.created_at, p.title AS project_title
         FROM expenses e
         JOIN projects p ON p.id = e.project_id
         WHERE e.status = 'verified'
         ORDER BY e.created_at DESC
         LIMIT $limit"
    );
    $stmt->execute();
    foreach ($stmt->fetchAll() as $r) {
        $items[] = [
            'when'  => $r['created_at'],
            'icon'  => '🧾',
            'text'  => "Expense of Rs. " . number_format((float)$r['amount']) . " recorded on {$r['project_title']}: {$r['title']}",
            'color' => 'var(--danger)',
            'link'  => BASE_URL . "public/projects/view.php?id=" . (int)$r['project_id'],
        ];
    }

    // Disbursed loans (no borrower name for privacy — only amount)
    $stmt = $pdo->prepare(
        "SELECT id, amount, disbursed_at AS created_at
         FROM loans
         WHERE status IN ('disbursed','repaying','completed','defaulted') AND disbursed_at IS NOT NULL
         ORDER BY disbursed_at DESC
         LIMIT $limit"
    );
    $stmt->execute();
    foreach ($stmt->fetchAll() as $r) {
        $items[] = [
            'when'  => $r['created_at'],
            'icon'  => '💳',
            'text'  => "A loan of Rs. " . number_format((float)$r['amount']) . " was disbursed",
            'color' => 'var(--primary)',
            'link'  => null,
        ];
    }

    // New projects
    $stmt = $pdo->prepare(
        "SELECT id, title, target_amount, created_at
         FROM projects
         ORDER BY created_at DESC
         LIMIT $limit"
    );
    $stmt->execute();
    foreach ($stmt->fetchAll() as $r) {
        $items[] = [
            'when'  => $r['created_at'],
            'icon'  => '🏗',
            'text'  => "New project created: {$r['title']} (target Rs. " . number_format((float)$r['target_amount']) . ")",
            'color' => 'var(--primary)',
            'link'  => BASE_URL . "public/projects/view.php?id=" . (int)$r['id'],
        ];
    }

    // New members who joined (active only)
    $stmt = $pdo->prepare(
        "SELECT id, full_name, created_at
         FROM users
         WHERE role = 'member' AND status = 'active'
         ORDER BY created_at DESC
         LIMIT $limit"
    );
    $stmt->execute();
    foreach ($stmt->fetchAll() as $r) {
        $items[] = [
            'when'  => $r['created_at'],
            'icon'  => '👋',
            'text'  => "{$r['full_name']} joined the community",
            'color' => 'var(--success)',
            'link'  => null,
        ];
    }

    // New announcements
    $stmt = $pdo->prepare(
        "SELECT id, title, created_at FROM announcements
         ORDER BY created_at DESC LIMIT $limit"
    );
    $stmt->execute();
    foreach ($stmt->fetchAll() as $r) {
        $items[] = [
            'when'  => $r['created_at'],
            'icon'  => '📣',
            'text'  => "New announcement: {$r['title']}",
            'color' => 'var(--primary)',
            'link'  => BASE_URL . "public/announcements/list.php",
        ];
    }

    // Sort by date desc, take top $limit
    usort($items, fn($a, $b) => strcmp($b['when'], $a['when']));
    return array_slice($items, 0, $limit);
}
