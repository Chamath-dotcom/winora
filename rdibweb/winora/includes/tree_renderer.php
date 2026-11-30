<?php
declare(strict_types=1);

/**
 * Fetch root user and all descendants using materialized `users.path`,
 * attach direct student count and total earned commissions per node, and assemble nested tree.
 */
function build_subtree_for_user(PDO $pdo, int $rootUserId): ?array
{
    $rootStmt = $pdo->prepare(
        "SELECT id, full_name, email, phone, role, is_advisor, sponsor_id, path, status, created_at
         FROM users
         WHERE id = :id
         LIMIT 1"
    );
    $rootStmt->execute([':id' => $rootUserId]);
    $rootUser = $rootStmt->fetch();

    if (!$rootUser) {
        return null;
    }

    $rootPath = rtrim((string)$rootUser['path'], '/') . '/';

    // Fetch all nodes in this subtree (including root itself) along with student count and earnings
    $sql = "SELECT u.id,
                   u.full_name,
                   u.email,
                   u.phone,
                   u.role,
                   u.is_advisor,
                   u.sponsor_id,
                   u.path,
                   u.status,
                   u.created_at,
                   (SELECT COUNT(*) FROM enrollments e WHERE e.registered_by = u.id) AS student_count,
                   (SELECT COALESCE(SUM(cm.amount), 0)
                    FROM commissions cm
                    WHERE cm.beneficiary_id = u.id AND cm.status IN ('approved', 'paid')) AS total_earnings
            FROM users u
            WHERE u.id = :root_id OR u.path LIKE :path_prefix
            ORDER BY LENGTH(u.path) ASC, u.id ASC";

    $stmt = $pdo->prepare($sql);
    $stmt->execute([
        ':root_id'     => $rootUserId,
        ':path_prefix' => $rootPath . '%',
    ]);
    $rows = $stmt->fetchAll();

    $nodesById = [];
    foreach ($rows as $row) {
        $id = (int)$row['id'];
        $row['id']             = $id;
        $row['sponsor_id']     = $row['sponsor_id'] !== null ? (int)$row['sponsor_id'] : null;
        $row['is_advisor']     = (int)$row['is_advisor'];
        $row['student_count']  = (int)$row['student_count'];
        $row['total_earnings'] = (float)$row['total_earnings'];
        $row['children']       = [];
        $nodesById[$id]        = $row;
    }

    // Link children to their sponsor within the fetched subtree
    foreach ($nodesById as $id => &$node) {
        if ($id === $rootUserId) {
            continue;
        }
        $parentId = $node['sponsor_id'];
        if ($parentId !== null && isset($nodesById[$parentId])) {
            $nodesById[$parentId]['children'][] = &$node;
        }
    }
    unset($node);

    return [
        'root'        => $nodesById[$rootUserId] ?? null,
        'total_nodes' => count($nodesById) - 1,
    ];
}

/**
 * Recursively render collapsible Bootstrap tree nodes
 */
function render_collapsible_tree(array $node, int $level = 0): void
{
    $hasChildren = !empty($node['children']);
    $collapseId  = 'treeNode_' . (int)$node['id'];
    $isAdvisor   = ((int)$node['is_advisor']) === 1;
    $isSuspended = ($node['status'] ?? 'active') !== 'active';
    ?>
    <li class="tree-item mb-2">
        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 p-2 px-3 rounded border bg-white shadow-sm">
            <div class="d-flex align-items-center gap-2">
                <?php if ($hasChildren): ?>
                    <button class="btn btn-sm btn-outline-secondary py-0 px-2 tree-toggle-btn"
                            type="button"
                            data-bs-toggle="collapse"
                            data-bs-target="#<?= e_($collapseId) ?>"
                            aria-expanded="true"
                            aria-controls="<?= e_($collapseId) ?>">
                        <i class="bi bi-dash-lg"></i>
                    </button>
                <?php else: ?>
                    <span class="text-muted px-2"><i class="bi bi-dot"></i></span>
                <?php endif; ?>

                <div>
                    <span class="fw-semibold"><?= e_($node['full_name']) ?></span>
                    <?php if ($level === 0): ?>
                        <span class="badge bg-dark ms-1">Root</span>
                    <?php else: ?>
                        <span class="badge bg-light text-muted border ms-1">Gen <?= $level ?></span>
                    <?php endif; ?>

                    <?php if ($isAdvisor): ?>
                        <span class="badge bg-primary ms-1">Advisor</span>
                    <?php else: ?>
                        <span class="badge bg-secondary ms-1">Student</span>
                    <?php endif; ?>

                    <?php if ($isSuspended): ?>
                        <span class="badge bg-danger ms-1">Suspended</span>
                    <?php endif; ?>

                    <div class="small text-muted"><?= e_($node['email']) ?></div>
                </div>
            </div>

            <div class="d-flex align-items-center gap-3 small">
                <div class="text-end">
                    <span class="text-muted d-block" style="font-size: 0.72rem;">Direct Students</span>
                    <span class="fw-bold text-primary"><?= (int)$node['student_count'] ?></span>
                </div>
                <div class="text-end border-start ps-3">
                    <span class="text-muted d-block" style="font-size: 0.72rem;">Total Earnings</span>
                    <span class="fw-bold text-success"><?= e_(format_lkr($node['total_earnings'])) ?></span>
                </div>
            </div>
        </div>

        <?php if ($hasChildren): ?>
            <div class="collapse show ms-4 ps-3 border-start border-2 border-primary-subtle mt-2" id="<?= e_($collapseId) ?>">
                <ul class="list-unstyled mb-0">
                    <?php foreach ($node['children'] as $child): ?>
                        <?php render_collapsible_tree($child, $level + 1); ?>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>
    </li>
    <?php
}