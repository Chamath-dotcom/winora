<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/tree_renderer.php';

// Enforce super_admin or staff with 'advisors.manage' permission
$currentUser = require_permission('advisors.manage');
$pdo = db();

// Fetch list of advisors so admin can switch between any advisor's tree
$advisorsList = $pdo->query(
    "SELECT id, full_name, email
     FROM users
     WHERE is_advisor = 1 AND role != 'super_admin'
     ORDER BY full_name ASC"
)->fetchAll();

$selectedAdvisorId = isset($_GET['advisor_id']) ? (int)$_GET['advisor_id'] : 0;
if ($selectedAdvisorId <= 0 && !empty($advisorsList)) {
    $selectedAdvisorId = (int)$advisorsList[0]['id'];
}

$treeData = $selectedAdvisorId > 0 ? build_subtree_for_user($pdo, $selectedAdvisorId) : null;
$rootNode = $treeData['root'] ?? null;
$downlineCount = $treeData['total_nodes'] ?? 0;

$pageTitle  = 'Advisor Downline Tree';
$layoutRole = 'admin';
require_once dirname(__DIR__) . '/includes/layout/header.php';
?>

<div class="d-flex flex-column flex-sm-row justify-content-between align-items-sm-center gap-2 mb-4">
    <div>
        <h3 class="fw-bold mb-1">Advisor Downline Tree</h3>
        <p class="text-muted small mb-0">Inspect any advisor's multi-level downline hierarchy, student registrations, and commissions.</p>
    </div>
    <a href="<?= e_(BASE_URL) ?>/admin/advisors.php" class="btn btn-outline-secondary">
        <i class="bi bi-arrow-left me-1"></i> Back to Advisors
    </a>
</div>

<div class="card shadow-sm border-0 mb-4">
    <div class="card-body">
        <form method="GET" action="" class="row g-3 align-items-end">
            <div class="col-md-6">
                <label for="advisor_id" class="form-label small fw-semibold">Select Advisor Root</label>
                <select class="form-select" id="advisor_id" name="advisor_id" onchange="this.form.submit()">
                    <?php if (empty($advisorsList)): ?>
                        <option value="0">No advisors available</option>
                    <?php else: ?>
                        <?php foreach ($advisorsList as $adv): ?>
                            <option value="<?= (int)$adv['id'] ?>" <?= $selectedAdvisorId === (int)$adv['id'] ? 'selected' : '' ?>>
                                <?= e_($adv['full_name']) ?> (<?= e_($adv['email']) ?>)
                            </option>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </select>
            </div>
            <div class="col-md-6 d-flex justify-content-md-end gap-2">
                <button type="button" class="btn btn-outline-secondary" id="expandAllTree">Expand All</button>
                <button type="button" class="btn btn-outline-secondary" id="collapseAllTree">Collapse All</button>
            </div>
        </form>
    </div>
</div>

<?php if (!$rootNode): ?>
    <div class="alert alert-info">Select an advisor above to view their downline tree.</div>
<?php else: ?>
    <div class="mb-3 small text-muted">
        Showing subtree for <strong><?= e_($rootNode['full_name']) ?></strong> &bull; Total Downline Size: <strong><?= (int)$downlineCount ?></strong>
    </div>
    <ul class="list-unstyled">
        <?php render_collapsible_tree($rootNode, 0); ?>
    </ul>
<?php endif; ?>

<script>
document.addEventListener('DOMContentLoaded', function () {
    document.querySelectorAll('.tree-toggle-btn').forEach(btn => {
        const targetSelector = btn.getAttribute('data-bs-target');
        const targetEl = document.querySelector(targetSelector);
        if (!targetEl) return;

        targetEl.addEventListener('shown.bs.collapse', () => {
            btn.innerHTML = '<i class="bi bi-dash-lg"></i>';
        });
        targetEl.addEventListener('hidden.bs.collapse', () => {
            btn.innerHTML = '<i class="bi bi-plus-lg"></i>';
        });
    });

    document.getElementById('expandAllTree')?.addEventListener('click', () => {
        document.querySelectorAll('.collapse').forEach(el => {
            bootstrap.Collapse.getOrCreateInstance(el, { toggle: false }).show();
        });
    });

    document.getElementById('collapseAllTree')?.addEventListener('click', () => {
        document.querySelectorAll('.collapse').forEach(el => {
            bootstrap.Collapse.getOrCreateInstance(el, { toggle: false }).hide();
        });
    });
});
</script>

<?php require_once dirname(__DIR__) . '/includes/layout/footer.php'; ?>