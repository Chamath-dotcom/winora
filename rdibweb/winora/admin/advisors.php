<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/auth.php';

// Enforce super_admin or staff with 'advisors.manage' permission
$currentUser = require_permission('advisors.manage');
$pdo = db();

// Handle Suspend / Activate Advisor POST action
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['toggle_advisor_id'])) {
    require_csrf();
    $targetId = (int)$_POST['toggle_advisor_id'];

    $stmt = $pdo->prepare(
        "SELECT id, full_name, email, status
         FROM users
         WHERE id = :id AND is_advisor = 1 AND role != 'super_admin'
         LIMIT 1"
    );
    $stmt->execute([':id' => $targetId]);
    $adv = $stmt->fetch();

    if ($adv) {
        $oldStatus = $adv['status'];
        $newStatus = ($oldStatus === 'active') ? 'suspended' : 'active';

        $upd = $pdo->prepare('UPDATE users SET status = :status WHERE id = :id');
        $upd->execute([
            ':status' => $newStatus,
            ':id'     => $targetId,
        ]);

        audit_log('advisor_status_changed', 'users', $targetId, [
            'email' => $adv['email'],
            'old'   => ['status' => $oldStatus],
            'new'   => ['status' => $newStatus],
        ]);

        set_flash('success', "Advisor {$adv['full_name']} is now {$newStatus}.");
    } else {
        set_flash('danger', 'Advisor account not found.');
    }

    redirect('/admin/advisors.php');
}

// Fetch all advisors along with:
// - direct_students: enrollments registered_by this advisor
// - downline_size: all descendants matching users.path LIKE CONCAT(u.path, '%') excluding self
// - total_earned: total approved/paid commissions
$sql = "SELECT u.id,
               u.full_name,
               u.email,
               u.phone,
               u.referral_code,
               u.path,
               u.status,
               u.promoted_at,
               u.created_at,
               sp.full_name AS sponsor_name,
               (SELECT COUNT(*) FROM enrollments e WHERE e.registered_by = u.id) AS direct_students,
               (SELECT COUNT(*) FROM users d WHERE d.id != u.id AND d.path LIKE CONCAT(u.path, '%')) AS downline_size,
               (SELECT COALESCE(SUM(cm.amount), 0)
                FROM commissions cm
                WHERE cm.beneficiary_id = u.id AND cm.status IN ('approved', 'paid')) AS total_earned
        FROM users u
        LEFT JOIN users sp ON sp.id = u.sponsor_id
        WHERE u.is_advisor = 1 AND u.role != 'super_admin'
        ORDER BY u.created_at DESC";

$advisors = $pdo->query($sql)->fetchAll();

$pageTitle  = 'Advisor Network';
$layoutRole = 'admin';
require_once dirname(__DIR__) . '/includes/layout/header.php';
?>

<div class="d-flex flex-column flex-sm-row justify-content-between align-items-sm-center gap-2 mb-4">
    <div>
        <h3 class="fw-bold mb-1">Advisor Network</h3>
        <p class="text-muted small mb-0">Monitor active advisors, their direct student sales, downline sizes, and account status.</p>
    </div>
    <div class="d-flex gap-2">
        <?php if (has_permission('advisors.promote')): ?>
            <a href="<?= e_(BASE_URL) ?>/admin/promote.php" class="btn btn-primary">
                <i class="bi bi-award me-1"></i> Promote Students
            </a>
        <?php endif; ?>
    </div>
</div>

<div class="card shadow-sm border-0">
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th class="ps-3">Advisor</th>
                        <th>Sponsor</th>
                        <th class="text-center">Direct Students</th>
                        <th class="text-center">Downline Size</th>
                        <th class="text-end">Total Earned</th>
                        <th>Status</th>
                        <th class="text-end pe-3">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($advisors)): ?>
                        <tr>
                            <td colspan="7" class="text-center text-muted py-4">No advisors found in the network.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($advisors as $adv): ?>
                            <tr>
                                <td class="ps-3">
                                    <div class="fw-semibold"><?= e_($adv['full_name']) ?></div>
                                    <div class="small text-muted"><?= e_($adv['email']) ?> <?= !empty($adv['phone']) ? '• ' . e_($adv['phone']) : '' ?></div>
                                    <?php if (!empty($adv['referral_code'])): ?>
                                        <span class="badge bg-light text-dark border font-monospace"><?= e_($adv['referral_code']) ?></span>
                                    <?php endif; ?>
                                </td>
                                <td class="small"><?= e_($adv['sponsor_name'] ?: 'Root / System') ?></td>
                                <td class="text-center">
                                    <span class="badge bg-primary-subtle text-primary border border-primary-subtle fs-6">
                                        <?= (int)$adv['direct_students'] ?>
                                    </span>
                                </td>
                                <td class="text-center">
                                    <span class="badge bg-info-subtle text-info border border-info-subtle fs-6">
                                        <?= (int)$adv['downline_size'] ?>
                                    </span>
                                </td>
                                <td class="text-end fw-semibold"><?= e_(format_lkr($adv['total_earned'])) ?></td>
                                <td>
                                    <?php if ($adv['status'] === 'active'): ?>
                                        <span class="badge bg-success">Active</span>
                                    <?php else: ?>
                                        <span class="badge bg-danger">Suspended</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-end pe-3">
                                    <div class="btn-group btn-group-sm">
                                        <a href="<?= e_(BASE_URL) ?>/admin/advisor_tree.php?advisor_id=<?= (int)$adv['id'] ?>"
                                           class="btn btn-outline-primary" title="Inspect Downline Tree">
                                            <i class="bi bi-diagram-3 me-1"></i> Tree
                                        </a>
                                        <form method="POST" action="" class="d-inline"
                                              onsubmit="return confirm('Change status for advisor <?= e_($adv['full_name']) ?>?');">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="toggle_advisor_id" value="<?= (int)$adv['id'] ?>">
                                            <button type="submit"
                                                    class="btn btn-outline-<?= $adv['status'] === 'active' ? 'warning' : 'success' ?>"
                                                    title="<?= $adv['status'] === 'active' ? 'Suspend Advisor' : 'Activate Advisor' ?>">
                                                <i class="bi bi-<?= $adv['status'] === 'active' ? 'pause-circle' : 'play-circle' ?>"></i>
                                            </button>
                                        </form>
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