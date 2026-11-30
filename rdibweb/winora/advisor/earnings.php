<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/auth.php';

// Read-only earnings statement for logged-in advisor
$advisor = require_advisor();
$pdo = db();
$advisorId = (int)$advisor['id'];

$typeFilter   = (string)($_GET['type'] ?? 'all');
$statusFilter = (string)($_GET['status'] ?? 'all');

$where  = ['cm.`beneficiary_id` = :aid'];
$params = [':aid' => $advisorId];

if (in_array($typeFilter, ['direct', 'upline'], true)) {
    $where[] = 'cm.`type` = :type';
    $params[':type'] = $typeFilter;
}
if (in_array($statusFilter, ['earned', 'approved', 'paid'], true)) {
    $where[] = 'cm.`status` = :status';
    $params[':status'] = $statusFilter;
}

$whereSql = implode(' AND ', $where);

$sql = "SELECT cm.*,
               s.`full_name` AS student_name,
               s.`srn` AS student_srn,
               c.`title` AS course_title,
               c.`course_type` AS course_type,
               reg.`full_name` AS registered_by_name,
               po.`paid_at` AS payout_date,
               po.`reference` AS payout_reference
        FROM `commissions` cm
        INNER JOIN `enrollments` e ON e.`id` = cm.`enrollment_id`
        INNER JOIN `users` s ON s.`id` = e.`student_id`
        INNER JOIN `courses` c ON c.`id` = e.`course_id`
        INNER JOIN `users` reg ON reg.`id` = e.`registered_by`
        LEFT JOIN `payouts` po ON po.`id` = cm.`payout_id`
        WHERE {$whereSql}
        ORDER BY cm.`created_at` DESC, cm.`id` DESC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$earnings = $stmt->fetchAll();

// Overall summary totals for this advisor
$sumStmt = $pdo->prepare(
    "SELECT
        COALESCE(SUM(CASE WHEN `type` = 'direct' THEN `amount` ELSE 0 END), 0) AS direct_sum,
        COALESCE(SUM(CASE WHEN `type` = 'upline' THEN `amount` ELSE 0 END), 0) AS upline_sum,
        COALESCE(SUM(CASE WHEN `status` IN ('earned', 'approved') THEN `amount` ELSE 0 END), 0) AS payable_sum,
        COALESCE(SUM(CASE WHEN `status` = 'paid' THEN `amount` ELSE 0 END), 0) AS paid_sum
     FROM `commissions`
     WHERE `beneficiary_id` = :aid"
);
$sumStmt->execute([':aid' => $advisorId]);
$summary = $sumStmt->fetch() ?: [];

$pageTitle  = 'My Commission Earnings';
$layoutRole = 'advisor';
require_once dirname(__DIR__) . '/includes/layout/header.php';
?>

<div class="d-flex flex-column flex-sm-row justify-content-between align-items-sm-center gap-2 mb-4">
    <div>
        <h3 class="fw-bold mb-1">My Earnings</h3>
        <p class="text-muted small mb-0">Read-only ledger of all direct and upline commissions credited to your account.</p>
    </div>
    <a href="<?= e_(BASE_URL) ?>/advisor/payouts.php" class="btn btn-outline-primary">
        <i class="bi bi-bank me-1"></i> View Payout History
    </a>
</div>

<div class="row g-3 mb-4">
    <div class="col-sm-6 col-xl-3">
        <div class="card shadow-sm border-0 border-start border-success border-4">
            <div class="card-body py-3">
                <div class="small text-muted text-uppercase fw-bold">Direct Earnings</div>
                <h5 class="fw-bold mb-0 text-success"><?= e_(format_lkr($summary['direct_sum'] ?? 0)) ?></h5>
            </div>
        </div>
    </div>
    <div class="col-sm-6 col-xl-3">
        <div class="card shadow-sm border-0 border-start border-info border-4">
            <div class="card-body py-3">
                <div class="small text-muted text-uppercase fw-bold">Upline Earnings</div>
                <h5 class="fw-bold mb-0 text-info"><?= e_(format_lkr($summary['upline_sum'] ?? 0)) ?></h5>
            </div>
        </div>
    </div>
    <div class="col-sm-6 col-xl-3">
        <div class="card shadow-sm border-0 border-start border-warning border-4">
            <div class="card-body py-3">
                <div class="small text-muted text-uppercase fw-bold">Unpaid Balance</div>
                <h5 class="fw-bold mb-0 text-warning"><?= e_(format_lkr($summary['payable_sum'] ?? 0)) ?></h5>
            </div>
        </div>
    </div>
    <div class="col-sm-6 col-xl-3">
        <div class="card shadow-sm border-0 border-start border-dark border-4">
            <div class="card-body py-3">
                <div class="small text-muted text-uppercase fw-bold">Total Paid Out</div>
                <h5 class="fw-bold mb-0"><?= e_(format_lkr($summary['paid_sum'] ?? 0)) ?></h5>
            </div>
        </div>
    </div>
</div>

<!-- Filters -->
<div class="card shadow-sm border-0 mb-4">
    <div class="card-body py-3">
        <form method="GET" action="" class="row g-2 align-items-center">
            <div class="col-auto">
                <select name="type" class="form-select form-select-sm" onchange="this.form.submit()">
                    <option value="all" <?= $typeFilter === 'all' ? 'selected' : '' ?>>All Types</option>
                    <option value="direct" <?= $typeFilter === 'direct' ? 'selected' : '' ?>>Direct Only</option>
                    <option value="upline" <?= $typeFilter === 'upline' ? 'selected' : '' ?>>Upline Only</option>
                </select>
            </div>
            <div class="col-auto">
                <select name="status" class="form-select form-select-sm" onchange="this.form.submit()">
                    <option value="all" <?= $statusFilter === 'all' ? 'selected' : '' ?>>All Statuses</option>
                    <option value="earned" <?= $statusFilter === 'earned' ? 'selected' : '' ?>>Unpaid (Earned)</option>
                    <option value="approved" <?= $statusFilter === 'approved' ? 'selected' : '' ?>>Unpaid (Approved)</option>
                    <option value="paid" <?= $statusFilter === 'paid' ? 'selected' : '' ?>>Paid Out</option>
                </select>
            </div>
            <?php if ($typeFilter !== 'all' || $statusFilter !== 'all'): ?>
                <div class="col-auto">
                    <a href="<?= e_(BASE_URL) ?>/advisor/earnings.php" class="btn btn-sm btn-outline-secondary">Reset</a>
                </div>
            <?php endif; ?>
        </form>
    </div>
</div>

<div class="card shadow-sm border-0">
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
                        <th>Status</th>
                        <th class="pe-3">Payout Details</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($earnings)): ?>
                        <tr>
                            <td colspan="7" class="text-center text-muted py-4">No commission records found.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($earnings as $row): ?>
                            <tr>
                                <td class="ps-3 small text-muted"><?= e_(date('Y-m-d', strtotime($row['created_at']))) ?></td>
                                <td>
                                    <div class="fw-semibold">
                                        <?= e_($row['student_name']) ?>
                                        <?php if (!empty($row['student_srn'])): ?>
                                            <span class="badge bg-dark font-monospace ms-1"><?= e_($row['student_srn']) ?></span>
                                        <?php endif; ?>
                                    </div>
                                    <?php if ($row['type'] === 'upline' && (int)$row['level'] > 0): ?>
                                        <div class="small text-muted">Via: <?= e_($row['registered_by_name']) ?></div>
                                    <?php endif; ?>
                                </td>
                                <td class="small">
                                    <?= e_($row['course_title']) ?>
                                    <?php if (($row['course_type'] ?? 'main') === 'additional'): ?>
                                        <span class="badge bg-warning-subtle text-dark border border-warning-subtle ms-1" style="font-size: 0.65rem;">Additional</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if ($row['type'] === 'direct'): ?>
                                        <span class="badge bg-success">Direct (Level 0)</span>
                                    <?php else: ?>
                                        <span class="badge bg-info text-dark">Upline (Level <?= (int)$row['level'] ?>)</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-end fw-bold"><?= e_(format_lkr($row['amount'])) ?></td>
                                <td>
                                    <?php if ($row['status'] === 'paid'): ?>
                                        <span class="badge bg-success">Paid</span>
                                    <?php else: ?>
                                        <span class="badge bg-warning text-dark">Payable</span>
                                    <?php endif; ?>
                                </td>
                                <td class="pe-3 small text-muted">
                                    <?php if ($row['status'] === 'paid' && !empty($row['payout_id'])): ?>
                                        Paid on <?= e_(!empty($row['payout_date']) ? date('Y-m-d', strtotime($row['payout_date'])) : '—') ?> (Ref: <?= e_($row['payout_reference'] ?? '—') ?>)
                                    <?php else: ?>
                                        Awaiting payout batch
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

<?php require_once dirname(__DIR__) . '/includes/layout/footer.php'; ?>