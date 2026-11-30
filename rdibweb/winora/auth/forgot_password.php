<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/auth.php';

$errors = [];
$submitted = false;
$emailInput = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify()) {
        $errors[] = 'Invalid security token. Please refresh and try again.';
    } else {
        $emailInput = strtolower(trim((string)($_POST['email'] ?? '')));

        if (!filter_var($emailInput, FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Please enter a valid email address.';
        } else {
            // Always show the same generic message to prevent email enumeration
            $submitted = true;

            $stmt = db()->prepare("SELECT id, full_name, email FROM users WHERE email = :email AND status = 'active' LIMIT 1");
            $stmt->execute([':email' => $emailInput]);
            $user = $stmt->fetch();

            if ($user) {
                // Invalidate any previous unused reset tokens for this user
                $invStmt = db()->prepare('UPDATE password_resets SET used_at = NOW() WHERE user_id = :uid AND used_at IS NULL');
                $invStmt->execute([':uid' => (int)$user['id']]);

                // Generate raw token for URL and SHA-256 hash for DB storage
                $rawToken  = bin2hex(random_bytes(32));
                $tokenHash = hash('sha256', $rawToken);

                $insStmt = db()->prepare(
                    'INSERT INTO password_resets (user_id, token_hash, expires_at, created_at)
                     VALUES (:uid, :hash, DATE_ADD(NOW(), INTERVAL 1 HOUR), NOW())'
                );
                $insStmt->execute([
                    ':uid'  => (int)$user['id'],
                    ':hash' => $tokenHash,
                ]);

                $resetLink = BASE_URL . '/auth/reset_password.php?token=' . urlencode($rawToken);

                // Send via mailer.php once Module 3+ is loaded; fallback to PHP mail()
                $mailerFile = dirname(__DIR__) . '/includes/mailer.php';
                if (is_file($mailerFile)) {
                    require_once $mailerFile;
                }

                $subject = APP_NAME . ' - Password Reset Request';
                $bodyText = "Hello {$user['full_name']},\n\n"
                          . "We received a request to reset your password. Click the link below within 1 hour:\n"
                          . "{$resetLink}\n\n"
                          . "If you did not request this, you can safely ignore this email.";

                if (function_exists('send_platform_mail')) {
                    send_platform_mail($user['email'], $user['full_name'], $subject, nl2br(e_($bodyText)));
                } else {
                    $headers = 'From: ' . MAIL_FROM_NAME . ' <' . MAIL_FROM_EMAIL . ">\r\n"
                             . "Content-Type: text/plain; charset=UTF-8\r\n";
                    @mail($user['email'], $subject, $bodyText, $headers);
                }

                audit_log('password_reset_requested', 'users', (int)$user['id']);
            }
        }
    }
}

$pageTitle  = 'Forgot Password';
$layoutRole = 'public';
require_once dirname(__DIR__) . '/includes/layout/header.php';
?>

<div class="row justify-content-center my-4">
    <div class="col-md-6 col-lg-4">
        <div class="card shadow-sm border-0">
            <div class="card-body p-4">
                <h4 class="fw-bold mb-2">Forgot Password</h4>
                <p class="text-muted small mb-4">Enter your registered email address and we will send you a link to reset your password.</p>

                <?php if (!empty($errors)): ?>
                    <div class="alert alert-danger py-2 small">
                        <ul class="mb-0 ps-3">
                            <?php foreach ($errors as $error): ?>
                                <li><?= e_($error) ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                <?php endif; ?>

                <?php if ($submitted): ?>
                    <div class="alert alert-success small">
                        If an active account exists for <strong><?= e_($emailInput) ?></strong>, a password reset link has been sent. Please check your inbox and spam folder.
                    </div>
                    <a href="<?= e_(BASE_URL) ?>/auth/login.php" class="btn btn-outline-primary w-100">Back to Sign In</a>
                <?php else: ?>
                    <form method="POST" action="" novalidate>
                        <?= csrf_field() ?>
                        <div class="mb-3">
                            <label for="email" class="form-label">Email Address</label>
                            <input type="email" class="form-control" id="email" name="email" value="<?= e_($emailInput) ?>" required autofocus>
                        </div>
                        <button type="submit" class="btn btn-primary w-100">Send Reset Link</button>
                    </form>
                    <div class="text-center mt-3">
                        <a href="<?= e_(BASE_URL) ?>/auth/login.php" class="small text-decoration-none">&larr; Back to Sign In</a>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<?php require_once dirname(__DIR__) . '/includes/layout/footer.php'; ?>