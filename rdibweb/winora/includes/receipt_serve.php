<?php
declare(strict_types=1);

require_once __DIR__ . '/auth.php';

$user = require_login();
$pdo  = db();

$paymentId = isset($_GET['payment_id']) ? (int)$_GET['payment_id'] : 0;
if ($paymentId <= 0) {
    http_response_code(400);
    exit('Invalid payment receipt request.');
}

$stmt = $pdo->prepare(
    'SELECT id, enrollment_id, submitted_by, receipt_path
     FROM payments
     WHERE id = :id
     LIMIT 1'
);
$stmt->execute([':id' => $paymentId]);
$payment = $stmt->fetch();

if (!$payment || empty($payment['receipt_path'])) {
    http_response_code(404);
    exit('Receipt record not found.');
}

// Authorization: super_admin/staff with 'payments.approve' OR the advisor who submitted it
$authorized = false;
if (in_array($user['role'], ['super_admin', 'staff'], true) && has_permission('payments.approve')) {
    $authorized = true;
} elseif ((int)$payment['submitted_by'] === (int)$user['id']) {
    $authorized = true;
}

if (!$authorized) {
    http_response_code(403);
    exit('Access denied. You are not authorized to view this payment receipt.');
}

$safeFilename = basename((string)$payment['receipt_path']);
$fullPath     = UPLOAD_RECEIPTS_PATH . '/' . $safeFilename;

if (!is_file($fullPath) || !is_readable($fullPath)) {
    http_response_code(404);
    exit('Receipt file not found on server.');
}

$finfo = new finfo(FILEINFO_MIME_TYPE);
$mime  = $finfo->file($fullPath) ?: 'application/octet-stream';
$allowedServeMimes = ['image/jpeg', 'image/png', 'application/pdf'];
if (!in_array($mime, $allowedServeMimes, true)) {
    http_response_code(415);
    exit('Unsupported receipt file format.');
}

while (ob_get_level() > 0) {
    ob_end_clean();
}

header('Content-Type: ' . $mime);
header('Content-Disposition: inline; filename="' . $safeFilename . '"');
header('Content-Length: ' . (string)filesize($fullPath));
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, max-age=300, must-revalidate');

readfile($fullPath);
exit;