<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/mailer.php';

// Only logged-in advisors (is_advisor = 1) may access
$advisor = require_advisor();
$pdo = db();
$advisorId = (int)$advisor['id'];

// Fetch this advisor's direct students who are NOT advisors yet and have at least one 'paid' enrollment
$eligibleSql = "SELECT u.id, u.full_name, u.email, u.phone,
                       (SELECT COUNT(*) FROM promotion_requests pr
                        WHERE pr.student_id = u.id AND pr.status = 'pending') AS pending_req
                FROM users u
                WHERE u.sponsor_id = :aid
                  AND u.role = 'member'
                  AND u.is_advisor = 0
                  AND u.status = 'active'
                  AND EXISTS (SELECT 1 FROM enrollments e WHERE e.user_id = u.id AND e.status = 'paid')
                ORDER BY u.full_name ASC";
$elStmt = $pdo->prepare($eligibleSql);
$elStmt->execute([':aid' => $advisorId]);
$eligibleStudents = $elStmt->fetchAll();

$eligibleMap = [];
foreach ($eligibleStudents as $s) {
    $eligibleMap[(int)$s['id']] = $s;
}

$errors = [];
$selectedStudentId = 0;
$notesInput = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();

    $selectedStudentId = (int)($_POST['student_id'] ?? 0);
    $notesInput        = trim((string)($_POST['notes'] ?? ''));

    if (!isset($eligibleMap[$selectedStudentId])) {
        $errors[] = 'Please select an eligible paid student from your direct team.';
    } elseif ((int)$eligibleMap[$selectedStudentId]['pending_req'] > 0) {
        $errors[] = 'A promotion request for this student is already pending admin review.';
    }

    if ($notesInput === '' || mb_strlen($notesInput) < 10) {
        $errors[] = 'Please provide a brief recommendation note (minimum 10 characters).';
    }

    if (empty($errors)) {
        $studentInfo = $eligibleMap[$selectedStudentId];

        $ins = $pdo->prepare(
            "INSERT INTO promotion_requests (
                student_id, advisor_id, notes, status, created_at
             ) VALUES (
                :student_id, :advisor_id, :notes, 'pending', NOW()
             )"
        );
        $ins->execute([
            ':student_id' => $selectedStudentId,
            ':advisor_id' => $advisorId,
            ':notes'      => $notesInput,
        ]);

        $reqId = (int)$pdo->lastInsertId();

        // Notify admins/staff with 'advisors.promote'
        $staffSql = "SELECT DISTINCT u.email, u.full_name
                     FROM users u
                     LEFT JOIN user_permissions up ON up.user_id = u.id
                     WHERE u.status = 'active'
                       AND (u.role = 'super_admin' OR (u.role = 'staff' AND up.permission_code = 'advisors.promote'))";
        $approvers = $pdo->query($staffSql)->fetchAll();

        $reviewLink = BASE_URL . '/admin/promotion_requests.php';
        $subject = APP_NAME . ' - New Advisor Promotion Recommendation (#' . $reqId . ')';
        $body = '<p>Hello Admin Team,</p>'
              . '<p>Advisor <strong>' . e_($advisor['full_name']) . '</strong> has recommended student <strong>' . e_($studentInfo['full_name']) . '</strong> (' . e_($studentInfo['email']) . ') for promotion to Advisor.</p>'
              . '<p><strong>Advisor Notes:</strong><br>' . nl2br(e_($notesInput)) . '</p>'
              . '<p><a href="' . e_($reviewLink) . '">Review Promotion Requests</a></p>';

        foreach ($approvers as $appUser) {
            if (!empty($appUser['email'])) {
                queue_email($appUser['email'], (string)$appUser['full_name'], $subject, $body);
            }
        }

        audit_log('promotion_requested', 'promotion_requests', $reqId, [
            'advisor_id' => $advisorId,
            'student_id' => $selectedStudentId,
        ]);

        set_flash('success', 'Promotion recommendation submitted for ' . $studentInfo['full_name'] . '.');
        redirect('/advisor/recommend.php');
    }
}

// Fetch history of promotion requests submitted by this advisor
$histStmt = $pdo->prepare(
    "SELECT pr.id, pr.notes, pr.status, pr.reject_reason, pr.created_at, pr.reviewed_at,
            s.full_name AS student_name, s.email AS student_email
     FROM promotion_requests pr
     INNER JOIN users s ON s.id = pr.student_id
     WHERE pr.advisor_id = :aid
     ORDER BY pr.created_at DESC"
);
$histStmt->execute([':aid' => $advisorId]);
$myRequests = $histStmt->fetchAll();

$pageTitle  = 'Recommend Student for Advisor';
$layoutRole = 'advisor';
require_once dirname(__DIR__) . '/includes/layout/header.php';
?>

<div class="d-flex flex-column flex-sm-row justify-content-between align-items-sm-center gap-2 mb-4">
    <div>
        <h3 class="fw-bold mb-1">Recommend Student for Promotion</h3>
        <p class="text-muted small mb-0">Nominate your fully paid students to become Winora Advisors under your downline.</p>
    </div>
    <a href="<?= e_(BASE_URL) ?>/advisor/downline.php" class="btn btn-outline-secondary">
        <i class="bi bi-diagram-3 me-1"></i> View My Downline Tree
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

<div class="row g-4">
    <!-- Left: Recommendation Form -->
    <div class="col-lg-5">
        <div class="card shadow-sm border-0">
            <div class="card-header bg-white py-3">
                <h5 class="mb-0 fw-bold">Submit Recommendation</h5>
            </div>
            <div class="card-body">
                <?php if (empty($eligibleStudents)): ?>
                    <div class="alert alert-info small mb-0">
                        You currently have no direct students who are eligible (students must have at least one fully paid course enrollment and not yet be an advisor).
                    </div>
                <?php else: ?>
                    <form method="POST" action="" novalidate>
                        <?= csrf_field() ?>

                        <div class="mb-3">
                            <label for="student_id" class="form-label fw-semibold">Select Eligible Student *</label>
                            <select class="form-select" id="student_id" name="student_id" required>
                                <option value="">-- Choose Paid Student --</option>
                                <?php foreach ($eligibleStudents as $st): ?>
                                    <?php $alreadyPending = ((int)$st['pending_req']) > 0; ?>
                                    <option value="<?= (int)$st['id'] ?>"
                                            <?= $selectedStudentId === (int)$st['id'] ? 'selected' : '' ?>
                                            <?= $alreadyPending ? 'disabled' : '' ?>>
                                        <?= e_($st['full_name']) ?> (<?= e_($st['email']) ?>)<?= $alreadyPending ? ' [Pending Review]' : '' ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="mb-4">
                            <label for="notes" class="form-label fw-semibold">Why do you recommend this student? *</label>
                            <textarea class="form-control" id="notes" name="notes" rows="4"
                                      placeholder="Share their communication skills, dedication, or network potential..."
                                      required><?= e_($notesInput) ?></textarea>
                        </div>

                        <button type="submit" class="btn btn-primary w-100">
                            <i class="bi bi-send me-1"></i> Submit Recommendation
                        </button>
                    </form>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Right: Recommendation History -->
    <div class="col-lg-7">
        <div class="card shadow-sm border-0">
            <div class="card-header bg-white py-3">
                <h5 class="mb-0 fw-bold">My Submitted Recommendations</h5>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th class="ps-3">Student</th>
                                <th>Notes</th>
                                <th>Submitted</th>
                                <th class="pe-3">Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($myRequests)): ?>
                                <tr>
                                    <td colspan="4" class="text-center text-muted py-4">You have not submitted any promotion recommendations yet.</td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($myRequests as $req): ?>
                                    <tr>
                                        <td class="ps-3">
                                            <div class="fw-semibold"><?= e_($req['student_name']) ?></div>
                                            <div class="small text-muted"><?= e_($req['student_email']) ?></div>
                                        </td>
                                        <td class="small" style="max-width: 240px;"><?= e_($req['notes']) ?></td>
                                        <td class="small text-muted"><?= e_(date('Y-m-d', strtotime($req['created_at']))) ?></td>
                                        <td class="pe-3">
                                            <?php if ($req['status'] === 'approved'): ?>
                                                <span class="badge bg-success">Approved &amp; Promoted</span>
                                            <?php elseif ($req['status'] === 'rejected'): ?>
                                                <span class="badge bg-danger">Rejected</span>
                                                <?php if (!empty($req['reject_reason'])): ?>
                                                    <div class="small text-danger mt-1"><?= e_($req['reject_reason']) ?></div>
                                                <?php endif; ?>
                                            <?php else: ?>
                                                <span class="badge bg-warning text-dark">Pending Review</span>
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
    </div>
</div>

<?php require_once dirname(__DIR__) . '/includes/layout/footer.php'; ?>