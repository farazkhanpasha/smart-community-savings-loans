<?php
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/polls_repo.php';
require_once __DIR__ . '/../../includes/audit.php';

$user = require_role('super_admin');

verify_csrf();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect(BASE_URL . 'public/polls/list.php');
}

$id = (int)input('id', 0);
$poll = poll_find($id);
if (!$poll) {
    flash('error', 'Poll not found.');
    redirect(BASE_URL . 'public/polls/list.php');
}

poll_delete($id);
audit('poll.delete', 'poll', $id, ['question' => $poll['question']]);

flash('success', 'Poll deleted.');
redirect(BASE_URL . 'public/polls/list.php');