<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/functions.php';

$pdo  = db();
$slug = trim((string)($_GET['slug'] ?? ''));

if ($slug === '') {
    redirect('/courses.php');
}

$stmt = $pdo->prepare('SELECT * FROM `courses` WHERE `slug` = :slug AND `is_active` = 1 LIMIT 1');
$stmt->execute([':slug' => $slug]);
$course = $stmt->fetch();

if (!$course) {
    http_response_code(404);
    $pageTitle = 'Course Not Found';
    require_once __DIR__ . '/includes/layout/public_header.php';
    ?>
    <div class="container py-5 text-center">
        <div class="card border-0 shadow-sm p-5 mx-auto" style="max-width: 540px;">
            <i class="bi bi-exclamation-circle fs-1 text-warning mb-2"></i>
            <h3 class="fw-bold">Course Not Found</h3>
            <p class="text-muted">The course you are looking for may have been moved or is no longer active.</p>
            <div>
                <a href="<?= e_(BASE_URL) ?>/courses.php" class="btn btn-winora-primary">Browse Active Courses</a>
            </div>
        </div>
    </div>
    <?php
    require_once __DIR__ . '/includes/layout/public_footer.php';
    exit;
}

$matStmt = $pdo->prepare(
    'SELECT `title`, `type`
     FROM `course_materials`
     WHERE `course_id` = :cid
     ORDER BY `sort_order` ASC, `id` ASC'
);
$matStmt->execute([':cid' => (int)$course['id']]);
$curriculumPreview = $matStmt->fetchAll();

$halfPaymentPercent = (float)(get_setting('half_payment_percent', 50) ?? 50);
$courseFee          = (float)$course['fee'];
$halfDepositAmount  = round(($courseFee * $halfPaymentPercent) / 100, 2);

$pageTitle       = $course['title'];
$metaDescription = mb_strimwidth((string)$course['description'], 0, 155, '...');
require_once __DIR__ . '/includes/layout/public_header.php';
?>

<section class="py-5 text-white" style="background: linear-gradient(135deg, #0b1120 0%, #1e293b 100%);">
    <div class="container py-2">
        <nav aria-label="breadcrumb" class="mb-3">
            <ol class="breadcrumb small mb-0">
                <li class="breadcrumb-item"><a href="<?= e_(BASE_URL) ?>/" class="text-info text-decoration-none">Home</a></li>
                <li class="breadcrumb-item"><a href="<?= e_(BASE_URL) ?>/courses.php" class="text-info text-decoration-none">Courses</a></li>
                <li class="breadcrumb-item active text-white-50" aria-current="page"><?= e_($course['title']) ?></li>
            </ol>
        </nav>

        <h1 class="display-6 fw-bold mb-2"><?= e_($course['title']) ?></h1>
        <div class="d-flex flex-wrap gap-3 small text-white-50">
            <?php if (!empty($course['duration_text'])): ?>
                <span><i class="bi bi-clock text-info me-1"></i> Duration: <strong class="text-white"><?= e_($course['duration_text']) ?></strong></span>
            <?php endif; ?>
            <span>
                <i class="bi bi-laptop text-info me-1"></i> Delivery:
                <strong class="text-white">
                    <?= $course['delivery'] === 'both' ? 'Online & Physical' : e_(ucfirst((string)$course['delivery'])) ?>
                </strong>
            </span>
        </div>
    </div>
</section>

<section class="py-5">
    <div class="container">
        <div class="row g-4">
            <div class="col-lg-8">
                <?php if (!empty($course['thumbnail'])): ?>
                    <div class="card border-0 shadow-sm overflow-hidden mb-4">
                        <img src="<?= e_(PUBLIC_UPLOAD_URL . '/' . basename($course['thumbnail'])) ?>"
                             alt="<?= e_($course['title']) ?>"
                             class="img-fluid w-100 object-fit-cover"
                             style="max-height: 380px;">
                    </div>
                <?php endif; ?>

                <div class="card border-0 shadow-sm mb-4">
                    <div class="card-body p-4">
                        <h4 class="fw-bold mb-3">Course Overview</h4>
                        <div class="text-muted" style="white-space: pre-line; line-height: 1.75;">
                            <?= e_($course['description'] ?: 'Contact an advisor for full syllabus and intake schedule details.') ?>
                        </div>
                    </div>
                </div>

                <?php if (!empty($curriculumPreview)): ?>
                    <div class="card border-0 shadow-sm">
                        <div class="card-header bg-white py-3">
                            <h5 class="fw-bold mb-0">Included Study Modules (<?= count($curriculumPreview) ?>)</h5>
                        </div>
                        <div class="list-group list-group-flush">
                            <?php foreach ($curriculumPreview as $idx => $item): ?>
                                <div class="list-group-item d-flex justify-content-between align-items-center py-3 px-4">
                                    <div>
                                        <span class="badge bg-light text-dark border me-2"><?= $idx + 1 ?></span>
                                        <span class="fw-medium"><?= e_($item['title']) ?></span>
                                    </div>
                                    <span class="badge bg-secondary-subtle text-secondary text-uppercase">
                                        <?= e_(str_replace('_', ' ', (string)$item['type'])) ?>
                                    </span>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php endif; ?>
            </div>

            <div class="col-lg-4">
                <div class="card border-0 shadow-sm sticky-top" style="top: 90px;">
                    <div class="card-header bg-dark text-white py-3">
                        <h5 class="mb-0 fw-bold">Enrollment &amp; Fee Summary</h5>
                    </div>
                    <div class="card-body p-4">
                        <div class="mb-3">
                            <span class="small text-muted text-uppercase fw-bold d-block">Total Course Fee</span>
                            <div class="display-6 fw-bold text-primary"><?= e_(format_lkr($courseFee)) ?></div>
                        </div>

                        <hr>

                        <h6 class="fw-bold small text-uppercase text-muted mb-2">Available Delivery Options</h6>
                        <ul class="list-unstyled small mb-4">
                            <?php if (in_array($course['delivery'], ['online', 'both'], true)): ?>
                                <li class="mb-2">
                                    <i class="bi bi-check-circle-fill text-success me-2"></i>
                                    <strong>Online Learning:</strong> Live/recorded sessions + digital study portal
                                </li>
                            <?php endif; ?>
                            <?php if (in_array($course['delivery'], ['physical', 'both'], true)): ?>
                                <li class="mb-2">
                                    <i class="bi bi-check-circle-fill text-success me-2"></i>
                                    <strong>Physical Classes:</strong> In-person classroom instruction + portal access
                                </li>
                            <?php endif; ?>
                        </ul>

                        <h6 class="fw-bold small text-uppercase text-muted mb-2">Payment Plan Options</h6>
                        <div class="p-3 bg-light rounded border small mb-4">
                            <div class="mb-2">
                                <strong>1. Full Payment Plan:</strong> <?= e_(format_lkr($courseFee)) ?> upfront.
                            </div>
                            <div class="mb-0">
                                <strong>2. Half Payment Plan:</strong> Start with <?= e_(format_lkr($halfDepositAmount)) ?> (<?= e_((string)$halfPaymentPercent) ?>%) and pay the balance later.
                            </div>
                        </div>

                        <div class="d-grid gap-2">
                            <a href="<?= e_(BASE_URL) ?>/contact.php?course=<?= urlencode($course['title']) ?>" class="btn btn-winora-primary py-2">
                                <i class="bi bi-chat-dots-fill me-2"></i> Contact an Advisor
                            </a>
                            <a href="<?= e_(BASE_URL) ?>/auth/login.php" class="btn btn-outline-dark py-2">
                                <i class="bi bi-box-arrow-in-right me-2"></i> Existing Student Login
                            </a>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>

<?php require_once __DIR__ . '/includes/layout/public_footer.php'; ?>