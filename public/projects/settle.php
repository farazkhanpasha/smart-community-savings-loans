<?php
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/projects_repo.php';
require_once __DIR__ . '/../../includes/audit.php';

$user = require_role('super_admin');

$projectId = (int)input('id', 0);
$project = projects_find($projectId);

if (!$project) {
    flash('error', 'Project not found.');
    redirect(BASE_URL . 'public/projects/manage.php');
}

if ($project['status'] === 'completed') {
    flash('info', 'Project is already settled and completed.');
    redirect(BASE_URL . 'public/projects/view.php?id=' . $projectId);
}
if ($project['status'] === 'cancelled') {
    flash('error', 'Cancelled projects cannot be settled.');
    redirect(BASE_URL . 'public/projects/view.php?id=' . $projectId);
}

$fin = project_financials($projectId);
$surplusPos = project_surplus_position($projectId);
$leftover = $fin['available'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $note = trim(input('note', ''));
    
    try {
        $result = project_settle($projectId, (int)$user['id'], $note);
        $actualReturned = (float)$result['surplus'] + (float)$result['allocation_returned'];
        
        audit('project.settle', 'project', $projectId, [
            'surplus_returned' => $result['surplus'],
            'allocation_returned' => $result['allocation_returned'],
            'total_returned' => $actualReturned,
            'note' => $note
        ]);

        // Notify the Category Admin that their project has been settled
        require_once __DIR__ . '/../../includes/notifications_repo.php';
        if ($project['category_admin_id']) {
            $notifyMsg = "Project '" . $project['title'] . "' has been settled and completed.";
            if ($actualReturned > 0) {
                $notifyMsg .= " " . money($actualReturned) . " was returned to the Central Fund.";
            }
            notify(
                (int)$project['category_admin_id'],
                'Project Settled & Closed',
                $notifyMsg,
                BASE_URL . 'public/projects/view.php?id=' . $projectId
            );
        }

        $msg = "Project settled successfully. ";
        if ($actualReturned > 0) {
            $msg .= money($actualReturned) . " returned to Central Fund.";
        }
        flash('success', $msg);
        redirect(BASE_URL . 'public/projects/view.php?id=' . $projectId);
    } catch (Exception $e) {
        flash('error', 'Settlement failed: ' . $e->getMessage());
    }
}

$pageTitle = 'Settle Project';
require __DIR__ . '/../../includes/header.php';
?>

<p><a href="view.php?id=<?= (int)$projectId ?>">← Back to project</a></p>
<h1>Settle & Close Project: <?= e($project['title']) ?></h1>

<div class="card" style="border-color: var(--primary); background: rgba(56,189,248,.05);">
    <h3 style="margin-top:0;">Settlement Summary</h3>
    <p>Closing this project will reconcile its finances and return all remaining funds to the Central Fund.</p>
    
    <div class="grid" style="margin:20px 0;">
        <div class="stat">
            <div class="label">Total Available</div>
            <div class="value" style="color:var(--primary);"><?= money($leftover) ?></div>
        </div>
        <div class="stat">
            <div class="label">From Member Surplus</div>
            <div class="value"><?= money($surplusPos['available']) ?></div>
        </div>
        <div class="stat">
            <div class="label">From Unused Allocations</div>
            <div class="value"><?= money(max(0, $leftover - $surplusPos['available'])) ?></div>
        </div>
    </div>

    <?php if ($leftover > 0): ?>
        <div style="padding:12px; background:rgba(34,197,94,.1); border-radius:6px; margin-bottom:20px; font-size:14px;">
            ℹ️ <b><?= money($leftover) ?></b> will be transferred back to the Central Fund.
        </div>
    <?php else: ?>
        <div style="padding:12px; background:rgba(245,158,11,.1); border-radius:6px; margin-bottom:20px; font-size:14px;">
            ℹ️ No funds to return. The project will simply be marked as <b>Completed</b>.
        </div>
    <?php endif; ?>

    <form method="post">
        <div class="form-group">
            <label>Settlement Note (optional)</label>
            <textarea class="form-control" name="note" rows="3" 
                      placeholder="e.g., Project finished ahead of schedule, returning unused funds."></textarea>
        </div>
        
        <div style="margin-top:20px;">
            <button type="submit" class="btn btn-primary" 
                    onclick="return confirm('Are you sure you want to settle and close this project? This action cannot be undone.');">
                Confirm Settlement & Close Project
            </button>
            <a href="view.php?id=<?= (int)$projectId ?>" class="btn btn-ghost">Cancel</a>
        </div>
    </form>
</div>

<?php require __DIR__ . '/../../includes/footer.php'; ?>
