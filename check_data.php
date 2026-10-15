<?php
require 'config/db.php';
$pdo = db();
$projectId = 1;
$contrib = $pdo->query("SELECT SUM(amount) FROM contributions WHERE project_id = $projectId AND status = 'verified'")->fetchColumn();
$alloc = $pdo->query("SELECT SUM(amount) FROM allocations WHERE project_id = $projectId")->fetchColumn();
$expense = $pdo->query("SELECT SUM(amount) FROM expenses WHERE project_id = $projectId AND status = 'verified'")->fetchColumn();

$title = $pdo->query("SELECT title FROM projects WHERE id = $projectId")->fetchColumn();

echo "Project: $title\n";
echo "Verified Contributions: " . ($contrib ?: 0) . "\n";
echo "Allocations: " . ($alloc ?: 0) . "\n";
echo "Verified Expenses: " . ($expense ?: 0) . "\n";
