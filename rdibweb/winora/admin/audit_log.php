<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/auth.php';

// Strictly restricted to super_admin only
$currentUser = require_role('super_admin');
$pdo = db();

// Search & Filter inputs
$searchQuery  = trim((string)($_GET['q'] ?? ''));
$entityFilter = trim((string)($_GET['entity'] ?? ''));
$dateFrom     = trim((string)($_GET['date_from'] ?? ''));
$dateTo       = trim((string)($_GET['date_to'] ?? ''));
$page         = max(1, (int)($_GET['page'] ?? 1));
$perPage      = 30;
$offset       = ($page - 1) * $perPage;

$where  = ['1=1'];
$params = [];

if ($searchQuery !== '') {
    $where[] = '(al.action LIKE :q OR al.entity LIKE :q OR al.entity_id LIKE :q OR al.details LIKE :q OR al.ip_address LIKE :q OR u.full_name LIKE :q OR u.email LIKE :q)';
    $params[':q'] = '%' . $searchQuery . '%';
}
if ($entityFilter !== '') {
    $where[] = 'al.entity = :entity';
    $params[':entity'] = $entityFilter;
}
if ($dateFrom !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateFrom)) {
    $where[] = 'DATE(al.created_at) >= :date_from';
    $params[':date_from'] = $dateFrom;
}
if ($dateTo !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateTo)) {
    $where[] = 'DATE(al.created_at) <= :date_to';
    $params[':date_to'] = $dateTo;
}

$whereSql = implode(' AND ', $where);

// Total count for pagination
$countStmt = $pdo->prepare(
    "SELECT COUNT(*)
     FROM audit_logs al
     LEFT JOIN users u ON u.id = al.user_id
     WHERE {$whereSql}"
);
$countStmt->execute($params);
$totalRows  = (int)$countStmt->fetchColumn();
$totalPages = max(1, (int)ceil($totalRows / $perPage));

// Fetch paginated logs
$sql = "SELECT al.*,
               u.full_name AS actor_name,
               u.email AS actor_email,
               u.role AS actor_role
        FROM audit_logs al
        LEFT JOIN users u ON u.id = al.user_id
        WHERE {$whereSql}
        ORDER BY al.created_at DESC, al.id DESC
        LIMIT :limit OFFSET :offset";

$stmt = $pdo->prepare($sql);
foreach ($params as $k => $v) {
    $stmt->bindValue($k, $v, PDO::PARAM_STR);
}
$stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
$stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
$stmt->execute();
$logs = $stmt->fetchAll();

// Distinct entity list for filter dropdown
$entities = $pdo->query('SELECT DISTINCT entity FROM audit_logs ORDER BY entity ASC')->fetchAll(PDO::FETCH_COLUMN);

$pageTitle  = 'System Audit Log';
$layoutRole = 'admin';
require_once dirname(__DIR__) . '/includes/layout/header.php';
?>

<div class="d-flex flex-column flex-sm-row justify-content-between align-items-sm-center gap-2 mb-4">
    <div>
        <h3 class="fw-bold mb-1">System Audit Log</h3>
        <p class="text-muted small mb-0">Immutable trail of administrative, financial, and authentication events (<?= number_format($totalRows) ?> entries).</p>
    </div>
    <span class="badge bg-dark px-3 py-2">Super Admin Only</span>
</div>

<!-- Search & Filter Form -->
<div class="card shadow-sm border-0 mb-4">
    <div class="card-body">
        <form method="GET" action="" class="row g-3 align-items-end">
            <div class="col-md-4">
                <label for="q" class="form-label small fw-semibold">Search Keyword</label>
                <input type="text" class="form-control form-control-sm" id="q" name="q"
                       placeholder="Action, actor name/email, IP, JSON details..."
                       value="<?= e_($searchQuery) ?>">
            </div>
            <div class="col-md-3">
                <label for="entity" class="form-label small fw-semibold">Entity</label>
                <select class="form-select form-select-sm" id="entity" name="entity">
                    <option value="">All Entities</option>
                    <?php foreach ($entities as $ent): ?>
                        <option value="<?= e_($ent) ?>" <?= $entityFilter === $ent ? 'selected' : '' ?>>
                            <?= e_($ent) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <label for="date_from" class="form-label small fw-semibold">From</label>
                <input type="date" class="form-control form-control-sm" id="date_from" name="date_from" value="<?= e_($dateFrom) ?>">
            </div>
            <div class="col-md-2">
                <label for="date_to" class="form-label small fw-semibold">To</label>
                <input type="date" class="form-control form-control-sm" id="date_to" name="date_to" value="<?= e_($dateTo) ?>">
            </div>
            <div class="col-md-1 d-flex gap-1">
                <button type="submit" class="btn btn-sm btn-primary w-100">Search</button>
                <a href="<?= e_(BASE_URL) ?>/admin/audit_log.php" class="btn btn-sm btn-outline-secondary" title="Reset">
                    <i class="bi bi-x-lg"></i>
                </a>
            </div>
        </form>
    </div>
</div>

<!-- Audit Logs Table -->
<div class="card shadow-sm border-0">
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th class="ps-3">Timestamp</th>
                        <th>Actor</th>
                        <th>Action</th>
                        <th>Entity</th>
                        <th>IP Address</th>
                        <th class="pe-3">Details</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($logs)): ?>
                        <tr>
                            <td colspan="6" class="text-center text-muted py-4">No audit log entries match your search criteria.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($logs as $log): ?>
                            <tr>
                                <td class="ps-3 small text-nowrap font-monospace"><?= e_($log['created_at']) ?></td>
                                <td>
                                    <?php if (!empty($log['actor_name'])): ?>
                                        <div class="fw-semibold small"><?= e_($log['actor_name']) ?></div>
                                        <div class="text-muted" style="font-size: 0.75rem;"><?= e_($log['actor_email']) ?></div>
                                    <?php else: ?>
                                        <span class="text-muted small">Guest / System</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <span class="badge bg-primary-subtle text-primary border border-primary-subtle font-monospace">
                                        <?= e_($log['action']) ?>
                                    </span>
                                </td>
                                <td class="small font-monospace">
                                    <?= e_($log['entity']) ?><?= !empty($log['entity_id']) ? ' #' . e_($log['entity_id']) : '' ?>
                                </td>
                                <td class="small font-monospace text-muted"><?= e_($log['ip_address'] ?: '—') ?></td>
                                <td class="pe-3" style="max-width: 360px;">
                                    <?php if (!empty($log['details'])): ?>
                                        <code class="small d-block text-truncate" title="<?= e_($log['details']) ?>">
                                            <?= e_($log['details']) ?>
                                        </code>
                                    <?php else: ?>
                                        <span class="text-muted small">—</span>
                                    <?php endif; ?>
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
            <nav aria-label="Audit log pagination">
                <ul class="pagination pagination-sm mb-0">
                    <?php
                    $queryBase = $_GET;
                    unset($queryBase['page']);
                    $baseQs = http_build_query($queryBase);
                    $prefix = $baseQs !== '' ? ('?' . $baseQs . '&') : '?';
                    ?>
                    <li class="page-item <?= $page <= 1 ? 'disabled' : '' ?>">
                        <a class="page-link" href="<?= e_($prefix . 'page=' . ($page - 1)) ?>">Previous</a>
                    </li>
                    <li class="page-item <?= $page >= $totalPages ? 'disabled' : '' ?>">
                        <a class="page-link" href="<?= e_($prefix . 'page=' . ($page + 1)) ?>">Next</a>
                    </li>
                </ul>
            </nav>
        </div>
    <?php endif; ?>
</div>

<?php require_once dirname(__DIR__) . '/includes/layout/footer.php'; ?>