<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/auth.php';

// Any authenticated user can access the student dashboard
$student = require_login();
$pdo = db();
$studentId = (int)$student['id'];

// Fetch student's enrollments with course info and advisor details
$enrStmt = $pdo->prepare(
    "SELECT e.id AS enrollment_id,
            e.course_id,
            e.delivery_mode,
            e.payment_plan,
            e.total_fee,
            e.paid_amount,
            (e.total_fee - e.paid_amount) AS balance_amount,
            e.status,
            e.created_at,
            c.title AS course_title,
            c.description AS course_description,
            c.duration_text,
            c.thumbnail,
            adv.full_name AS advisor_name,
            adv.phone AS advisor_phone
     FROM enrollments e
     INNER JOIN courses c ON c.id = e.course_id
     LEFT JOIN users adv ON adv.id = e.registered_by
     WHERE e.user_id = :uid
     ORDER BY e.created_at DESC"
);
$enrStmt->execute([':uid' => $studentId]);
$enrollments = $enrStmt->fetchAll();

// Fetch materials for unlocked courses (status IN ('partially_paid', 'paid')) in a single query
$unlockedCourseIds = [];
foreach ($enrollments as $enr) {
    if (in_array($enr['status'], ['partially_paid', 'paid'], true)) {
        $unlockedCourseIds[] = (int)$enr['course_id'];
    }
}
$unlockedCourseIds = array_values(array_unique($unlockedCourseIds));

$materialsByCourse = [];
if (!empty($unlockedCourseIds)) {
    $placeholders = implode(',', array_fill(0, count($unlockedCourseIds), '?'));
    $matStmt = $pdo->prepare(
        "SELECT id, course_id, title, material_type, content, sort_order
         FROM course_materials
         WHERE course_id IN ({$placeholders})
         ORDER BY sort_order ASC, id ASC"
    );
    $matStmt->execute($unlockedCourseIds);
    foreach ($matStmt->fetchAll() as $mat) {
        $materialsByCourse[(int)$mat['course_id']][] = $mat;
    }
}

// Build actionable notifications for the student (payment statuses, balance reminders, advisor welcome)
$notifications = [];
foreach ($enrollments as $enr) {
    $balance = max(0.0, round((float)$enr['balance_amount'], 2));
    if ($enr['status'] === 'pending') {
        $notifications[] = [
            'type'    => 'warning',
            'icon'    => 'bi-exclamation-circle-fill',
            'message' => 'Your enrollment in "' . $enr['course_title'] . '" is awaiting payment verification. Materials will unlock automatically once approved.',
        ];
    } elseif ($enr['status'] === 'partially_paid' && $balance > 0) {
        $notifications[] = [
            'type'    => 'info',
            'icon'    => 'bi-info-circle-fill',
            'message' => 'You have initial access to "' . $enr['course_title'] . '". Remaining balance due: ' . format_lkr($balance) . '.',
        ];
    } elseif ($enr['status'] === 'paid') {
        $notifications[] = [
            'type'    => 'success',
            'icon'    => 'bi-check-circle-fill',
            'message' => 'You are officially enrolled in "' . $enr['course_title'] . '" with full fee settled.',
        ];
    }
}

// Also fetch recent payment receipts for this student's enrollments to show payment updates
$payHistoryStmt = $pdo->prepare(
    "SELECT p.id, p.amount, p.paid_date, p.bank_reference, p.status, p.reject_reason, c.title AS course_title
     FROM payments p
     INNER JOIN enrollments e ON e.id = p.enrollment_id
     INNER JOIN courses c ON c.id = e.course_id
     WHERE e.user_id = :uid
     ORDER BY p.created_at DESC
     LIMIT 5"
);
$payHistoryStmt->execute([':uid' => $studentId]);
$recentPayments = $payHistoryStmt->fetchAll();

$pageTitle  = 'Student Dashboard';
$layoutRole = 'student';
require_once dirname(__DIR__) . '/includes/layout/header.php';
?>

<div class="d-flex flex-column flex-sm-row justify-content-between align-items-sm-center gap-2 mb-4">
    <div>
        <h3 class="fw-bold mb-1">Welcome, <?= e_($student['full_name']) ?>!</h3>
        <p class="text-muted small mb-0">Track your enrolled courses, fee balance, and study materials.</p>
    </div>
    <a href="<?= e_(BASE_URL) ?>/student/catalog.php" class="btn btn-outline-primary">
        <i class="bi bi-grid me-1"></i> Browse Courses
    </a>
</div>

<!-- Notifications Section -->
<?php if (!empty($notifications)): ?>
    <div class="mb-4">
        <?php foreach ($notifications as $note): ?>
            <div class="alert alert-<?= e_($note['type']) ?> d-flex align-items-center gap-2 py-2 px-3 shadow-sm mb-2">
                <i class="bi <?= e_($note['icon']) ?>"></i>
                <div class="small mb-0"><?= e_($note['message']) ?></div>
            </div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<!-- Enrolled Courses Grid -->
<h5 class="fw-bold mb-3">My Enrolled Courses</h5>

<?php if (empty($enrollments)): ?>
    <div class="card shadow-sm border-0 mb-4">
        <div class="card-body text-center py-5">
            <i class="bi bi-journal-bookmark fs-1 text-muted d-block mb-2"></i>
            <h5 class="fw-semibold">No Courses Enrolled Yet</h5>
            <p class="text-muted small mb-3">Explore our available courses or contact your advisor to get enrolled.</p>
            <a href="<?= e_(BASE_URL) ?>/student/catalog.php" class="btn btn-primary">Explore Course Catalog</a>
        </div>
    </div>
<?php else: ?>
    <div class="row g-4 mb-4">
        <?php foreach ($enrollments as $enr): ?>
            <?php
            $courseId   = (int)$enr['course_id'];
            $totalFee   = (float)$enr['total_fee'];
            $paidAmt    = (float)$enr['paid_amount'];
            $balance    = max(0.0, round($totalFee - $paidAmt, 2));
            $pctPaid    = $totalFee > 0 ? min(100, (int)round(($paidAmt / $totalFee) * 100)) : 0;
            $isUnlocked = in_array($enr['status'], ['partially_paid', 'paid'], true);
            $courseMats = $materialsByCourse[$courseId] ?? [];
            ?>
            <div class="col-lg-6">
                <div class="card shadow-sm border-0 h-100">
                    <div class="card-header bg-white py-3 d-flex justify-content-between align-items-start gap-2">
                        <div>
                            <h5 class="fw-bold mb-1"><?= e_($enr['course_title']) ?></h5>
                            <div class="small text-muted">
                                <span class="badge bg-light text-dark border me-1"><?= e_(ucfirst($enr['delivery_mode'])) ?></span>
                                <?php if (!empty($enr['duration_text'])): ?>
                                    <span><i class="bi bi-clock me-1"></i><?= e_($enr['duration_text']) ?></span>
                                <?php endif; ?>
                            </div>
                        </div>
                        <?php if ($enr['status'] === 'paid'): ?>
                            <span class="badge bg-success">Paid in Full</span>
                        <?php elseif ($enr['status'] === 'partially_paid'): ?>
                            <span class="badge bg-info text-dark">Partially Paid</span>
                        <?php elseif ($enr['status'] === 'cancelled'): ?>
                            <span class="badge bg-secondary">Cancelled</span>
                        <?php else: ?>
                            <span class="badge bg-warning text-dark">Pending Approval</span>
                        <?php endif; ?>
                    </div>

                    <div class="card-body">
                        <!-- Fee Progress -->
                        <div class="p-3 bg-light rounded border mb-3">
                            <div class="d-flex justify-content-between small mb-1">
                                <span>Paid: <strong class="text-success"><?= e_(format_lkr($paidAmt)) ?></strong></span>
                                <span>Balance: <strong class="<?= $balance > 0 ? 'text-danger' : 'text-muted' ?>"><?= e_(format_lkr($balance)) ?></strong></span>
                            </div>
                            <div class="progress mb-1" style="height: 8px;">
                                <div class="progress-bar bg-success" role="progressbar" style="width: <?= $pctPaid ?>%;" aria-valuenow="<?= $pctPaid ?>" aria-valuemin="0" aria-valuemax="100"></div>
                            </div>
                            <div class="d-flex justify-content-between small text-muted">
                                <span>Total Fee: <?= e_(format_lkr($totalFee)) ?></span>
                                <span><?= $pctPaid ?>% Paid</span>
                            </div>
                        </div>

                        <!-- Study Materials Section -->
                        <h6 class="fw-bold small text-uppercase text-muted mb-2">Course Materials</h6>
                        <?php if (!$isUnlocked): ?>
                            <div class="alert alert-secondary small py-2 mb-0">
                                <i class="bi bi-lock-fill me-1"></i>
                                Materials are locked until your initial payment is approved.
                                <?php if (!empty($enr['advisor_name'])): ?>
                                    Contact your advisor <strong><?= e_($enr['advisor_name']) ?></strong><?= !empty($enr['advisor_phone']) ? ' (' . e_($enr['advisor_phone']) . ')' : '' ?> for assistance.
                                <?php endif; ?>
                            </div>
                        <?php elseif (empty($courseMats)): ?>
                            <p class="small text-muted mb-0">No materials uploaded for this course yet.</p>
                        <?php else: ?>
                            <div class="list-group list-group-flush border rounded">
                                <?php foreach ($courseMats as $mat): ?>
                                    <div class="list-group-item d-flex justify-content-between align-items-center py-2 px-3">
                                        <div class="d-flex align-items-center gap-2 text-truncate me-2">
                                            <?php if ($mat['material_type'] === 'pdf'): ?>
                                                <i class="bi bi-file-earmark-pdf-fill text-danger"></i>
                                            <?php elseif ($mat['material_type'] === 'video'): ?>
                                                <i class="bi bi-play-circle-fill text-primary"></i>
                                            <?php elseif ($mat['material_type'] === 'link'): ?>
                                                <i class="bi bi-link-45deg text-info"></i>
                                            <?php else: ?>
                                                <i class="bi bi-journal-text text-secondary"></i>
                                            <?php endif; ?>
                                            <span class="small fw-medium text-truncate"><?= e_($mat['title']) ?></span>
                                        </div>

                                        <?php if ($mat['material_type'] === 'pdf'): ?>
                                            <a href="<?= e_(BASE_URL) ?>/includes/file_serve.php?material_id=<?= (int)$mat['id'] ?>"
                                               target="_blank" class="btn btn-sm btn-outline-danger py-0 px-2">
                                                Open PDF
                                            </a>
                                        <?php elseif ($mat['material_type'] === 'video' || $mat['material_type'] === 'link'): ?>
                                            <a href="<?= e_($mat['content']) ?>"
                                               target="_blank" rel="noopener noreferrer"
                                               class="btn btn-sm btn-outline-primary py-0 px-2">
                                                Open Link
                                            </a>
                                        <?php else: ?>
                                            <button type="button"
                                                    class="btn btn-sm btn-outline-secondary py-0 px-2 view-note-btn"
                                                    data-title="<?= e_($mat['title']) ?>"
                                                    data-content="<?= e_($mat['content']) ?>">
                                                Read Note
                                            </button>
                                        <?php endif; ?>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<!-- Recent Payment History -->
<?php if (!empty($recentPayments)): ?>
    <div class="card shadow-sm border-0">
        <div class="card-header bg-white py-3">
            <h5 class="mb-0 fw-bold">Recent Payment Submissions</h5>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th class="ps-3">Course</th>
                            <th>Reference</th>
                            <th>Paid Date</th>
                            <th class="text-end">Amount</th>
                            <th class="pe-3">Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($recentPayments as $rp): ?>
                            <tr>
                                <td class="ps-3 fw-medium"><?= e_($rp['course_title']) ?></td>
                                <td class="small font-monospace"><?= e_($rp['bank_reference']) ?></td>
                                <td class="small"><?= e_($rp['paid_date']) ?></td>
                                <td class="text-end fw-semibold"><?= e_(format_lkr($rp['amount'])) ?></td>
                                <td class="pe-3">
                                    <?php if ($rp['status'] === 'approved'): ?>
                                        <span class="badge bg-success">Approved</span>
                                    <?php elseif ($rp['status'] === 'rejected'): ?>
                                        <span class="badge bg-danger">Rejected</span>
                                        <?php if (!empty($rp['reject_reason'])): ?>
                                            <div class="small text-danger mt-1"><?= e_($rp['reject_reason']) ?></div>
                                        <?php endif; ?>
                                    <?php else: ?>
                                        <span class="badge bg-warning text-dark">Under Review</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
<?php endif; ?>

<!-- Lesson Note Viewer Modal -->
<div class="modal fade" id="studentNoteModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title fw-bold" id="studentNoteTitle">Lesson Note</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body" id="studentNoteBody" style="white-space: pre-line;"></div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const noteModalEl = document.getElementById('studentNoteModal');
    if (!noteModalEl) return;
    const noteModal = new bootstrap.Modal(noteModalEl);
    const noteTitle = document.getElementById('studentNoteTitle');
    const noteBody  = document.getElementById('studentNoteBody');

    document.querySelectorAll('.view-note-btn').forEach(btn => {
        btn.addEventListener('click', function () {
            noteTitle.textContent = this.getAttribute('data-title');
            noteBody.textContent  = this.getAttribute('data-content');
            noteModal.show();
        });
    });
});
</script>

<?php require_once dirname(__DIR__) . '/includes/layout/footer.php'; ?>