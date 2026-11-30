<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/functions.php';

$pdo = db();
$messages = [];
$errors   = [];

// Default credentials to create
$adminEmail    = 'admin@winora.lk';
$adminPassword = 'Admin@1234';

$advisorEmail    = 'advisor@winora.lk';
$advisorPassword = 'Advisor@1234';

try {
    $pdo->beginTransaction();

    // 1. Check or Create Super Admin
    $stmt = $pdo->prepare('SELECT `id`, `path` FROM `users` WHERE `email` = :email LIMIT 1');
    $stmt->execute([':email' => $adminEmail]);
    $existingAdmin = $stmt->fetch();

    if ($existingAdmin) {
        $adminId = (int)$existingAdmin['id'];
        $messages[] = "Super Admin already exists (ID #{$adminId} - {$adminEmail}).";
    } else {
        $insAdmin = $pdo->prepare(
            "INSERT INTO `users` (
                `role`, `is_advisor`, `sponsor_id`, `path`, `depth`,
                `full_name`, `email`, `phone`, `password_hash`,
                `must_change_pw`, `status`, `created_at`
             ) VALUES (
                'super_admin', 1, NULL, '/', 0,
                'Winora Super Admin', :email, '0770000001', :hash,
                0, 'active', NOW()
             )"
        );
        $insAdmin->execute([
            ':email' => $adminEmail,
            ':hash'  => password_hash($adminPassword, PASSWORD_DEFAULT),
        ]);

        $adminId = (int)$pdo->lastInsertId();
        $pdo->prepare('UPDATE `users` SET `path` = :path WHERE `id` = :id')
            ->execute([':path' => "/{$adminId}/", ':id' => $adminId]);

        $messages[] = "Super Admin created successfully (ID #{$adminId}).";
    }

    // 2. Check or Create Advisor under Super Admin
    $stmtAdv = $pdo->prepare('SELECT `id` FROM `users` WHERE `email` = :email LIMIT 1');
    $stmtAdv->execute([':email' => $advisorEmail]);
    $existingAdvisor = $stmtAdv->fetch();

    if ($existingAdvisor) {
        $advisorId = (int)$existingAdvisor['id'];
        $messages[] = "Advisor already exists (ID #{$advisorId} - {$advisorEmail}).";
    } else {
        $insAdv = $pdo->prepare(
            "INSERT INTO `users` (
                `role`, `is_advisor`, `sponsor_id`, `path`, `depth`,
                `full_name`, `email`, `phone`, `nic`, `address`, `password_hash`,
                `must_change_pw`, `status`, `promoted_by`, `promoted_at`, `created_by`, `created_at`
             ) VALUES (
                'member', 1, :sponsor_id, '/', 1,
                'Kasun Perera', :email, '0770000002', '951234567V', 'Colombo, Sri Lanka', :hash,
                0, 'active', :promoted_by, NOW(), :created_by, NOW()
             )"
        );
        $insAdv->execute([
            ':sponsor_id'  => $adminId,
            ':email'       => $advisorEmail,
            ':hash'        => password_hash($advisorPassword, PASSWORD_DEFAULT),
            ':promoted_by' => $adminId,
            ':created_by'  => $adminId,
        ]);

        $advisorId = (int)$pdo->lastInsertId();
        $pdo->prepare('UPDATE `users` SET `path` = :path WHERE `id` = :id')
            ->execute([':path' => "/{$adminId}/{$advisorId}/", ':id' => $advisorId]);

        $messages[] = "Advisor created successfully (ID #{$advisorId}).";
    }

    $pdo->commit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    $errors[] = 'Error: ' . $e->getMessage();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Winora Account Seeder</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light py-5">
<div class="container" style="max-width: 600px;">
    <div class="alert alert-danger fw-bold">
        WARNING: Delete <code>setup_accounts.php</code> immediately after running this!
    </div>

    <div class="card shadow-sm border-0">
        <div class="card-header bg-dark text-white fw-bold">Account Creation Status</div>
        <div class="card-body">
            <?php if (!empty($errors)): ?>
                <div class="alert alert-danger"><?= e_(implode(' | ', $errors)) ?></div>
            <?php else: ?>
                <?php foreach ($messages as $msg): ?>
                    <div class="alert alert-success py-2"><?= e_($msg) ?></div>
                <?php endforeach; ?>

                <table class="table table-bordered small mt-3">
                    <thead class="table-light">
                        <tr>
                            <th>Role</th>
                            <th>Email</th>
                            <th>Password</th>
                            <th>Redirects To</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr>
                            <td><span class="badge bg-dark">Super Admin</span></td>
                            <td><code><?= e_($adminEmail) ?></code></td>
                            <td><code><?= e_($adminPassword) ?></code></td>
                            <td><code>/admin/dashboard.php</code></td>
                        </tr>
                        <tr>
                            <td><span class="badge bg-primary">Advisor</span></td>
                            <td><code><?= e_($advisorEmail) ?></code></td>
                            <td><code><?= e_($advisorPassword) ?></code></td>
                            <td><code>/advisor/dashboard.php</code></td>
                        </tr>
                    </tbody>
                </table>

                <a href="<?= e_(BASE_URL) ?>/auth/login.php" class="btn btn-primary w-100">Go to Login Page</a>
            <?php endif; ?>
        </div>
    </div>
</div>
</body>
</html>