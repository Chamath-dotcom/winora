<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/auth.php';

// Enforce super_admin or staff with 'staff.manage' permission
$currentUser = require_permission('staff.manage');
$pdo = db();

// Handle quick status toggle via POST
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['toggle_status_id'])) {
    require_csrf();
    $targetId = (int)$_POST['toggle_status_id'];

    if ($targetId === (int)$currentUser['id']) {
        set_flash('danger', 'You cannot change your own account status.');
    } else {
        $stmt = $pdo->prepare("SELECT id, full_name, email, status FROM users WHERE id = :id AND role = 'staff' LIMIT 1");
        $stmt->execute([':id' => $targetId]);
        $targetStaff = $stmt->fetch();

        if ($targetStaff) {
            $oldStatus = $targetStaff['status'];
            $newStatus = ($oldStatus === 'active') ? 'suspended' : 'active';

            $upd = $pdo->prepare("UPDATE users SET status = :status WHERE id = :id AND role = 'staff'");
            $upd->execute([
                ':status' => $newStatus,
                ':id'     => $targetId,
            ]);

            audit_log('staff_status_updated', 'users', $targetId, [
                'email' => $targetStaff['email'],
                'old'   => ['status' => $oldStatus],
                'new'   => ['status' => $newStatus],
            ]);

            set_flash('success', "Status for {$targetStaff['full_name']} changed from {$oldStatus} to {$newStatus}.");
        } else {
            set_flash('danger', 'Staff member not found.');
        }
    }

    redirect('/admin/staff_list.php');
}

// Fetch all staff members along with their assigned permission count
$sql = "SELECT u.id, u.full_name, u.email, u.phone, u.status, u.must_change_pw, u.created_at,
               COUNT(up.permission_code) AS perm_count
        FROM users u
        LEFT JOIN user_permissions up ON up.user_id = u.id
        WHERE u.role = 'staff'
        GROUP BY u.id
        ORDER BY u.created_at DESC";
$staffMembers = $pdo->query($sql)->fetchAll();

$pageTitle  = 'Staff & Permissions';
$layoutRole = 'admin';
require_once dirname(__DIR__) . '/includes/layout/header.php';
?>

<div class="d-flex flex-column flex-sm-row justify-content-between align-items-sm-center gap-2 mb-4">
    <div>
        <h3 class="fw-bold mb-1">Staff Management</h3>
        <p class="text-muted small mb-0">Manage administrative staff accounts and granular access permissions.</p>
    </div>
    <a href="<?= e_(BASE_URL) ?>/admin/staff_form.php" class="btn btn-primary">
        <i class="bi bi-person-plus me-1"></i> Add Staff Member
    </a>
</div>

<div class="card shadow-sm border-0">
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th class="ps-3">ID</th>
                        <th>Name</th>
                        <th>Email</th>
                        <th>Phone</th>
                        <th>Permissions</th>
                        <th>Status</th>
                        <th>Created</th>
                        <th class="text-end pe-3">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($staffMembers)): ?>
                        <tr>
                            <td colspan="8" class="text-center text-muted py-4">No staff members found. Click "Add Staff Member" to create one.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($staffMembers as $staff): ?>
                            <tr>
                                <td class="ps-3 text-muted">#<?= (int)$staff['id'] ?></td>
                                <td>
                                    <div class="fw-semibold"><?= e_($staff['full_name']) ?></div>
                                    <?php if ((int)$staff['must_change_pw'] === 1): ?>
                                        <span class="badge bg-warning text-dark" style="font-size: 0.7rem;">Temp Password Pending</span>
                                    <?php endif; ?>
                                </td>
                                <td><?= e_($staff['email']) ?></td>
                                <td><?= e_($staff['phone'] ?: '—') ?></td>
                                <td>
                                    <span class="badge bg-info text-dark">
                                        <?= (int)$staff['perm_count'] ?> assigned
                                    </span>
                                </td>
                                <td>
                                    <?php if ($staff['status'] === 'active'): ?>
                                        <span class="badge bg-success">Active</span>
                                    <?php else: ?>
                                        <span class="badge bg-secondary"><?= e_(ucfirst($staff['status'])) ?></span>
                                    <?php endif; ?>
                                </td>
                                <td class="small text-muted"><?= e_(date('Y-m-d', strtotime($staff['created_at']))) ?></td>
                                <td class="text-end pe-3">
                                    <div class="btn-group btn-group-sm">
                                        <a href="<?= e_(BASE_URL) ?>/admin/staff_form.php?id=<?= (int)$staff['id'] ?>" class="btn btn-outline-primary" title="Edit Staff & Permissions">
                                            <i class="bi bi-pencil-square"></i> Edit / Permissions
                                        </a>
                                        <?php if ((int)$staff['id'] !== (int)$currentUser['id']): ?>
                                            <form method="POST" action="" class="d-inline" onsubmit="return confirm('Change status for this staff member?');">
                                                <?= csrf_field() ?>
                                                <input type="hidden" name="toggle_status_id" value="<?= (int)$staff['id'] ?>">
                                                <button type="submit" class="btn btn-outline-<?= $staff['status'] === 'active' ? 'warning' : 'success' ?>" title="Toggle Status">
                                                    <i class="bi bi-<?= $staff['status'] === 'active' ? 'pause-circle' : 'play-circle' ?>"></i>
                                                </button>
                                            </form>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php require_once dirname(__DIR__) . '/includes/layout/footer.php'; ?>