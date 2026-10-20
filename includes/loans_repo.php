<?php
require_once __DIR__ . '/../config/db.php';

/**
 * Create a loan application.
 * Returns the new loan ID.
 */
function loan_create(array $data): int
{
    $pdo = db();

    $amount   = (float)$data['amount'];
    $total    = $amount; // interest applied later by Super Admin

    $stmt = $pdo->prepare(
        'INSERT INTO loans
           (member_id, amount, interest_percent, total_payable, reason, document_path, status)
         VALUES (?, ?, 0, ?, ?, ?, "guarantor_pending")'
    );
    $stmt->execute([
        $data['member_id'],
        $amount,
        $total,
        $data['reason'],
        $data['document_path'] ?? null,
    ]);
    return (int)$pdo->lastInsertId();
}

/** Add a guarantor request. */
function loan_add_guarantor(int $loanId, int $guarantorId): void
{
    $stmt = db()->prepare(
        'INSERT INTO loan_guarantors (loan_id, guarantor_id, status)
         VALUES (?, ?, "pending")'
    );
    $stmt->execute([$loanId, $guarantorId]);
}

function loan_find(int $id): ?array
{
    $stmt = db()->prepare(
        'SELECT l.*, u.full_name AS member_name, u.email AS member_email,
                a.full_name AS approver_name
         FROM loans l
         JOIN users u       ON u.id = l.member_id
         LEFT JOIN users a  ON a.id = l.approved_by
         WHERE l.id = ? LIMIT 1'
    );
    $stmt->execute([$id]);
    return $stmt->fetch() ?: null;
}

function loan_guarantors(int $loanId): array
{
    $stmt = db()->prepare(
        'SELECT g.*, u.full_name, u.email
         FROM loan_guarantors g
         JOIN users u ON u.id = g.guarantor_id
         WHERE g.loan_id = ?
         ORDER BY g.created_at ASC'
    );
    $stmt->execute([$loanId]);
    return $stmt->fetchAll();
}

/** List loans with filters. */
function loans_all(array $filters = []): array
{
    $sql = 'SELECT l.*, u.full_name AS member_name
            FROM loans l
            JOIN users u ON u.id = l.member_id
            WHERE 1=1';
    $args = [];

    if (!empty($filters['member_id'])) {
        $sql .= ' AND l.member_id = ?';
        $args[] = (int)$filters['member_id'];
    }
    if (!empty($filters['status'])) {
        if (is_array($filters['status'])) {
            $place = implode(',', array_fill(0, count($filters['status']), '?'));
            $sql .= " AND l.status IN ($place)";
            $args = array_merge($args, $filters['status']);
        } else {
            $sql .= ' AND l.status = ?';
            $args[] = $filters['status'];
        }
    }

    $sql .= ' ORDER BY l.created_at DESC';

    $stmt = db()->prepare($sql);
    $stmt->execute($args);
    return $stmt->fetchAll();
}

/**
 * Loans where a given user is a guarantor.
 */
function loans_as_guarantor(int $userId, ?string $status = null): array
{
    $sql = 'SELECT g.status AS g_status, g.id AS g_id, g.responded_at,
                   l.*, u.full_name AS member_name
            FROM loan_guarantors g
            JOIN loans l   ON l.id = g.loan_id
            JOIN users u   ON u.id = l.member_id
            WHERE g.guarantor_id = ?';
    $args = [$userId];

    if ($status) {
        $sql .= ' AND g.status = ?';
        $args[] = $status;
    }

    $sql .= ' ORDER BY g.created_at DESC';

    $stmt = db()->prepare($sql);
    $stmt->execute($args);
    return $stmt->fetchAll();
}

/**
 * Guarantor accepts or rejects.
 * After that, check if all guarantors have accepted → move to under_review.
 */
function loan_guarantor_respond(int $guarantorRowId, int $userId, string $decision): bool
{
    if (!in_array($decision, ['accepted','rejected'], true)) return false;

    $pdo = db();
    $stmt = $pdo->prepare(
        'UPDATE loan_guarantors
         SET status = ?, responded_at = NOW()
         WHERE id = ? AND guarantor_id = ? AND status = "pending"'
    );
    $stmt->execute([$decision, $guarantorRowId, $userId]);
    if ($stmt->rowCount() === 0) return false;

    // Find the loan
    $stmt = $pdo->prepare('SELECT loan_id FROM loan_guarantors WHERE id = ?');
    $stmt->execute([$guarantorRowId]);
    $loanId = (int)$stmt->fetchColumn();

    // Any pending guarantors left?
    $stmt = $pdo->prepare(
        'SELECT COUNT(*) FROM loan_guarantors WHERE loan_id = ? AND status = "pending"'
    );
    $stmt->execute([$loanId]);
    $pending = (int)$stmt->fetchColumn();

    // Any rejected?
    $stmt = $pdo->prepare(
        'SELECT COUNT(*) FROM loan_guarantors WHERE loan_id = ? AND status = "rejected"'
    );
    $stmt->execute([$loanId]);
    $rejected = (int)$stmt->fetchColumn();

    if ($rejected > 0) {
        // Loan cannot proceed — leave status as guarantor_pending but flagged
        // (Super Admin will see the rejected guarantor and can still reject manually)
    } elseif ($pending === 0) {
        // Everyone accepted → ready for review
        $stmt = $pdo->prepare(
            'UPDATE loans SET status = "under_review" WHERE id = ? AND status = "guarantor_pending"'
        );
        $stmt->execute([$loanId]);
    }

    return true;
}

/**
 * Super Admin approves / rejects.
 * Sets interest_percent, recalculates total_payable, and updates status.
 */
function loan_evaluate(int $loanId, int $adminId, string $decision,
                       float $interestPercent = 0, ?string $note = null): bool
{
    if (!in_array($decision, ['approved', 'rejected', 'disbursed'], true)) return false;
    if (!is_finite($interestPercent) || $interestPercent < 0 || $interestPercent > 100) return false;

    $pdo = db();
    $centralLockHeld = false;
    if ($decision === 'disbursed') {
        $lock = $pdo->query("SELECT GET_LOCK('smart_community_central_fund', 10)")->fetchColumn();
        if ((int)$lock !== 1) return false;
        $centralLockHeld = true;
    }

    try {
        $pdo->beginTransaction();
        $stmt = $pdo->prepare('SELECT * FROM loans WHERE id = ? FOR UPDATE');
        $stmt->execute([$loanId]);
        $loan = $stmt->fetch();
        if (!$loan) { $pdo->rollBack(); return false; }

        if ($decision === 'approved' && $loan['status'] !== 'under_review') {
            $pdo->rollBack(); return false;
        }
        if ($decision === 'rejected' && !in_array($loan['status'], ['pending','guarantor_pending','under_review','approved'], true)) {
            $pdo->rollBack(); return false;
        }
        if ($decision === 'disbursed' && $loan['status'] !== 'approved') {
            $pdo->rollBack(); return false;
        }

        if ($decision === 'rejected') {
            $stmt = $pdo->prepare(
                'UPDATE loans SET status = "rejected", approved_by = ?, approved_at = NOW(), rejection_note = ?
                 WHERE id = ? AND status IN ("pending","guarantor_pending","under_review","approved")'
            );
            $stmt->execute([$adminId, $note, $loanId]);
            $ok = $stmt->rowCount() === 1;
            $pdo->commit();
            return $ok;
        }

        $amount = (float)$loan['amount'];
        $interest = $interestPercent;
        $total = $amount + ($amount * $interest / 100);

        if ($decision === 'approved') {
            $stmt = $pdo->prepare(
                'UPDATE loans SET status = "approved", approved_by = ?, approved_at = NOW(),
                                  interest_percent = ?, total_payable = ?
                 WHERE id = ? AND status = "under_review"'
            );
            $stmt->execute([$adminId, $interest, $total, $loanId]);
            $ok = $stmt->rowCount() === 1;
            $pdo->commit();
            return $ok;
        }

        // Recheck central funds while holding the same named lock used by allocations.
        require_once __DIR__ . '/allocations_repo.php';
        $lendable = central_fund_position()['available'];
        if ($lendable < 0 || $amount > $lendable + 0.001) {
            $pdo->rollBack();
            return false;
        }
        $stmt = $pdo->prepare(
            'UPDATE loans SET status = "repaying", approved_by = ?, approved_at = NOW(),
                              disbursed_at = NOW(), interest_percent = ?, total_payable = ?
             WHERE id = ? AND status = "approved"'
        );
        $stmt->execute([$adminId, $interest, $total, $loanId]);
        if ($stmt->rowCount() !== 1) { $pdo->rollBack(); return false; }
        $pdo->commit();
        return true;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    } finally {
        if ($centralLockHeld) $pdo->query("SELECT RELEASE_LOCK('smart_community_central_fund')");
    }
}

/**
 * Create a pending repayment while holding the loan row lock. The verified and
 * pending totals are recalculated inside the transaction, so simultaneous
 * submissions cannot collectively exceed the remaining payable amount.
 */
function loan_create_repayment(int $loanId, int $memberId, float $amount, string $method,
                               ?string $referenceNo, string $proofImage): int
{
    if (!is_finite($amount) || $amount <= 0) {
        throw new InvalidArgumentException('Repayment amount must be positive.');
    }
    if (!in_array($method, ['easypaisa', 'bank', 'cash', 'other'], true)) {
        throw new InvalidArgumentException('Invalid payment method.');
    }

    $pdo = db();
    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare('SELECT member_id, total_payable, status FROM loans WHERE id = ? FOR UPDATE');
        $stmt->execute([$loanId]);
        $loan = $stmt->fetch();
        if (!$loan || (int)$loan['member_id'] !== $memberId) {
            throw new RuntimeException('Loan not found or access denied.');
        }
        if (!in_array($loan['status'], ['disbursed', 'repaying'], true)) {
            throw new RuntimeException('This loan is not currently accepting repayments.');
        }

        $stmt = $pdo->prepare(
            'SELECT COALESCE(SUM(amount), 0) FROM loan_repayments
             WHERE loan_id = ? AND status IN ("verified", "pending")'
        );
        $stmt->execute([$loanId]);
        $committedAndPending = (float)$stmt->fetchColumn();
        $remaining = max(0, (float)$loan['total_payable'] - $committedAndPending);
        if ($amount > $remaining + 0.001) {
            throw new RuntimeException(
                'Amount exceeds the remaining allowable balance (' . number_format($remaining, 2) .
                '), including repayments already awaiting verification.'
            );
        }

        $stmt = $pdo->prepare(
            'INSERT INTO loan_repayments
               (loan_id, amount, method, reference_no, proof_image, status)
             VALUES (?, ?, ?, ?, ?, "pending")'
        );
        $stmt->execute([$loanId, $amount, $method, $referenceNo ?: null, $proofImage]);
        $repaymentId = (int)$pdo->lastInsertId();

        $pdo->prepare(
            'UPDATE loans SET status = "repaying" WHERE id = ? AND status IN ("disbursed", "repaying")'
        )->execute([$loanId]);

        $pdo->commit();
        return $repaymentId;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}

/** Verify/reject one repayment safely and prevent verified totals exceeding the loan payable. */
function loan_process_repayment(int $repaymentId, string $decision, int $adminId, ?string $note = null): array
{
    if (!in_array($decision, ['verified', 'rejected'], true)) {
        throw new InvalidArgumentException('Invalid repayment decision.');
    }
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare(
            'SELECT r.*, l.member_id, l.total_payable, l.status AS loan_status
             FROM loan_repayments r JOIN loans l ON l.id = r.loan_id
             WHERE r.id = ? FOR UPDATE'
        );
        $stmt->execute([$repaymentId]);
        $rep = $stmt->fetch();
        if (!$rep || $rep['status'] !== 'pending') {
            throw new RuntimeException('Repayment not found or already processed.');
        }

        // Lock the loan row too, serializing multiple repayment verifications for this loan.
        $stmt = $pdo->prepare('SELECT total_payable, status FROM loans WHERE id = ? FOR UPDATE');
        $stmt->execute([(int)$rep['loan_id']]);
        $loan = $stmt->fetch();
        if (!$loan || !in_array($loan['status'], ['repaying', 'disbursed'], true)) {
            throw new RuntimeException('This loan is not accepting repayments.');
        }

        if ($decision === 'verified') {
            $stmt = $pdo->prepare(
                'SELECT COALESCE(SUM(amount),0) FROM loan_repayments
                 WHERE loan_id = ? AND status = "verified"'
            );
            $stmt->execute([(int)$rep['loan_id']]);
            $alreadyRepaid = (float)$stmt->fetchColumn();
            if ($alreadyRepaid + (float)$rep['amount'] > (float)$loan['total_payable'] + 0.001) {
                throw new RuntimeException('This repayment exceeds the remaining amount payable. Reject it or ask the member to correct the amount.');
            }
        }

        $stmt = $pdo->prepare(
            'UPDATE loan_repayments SET status = ?, verified_by = ?, verified_at = NOW(), rejection_note = ?
             WHERE id = ? AND status = "pending"'
        );
        $stmt->execute([$decision, $adminId, $note ?: null, $repaymentId]);
        if ($stmt->rowCount() !== 1) throw new RuntimeException('Repayment was already processed.');

        $completed = false;
        if ($decision === 'verified') {
            $stmt = $pdo->prepare(
                'SELECT COALESCE(SUM(amount),0) FROM loan_repayments
                 WHERE loan_id = ? AND status = "verified"'
            );
            $stmt->execute([(int)$rep['loan_id']]);
            $repaid = (float)$stmt->fetchColumn();
            if ($repaid + 0.001 >= (float)$loan['total_payable']) {
                $pdo->prepare('UPDATE loans SET status = "completed" WHERE id = ? AND status IN ("repaying","disbursed")')
                    ->execute([(int)$rep['loan_id']]);
                $completed = true;
            }
        }
        $pdo->commit();
        $rep['completed'] = $completed;
        return $rep;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}

/** Total verified repayments for a loan. */
function loan_repaid_total(int $loanId): float
{
    $stmt = db()->prepare(
        'SELECT COALESCE(SUM(amount),0) FROM loan_repayments
         WHERE loan_id = ? AND status = "verified"'
    );
    $stmt->execute([$loanId]);
    return (float)$stmt->fetchColumn();
}

/** Pending repayments for a loan. */
function loan_pending_repayment_total(int $loanId): float
{
    $stmt = db()->prepare(
        'SELECT COALESCE(SUM(amount),0) FROM loan_repayments
         WHERE loan_id = ? AND status = "pending"'
    );
    $stmt->execute([$loanId]);
    return (float)$stmt->fetchColumn();
}

/** Return the loan with computed remaining balance. */
function loan_with_balance(int $loanId): ?array
{
    $loan = loan_find($loanId);
    if (!$loan) return null;
    $repaid = loan_repaid_total($loanId);
    $loan['repaid']    = $repaid;
    $loan['remaining'] = max(0, (float)$loan['total_payable'] - $repaid);
    return $loan;
}

/** Rule: member cannot apply if they have an active (unpaid) loan. */
function member_has_active_loan(int $memberId): bool
{
    $stmt = db()->prepare(
        'SELECT COUNT(*) FROM loans
         WHERE member_id = ?
           AND status IN ("pending","guarantor_pending","under_review",
                          "approved","disbursed","repaying")'
    );
    $stmt->execute([$memberId]);
    return (int)$stmt->fetchColumn() > 0;
}

/** Counts for dashboards. */
function loans_stats(): array
{
    $pdo = db();
    return [
        'pending_review' => (int)$pdo->query(
            'SELECT COUNT(*) FROM loans WHERE status = "under_review"'
        )->fetchColumn(),
        'active'         => (int)$pdo->query(
            'SELECT COUNT(*) FROM loans WHERE status IN ("approved","disbursed","repaying")'
        )->fetchColumn(),
        'total_disbursed'=> (float)$pdo->query(
            'SELECT COALESCE(SUM(amount),0) FROM loans WHERE status IN ("repaying","completed")'
        )->fetchColumn(),
        'total_repaid'   => (float)$pdo->query(
            'SELECT COALESCE(SUM(amount),0) FROM loan_repayments WHERE status = "verified"'
        )->fetchColumn(),
    ];
}

/** Members eligible to be guarantors: active, not the applicant. */
function eligible_guarantors(int $excludeUserId): array
{
    $stmt = db()->prepare(
        'SELECT id, full_name, email FROM users
         WHERE status = "active" AND id <> ? AND role IN ("member","category_admin")
         ORDER BY full_name'
    );
    $stmt->execute([$excludeUserId]);
    return $stmt->fetchAll();
}

/**
 * Total principal currently "out" — approved/disbursed/repaying loans.
 * Repaid amount for those loans is NOT subtracted (money hasn't come back to fund yet).
 */
function loans_outstanding_principal(): float
{
    $stmt = db()->prepare(
        'SELECT COALESCE(SUM(amount),0) FROM loans
         WHERE status = "repaying"'
    );
    $stmt->execute();
    return (float)$stmt->fetchColumn();
}

/**
 * Lendable amount = central fund available − outstanding loan principal.
 * Doesn't go below 0.
 */
function loans_lendable_amount(): float
{
    require_once __DIR__ . '/allocations_repo.php';
    // central_fund_position()['available'] already subtracts outstanding loans
    return max(0, central_fund_position()['available']);
}

/**
 * Borrower credibility summary for Super Admin decisions.
 */
function borrower_credibility(int $memberId): array
{
    $pdo = db();

    $stmt = $pdo->prepare(
        'SELECT
            COUNT(*) AS total,
            SUM(status = "completed") AS completed,
            SUM(status = "rejected")  AS rejected,
            SUM(status IN ("approved","disbursed","repaying")) AS active,
            COALESCE(SUM(CASE WHEN status IN ("completed","repaying")
                              THEN amount END),0) AS total_borrowed
         FROM loans WHERE member_id = ?'
    );
    $stmt->execute([$memberId]);
    $loans = $stmt->fetch() ?: [];

    $stmt = $pdo->prepare(
        'SELECT COALESCE(SUM(CASE WHEN status="verified" THEN amount END),0) AS verified,
                COUNT(*) AS entries
         FROM contributions WHERE member_id = ?'
    );
    $stmt->execute([$memberId]);
    $contrib = $stmt->fetch() ?: ['verified'=>0, 'entries'=>0];

    $stmt = $pdo->prepare(
        'SELECT COUNT(*) AS asked,
                SUM(status = "accepted") AS accepted,
                SUM(status = "rejected") AS rejected
         FROM loan_guarantors WHERE guarantor_id = ?'
    );
    $stmt->execute([$memberId]);
    $guar = $stmt->fetch() ?: ['asked'=>0,'accepted'=>0,'rejected'=>0];

    $completed = (int)($loans['completed'] ?? 0);
    $total     = (int)($loans['total'] ?? 0);

    return [
        'loans_total'      => $total,
        'loans_completed'  => $completed,
        'loans_rejected'   => (int)($loans['rejected'] ?? 0),
        'loans_active'     => (int)($loans['active'] ?? 0),
        'total_borrowed'   => (float)($loans['total_borrowed'] ?? 0),
        'contrib_verified' => (float)$contrib['verified'],
        'contrib_entries'  => (int)$contrib['entries'],
        'guar_asked'       => (int)$guar['asked'],
        'guar_accepted'    => (int)$guar['accepted'],
        'guar_rejected'    => (int)$guar['rejected'],
        'repaid_ratio'     => $total > 0 ? ($completed / $total) : 0,
    ];
}

/**
 * Guarantor credibility snapshot.
 */
function guarantor_credibility(int $userId): array
{
    $pdo = db();

    $stmt = $pdo->prepare(
        'SELECT COALESCE(SUM(CASE WHEN status="verified" THEN amount END),0)
         FROM contributions WHERE member_id = ?'
    );
    $stmt->execute([$userId]);
    $contributed = (float)$stmt->fetchColumn();

    $stmt = $pdo->prepare('SELECT created_at FROM users WHERE id = ?');
    $stmt->execute([$userId]);
    $joined = $stmt->fetchColumn();
    $ageDays = $joined ? (int)((time() - strtotime($joined)) / 86400) : 0;

    $stmt = $pdo->prepare(
        'SELECT COUNT(*) AS total,
                SUM(status = "completed") AS completed,
                SUM(status IN ("repaying","approved","disbursed")) AS active,
                SUM(status = "rejected") AS rejected
         FROM loans WHERE member_id = ?'
    );
    $stmt->execute([$userId]);
    $loans = $stmt->fetch() ?: [];

    $stmt = $pdo->prepare(
        'SELECT COUNT(*) AS asked,
                SUM(status = "accepted") AS accepted,
                SUM(status = "rejected") AS rejected
         FROM loan_guarantors WHERE guarantor_id = ?'
    );
    $stmt->execute([$userId]);
    $guar = $stmt->fetch() ?: [];

    $completed = (int)($loans['completed'] ?? 0);
    $total     = (int)($loans['total'] ?? 0);
    $active    = (int)($loans['active'] ?? 0);

    return [
        'contributed'   => $contributed,
        'age_days'      => $ageDays,
        'loans_total'   => $total,
        'loans_completed' => $completed,
        'loans_active'  => $active,
        'loans_rejected'=> (int)($loans['rejected'] ?? 0),
        'guar_asked'    => (int)($guar['asked'] ?? 0),
        'guar_accepted' => (int)($guar['accepted'] ?? 0),
        'guar_rejected' => (int)($guar['rejected'] ?? 0),
        'has_active_loan' => $active > 0,
        'trust_score'   => _guarantor_trust_score($contributed, $ageDays, $completed, $total, $active),
    ];
}

/**
 * Simple trust score 0–100. Purely heuristic — used only as a visual hint.
 */
function _guarantor_trust_score(float $contributed, int $ageDays, int $completed, int $total, int $active): int
{
    $score = 0;

    // Contribution (max 40)
    $score += min(40, (int)($contributed / 500 * 10));

    // Account age (max 20)
    $score += min(20, (int)($ageDays / 30 * 3));

    // Repayment history (max 30)
    if ($total > 0) {
        $score += (int)(($completed / $total) * 30);
    }

    // Penalty: active loan reduces score
    if ($active > 0) $score -= 15;

    return max(0, min(100, $score));
}