<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/mailer.php';
require_once dirname(__DIR__) . '/includes/srn_helper.php';

// Enforce super_admin or staff with 'advisors.promote' permission
$currentUser = require_permission('advisors.promote');
$pdo = db();

// Handle Promotion POST request
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['promote_user_id'])) {
    require_csrf();
    $targetUserId = (int)$_POST['promote_user_id'];

    try {
        $pdo->beginTransaction();

        // Lock user row and verify eligibility (role=member, is_advisor=0, status=active)
        $uStmt = $pdo->prepare(
            "SELECT u.`id`, u.`srn`, u.`full_name`, u.`email`, u.`role`, u.`is_advisor`, u.`status`, u.`sponsor_id`, u.`path`
             FROM `users` u
             WHERE u.`id` = :uid
             FOR UPDATE"
        );
        $uStmt->execute([':uid' => $targetUserId]);
        $student = $uStmt->fetch();

        if (!$student) {
            throw new RuntimeException('Member account not found.');
        }
        if ($student['role'] !== 'member' || (int)$student['is_advisor'] !== 0) {
            throw new RuntimeException('This user is already an advisor or staff member.');
        }
        if ($student['status'] !== 'active') {
            throw new RuntimeException('Suspended accounts cannot be promoted.');
        }

        // Verify at least one enrollment with status 'paid' (uses `student_id`)
        $enrCheck = $pdo->prepare(
            "SELECT COUNT(*) FROM `enrollments` WHERE `student_id` = :uid AND `status` = 'paid'"
        );
        $enrCheck->execute([':uid' => $targetUserId]);
        if ((int)$enrCheck->fetchColumn() < 1) {
            throw new RuntimeException('Member must have at least one fully paid enrollment before promotion.');
        }

        $oldSrn = (string)($student['srn'] ?? '');

        // 1. Promote user: update is_advisor, promoted_by, promoted_at
        $upd = $pdo->prepare(
            "UPDATE `users`
             SET `is_advisor` = 1,
                 `promoted_by` = :admin_id,
                 `promoted_at` = NOW()
             WHERE `id` = :uid AND `is_advisor` = 0"
        );
        $upd->execute([
            ':admin_id' => (int)$currentUser['id'],
            ':uid'      => $targetUserId,
        ]);

        // 2. Convert all SRN- numbers belonging to this student into ARN- numbers
        $newArn = convert_student_srn_to_arn($pdo, $targetUserId);

        // 3. Close any open promotion_requests for this student as approved (`decided_by`, `decided_at`)
        $reqUpd = $pdo->prepare(
            "UPDATE `promotion_requests`
             SET `status` = 'approved',
                 `decided_by` = :admin_id,
                 `decided_at` = NOW()
             WHERE `student_id` = :uid AND `status` = 'pending'"
        );
        $reqUpd->execute([
            ':admin_id' => (int)$currentUser['id'],
            ':uid'      => $targetUserId,
        ]);

        // 4. Queue Congratulations email using `promoted_to_advisor` template
        $arnText = $newArn ? " (Advisor Registration Number: {$newArn})" : '';
        queue_email(
            (string)$student['email'],
            $targetUserId,
            'promoted_to_advisor',
            'Congratulations! You are now a ' . APP_NAME . ' Advisor' . ($newArn ? " ({$newArn})" : ''),
            [
                'name'        => $student['full_name'],
                'arn'         => $newArn ?? '',
                'advisor_url' => BASE_URL . '/advisor/dashboard.php',
            ]
        );

        // 5. Audit log
        audit_log('member_promoted_to_advisor', 'users', $targetUserId, [
            'promoted_by' => (int)$currentUser['id'],
            'email'       => $student['email'],
            'old_srn'     => $oldSrn,
            'new_arn'     => $newArn,
            'sponsor_id'  => $student['sponsor_id'],
            'path'        => $student['path'],
        ]);

        $pdo->commit();
        set_flash('success', "{$student['full_name']} has been promoted to Advisor{$arnText} and notified by email.");
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        set_flash('danger', $e->getMessage());
    }

    redirect('/admin/promote.php');
}

// Search & Filter parameters
$search     = trim((string)($_GET['q'] ?? ''));
$sponsorId  = isset($_GET['sponsor_id']) ? (int)$_GET['sponsor_id'] : 0;
$courseId   = isset($_GET['course_id']) ? (int)$_GET['course_id'] : 0;

$whereClauses = [
    "u.`role` = 'member'",
    'u.`is_advisor` = 0',
    "u.`status` = 'active'",
    "EXISTS (SELECT 1 FROM `enrollments` e2 WHERE e2.`student_id` = u.`id` AND e2.`status` = 'paid')",
];
$params = [];

if ($search !== '') {
    $whereClauses[] = '(u.`full_name` LIKE :q OR u.`email` LIKE :q OR u.`phone` LIKE :q OR u.`nic` LIKE :q OR u.`srn` LIKE :q)';
    $params[':q'] = '%' . $search . '%';
}
if ($sponsorId > 0) {
    $whereClauses[] = 'u.`sponsor_id` = :sponsor_id';
    $params[':sponsor_id'] = $sponsorId;
}
if ($courseId > 0) {
    $whereClauses[] = "EXISTS (SELECT 1 FROM `enrollments` e3 WHERE e3.`student_id` = u.`id` AND e3.`status` = 'paid' AND e3.`course_id` = :course_id)";
    $params[':course_id'] = $courseId;
}

$whereSql = implode(' AND ', $whereClauses);

$sql = "SELECT u.`id`,
               u.`srn`,
               u.`full_name`,
               u.`email`,
               u.`phone`,
               u.`nic`,
               u.`created_at`,
               sp.`full_name` AS sponsor_name,
               (SELECT COUNT(*) FROM `enrollments` ep WHERE ep.`student_id` = u.`id` AND ep.`status` = 'paid') AS paid_courses_count,
               (SELECT GROUP_CONCAT(c.`title` SEPARATOR ', ')
                FROM `enrollments` ec
                INNER JOIN `courses` c ON c.`id` = ec.`course_id`
                WHERE ec.`student_id` = u.`id` AND ec.`status` = 'paid') AS paid_courses_list,
               (SELECT COUNT(*) FROM `promotion_requests` pr WHERE pr.`student_id` = u.`id` AND pr.`status` = 'pending') AS has_pending_request
        FROM `users` u
        LEFT JOIN `users` sp ON sp.`id` = u.`sponsor_id`
        WHERE {$whereSql}
        ORDER BY has_pending_request DESC, u.`created_at` DESC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$eligibleStudents = $stmt->fetchAll();

// Dropdown options for filters
$advisorsList = $pdo->query("SELECT `id`, `full_name` FROM `users` WHERE `is_advisor` = 1 AND `role` != 'super_admin' ORDER BY `full_name` ASC")->fetchAll();
$coursesList  = $pdo->query('SELECT `id`, `title` FROM `courses` ORDER BY `title` ASC')->fetchAll();

$pageTitle  = 'Promote Eligible Students';
$layoutRole = 'admin';
require_once dirname(__DIR__) . '/includes/layout/header.php';
?>

<div class="d-flex flex-column flex-sm-row justify-content-between align-items-sm-center gap-2 mb-4">
    <div>
        <h3 class="fw-bold mb-1">Promote Students to Advisor</h3>
        <p class="text-muted small mb-0">Members with at least one fully paid course enrollment are eligible for promotion (SRN converts to ARN).</p>
    </div>
    <div class="d-flex gap-2">
        <a href="<?= e_(BASE_URL) ?>/admin/promotion_requests.php" class="btn btn-outline-primary">
            <i class="bi bi-envelope-paper me-1"></i> Advisor Recommendations
        </a>
        <a href="<?= e_(BASE_URL) ?>/admin/advisors.php" class="btn btn-outline-secondary">
            <i class="bi bi-diagram-3 me-1"></i> Active Advisors
        </a>
    </div>
</div>

<!-- Search & Filter Bar -->
<div class="card shadow-sm border-0 mb-4">
    <div class="card-body">
        <form method="GET" action="" class="row g-3 align-items-end">
            <div class="col-md-4">
                <label for="q" class="form-label small fw-semibold">Search Student</label>
                <input type="text" class="form-control" id="q" name="q"
                       placeholder="Name, SRN, email, phone, or NIC..."
                       value="<?= e_($search) ?>">
            </div>
            <div class="col-md-3">
                <label for="sponsor_id" class="form-label small fw-semibold">Sponsoring Advisor</label>
                <select class="form-select" id="sponsor_id" name="sponsor_id">
                    <option value="0">All Sponsors</option>
                    <?php foreach ($advisorsList as $adv): ?>
                        <option value="<?= (int)$adv['id'] ?>" <?= $sponsorId === (int)$adv['id'] ? 'selected' : '' ?>>
                            <?= e_($adv['full_name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3">
                <label for="course_id" class="form-label small fw-semibold">Paid Course</label>
                <select class="form-select" id="course_id" name="course_id">
                    <option value="0">All Courses</option>
                    <?php foreach ($coursesList as $crs): ?>
                        <option value="<?= (int)$crs['id'] ?>" <?= $courseId === (int)$crs['id'] ? 'selected' : '' ?>>
                            <?= e_($crs['title']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2 d-flex gap-2">
                <button type="submit" class="btn btn-primary w-100">Filter</button>
                <a href="<?= e_(BASE_URL) ?>/admin/promote.php" class="btn btn-outline-secondary" title="Reset">
                    <i class="bi bi-arrow-counterclockwise"></i>
                </a>
            </div>
        </form>
    </div>
</div>

<!-- Eligible Students Table -->
<div class="card shadow-sm border-0">
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th class="ps-3">Student &amp; Current SRN</th>
                        <th>Contact / NIC</th>
                        <th>Sponsoring Advisor</th>
                        <th>Completed Paid Courses</th>
                        <th>Status</th>
                        <th class="text-end pe-3">Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($eligibleStudents)): ?>
                        <tr>
                            <td colspan="6" class="text-center text-muted py-4">
                                No eligible students match your current filter criteria.
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($eligibleStudents as $st): ?>
                            <tr>
                                <td class="ps-3">
                                    <div class="fw-semibold">
                                        <?= e_($st['full_name']) ?>
                                        <?php if (!empty($st['srn'])): ?>
                                            <span class="badge bg-dark font-monospace ms-1"><?= e_($st['srn']) ?></span>
                                        <?php endif; ?>
                                    </div>
                                    <div class="small text-muted">Joined <?= e_(date('Y-m-d', strtotime($st['created_at']))) ?></div>
                                </td>
                                <td class="small">
                                    <div><?= e_($st['email']) ?></div>
                                    <div class="text-muted"><?= e_($st['phone'] ?: '—') ?> <?= !empty($st['nic']) ? '• ' . e_($st['nic']) : '' ?></div>
                                </td>
                                <td class="small"><?= e_($st['sponsor_name'] ?: 'Direct / Root') ?></td>
                                <td class="small">
                                    <span class="badge bg-success me-1"><?= (int)$st['paid_courses_count'] ?> Paid</span>
                                    <span class="text-muted"><?= e_($st['paid_courses_list']) ?></span>
                                </td>
                                <td>
                                    <?php if ((int)$st['has_pending_request'] > 0): ?>
                                        <span class="badge bg-warning text-dark">
                                            <i class="bi bi-star-fill me-1"></i>Recommended by Advisor
                                        </span>
                                    <?php else: ?>
                                        <span class="badge bg-light text-dark border">Eligible</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-end pe-3">
                                    <form method="POST" action="" class="d-inline"
                                          onsubmit="return confirm('Promote <?= e_($st['full_name']) ?> to Advisor? Their SRN will automatically convert to ARN.');">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="promote_user_id" value="<?= (int)$st['id'] ?>">
                                        <button type="submit" class="btn btn-sm btn-success">
                                            <i class="bi bi-award me-1"></i> Promote to Advisor
                                        </button>
                                    </form>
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