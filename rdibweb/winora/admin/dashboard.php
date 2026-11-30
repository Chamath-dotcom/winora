<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/auth.php';

// Enforce super_admin or staff role
$currentUser = require_role(['super_admin', 'staff']);
$pdo = db();

// Granular permissions aligned with `permissions` table in SQL schema
$canUsers       = has_permission('students.view') || has_permission('students.edit');
$canAdvisors    = has_permission('advisors.view') || has_permission('advisors.manage');
$canPayments    = has_permission('payments.view') || has_permission('payments.approve');
$canCommissions = has_permission('commissions.view') || has_permission('payouts.manage');

// Build a rolling 6-month label list (YYYY-MM => Mon YYYY)
$monthsMap = [];
for ($i = 5; $i >= 0; $i--) {
    $dt = new DateTimeImmutable("first day of -{$i} months");
    $monthsMap[$dt->format('Y-m')] = $dt->format('M Y');
}

// 1. User & Advisor Counts
$totalStudents = 0;
$totalAdvisors = 0;
if ($canUsers || $canAdvisors) {
    $uStmt = $pdo->prepare(
        "SELECT
            SUM(CASE WHEN `role` = 'member' AND `is_advisor` = 0 THEN 1 ELSE 0 END) AS student_count,
            SUM(CASE WHEN `is_advisor` = 1 AND `role` != 'super_admin' THEN 1 ELSE 0 END) AS advisor_count
         FROM `users`"
    );
    $uStmt->execute();
    $uCounts = $uStmt->fetch() ?: [];
    $totalStudents = (int)($uCounts['student_count'] ?? 0);
    $totalAdvisors = (int)($uCounts['advisor_count'] ?? 0);
}

// 2. Payments & Approved Revenue + Monthly Revenue Series
$pendingApprovals = 0;
$approvedRevenue  = 0.0;
$last10Payments   = [];
$monthlyRevenue   = array_fill_keys(array_keys($monthsMap), 0.0);

if ($canPayments) {
    $pStatStmt = $pdo->prepare(
        "SELECT
            SUM(CASE WHEN `status` = 'submitted' THEN 1 ELSE 0 END) AS pending_count,
            COALESCE(SUM(CASE WHEN `status` = 'approved' THEN `amount` ELSE 0 END), 0) AS total_revenue
         FROM `payments`"
    );
    $pStatStmt->execute();
    $pStats = $pStatStmt->fetch() ?: [];
    $pendingApprovals = (int)($pStats['pending_count'] ?? 0);
    $approvedRevenue  = (float)($pStats['total_revenue'] ?? 0);

    // Monthly approved revenue for Chart.js
    $revChartStmt = $pdo->prepare(
        "SELECT DATE_FORMAT(COALESCE(`reviewed_at`, `created_at`), '%Y-%m') AS ym,
                COALESCE(SUM(`amount`), 0) AS total
         FROM `payments`
         WHERE `status` = 'approved'
           AND COALESCE(`reviewed_at`, `created_at`) >= DATE_FORMAT(DATE_SUB(CURDATE(), INTERVAL 5 MONTH), '%Y-%m-01')
         GROUP BY ym"
    );
    $revChartStmt->execute();
    foreach ($revChartStmt->fetchAll() as $r) {
        if (isset($monthlyRevenue[$r['ym']])) {
            $monthlyRevenue[$r['ym']] = round((float)$r['total'], 2);
        }
    }

    // Last 10 payments (Fixed: joins users on e.student_id)
    $recentPayStmt = $pdo->prepare(
        "SELECT p.`id`, p.`amount`, p.`paid_date`, p.`bank_reference`, p.`status`, p.`created_at`,
                s.`full_name` AS student_name,
                a.`full_name` AS advisor_name,
                c.`title` AS course_title
         FROM `payments` p
         INNER JOIN `enrollments` e ON e.`id` = p.`enrollment_id`
         INNER JOIN `users` s ON s.`id` = e.`student_id`
         INNER JOIN `users` a ON a.`id` = p.`submitted_by`
         INNER JOIN `courses` c ON c.`id` = e.`course_id`
         ORDER BY p.`created_at` DESC
         LIMIT 10"
    );
    $recentPayStmt->execute();
    $last10Payments = $recentPayStmt->fetchAll();
}

// 3. Commissions Earned vs Paid + Monthly Commissions Series (Fixed: status IN ('earned', 'paid'))
$commEarned = 0.0;
$commPaid   = 0.0;
$monthlyCommissions = array_fill_keys(array_keys($monthsMap), 0.0);

if ($canCommissions) {
    $cStatStmt = $pdo->prepare(
        "SELECT
            COALESCE(SUM(CASE WHEN `status` IN ('earned', 'paid') THEN `amount` ELSE 0 END), 0) AS earned_total,
            COALESCE(SUM(CASE WHEN `status` = 'paid' THEN `amount` ELSE 0 END), 0) AS paid_total
         FROM `commissions`"
    );
    $cStatStmt->execute();
    $cStats = $cStatStmt->fetch() ?: [];
    $commEarned = (float)($cStats['earned_total'] ?? 0);
    $commPaid   = (float)($cStats['paid_total'] ?? 0);

    $commChartStmt = $pdo->prepare(
        "SELECT DATE_FORMAT(`created_at`, '%Y-%m') AS ym,
                COALESCE(SUM(`amount`), 0) AS total
         FROM `commissions`
         WHERE `status` IN ('earned', 'paid')
           AND `created_at` >= DATE_FORMAT(DATE_SUB(CURDATE(), INTERVAL 5 MONTH), '%Y-%m-01')
         GROUP BY ym"
    );
    $commChartStmt->execute();
    foreach ($commChartStmt->fetchAll() as $cRow) {
        if (isset($monthlyCommissions[$cRow['ym']])) {
            $monthlyCommissions[$cRow['ym']] = round((float)$cRow['total'], 2);
        }
    }
}

$hasAnyBlock = ($canUsers || $canAdvisors || $canPayments || $canCommissions);

$pageTitle  = 'Admin Dashboard';
$layoutRole = 'admin';
require_once dirname(__DIR__) . '/includes/layout/header.php';
?>

<div class="d-flex flex-column flex-sm-row justify-content-between align-items-sm-center gap-2 mb-4">
    <div>
        <h3 class="fw-bold mb-1">Admin Dashboard</h3>
        <p class="text-muted small mb-0">Welcome back, <?= e_($currentUser['full_name']) ?>. Here is your operational overview.</p>
    </div>
    <?php if (has_permission('payments.approve') && $pendingApprovals > 0): ?>
        <a href="<?= e_(BASE_URL) ?>/admin/approval_queue.php" class="btn btn-warning fw-semibold">
            <i class="bi bi-hourglass-split me-1"></i> Review <?= $pendingApprovals ?> Pending Payment<?= $pendingApprovals === 1 ? '' : 's' ?>
        </a>
    <?php endif; ?>
</div>

<?php if (!$hasAnyBlock): ?>
    <div class="alert alert-info shadow-sm">
        <i class="bi bi-info-circle me-2"></i>
        Your staff account currently has no dashboard analytics modules assigned. Use the sidebar to access your permitted tools or contact a Super Admin.
    </div>
<?php else: ?>
    <!-- KPI Summary Cards -->
    <div class="row g-3 mb-4">
        <?php if ($canUsers): ?>
            <div class="col-sm-6 col-xl-3">
                <div class="card shadow-sm border-0 h-100 border-start border-primary border-4">
                    <div class="card-body">
                        <div class="d-flex justify-content-between align-items-center mb-2">
                            <span class="text-muted small text-uppercase fw-bold">Total Students</span>
                            <i class="bi bi-mortarboard text-primary fs-4"></i>
                        </div>
                        <h3 class="fw-bold mb-0"><?= number_format($totalStudents) ?></h3>
                        <small class="text-muted">Registered learners</small>
                    </div>
                </div>
            </div>
        <?php endif; ?>

        <?php if ($canAdvisors): ?>
            <div class="col-sm-6 col-xl-3">
                <div class="card shadow-sm border-0 h-100 border-start border-info border-4">
                    <div class="card-body">
                        <div class="d-flex justify-content-between align-items-center mb-2">
                            <span class="text-muted small text-uppercase fw-bold">Active Advisors</span>
                            <i class="bi bi-diagram-3 text-info fs-4"></i>
                        </div>
                        <h3 class="fw-bold mb-0"><?= number_format($totalAdvisors) ?></h3>
                        <small class="text-muted">Network partners</small>
                    </div>
                </div>
            </div>
        <?php endif; ?>

        <?php if ($canPayments): ?>
            <div class="col-sm-6 col-xl-3">
                <div class="card shadow-sm border-0 h-100 border-start border-warning border-4">
                    <div class="card-body">
                        <div class="d-flex justify-content-between align-items-center mb-2">
                            <span class="text-muted small text-uppercase fw-bold">Pending Approvals</span>
                            <i class="bi bi-clock-history text-warning fs-4"></i>
                        </div>
                        <h3 class="fw-bold mb-1"><?= number_format($pendingApprovals) ?></h3>
                        <a href="<?= e_(BASE_URL) ?>/admin/approval_queue.php" class="small text-decoration-none">Open queue &rarr;</a>
                    </div>
                </div>
            </div>

            <div class="col-sm-6 col-xl-3">
                <div class="card shadow-sm border-0 h-100 border-start border-success border-4">
                    <div class="card-body">
                        <div class="d-flex justify-content-between align-items-center mb-2">
                            <span class="text-muted small text-uppercase fw-bold">Approved Revenue</span>
                            <i class="bi bi-cash-coin text-success fs-4"></i>
                        </div>
                        <h4 class="fw-bold mb-0 text-success"><?= e_(format_lkr($approvedRevenue)) ?></h4>
                        <small class="text-muted">Verified course collections</small>
                    </div>
                </div>
            </div>
        <?php endif; ?>

        <?php if ($canCommissions): ?>
            <div class="col-sm-6 col-xl-4">
                <div class="card shadow-sm border-0 h-100 border-start border-dark border-4">
                    <div class="card-body">
                        <div class="d-flex justify-content-between align-items-center mb-2">
                            <span class="text-muted small text-uppercase fw-bold">Commissions Earned vs Paid</span>
                            <i class="bi bi-wallet2 text-dark fs-4"></i>
                        </div>
                        <div class="d-flex justify-content-between align-items-baseline">
                            <div>
                                <div class="small text-muted">Total Earned</div>
                                <div class="fw-bold fs-5"><?= e_(format_lkr($commEarned)) ?></div>
                            </div>
                            <div class="text-end">
                                <div class="small text-muted">Paid Out</div>
                                <div class="fw-bold fs-5 text-success"><?= e_(format_lkr($commPaid)) ?></div>
                            </div>
                        </div>
                        <div class="small text-danger mt-1">
                            Unpaid Balance: <strong><?= e_(format_lkr(max(0.0, $commEarned - $commPaid))) ?></strong>
                        </div>
                    </div>
                </div>
            </div>
        <?php endif; ?>
    </div>

    <!-- Monthly Earnings / Collections Chart -->
    <?php if ($canPayments || $canCommissions): ?>
        <div class="card shadow-sm border-0 mb-4">
            <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
                <h5 class="mb-0 fw-bold">Monthly Financial Overview (Last 6 Months)</h5>
                <span class="badge bg-light text-dark border">LKR</span>
            </div>
            <div class="card-body">
                <div style="height: 280px;">
                    <canvas id="adminEarningsChart"></canvas>
                </div>
            </div>
        </div>
    <?php endif; ?>

    <!-- Last 10 Payments Table -->
    <?php if ($canPayments): ?>
        <div class="card shadow-sm border-0">
            <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
                <h5 class="mb-0 fw-bold">Last 10 Payments</h5>
                <a href="<?= e_(BASE_URL) ?>/admin/approval_queue.php" class="btn btn-sm btn-outline-primary">View Approval Queue</a>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th class="ps-3">ID</th>
                                <th>Student</th>
                                <th>Advisor</th>
                                <th>Course</th>
                                <th>Bank Ref</th>
                                <th class="text-end">Amount</th>
                                <th>Status</th>
                                <th class="pe-3">Date</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($last10Payments)): ?>
                                <tr>
                                    <td colspan="8" class="text-center text-muted py-4">No payments recorded yet.</td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($last10Payments as $pay): ?>
                                    <tr>
                                        <td class="ps-3 font-monospace small">#<?= (int)$pay['id'] ?></td>
                                        <td class="fw-semibold"><?= e_($pay['student_name']) ?></td>
                                        <td class="small"><?= e_($pay['advisor_name']) ?></td>
                                        <td class="small"><?= e_($pay['course_title']) ?></td>
                                        <td class="small font-monospace"><?= e_($pay['bank_reference']) ?></td>
                                        <td class="text-end fw-semibold"><?= e_(format_lkr($pay['amount'])) ?></td>
                                        <td>
                                            <?php if ($pay['status'] === 'approved'): ?>
                                                <span class="badge bg-success">Approved</span>
                                            <?php elseif ($pay['status'] === 'rejected'): ?>
                                                <span class="badge bg-danger">Rejected</span>
                                            <?php else: ?>
                                                <span class="badge bg-warning text-dark">Submitted</span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="pe-3 small text-muted"><?= e_(date('Y-m-d', strtotime($pay['created_at']))) ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    <?php endif; ?>
<?php endif; ?>

<?php if ($canPayments || $canCommissions): ?>
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.3/dist/chart.umd.min.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
    const ctx = document.getElementById('adminEarningsChart');
    if (!ctx) return;

    const labels = <?= json_encode(array_values($monthsMap)) ?>;
    const datasets = [];

    <?php if ($canPayments): ?>
    datasets.push({
        label: 'Approved Revenue (LKR)',
        data: <?= json_encode(array_values($monthlyRevenue)) ?>,
        backgroundColor: 'rgba(25, 135, 84, 0.75)',
        borderColor: 'rgb(25, 135, 84)',
        borderWidth: 1,
        borderRadius: 4
    });
    <?php endif; ?>

    <?php if ($canCommissions): ?>
    datasets.push({
        label: 'Commissions Earned (LKR)',
        data: <?= json_encode(array_values($monthlyCommissions)) ?>,
        backgroundColor: 'rgba(37, 99, 235, 0.75)',
        borderColor: 'rgb(37, 99, 235)',
        borderWidth: 1,
        borderRadius: 4
    });
    <?php endif; ?>

    new Chart(ctx, {
        type: 'bar',
        data: {
            labels: labels,
            datasets: datasets
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            scales: {
                y: {
                    beginAtZero: true,
                    ticks: {
                        callback: function (value) {
                            return 'LKR ' + value.toLocaleString();
                        }
                    }
                }
            }
        }
    });
});
</script>
<?php endif; ?>

<?php require_once dirname(__DIR__) . '/includes/layout/footer.php'; ?>