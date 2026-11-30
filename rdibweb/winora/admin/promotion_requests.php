<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/mailer.php';

// Enforce super_admin or staff with 'advisors.promote' permission
$currentUser = require_permission('advisors.promote');
$pdo = db();

// Handle Approve or Reject action
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['request_id'], $_POST['action'])) {
    require_csrf();

    $requestId = (int)$_POST['request_id'];
    $action    = (string)$_POST['action'];

    if (!in_array($action, ['approve', 'reject'], true)) {
        set_flash('danger', 'Invalid action.');
        redirect('/admin/promotion_requests.php');
    }

    try {
        $pdo->beginTransaction();

        $reqStmt = $pdo->prepare(
            "SELECT pr.*,
                    s.full_name AS student_name, s.email AS student_email,
                    s.is_advisor AS student_is_advisor, s.role AS student_role, s.status AS student_status,
                    s.sponsor_id, s.path,
                    a.full_name AS advisor_name, a.email AS advisor_email
             FROM promotion_requests pr
             INNER JOIN users s ON s.id = pr.student_id
             INNER JOIN users a ON a.id = pr.advisor_id
             WHERE pr.id = :rid
             FOR UPDATE"
        );
        $reqStmt->execute([':rid' => $requestId]);
        $req = $reqStmt->fetch();

        if (!$req) {
            throw new RuntimeException('Promotion request not found.');
        }
        if ($req['status'] !== 'pending') {
            throw new RuntimeException('This promotion request has already been processed.');
        }

        if ($action === 'approve') {
            if ($req['student_role'] !== 'member' || (int)$req['student_is_advisor'] !== 0) {
                throw new RuntimeException('Student is already an advisor.');
            }
            if ($req['student_status'] !== 'active') {
                throw new RuntimeException('Student account is not active.');
            }

            // Confirm at least one paid enrollment
            $paidCheck = $pdo->prepare("SELECT COUNT(*) FROM enrollments WHERE user_id = :uid AND status = 'paid'");
            $paidCheck->execute([':uid' => (int)$req['student_id']]);
            if ((int)$paidCheck->fetchColumn() < 1) {
                throw new RuntimeException('Student must have at least one fully paid enrollment before promotion.');
            }

            // Promote user (ONLY is_advisor, promoted_by, promoted_at; sponsor_id and path untouched)
            $updUser = $pdo->prepare(
                "UPDATE users
                 SET is_advisor = 1,
                     promoted_by = :admin_id,
                     promoted_at = NOW()
                 WHERE id = :uid AND is_advisor = 0"
            );
            $updUser->execute([
                ':admin_id' => (int)$currentUser['id'],
                ':uid'      => (int)$req['student_id'],
            ]);

            // Mark request approved
            $updReq = $pdo->prepare(
                "UPDATE promotion_requests
                 SET status = 'approved',
                     reviewed_by = :admin_id,
                     reviewed_at = NOW()
                 WHERE id = :rid"
            );
            $updReq->execute([
                ':admin_id' => (int)$currentUser['id'],
                ':rid'      => $requestId,
            ]);

            // Send Congratulations email to newly promoted Advisor
            $portalUrl = BASE_URL . '/advisor/dashboard.php';
            $studSubject = 'Congratulations! You are now a ' . APP_NAME . ' Advisor';
            $studBody = '<p>Dear ' . e_($req['student_name']) . ',</p>'
                      . '<p><strong>Congratulations!</strong> Based on the recommendation of your sponsor <strong>' . e_($req['advisor_name']) . '</strong>, your account has been promoted to an official <strong>' . e_(APP_NAME) . ' Advisor</strong>.</p>'
                      . '<p>Access your Advisor Dashboard here: <a href="' . e_($portalUrl) . '">' . e_($portalUrl) . '</a></p>'
                      . '<p>Best regards,<br>' . e_(APP_NAME) . ' Team</p>';
            queue_email($req['student_email'], $req['student_name'], $studSubject, $studBody);

            // Notify recommending advisor
            $advSubject = APP_NAME . ' - Your Advisor Recommendation Was Approved';
            $advBody = '<p>Hello ' . e_($req['advisor_name']) . ',</p>'
                     . '<p>Your recommendation to promote <strong>' . e_($req['student_name']) . '</strong> to Advisor has been <strong>approved</strong>.</p>'
                     . '<p>Regards,<br>' . e_(APP_NAME) . ' Team</p>';
            queue_email($req['advisor_email'], $req['advisor_name'], $advSubject, $advBody);

            audit_log('promotion_request_approved', 'promotion_requests', $requestId, [
                'student_id'  => (int)$req['student_id'],
                'advisor_id'  => (int)$req['advisor_id'],
                'reviewed_by' => (int)$currentUser['id'],
            ]);

            $pdo->commit();
            set_flash('success', "{$req['student_name']} has been promoted to Advisor.");
        } else {
            // Reject request
            $reason = trim((string)($_POST['reject_reason'] ?? ''));
            if ($reason === '') {
                throw new RuntimeException('Please provide a rejection reason.');
            }

            $updReq = $pdo->prepare(
                "UPDATE promotion_requests
                 SET status = 'rejected',
                     reject_reason = :reason,
                     reviewed_by = :admin_id,
                     reviewed_at = NOW()
                 WHERE id = :rid"
            );
            $updReq->execute([
                ':reason'   => $reason,
                ':admin_id' => (int)$currentUser['id'],
                ':rid'      => $requestId,
            ]);

            $advSubject = APP_NAME . ' - Update on Advisor Promotion Recommendation';
            $advBody = '<p>Hello ' . e_($req['advisor_name']) . ',</p>'
                     . '<p>Your recommendation to promote <strong>' . e_($req['student_name']) . '</strong> to Advisor was not approved at this time.</p>'
                     . '<p><strong>Reason:</strong> ' . e_($reason) . '</p>'
                     . '<p>Regards,<br>' . e_(APP_NAME) . ' Team</p>';
            queue_email($req['advisor_email'], $req['advisor_name'], $advSubject, $advBody);

            audit_log('promotion_request_rejected', 'promotion_requests', $requestId, [
                'student_id'    => (int)$req['student_id'],
                'advisor_id'    => (int)$req['advisor_id'],
                'reviewed_by'   => (int)$currentUser['id'],
                'reject_reason' => $reason,
            ]);

            $pdo->commit();
            set_flash('info', 'Promotion request rejected and the recommending advisor has been notified.');
        }
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        set_flash('danger', $e->getMessage());
    }

    redirect('/admin/promotion_requests.php');
}

// Fetch pending promotion requests
$sql = "SELECT pr.*,
               s.full_name AS student_name, s.email AS student_email, s.phone AS student_phone,
               a.full_name AS advisor_name, a.email AS advisor_email,
               (SELECT COUNT(*) FROM enrollments e WHERE e.user_id = s.id AND e.status = 'paid') AS paid_courses
        FROM promotion_requests pr
        INNER JOIN users s ON s.id = pr.student_id
        INNER JOIN users a ON a.id = pr.advisor_id
        WHERE pr.status = 'pending'
        ORDER BY pr.created_at ASC";
$pendingRequests = $pdo->query($sql)->fetchAll();

$pageTitle  = 'Advisor Promotion Requests';
$layoutRole = 'admin';
require_once dirname(__DIR__) . '/includes/layout/header.php';
?>

<div class="d-flex flex-column flex-sm-row justify-content-between align-items-sm-center gap-2 mb-4">
    <div>
        <h3 class="fw-bold mb-1">Promotion Recommendations</h3>
        <p class="text-muted small mb-0">Review student promotion nominations submitted by active advisors.</p>
    </div>
    <a href="<?= e_(BASE_URL) ?>/admin/promote.php" class="btn btn-outline-secondary">
        <i class="bi bi-arrow-left me-1"></i> Eligible Students List
    </a>
</div>

<div class="card shadow-sm border-0">
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th class="ps-3">Student Candidate</th>
                        <th>Recommended By</th>
                        <th>Advisor Notes</th>
                        <th>Paid Courses</th>
                        <th>Submitted</th>
                        <th class="text-end pe-3">Decision</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($pendingRequests)): ?>
                        <tr>
                            <td colspan="6" class="text-center text-muted py-5">
                                No pending promotion recommendations at the moment.
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($pendingRequests as $req): ?>
                            <tr>
                                <td class="ps-3">
                                    <div class="fw-semibold"><?= e_($req['student_name']) ?></div>
                                    <div class="small text-muted"><?= e_($req['student_email']) ?></div>
                                </td>
                                <td>
                                    <div class="fw-medium"><?= e_($req['advisor_name']) ?></div>
                                    <div class="small text-muted"><?= e_($req['advisor_email']) ?></div>
                                </td>
                                <td class="small" style="max-width: 280px;"><?= nl2br(e_($req['notes'])) ?></td>
                                <td>
                                    <span class="badge bg-success"><?= (int)$req['paid_courses'] ?> Paid</span>
                                </td>
                                <td class="small text-muted"><?= e_(date('Y-m-d', strtotime($req['created_at']))) ?></td>
                                <td class="text-end pe-3">
                                    <div class="d-inline-flex gap-1">
                                        <form method="POST" action=""
                                              onsubmit="return confirm('Approve promotion for <?= e_($req['student_name']) ?>?');">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="request_id" value="<?= (int)$req['id'] ?>">
                                            <input type="hidden" name="action" value="approve">
                                            <button type="submit" class="btn btn-sm btn-success">
                                                <i class="bi bi-check-lg me-1"></i> Approve
                                            </button>
                                        </form>
                                        <button type="button"
                                                class="btn btn-sm btn-outline-danger reject-req-btn"
                                                data-id="<?= (int)$req['id'] ?>"
                                                data-student="<?= e_($req['student_name']) ?>">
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

<!-- Reject Request Modal -->
<div class="modal fade" id="rejectReqModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form method="POST" action="" class="modal-content">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="reject">
            <input type="hidden" name="request_id" id="rejectReqId" value="">

            <div class="modal-header bg-danger text-white">
                <h5 class="modal-title fw-bold">Reject Promotion Request</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <p class="small text-muted">Rejecting promotion recommendation for <strong id="rejectReqStudent"></strong>.</p>
                <div class="mb-2">
                    <label for="reject_reason" class="form-label fw-semibold">Reason *</label>
                    <textarea class="form-control" id="reject_reason" name="reject_reason" rows="3" required></textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-danger">Confirm Reject</button>
            </div>
        </form>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const modalEl = document.getElementById('rejectReqModal');
    const modal   = new bootstrap.Modal(modalEl);
    document.querySelectorAll('.reject-req-btn').forEach(btn => {
        btn.addEventListener('click', function () {
            document.getElementById('rejectReqId').value = this.getAttribute('data-id');
            document.getElementById('rejectReqStudent').textContent = this.getAttribute('data-student');
            document.getElementById('reject_reason').value = '';
            modal.show();
        });
    });
});
</script>

<?php require_once dirname(__DIR__) . '/includes/layout/footer.php'; ?>