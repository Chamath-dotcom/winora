<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/auth.php';

// Read-only payout history for logged-in advisor
$advisor = require_advisor();
$pdo = db();
$advisorId = (int)$advisor['id'];

$stmt = $pdo->prepare(
    "SELECT po.*,
            (SELECT COUNT(*) FROM commissions cm WHERE cm.payout_id = po.id) AS items_count
     FROM payouts po
     WHERE po.advisor_id = :aid
     ORDER BY po.paid_date DESC, po.id DESC"
);
$stmt->execute([':aid' => $advisorId]);
$payouts = $stmt->fetchAll();

$totalReceived = 0.0;
foreach ($payouts as $p) {
    $totalReceived += (float)$p['amount'];
}

$pageTitle  = 'My Payout History';
$layoutRole = 'advisor';
require_once dirname(__DIR__) . '/includes/layout/header.php';
?>

<div class="d-flex flex-column flex-sm-row justify-content-between align-items-sm-center gap-2 mb-4">
    <div>
        <h3 class="fw-bold mb-1">My Payout History</h3>
        <p class="text-muted small mb-0">
            Total Commission Payouts Received: <strong class="text-success"><?= e_(format_lkr($totalReceived)) ?></strong>
        </p>
    </div>
    <a href="<?= e_(BASE_URL) ?>/advisor/earnings.php" class="btn btn-outline-primary">
        <i class="bi bi-graph-up-arrow me-1"></i> View Full Earnings Ledger
    </a>
</div>

<div class="card shadow-sm border-0">
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th class="ps-3">Payout #</th>
                        <th>Payment Date</th>
                        <th>Bank Transfer Reference</th>
                        <th class="text-center">Commissions Included</th>
                        <th class="text-end">Amount Paid</th>
                        <th class="pe-3">Remarks</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($payouts)): ?>
                        <tr>
                            <td colspan="6" class="text-center text-muted py-4">No commission payouts have been issued to your account yet.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($payouts as $po): ?>
                            <tr>
                                <td class="ps-3 fw-bold font-monospace">#<?= (int)$po['id'] ?></td>
                                <td class="fw-semibold"><?= e_($po['paid_date']) ?></td>
                                <td class="font-monospace"><?= e_($po['reference']) ?></td>
                                <td class="text-center">
                                    <span class="badge bg-light text-dark border"><?= (int)$po['items_count'] ?> commissions</span>
                                </td>
                                <td class="text-end fw-bold text-success"><?= e_(format_lkr($po['amount'])) ?></td>
                                <td class="pe-3 small text-muted"><?= e_($po['note'] ?: '—') ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php require_once dirname(__DIR__) . '/includes/layout/footer.php'; ?>