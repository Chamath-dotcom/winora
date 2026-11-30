<?php
declare(strict_types=1);

require_once __DIR__ . '/auth.php';

$user = require_login();
$pdo  = db();

$materialId = isset($_GET['material_id']) ? (int)$_GET['material_id'] : 0;
if ($materialId <= 0) {
    http_response_code(400);
    exit('Invalid material request.');
}

$stmt = $pdo->prepare(
    "SELECT `id`, `course_id`, `title`, `type`, `file_path`
     FROM `course_materials`
     WHERE `id` = :id AND `type` = 'pdf'
     LIMIT 1"
);
$stmt->execute([':id' => $materialId]);
$material = $stmt->fetch();

if (!$material || empty($material['file_path'])) {
    http_response_code(404);
    exit('Requested file not found.');
}

$authorized = false;

if (in_array($user['role'], ['super_admin', 'staff'], true) && has_permission('courses.manage')) {
    $authorized = true;
} else {
    $enrStmt = $pdo->prepare(
        "SELECT `id`
         FROM `enrollments`
         WHERE `student_id` = :uid
           AND `course_id` = :cid
           AND `status` IN ('partially_paid', 'paid')
         LIMIT 1"
    );
    $enrStmt->execute([
        ':uid' => (int)$user['id'],
        ':cid' => (int)$material['course_id'],
    ]);
    if ($enrStmt->fetch()) {
        $authorized = true;
    }
}

if (!$authorized) {
    http_response_code(403);
    exit('Access denied. You are not authorized to view this course material.');
}

$safeFilename = basename((string)$material['file_path']);
$fullPath     = UPLOAD_BASE_PATH . '/materials/' . $safeFilename;

if (!is_file($fullPath) || !is_readable($fullPath)) {
    http_response_code(404);
    exit('File is missing on the server.');
}

$downloadName = preg_replace('/[^a-zA-Z0-9_\-. ]/', '_', (string)$material['title']) ?: 'document';
if (!str_ends_with(strtolower($downloadName), '.pdf')) {
    $downloadName .= '.pdf';
}

while (ob_get_level() > 0) {
    ob_end_clean();
}

header('Content-Type: application/pdf');
header('Content-Disposition: inline; filename="' . $downloadName . '"');
header('Content-Length: ' . (string)filesize($fullPath));
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, max-age=300, must-revalidate');

readfile($fullPath);
exit;