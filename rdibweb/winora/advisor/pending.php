<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/auth.php';

// Only logged-in advisors (is_advisor = 1) may access
$advisor = require_advisor();
$pdo = db();
$advisorId = (int)$advisor['id'];

// Fetch enrollments registered by this advisor with status 'pending' or 'partially_paid'
$sql = "SELECT e.`id` AS enrollment_id,
               e.`delivery_mode`,
               e.`payment_plan`,
               e.`total_fee`,
               e.`paid_amount`,
               (e.`total_fee` - e.`paid_amount`) AS balance_amount,
               e.`status` AS enrollment_status,
               e.`created_at` AS enrolled_at,
               u.`id` AS student_id,
               u.`full_name` AS student_name,
               u.`email` AS student_email,
               u.`phone` AS student_phone,
               c.`title` AS course_title,
               (SELECT COUNT(*) FROM `payments` p WHERE p.`enrollment_id` = e.`id` AND p.`status` = 'submitted') AS pending_review_count,
               (SELECT p2.`status` FROM `payments` p2 WHERE p2.`enrollment_id` = e.`id` ORDER BY p2.`id` DESC LIMIT 1) AS latest_payment_status
        FROM `enrollments` e
        INNER JOIN `users` u ON u.`id` = e.`student_id`
        INNER JOIN `courses` c ON c.`id` = e.`course_id`
        WHERE e.`registered_by` = :advisor_id
          AND e.`status` IN ('pending', 'partially_paid')
        ORDER BY e.`created_at` DESC";

$stmt = $pdo->prepare($sql);
$stmt->execute([':advisor_id' => $advisorId]);
$pendingEnrollments = $stmt->fetchAll();

$pageTitle  = 'Pending Payments & Enrollments';
$layoutRole = 'advisor';
require_once dirname(__DIR__) . '/includes/layout/header.php';
?>

<div class="d-flex flex-column flex-sm-row justify-content-between align-items-sm-center gap-2 mb-4">
    <div>
        <h3 class="fw-bold mb-1">Pending Enrollments</h3>
        <p class="text-muted small mb-0">Track students awaiting initial or balance payments and submit bank deposit receipts.</p>
    </div>
    <div class="d-flex gap-2">
        <a href="<?= e_(BASE_URL) ?>/advisor/submit_payment.php" class="btn btn-primary">
            <i class="bi bi-upload me-1"></i> Submit Payment Receipt
        </a>
        <a href="<?= e_(BASE_URL) ?>/advisor/register_student.php" class="btn btn-outline-secondary">
            <i class="bi bi-person-plus me-1"></i> Register Student
        </a>
    </div>
</div>

<div class="card shadow-sm border-0">
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th class="ps-3">Enrollment</th>
                        <th>Student</th>
                        <th>Course &amp; Plan</th>
                        <th class="text-end">Total Fee</th>
                        <th class="text-end">Paid</th>
                        <th class="text-end">Balance</th>
                        <th>Enrollment Status</th>
                        <th>Payment Status</th>
                        <th class="text-end pe-3">Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($pendingEnrollments)): ?>
                        <tr>
                            <td colspan="9" class="text-center text-muted py-4">
                                No pending or partially paid enrollments found. All your registered enrollments are settled!
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($pendingEnrollments as $row): ?>
                            <?php
                            $balance = max(0.0, (float)$row['balance_amount']);
                            $hasSubmitted = ((int)$row['pending_review_count']) > 0;
                            ?>
                            <tr>
                                <td class="ps-3">
                                    <span class="fw-semibold font-monospace">#<?= (int)$row['enrollment_id'] ?></span>
                                    <div class="small text-muted"><?= e_(date('Y-m-d', strtotime($row['enrolled_at']))) ?></div>
                                </td>
                                <td>
                                    <div class="fw-semibold"><?= e_($row['student_name']) ?></div>
                                    <div class="small text-muted"><?= e_($row['student_phone'] ?: $row['student_email']) ?></div>
                                </td>
                                <td>
                                    <div class="fw-medium"><?= e_($row['course_title']) ?></div>
                                    <div class="small text-muted">
                                        <?= e_(ucfirst($row['delivery_mode'])) ?> &bull;
                                        <span class="text-uppercase fw-semibold"><?= e_($row['payment_plan']) ?> Plan</span>
                                    </div>
                                </td>
                                <td class="text-end"><?= e_(format_lkr($row['total_fee'])) ?></td>
                                <td class="text-end text-success"><?= e_(format_lkr($row['paid_amount'])) ?></td>
                                <td class="text-end fw-bold text-danger"><?= e_(format_lkr($balance)) ?></td>
                                <td>
                                    <?php if ($row['enrollment_status'] === 'partially_paid'): ?>
                                        <span class="badge bg-info text-dark">Partially Paid</span>
                                    <?php else: ?>
                                        <span class="badge bg-warning text-dark">Pending</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if ($hasSubmitted): ?>
                                        <span class="badge bg-primary">
                                            <i class="bi bi-hourglass-split me-1"></i>Submitted (Under Review)
                                        </span>
                                    <?php elseif ($row['latest_payment_status'] === 'rejected'): ?>
                                        <span class="badge bg-danger">Last Slip Rejected</span>
                                    <?php elseif ($row['latest_payment_status'] === 'approved'): ?>
                                        <span class="badge bg-success">Installment Approved</span>
                                    <?php else: ?>
                                        <span class="badge bg-secondary">No Payment Yet</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-end pe-3">
                                    <?php if ($hasSubmitted): ?>
                                        <button type="button" class="btn btn-sm btn-outline-secondary" disabled title="A payment is already awaiting staff approval">
                                            Awaiting Review
                                        </button>
                                    <?php elseif ($balance > 0): ?>
                                        <a href="<?= e_(BASE_URL) ?>/advisor/submit_payment.php?enrollment_id=<?= (int)$row['enrollment_id'] ?>"
                                           class="btn btn-sm btn-primary">
                                            <i class="bi bi-cash-coin me-1"></i> Pay Now
                                        </a>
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