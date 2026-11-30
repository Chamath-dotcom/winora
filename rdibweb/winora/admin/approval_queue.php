<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/auth.php';

// Requires super_admin or staff with 'payments.approve' permission
$currentUser = require_permission('payments.approve');
$pdo = db();

// Fetch all submitted payments awaiting verification (uses e.student_id)
$sql = "SELECT p.`id` AS payment_id,
               p.`amount`,
               p.`paid_date`,
               p.`bank_reference`,
               p.`receipt_path`,
               p.`created_at` AS submitted_at,
               e.`id` AS enrollment_id,
               e.`delivery_mode`,
               e.`payment_plan`,
               e.`total_fee`,
               e.`paid_amount`,
               e.`status` AS enrollment_status,
               s.`id` AS student_id,
               s.`srn` AS student_srn,
               s.`full_name` AS student_name,
               s.`email` AS student_email,
               s.`phone` AS student_phone,
               a.`id` AS advisor_id,
               a.`full_name` AS advisor_name,
               a.`email` AS advisor_email,
               c.`title` AS course_title,
               c.`course_type` AS course_type
        FROM `payments` p
        INNER JOIN `enrollments` e ON e.`id` = p.`enrollment_id`
        INNER JOIN `users` s ON s.`id` = e.`student_id`
        INNER JOIN `users` a ON a.`id` = e.`registered_by`
        INNER JOIN `courses` c ON c.`id` = e.`course_id`
        WHERE p.`status` = 'submitted'
        ORDER BY p.`created_at` ASC";

$submittedPayments = $pdo->query($sql)->fetchAll();

$pageTitle  = 'Payment Approval Queue';
$layoutRole = 'admin';
require_once dirname(__DIR__) . '/includes/layout/header.php';
?>

<div class="d-flex flex-column flex-sm-row justify-content-between align-items-sm-center gap-2 mb-4">
    <div>
        <h3 class="fw-bold mb-1">Payment Approval Queue</h3>
        <p class="text-muted small mb-0">Verify bank deposit receipts, approve enrollments, issue SRNs, and trigger advisor commissions.</p>
    </div>
    <span class="badge bg-primary fs-6 px-3 py-2">
        <?= count($submittedPayments) ?> Pending Review
    </span>
</div>

<div class="card shadow-sm border-0">
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th class="ps-3">Payment / Ref</th>
                        <th>Student</th>
                        <th>Advisor</th>
                        <th>Course &amp; Plan</th>
                        <th class="text-end">Amount</th>
                        <th>Receipt</th>
                        <th class="text-end pe-3">Decision</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($submittedPayments)): ?>
                        <tr>
                            <td colspan="7" class="text-center text-muted py-5">
                                <i class="bi bi-check2-circle fs-2 d-block mb-2 text-success"></i>
                                All submitted payments have been reviewed. The queue is empty!
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($submittedPayments as $row): ?>
                            <?php
                            $receiptUrl = BASE_URL . '/includes/receipt_serve.php?payment_id=' . (int)$row['payment_id'];
                            $isPdf = str_ends_with(strtolower((string)$row['receipt_path']), '.pdf');
                            $balanceBefore = max(0.0, (float)$row['total_fee'] - (float)$row['paid_amount']);
                            $courseType = (string)($row['course_type'] ?? 'main');
                            ?>
                            <tr>
                                <td class="ps-3">
                                    <div class="fw-bold font-monospace">#<?= (int)$row['payment_id'] ?></div>
                                    <div class="small fw-semibold text-primary"><?= e_($row['bank_reference']) ?></div>
                                    <div class="small text-muted">Paid: <?= e_($row['paid_date']) ?></div>
                                </td>
                                <td>
                                    <div class="fw-semibold">
                                        <?= e_($row['student_name']) ?>
                                        <?php if (!empty($row['student_srn'])): ?>
                                            <span class="badge bg-dark font-monospace ms-1"><?= e_($row['student_srn']) ?></span>
                                        <?php endif; ?>
                                    </div>
                                    <div class="small text-muted"><?= e_($row['student_phone'] ?: $row['student_email']) ?></div>
                                    <div class="small text-muted">Enr #<?= (int)$row['enrollment_id'] ?></div>
                                </td>
                                <td>
                                    <div class="fw-medium"><?= e_($row['advisor_name']) ?></div>
                                    <div class="small text-muted"><?= e_($row['advisor_email']) ?></div>
                                </td>
                                <td>
                                    <div class="fw-semibold">
                                        <?= e_($row['course_title']) ?>
                                        <?php if ($courseType === 'additional'): ?>
                                            <span class="badge bg-warning-subtle text-dark border border-warning-subtle ms-1" style="font-size: 0.7rem;">Additional</span>
                                        <?php else: ?>
                                            <span class="badge bg-primary-subtle text-primary border border-primary-subtle ms-1" style="font-size: 0.7rem;">Main</span>
                                        <?php endif; ?>
                                    </div>
                                    <div class="small text-muted">
                                        <span class="text-uppercase fw-semibold"><?= e_($row['payment_plan']) ?></span> &bull;
                                        Total: <?= e_(format_lkr($row['total_fee'], false)) ?> &bull;
                                        Bal: <?= e_(format_lkr($balanceBefore, false)) ?>
                                    </div>
                                </td>
                                <td class="text-end">
                                    <div class="fw-bold fs-6 text-success"><?= e_(format_lkr($row['amount'])) ?></div>
                                    <div class="small text-muted"><?= e_(date('M d, H:i', strtotime($row['submitted_at']))) ?></div>
                                </td>
                                <td>
                                    <button type="button"
                                            class="btn btn-sm btn-outline-dark preview-receipt-btn"
                                            data-url="<?= e_($receiptUrl) ?>"
                                            data-is-pdf="<?= $isPdf ? '1' : '0' ?>"
                                            data-title="Receipt #<?= (int)$row['payment_id'] ?> - <?= e_($row['bank_reference']) ?>">
                                        <i class="bi bi-file-earmark-check me-1"></i> Preview
                                    </button>
                                </td>
                                <td class="text-end pe-3">
                                    <div class="d-inline-flex gap-1">
                                        <!-- Approve Form -->
                                        <form method="POST" action="<?= e_(BASE_URL) ?>/admin/payment_action.php"
                                              onsubmit="return confirm('Approve payment #<?= (int)$row['payment_id'] ?> for <?= e_(format_lkr($row['amount'])) ?>?');">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="payment_id" value="<?= (int)$row['payment_id'] ?>">
                                            <input type="hidden" name="action" value="approve">
                                            <button type="submit" class="btn btn-sm btn-success">
                                                <i class="bi bi-check-lg me-1"></i> Approve
                                            </button>
                                        </form>

                                        <!-- Reject Modal Trigger -->
                                        <button type="button"
                                                class="btn btn-sm btn-outline-danger reject-modal-btn"
                                                data-payment-id="<?= (int)$row['payment_id'] ?>"
                                                data-student-name="<?= e_($row['student_name']) ?>"
                                                data-amount="<?= e_(format_lkr($row['amount'])) ?>">
                                            <i class="bi bi-x-lg me-1"></i> Reject
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- Receipt Preview Modal -->
<div class="modal fade" id="receiptPreviewModal" tabindex="-1" aria-labelledby="receiptPreviewLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title fw-bold" id="receiptPreviewLabel">Receipt Preview</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body text-center bg-light p-3" id="receiptPreviewBody" style="min-height: 400px;">
            </div>
            <div class="modal-footer">
                <a href="#" target="_blank" id="receiptOpenNewTab" class="btn btn-outline-primary btn-sm">
                    <i class="bi bi-box-arrow-up-right me-1"></i> Open Full Size
                </a>
                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

<!-- Reject Reason Modal -->
<div class="modal fade" id="rejectPaymentModal" tabindex="-1" aria-labelledby="rejectPaymentLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form method="POST" action="<?= e_(BASE_URL) ?>/admin/payment_action.php" class="modal-content">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="reject">
            <input type="hidden" name="payment_id" id="rejectPaymentId" value="">

            <div class="modal-header bg-danger text-white">
                <h5 class="modal-title fw-bold" id="rejectPaymentLabel">Reject Payment Receipt</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <p class="small text-muted mb-3">
                    You are rejecting payment <strong id="rejectPaymentSummary"></strong>. The advisor will receive an email with your reason and can resubmit.
                </p>
                <div class="mb-2">
                    <label for="reject_reason" class="form-label fw-semibold">Rejection Reason *</label>
                    <textarea class="form-control" id="reject_reason" name="reject_reason" rows="3"
                              placeholder="e.g., Bank reference number does not match statement / Receipt image is blurry" required></textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-danger">Confirm Rejection</button>
            </div>
        </form>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    // Receipt Preview Modal
    const previewModalEl = document.getElementById('receiptPreviewModal');
    const previewModal   = new bootstrap.Modal(previewModalEl);
    const previewTitle   = document.getElementById('receiptPreviewLabel');
    const previewBody    = document.getElementById('receiptPreviewBody');
    const openNewTabLink = document.getElementById('receiptOpenNewTab');

    document.querySelectorAll('.preview-receipt-btn').forEach(btn => {
        btn.addEventListener('click', function () {
            const url   = this.getAttribute('data-url');
            const isPdf = this.getAttribute('data-is-pdf') === '1';
            const title = this.getAttribute('data-title');

            previewTitle.textContent = title;
            openNewTabLink.href = url;
            previewBody.innerHTML = '';

            if (isPdf) {
                const iframe = document.createElement('iframe');
                iframe.src = url;
                iframe.style.width = '100%';
                iframe.style.height = '520px';
                iframe.style.border = 'none';
                previewBody.appendChild(iframe);
            } else {
                const img = document.createElement('img');
                img.src = url;
                img.alt = title;
                img.className = 'img-fluid rounded shadow-sm';
                img.style.maxHeight = '520px';
                previewBody.appendChild(img);
            }

            previewModal.show();
        });
    });

    // Reject Reason Modal
    const rejectModalEl   = document.getElementById('rejectPaymentModal');
    const rejectModal     = new bootstrap.Modal(rejectModalEl);
    const rejectIdInput   = document.getElementById('rejectPaymentId');
    const rejectSummary   = document.getElementById('rejectPaymentSummary');
    const rejectReasonBox = document.getElementById('reject_reason');

    document.querySelectorAll('.reject-modal-btn').forEach(btn => {
        btn.addEventListener('click', function () {
            const pid     = this.getAttribute('data-payment-id');
            const student = this.getAttribute('data-student-name');
            const amount  = this.getAttribute('data-amount');

            rejectIdInput.value = pid;
            rejectSummary.textContent = '#' + pid + ' (' + student + ' - ' + amount + ')';
            rejectReasonBox.value = '';
            rejectModal.show();
        });
    });
});
</script>

<?php require_once dirname(__DIR__) . '/includes/layout/footer.php'; ?>