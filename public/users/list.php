<?php
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/users_repo.php';

$user = require_role('super_admin');

$rawStatus    = is_string($_GET['status'] ?? null) ? trim($_GET['status']) : '';
$rawRole      = is_string($_GET['role'] ?? null)   ? trim($_GET['role'])   : '';
$statusFilter = in_array($rawStatus, ['pending','active','rejected','suspended'], true) ? $rawStatus : null;
$roleFilter   = in_array($rawRole, ['member','category_admin','super_admin'], true) ? $rawRole : null;
$search       = is_string($_GET['q'] ?? null) ? trim($_GET['q']) : '';

$users = users_all($statusFilter, $roleFilter);
$stats = users_stats();

// Apply search filter in PHP (simple, safe for FYP scale)
if ($search !== '') {
    $needle = mb_strtolower($search);
    $users = array_values(array_filter($users, function ($u) use ($needle) {
        return str_contains(mb_strtolower($u['full_name']), $needle)
            || str_contains(mb_strtolower($u['email']),     $needle)
            || str_contains(mb_strtolower((string)($u['phone'] ?? '')), $needle);
    }));
}

$pageTitle = 'User Management';
require __DIR__ . '/../../includes/header.php';
?>
<div class="users-page">
  <div class="users-page-header">
    <div>
      <span class="users-eyebrow">COMMUNITY ADMINISTRATION</span>
      <h1>User Management</h1>
      <p>Manage community members, review registrations and control user access.</p>
    </div>
  </div>

  <section class="users-stats">
    <a class="users-stat" href="?role=member">
      <span class="users-stat-label">Registered Members</span>
      <strong><?= (int)$stats['total_members'] ?></strong>
      <small>All member accounts, including pending, suspended and rejected</small>
    </a>
    <a class="users-stat users-stat-pending" href="?status=pending">
      <span class="users-stat-label">Pending Accounts</span>
      <strong><?= (int)$stats['pending_users'] ?></strong>
      <small>Accounts awaiting administrator review</small>
    </a>
    <a class="users-stat users-stat-active" href="?status=active">
      <span class="users-stat-label">Active Accounts</span>
      <strong><?= (int)$stats['active_users'] ?></strong>
      <small>All approved and active accounts</small>
    </a>
    <a class="users-stat users-stat-admin" href="?role=category_admin">
      <span class="users-stat-label">Active Category Admins</span>
      <strong><?= (int)$stats['category_admins'] ?></strong>
      <small>Administrators managing community categories</small>
    </a>
  </section>


<div class="card">
  <form method="get" style="display:flex; gap:8px; flex-wrap:wrap; margin-bottom:16px;">
    <input class="form-control" type="text" name="q"
           value="<?= e($search) ?>"
           placeholder="Search by name, email, or phone..."
           style="flex:1; min-width:220px;">

    <?php if ($statusFilter): ?>
      <input type="hidden" name="status" value="<?= e($statusFilter) ?>">
    <?php endif; ?>
    <?php if ($roleFilter): ?>
      <input type="hidden" name="role" value="<?= e($roleFilter) ?>">
    <?php endif; ?>

    <button class="btn btn-primary" type="submit">Search</button>
    <?php if ($search !== ''):
      $clearQuery = http_build_query(array_filter(['status' => $statusFilter, 'role' => $roleFilter]));
    ?>
      <a class="btn btn-ghost" href="?<?= e($clearQuery) ?>">Clear</a>
    <?php endif; ?>
  </form>

  <div class="filter-bar">
    <strong>Filter:</strong>
    <a class="btn <?= ($statusFilter === null && $roleFilter === null) ? 'btn-primary' : 'btn-ghost' ?>" href="?<?= $search !== '' ? 'q='.urlencode($search) : '' ?>">All</a>
    <a class="btn <?= $statusFilter === 'pending' ? 'btn-primary' : 'btn-ghost' ?>" href="?status=pending<?= $search !== '' ? '&q='.urlencode($search) : '' ?>">Pending</a>
    <a class="btn <?= $statusFilter === 'active' ? 'btn-primary' : 'btn-ghost' ?>" href="?status=active<?= $search !== '' ? '&q='.urlencode($search) : '' ?>">Active</a>
    <a class="btn <?= $statusFilter === 'rejected' ? 'btn-primary' : 'btn-ghost' ?>" href="?status=rejected<?= $search !== '' ? '&q='.urlencode($search) : '' ?>">Rejected</a>
    <a class="btn <?= $statusFilter === 'suspended' ? 'btn-primary' : 'btn-ghost' ?>" href="?status=suspended<?= $search !== '' ? '&q='.urlencode($search) : '' ?>">Suspended</a>
    <span style="flex:1"></span>
    <a class="btn <?= $roleFilter === 'member' ? 'btn-primary' : 'btn-ghost' ?>" href="?role=member<?= $search !== '' ? '&q='.urlencode($search) : '' ?>">Members</a>
    <a class="btn <?= $roleFilter === 'category_admin' ? 'btn-primary' : 'btn-ghost' ?>" href="?role=category_admin<?= $search !== '' ? '&q='.urlencode($search) : '' ?>">Category Admins</a>
    <a class="btn <?= $roleFilter === 'super_admin' ? 'btn-primary' : 'btn-ghost' ?>" href="?role=super_admin<?= $search !== '' ? '&q='.urlencode($search) : '' ?>">Super Admins</a>
  </div>

  <?php if ($search !== ''): ?>
    <div class="alert alert-info">
      Showing <b><?= count($users) ?></b> result<?= count($users) == 1 ? '' : 's' ?>
      for "<b><?= e($search) ?></b>"
    </div>
  <?php endif; ?>

  <?php if (empty($users)): ?>
    <p style="color:var(--text-dim);">No users found.</p>
  <?php else: ?>
    <div style="overflow-x:auto;">
      <table style="width:100%; border-collapse:collapse; font-size:14px;">
        <thead>
          <tr style="text-align:left; border-bottom:1px solid var(--border);">
            <th style="padding:8px;">Name</th>
            <th style="padding:8px;">Email</th>
            <th style="padding:8px;">Phone</th>
            <th style="padding:8px;">Role</th>
            <th style="padding:8px;">Status</th>
            <th style="padding:8px;">Joined</th>
            <th style="padding:8px;">Actions</th>
          </tr>
        </thead>
        <tbody>
        <?php foreach ($users as $u): ?>
          <tr style="border-bottom:1px solid var(--border);">
            <td style="padding:8px; font-weight:500;"><?= e($u['full_name']) ?></td>
            <td style="padding:8px; color:var(--text-dim);"><?= e($u['email']) ?></td>
            <td style="padding:8px; color:var(--text-dim);"><?= e($u['phone'] ?? '—') ?></td>
            <td style="padding:8px;">
              <?php
                $rLabel = match($u['role']) {
                    'super_admin'    => 'Super Admin',
                    'category_admin' => 'Category Admin',
                    default          => 'Member',
                };
              ?>
              <span class="pill"><?= e($rLabel) ?></span>
            </td>
            <td style="padding:8px;">
              <?php
                $sBadge = match($u['status']) {
                    'active'    => 'badge-success',
                    'pending'   => 'badge-warning',
                    'rejected'  => 'badge-danger',
                    'suspended' => 'badge-danger',
                    default     => 'badge-neutral',
                };
              ?>
              <span class="badge <?= $sBadge ?>"><?= e(ucfirst($u['status'])) ?></span>
            </td>
            <td style="padding:8px; color:var(--text-dim); font-size:12px;">
              <?= e(date('d M Y', strtotime($u['created_at']))) ?>
            </td>
            <td style="padding:8px; white-space:nowrap;">
              <?php if ($u['id'] == $user['id']): ?>
                <span style="color:var(--text-dim); font-size:12px;">— you —</span>
              <?php else: ?>
                <?php if ($u['status'] === 'pending'): ?>
                  <form method="post" action="action.php" style="display:inline;">
                    <input type="hidden" name="id" value="<?= (int)$u['id'] ?>">
                    <input type="hidden" name="action" value="approve">
                    <button class="btn btn-success" style="padding:4px 10px; font-size:12px;">Approve</button>
                  </form>
                  <form method="post" action="action.php" style="display:inline;">
                    <input type="hidden" name="id" value="<?= (int)$u['id'] ?>">
                    <input type="hidden" name="action" value="reject">
                    <button class="btn btn-danger" style="padding:4px 10px; font-size:12px;">Reject</button>
                  </form>
                <?php elseif ($u['status'] === 'active'): ?>
                                    <?php if ($u['role'] === 'member'): ?>
                    <form method="post" action="action.php" style="display:inline;"
                          onsubmit="return confirm('Promote this user to Category Admin?');">
                      <input type="hidden" name="id" value="<?= (int)$u['id'] ?>">
                      <input type="hidden" name="action" value="promote_category_admin">
                      <button class="btn btn-ghost" style="padding:4px 10px; font-size:12px;"
                              title="Promote this member to Category Admin">
                        ↑ Make Category Admin
                      </button>
                    </form>
                  <?php elseif ($u['role'] === 'category_admin'): ?>
                    <form method="post" action="action.php" style="display:inline;"
                          onsubmit="return confirm('Demote this Category Admin back to Member?');">
                      <input type="hidden" name="id" value="<?= (int)$u['id'] ?>">
                      <input type="hidden" name="action" value="demote_member">
                      <button class="btn btn-ghost" style="padding:4px 10px; font-size:12px;"
                              title="Demote this Category Admin back to Member">
                        ⬇ Make Member
                      </button>
                    </form>
                  <?php endif; ?>
                  <form method="post" action="action.php" style="display:inline;"
                        onsubmit="return confirm('Suspend this user?');">
                    <input type="hidden" name="id" value="<?= (int)$u['id'] ?>">
                    <input type="hidden" name="action" value="suspend">
                    <button class="btn btn-danger" style="padding:4px 10px; font-size:12px;">Suspend</button>
                  </form>
                <?php else: ?>
                  <form method="post" action="action.php" style="display:inline;">
                    <input type="hidden" name="id" value="<?= (int)$u['id'] ?>">
                    <input type="hidden" name="action" value="approve">
                    <button class="btn btn-success" style="padding:4px 10px; font-size:12px;">Reactivate</button>
                  </form>
                <?php endif; ?>
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</div>

</div>

<?php require __DIR__ . '/../../includes/footer.php'; ?>
