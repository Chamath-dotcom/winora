<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/auth.php';

// Allow access even when must_change_pw = 1
$user = require_login(true);
$forcedChange = !empty($user['must_change_pw']) && (int)$user['must_change_pw'] === 1;
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify()) {
        $errors[] = 'Invalid security token. Please refresh and try again.';
    } else {
        $currentPassword = (string)($_POST['current_password'] ?? '');
        $newPassword     = (string)($_POST['new_password'] ?? '');
        $confirmPassword = (string)($_POST['confirm_password'] ?? '');

        if (!password_verify($currentPassword, (string)$user['password_hash'])) {
            $errors[] = 'Your current password is incorrect.';
        }
        if (strlen($newPassword) < 8) {
            $errors[] = 'New password must be at least 8 characters long.';
        }
        if ($newPassword === $currentPassword) {
            $errors[] = 'New password must be different from your current password.';
        }
        if ($newPassword !== $confirmPassword) {
            $errors[] = 'New password and confirmation do not match.';
        }

        if (empty($errors)) {
            $newHash = password_hash($newPassword, PASSWORD_DEFAULT);
            $stmt = db()->prepare('UPDATE users SET password_hash = :hash, must_change_pw = 0 WHERE id = :id');
            $stmt->execute([
                ':hash' => $newHash,
                ':id'   => (int)$user['id'],
            ]);

            session_regenerate_id(true);
            audit_log('password_changed', 'users', (int)$user['id']);

            // Refresh user record so must_change_pw = 0 is reflected in redirect logic
            $updatedUser = current_user(true);
            set_flash('success', 'Your password has been updated successfully.');
            redirect(get_post_login_redirect($updatedUser));
        }
    }
}

// Determine appropriate sidebar layout if not forced
if ($forcedChange) {
    $layoutRole = 'public';
} elseif (in_array($user['role'], ['super_admin', 'staff'], true)) {
    $layoutRole = 'admin';
} elseif ((int)$user['is_advisor'] === 1) {
    $layoutRole = 'advisor';
} else {
    $layoutRole = 'student';
}

$pageTitle = 'Change Password';
require_once dirname(__DIR__) . '/includes/layout/header.php';
?>

<div class="row justify-content-center my-3">
    <div class="col-md-7 col-lg-5">
        <?php if ($forcedChange): ?>
            <div class="alert alert-warning shadow-sm">
                <i class="bi bi-exclamation-triangle-fill me-2"></i>
                <strong>Action Required:</strong> Please set a new password to activate full access to your account.
            </div>
        <?php endif; ?>

        <div class="card shadow-sm border-0">
            <div class="card-header bg-white py-3">
                <h5 class="mb-0 fw-bold">Change Password</h5>
            </div>
            <div class="card-body p-4">
                <?php if (!empty($errors)): ?>
                    <div class="alert alert-danger py-2 small">
                        <ul class="mb-0 ps-3">
                            <?php foreach ($errors as $error): ?>
                                <li><?= e_($error) ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                <?php endif; ?>

                <form method="POST" action="" novalidate>
                    <?= csrf_field() ?>

                    <div class="mb-3">
                        <label for="current_password" class="form-label">Current Password</label>
                        <input type="password" class="form-control" id="current_password" name="current_password" required autofocus>
                    </div>

                    <div class="mb-3">
                        <label for="new_password" class="form-label">New Password (min 8 characters)</label>
                        <input type="password" class="form-control" id="new_password" name="new_password" required>
                    </div>

                    <div class="mb-4">
                        <label for="confirm_password" class="form-label">Confirm New Password</label>
                        <input type="password" class="form-control" id="confirm_password" name="confirm_password" required>
                    </div>

                    <div class="d-flex gap-2">
                        <button type="submit" class="btn btn-primary">Save New Password</button>
                        <?php if (!$forcedChange): ?>
                            <a href="<?= e_(BASE_URL . get_post_login_redirect($user)) ?>" class="btn btn-outline-secondary">Cancel</a>
                        <?php else: ?>
                            <a href="<?= e_(BASE_URL) ?>/auth/logout.php" class="btn btn-outline-danger ms-auto">Logout</a>
                        <?php endif; ?>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<?php require_once dirname(__DIR__) . '/includes/layout/footer.php'; ?>