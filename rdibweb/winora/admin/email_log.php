<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/mailer.php';

// Restrict to super_admin or staff with 'settings.manage' / 'audit.view'
$currentUser = require_role(['super_admin', 'staff']);
if ($currentUser['role'] !== 'super_admin' && !has_permission('settings.manage') && !has_permission('audit.view')) {
    http_response_code(403);
    set_flash('danger', 'Access denied.');
    redirect('/admin/dashboard.php');
}

$pdo = db();

// Handle manual retry of a failed email or immediate queue flush via POST
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $action = (string)($_POST['action'] ?? '');

    if ($action === 'retry_email' && isset($_POST['email_id'])) {
        $emailId = (int)$_POST['email_id'];
        $upd = $pdo->prepare(
            "UPDATE email_queue
             SET status = 'pending', attempts = 0, last_error = NULL
             WHERE id = :id AND status = 'failed'"
        );
        $upd->execute([':id' => $emailId]);
        audit_log('email_queue_retry', 'email_queue', $emailId);
        set_flash('success', "Email #{$emailId} has been re-queued for delivery.");
        redirect('/admin/email_log.php');
    } elseif ($action === 'process_now') {
        $stats = send_queued_emails(20);
        audit_log('email_queue_manual_flush', 'email_queue', null, $stats);
        set_flash('info', "Queue run finished: {$stats['sent']} sent, {$stats['failed']} failed/retrying.");
        redirect('/admin/email_log.php');
    }
}

// Filter parameters
$statusFilter   = (string)($_GET['status'] ?? 'all');
$templateFilter = trim((string)($_GET['template'] ?? ''));
$searchQuery    = trim((string)($_GET['q'] ?? ''));
$page           = max(1, (int)($_GET['page'] ?? 1));
$perPage        = 25;
$offset         = ($page - 1) * $perPage;

$where  = ['1=1'];
$params = [];

if (in_array($statusFilter, ['pending', 'sent', 'failed'], true)) {
    $where[] = 'eq.status = :status';
    $params[':status'] = $statusFilter;
}
if ($templateFilter !== '') {
    $where[] = 'eq.template = :template';
    $params[':template'] = $templateFilter;
}
if ($searchQuery !== '') {
    $where[] = '(eq.to_email LIKE :q OR eq.subject LIKE :q OR u.full_name LIKE :q)';
    $params[':q'] = '%' . $searchQuery . '%';
}

$whereSql = implode(' AND ', $where);

// Summary counts by status
$countsStmt = $pdo->query(
    "SELECT
        SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) AS pending_cnt,
        SUM(CASE WHEN status = 'sent' THEN 1 ELSE 0 END) AS sent_cnt,
        SUM(CASE WHEN status = 'failed' THEN 1 ELSE 0 END) AS failed_cnt
     FROM email_queue"
);
$statusCounts = $countsStmt->fetch() ?: ['pending_cnt' => 0, 'sent_cnt' => 0, 'failed_cnt' => 0];

// Total rows for pagination
$totalStmt = $pdo->prepare(
    "SELECT COUNT(*)
     FROM email_queue eq
     LEFT JOIN users u ON u.id = eq.to_user_id
     WHERE {$whereSql}"
);
$totalStmt->execute($params);
$totalRows  = (int)$totalStmt->fetchColumn();
$totalPages = max(1, (int)ceil($totalRows / $perPage));

// Fetch paginated email records
$sql = "SELECT eq.*,
               u.full_name AS recipient_name
        FROM email_queue eq
        LEFT JOIN users u ON u.id = eq.to_user_id
        WHERE {$whereSql}
        ORDER BY eq.id DESC
        LIMIT :limit OFFSET :offset";

$stmt = $pdo->prepare($sql);
foreach ($params as $k => $v) {
    $stmt->bindValue($k, $v, PDO::PARAM_STR);
}
$stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
$stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
$stmt->execute();
$emails = $stmt->fetchAll();

// Distinct templates for filter dropdown
$templatesList = $pdo->query('SELECT DISTINCT template FROM email_queue WHERE template IS NOT NULL AND template != "" ORDER BY template ASC')->fetchAll(PDO::FETCH_COLUMN);

$pageTitle  = 'Email Queue & Delivery Log';
$layoutRole = 'admin';
require_once dirname(__DIR__) . '/includes/layout/header.php';
?>

<div class="d-flex flex-column flex-sm-row justify-content-between align-items-sm-center gap-2 mb-4">
    <div>
        <h3 class="fw-bold mb-1">Email Queue &amp; Log</h3>
        <p class="text-muted small mb-0">
            Sent: <strong class="text-success"><?= (int)$statusCounts['sent_cnt'] ?></strong> &bull;
            Pending: <strong class="text-warning"><?= (int)$statusCounts['pending_cnt'] ?></strong> &bull;
            Failed: <strong class="text-danger"><?= (int)$statusCounts['failed_cnt'] ?></strong>
        </p>
    </div>
    <form method="POST" action="">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="process_now">
        <button type="submit" class="btn btn-primary btn-sm">
            <i class="bi bi-send-check me-1"></i> Process Pending Queue Now
        </button>
    </form>
</div>

<!-- Filters -->
<div class="card shadow-sm border-0 mb-4">
    <div class="card-body">
        <form method="GET" action="" class="row g-3 align-items-end">
            <div class="col-md-4">
                <label for="q" class="form-label small fw-semibold">Search Recipient / Subject</label>
                <input type="text" class="form-control form-control-sm" id="q" name="q"
                       placeholder="Email, name, or subject..."
                       value="<?= e_($searchQuery) ?>">
            </div>
            <div class="col-md-3">
                <label for="template" class="form-label small fw-semibold">Template</label>
                <select class="form-select form-select-sm" id="template" name="template">
                    <option value="">All Templates</option>
                    <?php foreach ($templatesList as $tpl): ?>
                        <option value="<?= e_($tpl) ?>" <?= $templateFilter === $tpl ? 'selected' : '' ?>>
                            <?= e_($tpl) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3">
                <label for="status" class="form-label small fw-semibold">Delivery Status</label>
                <select class="form-select form-select-sm" id="status" name="status">
                    <option value="all" <?= $statusFilter === 'all' ? 'selected' : '' ?>>All Statuses</option>
                    <option value="pending" <?= $statusFilter === 'pending' ? 'selected' : '' ?>>Pending</option>
                    <option value="sent" <?= $statusFilter === 'sent' ? 'selected' : '' ?>>Sent</option>
                    <option value="failed" <?= $statusFilter === 'failed' ? 'selected' : '' ?>>Failed</option>
                </select>
            </div>
            <div class="col-md-2 d-flex gap-1">
                <button type="submit" class="btn btn-sm btn-primary w-100">Filter</button>
                <a href="<?= e_(BASE_URL) ?>/admin/email_log.php" class="btn btn-sm btn-outline-secondary" title="Reset">
                    <i class="bi bi-x-lg"></i>
                </a>
            </div>
        </form>
    </div>
</div>

<!-- Email Log Table -->
<div class="card shadow-sm border-0">
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th class="ps-3">ID</th>
                        <th>Recipient</th>
                        <th>Template</th>
                        <th>Subject</th>
                        <th>Status / Attempts</th>
                        <th>Created / Sent</th>
                        <th class="text-end pe-3">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($emails)): ?>
                        <tr>
                            <td colspan="7" class="text-center text-muted py-4">No email log entries found.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($emails as $mail): ?>
                            <tr>
                                <td class="ps-3 font-monospace small">#<?= (int)$mail['id'] ?></td>
                                <td>
                                    <div class="fw-semibold small"><?= e_($mail['to_email']) ?></div>
                                    <?php if (!empty($mail['recipient_name'])): ?>
                                        <div class="text-muted" style="font-size: 0.75rem;"><?= e_($mail['recipient_name']) ?></div>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <span class="badge bg-light text-dark border font-monospace"><?= e_($mail['template'] ?: 'generic') ?></span>
                                </td>
                                <td class="small" style="max-width: 260px;">
                                    <div class="text-truncate" title="<?= e_($mail['subject']) ?>"><?= e_($mail['subject']) ?></div>
                                    <?php if (!empty($mail['last_error'])): ?>
                                        <div class="text-danger mt-1" style="font-size: 0.72rem;"><?= e_($mail['last_error']) ?></div>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if ($mail['status'] === 'sent'): ?>
                                        <span class="badge bg-success">Sent</span>
                                    <?php elseif ($mail['status'] === 'failed'): ?>
                                        <span class="badge bg-danger">Failed (<?= (int)$mail['attempts'] ?>/3)</span>
                                    <?php else: ?>
                                        <span class="badge bg-warning text-dark">Pending (<?= (int)$mail['attempts'] ?>/3)</span>
                                    <?php endif; ?>
                                </td>
                                <td class="small text-muted">
                                    <div>Q: <?= e_(date('M d, H:i', strtotime($mail['created_at']))) ?></div>
                                    <?php if (!empty($mail['sent_at'])): ?>
                                        <div class="text-success">S: <?= e_(date('M d, H:i', strtotime($mail['sent_at']))) ?></div>
                                    <?php endif; ?>
                                </td>
                                <td class="text-end pe-3">
                                    <div class="d-inline-flex gap-1">
                                        <button type="button"
                                                class="btn btn-sm btn-outline-secondary preview-email-btn"
                                                data-subject="<?= e_($mail['subject']) ?>"
                                                data-html="<?= e_($mail['body_html']) ?>">
                                            <i class="bi bi-eye"></i>
                                        </button>
                                        <?php if ($mail['status'] === 'failed'): ?>
                                            <form method="POST" action="" class="d-inline">
                                                <?= csrf_field() ?>
                                                <input type="hidden" name="action" value="retry_email">
                                                <input type="hidden" name="email_id" value="<?= (int)$mail['id'] ?>">
                                                <button type="submit" class="btn btn-sm btn-outline-primary" title="Retry Sending">
                                                    <i class="bi bi-arrow-repeat"></i> Retry
                                                </button>
                                            </form>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <?php if ($totalPages > 1): ?>
        <div class="card-footer bg-white d-flex justify-content-between align-items-center">
            <span class="small text-muted">Page <?= $page ?> of <?= $totalPages ?></span>
            <ul class="pagination pagination-sm mb-0">
                <?php
                $qBase = $_GET;
                unset($qBase['page']);
                $qs = http_build_query($qBase);
                $prefix = $qs !== '' ? ('?' . $qs . '&') : '?';
                ?>
                <li class="page-item <?= $page <= 1 ? 'disabled' : '' ?>">
                    <a class="page-link" href="<?= e_($prefix . 'page=' . ($page - 1)) ?>">Previous</a>
                </li>
                <li class="page-item <?= $page >= $totalPages ? 'disabled' : '' ?>">
                    <a class="page-link" href="<?= e_($prefix . 'page=' . ($page + 1)) ?>">Next</a>
                </li>
            </ul>
        </div>
    <?php endif; ?>
</div>

<!-- Email HTML Preview Modal -->
<div class="modal fade" id="emailPreviewModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title fw-bold" id="emailPreviewSubject">Email Preview</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-0 bg-light">
                <iframe id="emailPreviewFrame" style="width:100%;height:500px;border:none;" sandbox="allow-same-origin"></iframe>
            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const modalEl = document.getElementById('emailPreviewModal');
    const modal   = new bootstrap.Modal(modalEl);
    const subjEl  = document.getElementById('emailPreviewSubject');
    const frameEl = document.getElementById('emailPreviewFrame');

    document.querySelectorAll('.preview-email-btn').forEach(btn => {
        btn.addEventListener('click', function () {
            subjEl.textContent = this.getAttribute('data-subject');
            frameEl.srcdoc = this.getAttribute('data-html');
            modal.show();
        });
    });
});
</script>

<?php require_once dirname(__DIR__) . '/includes/layout/footer.php'; ?>