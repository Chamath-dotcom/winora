<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/tree_renderer.php';

// Enforce advisor access — strictly scoped to logged-in advisor's own subtree
$advisor = require_advisor();
$pdo = db();
$advisorId = (int)$advisor['id'];

$treeData = build_subtree_for_user($pdo, $advisorId);
$rootNode = $treeData['root'] ?? null;
$downlineCount = $treeData['total_nodes'] ?? 0;

$pageTitle  = 'My Downline Network Tree';
$layoutRole = 'advisor';
require_once dirname(__DIR__) . '/includes/layout/header.php';
?>

<div class="d-flex flex-column flex-sm-row justify-content-between align-items-sm-center gap-2 mb-4">
    <div>
        <h3 class="fw-bold mb-1">My Downline Tree</h3>
        <p class="text-muted small mb-0">
            Visualizing your network subtree (<strong><?= (int)$downlineCount ?></strong> total members under you).
        </p>
    </div>
    <div class="d-flex gap-2">
        <button type="button" class="btn btn-sm btn-outline-secondary" id="expandAllTree">Expand All</button>
        <button type="button" class="btn btn-sm btn-outline-secondary" id="collapseAllTree">Collapse All</button>
        <a href="<?= e_(BASE_URL) ?>/advisor/recommend.php" class="btn btn-sm btn-primary">
            <i class="bi bi-award me-1"></i> Recommend Student
        </a>
    </div>
</div>

<?php if (!$rootNode): ?>
    <div class="alert alert-warning">Unable to load your downline hierarchy.</div>
<?php else: ?>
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