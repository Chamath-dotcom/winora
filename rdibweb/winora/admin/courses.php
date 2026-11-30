<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/auth.php';

// Enforce super_admin or staff with 'courses.manage' permission
$currentUser = require_permission('courses.manage');
$pdo = db();

// Handle POST actions: Toggle Status or Delete Course
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();

    // 1. Quick active/inactive status toggle
    if (isset($_POST['toggle_course_id'])) {
        $courseId = (int)$_POST['toggle_course_id'];

        $stmt = $pdo->prepare('SELECT `id`, `title`, `is_active` FROM `courses` WHERE `id` = :id LIMIT 1');
        $stmt->execute([':id' => $courseId]);
        $course = $stmt->fetch();

        if ($course) {
            $oldActive = (int)$course['is_active'];
            $newActive = $oldActive === 1 ? 0 : 1;

            $upd = $pdo->prepare('UPDATE `courses` SET `is_active` = :active, `updated_at` = NOW() WHERE `id` = :id');
            $upd->execute([
                ':active' => $newActive,
                ':id'     => $courseId,
            ]);

            audit_log('course_status_toggled', 'courses', $courseId, [
                'title' => $course['title'],
                'old'   => ['is_active' => $oldActive],
                'new'   => ['is_active' => $newActive],
            ]);

            set_flash('success', "Course \"{$course['title']}\" is now " . ($newActive === 1 ? 'Active' : 'Inactive') . '.');
        } else {
            set_flash('danger', 'Course not found.');
        }

        redirect('/admin/courses.php');
    }

    // 2. Delete Course (with enrollment safety check & file cleanup)
    if (isset($_POST['delete_course_id'])) {
        $courseId = (int)$_POST['delete_course_id'];

        $stmt = $pdo->prepare('SELECT * FROM `courses` WHERE `id` = :id LIMIT 1');
        $stmt->execute([':id' => $courseId]);
        $course = $stmt->fetch();

        if (!$course) {
            set_flash('danger', 'Course not found.');
            redirect('/admin/courses.php');
        }

        // Check if any enrollments exist for this course
        $enrCheck = $pdo->prepare('SELECT COUNT(*) FROM `enrollments` WHERE `course_id` = :cid');
        $enrCheck->execute([':cid' => $courseId]);
        $enrollmentCount = (int)$enrCheck->fetchColumn();

        if ($enrollmentCount > 0) {
            set_flash(
                'danger',
                "Cannot delete \"{$course['title']}\" because {$enrollmentCount} student enrollment(s) exist for it. Please mark it as Inactive instead."
            );
            redirect('/admin/courses.php');
        }

        try {
            $pdo->beginTransaction();

            // Fetch attached material files to delete from disk
            $matStmt = $pdo->prepare('SELECT `file_path` FROM `course_materials` WHERE `course_id` = :cid AND `file_path` IS NOT NULL');
            $matStmt->execute([':cid' => $courseId]);
            $materialFiles = $matStmt->fetchAll(PDO::FETCH_COLUMN);

            // Delete course materials and course record
            $pdo->prepare('DELETE FROM `course_materials` WHERE `course_id` = :cid')->execute([':cid' => $courseId]);
            $pdo->prepare('DELETE FROM `courses` WHERE `id` = :id')->execute([':id' => $courseId]);

            audit_log('course_deleted', 'courses', $courseId, [
                'title'       => $course['title'],
                'slug'        => $course['slug'],
                'fee'         => $course['fee'],
                'course_type' => $course['course_type'] ?? 'main',
            ]);

            $pdo->commit();

            // Remove physical files after DB commit succeeds
            if (!empty($course['thumbnail'])) {
                $thumbPath = PUBLIC_UPLOAD_PATH . '/' . basename((string)$course['thumbnail']);
                if (is_file($thumbPath)) {
                    @unlink($thumbPath);
                }
            }

            foreach ($materialFiles as $relPath) {
                $fullMatPath = UPLOAD_BASE_PATH . '/' . ltrim((string)$relPath, '/');
                if (is_file($fullMatPath)) {
                    @unlink($fullMatPath);
                }
            }

            set_flash('success', "Course \"{$course['title']}\" and its materials were deleted permanently.");
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('Course delete error: ' . $e->getMessage());
            set_flash('danger', 'Unable to delete course: ' . $e->getMessage());
        }

        redirect('/admin/courses.php');
    }
}

// Fetch all courses with material count and enrollment counts
$sql = "SELECT c.*,
               (SELECT COUNT(*) FROM `course_materials` cm WHERE cm.`course_id` = c.`id`) AS materials_count,
               (SELECT COUNT(*) FROM `enrollments` e WHERE e.`course_id` = c.`id` AND e.`status` IN ('partially_paid', 'paid')) AS students_count,
               (SELECT COUNT(*) FROM `enrollments` e2 WHERE e2.`course_id` = c.`id`) AS total_enrollments
        FROM `courses` c
        ORDER BY c.`created_at` DESC";
$courses = $pdo->query($sql)->fetchAll();

$pageTitle  = 'Manage Courses';
$layoutRole = 'admin';
require_once dirname(__DIR__) . '/includes/layout/header.php';
?>

<div class="d-flex flex-column flex-sm-row justify-content-between align-items-sm-center gap-2 mb-4">
    <div>
        <h3 class="fw-bold mb-1">Courses</h3>
        <p class="text-muted small mb-0">Create and manage courses, pricing, delivery modes, and learning materials.</p>
    </div>
    <a href="<?= e_(BASE_URL) ?>/admin/course_form.php" class="btn btn-primary">
        <i class="bi bi-plus-circle me-1"></i> Create Course
    </a>
</div>

<div class="card shadow-sm border-0">
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th class="ps-3" style="width: 75px;">Thumb</th>
                        <th>Title &amp; Category</th>
                        <th>Delivery</th>
                        <th>Duration</th>
                        <th>Course Fee</th>
                        <th>Materials</th>
                        <th>Enrolled</th>
                        <th>Status</th>
                        <th class="text-end pe-3">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($courses)): ?>
                        <tr>
                            <td colspan="9" class="text-center text-muted py-4">No courses created yet. Click "Create Course" to add your first course.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($courses as $course): ?>
                            <?php
                            $courseType = $course['course_type'] ?? 'main';
                            $totalEnr   = (int)($course['total_enrollments'] ?? 0);
                            ?>
                            <tr>
                                <td class="ps-3">
                                    <?php if (!empty($course['thumbnail'])): ?>
                                        <img src="<?= e_(PUBLIC_UPLOAD_URL . '/' . basename($course['thumbnail'])) ?>"
                                             alt="<?= e_($course['title']) ?>"
                                             class="rounded border object-fit-cover"
                                             style="width: 56px; height: 40px;">
                                    <?php else: ?>
                                        <div class="bg-light border rounded d-flex align-items-center justify-content-center text-muted"
                                             style="width: 56px; height: 40px;">
                                            <i class="bi bi-image"></i>
                                        </div>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <div class="fw-semibold">
                                        <?= e_($course['title']) ?>
                                        <?php if ($courseType === 'additional'): ?>
                                            <span class="badge bg-warning-subtle text-dark border border-warning-subtle ms-1">Additional (Direct Only)</span>
                                        <?php else: ?>
                                            <span class="badge bg-primary-subtle text-primary border border-primary-subtle ms-1">Main Course</span>
                                        <?php endif; ?>
                                    </div>
                                    <div class="small text-muted font-monospace">/<?= e_($course['slug']) ?></div>
                                </td>
                                <td>
                                    <?php
                                    $deliveryBadges = [
                                        'online'   => ['bg-primary', 'Online'],
                                        'physical' => ['bg-info text-dark', 'Physical'],
                                        'both'     => ['bg-dark', 'Online & Physical'],
                                    ];
                                    [$badgeClass, $badgeText] = $deliveryBadges[$course['delivery']] ?? ['bg-secondary', ucfirst((string)$course['delivery'])];
                                    ?>
                                    <span class="badge <?= e_($badgeClass) ?>"><?= e_($badgeText) ?></span>
                                </td>
                                <td class="small"><?= e_($course['duration_text'] ?: '—') ?></td>
                                <td class="fw-semibold"><?= e_(format_lkr($course['fee'])) ?></td>
                                <td>
                                    <a href="<?= e_(BASE_URL) ?>/admin/course_materials.php?course_id=<?= (int)$course['id'] ?>"
                                       class="btn btn-sm btn-outline-secondary">
                                        <i class="bi bi-folder2-open me-1"></i> <?= (int)$course['materials_count'] ?> items
                                    </a>
                                </td>
                                <td>
                                    <span class="badge bg-light text-dark border"><?= (int)$course['students_count'] ?> students</span>
                                </td>
                                <td>
                                    <?php if ((int)$course['is_active'] === 1): ?>
                                        <span class="badge bg-success">Active</span>
                                    <?php else: ?>
                                        <span class="badge bg-secondary">Inactive</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-end pe-3">
                                    <div class="btn-group btn-group-sm">
                                        <a href="<?= e_(BASE_URL) ?>/admin/course_materials.php?course_id=<?= (int)$course['id'] ?>"
                                           class="btn btn-outline-info" title="Manage Materials">
                                            <i class="bi bi-collection-play"></i> Materials
                                        </a>
                                        <a href="<?= e_(BASE_URL) ?>/admin/course_form.php?id=<?= (int)$course['id'] ?>"
                                           class="btn btn-outline-primary" title="Edit Course">
                                            <i class="bi bi-pencil-square"></i> Edit
                                        </a>
                                        <form method="POST" action="" class="d-inline">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="toggle_course_id" value="<?= (int)$course['id'] ?>">
                                            <button type="submit"
                                                    class="btn btn-outline-<?= (int)$course['is_active'] === 1 ? 'warning' : 'success' ?>"
                                                    title="<?= (int)$course['is_active'] === 1 ? 'Deactivate Course' : 'Activate Course' ?>">
                                                <i class="bi bi-<?= (int)$course['is_active'] === 1 ? 'eye-slash' : 'eye' ?>"></i>
                                            </button>
                                        </form>
                                        <button type="button"
                                                class="btn btn-outline-danger delete-course-btn"
                                                data-id="<?= (int)$course['id'] ?>"
                                                data-title="<?= e_($course['title']) ?>"
                                                data-enrollments="<?= $totalEnr ?>"
                                                title="Delete Course">
                                            <i class="bi bi-trash"></i>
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

<!-- Hidden Form for Course Deletion -->
<form method="POST" action="" id="deleteCourseForm" class="d-none">
    <?= csrf_field() ?>
    <input type="hidden" name="delete_course_id" id="deleteCourseId" value="">
</form>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const deleteForm = document.getElementById('deleteCourseForm');
    const deleteInput = document.getElementById('deleteCourseId');

    document.querySelectorAll('.delete-course-btn').forEach(btn => {
        btn.addEventListener('click', function () {
            const id = this.getAttribute('data-id');
            const title = this.getAttribute('data-title');
            const enrollments = parseInt(this.getAttribute('data-enrollments') || '0', 10);

            if (enrollments > 0) {
                alert('Cannot delete "' + title + '" because it already has ' + enrollments + ' student enrollment(s). Deactivate it instead.');
                return;
            }

            if (confirm('Are you sure you want to permanently delete the course "' + title + '" and all its attached materials? This cannot be undone.')) {
                deleteInput.value = id;
                deleteForm.submit();
            }
        });
    });
});
</script>

<?php require_once dirname(__DIR__) . '/includes/layout/footer.php'; ?>