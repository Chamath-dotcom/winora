<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/mailer.php';

// Requires 'payouts.manage' permission
$currentUser = require_permission('payouts.manage');
$pdo = db();

// Fetch advisors who currently have unpaid commissions (status IN ('earned', 'approved'))
$advSql = "SELECT u.id, u.full_name, u.email, u.phone,
                  COUNT(cm.id) AS unpaid_count,
                  COALESCE(SUM(cm.amount), 0) AS unpaid_total
           FROM users u
           INNER JOIN commissions cm ON cm.beneficiary_id = u.id
           WHERE cm.status IN ('earned', 'approved')
           GROUP BY u.id
           ORDER BY unpaid_total DESC, u.full_name ASC";
$advisorsWithDue = $pdo->query($advSql)->fetchAll();

$selectedAdvisorId = isset($_REQUEST['advisor_id']) ? (int)$_REQUEST['advisor_id'] : 0;
$selectedAdvisor   = null;
$unpaidCommissions = [];

if ($selectedAdvisorId > 0) {
    $uStmt = $pdo->prepare('SELECT id, full_name, email, phone FROM users WHERE id = :id LIMIT 1');
    $uStmt->execute([':id' => $selectedAdvisorId]);
    $selectedAdvisor = $uStmt->fetch() ?: null;

    if ($selectedAdvisor) {
        $cmStmt = $pdo->prepare(
            "SELECT cm.id, cm.enrollment_id, cm.type, cm.level, cm.amount, cm.status, cm.created_at,
                    s.full_name AS student_name,
                    c.title AS course_title
             FROM commissions cm
             INNER JOIN enrollments e ON e.id = cm.enrollment_id
             INNER JOIN users s ON s.id = e.user_id
             INNER JOIN courses c ON c.id = e.course_id
             WHERE cm.beneficiary_id = :aid
               AND cm.status IN ('earned', 'approved')
             ORDER BY cm.created_at ASC, cm.id ASC"
        );
        $cmStmt->execute([':aid' => $selectedAdvisorId]);
        $unpaidCommissions = $cmStmt->fetchAll();
    }
}

$errors = [];
$formData = [
    'paid_date' => date('Y-m-d'),
    'reference' => '',
    'note'      => '',
];

// Handle Payout Submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['submit_payout'])) {
    require_csrf();

    $formData['paid_date'] = trim((string)($_POST['paid_date'] ?? ''));
    $formData['reference'] = trim((string)($_POST['reference'] ?? ''));
    $formData['note']      = trim((string)($_POST['note'] ?? ''));
    $selectedCommIds       = isset($_POST['commission_ids']) && is_array($_POST['commission_ids'])
        ? array_values(array_unique(array_map('intval', $_POST['commission_ids'])))
        : [];
    $selectedCommIds = array_filter($selectedCommIds, static fn(int $id): bool => $id > 0);

    if (!$selectedAdvisor) {
        $errors[] = 'Please select a valid advisor.';
    }
    if (empty($selectedCommIds)) {
        $errors[] = 'Please tick at least one unpaid commission to include in this payout.';
    }
    $parsedDate = DateTimeImmutable::createFromFormat('Y-m-d', $formData['paid_date']);
    if (!$parsedDate || $parsedDate->format('Y-m-d') !== $formData['paid_date']) {
        $errors[] = 'Please enter a valid payment date.';
    }
    if ($formData['reference'] === '') {
        $errors[] = 'Bank transfer reference or receipt number is required.';
    }

    if (empty($errors) && $selectedAdvisor) {
        try {
            $pdo->beginTransaction();

            // Lock selected commission rows FOR UPDATE and verify ownership + unpaid status
            $placeholders = implode(',', array_fill(0, count($selectedCommIds), '?'));
            $lockSql = "SELECT id, amount, type, level, enrollment_id
                        FROM commissions
                        WHERE beneficiary_id = ?
                          AND status IN ('earned', 'approved')
                          AND id IN ({$placeholders})
                        FOR UPDATE";
            $lockParams = array_merge([$selectedAdvisorId], $selectedCommIds);
            $lockStmt = $pdo->prepare($lockSql);
            $lockStmt->execute($lockParams);
            $lockedRows = $lockStmt->fetchAll();

            if (count($lockedRows) !== count($selectedCommIds)) {
                throw new RuntimeException('One or more selected commissions are invalid or have already been paid.');
            }

            $payoutTotal = 0.0;
            $verifiedIds = [];
            foreach ($lockedRows as $lr) {
                $payoutTotal += (float)$lr['amount'];
                $verifiedIds[] = (int)$lr['id'];
            }
            $payoutTotal = round($payoutTotal, 2);

            // 1. Insert payout record
            $insPayout = $pdo->prepare(
                'INSERT INTO payouts (
                    advisor_id, amount, paid_date, reference, note, created_by, created_at
                 ) VALUES (
                    :advisor_id, :amount, :paid_date, :reference, :note, :created_by, NOW()
                 )'
            );
            $insPayout->execute([
                ':advisor_id' => $selectedAdvisorId,
                ':amount'     => number_format($payoutTotal, 2, '.', ''),
                ':paid_date'  => $formData['paid_date'],
                ':reference'  => $formData['reference'],
                ':note'       => $formData['note'] !== '' ? $formData['note'] : null,
                ':created_by' => (int)$currentUser['id'],
            ]);

            $payoutId = (int)$pdo->lastInsertId();

            // 2. Mark selected commissions as 'paid' and attach payout_id
            $updPlaceholders = implode(',', array_fill(0, count($verifiedIds), '?'));
            $updSql = "UPDATE commissions
                       SET status = 'paid',
                           payout_id = ?
                       WHERE beneficiary_id = ?
                         AND id IN ({$updPlaceholders})";
            $updParams = array_merge([$payoutId, $selectedAdvisorId], $verifiedIds);
            $updStmt = $pdo->prepare($updSql);
            $updStmt->execute($updParams);

            // 3. Queue email notification to the advisor
            $subject = APP_NAME . ' - Commission Payout Processed (' . format_lkr($payoutTotal) . ')';
            $body = '<p>Dear ' . e_($selectedAdvisor['full_name']) . ',</p>'
                  . '<p>A commission payout has been processed to your account:</p>'
                  . '<ul>'
                  . '<li><strong>Payout ID:</strong> #' . $payoutId . '</li>'
                  . '<li><strong>Total Amount Paid:</strong> ' . e_(format_lkr($payoutTotal)) . '</li>'
                  . '<li><strong>Commissions Settled:</strong> ' . count($verifiedIds) . ' item(s)</li>'
                  . '<li><strong>Payment Date:</strong> ' . e_($formData['paid_date']) . '</li>'
                  . '<li><strong>Reference:</strong> ' . e_($formData['reference']) . '</li>'
                  . ($formData['note'] !== '' ? '<li><strong>Note:</strong> ' . e_($formData['note']) . '</li>' : '')
                  . '</ul>'
                  . '<p>You can view your full payout statement in your Advisor Portal under <strong>Payouts</strong>.</p>'
                  . '<p>Best regards,<br>' . e_(APP_NAME) . ' Finance Team</p>';

            queue_email($selectedAdvisor['email'], $selectedAdvisor['full_name'], $subject, $body);

            // 4. Write audit log
            audit_log('payout_processed', 'payouts', $payoutId, [
                'advisor_id'     => $selectedAdvisorId,
                'advisor_email'  => $selectedAdvisor['email'],
                'amount'         => $payoutTotal,
                'paid_date'      => $formData['paid_date'],
                'reference'      => $formData['reference'],
                'commission_ids' => $verifiedIds,
                'processed_by'   => (int)$currentUser['id'],
            ]);

            $pdo->commit();

            set_flash('success', 'Payout #' . $payoutId . ' of ' . format_lkr($payoutTotal) . ' recorded for ' . $selectedAdvisor['full_name'] . '.');
            redirect('/admin/payouts.php');
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $errors[] = 'Failed to process payout: ' . $e->getMessage();
        }
    }
}

$pageTitle  = 'Process Advisor Payout';
$layoutRole = 'admin';
require_once dirname(__DIR__) . '/includes/layout/header.php';
?>

<div class="d-flex flex-column flex-sm-row justify-content-between align-items-sm-center gap-2 mb-4">
    <div>
        <h3 class="fw-bold mb-1">Process Advisor Payout</h3>
        <p class="text-muted small mb-0">Select an advisor, choose unpaid commissions to settle, and record the bank transfer.</p>
    </div>
    <a href="<?= e_(BASE_URL) ?>/admin/payouts.php" class="btn btn-outline-secondary">
        <i class="bi bi-arrow-left me-1"></i> Back to Payouts
    </a>
</div>

<?php if (!empty($errors)): ?>
    <div class="alert alert-danger">
        <ul class="mb-0">
            <?php foreach ($errors as $error): ?>
                <li><?= e_($error) ?></li>
            <?php endforeach; ?>
        </ul>
    </div>
<?php endif; ?>

<!-- Step 1: Advisor Selector -->
<div class="card shadow-sm border-0 mb-4">
    <div class="card-body">
        <form method="GET" action="" class="row g-3 align-items-end">
            <div class="col-md-8">
                <label for="advisor_id" class="form-label fw-semibold">Select Advisor with Payable Balance</label>
                <select class="form-select" id="advisor_id" name="advisor_id" onchange="this.form.submit()">
                    <option value="0">-- Choose an Advisor --</option>
                    <?php foreach ($advisorsWithDue as $adv): ?>
                        <option value="<?= (int)$adv['id'] ?>" <?= $selectedAdvisorId === (int)$adv['id'] ? 'selected' : '' ?>>
                            <?= e_($adv['full_name']) ?> (<?= e_($adv['email']) ?>) — <?= (int)$adv['unpaid_count'] ?> unpaid | <?= e_(format_lkr($adv['unpaid_total'])) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-4">
                <button type="submit" class="btn btn-outline-primary">Load Unpaid Commissions</button>
            </div>
        </form>
    </div>
</div>

<?php if ($selectedAdvisor): ?>
    <?php if (empty($unpaidCommissions)): ?>
        <div class="alert alert-info">
            <strong><?= e_($selectedAdvisor['full_name']) ?></strong> currently has no unpaid commissions.
        </div>
    <?php else: ?>
        <form method="POST" action="" novalidate>
            <?= csrf_field() ?>
            <input type="hidden" name="advisor_id" value="<?= $selectedAdvisorId ?>">
            <input type="hidden" name="submit_payout" value="1">

            <div class="row g-4">
                <!-- Left: Select Unpaid Commissions -->
                <div class="col-lg-8">
                    <div class="card shadow-sm border-0">
                        <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
                            <h5 class="mb-0 fw-bold">Unpaid Commissions for <?= e_($selectedAdvisor['full_name']) ?></h5>
                            <div class="btn-group btn-group-sm">
                                <button type="button" class="btn btn-outline-primary" id="payAllBtn">Pay All</button>
                                <button type="button" class="btn btn-outline-secondary" id="clearAllBtn">Clear</button>
                            </div>
                        </div>
                        <div class="card-body p-0">
                            <div class="table-responsive">
                                <table class="table table-hover align-middle mb-0">
                                    <thead class="table-light">
                                        <tr>
                                            <th class="ps-3" style="width: 45px;">
                                                <input type="checkbox" class="form-check-input" id="masterCheck" checked>
                                            </th>
                                            <th>ID</th>
                                            <th>Earned Date</th>
                                            <th>Student &amp; Course</th>
                                            <th>Type</th>
                                            <th class="text-end pe-3">Amount</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($unpaidCommissions as $cm): ?>
                                            <tr>
                                                <td class="ps-3">
                                                    <input type="checkbox"
                                                           class="form-check-input comm-check"
                                                           name="commission_ids[]"
                                                           value="<?= (int)$cm['id'] ?>"
                                                           data-amount="<?= e_((string)$cm['amount']) ?>"
                                                           checked>
                                                </td>
                                                <td class="font-monospace small">#<?= (int)$cm['id'] ?></td>
                                                <td class="small text-muted"><?= e_(date('Y-m-d', strtotime($cm['created_at']))) ?></td>
                                                <td>
                                                    <div class="fw-medium"><?= e_($cm['student_name']) ?></div>
                                                    <div class="small text-muted"><?= e_($cm['course_title']) ?></div>
                                                </td>
                                                <td>
                                                    <?php if ($cm['type'] === 'direct'): ?>
                                                        <span class="badge bg-success">Direct</span>
                                                    <?php else: ?>
                                                        <span class="badge bg-info text-dark">Upline (L<?= (int)$cm['level'] ?>)</span>
                                                    <?php endif; ?>
                                                </td>
                                                <td class="text-end pe-3 fw-semibold"><?= e_(format_lkr($cm['amount'])) ?></td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Right: Payout Details & Confirmation -->
                <div class="col-lg-4">
                    <div class="card shadow-sm border-0">
                        <div class="card-header bg-dark text-white py-3">
                            <h5 class="mb-0 fw-bold">Payout Summary</h5>
                        </div>
                        <div class="card-body">
                            <div class="p-3 bg-light rounded border text-center mb-3">
                                <div class="small text-muted text-uppercase fw-bold">Selected Payout Amount</div>
                                <h3 class="fw-bold text-success mb-1" id="selectedTotalDisplay">LKR 0.00</h3>
                                <div class="small text-muted"><span id="selectedCountDisplay">0</span> commission(s) selected</div>
                            </div>

                            <div class="mb-3">
                                <label for="paid_date" class="form-label fw-semibold">Payment Date *</label>
                                <input type="date" class="form-control" id="paid_date" name="paid_date"
                                       value="<?= e_($formData['paid_date']) ?>" required>
                            </div>

                            <div class="mb-3">
                                <label for="reference" class="form-label fw-semibold">Bank Reference / Slip No *</label>
                                <input type="text" class="form-control" id="reference" name="reference"
                                       placeholder="e.g., TRF-20261118-001"
                                       value="<?= e_($formData['reference']) ?>" required>
                            </div>

                            <div class="mb-4">
                                <label for="note" class="form-label fw-semibold">Note (Optional)</label>
                                <textarea class="form-control" id="note" name="note" rows="3"
                                          placeholder="Bank name, account last 4 digits, or remarks..."><?= e_($formData['note']) ?></textarea>
                            </div>

                            <button type="submit" class="btn btn-success w-100 py-2 fw-semibold"
                                    onclick="return confirm('Confirm recording this payout and marking selected commissions as PAID?');">
                                <i class="bi bi-check2-circle me-1"></i> Confirm &amp; Mark Paid
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </form>
    <?php endif; ?>
<?php endif; ?>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const checkboxes   = document.querySelectorAll('.comm-check');
    const masterCheck  = document.getElementById('masterCheck');
    const totalDisplay = document.getElementById('selectedTotalDisplay');
    const countDisplay = document.getElementById('selectedCountDisplay');

    function recalculatePayout() {
        if (!totalDisplay) return;
        let sum = 0;
        let count = 0;
        checkboxes.forEach(cb => {
            if (cb.checked) {
                sum += parseFloat(cb.getAttribute('data-amount') || '0');
                count++;
            }
        });
        totalDisplay.textContent = 'LKR ' + sum.toLocaleString('en-US', {
            minimumFractionDigits: 2,
            maximumFractionDigits: 2
        });
        countDisplay.textContent = String(count);
        if (masterCheck) {
            masterCheck.checked = (count > 0 && count === checkboxes.length);
        }
    }

    checkboxes.forEach(cb => cb.addEventListener('change', recalculatePayout));

    masterCheck?.addEventListener('change', function () {
        checkboxes.forEach(cb => cb.checked = this.checked);
        recalculatePayout();
    });

    document.getElementById('payAllBtn')?.addEventListener('click', () => {
        checkboxes.forEach(cb => cb.checked = true);
        recalculatePayout();
    });

    document.getElementById('clearAllBtn')?.addEventListener('click', () => {
        checkboxes.forEach(cb => cb.checked = false);
        recalculatePayout();
    });

    recalculatePayout();
});
</script>

<?php require_once dirname(__DIR__) . '/includes/layout/footer.php'; ?>