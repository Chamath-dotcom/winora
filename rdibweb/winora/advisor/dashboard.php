<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/auth.php';

// Only logged-in advisors (is_advisor = 1) may access
$advisor = require_advisor();
$pdo = db();
$advisorId = (int)$advisor['id'];

$directRateSetting = (float)(get_setting('direct_commission', 5000) ?? 5000);
$uplineRateSetting = (float)(get_setting('upline_commission', 2500) ?? 2500);

// 1. Total Students & Pending Enrollments count registered by this advisor
$enrStatStmt = $pdo->prepare(
    "SELECT
        COUNT(*) AS total_students,
        SUM(CASE WHEN `status` IN ('pending', 'partially_paid') THEN 1 ELSE 0 END) AS pending_count
     FROM `enrollments`
     WHERE `registered_by` = :aid"
);
$enrStatStmt->execute([':aid' => $advisorId]);
$enrStats = $enrStatStmt->fetch() ?: [];
$totalStudents = (int)($enrStats['total_students'] ?? 0);
$pendingCount  = (int)($enrStats['pending_count'] ?? 0);

// 2. Commission Totals & Counts (schema status: 'earned' | 'paid')
$commStatStmt = $pdo->prepare(
    "SELECT
        SUM(CASE WHEN `type` = 'direct' THEN 1 ELSE 0 END) AS direct_count,
        COALESCE(SUM(CASE WHEN `type` = 'direct' THEN `amount` ELSE 0 END), 0) AS direct_total,
        SUM(CASE WHEN `type` = 'upline' THEN 1 ELSE 0 END) AS upline_count,
        COALESCE(SUM(CASE WHEN `type` = 'upline' THEN `amount` ELSE 0 END), 0) AS upline_total,
        COALESCE(SUM(`amount`), 0) AS total_earned,
        COALESCE(SUM(CASE WHEN `status` = 'paid' THEN `amount` ELSE 0 END), 0) AS total_paid_out
     FROM `commissions`
     WHERE `beneficiary_id` = :aid"
);
$commStatStmt->execute([':aid' => $advisorId]);
$cStats = $commStatStmt->fetch() ?: [];

$directCount    = (int)($cStats['direct_count'] ?? 0);
$directTotal    = (float)($cStats['direct_total'] ?? 0);
$uplineCount    = (int)($cStats['upline_count'] ?? 0);
$uplineTotal    = (float)($cStats['upline_total'] ?? 0);
$totalEarned    = (float)($cStats['total_earned'] ?? 0);
$totalPaidOut   = (float)($cStats['total_paid_out'] ?? 0);
$balancePayable = max(0.0, round($totalEarned - $totalPaidOut, 2));

// 3. Monthly Earnings (Last 6 Months) for Chart.js
$monthsMap = [];
for ($i = 5; $i >= 0; $i--) {
    $dt = new DateTimeImmutable("first day of -{$i} months");
    $monthsMap[$dt->format('Y-m')] = $dt->format('M Y');
}
$monthlyDirect = array_fill_keys(array_keys($monthsMap), 0.0);
$monthlyUpline = array_fill_keys(array_keys($monthsMap), 0.0);

$chartStmt = $pdo->prepare(
    "SELECT DATE_FORMAT(`created_at`, '%Y-%m') AS ym,
            `type`,
            COALESCE(SUM(`amount`), 0) AS total
     FROM `commissions`
     WHERE `beneficiary_id` = :aid
       AND `created_at` >= DATE_FORMAT(DATE_SUB(CURDATE(), INTERVAL 5 MONTH), '%Y-%m-01')
     GROUP BY ym, `type`"
);
$chartStmt->execute([':aid' => $advisorId]);
foreach ($chartStmt->fetchAll() as $row) {
    $ym = $row['ym'];
    if ($row['type'] === 'direct' && isset($monthlyDirect[$ym])) {
        $monthlyDirect[$ym] = round((float)$row['total'], 2);
    } elseif ($row['type'] === 'upline' && isset($monthlyUpline[$ym])) {
        $monthlyUpline[$ym] = round((float)$row['total'], 2);
    }
}

// 4. Recent Commissions Table (uses e.student_id)
$recentCommStmt = $pdo->prepare(
    "SELECT cm.`id`,
            cm.`type`,
            cm.`level`,
            cm.`amount`,
            cm.`status`,
            cm.`created_at`,
            s.`full_name` AS student_name,
            c.`title` AS course_title,
            reg.`full_name` AS registered_by_name
     FROM `commissions` cm
     INNER JOIN `enrollments` e ON e.`id` = cm.`enrollment_id`
     INNER JOIN `users` s ON s.`id` = e.`student_id`
     INNER JOIN `courses` c ON c.`id` = e.`course_id`
     INNER JOIN `users` reg ON reg.`id` = e.`registered_by`
     WHERE cm.`beneficiary_id` = :aid
     ORDER BY cm.`created_at` DESC
     LIMIT 12"
);
$recentCommStmt->execute([':aid' => $advisorId]);
$recentCommissions = $recentCommStmt->fetchAll();

$pageTitle  = 'Advisor Dashboard';
$layoutRole = 'advisor';
require_once dirname(__DIR__) . '/includes/layout/header.php';
?>

<div class="d-flex flex-column flex-sm-row justify-content-between align-items-sm-center gap-2 mb-4">
    <div>
        <h3 class="fw-bold mb-1">Advisor Dashboard</h3>
        <p class="text-muted small mb-0">
            Advisor ID: <span class="badge bg-dark font-monospace">#<?= $advisorId ?></span> &bull; <?= e_($advisor['full_name']) ?>
        </p>
    </div>
    <div class="d-flex gap-2">
        <a href="<?= e_(BASE_URL) ?>/advisor/register_student.php" class="btn btn-primary">
            <i class="bi bi-person-plus me-1"></i> Register Student
        </a>
        <a href="<?= e_(BASE_URL) ?>/advisor/submit_payment.php" class="btn btn-outline-primary">
            <i class="bi bi-upload me-1"></i> Submit Payment
        </a>
    </div>
</div>

<!-- Top Row KPI Cards -->
<div class="row g-3 mb-3">
    <div class="col-sm-6 col-xl-3">
        <div class="card shadow-sm border-0 h-100 border-start border-primary border-4">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-center mb-1">
                    <span class="text-muted small text-uppercase fw-bold">Total Students</span>
                    <i class="bi bi-people text-primary fs-4"></i>
                </div>
                <h3 class="fw-bold mb-1"><?= number_format($totalStudents) ?></h3>
                <a href="<?= e_(BASE_URL) ?>/advisor/my_students.php" class="small text-decoration-none">View all students &rarr;</a>
            </div>
        </div>
    </div>

    <div class="col-sm-6 col-xl-3">
        <div class="card shadow-sm border-0 h-100 border-start border-warning border-4">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-center mb-1">
                    <span class="text-muted small text-uppercase fw-bold">Pending List</span>
                    <i class="bi bi-hourglass-split text-warning fs-4"></i>
                </div>
                <h3 class="fw-bold mb-1"><?= number_format($pendingCount) ?></h3>
                <a href="<?= e_(BASE_URL) ?>/advisor/pending.php" class="small text-decoration-none">Manage pending &rarr;</a>
            </div>
        </div>
    </div>

    <div class="col-sm-6 col-xl-3">
        <div class="card shadow-sm border-0 h-100 border-start border-success border-4">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-center mb-1">
                    <span class="text-muted small text-uppercase fw-bold">Direct Commissions</span>
                    <span class="badge bg-success-subtle text-success border border-success-subtle"><?= $directCount ?>x</span>
                </div>
                <h4 class="fw-bold mb-1 text-success"><?= e_(format_lkr($directTotal)) ?></h4>
                <small class="text-muted"><?= e_(format_lkr($directRateSetting, false)) ?> rate per direct sale</small>
            </div>
        </div>
    </div>

    <div class="col-sm-6 col-xl-3">
        <div class="card shadow-sm border-0 h-100 border-start border-info border-4">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-center mb-1">
                    <span class="text-muted small text-uppercase fw-bold">Upline Commissions</span>
                    <span class="badge bg-info-subtle text-info border border-info-subtle"><?= $uplineCount ?>x</span>
                </div>
                <h4 class="fw-bold mb-1 text-info"><?= e_(format_lkr($uplineTotal)) ?></h4>
                <small class="text-muted"><?= e_(format_lkr($uplineRateSetting, false)) ?> rate on paid completions</small>
            </div>
        </div>
    </div>
</div>

<!-- Wallet / Payout Summary Cards -->
<div class="row g-3 mb-4">
    <div class="col-md-4">
        <div class="card shadow-sm border-0 bg-white">
            <div class="card-body d-flex justify-content-between align-items-center">
                <div>
                    <div class="small text-muted text-uppercase fw-bold">Total Earned</div>
                    <h4 class="fw-bold mb-0"><?= e_(format_lkr($totalEarned)) ?></h4>
                </div>
                <i class="bi bi-graph-up-arrow fs-2 text-primary opacity-75"></i>
            </div>
        </div>
    </div>

    <div class="col-md-4">
        <div class="card shadow-sm border-0 bg-white">
            <div class="card-body d-flex justify-content-between align-items-center">
                <div>
                    <div class="small text-muted text-uppercase fw-bold">Total Paid Out</div>
                    <h4 class="fw-bold mb-0 text-success"><?= e_(format_lkr($totalPaidOut)) ?></h4>
                </div>
                <i class="bi bi-bank fs-2 text-success opacity-75"></i>
            </div>
        </div>
    </div>

    <div class="col-md-4">
        <div class="card shadow-sm border-0 bg-dark text-white">
            <div class="card-body d-flex justify-content-between align-items-center">
                <div>
                    <div class="small text-white-50 text-uppercase fw-bold">Balance Payable</div>
                    <h4 class="fw-bold mb-0 text-warning"><?= e_(format_lkr($balancePayable)) ?></h4>
                </div>
                <i class="bi bi-wallet2 fs-2 text-warning"></i>
            </div>
        </div>
    </div>
</div>

<!-- Monthly Earnings Chart -->
<div class="card shadow-sm border-0 mb-4">
    <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
        <h5 class="mb-0 fw-bold">Monthly Commission Earnings (Last 6 Months)</h5>
        <span class="badge bg-light text-dark border">Direct vs Upline</span>
    </div>
    <div class="card-body">
        <div style="height: 260px;">
            <canvas id="advisorEarningsChart"></canvas>
        </div>
    </div>
</div>

<!-- Recent Commissions Table -->
<div class="card shadow-sm border-0">
    <div class="card-header bg-white py-3">
        <h5 class="mb-0 fw-bold">Recent Commissions</h5>
    </div>
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th class="ps-3">Date</th>
                        <th>Student</th>
                        <th>Course</th>
                        <th>Type &amp; Level</th>
                        <th class="text-end">Amount</th>
                        <th class="pe-3">Status</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($recentCommissions)): ?>
                        <tr>
                            <td colspan="6" class="text-center text-muted py-4">
                                No commissions earned yet. Register students and submit their payment receipts to start earning!
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($recentCommissions as $comm): ?>
                            <tr>
                                <td class="ps-3 small text-muted"><?= e_(date('Y-m-d', strtotime($comm['created_at']))) ?></td>
                                <td>
                                    <div class="fw-semibold"><?= e_($comm['student_name']) ?></div>
                                    <?php if ($comm['type'] === 'upline' && (int)$comm['level'] > 0): ?>
                                        <div class="small text-muted">Via advisor: <?= e_($comm['registered_by_name']) ?></div>
                                    <?php endif; ?>
                                </td>
                                <td class="small"><?= e_($comm['course_title']) ?></td>
                                <td>
                                    <?php if ($comm['type'] === 'direct'): ?>
                                        <span class="badge bg-success">Direct (Level 0)</span>
                                    <?php else: ?>
                                        <span class="badge bg-info text-dark">Upline (Level <?= (int)$comm['level'] ?>)</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-end fw-bold"><?= e_(format_lkr($comm['amount'])) ?></td>
                                <td class="pe-3">
                                    <?php if ($comm['status'] === 'paid'): ?>
                                        <span class="badge bg-success">Paid Out</span>
                                    <?php else: ?>
                                        <span class="badge bg-primary">Earned (Payable)</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.3/dist/chart.umd.min.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
    const ctx = document.getElementById('advisorEarningsChart');
    if (!ctx) return;

    new Chart(ctx, {
        type: 'bar',
        data: {
            labels: <?= json_encode(array_values($monthsMap)) ?>,
            datasets: [
                {
                    label: 'Direct Commissions (LKR)',
                    data: <?= json_encode(array_values($monthlyDirect)) ?>,
                    backgroundColor: 'rgba(25, 135, 84, 0.8)',
                    borderRadius: 4
                },
                {
                    label: 'Upline Commissions (LKR)',
                    data: <?= json_encode(array_values($monthlyUpline)) ?>,
                    backgroundColor: 'rgba(13, 202, 240, 0.8)',
                    borderRadius: 4
                }
            ]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            scales: {
                x: { stacked: true },
                y: {
                    stacked: true,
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

<?php require_once dirname(__DIR__) . '/includes/layout/footer.php'; ?>