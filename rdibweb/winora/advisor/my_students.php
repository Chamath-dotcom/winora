<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/auth.php';

// Only logged-in advisors (is_advisor = 1) may access
$advisor = require_advisor();
$pdo = db();
$advisorId = (int)$advisor['id'];

// Filter options restricted strictly to paid enrollments (Half or Full payment approved)
$statusFilter = (string)($_GET['status'] ?? 'all');
$allowedFilters = ['all', 'partially_paid', 'paid'];
if (!in_array($statusFilter, $allowedFilters, true)) {
    $statusFilter = 'all';
}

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
               u.`nic` AS student_nic,
               u.`is_advisor` AS student_is_advisor,
               c.`title` AS course_title,
               (SELECT COUNT(*) FROM `payments` p WHERE p.`enrollment_id` = e.`id` AND p.`status` = 'submitted') AS submitted_payments
        FROM `enrollments` e
        INNER JOIN `users` u ON u.`id` = e.`student_id`
        INNER JOIN `courses` c ON c.`id` = e.`course_id`
        WHERE e.`registered_by` = :advisor_id
          AND e.`status` IN ('partially_paid', 'paid')";

$params = [':advisor_id' => $advisorId];

if ($statusFilter !== 'all') {
    $sql .= ' AND e.`status` = :status';
    $params[':status'] = $statusFilter;
}

$sql .= ' ORDER BY e.`created_at` DESC';

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$students = $stmt->fetchAll();

$pageTitle  = 'Registered Students';
$layoutRole = 'advisor';
require_once dirname(__DIR__) . '/includes/layout/header.php';
?>

<div class="d-flex flex-column flex-sm-row justify-content-between align-items-sm-center gap-2 mb-4">
    <div>
        <h3 class="fw-bold mb-1">Registered Students</h3>
        <p class="text-muted small mb-0">Students who have completed an approved Full or Half payment installment.</p>
    </div>
    <div class="d-flex gap-2">
        <a href="<?= e_(BASE_URL) ?>/advisor/pending.php" class="btn btn-outline-warning text-dark">
            <i class="bi bi-hourglass-split me-1"></i> Pending Registrations
        </a>
        <a href="<?= e_(BASE_URL) ?>/advisor/register_student.php" class="btn btn-primary">
            <i class="bi bi-person-plus me-1"></i> Register New Student
        </a>
    </div>
</div>

<!-- Status Filter Pills -->
<div class="mb-3 d-flex flex-wrap gap-2">
    <?php
    $filterLabels = [
        'all'            => 'All Paid Students (Half & Full)',
        'partially_paid' => 'Half Paid (Balance Due)',
        'paid'           => 'Fully Paid',
    ];
    foreach ($filterLabels as $key => $label):
    ?>
        <a href="?status=<?= e_($key) ?>"
           class="btn btn-sm <?= $statusFilter === $key ? 'btn-dark' : 'btn-outline-secondary' ?>">
            <?= e_($label) ?>
        </a>
    <?php endforeach; ?>
</div>

<div class="card shadow-sm border-0">
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th class="ps-3">Student</th>
                        <th>NIC / Contact</th>
                        <th>Course &amp; Delivery</th>
                        <th>Plan</th>
                        <th class="text-end">Total Fee</th>
                        <th class="text-end">Paid</th>
                        <th class="text-end">Balance</th>
                        <th>Payment Status</th>
                        <th class="text-end pe-3">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($students)): ?>
                        <tr>
                            <td colspan="9" class="text-center text-muted py-4">
                                No registered students with approved payments found yet.
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($students as $st): ?>
                            <?php
                            $balance = max(0.0, (float)$st['balance_amount']);
                            $hasSubmitted = ((int)$st['submitted_payments']) > 0;
                            ?>
                            <tr>
                                <td class="ps-3">
                                    <div class="fw-semibold">
                                        <?= e_($st['student_name']) ?>
                                        <?php if ((int)$st['student_is_advisor'] === 1): ?>
                                            <span class="badge bg-primary-subtle text-primary border border-primary-subtle ms-1">Advisor</span>
                                        <?php endif; ?>
                                    </div>
                                    <div class="small text-muted">Enrolled <?= e_(date('Y-m-d', strtotime($st['enrolled_at']))) ?></div>
                                </td>
                                <td class="small">
                                    <div><?= e_($st['student_phone'] ?: '—') ?></div>
                                    <div class="text-muted"><?= e_($st['student_email']) ?></div>
                                    <?php if (!empty($st['student_nic'])): ?>
                                        <div class="text-muted font-monospace"><?= e_($st['student_nic']) ?></div>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <div class="fw-medium"><?= e_($st['course_title']) ?></div>
                                    <span class="badge bg-light text-dark border"><?= e_(ucfirst($st['delivery_mode'])) ?></span>
                                </td>
                                <td class="small text-uppercase fw-semibold"><?= e_($st['payment_plan']) ?></td>
                                <td class="text-end"><?= e_(format_lkr($st['total_fee'])) ?></td>
                                <td class="text-end text-success"><?= e_(format_lkr($st['paid_amount'])) ?></td>
                                <td class="text-end fw-semibold <?= $balance > 0 ? 'text-danger' : 'text-muted' ?>">
                                    <?= e_(format_lkr($balance)) ?>
                                </td>
                                <td>
                                    <?php if ($st['enrollment_status'] === 'paid'): ?>
                                        <span class="badge bg-success"><i class="bi bi-check-circle me-1"></i>Paid in Full</span>
                                    <?php else: ?>
                                        <span class="badge bg-info text-dark">Half Paid</span>
                                    <?php endif; ?>

                                    <?php if ($hasSubmitted): ?>
                                        <div class="mt-1">
                                            <span class="badge bg-primary" style="font-size: 0.7rem;">Balance Slip Under Review</span>
                                        </div>
                                    <?php endif; ?>
                                </td>
                                <td class="text-end pe-3">
                                    <?php if ($st['enrollment_status'] === 'partially_paid' && $balance > 0 && !$hasSubmitted): ?>
                                        <a href="<?= e_(BASE_URL) ?>/advisor/submit_payment.php?enrollment_id=<?= (int)$st['enrollment_id'] ?>"
                                           class="btn btn-sm btn-outline-primary">
                                            <i class="bi bi-upload me-1"></i> Pay Balance
                                        </a>
                                    <?php elseif ($hasSubmitted): ?>
                                        <span class="small text-muted">Awaiting Verification</span>
                                    <?php else: ?>
                                        <span class="small text-success"><i class="bi bi-check2-all"></i> Complete</span>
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