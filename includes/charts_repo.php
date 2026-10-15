<?php
require_once __DIR__ . '/../config/db.php';

/**
 * Monthly fund activity for the last N months.
 * Returns: [['month' => 'Oct 2026', 'contributions' => X, 'expenses' => Y, 'loans' => Z], ...]
 */
function monthly_fund_activity(int $monthsBack = 6): array
{
    $pdo = db();

    // Build month buckets (oldest → newest, including current month)
    $buckets = [];
    $now = new DateTime('first day of this month');
    for ($i = $monthsBack - 1; $i >= 0; $i--) {
        $d = (clone $now)->modify("-$i months");
        $buckets[$d->format('Y-m')] = [
            'month'         => $d->format('M Y'),
            'contributions' => 0.0,
            'expenses'      => 0.0,
            'loans'         => 0.0,
        ];
    }

    $firstMonth = array_key_first($buckets) . '-01 00:00:00';

    // Verified contributions per month
    $stmt = $pdo->prepare(
        'SELECT DATE_FORMAT(created_at, "%Y-%m") AS ym, SUM(amount) AS total
         FROM contributions
         WHERE status = "verified" AND created_at >= ?
         GROUP BY ym'
    );
    $stmt->execute([$firstMonth]);
    foreach ($stmt->fetchAll() as $r) {
        if (isset($buckets[$r['ym']])) $buckets[$r['ym']]['contributions'] = (float)$r['total'];
    }

    // Verified expenses per month
    $stmt = $pdo->prepare(
        'SELECT DATE_FORMAT(created_at, "%Y-%m") AS ym, SUM(amount) AS total
         FROM expenses
         WHERE status = "verified" AND created_at >= ?
         GROUP BY ym'
    );
    $stmt->execute([$firstMonth]);
    foreach ($stmt->fetchAll() as $r) {
        if (isset($buckets[$r['ym']])) $buckets[$r['ym']]['expenses'] = (float)$r['total'];
    }

    // Loan disbursements per month (loans that entered "repaying" status)
    $stmt = $pdo->prepare(
        'SELECT DATE_FORMAT(disbursed_at, "%Y-%m") AS ym, SUM(amount) AS total
         FROM loans
         WHERE disbursed_at IS NOT NULL AND disbursed_at >= ?
         GROUP BY ym'
    );
    $stmt->execute([$firstMonth]);
    foreach ($stmt->fetchAll() as $r) {
        if (isset($buckets[$r['ym']])) $buckets[$r['ym']]['loans'] = (float)$r['total'];
    }

    return array_values($buckets);
}

/**
 * Member's personal contribution history.
 */
function member_monthly_activity(int $memberId, int $monthsBack = 6): array
{
    $pdo = db();
    $buckets = [];
    $now = new DateTime('first day of this month');
    for ($i = $monthsBack - 1; $i >= 0; $i--) {
        $d = (clone $now)->modify("-$i months");
        $buckets[$d->format('Y-m')] = [
            'month' => $d->format('M Y'),
            'total' => 0.0,
        ];
    }
    $firstMonth = array_key_first($buckets) . '-01 00:00:00';
    $stmt = $pdo->prepare(
        'SELECT DATE_FORMAT(created_at, "%Y-%m") AS ym, SUM(amount) AS total
         FROM contributions
         WHERE status = "verified" AND member_id = ? AND created_at >= ?
         GROUP BY ym'
    );
    $stmt->execute([$memberId, $firstMonth]);
    foreach ($stmt->fetchAll() as $r) {
        if (isset($buckets[$r['ym']])) $buckets[$r['ym']]['total'] = (float)$r['total'];
    }
    return array_values($buckets);
}

/**
 * Funding status for projects managed by a specific admin.
 */
function admin_project_funding_stats(int $adminId): array
{
    $pdo = db();
    $stmt = $pdo->prepare(
        'SELECT p.title, 
                (SELECT COALESCE(SUM(amount),0) FROM contributions c WHERE c.project_id = p.id AND c.status = "verified") AS contributions,
                (SELECT COALESCE(SUM(amount),0) FROM allocations a WHERE a.project_id = p.id) AS allocations,
                (SELECT COALESCE(SUM(amount),0) FROM expenses e WHERE e.project_id = p.id AND e.status = "verified") AS expenses
         FROM projects p
         WHERE p.category_admin_id = ? AND p.status <> "cancelled"'
    );
    $stmt->execute([$adminId]);
    return $stmt->fetchAll();
}