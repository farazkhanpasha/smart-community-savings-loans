<?php
require_once __DIR__ . '/../config/db.php';

function poll_create(string $question, ?string $description, array $options, int $createdBy, ?string $closesAt = null): int
{
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare(
            'INSERT INTO polls (question, description, created_by, is_active, closes_at)
             VALUES (?, ?, ?, 1, ?)'
        );
        $stmt->execute([$question, $description ?: null, $createdBy, $closesAt ?: null]);
        $pollId = (int)$pdo->lastInsertId();

        $insOpt = $pdo->prepare('INSERT INTO poll_options (poll_id, option_text) VALUES (?, ?)');
        foreach ($options as $opt) {
            $opt = trim($opt);
            if ($opt === '') continue;
            $insOpt->execute([$pollId, $opt]);
        }
        $pdo->commit();
        return $pollId;
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
}

function poll_find(int $id): ?array
{
    $stmt = db()->prepare(
        'SELECT p.*, u.full_name AS creator_name
         FROM polls p JOIN users u ON u.id = p.created_by
         WHERE p.id = ? LIMIT 1'
    );
    $stmt->execute([$id]);
    return $stmt->fetch() ?: null;
}

function poll_options(int $pollId): array
{
    $stmt = db()->prepare('SELECT * FROM poll_options WHERE poll_id = ? ORDER BY id');
    $stmt->execute([$pollId]);
    return $stmt->fetchAll();
}

/** Returns options with vote counts. */
function poll_options_with_counts(int $pollId): array
{
    $stmt = db()->prepare(
        'SELECT o.id, o.option_text,
                COUNT(v.id) AS votes
         FROM poll_options o
         LEFT JOIN poll_votes v ON v.option_id = o.id
         WHERE o.poll_id = ?
         GROUP BY o.id, o.option_text
         ORDER BY o.id'
    );
    $stmt->execute([$pollId]);
    return $stmt->fetchAll();
}

function poll_total_votes(int $pollId): int
{
    $stmt = db()->prepare(
        'SELECT COUNT(*) FROM poll_votes v
         JOIN poll_options o ON o.id = v.option_id
         WHERE o.poll_id = ?'
    );
    $stmt->execute([$pollId]);
    return (int)$stmt->fetchColumn();
}

/** Did $userId already vote on this poll? Returns option_id or null. */
function poll_user_vote(int $pollId, int $userId): ?int
{
    $stmt = db()->prepare(
        'SELECT v.option_id FROM poll_votes v
         JOIN poll_options o ON o.id = v.option_id
         WHERE o.poll_id = ? AND v.member_id = ? LIMIT 1'
    );
    $stmt->execute([$pollId, $userId]);
    $val = $stmt->fetchColumn();
    return $val === false ? null : (int)$val;
}

function poll_vote(int $pollId, int $optionId, int $userId): bool
{
    // Validate option belongs to poll
    $stmt = db()->prepare('SELECT 1 FROM poll_options WHERE id = ? AND poll_id = ?');
    $stmt->execute([$optionId, $pollId]);
    if (!$stmt->fetchColumn()) return false;

    // Insert (unique key prevents double-vote)
    try {
        $stmt = db()->prepare(
            'INSERT INTO poll_votes (poll_id, option_id, member_id) VALUES (?, ?, ?)'
        );
        $stmt->execute([$pollId, $optionId, $userId]);
        return true;
    } catch (PDOException $e) {
        return false;
    }
}

function polls_all(): array
{
    $stmt = db()->prepare(
        'SELECT p.*, u.full_name AS creator_name,
                (SELECT COUNT(*) FROM poll_votes v
                 JOIN poll_options o ON o.id = v.option_id
                 WHERE o.poll_id = p.id) AS vote_count
         FROM polls p
         JOIN users u ON u.id = p.created_by
         ORDER BY p.created_at DESC'
    );
    $stmt->execute();
    return $stmt->fetchAll();
}

function poll_toggle_active(int $pollId): void
{
    db()->prepare('UPDATE polls SET is_active = 1 - is_active WHERE id = ?')->execute([$pollId]);
}

/**
 * Update poll fields (question, description, closes_at, is_active).
 */
function poll_update(int $pollId, string $question, ?string $description, ?string $closesAt = null): void
{
    $stmt = db()->prepare(
        'UPDATE polls SET question = ?, description = ?, closes_at = ? WHERE id = ?'
    );
    $stmt->execute([$question, $description ?: null, $closesAt ?: null, $pollId]);
}

/**
 * Replace all options for a poll.
 * Deletes existing options (and their votes via cascade) and inserts new ones.
 * WARNING: any votes on the removed options are lost.
 */
function poll_replace_options(int $pollId, array $options): void
{
    $pdo = db();
    $pdo->beginTransaction();
    try {
        // Delete all existing options (cascade removes poll_votes)
        $pdo->prepare('DELETE FROM poll_options WHERE poll_id = ?')->execute([$pollId]);

        // Insert new options
        $ins = $pdo->prepare('INSERT INTO poll_options (poll_id, option_text) VALUES (?, ?)');
        foreach ($options as $opt) {
            $opt = trim($opt);
            if ($opt === '') continue;
            $ins->execute([$pollId, $opt]);
        }
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
}

/**
 * Delete a poll entirely. Options and votes go with it (cascade).
 */
function poll_delete(int $pollId): void
{
    db()->prepare('DELETE FROM polls WHERE id = ?')->execute([$pollId]);
}

/**
 * Does this poll already have any votes?
 * If yes, changing its options is destructive (votes are lost).
 */
function poll_has_votes(int $pollId): bool
{
    $stmt = db()->prepare(
        'SELECT COUNT(*) FROM poll_votes v
         JOIN poll_options o ON o.id = v.option_id
         WHERE o.poll_id = ?'
    );
    $stmt->execute([$pollId]);
    return (int)$stmt->fetchColumn() > 0;
}