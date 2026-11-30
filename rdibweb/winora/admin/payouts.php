<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/auth.php';

// Requires 'payouts.manage' permission
$currentUser = require_permission('payouts.manage');
$pdo = db();

// Fetch payout batches history
$sql = "SELECT po.*,
               adv.full_name AS advisor_name,
               adv.email AS advisor_email,
               adv.phone AS advisor_phone,
               adm.full_name AS processed_by_name,
               (SELECT COUNT(*) FROM commissions cm WHERE cm.payout_id = po.id) AS items_count
        FROM payouts po
        INNER JOIN users adv ON adv.id = po.advisor_id
        LEFT JOIN users adm ON adm.id = po.created_by
        ORDER BY po.paid_date DESC, po.id DESC";
$payouts = $pdo->query($sql)->fetchAll();

// Also calculate total unpaid payable balance across all advisors
$unpaidStmt = $pdo->query(
    "SELECT COALESCE(SUM(amount), 0) AS total_unpaid,
            COUNT(DISTINCT beneficiary_id) AS advisors_due
     FROM commissions
     WHERE status IN ('earned', 'approved')"
);
$unpaidSummary = $unpaidStmt->fetch() ?: ['total_unpaid' => 0, 'advisors_due' => 0];

$pageTitle  = 'Advisor Payouts';
$layoutRole = 'admin';
require_once dirname(__DIR__) . '/includes/layout/header.php';
?>

<div class="d-flex flex-column flex-sm-row justify-content-between align-items-sm-center gap-2 mb-4">
    <div>
        <h3 class="fw-bold mb-1">Advisor Payouts</h3>
        <p class="text-muted small mb-0">
            Total Unpaid Commissions: <strong class="text-danger"><?= e_(format_lkr($unpaidSummary['total_unpaid'])) ?></strong>
            across <strong><?= (int)$unpaidSummary['advisors_due'] ?></strong> advisor(s).
        </p>
    </div>
    <a href="<?= e_(BASE_URL) ?>/admin/payout_form.php" class="btn btn-primary">
        <i class="bi bi-plus-circle me-1"></i> Create New Payout
    </a>
</div>

<div class="card shadow-sm border-0">
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th class="ps-3">Payout ID</th>
                        <th>Paid Date</th>
                        <th>Advisor</th>
                        <th>Bank / Transfer Ref</th>
                        <th class="text-center">Commissions</th>
                        <th class="text-end">Total Paid</th>
                        <th>Note</th>
                        <th class="pe-3">Processed By</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($payouts)): ?>
                        <tr>
                            <td colspan="8" class="text-center text-muted py-4">No payouts have been recorded yet.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($payouts as $po): ?>
                            <tr>
                                <td class="ps-3 fw-bold font-monospace">#<?= (int)$po['id'] ?></td>
                                <td class="small fw-semibold"><?= e_($po['paid_date']) ?></td>
                                <td>
                                    <div class="fw-semibold"><?= e_($po['advisor_name']) ?></div>
                                    <div class="small text-muted"><?= e_($po['advisor_phone'] ?: $po['advisor_email']) ?></div>
                                </td>
                                <td class="font-monospace small"><?= e_($po['reference']) ?></td>
                                <td class="text-center">
                                    <span class="badge bg-info text-dark"><?= (int)$po['items_count'] ?> items</span>
                                </td>
                                <td class="text-end fw-bold text-success"><?= e_(format_lkr($po['amount'])) ?></td>
                                <td class="small text-muted" style="max-width: 220px;"><?= e_($po['note'] ?: '—') ?></td>
                                <td class="pe-3 small"><?= e_($po['processed_by_name'] ?: 'System') ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php require_once dirname(__DIR__) . '/includes/layout/footer.php'; ?>