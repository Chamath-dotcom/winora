<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/functions.php';

$pdo = db();

$searchQuery = trim((string)($_GET['q'] ?? ''));
$modeFilter  = (string)($_GET['mode'] ?? 'all');

$where  = ['`is_active` = 1'];
$params = [];

if ($searchQuery !== '') {
    $where[] = '(`title` LIKE :q OR `description` LIKE :q)';
    $params[':q'] = '%' . $searchQuery . '%';
}
if (in_array($modeFilter, ['online', 'physical', 'both'], true)) {
    $where[] = '`delivery` = :mode';
    $params[':mode'] = $modeFilter;
}

$whereSql = implode(' AND ', $where);
$stmt = $pdo->prepare(
    "SELECT `id`, `title`, `slug`, `description`, `fee`, `delivery`, `duration_text`, `thumbnail`
     FROM `courses`
     WHERE {$whereSql}
     ORDER BY `created_at` DESC"
);
$stmt->execute($params);
$courses = $stmt->fetchAll();

$pageTitle       = 'Courses Catalog';
$metaDescription = 'Browse all active physical and online courses offered on Winora.';
require_once __DIR__ . '/includes/layout/public_header.php';
?>

<section class="py-5 text-white" style="background: linear-gradient(135deg, #0b1120 0%, #1e293b 100%);">
    <div class="container py-2">
        <h1 class="fw-bold mb-2">Course Catalog</h1>
        <p class="text-white-50 mb-0">Explore our active programs. To enroll in any course, contact an advisor or log in to your portal.</p>
    </div>
</section>

<section class="py-5">
    <div class="container">
        <div class="card border-0 shadow-sm mb-4">
            <div class="card-body">
                <form method="GET" action="" class="row g-3 align-items-end">
                    <div class="col-md-6">
                        <label for="q" class="form-label small fw-semibold">Search Courses</label>
                        <input type="text" class="form-control" id="q" name="q"
                               placeholder="Search by course title or keyword..."
                               value="<?= e_($searchQuery) ?>">
                    </div>
                    <div class="col-md-4">
                        <label for="mode" class="form-label small fw-semibold">Delivery Mode</label>
                        <select class="form-select" id="mode" name="mode">
                            <option value="all" <?= $modeFilter === 'all' ? 'selected' : '' ?>>All Delivery Modes</option>
                            <option value="online" <?= $modeFilter === 'online' ? 'selected' : '' ?>>Online</option>
                            <option value="physical" <?= $modeFilter === 'physical' ? 'selected' : '' ?>>Physical</option>
                            <option value="both" <?= $modeFilter === 'both' ? 'selected' : '' ?>>Both (Online &amp; Physical)</option>
                        </select>
                    </div>
                    <div class="col-md-2 d-flex gap-2">
                        <button type="submit" class="btn btn-winora-primary w-100">Filter</button>
                        <?php if ($searchQuery !== '' || $modeFilter !== 'all'): ?>
                            <a href="<?= e_(BASE_URL) ?>/courses.php" class="btn btn-outline-secondary" title="Reset">
                                <i class="bi bi-x-lg"></i>
                            </a>
                        <?php endif; ?>
                    </div>
                </form>
            </div>
        </div>

        <?php if (empty($courses)): ?>
            <div class="card border-0 shadow-sm p-5 text-center">
                <i class="bi bi-search fs-1 text-muted mb-2 d-block"></i>
                <h5 class="fw-bold">No Courses Found</h5>
                <p class="text-muted small mb-3">No active courses match your current filter criteria.</p>
                <div>
                    <a href="<?= e_(BASE_URL) ?>/courses.php" class="btn btn-outline-primary btn-sm">Clear Filters</a>
                </div>
            </div>
        <?php else: ?>
            <div class="row g-4 perspective-stage">
                <?php foreach ($courses as $course): ?>
                    <div class="col-md-6 col-lg-4">
                        <div class="card h-100 border-0 shadow-sm tilt-3d-card overflow-hidden">
                            <?php if (!empty($course['thumbnail'])): ?>
                                <img src="<?= e_(PUBLIC_UPLOAD_URL . '/' . basename($course['thumbnail'])) ?>"
                                     alt="<?= e_($course['title']) ?>"
                                     class="card-img-top object-fit-cover"
                                     style="height: 200px;"
                                     loading="lazy">
                            <?php else: ?>
                                <div class="d-flex align-items-center justify-content-center text-white"
                                     style="height: 200px; background: linear-gradient(135deg, #1e293b, #2563eb);">
                                    <i class="bi bi-journal-bookmark-fill fs-1 opacity-75"></i>
                                </div>
                            <?php endif; ?>

                            <div class="card-body d-flex flex-column p-4">
                                <div class="d-flex justify-content-between align-items-center mb-2">
                                    <?php
                                    $modeLabels = [
                                        'online'   => ['bg-primary-subtle text-primary', 'Online'],
                                        'physical' => ['bg-info-subtle text-info', 'Physical'],
                                        'both'     => ['bg-dark text-white', 'Online & Physical'],
                                    ];
                                    [$mClass, $mText] = $modeLabels[$course['delivery']] ?? ['bg-secondary text-white', ucfirst((string)$course['delivery'])];
                                    ?>
                                    <span class="badge <?= e_($mClass) ?>"><?= e_($mText) ?></span>
                                    <?php if (!empty($course['duration_text'])): ?>
                                        <span class="small text-muted"><i class="bi bi-clock me-1"></i><?= e_($course['duration_text']) ?></span>
                                    <?php endif; ?>
                                </div>

                                <h5 class="fw-bold mb-2">
                                    <a href="<?= e_(BASE_URL) ?>/course.php?slug=<?= urlencode($course['slug']) ?>" class="text-decoration-none text-dark stretched-link">
                                        <?= e_($course['title']) ?>
                                    </a>
                                </h5>

                                <p class="text-muted small flex-grow-1 mb-3">
                                    <?= e_(mb_strimwidth((string)$course['description'], 0, 140, '...')) ?>
                                </p>

                                <div class="pt-3 border-top d-flex justify-content-between align-items-center">
                                    <div>
                                        <span class="small text-muted d-block" style="font-size: 0.72rem;">Course Fee</span>
                                        <span class="fw-bold text-primary fs-6"><?= e_(format_lkr($course['fee'])) ?></span>
                                    </div>
                                    <span class="btn btn-sm btn-outline-primary">View Course</span>
                                </div>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</section>

<?php require_once __DIR__ . '/includes/layout/public_footer.php'; ?>