<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/auth.php';

// Enforce super_admin or staff with 'courses.manage' permission
$currentUser = require_permission('courses.manage');
$pdo = db();

$editId = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$isEdit = $editId > 0;
$courseRecord = null;

if ($isEdit) {
    $stmt = $pdo->prepare('SELECT * FROM `courses` WHERE `id` = :id LIMIT 1');
    $stmt->execute([':id' => $editId]);
    $courseRecord = $stmt->fetch();

    if (!$courseRecord) {
        set_flash('danger', 'Course not found.');
        redirect('/admin/courses.php');
    }
}

/**
 * Generate URL-safe slug and ensure uniqueness in `courses` table
 */
function generate_unique_course_slug(PDO $pdo, string $input, int $ignoreId = 0): string
{
    $slug = strtolower(trim($input));
    $slug = preg_replace('/[^a-z0-9]+/', '-', $slug) ?? '';
    $slug = trim($slug, '-');
    if ($slug === '') {
        $slug = 'course-' . bin2hex(random_bytes(3));
    }

    $baseSlug = $slug;
    $counter = 2;

    while (true) {
        $check = $pdo->prepare('SELECT `id` FROM `courses` WHERE `slug` = :slug AND `id` != :id LIMIT 1');
        $check->execute([':slug' => $slug, ':id' => $ignoreId]);
        if (!$check->fetch()) {
            return $slug;
        }
        $slug = $baseSlug . '-' . $counter;
        $counter++;
    }
}

$errors = [];
$formData = [
    'title'         => $courseRecord['title'] ?? '',
    'slug'          => $courseRecord['slug'] ?? '',
    'description'   => $courseRecord['description'] ?? '',
    'fee'           => isset($courseRecord['fee']) ? (string)$courseRecord['fee'] : '',
    'delivery'      => $courseRecord['delivery'] ?? 'online',
    'course_type'   => $courseRecord['course_type'] ?? 'main',
    'duration_text' => $courseRecord['duration_text'] ?? '',
    'is_active'     => isset($courseRecord['is_active']) ? (int)$courseRecord['is_active'] : 1,
    'thumbnail'     => $courseRecord['thumbnail'] ?? '',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();

    $formData['title']         = trim((string)($_POST['title'] ?? ''));
    $rawSlug                   = trim((string)($_POST['slug'] ?? ''));
    $formData['description']   = trim((string)($_POST['description'] ?? ''));
    $formData['fee']           = trim((string)($_POST['fee'] ?? ''));
    $formData['delivery']      = (string)($_POST['delivery'] ?? ($_POST['delivery_mode'] ?? 'online'));
    $formData['course_type']   = (string)($_POST['course_type'] ?? 'main');
    $formData['duration_text'] = trim((string)($_POST['duration_text'] ?? ''));
    $formData['is_active']     = isset($_POST['is_active']) && $_POST['is_active'] === '1' ? 1 : 0;
    $removeThumbnail           = isset($_POST['remove_thumbnail']) && $_POST['remove_thumbnail'] === '1';

    // Validation
    if ($formData['title'] === '' || mb_strlen($formData['title']) < 3) {
        $errors[] = 'Course title is required (minimum 3 characters).';
    }
    if ($formData['fee'] === '' || !is_numeric($formData['fee']) || (float)$formData['fee'] < 0) {
        $errors[] = 'Course fee must be a valid non-negative number.';
    }
    if (!in_array($formData['delivery'], ['physical', 'online', 'both'], true)) {
        $errors[] = 'Invalid delivery mode selected.';
    }
    if (!in_array($formData['course_type'], ['main', 'additional'], true)) {
        $errors[] = 'Invalid course category selected.';
    }
    if ($formData['duration_text'] === '') {
        $errors[] = 'Duration text is required (e.g., "3 Months", "12 Weeks").';
    }

    // Validate thumbnail upload if provided
    $uploadedThumbFilename = null;
    if (isset($_FILES['thumbnail']) && $_FILES['thumbnail']['error'] !== UPLOAD_ERR_NO_FILE) {
        $file = $_FILES['thumbnail'];
        if ($file['error'] !== UPLOAD_ERR_OK) {
            $errors[] = 'Error uploading thumbnail image (code: ' . $file['error'] . ').';
        } elseif ($file['size'] > MAX_UPLOAD_SIZE) {
            $errors[] = 'Thumbnail image must not exceed 5 MB.';
        } else {
            $finfo = new finfo(FILEINFO_MIME_TYPE);
            $mime = $finfo->file($file['tmp_name']);
            $allowedMimes = [
                'image/jpeg' => 'jpg',
                'image/png'  => 'png',
                'image/webp' => 'webp',
            ];

            if (!isset($allowedMimes[$mime])) {
                $errors[] = 'Thumbnail must be a valid JPG, PNG, or WEBP image.';
            } else {
                if (!is_dir(PUBLIC_UPLOAD_PATH)) {
                    @mkdir(PUBLIC_UPLOAD_PATH, 0755, true);
                }
                $uploadedThumbFilename = 'course_' . bin2hex(random_bytes(12)) . '.' . $allowedMimes[$mime];
                $destination = PUBLIC_UPLOAD_PATH . '/' . $uploadedThumbFilename;

                if (!move_uploaded_file($file['tmp_name'], $destination)) {
                    $errors[] = 'Failed to save uploaded thumbnail image.';
                    $uploadedThumbFilename = null;
                }
            }
        }
    }

    if (empty($errors)) {
        $slugSource = $rawSlug !== '' ? $rawSlug : $formData['title'];
        $finalSlug  = generate_unique_course_slug($pdo, $slugSource, $editId);

        $finalThumbnail = $formData['thumbnail'];
        if ($removeThumbnail && $finalThumbnail !== '') {
            $oldPath = PUBLIC_UPLOAD_PATH . '/' . basename($finalThumbnail);
            if (is_file($oldPath)) {
                @unlink($oldPath);
            }
            $finalThumbnail = null;
        }
        if ($uploadedThumbFilename !== null) {
            if ($finalThumbnail !== '' && $finalThumbnail !== null) {
                $oldPath = PUBLIC_UPLOAD_PATH . '/' . basename($finalThumbnail);
                if (is_file($oldPath)) {
                    @unlink($oldPath);
                }
            }
            $finalThumbnail = $uploadedThumbFilename;
        }

        try {
            if ($isEdit) {
                $upd = $pdo->prepare(
                    'UPDATE `courses`
                     SET `title` = :title, `slug` = :slug, `description` = :description,
                         `fee` = :fee, `delivery` = :delivery, `course_type` = :course_type,
                         `duration_text` = :duration_text, `thumbnail` = :thumbnail,
                         `is_active` = :is_active, `updated_at` = NOW()
                     WHERE `id` = :id'
                );
                $upd->execute([
                    ':title'         => $formData['title'],
                    ':slug'          => $finalSlug,
                    ':description'   => $formData['description'],
                    ':fee'           => number_format((float)$formData['fee'], 2, '.', ''),
                    ':delivery'      => $formData['delivery'],
                    ':course_type'   => $formData['course_type'],
                    ':duration_text' => $formData['duration_text'],
                    ':thumbnail'     => $finalThumbnail ?: null,
                    ':is_active'     => $formData['is_active'],
                    ':id'            => $editId,
                ]);

                audit_log('course_updated', 'courses', $editId, [
                    'old' => [
                        'title'       => $courseRecord['title'],
                        'slug'        => $courseRecord['slug'],
                        'fee'         => $courseRecord['fee'],
                        'delivery'    => $courseRecord['delivery'],
                        'course_type' => $courseRecord['course_type'] ?? 'main',
                        'is_active'   => $courseRecord['is_active'],
                    ],
                    'new' => [
                        'title'       => $formData['title'],
                        'slug'        => $finalSlug,
                        'fee'         => $formData['fee'],
                        'delivery'    => $formData['delivery'],
                        'course_type' => $formData['course_type'],
                        'is_active'   => $formData['is_active'],
                    ],
                ]);

                set_flash('success', 'Course updated successfully.');
                redirect('/admin/courses.php');
            } else {
                $ins = $pdo->prepare(
                    'INSERT INTO `courses` (
                        `title`, `slug`, `description`, `fee`, `delivery`, `course_type`,
                        `duration_text`, `thumbnail`, `is_active`, `created_at`, `updated_at`
                     ) VALUES (
                        :title, :slug, :description, :fee, :delivery, :course_type,
                        :duration_text, :thumbnail, :is_active, NOW(), NOW()
                     )'
                );
                $ins->execute([
                    ':title'         => $formData['title'],
                    ':slug'          => $finalSlug,
                    ':description'   => $formData['description'],
                    ':fee'           => number_format((float)$formData['fee'], 2, '.', ''),
                    ':delivery'      => $formData['delivery'],
                    ':course_type'   => $formData['course_type'],
                    ':duration_text' => $formData['duration_text'],
                    ':thumbnail'     => $finalThumbnail ?: null,
                    ':is_active'     => $formData['is_active'],
                ]);

                $newCourseId = (int)$pdo->lastInsertId();

                audit_log('course_created', 'courses', $newCourseId, [
                    'title'       => $formData['title'],
                    'slug'        => $finalSlug,
                    'fee'         => $formData['fee'],
                    'delivery'    => $formData['delivery'],
                    'course_type' => $formData['course_type'],
                ]);

                set_flash('success', 'Course created! You can now add course materials.');
                redirect('/admin/course_materials.php?course_id=' . $newCourseId);
            }
        } catch (Throwable $e) {
            if ($uploadedThumbFilename !== null && is_file(PUBLIC_UPLOAD_PATH . '/' . $uploadedThumbFilename)) {
                @unlink(PUBLIC_UPLOAD_PATH . '/' . $uploadedThumbFilename);
            }
            $errors[] = 'Database error while saving course: ' . $e->getMessage();
        }
    } else {
        $formData['slug'] = $rawSlug;
    }
}

$pageTitle  = $isEdit ? 'Edit Course' : 'Create Course';
$layoutRole = 'admin';
require_once dirname(__DIR__) . '/includes/layout/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h3 class="fw-bold mb-1"><?= $isEdit ? 'Edit Course' : 'Create New Course' ?></h3>
        <p class="text-muted small mb-0">Configure course details, commission category, pricing, delivery format, and thumbnail.</p>
    </div>
    <div class="d-flex gap-2">
        <?php if ($isEdit): ?>
            <a href="<?= e_(BASE_URL) ?>/admin/course_materials.php?course_id=<?= $editId ?>" class="btn btn-outline-info">
                <i class="bi bi-collection-play me-1"></i> Manage Materials
            </a>
        <?php endif; ?>
        <a href="<?= e_(BASE_URL) ?>/admin/courses.php" class="btn btn-outline-secondary">
            <i class="bi bi-arrow-left me-1"></i> Back to Courses
        </a>
    </div>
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

<form method="POST" action="" enctype="multipart/form-data" novalidate>
    <?= csrf_field() ?>

    <div class="row g-4">
        <div class="col-lg-8">
            <div class="card shadow-sm border-0">
                <div class="card-header bg-white py-3">
                    <h5 class="mb-0 fw-bold">Course Information</h5>
                </div>
                <div class="card-body">
                    <div class="mb-3">
                        <label for="title" class="form-label fw-semibold">Course Title *</label>
                        <input type="text" class="form-control" id="title" name="title"
                               value="<?= e_($formData['title']) ?>" required>
                    </div>

                    <div class="mb-3">
                        <label for="slug" class="form-label fw-semibold">URL Slug</label>
                        <div class="input-group">
                            <span class="input-group-text text-muted small">/courses/</span>
                            <input type="text" class="form-control font-monospace" id="slug" name="slug"
                                   value="<?= e_($formData['slug']) ?>" placeholder="auto-generated-from-title">
                        </div>
                        <div class="form-text">Leave blank or edit manually; automatically formatted to a unique URL-safe slug.</div>
                    </div>

                    <div class="mb-3">
                        <label for="course_type" class="form-label fw-semibold">Course Category &amp; Commission Rule *</label>
                        <select class="form-select" id="course_type" name="course_type" required>
                            <option value="main" <?= $formData['course_type'] === 'main' ? 'selected' : '' ?>>
                                Main Course (Direct Commission + Upline Commission Eligible)
                            </option>
                            <option value="additional" <?= $formData['course_type'] === 'additional' ? 'selected' : '' ?>>
                                Additional Course (Direct Commission ONLY - No Upline Commission)
                            </option>
                        </select>
                        <div class="form-text">
                            Select <strong>Main Course</strong> for the 3 core courses (grants both direct &amp; upline commissions), or <strong>Additional Course</strong> for extra courses (grants direct commission only).
                        </div>
                    </div>

                    <div class="mb-3">
                        <label for="description" class="form-label fw-semibold">Course Description</label>
                        <textarea class="form-control" id="description" name="description" rows="6"><?= e_($formData['description']) ?></textarea>
                    </div>

                    <div class="row g-3">
                        <div class="col-md-4">
                            <label for="fee" class="form-label fw-semibold">Course Fee (LKR) *</label>
                            <div class="input-group">
                                <span class="input-group-text">LKR</span>
                                <input type="number" step="0.01" min="0" class="form-control" id="fee" name="fee"
                                       value="<?= e_($formData['fee']) ?>" required>
                            </div>
                        </div>

                        <div class="col-md-4">
                            <label for="delivery" class="form-label fw-semibold">Delivery Mode *</label>
                            <select class="form-select" id="delivery" name="delivery" required>
                                <option value="online" <?= $formData['delivery'] === 'online' ? 'selected' : '' ?>>Online</option>
                                <option value="physical" <?= $formData['delivery'] === 'physical' ? 'selected' : '' ?>>Physical</option>
                                <option value="both" <?= $formData['delivery'] === 'both' ? 'selected' : '' ?>>Both (Online &amp; Physical)</option>
                            </select>
                        </div>

                        <div class="col-md-4">
                            <label for="duration_text" class="form-label fw-semibold">Duration *</label>
                            <input type="text" class="form-control" id="duration_text" name="duration_text"
                                   placeholder="e.g., 3 Months / 24 Hours"
                                   value="<?= e_($formData['duration_text']) ?>" required>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-lg-4">
            <div class="card shadow-sm border-0 mb-4">
                <div class="card-header bg-white py-3">
                    <h5 class="mb-0 fw-bold">Course Thumbnail</h5>
                </div>
                <div class="card-body">
                    <?php if (!empty($formData['thumbnail'])): ?>
                        <div class="mb-3 text-center">
                            <img src="<?= e_(PUBLIC_UPLOAD_URL . '/' . basename($formData['thumbnail'])) ?>"
                                 alt="Current Thumbnail"
                                 class="img-fluid rounded border mb-2"
                                 style="max-height: 180px;">
                            <div class="form-check text-start">
                                <input class="form-check-input" type="checkbox" id="remove_thumbnail" name="remove_thumbnail" value="1">
                                <label class="form-check-label small text-danger" for="remove_thumbnail">
                                    Remove current thumbnail
                                </label>
                            </div>
                        </div>
                    <?php endif; ?>

                    <label for="thumbnail" class="form-label small fw-semibold">Upload Image (JPG, PNG, WEBP, max 5MB)</label>
                    <input type="file" class="form-control form-control-sm" id="thumbnail" name="thumbnail" accept="image/jpeg,image/png,image/webp">
                </div>
            </div>

            <div class="card shadow-sm border-0">
                <div class="card-header bg-white py-3">
                    <h5 class="mb-0 fw-bold">Visibility</h5>
                </div>
                <div class="card-body">
                    <div class="form-check form-switch mb-3">
                        <input class="form-check-input" type="checkbox" role="switch" id="is_active" name="is_active" value="1"
                               <?= (int)$formData['is_active'] === 1 ? 'checked' : '' ?>>
                        <label class="form-check-label fw-semibold" for="is_active">Active (Visible in Catalog)</label>
                    </div>
                    <p class="small text-muted mb-3">Inactive courses are hidden from new student enrollments.</p>
                    <button type="submit" class="btn btn-primary w-100 py-2 fw-semibold">
                        <i class="bi bi-check2-circle me-1"></i> <?= $isEdit ? 'Save Course Changes' : 'Create Course' ?>
                    </button>
                </div>
            </div>
        </div>
    </div>
</form>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const titleInput = document.getElementById('title');
    const slugInput  = document.getElementById('slug');
    let userEditedSlug = slugInput.value.trim() !== '';

    slugInput.addEventListener('input', function () {
        userEditedSlug = this.value.trim() !== '';
    });

    titleInput.addEventListener('input', function () {
        if (!userEditedSlug) {
            slugInput.value = this.value
                .toLowerCase()
                .trim()
                .replace(/[^a-z0-9]+/g, '-')
                .replace(/^-+|-+$/g, '');
        }
    });
});
</script>

<?php require_once dirname(__DIR__) . '/includes/layout/footer.php'; ?>