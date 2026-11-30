<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/auth.php';

// Redirect already logged-in users
$existingUser = current_user();
if ($existingUser) {
    redirect(get_post_login_redirect($existingUser));
}

$errors = [];
$emailInput = '';
$maxAttempts = 5;
$lockoutMinutes = 10;

/**
 * Count recent failed login attempts for this IP or Email within the lockout window
 */
function count_recent_failed_attempts(string $ip, string $email, int $minutes): int
{
    $sql = 'SELECT COUNT(*) FROM login_attempts 
            WHERE attempted_at >= DATE_SUB(NOW(), INTERVAL :mins MINUTE)
              AND (ip_address = :ip OR email = :email)';
    $stmt = db()->prepare($sql);
    $stmt->bindValue(':mins', $minutes, PDO::PARAM_INT);
    $stmt->bindValue(':ip', $ip, PDO::PARAM_STR);
    $stmt->bindValue(':email', $email, PDO::PARAM_STR);
    $stmt->execute();
    return (int)$stmt->fetchColumn();
}

/**
 * Record a failed login attempt and prune records older than 24 hours
 */
function record_failed_attempt(string $ip, string $email): void
{
    $stmt = db()->prepare('INSERT INTO login_attempts (email, ip_address, attempted_at) VALUES (:email, :ip, NOW())');
    $stmt->execute([
        ':email' => mb_substr($email, 0, 191),
        ':ip'    => mb_substr($ip, 0, 45),
    ]);

    // Periodic cleanup of stale records
    db()->exec('DELETE FROM login_attempts WHERE attempted_at < DATE_SUB(NOW(), INTERVAL 24 HOUR)');
}

/**
 * Clear failed attempts after a successful login
 */
function clear_failed_attempts(string $ip, string $email): void
{
    $stmt = db()->prepare('DELETE FROM login_attempts WHERE ip_address = :ip OR email = :email');
    $stmt->execute([
        ':ip'    => $ip,
        ':email' => $email,
    ]);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify()) {
        $errors[] = 'Invalid security token. Please refresh the page and try again.';
    } else {
        $emailInput = strtolower(trim((string)($_POST['email'] ?? '')));
        $password   = (string)($_POST['password'] ?? '');
        $clientIp   = (string)($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');

        if (!filter_var($emailInput, FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Please enter a valid email address.';
        }
        if ($password === '') {
            $errors[] = 'Password is required.';
        }

        if (empty($errors)) {
            $failedCount = count_recent_failed_attempts($clientIp, $emailInput, $lockoutMinutes);

            if ($failedCount >= $maxAttempts) {
                $errors[] = "Too many failed login attempts. Please try again in {$lockoutMinutes} minutes.";
            } else {
                $user = login_user($emailInput, $password);

                if ($user !== false) {
                    clear_failed_attempts($clientIp, $emailInput);
                    redirect(get_post_login_redirect($user));
                } else {
                    record_failed_attempt($clientIp, $emailInput);
                    $remaining = max(0, $maxAttempts - ($failedCount + 1));
                    if ($remaining === 0) {
                        $errors[] = "Invalid email or password. Account/IP locked for {$lockoutMinutes} minutes due to multiple failed attempts.";
                    } else {
                        $errors[] = 'Invalid email or password.';
                    }
                }
            }
        }
    }
}

$pageTitle  = 'Sign In';
$layoutRole = 'public';
require_once dirname(__DIR__) . '/includes/layout/header.php';
?>

<div class="row justify-content-center my-4">
    <div class="col-md-6 col-lg-4">
        <div class="card shadow-sm border-0">
            <div class="card-body p-4">
                <div class="text-center mb-4">
                    <i class="bi bi-mortarboard-fill text-primary fs-1"></i>
                    <h4 class="fw-bold mt-2 mb-1">Welcome Back</h4>
                    <p class="text-muted small">Sign in to your <?= e_(APP_NAME) ?> account</p>
                </div>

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
                        <label for="email" class="form-label">Email Address</label>
                        <input type="email" class="form-control" id="email" name="email" value="<?= e_($emailInput) ?>" required autofocus>
                    </div>

                    <div class="mb-3">
                        <div class="d-flex justify-content-between align-items-center">
                            <label for="password" class="form-label">Password</label>
                            <a href="<?= e_(BASE_URL) ?>/auth/forgot_password.php" class="small text-decoration-none">Forgot password?</a>
                        </div>
                        <input type="password" class="form-control" id="password" name="password" required>
                    </div>

                    <button type="submit" class="btn btn-primary w-100 py-2 fw-semibold">Sign In</button>
                </form>

                <hr class="my-4">
                <p class="text-center small text-muted mb-0">
                    Don't have an account? <a href="<?= e_(BASE_URL) ?>/auth/register.php" class="text-decoration-none fw-semibold">Create an account</a>
                </p>
            </div>
        </div>
    </div>
</div>

<?php require_once dirname(__DIR__) . '/includes/layout/footer.php'; ?>