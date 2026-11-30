<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/auth.php';

// Check granular permissions for each admin section
$canManageUsers       = has_permission('users.manage');
$canManageStaff       = has_permission('staff.manage');
$canManageAdvisors    = has_permission('advisors.manage');
$canManageCourses     = has_permission('courses.manage');
$canManageOrders      = has_permission('orders.manage');
$canManageEnrollments = has_permission('enrollments.manage');
$canManageCommissions = has_permission('commissions.manage');
$canManageWithdrawals = has_permission('withdrawals.manage');
$canManageSettings    = has_permission('settings.manage');
$canViewAuditLogs     = has_permission('audit.view');
?>

<div class="sidebar-heading">Administration</div>
<ul class="nav flex-column">
    <li class="nav-item">
        <a class="nav-link <?= is_active_nav('/admin/dashboard.php') ?>" href="<?= e_(BASE_URL) ?>/admin/dashboard.php">
            <i class="bi bi-speedometer2"></i> Dashboard
        </a>
    </li>
    <?php if ($canManageUsers): ?>
        <li class="nav-item">
            <a class="nav-link <?= is_active_nav('/admin/users.php') ?>" href="<?= e_(BASE_URL) ?>/admin/users.php">
                <i class="bi bi-people"></i> Users &amp; Members
            </a>
        </li>
    <?php endif; ?>
    <?php if ($canManageStaff): ?>
        <li class="nav-item">
            <a class="nav-link <?= is_active_nav('/admin/staff_list.php') || is_active_nav('/admin/staff_form.php') ? 'active' : '' ?>" href="<?= e_(BASE_URL) ?>/admin/staff_list.php">
                <i class="bi bi-shield-lock"></i> Staff &amp; Permissions
            </a>
        </li>
    <?php endif; ?>
    <?php if ($canManageAdvisors): ?>
        <li class="nav-item">
            <a class="nav-link <?= is_active_nav('/admin/advisors.php') ?>" href="<?= e_(BASE_URL) ?>/admin/advisors.php">
                <i class="bi bi-diagram-3"></i> Advisor Network
            </a>
        </li>
    <?php endif; ?>
</ul>

<?php if ($canManageCourses || $canManageOrders || $canManageEnrollments): ?>
    <div class="sidebar-heading">Courses &amp; Sales</div>
    <ul class="nav flex-column">
        <?php if ($canManageCourses): ?>
            <li class="nav-item">
                <a class="nav-link <?= is_active_nav('/admin/courses.php') ?>" href="<?= e_(BASE_URL) ?>/admin/courses.php">
                    <i class="bi bi-journal-bookmark"></i> Courses
                </a>
            </li>
        <?php endif; ?>
        <?php if ($canManageOrders): ?>
            <li class="nav-item">
                <a class="nav-link <?= is_active_nav('/admin/orders.php') ?>" href="<?= e_(BASE_URL) ?>/admin/orders.php">
                    <i class="bi bi-receipt"></i> Orders &amp; Payments
                </a>
            </li>
        <?php endif; ?>
        <?php if ($canManageEnrollments): ?>
            <li class="nav-item">
                <a class="nav-link <?= is_active_nav('/admin/enrollments.php') ?>" href="<?= e_(BASE_URL) ?>/admin/enrollments.php">
                    <i class="bi bi-person-check"></i> Enrollments
                </a>
            </li>
        <?php endif; ?>
    </ul>
<?php endif; ?>

<?php if ($canManageCommissions || $canManageWithdrawals || $canManageSettings || $canViewAuditLogs): ?>
    <div class="sidebar-heading">Finance &amp; System</div>
    <ul class="nav flex-column">
        <?php if ($canManageCommissions): ?>
            <li class="nav-item">
                <a class="nav-link <?= is_active_nav('/admin/commissions.php') ?>" href="<?= e_(BASE_URL) ?>/admin/commissions.php">
                    <i class="bi bi-cash-stack"></i> Commissions
                </a>
            </li>
        <?php endif; ?>
        <?php if ($canManageWithdrawals): ?>
            <li class="nav-item">
                <a class="nav-link <?= is_active_nav('/admin/withdrawals.php') ?>" href="<?= e_(BASE_URL) ?>/admin/withdrawals.php">
                    <i class="bi bi-bank"></i> Withdrawal Requests
                </a>
            </li>
        <?php endif; ?>
        <?php if ($canManageSettings): ?>
            <li class="nav-item">
                <a class="nav-link <?= is_active_nav('/admin/settings.php') ?>" href="<?= e_(BASE_URL) ?>/admin/settings.php">
                    <i class="bi bi-gear"></i> Platform Settings
                </a>
            </li>
        <?php endif; ?>
        <?php if ($canViewAuditLogs): ?>
            <li class="nav-item">
                <a class="nav-link <?= is_active_nav('/admin/audit_logs.php') ?>" href="<?= e_(BASE_URL) ?>/admin/audit_logs.php">
                    <i class="bi bi-clock-history"></i> Audit Logs
                </a>
            </li>
        <?php endif; ?>
    </ul>
<?php endif; ?>