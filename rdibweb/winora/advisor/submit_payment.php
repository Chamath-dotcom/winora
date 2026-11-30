<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/mailer.php';

// Only logged-in advisors (is_advisor = 1) may access
$advisor = require_advisor();
$pdo = db();
$advisorId = (int)$advisor['id'];

$halfPaymentPercent = (float)(get_setting('half_payment_percent', 50) ?? 50);
$bankInstructions   = (string)(get_setting('bank_instructions', 'Please deposit into the official Winora bank account and upload a clear receipt.') ?? '');

// Fetch all eligible enrollments registered by this advisor (uses e.student_id)
$enrSql = "SELECT e.`id`,
                  e.`student_id`,
                  e.`course_id`,
                  e.`delivery_mode`,
                  e.`payment_plan`,
                  e.`total_fee`,
                  e.`paid_amount`,
                  (e.`total_fee` - e.`paid_amount`) AS balance_amount,
                  e.`status`,
                  u.`full_name` AS student_name,
                  u.`email` AS student_email,
                  c.`title` AS course_title,
                  (SELECT COUNT(*) FROM `payments` p WHERE p.`enrollment_id` = e.`id` AND p.`status` = 'submitted') AS submitted_count,
                  (SELECT COUNT(*) FROM `payments` p2 WHERE p2.`enrollment_id` = e.`id` AND p2.`status` = 'approved') AS approved_count
           FROM `enrollments` e
           INNER JOIN `users` u ON u.`id` = e.`student_id`
           INNER JOIN `courses` c ON c.`id` = e.`course_id`
           WHERE e.`registered_by` = :advisor_id
             AND e.`status` IN ('pending', 'partially_paid')
           ORDER BY e.`id` DESC";
$enrStmt = $pdo->prepare($enrSql);
$enrStmt->execute([':advisor_id' => $advisorId]);
$enrollments = $enrStmt->fetchAll();

// Map enrollments by ID for validation and JS data attributes
$enrollmentsMap = [];
foreach ($enrollments as $item) {
    $enrollmentsMap[(int)$item['id']] = $item;
}

$errors = [];
$formData = [
    'enrollment_id'  => isset($_GET['enrollment_id']) ? (int)$_GET['enrollment_id'] : 0,
    'amount'         => '',
    'paid_date'      => date('Y-m-d'),
    'bank_reference' => '',
];

// Ensure uploads/receipts/ directory exists outside direct public access
if (!is_dir(UPLOAD_RECEIPTS_PATH)) {
    @mkdir(UPLOAD_RECEIPTS_PATH, 0750, true);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();

    $formData['enrollment_id']  = (int)($_POST['enrollment_id'] ?? 0);
    $formData['amount']         = trim((string)($_POST['amount'] ?? ''));
    $formData['paid_date']      = trim((string)($_POST['paid_date'] ?? ''));
    $formData['bank_reference'] = trim((string)($_POST['bank_reference'] ?? ''));

    // 1. Validate ownership and enrollment existence
    if (!isset($enrollmentsMap[$formData['enrollment_id']])) {
        $errors[] = 'Please select a valid pending enrollment belonging to you.';
    } else {
        $targetEnrollment = $enrollmentsMap[$formData['enrollment_id']];
        $totalFee         = (float)$targetEnrollment['total_fee'];
        $paidAmount       = (float)$targetEnrollment['paid_amount'];
        $balance          = round(max(0.0, $totalFee - $paidAmount), 2);
        $submittedCount   = (int)$targetEnrollment['submitted_count'];
        $approvedCount    = (int)$targetEnrollment['approved_count'];

        // Do not allow a new submission while another payment is still 'submitted'
        if ($submittedCount > 0) {
            $errors[] = 'A payment receipt for this enrollment is already submitted and awaiting staff verification.';
        }

        // Validate amount
        if ($formData['amount'] === '' || !is_numeric($formData['amount']) || (float)$formData['amount'] <= 0) {
            $errors[] = 'Please enter a valid payment amount greater than zero.';
        } else {
            $amountVal = round((float)$formData['amount'], 2);

            if ($amountVal > $balance + 0.009) {
                $errors[] = 'Payment amount (' . format_lkr($amountVal) . ') cannot exceed the remaining balance (' . format_lkr($balance) . ').';
            }

            // First payment validation for 'half' plan
            $isFirstPayment = ($paidAmount <= 0.0 && $approvedCount === 0);
            if ($targetEnrollment['payment_plan'] === 'half' && $isFirstPayment) {
                $minFirstPayment = round(($totalFee * $halfPaymentPercent) / 100, 2);
                if ($amountVal + 0.009 < $minFirstPayment) {
                    $errors[] = "For the Half Payment plan, the first installment must be at least {$halfPaymentPercent}% of the total fee (" . format_lkr($minFirstPayment) . ').';
                }
            } elseif ($targetEnrollment['payment_plan'] === 'full' && $isFirstPayment) {
                if ($amountVal + 0.009 < $balance) {
                    $errors[] = 'This student is enrolled under the Full Payment plan. Please submit the full amount (' . format_lkr($balance) . ').';
                }
            }
        }
    }

    // 2. Validate paid date
    $parsedDate = DateTimeImmutable::createFromFormat('Y-m-d', $formData['paid_date']);
    if (!$parsedDate || $parsedDate->format('Y-m-d') !== $formData['paid_date']) {
        $errors[] = 'Please enter a valid payment date.';
    } elseif ($formData['paid_date'] > date('Y-m-d')) {
        $errors[] = 'Paid date cannot be in the future.';
    }

    // 3. Validate bank reference
    if ($formData['bank_reference'] === '' || mb_strlen($formData['bank_reference']) < 2) {
        $errors[] = 'Bank reference / transaction ID is required.';
    }

    // 4. Validate receipt upload (jpg/png/pdf, max 5MB)
    $storedReceiptName = null;
    if (!isset($_FILES['receipt']) || $_FILES['receipt']['error'] === UPLOAD_ERR_NO_FILE) {
        $errors[] = 'Please upload the bank deposit slip / payment receipt (JPG, PNG, or PDF).';
    } else {
        $file = $_FILES['receipt'];
        if ($file['error'] !== UPLOAD_ERR_OK) {
            $errors[] = 'Receipt upload failed with error code: ' . $file['error'];
        } elseif ($file['size'] > MAX_UPLOAD_SIZE) {
            $errors[] = 'Receipt file size must not exceed 5 MB.';
        } else {
            $finfo = new finfo(FILEINFO_MIME_TYPE);
            $mime  = $finfo->file($file['tmp_name']);
            $allowedMimes = [
                'image/jpeg'      => 'jpg',
                'image/png'       => 'png',
                'application/pdf' => 'pdf',
            ];

            if (!isset($allowedMimes[$mime])) {
                $errors[] = 'Invalid file type. Only JPG, PNG, and PDF receipts are allowed.';
            } elseif (empty($errors)) {
                $storedReceiptName = 'rcpt_' . bin2hex(random_bytes(16)) . '.' . $allowedMimes[$mime];
                $destination = UPLOAD_RECEIPTS_PATH . '/' . $storedReceiptName;

                if (!move_uploaded_file($file['tmp_name'], $destination)) {
                    $errors[] = 'Failed to save uploaded receipt file to secure storage.';
                    $storedReceiptName = null;
                }
            }
        }
    }

    // 5. Persist payment and queue notification to staff with 'payments.approve'
    if (empty($errors) && $storedReceiptName !== null) {
        $targetEnrollment = $enrollmentsMap[$formData['enrollment_id']];
        $amountDecimal    = number_format((float)$formData['amount'], 2, '.', '');

        try {
            $pdo->beginTransaction();

            // Re-check inside transaction with row lock to prevent race-condition duplicate submissions
            $lockStmt = $pdo->prepare(
                "SELECT COUNT(*) FROM `payments` WHERE `enrollment_id` = :eid AND `status` = 'submitted' FOR UPDATE"
            );
            $lockStmt->execute([':eid' => (int)$targetEnrollment['id']]);
            if ((int)$lockStmt->fetchColumn() > 0) {
                throw new RuntimeException('Another payment for this enrollment is already awaiting review.');
            }

            $insSql = "INSERT INTO `payments` (
                           `enrollment_id`, `submitted_by`, `amount`, `paid_date`, `bank_reference`,
                           `receipt_path`, `status`, `created_at`
                       ) VALUES (
                           :enrollment_id, :submitted_by, :amount, :paid_date, :bank_reference,
                           :receipt_path, 'submitted', NOW()
                       )";
            $insStmt = $pdo->prepare($insSql);
            $insStmt->execute([
                ':enrollment_id'  => (int)$targetEnrollment['id'],
                ':submitted_by'   => $advisorId,
                ':amount'         => $amountDecimal,
                ':paid_date'      => $formData['paid_date'],
                ':bank_reference' => $formData['bank_reference'],
                ':receipt_path'   => 'receipts/' . $storedReceiptName,
            ]);

            $paymentId = (int)$pdo->lastInsertId();

            // Find active staff members with 'payments.approve' permission (joins `permissions` table)
            $staffSql = "SELECT DISTINCT u.`id`, u.`full_name`, u.`email`
                         FROM `users` u
                         LEFT JOIN `user_permissions` up ON up.`user_id` = u.`id`
                         LEFT JOIN `permissions` p ON p.`id` = up.`permission_id`
                         WHERE u.`status` = 'active'
                           AND (u.`role` = 'super_admin' OR (u.`role` = 'staff' AND p.`code` = 'payments.approve'))";
            $approvers = $pdo->query($staffSql)->fetchAll();

            $mailSubject = APP_NAME . ' - New Payment Receipt Submitted (#' . $paymentId . ')';

            foreach ($approvers as $approver) {
                if (!empty($approver['email'])) {
                    queue_email(
                        (string)$approver['email'],
                        (int)$approver['id'],
                        'payment_submitted_to_staff',
                        $mailSubject,
                        [
                            'name'           => $approver['full_name'],
                            'payment_id'     => $paymentId,
                            'enrollment_id'  => (int)$targetEnrollment['id'],
                            'advisor_name'   => $advisor['full_name'],
                            'student_name'   => $targetEnrollment['student_name'] . ' (' . $targetEnrollment['student_email'] . ')',
                            'course_title'   => $targetEnrollment['course_title'],
                            'amount'         => $amountDecimal,
                            'paid_date'      => $formData['paid_date'],
                            'bank_reference' => $formData['bank_reference'],
                            'queue_url'      => BASE_URL . '/admin/approval_queue.php',
                        ]
                    );
                }
            }

            audit_log('payment_submitted', 'payments', $paymentId, [
                'enrollment_id'  => (int)$targetEnrollment['id'],
                'advisor_id'     => $advisorId,
                'amount'         => $amountDecimal,
                'paid_date'      => $formData['paid_date'],
                'bank_reference' => $formData['bank_reference'],
            ]);

            $pdo->commit();

            set_flash('success', 'Payment receipt submitted successfully! Staff will verify and approve it shortly.');
            redirect('/advisor/pending.php');
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            if (is_file(UPLOAD_RECEIPTS_PATH . '/' . $storedReceiptName)) {
                @unlink(UPLOAD_RECEIPTS_PATH . '/' . $storedReceiptName);
            }
            $errors[] = 'Could not submit payment: ' . $e->getMessage();
        }
    }
}

$pageTitle  = 'Submit Payment Receipt';
$layoutRole = 'advisor';
require_once dirname(__DIR__) . '/includes/layout/header.php';
?>

<div class="d-flex flex-column flex-sm-row justify-content-between align-items-sm-center gap-2 mb-4">
    <div>
        <h3 class="fw-bold mb-1">Submit Payment Receipt</h3>
        <p class="text-muted small mb-0">Upload proof of bank transfer or deposit for one of your pending student enrollments.</p>
    </div>
    <a href="<?= e_(BASE_URL) ?>/advisor/pending.php" class="btn btn-outline-secondary">
        <i class="bi bi-arrow-left me-1"></i> Back to Pending List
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

<?php if (empty($enrollments)): ?>
    <div class="alert alert-info">
        You have no pending or partially paid enrollments requiring payment submission right now.
    </div>
<?php else: ?>
    <div class="row g-4">
        <div class="col-lg-7">
            <div class="card shadow-sm border-0">
                <div class="card-header bg-white py-3">
                    <h5 class="mb-0 fw-bold">Payment Details</h5>
                </div>
                <div class="card-body p-4">
                    <form method="POST" action="" enctype="multipart/form-data" novalidate>
                        <?= csrf_field() ?>

                        <div class="mb-3">
                            <label for="enrollment_id" class="form-label fw-semibold">Select Student Enrollment *</label>
                            <select class="form-select" id="enrollment_id" name="enrollment_id" required>
                                <option value="">-- Choose Enrollment --</option>
                                <?php foreach ($enrollments as $enr): ?>
                                    <?php
                                    $bal = round(max(0.0, (float)$enr['balance_amount']), 2);
                                    $isBlocked = ((int)$enr['submitted_count']) > 0;
                                    $isFirst = ((float)$enr['paid_amount'] <= 0.0 && (int)$enr['approved_count'] === 0);
                                    ?>
                                    <option value="<?= (int)$enr['id'] ?>"
                                            data-total="<?= e_((string)$enr['total_fee']) ?>"
                                            data-paid="<?= e_((string)$enr['paid_amount']) ?>"
                                            data-balance="<?= e_((string)$bal) ?>"
                                            data-plan="<?= e_($enr['payment_plan']) ?>"
                                            data-first="<?= $isFirst ? '1' : '0' ?>"
                                            data-blocked="<?= $isBlocked ? '1' : '0' ?>"
                                            <?= (int)$formData['enrollment_id'] === (int)$enr['id'] ? 'selected' : '' ?>
                                            <?= $isBlocked ? 'disabled' : '' ?>>
                                        #<?= (int)$enr['id'] ?> - <?= e_($enr['student_name']) ?> | <?= e_($enr['course_title']) ?> (Balance: <?= e_(format_lkr($bal)) ?>)<?= $isBlocked ? ' [Under Review]' : '' ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div id="enrollmentSummaryBox" class="alert alert-light border small d-none mb-3">
                            <div class="row g-2">
                                <div class="col-4">
                                    <span class="text-muted d-block">Total Fee</span>
                                    <strong id="sumTotalFee">-</strong>
                                </div>
                                <div class="col-4">
                                    <span class="text-muted d-block">Paid So Far</span>
                                    <strong class="text-success" id="sumPaidFee">-</strong>
                                </div>
                                <div class="col-4">
                                    <span class="text-muted d-block">Remaining Balance</span>
                                    <strong class="text-danger" id="sumBalanceFee">-</strong>
                                </div>
                            </div>
                            <div class="mt-2 pt-2 border-top text-primary fw-semibold" id="sumPlanRule"></div>
                        </div>

                        <div class="row g-3 mb-3">
                            <div class="col-md-6">
                                <label for="amount" class="form-label fw-semibold">Amount Paid (LKR) *</label>
                                <div class="input-group">
                                    <span class="input-group-text">LKR</span>
                                    <input type="number" step="0.01" min="1" class="form-control" id="amount" name="amount"
                                           value="<?= e_($formData['amount']) ?>" required>
                                </div>
                            </div>

                            <div class="col-md-6">
                                <label for="paid_date" class="form-label fw-semibold">Date Paid *</label>
                                <input type="date" class="form-control" id="paid_date" name="paid_date"
                                       max="<?= date('Y-m-d') ?>"
                                       value="<?= e_($formData['paid_date']) ?>" required>
                            </div>
                        </div>

                        <div class="mb-3">
                            <label for="bank_reference" class="form-label fw-semibold">Bank Reference / Slip Number *</label>
                            <input type="text" class="form-control" id="bank_reference" name="bank_reference"
                                   placeholder="e.g., BOC-9845123 / Online Transfer Ref"
                                   value="<?= e_($formData['bank_reference']) ?>" required>
                        </div>

                        <div class="mb-4">
                            <label for="receipt" class="form-label fw-semibold">Upload Bank Receipt (JPG, PNG, or PDF, max 5MB) *</label>
                            <input type="file" class="form-control" id="receipt" name="receipt"
                                   accept="image/jpeg,image/png,application/pdf" required>
                            <div class="form-text">Ensure the reference number, date, and deposited amount are clearly visible.</div>
                        </div>

                        <button type="submit" class="btn btn-primary w-100 py-2 fw-semibold">
                            <i class="bi bi-cloud-arrow-up me-1"></i> Submit Receipt for Verification
                        </button>
                    </form>
                </div>
            </div>
        </div>

        <div class="col-lg-5">
            <div class="card shadow-sm border-0 bg-white">
                <div class="card-header bg-dark text-white py-3">
                    <h6 class="mb-0 fw-bold"><i class="bi bi-bank me-2"></i>Bank Deposit Instructions</h6>
                </div>
                <div class="card-body">
                    <div class="small" style="white-space: pre-line;"><?= e_($bankInstructions) ?></div>
                    <hr>
                    <ul class="small text-muted ps-3 mb-0">
                        <li class="mb-1">Only one pending receipt can be submitted per enrollment at a time.</li>
                        <li class="mb-1">Half-plan initial payments must be at least <strong><?= e_((string)$halfPaymentPercent) ?>%</strong> of the course fee.</li>
                        <li>Once approved by staff, course materials unlock automatically and commissions are credited.</li>
                    </ul>
                </div>
            </div>
        </div>
    </div>
<?php endif; ?>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const enrSelect   = document.getElementById('enrollment_id');
    const summaryBox  = document.getElementById('enrollmentSummaryBox');
    const sumTotal    = document.getElementById('sumTotalFee');
    const sumPaid     = document.getElementById('sumPaidFee');
    const sumBalance  = document.getElementById('sumBalanceFee');
    const sumPlanRule = document.getElementById('sumPlanRule');
    const amountInput = document.getElementById('amount');
    const halfPercent = <?= json_encode($halfPaymentPercent) ?>;

    function formatLkr(val) {
        return 'LKR ' + Number(val).toLocaleString('en-US', {
            minimumFractionDigits: 2,
            maximumFractionDigits: 2
        });
    }

    function updateEnrollmentDetails() {
        if (!enrSelect) return;
        const opt = enrSelect.options[enrSelect.selectedIndex];
        if (!opt || !opt.value) {
            summaryBox.classList.add('d-none');
            return;
        }

        const total   = parseFloat(opt.getAttribute('data-total') || '0');
        const paid    = parseFloat(opt.getAttribute('data-paid') || '0');
        const balance = parseFloat(opt.getAttribute('data-balance') || '0');
        const plan    = opt.getAttribute('data-plan');
        const isFirst = opt.getAttribute('data-first') === '1';

        sumTotal.textContent   = formatLkr(total);
        sumPaid.textContent    = formatLkr(paid);
        sumBalance.textContent = formatLkr(balance);
        amountInput.max        = balance.toFixed(2);

        if (plan === 'half' && isFirst) {
            const minHalf = Math.round(((total * halfPercent) / 100) * 100) / 100;
            sumPlanRule.textContent = 'Half Plan (1st Installment): Minimum payable is ' + formatLkr(minHalf) + ' (' + halfPercent + '%).';
            if (!amountInput.value) {
                amountInput.value = minHalf.toFixed(2);
            }
        } else if (plan === 'full' && isFirst) {
            sumPlanRule.textContent = 'Full Plan: Full payment of ' + formatLkr(balance) + ' is required.';
            if (!amountInput.value) {
                amountInput.value = balance.toFixed(2);
            }
        } else {
            sumPlanRule.textContent = 'Balance Installment: Maximum payable is ' + formatLkr(balance) + '.';
            if (!amountInput.value) {
                amountInput.value = balance.toFixed(2);
            }
        }

        summaryBox.classList.remove('d-none');
    }

    if (enrSelect) {
        enrSelect.addEventListener('change', function () {
            amountInput.value = '';
            updateEnrollmentDetails();
        });
        updateEnrollmentDetails();
    }
});
</script>

<?php require_once dirname(__DIR__) . '/includes/layout/footer.php'; ?>