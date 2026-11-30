<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/commission.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit('Method Not Allowed');
}

$merchantId     = (string)($_POST['merchant_id'] ?? '');
$orderId        = (string)($_POST['order_id'] ?? '');
$payhereAmount  = (string)($_POST['payhere_amount'] ?? '');
$payhereCurr    = (string)($_POST['payhere_currency'] ?? '');
$statusCode     = (string)($_POST['status_code'] ?? '');
$md5Sig         = (string)($_POST['md5sig'] ?? '');
$gatewayPayId   = trim((string)($_POST['payment_id'] ?? 'GATEWAY'));

// Verify PayHere cryptographic signature
$localMd5Sig = strtoupper(
    md5(
        $merchantId .
        $orderId .
        $payhereAmount .
        $payhereCurr .
        $statusCode .
        strtoupper(md5(PAYHERE_MERCHANT_SECRET))
    )
);

if ($localMd5Sig !== $md5Sig || $statusCode !== '2') {
    http_response_code(400);
    exit('Invalid signature or payment not completed');
}

// Extract enrollment ID from order_id (format: ENR-{id}-{timestamp})
if (!preg_match('/^ENR-(\d+)-/', $orderId, $m)) {
    http_response_code(400);
    exit('Invalid order reference');
}

$enrollmentId = (int)$m[1];
$pdo = db();

// Prevent duplicate processing for the same gateway payment ID
$bankRef = 'PAYHERE-' . $gatewayPayId;
$dupStmt = $pdo->prepare('SELECT `id` FROM `payments` WHERE `bank_reference` = :ref LIMIT 1');
$dupStmt->execute([':ref' => $bankRef]);
if ($dupStmt->fetch()) {
    http_response_code(200);
    exit('Already processed');
}

$enrStmt = $pdo->prepare('SELECT `id`, `student_id`, `registered_by` FROM `enrollments` WHERE `id` = :id LIMIT 1');
$enrStmt->execute([':id' => $enrollmentId]);
$enrollment = $enrStmt->fetch();

if (!$enrollment) {
    http_response_code(404);
    exit('Enrollment not found');
}

// Find a system super_admin ID to record as auto-reviewer
$sysAdminId = (int)($pdo->query("SELECT `id` FROM `users` WHERE `role` = 'super_admin' ORDER BY `id` ASC LIMIT 1")->fetchColumn() ?: $enrollment['registered_by']);

// 1. Insert payment record as 'submitted'
$ins = $pdo->prepare(
    "INSERT INTO `payments` (
        `enrollment_id`, `amount`, `receipt_path`, `bank_reference`, `paid_date`,
        `submitted_by`, `status`, `created_at`
     ) VALUES (
        :eid, :amount, 'gateway_online', :ref, CURDATE(),
        :sub_by, 'submitted', NOW()
     )"
);
$ins->execute([
    ':eid'    => $enrollmentId,
    ':amount' => number_format((float)$payhereAmount, 2, '.', ''),
    ':ref'    => $bankRef,
    ':sub_by' => (int)$enrollment['student_id'],
]);

$paymentId = (int)$pdo->lastInsertId();

// 2. Automatically approve payment -> generates SRN, activates student, & credits advisor commissions!
approve_payment($paymentId, $sysAdminId);

http_response_code(200);
echo 'OK';