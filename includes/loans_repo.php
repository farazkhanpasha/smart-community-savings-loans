<?php
require_once __DIR__ . '/../config/db.php';

/**
 * Active (open/unpaid) loan statuses that block a member from opening another loan.
 * Must stay consistent between loan_create() and member_has_active_loan().
 */
const LOAN_ACTIVE_STATUSES = [
    'pending',
    'guarantor_pending',
    'under_review',
    'approved',
    'disbursed',
    'repaying',
];

/**
 * Create a loan application.
 * Enforces the active-loan restriction atomically inside the transaction by
 * locking the applicant's users row before checking existing active loans.
 * Returns the new loan ID.
 */
function loan_create(array $data): int
{
    $memberId = (int)($data['member_id'] ?? 0);
    $amount   = (float)($data['amount'] ?? 0);
    $reason   = trim((string)($data['reason'] ?? ''));
    $docPath  = $data['document_path'] ?? null;
    $rawGids  = $data['guarantor_ids'] ?? null;

    if ($memberId <= 0) {
        throw new InvalidArgumentException('Invalid applicant.');
    }
    if (!money_amount_is_valid($data['amount'] ?? null)) {
        throw new InvalidArgumentException('Loan amount must be positive and use no more than two decimal places.');
    }
    if (strlen($reason) < 10) {
        throw new InvalidArgumentException('Please provide a reason (at least 10 characters).');
    }
    if (!is_array($rawGids) || count($rawGids) < 1 || count($rawGids) > 3) {
        throw new InvalidArgumentException('Please select between 1 and 3 guarantors.');
    }

    $guarantorIds = array_map('intval', array_values($rawGids));
    if (count($guarantorIds) !== count(array_unique($guarantorIds))) {
        throw new InvalidArgumentException('Duplicate guarantors are not allowed.');
    }
    foreach ($guarantorIds as $gid) {
        if ($gid <= 0) {
            throw new InvalidArgumentException('Invalid guarantor ID.');
        }
        if ($gid === $memberId) {
            throw new InvalidArgumentException('You cannot be your own guarantor.');
        }
    }

    $pdo     = db();
    $started = !$pdo->inTransaction();
    if ($started) {
        $pdo->beginTransaction();
    }

    try {
        // Lock the applicant row first so concurrent applications for the same member serialize.
        $uStmt = $pdo->prepare('SELECT id, status, role FROM users WHERE id = ? FOR UPDATE');
        $uStmt->execute([$memberId]);
        $applicant = $uStmt->fetch();
        if (!$applicant || $applicant['status'] !== 'active') {
            throw new InvalidArgumentException('Applicant account is invalid or inactive.');
        }
        if (!in_array($applicant['role'], ['member', 'category_admin'], true)) {
            throw new InvalidArgumentException('This account role is not eligible to apply for a loan.');
        }

        // Locking read against the latest committed state avoids REPEATABLE READ snapshot staleness.
        $statusPlace = implode(',', array_fill(0, count(LOAN_ACTIVE_STATUSES), '?'));
        $aStmt = $pdo->prepare(
            "SELECT id FROM loans
             WHERE member_id = ? AND status IN ($statusPlace)
             LIMIT 1 FOR UPDATE"
        );
        $aStmt->execute(array_merge([$memberId], LOAN_ACTIVE_STATUSES));
        if ($aStmt->fetchColumn() !== false) {
            throw new RuntimeException('You already have an active loan. Repay it before applying for a new one.');
        }

        // Validate that each guarantor exists, is active, and is an eligible member/category_admin
        $place = implode(',', array_fill(0, count($guarantorIds), '?'));
        $vStmt = $pdo->prepare(
            "SELECT id FROM users
             WHERE id IN ($place)
               AND status = 'active'
               AND role IN ('member', 'category_admin')
               AND id <> ?"
        );
        $vStmt->execute(array_merge($guarantorIds, [$memberId]));
        $validIds = array_map('intval', array_column($vStmt->fetchAll(), 'id'));
        if (count($validIds) !== count($guarantorIds)) {
            throw new InvalidArgumentException('One or more selected guarantors are invalid or ineligible.');
        }

        $total = $amount; // interest applied later by Super Admin
        $stmt  = $pdo->prepare(
            'INSERT INTO loans
               (member_id, amount, interest_percent, total_payable, reason, document_path, status)
             VALUES (?, ?, 0, ?, ?, ?, "guarantor_pending")'
        );
        $stmt->execute([
            $memberId,
            $amount,
            $total,
            $reason,
            $docPath,
        ]);
        $loanId = (int)$pdo->lastInsertId();
        if ($loanId <= 0) {
            throw new RuntimeException('Failed to insert loan record.');
        }

        foreach ($guarantorIds as $gid) {
            loan_add_guarantor($loanId, $gid);
        }

        if ($started) {
            $pdo->commit();
        }
        return $loanId;
    } catch (Throwable $e) {
        if ($started && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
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
    $started = !$pdo->inTransaction();
    if ($started) $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare(
            'SELECT g.loan_id, l.status AS loan_status
             FROM loan_guarantors g
             JOIN loans l ON l.id = g.loan_id
             WHERE g.id = ? AND g.guarantor_id = ? LIMIT 1 FOR UPDATE'
        );
        $stmt->execute([$guarantorRowId, $userId]);
        $row = $stmt->fetch();
        if (!$row || $row['loan_status'] !== 'guarantor_pending') {
            if ($started) $pdo->rollBack();
            return false;
        }
        $loanId = (int)$row['loan_id'];

        $stmt = $pdo->prepare(
            'UPDATE loan_guarantors
             SET status = ?, responded_at = NOW()
             WHERE id = ? AND guarantor_id = ? AND status = "pending"'
        );
        $stmt->execute([$decision, $guarantorRowId, $userId]);
        if ($stmt->rowCount() === 0) {
            if ($started) $pdo->rollBack();
            return false;
        }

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
            // Loan stays in guarantor_pending so borrower can replace/cancel or Super Admin can decide
        } elseif ($pending === 0) {
            // Everyone accepted → ready for review
            $stmt = $pdo->prepare(
                'UPDATE loans SET status = "under_review" WHERE id = ? AND status = "guarantor_pending"'
            );
            $stmt->execute([$loanId]);
        }

        if ($started) $pdo->commit();
        return true;
    } catch (Throwable $e) {
        if ($started && $pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}

/**
 * Remove a pending or rejected guarantor while the loan is still awaiting guarantors.
 * If all remaining guarantors have already accepted, the loan advances to under_review.
 */
function loan_remove_guarantor(int $loanId, int $guarantorRowId, int $memberId): bool
{
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare('SELECT id, member_id, status FROM loans WHERE id = ? FOR UPDATE');
        $stmt->execute([$loanId]);
        $loan = $stmt->fetch();
        if (!$loan || (int)$loan['member_id'] !== $memberId) {
            throw new RuntimeException('Loan not found or access denied.');
        }
        if ($loan['status'] !== 'guarantor_pending') {
            throw new RuntimeException('Guarantors can only be changed while the loan is awaiting guarantors.');
        }

        $stmt = $pdo->prepare('SELECT COUNT(*) FROM loan_guarantors WHERE loan_id = ?');
        $stmt->execute([$loanId]);
        if ((int)$stmt->fetchColumn() <= 1) {
            throw new RuntimeException('A loan must have at least one guarantor. Add another guarantor first before removing this one.');
        }

        $stmt = $pdo->prepare(
            'DELETE FROM loan_guarantors
             WHERE id = ? AND loan_id = ? AND status IN ("pending", "rejected")'
        );
        $stmt->execute([$guarantorRowId, $loanId]);
        if ($stmt->rowCount() !== 1) {
            throw new RuntimeException('Only pending or rejected guarantors can be removed.');
        }

        $stmt = $pdo->prepare(
            'SELECT
                SUM(status = "pending") AS pending_cnt,
                SUM(status = "rejected") AS rejected_cnt
             FROM loan_guarantors WHERE loan_id = ?'
        );
        $stmt->execute([$loanId]);
        $counts = $stmt->fetch();
        if ((int)($counts['pending_cnt'] ?? 0) === 0 && (int)($counts['rejected_cnt'] ?? 0) === 0) {
            $pdo->prepare(
                'UPDATE loans SET status = "under_review" WHERE id = ? AND status = "guarantor_pending"'
            )->execute([$loanId]);
        }

        $pdo->commit();
        return true;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}

/**
 * Add a new active guarantor while the loan is still awaiting guarantors.
 */
function loan_add_guarantor_by_member(int $loanId, int $newGuarantorId, int $memberId): void
{
    if ($newGuarantorId <= 0 || $newGuarantorId === $memberId) {
        throw new InvalidArgumentException('Please select a valid guarantor.');
    }

    $pdo = db();
    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare('SELECT id, member_id, status FROM loans WHERE id = ? FOR UPDATE');
        $stmt->execute([$loanId]);
        $loan = $stmt->fetch();
        if (!$loan || (int)$loan['member_id'] !== $memberId) {
            throw new RuntimeException('Loan not found or access denied.');
        }
        if ($loan['status'] !== 'guarantor_pending') {
            throw new RuntimeException('Guarantors can only be added while the loan is awaiting guarantors.');
        }

        $stmt = $pdo->prepare('SELECT COUNT(*) FROM loan_guarantors WHERE loan_id = ?');
        $stmt->execute([$loanId]);
        if ((int)$stmt->fetchColumn() >= 3) {
            throw new RuntimeException('A loan can have at most 3 guarantors. Remove a pending or rejected guarantor first.');
        }

        $stmt = $pdo->prepare(
            'SELECT id FROM users
             WHERE id = ? AND status = "active" AND role IN ("member", "category_admin")
             LIMIT 1'
        );
        $stmt->execute([$newGuarantorId]);
        if (!$stmt->fetchColumn()) {
            throw new RuntimeException('Selected guarantor is not eligible.');
        }

        $stmt = $pdo->prepare(
            'SELECT 1 FROM loan_guarantors WHERE loan_id = ? AND guarantor_id = ? LIMIT 1'
        );
        $stmt->execute([$loanId, $newGuarantorId]);
        if ($stmt->fetchColumn()) {
            throw new RuntimeException('This member is already a guarantor on this loan.');
        }

        $stmt = $pdo->prepare(
            'INSERT INTO loan_guarantors (loan_id, guarantor_id, status) VALUES (?, ?, "pending")'
        );
        $stmt->execute([$loanId, $newGuarantorId]);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}

/**
 * Allow an applicant to cancel a loan while it is still awaiting guarantors.
 */
function loan_cancel_by_member(int $loanId, int $memberId): bool
{
    $stmt = db()->prepare(
        'UPDATE loans
         SET status = "rejected", rejection_note = "Cancelled by applicant."
         WHERE id = ? AND member_id = ? AND status = "guarantor_pending"'
    );
    $stmt->execute([$loanId, $memberId]);
    return $stmt->rowCount() === 1;
}

/**
 * Super Admin approves / rejects.
 * Sets interest_percent, recalculates total_payable, and updates status.
 */
function loan_evaluate(int $loanId, int $adminId, string $decision,
                       float $interestPercent = 0, ?string $note = null): bool
{
    if (!in_array($decision, ['approved', 'rejected', 'disbursed'], true)) return false;
    if (!is_finite($interestPercent) || $interestPercent < 0 || $interestPercent > 100
        || abs($interestPercent - round($interestPercent, 2)) > 0.0000001) return false;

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

        if ($decision === 'approved' && !in_array($loan['status'], ['guarantor_pending', 'under_review'], true)) {
            $pdo->rollBack(); return false;
        }
        if ($decision === 'rejected' && !in_array($loan['status'], ['pending','guarantor_pending','under_review','approved'], true)) {
            $pdo->rollBack(); return false;
        }
        if ($decision === 'disbursed' && ($loan['status'] !== 'approved' || !empty($loan['disbursed_at']))) {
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
                 WHERE id = ? AND status IN ("guarantor_pending", "under_review")'
            );
            $stmt->execute([$adminId, $interest, $total, $loanId]);
            $ok = $stmt->rowCount() === 1;
            $pdo->commit();
            return $ok;
        }

        // Recheck central funds while holding the same named lock used by allocations.
        require_once __DIR__ . '/allocations_repo.php';
        $lendable = central_fund_position()['available'];
        if ($lendable < 0 || round($amount, 2) > round((float)$lendable, 2)) {
            $pdo->rollBack();
            return false;
        }
        // Disbursement records its timestamp and moves the loan into the repayment lifecycle.
        // Keep approved_by, approved_at, interest_percent, and total_payable unchanged.
        $stmt = $pdo->prepare(
            'UPDATE loans SET status = "repaying", disbursed_at = NOW()
             WHERE id = ? AND status = "approved" AND disbursed_at IS NULL'
        );
        $stmt->execute([$loanId]);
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
    if (!money_amount_is_valid($amount)) {
        throw new InvalidArgumentException('Repayment amount must be positive and use no more than two decimal places.');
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
        if (round($amount, 2) > round($remaining, 2)) {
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
            if (round($alreadyRepaid + (float)$rep['amount'], 2) > round((float)$loan['total_payable'], 2)) {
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
            if (round($repaid, 2) >= round((float)$loan['total_payable'], 2)) {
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
    $statusPlace = implode(',', array_fill(0, count(LOAN_ACTIVE_STATUSES), '?'));
    $stmt = db()->prepare(
        "SELECT COUNT(*) FROM loans
         WHERE member_id = ?
           AND status IN ($statusPlace)"
    );
    $stmt->execute(array_merge([$memberId], LOAN_ACTIVE_STATUSES));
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
            'SELECT COALESCE(SUM(amount),0) FROM loans
             WHERE status IN ("disbursed","repaying","completed","defaulted")'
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
         WHERE status IN ("disbursed", "repaying")'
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
function borrower_credibility(int $memberId, ?int $excludeLoanId = null): array
{
    $pdo = db();

    $sql = 'SELECT
                COALESCE(SUM(status IN ("disbursed","repaying","completed","defaulted")), 0) AS total,
                COALESCE(SUM(status = "completed"), 0) AS completed,
                COALESCE(SUM(status = "rejected"), 0)  AS rejected,
                COALESCE(SUM(status = "defaulted"), 0) AS defaulted,
                COALESCE(SUM(status IN ("disbursed","repaying")), 0) AS active,
                COALESCE(SUM(CASE WHEN status IN ("disbursed","repaying","completed","defaulted")
                                  THEN amount END), 0) AS total_borrowed
            FROM loans
            WHERE member_id = ?';
    $args = [$memberId];
    if ($excludeLoanId !== null && $excludeLoanId > 0) {
        $sql .= ' AND id <> ?';
        $args[] = $excludeLoanId;
    }

    $stmt = $pdo->prepare($sql);
    $stmt->execute($args);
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
                COALESCE(SUM(status = "accepted"), 0) AS accepted,
                COALESCE(SUM(status = "rejected"), 0) AS rejected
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
        'loans_defaulted'  => (int)($loans['defaulted'] ?? 0),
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
    $ageDays = $joined ? max(0, (int)((time() - strtotime($joined)) / 86400)) : 0;

    $stmt = $pdo->prepare(
        'SELECT COALESCE(SUM(status IN ("disbursed","repaying","completed","defaulted")), 0) AS total,
                COALESCE(SUM(status = "completed"), 0) AS completed,
                COALESCE(SUM(status IN ("disbursed","repaying")), 0) AS active,
                COALESCE(SUM(status = "rejected"), 0)  AS rejected,
                COALESCE(SUM(status = "defaulted"), 0) AS defaulted
         FROM loans WHERE member_id = ?'
    );
    $stmt->execute([$userId]);
    $loans = $stmt->fetch() ?: [];

    $stmt = $pdo->prepare(
        'SELECT COUNT(*) AS asked,
                COALESCE(SUM(status = "accepted"), 0) AS accepted,
                COALESCE(SUM(status = "rejected"), 0) AS rejected
         FROM loan_guarantors WHERE guarantor_id = ?'
    );
    $stmt->execute([$userId]);
    $guar = $stmt->fetch() ?: [];

    $completed = (int)($loans['completed'] ?? 0);
    $total     = (int)($loans['total'] ?? 0);
    $active    = (int)($loans['active'] ?? 0);
    $defaulted = (int)($loans['defaulted'] ?? 0);

    return [
        'contributed'        => $contributed,
        'age_days'           => $ageDays,
        'loans_total'        => $total,
        'loans_completed'    => $completed,
        'loans_active'       => $active,
        'loans_rejected'     => (int)($loans['rejected'] ?? 0),
        'loans_defaulted'    => $defaulted,
        'guar_asked'         => (int)($guar['asked'] ?? 0),
        'guar_accepted'      => (int)($guar['accepted'] ?? 0),
        'guar_rejected'      => (int)($guar['rejected'] ?? 0),
        'has_active_loan'    => $active > 0,
        'has_defaulted_loan' => $defaulted > 0,
        'trust_score'        => _guarantor_trust_score($contributed, $ageDays, $completed, $total, $active, $defaulted),
    ];
}

/**
 * Simple trust score 0–100. Purely heuristic — used only as a visual hint.
 */
function _guarantor_trust_score(float $contributed, int $ageDays, int $completed, int $total, int $active, int $defaulted = 0): int
{
    $score = 0;

    // Contribution (max 40)
    $score += min(40, (int)($contributed / 500 * 10));

    // Account age (max 20)
    $score += min(20, (int)($ageDays / 30 * 3));

    // Repayment history (max 30; +20 baseline for debt-free members with no borrowing history)
    if ($total > 0) {
        $score += (int)(($completed / $total) * 30);
    } else {
        $score += 20;
    }

    // Penalty: active disbursed loan reduces score
    if ($active > 0) $score -= 15;

    // Penalty: -40 per defaulted loan
    if ($defaulted > 0) $score -= 40 * $defaulted;

    return max(0, min(100, $score));
}
