<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/commission.php';

// Enforce super_admin or staff with 'payments.approve' permission
$admin = require_permission('payments.approve');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('/admin/approval_queue.php');
}

require_csrf();

$paymentId = (int)($_POST['payment_id'] ?? 0);
$action    = (string)($_POST['action'] ?? '');

if ($paymentId <= 0 || !in_array($action, ['approve', 'reject'], true)) {
    set_flash('danger', 'Invalid payment action request.');
    redirect('/admin/approval_queue.php');
}

if ($action === 'approve') {
    $result = approve_payment($paymentId, (int)$admin['id']);
    set_flash($result['ok'] ? 'success' : 'warning', $result['message']);
} else {
    $reason = trim((string)($_POST['reject_reason'] ?? ''));
    if ($reason === '') {
        set_flash('danger', 'A rejection reason is required when rejecting a payment.');
        redirect('/admin/approval_queue.php');
    }
    $result = reject_payment($paymentId, (int)$admin['id'], $reason);
    set_flash($result['ok'] ? 'success' : 'warning', $result['message']);
}

redirect('/admin/approval_queue.php');