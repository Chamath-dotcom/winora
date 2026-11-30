<?php
declare(strict_types=1);

require_once __DIR__ . '/functions.php';

/**
 * Retrieve currently logged-in user's fresh database record
 */
function current_user(bool $forceRefresh = false): ?array
{
    static $cachedUser = null;
    static $loaded = false;

    if (empty($_SESSION['user_id'])) {
        return null;
    }

    if (!$loaded || $forceRefresh) {
        $stmt = db()->prepare('SELECT * FROM `users` WHERE `id` = :id LIMIT 1');
        $stmt->execute([':id' => (int)$_SESSION['user_id']]);
        $user = $stmt->fetch();

        if (!$user || ($user['status'] ?? 'active') !== 'active') {
            logout_user();
            return null;
        }

        $_SESSION['user_name']  = $user['full_name'];
        $_SESSION['user_role']  = $user['role'];
        $_SESSION['is_advisor'] = (int)$user['is_advisor'];

        $cachedUser = $user;
        $loaded = true;
    }

    return $cachedUser;
}

/**
 * Authenticate a user by email and password
 */
function login_user(string $email, string $password): array|false
{
    $stmt = db()->prepare('SELECT * FROM `users` WHERE `email` = :email LIMIT 1');
    $stmt->execute([':email' => trim($email)]);
    $user = $stmt->fetch();

    if (!$user || !password_verify($password, (string)$user['password_hash'])) {
        return false;
    }

    if (($user['status'] ?? 'active') !== 'active') {
        return false;
    }

    if (password_needs_rehash((string)$user['password_hash'], PASSWORD_DEFAULT)) {
        $newHash = password_hash($password, PASSWORD_DEFAULT);
        $upd = db()->prepare('UPDATE `users` SET `password_hash` = :hash WHERE `id` = :id');
        $upd->execute([':hash' => $newHash, ':id' => $user['id']]);
    }

    session_regenerate_id(true);

    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    $_SESSION['user_id']    = (int)$user['id'];
    $_SESSION['user_name']  = $user['full_name'];
    $_SESSION['user_role']  = $user['role'];
    $_SESSION['is_advisor'] = (int)$user['is_advisor'];

    $loginUpd = db()->prepare('UPDATE `users` SET `last_login_at` = NOW() WHERE `id` = :id');
    $loginUpd->execute([':id' => $user['id']]);

    audit_log('login', 'users', (int)$user['id'], ['email' => $user['email']]);

    return $user;
}

/**
 * Determine default dashboard URL based on user role and advisor flag
 */
function get_post_login_redirect(array $user): string
{
    if (!empty($user['must_change_pw']) && (int)$user['must_change_pw'] === 1) {
        return '/auth/change_password.php';
    }

    if (in_array($user['role'], ['super_admin', 'staff'], true)) {
        return '/admin/dashboard.php';
    }

    if ((int)($user['is_advisor'] ?? 0) === 1) {
        return '/advisor/dashboard.php';
    }

    return '/student/dashboard.php';
}

/**
 * Require an authenticated session and enforce forced password changes
 */
function require_login(bool $allowPasswordChangePage = false): array
{
    $user = current_user();
    if (!$user) {
        set_flash('warning', 'Please log in to continue.');
        redirect('/auth/login.php');
    }

    if (!$allowPasswordChangePage && !empty($user['must_change_pw']) && (int)$user['must_change_pw'] === 1) {
        set_flash('warning', 'You must change your temporary password before continuing.');
        redirect('/auth/change_password.php');
    }

    return $user;
}

/**
 * Require current user to have one of the allowed roles
 */
function require_role(string|array $roles): array
{
    $user = require_login();
    $allowedRoles = is_array($roles) ? $roles : [$roles];

    if (!in_array($user['role'], $allowedRoles, true)) {
        http_response_code(403);
        set_flash('danger', 'Access denied. You do not have permission to view that page.');
        redirect(get_post_login_redirect($user));
    }

    return $user;
}

/**
 * Check if current user holds a specific permission code (joins user_permissions + permissions)
 */
function has_permission(string $permissionCode): bool
{
    static $permCache = null;

    $user = current_user();
    if (!$user) {
        return false;
    }

    if ($user['role'] === 'super_admin') {
        return true;
    }

    if ($user['role'] !== 'staff') {
        return false;
    }

    if ($permCache === null) {
        $stmt = db()->prepare(
            'SELECT p.`code`
             FROM `user_permissions` up
             INNER JOIN `permissions` p ON p.`id` = up.`permission_id`
             WHERE up.`user_id` = :uid'
        );
        $stmt->execute([':uid' => (int)$user['id']]);
        $permCache = $stmt->fetchAll(PDO::FETCH_COLUMN) ?: [];
    }

    return in_array($permissionCode, $permCache, true);
}

/**
 * Require super_admin or staff with specific permission code
 */
function require_permission(string $permissionCode): array
{
    $user = require_role(['super_admin', 'staff']);

    if (!has_permission($permissionCode)) {
        http_response_code(403);
        set_flash('danger', 'Access denied. Missing required permission: ' . $permissionCode);
        redirect('/admin/dashboard.php');
    }

    return $user;
}

/**
 * Require current user to be an active advisor (is_advisor = 1)
 */
function require_advisor(): array
{
    $user = require_login();

    if ((int)($user['is_advisor'] ?? 0) !== 1) {
        http_response_code(403);
        set_flash('danger', 'This section is restricted to registered Advisors.');
        redirect('/student/dashboard.php');
    }

    return $user;
}

/**
 * Destroy session and log out user cleanly
 */
function logout_user(): void
{
    if (!empty($_SESSION['user_id'])) {
        audit_log('logout', 'users', (int)$_SESSION['user_id']);
    }

    $_SESSION = [];

    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(
            session_name(),
            '',
            time() - 42000,
            $params['path'],
            $params['domain'],
            $params['secure'],
            $params['httponly']
        );
    }

    session_destroy();
}