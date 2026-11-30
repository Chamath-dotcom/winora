<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/auth.php';

$rawToken = trim((string)($_GET['token'] ?? $_POST['token'] ?? ''));
$errors = [];
$resetRecord = null;

if ($rawToken !== '' && ctype_xdigit($rawToken)) {
    $tokenHash = hash('sha256', $rawToken);
    $stmt = db()->prepare(
        "SELECT pr.id AS reset_id, pr.user_id, u.email, u.status
         FROM password_resets pr
         INNER JOIN users u ON u.id = pr.user_id
         WHERE pr.token_hash = :hash
           AND pr.used_at IS NULL
           AND pr.expires_at > NOW()
           AND u.status = 'active'
         LIMIT 1"
    );
    $stmt->execute([':hash' => $tokenHash]);
    $resetRecord = $stmt->fetch();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $resetRecord) {
    if (!csrf_verify()) {
        $errors[] = 'Invalid security token. Please refresh and try again.';
    } else {
        $password = (string)($_POST['password'] ?? '');
        $confirm  = (string)($_POST['confirm_password'] ?? '');

        if (strlen($password) < 8) {
            $errors[] = 'New password must be at least 8 characters long.';
        }
        if ($password !== $confirm) {
            $errors[] = 'Password confirmation does not match.';
        }

        if (empty($errors)) {
            $pdo = db();
            try {
                $pdo->beginTransaction();

                $newHash = password_hash($password, PASSWORD_DEFAULT);

                // Update password and clear must_change_pw flag if set
                $updUser = $pdo->prepare('UPDATE users SET password_hash = :hash, must_change_pw = 0 WHERE id = :uid');
                $updUser->execute([
                    ':hash' => $newHash,
                    ':uid'  => (int)$resetRecord['user_id'],
                ]);

                // Mark reset token as used
                $updReset = $pdo->prepare('UPDATE password_resets SET used_at = NOW() WHERE id = :rid');
                $updReset->execute([':rid' => (int)$resetRecord['reset_id']]);

                $pdo->commit();

                audit_log('password_reset_completed', 'users', (int)$resetRecord['user_id']);
                set_flash('success', 'Your password has been reset. Please sign in with your new password.');
                redirect('/auth/login.php');
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                $errors[] = 'An error occurred while resetting your password. Please try again.';
            }
        }
    }
}

$pageTitle  = 'Reset Password';
$layoutRole = 'public';
require_once dirname(__DIR__) . '/includes/layout/header.php';
?>

<div class="row justify-content-center my-4">
    <div class="col-md-6 col-lg-4">
        <div class="card shadow-sm border-0">
            <div class="card-body p-4">
                <h4 class="fw-bold mb-3">Reset Password</h4>

                <?php if (!$resetRecord): ?>
                    <div class="alert alert-danger small">
                        This password reset link is invalid or has expired. Please request a new reset link.
                    </div>
                    <a href="<?= e_(BASE_URL) ?>/auth/forgot_password.php" class="btn btn-primary w-100">Request New Link</a>
                <?php else: ?>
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
                        <input type="hidden" name="token" value="<?= e_($rawToken) ?>">

                        <div class="mb-3">
                            <label for="password" class="form-label">New Password (min 8 chars)</label>
                            <input type="password" class="form-control" id="password" name="password" required autofocus>
                        </div>

                        <div class="mb-4">
                            <label for="confirm_password" class="form-label">Confirm New Password</label>
                            <input type="password" class="form-control" id="confirm_password" name="confirm_password" required>
                        </div>

                        <button type="submit" class="btn btn-primary w-100">Update Password</button>
                    </form>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<?php require_once dirname(__DIR__) . '/includes/layout/footer.php'; ?>