<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/auth.php';

// Enforce super_admin or staff with 'commissions.manage' (or 'payouts.manage') permission
if (!has_permission('commissions.manage') && !has_permission('payouts.manage')) {
    require_permission('commissions.manage');
} else {
    require_role(['super_admin', 'staff']);
}

$pdo = db();

// Filter inputs
$advisorFilter = isset($_GET['advisor_id']) ? (int)$_GET['advisor_id'] : 0;
$typeFilter    = (string)($_GET['type'] ?? 'all');
$statusFilter  = (string)($_GET['status'] ?? 'all');
$dateFrom      = trim((string)($_GET['date_from'] ?? ''));
$dateTo        = trim((string)($_GET['date_to'] ?? ''));

$where  = ['1=1'];
$params = [];

if ($advisorFilter > 0) {
    $where[] = 'cm.beneficiary_id = :advisor_id';
    $params[':advisor_id'] = $advisorFilter;
}
if (in_array($typeFilter, ['direct', 'upline'], true)) {
    $where[] = 'cm.type = :type';
    $params[':type'] = $typeFilter;
}
if (in_array($statusFilter, ['earned', 'approved', 'paid'], true)) {
    $where[] = 'cm.status = :status';
    $params[':status'] = $statusFilter;
}
if ($dateFrom !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateFrom)) {
    $where[] = 'DATE(cm.created_at) >= :date_from';
    $params[':date_from'] = $dateFrom;
}
if ($dateTo !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateTo)) {
    $where[] = 'DATE(cm.created_at) <= :date_to';
    $params[':date_to'] = $dateTo;
}

$whereSql = implode(' AND ', $where);

// Fetch filtered ledger entries
$sql = "SELECT cm.*,
               adv.full_name AS advisor_name,
               adv.email AS advisor_email,
               s.full_name AS student_name,
               c.title AS course_title,
               po.reference AS payout_reference,
               po.paid_date AS payout_date
        FROM commissions cm
        INNER JOIN users adv ON adv.id = cm.beneficiary_id
        INNER JOIN enrollments e ON e.id = cm.enrollment_id
        INNER JOIN users s ON s.id = e.user_id
        INNER JOIN courses c ON c.id = e.course_id
        LEFT JOIN payouts po ON po.id = cm.payout_id
        WHERE {$whereSql}
        ORDER BY cm.created_at DESC, cm.id DESC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$commissions = $stmt->fetchAll();

// Calculate summary totals for current filter
$totalAmount  = 0.0;
$unpaidAmount = 0.0;
$paidAmount   = 0.0;
$directTotal  = 0.0;
$uplineTotal  = 0.0;

foreach ($commissions as $row) {
    $amt = (float)$row['amount'];
    $totalAmount += $amt;
    if ($row['status'] === 'paid') {
        $paidAmount += $amt;
    } else {
        $unpaidAmount += $amt;
    }
    if ($row['type'] === 'direct') {
        $directTotal += $amt;
    } elseif ($row['type'] === 'upline') {
        $uplineTotal += $amt;
    }
}

// Advisors dropdown
$advisorsList = $pdo->query(
    "SELECT id, full_name, email
     FROM users
     WHERE is_advisor = 1 AND role != 'super_admin'
     ORDER BY full_name ASC"
)->fetchAll();

$pageTitle  = 'Commissions Ledger';
$layoutRole = 'admin';
require_once dirname(__DIR__) . '/includes/layout/header.php';
?>

<div class="d-flex flex-column flex-sm-row justify-content-between align-items-sm-center gap-2 mb-4">
    <div>
        <h3 class="fw-bold mb-1">Commissions Ledger</h3>
        <p class="text-muted small mb-0">Filter and audit all direct and upline advisor commissions across the platform.</p>
    </div>
    <?php if (has_permission('payouts.manage')): ?>
        <a href="<?= e_(BASE_URL) ?>/admin/payout_form.php" class="btn btn-primary">
            <i class="bi bi-cash-coin me-1"></i> Process Advisor Payout
        </a>
    <?php endif; ?>
</div>

<!-- Filter Card -->
<div class="card shadow-sm border-0 mb-4">
    <div class="card-body">
        <form method="GET" action="" class="row g-3 align-items-end">
            <div class="col-md-3">
                <label for="advisor_id" class="form-label small fw-semibold">Advisor</label>
                <select class="form-select form-select-sm" id="advisor_id" name="advisor_id">
                    <option value="0">All Advisors</option>
                    <?php foreach ($advisorsList as $adv): ?>
                        <option value="<?= (int)$adv['id'] ?>" <?= $advisorFilter === (int)$adv['id'] ? 'selected' : '' ?>>
                            <?= e_($adv['full_name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <label for="type" class="form-label small fw-semibold">Type</label>
                <select class="form-select form-select-sm" id="type" name="type">
                    <option value="all" <?= $typeFilter === 'all' ? 'selected' : '' ?>>All Types</option>
                    <option value="direct" <?= $typeFilter === 'direct' ? 'selected' : '' ?>>Direct</option>
                    <option value="upline" <?= $typeFilter === 'upline' ? 'selected' : '' ?>>Upline</option>
                </select>
            </div>
            <div class="col-md-2">
                <label for="status" class="form-label small fw-semibold">Status</label>
                <select class="form-select form-select-sm" id="status" name="status">
                    <option value="all" <?= $statusFilter === 'all' ? 'selected' : '' ?>>All Statuses</option>
                    <option value="earned" <?= $statusFilter === 'earned' ? 'selected' : '' ?>>Earned (Unpaid)</option>
                    <option value="approved" <?= $statusFilter === 'approved' ? 'selected' : '' ?>>Approved (Unpaid)</option>
                    <option value="paid" <?= $statusFilter === 'paid' ? 'selected' : '' ?>>Paid</option>
                </select>
            </div>
            <div class="col-md-2">
                <label for="date_from" class="form-label small fw-semibold">From Date</label>
                <input type="date" class="form-control form-control-sm" id="date_from" name="date_from" value="<?= e_($dateFrom) ?>">
            </div>
            <div class="col-md-2">
                <label for="date_to" class="form-label small fw-semibold">To Date</label>
                <input type="date" class="form-control form-control-sm" id="date_to" name="date_to" value="<?= e_($dateTo) ?>">
            </div>
            <div class="col-md-1 d-flex gap-1">
                <button type="submit" class="btn btn-sm btn-primary w-100">Go</button>
                <a href="<?= e_(BASE_URL) ?>/admin/commissions.php" class="btn btn-sm btn-outline-secondary" title="Reset">
                    <i class="bi bi-x-lg"></i>
                </a>
            </div>
        </form>
    </div>
</div>

<!-- Filtered Totals Row -->
<div class="row g-3 mb-4">
    <div class="col-sm-6 col-xl-3">
        <div class="card shadow-sm border-0 border-start border-primary border-4">
            <div class="card-body py-3">
                <div class="small text-muted text-uppercase fw-bold">Filtered Total (<?= count($commissions) ?>)</div>
                <h5 class="fw-bold mb-0"><?= e_(format_lkr($totalAmount)) ?></h5>
            </div>
        </div>
    </div>
    <div class="col-sm-6 col-xl-3">
        <div class="card shadow-sm border-0 border-start border-warning border-4">
            <div class="card-body py-3">
                <div class="small text-muted text-uppercase fw-bold">Unpaid / Payable</div>
                <h5 class="fw-bold mb-0 text-warning"><?= e_(format_lkr($unpaidAmount)) ?></h5>
            </div>
        </div>
    </div>
    <div class="col-sm-6 col-xl-3">
        <div class="card shadow-sm border-0 border-start border-success border-4">
            <div class="card-body py-3">
                <div class="small text-muted text-uppercase fw-bold">Paid Out</div>
                <h5 class="fw-bold mb-0 text-success"><?= e_(format_lkr($paidAmount)) ?></h5>
            </div>
        </div>
    </div>
    <div class="col-sm-6 col-xl-3">
        <div class="card shadow-sm border-0 border-start border-info border-4">
            <div class="card-body py-3">
                <div class="small text-muted text-uppercase fw-bold">Direct / Upline Split</div>
                <div class="small fw-semibold">
                    Direct: <?= e_(format_lkr($directTotal, false)) ?> &bull; Upline: <?= e_(format_lkr($uplineTotal, false)) ?>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Commissions Ledger Table -->
<div class="card shadow-sm border-0">
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th class="ps-3">ID</th>
                        <th>Date</th>
                        <th>Advisor</th>
                        <th>Student &amp; Course</th>
                        <th>Type / Level</th>
                        <th class="text-end">Amount</th>
                        <th>Status</th>
                        <th class="pe-3">Payout Ref</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($commissions)): ?>
                        <tr>
                            <td colspan="8" class="text-center text-muted py-4">No commission records match the selected filters.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($commissions as $cm): ?>
                            <tr>
                                <td class="ps-3 font-monospace small">#<?= (int)$cm['id'] ?></td>
                                <td class="small text-muted"><?= e_(date('Y-m-d', strtotime($cm['created_at']))) ?></td>
                                <td>
                                    <div class="fw-semibold"><?= e_($cm['advisor_name']) ?></div>
                                    <div class="small text-muted"><?= e_($cm['advisor_email']) ?></div>
                                </td>
                                <td>
                                    <div class="fw-medium"><?= e_($cm['student_name']) ?></div>
                                    <div class="small text-muted"><?= e_($cm['course_title']) ?> (Enr #<?= (int)$cm['enrollment_id'] ?>)</div>
                                </td>
                                <td>
                                    <?php if ($cm['type'] === 'direct'): ?>
                                        <span class="badge bg-success">Direct (L0)</span>
                                    <?php else: ?>
                                        <span class="badge bg-info text-dark">Upline (L<?= (int)$cm['level'] ?>)</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-end fw-bold"><?= e_(format_lkr($cm['amount'])) ?></td>
                                <td>
                                    <?php if ($cm['status'] === 'paid'): ?>
                                        <span class="badge bg-success">Paid</span>
                                    <?php else: ?>
                                        <span class="badge bg-warning text-dark"><?= e_(ucfirst($cm['status'])) ?></span>
                                    <?php endif; ?>
                                </td>
                                <td class="pe-3 small font-monospace">
                                    <?php if (!empty($cm['payout_id'])): ?>
                                        #<?= (int)$cm['payout_id'] ?> (<?= e_($cm['payout_reference'] ?: $cm['payout_date']) ?>)
                                    <?php else: ?>
                                        <span class="text-muted">—</span>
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