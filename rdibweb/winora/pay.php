<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/srn_helper.php';

$pdo = db();
$codeInput = strtoupper(trim((string)($_GET['code'] ?? $_POST['code'] ?? '')));
$enrollment = null;
$error = '';

if ($codeInput !== '') {
    $stmt = $pdo->prepare(
        "SELECT e.*,
                u.`full_name` AS student_name, u.`email` AS student_email, u.`phone` AS student_phone,
                u.`address` AS student_address, u.`srn` AS student_srn,
                c.`title` AS course_title
         FROM `enrollments` e
         INNER JOIN `users` u ON u.`id` = e.`student_id`
         INNER JOIN `courses` c ON c.`id` = e.`course_id`
         WHERE e.`payment_code` = :code
         LIMIT 1"
    );
    $stmt->execute([':code' => $codeInput]);
    $enrollment = $stmt->fetch();

    if (!$enrollment) {
        $error = 'Invalid Payment Code. Please check the code sent to your email.';
    }
}

$halfPercent = (float)(get_setting('half_payment_percent', 50) ?? 50);
$amountToPay = 0.0;
$payhereHash = '';
$orderId     = '';

if ($enrollment && $enrollment['status'] !== 'paid' && $enrollment['status'] !== 'cancelled') {
    $totalFee   = (float)$enrollment['total_fee'];
    $paidAmount = (float)$enrollment['paid_amount'];
    $balance    = round(max(0.0, $totalFee - $paidAmount), 2);

    if ($paidAmount <= 0 && $enrollment['payment_plan'] === 'half') {
        $amountToPay = round(($totalFee * $halfPercent) / 100, 2);
    } else {
        $amountToPay = $balance;
    }

    // Order ID encodes enrollment ID + timestamp for unique gateway reference
    $orderId = 'ENR-' . (int)$enrollment['id'] . '-' . time();
    $amountFormatted = number_format($amountToPay, 2, '.', '');
    $currency = 'LKR';

    // Generate PayHere MD5 Security Hash
    $payhereHash = strtoupper(
        md5(
            PAYHERE_MERCHANT_ID .
            $orderId .
            $amountFormatted .
            $currency .
            strtoupper(md5(PAYHERE_MERCHANT_SECRET))
        )
    );
}

$checkoutUrl = PAYHERE_SANDBOX
    ? 'https://sandbox.payhere.lk/pay/checkout'
    : 'https://www.payhere.lk/pay/checkout';

$pageTitle = 'Online Course Payment';
require_once __DIR__ . '/includes/layout/public_header.php';
?>

<section class="py-5">
    <div class="container" style="max-width: 620px;">
        <div class="card border-0 shadow-sm">
            <div class="card-header bg-dark text-white py-3">
                <h4 class="mb-0 fw-bold"><i class="bi bi-credit-card-2-front me-2"></i>Online Fee Payment Portal</h4>
            </div>
            <div class="card-body p-4">
                <form method="GET" action="" class="mb-4">
                    <label for="code" class="form-label fw-semibold">Enter Your Payment Code</label>
                    <div class="input-group">
                        <input type="text" class="form-control font-monospace text-uppercase" id="code" name="code"
                               placeholder="e.g., PAY-8F3A9C21" value="<?= e_($codeInput) ?>" required>
                        <button type="submit" class="btn btn-primary">Lookup</button>
                    </div>
                </form>

                <?php if ($error !== ''): ?>
                    <div class="alert alert-danger"><?= e_($error) ?></div>
                <?php elseif (isset($_GET['paid']) && $_GET['paid'] === '1' && $enrollment): ?>
                    <div class="alert alert-success">
                        <h5 class="fw-bold"><i class="bi bi-check-circle-fill me-1"></i>Payment Completed!</h5>
                        <p class="mb-1">Thank you, <strong><?= e_($enrollment['student_name']) ?></strong>. Your payment is being confirmed.</p>
                        <?php if (!empty($enrollment['student_srn'])): ?>
                            <div class="p-2 bg-white border rounded mt-2">
                                <strong>Your Student Registration Number (SRN):</strong>
                                <span class="badge bg-success fs-6 font-monospace"><?= e_($enrollment['student_srn']) ?></span>
                            </div>
                        <?php else: ?>
                            <p class="small text-muted mb-0">Refresh this page in a few seconds to view your assigned SRN.</p>
                        <?php endif; ?>
                    </div>
                <?php elseif ($enrollment): ?>
                    <div class="p-3 bg-light rounded border mb-4">
                        <div class="d-flex justify-content-between mb-2">
                            <span class="text-muted small">Student Name:</span>
                            <strong><?= e_($enrollment['student_name']) ?></strong>
                        </div>
                        <?php if (!empty($enrollment['student_srn'])): ?>
                            <div class="d-flex justify-content-between mb-2">
                                <span class="text-muted small">Assigned SRN:</span>
                                <span class="badge bg-dark font-monospace"><?= e_($enrollment['student_srn']) ?></span>
                            </div>
                        <?php endif; ?>
                        <div class="d-flex justify-content-between mb-2">
                            <span class="text-muted small">Course:</span>
                            <strong><?= e_($enrollment['course_title']) ?></strong>
                        </div>
                        <div class="d-flex justify-content-between mb-2">
                            <span class="text-muted small">Payment Plan:</span>
                            <span class="text-uppercase fw-semibold"><?= e_($enrollment['payment_plan']) ?></span>
                        </div>
                        <div class="d-flex justify-content-between border-top pt-2 mt-2">
                            <span class="fw-bold">Amount Payable Now:</span>
                            <strong class="text-primary fs-5"><?= e_(format_lkr($amountToPay)) ?></strong>
                        </div>
                    </div>

                    <?php if ($enrollment['status'] === 'paid'): ?>
                        <div class="alert alert-success mb-0">
                            This enrollment is already <strong>Fully Paid</strong>!
                            <?php if (!empty($enrollment['student_srn'])): ?>
                                Your SRN is <strong><?= e_($enrollment['student_srn']) ?></strong>.
                            <?php endif; ?>
                        </div>
                    <?php else: ?>
                        <?php
                        $nameParts = explode(' ', trim((string)$enrollment['student_name']), 2);
                        $firstName = $nameParts[0];
                        $lastName  = $nameParts[1] ?? 'Student';
                        ?>
                        <form method="POST" action="<?= e_($checkoutUrl) ?>">
                            <input type="hidden" name="merchant_id" value="<?= e_(PAYHERE_MERCHANT_ID) ?>">
                            <input type="hidden" name="return_url" value="<?= e_(BASE_URL . '/pay.php?code=' . urlencode($codeInput) . '&paid=1') ?>">
                            <input type="hidden" name="cancel_url" value="<?= e_(BASE_URL . '/pay.php?code=' . urlencode($codeInput)) ?>">
                            <input type="hidden" name="notify_url" value="<?= e_(BASE_URL . '/pay_notify.php') ?>">
                            <input type="hidden" name="order_id" value="<?= e_($orderId) ?>">
                            <input type="hidden" name="items" value="<?= e_($enrollment['course_title']) ?>">
                            <input type="hidden" name="currency" value="LKR">
                            <input type="hidden" name="amount" value="<?= e_(number_format($amountToPay, 2, '.', '')) ?>">
                            <input type="hidden" name="first_name" value="<?= e_($firstName) ?>">
                            <input type="hidden" name="last_name" value="<?= e_($lastName) ?>">
                            <input type="hidden" name="email" value="<?= e_($enrollment['student_email']) ?>">
                            <input type="hidden" name="phone" value="<?= e_($enrollment['student_phone'] ?: '0770000000') ?>">
                            <input type="hidden" name="address" value="<?= e_($enrollment['student_address'] ?: 'Sri Lanka') ?>">
                            <input type="hidden" name="city" value="Colombo">
                            <input type="hidden" name="country" value="Sri Lanka">
                            <input type="hidden" name="hash" value="<?= e_($payhereHash) ?>">

                            <button type="submit" class="btn btn-success btn-lg w-100 fw-bold">
                                <i class="bi bi-lock-fill me-1"></i> Pay <?= e_(format_lkr($amountToPay)) ?> Securely
                            </button>
                        </form>
                    <?php endif; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>
</section>

<?php require_once __DIR__ . '/includes/layout/public_footer.php'; ?>