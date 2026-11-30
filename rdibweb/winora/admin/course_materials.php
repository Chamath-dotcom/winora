<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/auth.php';

// Enforce super_admin or staff with 'courses.manage' permission
$currentUser = require_permission('courses.manage');
$pdo = db();

$courseId = isset($_GET['course_id']) ? (int)$_GET['course_id'] : 0;
$stmt = $pdo->prepare('SELECT * FROM `courses` WHERE `id` = :id LIMIT 1');
$stmt->execute([':id' => $courseId]);
$course = $stmt->fetch();

if (!$course) {
    set_flash('danger', 'Course not found.');
    redirect('/admin/courses.php');
}

// Store PDFs in uploads/materials/ outside direct public access
$materialsUploadDir = UPLOAD_BASE_PATH . '/materials';
if (!is_dir($materialsUploadDir)) {
    @mkdir($materialsUploadDir, 0750, true);
}

$errors = [];

// Handle POST actions: add material, update sort orders, or delete material
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $action = (string)($_POST['action'] ?? '');

    if ($action === 'add_material') {
        $title        = trim((string)($_POST['title'] ?? ''));
        $materialType = (string)($_POST['type'] ?? '');
        $sortOrder    = (int)($_POST['sort_order'] ?? 0);
        $urlInput     = trim((string)($_POST['url'] ?? ''));
        $notesContent = trim((string)($_POST['note_text'] ?? ''));

        if ($title === '') {
            $errors[] = 'Material title is required.';
        }
        // Matches schema enum('pdf','video_link','link','note')
        if (!in_array($materialType, ['pdf', 'video_link', 'link', 'note'], true)) {
            $errors[] = 'Invalid material type selected.';
        }

        $storedFilePath = null;
        $storedUrl      = null;

        if ($materialType === 'pdf') {
            if (!isset($_FILES['pdf_file']) || $_FILES['pdf_file']['error'] === UPLOAD_ERR_NO_FILE) {
                $errors[] = 'Please select a PDF file to upload.';
            } else {
                $file = $_FILES['pdf_file'];
                if ($file['error'] !== UPLOAD_ERR_OK) {
                    $errors[] = 'File upload failed with error code: ' . $file['error'];
                } elseif ($file['size'] > 25 * 1024 * 1024) {
                    $errors[] = 'PDF file size must not exceed 25 MB.';
                } else {
                    $finfo = new finfo(FILEINFO_MIME_TYPE);
                    $mime  = $finfo->file($file['tmp_name']);
                    if ($mime !== 'application/pdf') {
                        $errors[] = 'Uploaded file must be a valid PDF document (application/pdf).';
                    } else {
                        $randomName = 'mat_' . bin2hex(random_bytes(16)) . '.pdf';
                        $destPath   = $materialsUploadDir . '/' . $randomName;
                        if (!move_uploaded_file($file['tmp_name'], $destPath)) {
                            $errors[] = 'Unable to save PDF file to secure storage.';
                        } else {
                            $storedFilePath = 'materials/' . $randomName;
                        }
                    }
                }
            }
        } elseif ($materialType === 'video_link' || $materialType === 'link') {
            if ($urlInput === '' || !filter_var($urlInput, FILTER_VALIDATE_URL)) {
                $errors[] = 'Please provide a valid URL starting with http:// or https://.';
            } else {
                $storedUrl = mb_substr($urlInput, 0, 500);
            }
        } elseif ($materialType === 'note') {
            if ($notesContent === '') {
                $errors[] = 'Note text content cannot be empty.';
            } else {
                $storedUrl = mb_substr($notesContent, 0, 500);
            }
        }

        if (empty($errors)) {
            if ($sortOrder <= 0) {
                $maxStmt = $pdo->prepare('SELECT COALESCE(MAX(`sort_order`), 0) + 1 FROM `course_materials` WHERE `course_id` = :cid');
                $maxStmt->execute([':cid' => $courseId]);
                $sortOrder = (int)$maxStmt->fetchColumn();
            }

            $ins = $pdo->prepare(
                'INSERT INTO `course_materials` (
                    `course_id`, `title`, `type`, `file_path`, `url`, `sort_order`, `created_at`
                 ) VALUES (
                    :course_id, :title, :type, :file_path, :url, :sort_order, NOW()
                 )'
            );
            $ins->execute([
                ':course_id'  => $courseId,
                ':title'      => $title,
                ':type'       => $materialType,
                ':file_path'  => $storedFilePath,
                ':url'        => $storedUrl,
                ':sort_order' => $sortOrder,
            ]);

            $materialId = (int)$pdo->lastInsertId();

            audit_log('course_material_added', 'course_materials', $materialId, [
                'course_id' => $courseId,
                'title'     => $title,
                'type'      => $materialType,
            ]);

            set_flash('success', 'Course material added successfully.');
            redirect('/admin/course_materials.php?course_id=' . $courseId);
        }
    } elseif ($action === 'update_order') {
        $orders = isset($_POST['orders']) && is_array($_POST['orders']) ? $_POST['orders'] : [];
        $updStmt = $pdo->prepare('UPDATE `course_materials` SET `sort_order` = :ord WHERE `id` = :id AND `course_id` = :cid');

        foreach ($orders as $matId => $ordVal) {
            $updStmt->execute([
                ':ord' => (int)$ordVal,
                ':id'  => (int)$matId,
                ':cid' => $courseId,
            ]);
        }

        audit_log('course_materials_reordered', 'courses', $courseId);
        set_flash('success', 'Material sort order updated.');
        redirect('/admin/course_materials.php?course_id=' . $courseId);
    } elseif ($action === 'delete_material') {
        $materialId = (int)($_POST['material_id'] ?? 0);

        $findStmt = $pdo->prepare('SELECT * FROM `course_materials` WHERE `id` = :id AND `course_id` = :cid LIMIT 1');
        $findStmt->execute([':id' => $materialId, ':cid' => $courseId]);
        $mat = $findStmt->fetch();

        if ($mat) {
            if ($mat['type'] === 'pdf' && !empty($mat['file_path'])) {
                $fullFilePath = UPLOAD_BASE_PATH . '/' . ltrim($mat['file_path'], '/');
                if (is_file($fullFilePath)) {
                    @unlink($fullFilePath);
                }
            }

            $delStmt = $pdo->prepare('DELETE FROM `course_materials` WHERE `id` = :id AND `course_id` = :cid');
            $delStmt->execute([':id' => $materialId, ':cid' => $courseId]);

            audit_log('course_material_deleted', 'course_materials', $materialId, [
                'course_id' => $courseId,
                'title'     => $mat['title'],
                'type'      => $mat['type'],
            ]);

            set_flash('success', 'Course material deleted.');
        } else {
            set_flash('danger', 'Material not found.');
        }

        redirect('/admin/course_materials.php?course_id=' . $courseId);
    }
}

$matStmt = $pdo->prepare('SELECT * FROM `course_materials` WHERE `course_id` = :cid ORDER BY `sort_order` ASC, `id` ASC');
$matStmt->execute([':cid' => $courseId]);
$materials = $matStmt->fetchAll();

$pageTitle  = 'Course Materials - ' . $course['title'];
$layoutRole = 'admin';
require_once dirname(__DIR__) . '/includes/layout/header.php';
?>

<div class="d-flex flex-column flex-sm-row justify-content-between align-items-sm-center gap-2 mb-4">
    <div>
        <h3 class="fw-bold mb-1">Course Materials</h3>
        <p class="text-muted small mb-0">
            Course: <strong class="text-dark"><?= e_($course['title']) ?></strong>
        </p>
    </div>
    <div class="d-flex gap-2">
        <a href="<?= e_(BASE_URL) ?>/admin/course_form.php?id=<?= $courseId ?>" class="btn btn-outline-primary">
            <i class="bi bi-pencil me-1"></i> Edit Course
        </a>
        <a href="<?= e_(BASE_URL) ?>/admin/courses.php" class="btn btn-outline-secondary">
            <i class="bi bi-arrow-left me-1"></i> All Courses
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

<div class="row g-4">
    <!-- Left: Add Material Form -->
    <div class="col-lg-4">
        <div class="card shadow-sm border-0">
            <div class="card-header bg-white py-3">
                <h5 class="mb-0 fw-bold">Add Learning Material</h5>
            </div>
            <div class="card-body">
                <form method="POST" action="" enctype="multipart/form-data" novalidate>
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="add_material">

                    <div class="mb-3">
                        <label for="title" class="form-label fw-semibold">Title *</label>
                        <input type="text" class="form-control" id="title" name="title"
                               value="<?= e_($_POST['title'] ?? '') ?>" required>
                    </div>

                    <div class="mb-3">
                        <label for="type" class="form-label fw-semibold">Material Type *</label>
                        <select class="form-select" id="type" name="type" required>
                            <?php $selType = $_POST['type'] ?? 'pdf'; ?>
                            <option value="pdf" <?= $selType === 'pdf' ? 'selected' : '' ?>>PDF Document Upload</option>
                            <option value="video_link" <?= $selType === 'video_link' ? 'selected' : '' ?>>Video Link (YouTube / Vimeo / Drive)</option>
                            <option value="link" <?= $selType === 'link' ? 'selected' : '' ?>>External Resource Link</option>
                            <option value="note" <?= $selType === 'note' ? 'selected' : '' ?>>Short Note / Instruction (max 500 chars)</option>
                        </select>
                    </div>

                    <!-- PDF Upload Input -->
                    <div class="mb-3 type-field" id="field_pdf">
                        <label for="pdf_file" class="form-label fw-semibold">Select PDF File (max 25MB) *</label>
                        <input type="file" class="form-control" id="pdf_file" name="pdf_file" accept="application/pdf">
                        <div class="form-text">Stored securely outside public web root and served via access control.</div>
                    </div>

                    <!-- URL Input -->
                    <div class="mb-3 type-field d-none" id="field_url">
                        <label for="url" class="form-label fw-semibold">Resource URL *</label>
                        <input type="url" class="form-control" id="url" name="url"
                               placeholder="https://..."
                               value="<?= e_($_POST['url'] ?? '') ?>">
                    </div>

                    <!-- Notes Input -->
                    <div class="mb-3 type-field d-none" id="field_note">
                        <label for="note_text" class="form-label fw-semibold">Note Content *</label>
                        <textarea class="form-control" id="note_text" name="note_text" rows="4" maxlength="500"><?= e_($_POST['note_text'] ?? '') ?></textarea>
                    </div>

                    <div class="mb-4">
                        <label for="sort_order" class="form-label fw-semibold">Sort Order</label>
                        <input type="number" class="form-control" id="sort_order" name="sort_order"
                               value="<?= e_($_POST['sort_order'] ?? '0') ?>" min="0">
                        <div class="form-text">Leave 0 to automatically append at the end.</div>
                    </div>

                    <button type="submit" class="btn btn-primary w-100">
                        <i class="bi bi-plus-lg me-1"></i> Add Material
                    </button>
                </form>
            </div>
        </div>
    </div>

    <!-- Right: Existing Materials List -->
    <div class="col-lg-8">
        <div class="card shadow-sm border-0">
            <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
                <h5 class="mb-0 fw-bold">Course Curriculum (<?= count($materials) ?>)</h5>
            </div>
            <div class="card-body p-0">
                <?php if (empty($materials)): ?>
                    <div class="p-4 text-center text-muted">
                        No materials added to this course yet. Use the form on the left to add PDFs, videos, links, or notes.
                    </div>
                <?php else: ?>
                    <form method="POST" action="" id="sortOrderForm">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="update_order">

                        <div class="table-responsive">
                            <table class="table table-hover align-middle mb-0">
                                <thead class="table-light">
                                    <tr>
                                        <th class="ps-3" style="width: 90px;">Order</th>
                                        <th style="width: 120px;">Type</th>
                                        <th>Title &amp; Preview</th>
                                        <th class="text-end pe-3" style="width: 140px;">Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($materials as $mat): ?>
                                        <tr>
                                            <td class="ps-3">
                                                <input type="number" class="form-control form-control-sm text-center"
                                                       name="orders[<?= (int)$mat['id'] ?>]"
                                                       value="<?= (int)$mat['sort_order'] ?>" min="0">
                                            </td>
                                            <td>
                                                <?php
                                                $typeMeta = [
                                                    'pdf'        => ['bg-danger', 'bi-file-earmark-pdf', 'PDF'],
                                                    'video_link' => ['bg-primary', 'bi-play-btn', 'Video'],
                                                    'link'       => ['bg-info text-dark', 'bi-link-45deg', 'Link'],
                                                    'note'       => ['bg-secondary', 'bi-journal-text', 'Note'],
                                                ];
                                                [$tBadge, $tIcon, $tLabel] = $typeMeta[$mat['type']] ?? ['bg-dark', 'bi-file', ucfirst((string)$mat['type'])];
                                                ?>
                                                <span class="badge <?= e_($tBadge) ?>">
                                                    <i class="bi <?= e_($tIcon) ?> me-1"></i><?= e_($tLabel) ?>
                                                </span>
                                            </td>
                                            <td>
                                                <div class="fw-semibold"><?= e_($mat['title']) ?></div>
                                                <?php if ($mat['type'] === 'pdf'): ?>
                                                    <a href="<?= e_(BASE_URL) ?>/includes/file_serve.php?material_id=<?= (int)$mat['id'] ?>"
                                                       target="_blank" class="small text-decoration-none">
                                                        <i class="bi bi-box-arrow-up-right me-1"></i>Preview Protected PDF
                                                    </a>
                                                <?php elseif ($mat['type'] === 'video_link' || $mat['type'] === 'link'): ?>
                                                    <a href="<?= e_($mat['url']) ?>" target="_blank" rel="noopener noreferrer"
                                                       class="small text-muted text-truncate d-inline-block" style="max-width: 340px;">
                                                        <?= e_($mat['url']) ?>
                                                    </a>
                                                <?php elseif ($mat['type'] === 'note'): ?>
                                                    <div class="small text-muted text-truncate" style="max-width: 340px;">
                                                        <?= e_($mat['url']) ?>
                                                    </div>
                                                <?php endif; ?>
                                            </td>
                                            <td class="text-end pe-3">
                                                <button type="button"
                                                        class="btn btn-sm btn-outline-danger delete-mat-btn"
                                                        data-id="<?= (int)$mat['id'] ?>"
                                                        data-title="<?= e_($mat['title']) ?>">
                                                    <i class="bi bi-trash"></i> Delete
                                                </button>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>

                        <div class="p-3 bg-light border-top text-end">
                            <button type="submit" class="btn btn-sm btn-primary">
                                <i class="bi bi-sort-numeric-down me-1"></i> Save Sort Order
                            </button>
                        </div>
                    </form>

                    <form method="POST" action="" id="deleteMaterialForm" class="d-none">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="delete_material">
                        <input type="hidden" name="material_id" id="deleteMaterialId" value="">
                    </form>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const typeSelect = document.getElementById('type');
    const fieldPdf   = document.getElementById('field_pdf');
    const fieldUrl   = document.getElementById('field_url');
    const fieldNote  = document.getElementById('field_note');

    function syncMaterialFields() {
        const val = typeSelect.value;
        fieldPdf.classList.toggle('d-none', val !== 'pdf');
        fieldUrl.classList.toggle('d-none', val !== 'video_link' && val !== 'link');
        fieldNote.classList.toggle('d-none', val !== 'note');
    }

    typeSelect.addEventListener('change', syncMaterialFields);
    syncMaterialFields();

    const deleteForm = document.getElementById('deleteMaterialForm');
    const deleteIdInput = document.getElementById('deleteMaterialId');
    document.querySelectorAll('.delete-mat-btn').forEach(btn => {
        btn.addEventListener('click', function () {
            const id = this.getAttribute('data-id');
            const title = this.getAttribute('data-title');
            if (confirm('Delete material "' + title + '"? This action cannot be undone.')) {
                deleteIdInput.value = id;
                deleteForm.submit();
            }
        });
    });
});
</script>

<?php require_once dirname(__DIR__) . '/includes/layout/footer.php'; ?>