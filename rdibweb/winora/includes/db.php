<?php
/**
 * Winora - Database Connection & Auth Helpers
 */

require_once __DIR__ . '/config.php';

try {
    $dsn = "mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=" . DB_CHARSET;
    $options = [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ];
    $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
    $pdo->exec("SET time_zone = '+05:30'");
} catch (PDOException $e) {
    error_log("Database Connection Error: " . $e->getMessage());
    die("Database connection failed. Please try again later.");
}

/**
 * Global PDO helper function used across all Winora modules
 */
function db(): PDO
{
    global $pdo;
    return $pdo;
}

function requireLogin() {
    if (!isset($_SESSION['user_id'])) {
        header("Location: " . BASE_URL . "/index.php");
        exit;
    }
}

function requireRole(array $allowedRoles) {
    requireLogin();
    if (!in_array($_SESSION['role'], $allowedRoles, true)) {
        header("Location: " . BASE_URL . "/index.php");
        exit;
    }
}

function hasPermission(string $permission): bool {
    if (!isset($_SESSION['role'])) return false;
    if ($_SESSION['role'] === 'SUPER_ADMIN') return true;
    if ($_SESSION['role'] === 'STAFF') {
        $perms = $_SESSION['permissions'] ?? [];
        return !empty($perms[$permission]);
    }
    return false;
}

function getSystemSetting(PDO $pdo, string $key, $default = '') {
    $stmt = $pdo->prepare("SELECT setting_value FROM system_settings WHERE setting_key = ? LIMIT 1");
    $stmt->execute([$key]);
    $row = $stmt->fetch();
    return $row ? $row['setting_value'] : $default;
}