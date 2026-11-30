<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/functions.php';

$pdo = db();
$errors = [];
$success = false;
$superAdminExists = false;

// Check if a super_admin account already exists
try {
    $stmt = $pdo->query("SELECT COUNT(*) FROM users WHERE role = 'super_admin'");
    $superAdminExists = ((int)$stmt->fetchColumn()) > 0;
} catch (PDOException $e) {
    $errors[] = 'Database table `users` not found or inaccessible. Please import your SQL schema first. Error: ' . $e->getMessage();
}

// Handle installation form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$superAdminExists && empty($errors)) {
    if (!csrf_verify()) {
        $errors[] = 'Invalid CSRF token. Please refresh and try again.';
    } else {
        $fullName = trim((string)($_POST['full_name'] ?? ''));
        $email    = trim((string)($_POST['email'] ?? ''));
        $phone    = trim((string)($_POST['phone'] ?? ''));
        $password = (string)($_POST['password'] ?? '');
        $confirm  = (string)($_POST['confirm_password'] ?? '');

        if ($fullName === '' || mb_strlen($fullName) < 2) {
            $errors[] = 'Full name is required (minimum 2 characters).';
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Please enter a valid email address.';
        }
        if (strlen($password) < 8) {
            $errors[] = 'Password must be at least 8 characters long.';
        }
        if ($password !== $confirm) {
            $errors[] = 'Passwords do not match.';
        }

        if (empty($errors)) {
            try {
                $pdo->beginTransaction();

                // Verify email uniqueness
                $checkStmt = $pdo->prepare('SELECT id FROM users WHERE email = :email LIMIT 1');
                $checkStmt->execute([':email' => $email]);
                if ($checkStmt->fetch()) {
                    throw new RuntimeException('An account with this email already exists.');
                }

                $hash = password_hash($password, PASSWORD_DEFAULT);
                $refCode = 'WIN' . strtoupper(bin2hex(random_bytes(3)));

                $insertSql = "INSERT INTO users (
                                full_name, email, phone, password_hash, role, is_advisor,
                                referral_code, sponsor_id, path, status, created_at
                              ) VALUES (
                                :full_name, :email, :phone, :password_hash, 'super_admin', 1,
                                :referral_code, NULL, '/', 'active', NOW()
                              )";
                $insertStmt = $pdo->prepare($insertSql);
                $insertStmt->execute([
                    ':full_name'     => $fullName,
                    ':email'         => $email,
                    ':phone'         => $phone !== '' ? $phone : null,
                    ':password_hash' => $hash,
                    ':referral_code' => $refCode,
                ]);

                $adminId = (int)$pdo->lastInsertId();

                // Set materialized path to /<id>/
                $pathStmt = $pdo->prepare('UPDATE users SET path = :path WHERE id = :id');
                $pathStmt->execute([
                    ':path' => '/' . $adminId . '/',
                    ':id'   => $adminId,
                ]);

                // Ensure secure upload directories exist outside web root
                $dirs = [UPLOAD_BASE_PATH, UPLOAD_RECEIPTS_PATH, UPLOAD_KYC_PATH, UPLOAD_COURSES_PATH, PUBLIC_UPLOAD_PATH];
                foreach ($dirs as $dir) {
                    if (!is_dir($dir)) {
                        @mkdir($dir, 0750, true);
                    }
                }

                $pdo->commit();
                $success = true;
                $superAdminExists = true;
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                $errors[] = 'Installation failed: ' . $e->getMessage();
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Install <?= e_(APP_NAME) ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light">
<div class="container py-5">
    <div class="row justify-content-center">
        <div class="col-md-7 col-lg-6">
            <div class="alert alert-danger border-danger shadow-sm fw-semibold" role="alert">
                SECURITY WARNING: Delete <code>install.php</code> from your server immediately after creating the Super Admin account!
            </div>

            <div class="card shadow-sm border-0">
                <div class="card-header bg-dark text-white py-3">
                    <h4 class="mb-0"><?= e_(APP_NAME) ?> Initial Setup</h4>
                </div>
                <div class="card-body p-4">
                    <?php if (!empty($errors)): ?>
                        <div class="alert alert-danger">
                            <ul class="mb-0">
                                <?php foreach ($errors as $err): ?>
                                    <li><?= e_($err) ?></li>
                                <?php endforeach; ?>
                            </ul>
                        </div>
                    <?php endif; ?>

                    <?php if ($success): ?>
                        <div class="alert alert-success">
                            <h5 class="alert-heading">Super Admin Created Successfully!</h5>
                            <p class="mb-2">Your root administrator account is ready. Please <strong>delete <code>install.php</code> now</strong> before logging in.</p>
                            <a href="<?= e_(BASE_URL) ?>/auth/login.php" class="btn btn-success btn-sm">Proceed to Login</a>
                        </div>
                    <?php elseif ($superAdminExists): ?>
                        <div class="alert alert-warning mb-0">
                            <h5 class="alert-heading">Installation Locked</h5>
                            <p class="mb-2">A Super Admin account already exists in the database. For security reasons, this installer is disabled.</p>
                            <p class="mb-0 fw-bold text-danger">Please delete <code>install.php</code> from your file system immediately.</p>
                        </div>
                    <?php else: ?>
                        <p class="text-muted small mb-4">Create the root <strong>Super Admin</strong> account for Winora.</p>
                        <form method="POST" action="" novalidate>
                            <?= csrf_field() ?>
                            <div class="mb-3">
                                <label for="full_name" class="form-label">Full Name *</label>
                                <input type="text" class="form-control" id="full_name" name="full_name" value="<?= e_($_POST['full_name'] ?? '') ?>" required>
                            </div>
                            <div class="mb-3">
                                <label for="email" class="form-label">Email Address *</label>
                                <input type="email" class="form-control" id="email" name="email" value="<?= e_($_POST['email'] ?? '') ?>" required>
                            </div>
                            <div class="mb-3">
                                <label for="phone" class="form-label">Phone Number</label>
                                <input type="text" class="form-control" id="phone" name="phone" value="<?= e_($_POST['phone'] ?? '') ?>">
                            </div>
                            <div class="mb-3">
                                <label for="password" class="form-label">Password (min 8 characters) *</label>
                                <input type="password" class="form-control" id="password" name="password" required>
                            </div>
                            <div class="mb-4">
                                <label for="confirm_password" class="form-label">Confirm Password *</label>
                                <input type="password" class="form-control" id="confirm_password" name="confirm_password" required>
                            </div>
                            <button type="submit" class="btn btn-primary w-100">Create Super Admin Account</button>
                        </form>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>
</body>
</html>