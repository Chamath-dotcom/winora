<?php
declare(strict_types=1);

require_once __DIR__ . '/db.php';

/**
 * Escape string for safe HTML output
 */
if (!function_exists('e_')) {
    function e_(?string $value): string
    {
        return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}

/**
 * Generate or return existing CSRF token
 */
if (!function_exists('csrf_token')) {
    function csrf_token(): string
    {
        if (empty($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['csrf_token'];
    }
}

if (!function_exists('csrf_field')) {
    function csrf_field(): string
    {
        return '<input type="hidden" name="csrf_token" value="' . e_(csrf_token()) . '">';
    }
}

if (!function_exists('csrf_verify')) {
    function csrf_verify(?string $token = null): bool
    {
        $submitted = $token ?? ($_POST['csrf_token'] ?? '');
        if (empty($_SESSION['csrf_token']) || !is_string($submitted)) {
            return false;
        }
        return hash_equals($_SESSION['csrf_token'], $submitted);
    }
}

if (!function_exists('require_csrf')) {
    function require_csrf(): void
    {
        if ($_SERVER['REQUEST_METHOD'] === 'POST' && !csrf_verify()) {
            http_response_code(403);
            exit('Invalid or expired security token (CSRF). Please refresh and try again.');
        }
    }
}

/**
 * Flash Messages
 */
if (!function_exists('set_flash')) {
    function set_flash(string $type, string $message): void
    {
        $_SESSION['flash_messages'][] = [
            'type'    => $type,
            'message' => $message,
        ];
    }
}

if (!function_exists('get_flashes')) {
    function get_flashes(): array
    {
        $messages = $_SESSION['flash_messages'] ?? [];
        unset($_SESSION['flash_messages']);
        return $messages;
    }
}

/**
 * Redirect helper
 */
if (!function_exists('redirect')) {
    function redirect(string $path): never
    {
        if (preg_match('#^https?://#i', $path)) {
            $url = $path;
        } else {
            $url = BASE_URL . '/' . ltrim($path, '/');
        }
        header('Location: ' . $url);
        exit;
    }
}

/**
 * Format numeric amount as LKR
 */
if (!function_exists('format_lkr')) {
    function format_lkr(float|int|string|null $amount, bool $showDecimals = true): string
    {
        $val = (float)($amount ?? 0);
        $decimals = $showDecimals ? 2 : 0;
        return 'LKR ' . number_format($val, $decimals, '.', ',');
    }
}

/**
 * Retrieve platform setting from `settings` (`key`, `value`)
 */
if (!function_exists('get_setting')) {
    function get_setting(string $key, mixed $default = null): mixed
    {
        static $cache = [];

        if (array_key_exists($key, $cache)) {
            return $cache[$key];
        }

        try {
            $stmt = db()->prepare('SELECT `value` FROM `settings` WHERE `key` = :key LIMIT 1');
            $stmt->execute([':key' => $key]);
            $row = $stmt->fetch();

            if ($row !== false) {
                $cache[$key] = $row['value'];
                return $row['value'];
            }
        } catch (PDOException $e) {
            error_log("get_setting error for key '{$key}': " . $e->getMessage());
        }

        return $default;
    }
}

/**
 * Insert or update platform setting in `settings`
 */
if (!function_exists('set_setting')) {
    function set_setting(string $key, string|int|float|null $value): bool
    {
        try {
            $updatedBy = !empty($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : null;
            $sql = 'INSERT INTO `settings` (`key`, `value`, `updated_by`) 
                    VALUES (:key, :val, :updated_by) 
                    ON DUPLICATE KEY UPDATE `value` = VALUES(`value`), `updated_by` = VALUES(`updated_by`)';
            $stmt = db()->prepare($sql);
            return $stmt->execute([
                ':key'        => $key,
                ':val'        => $value !== null ? (string)$value : '',
                ':updated_by' => $updatedBy,
            ]);
        } catch (PDOException $e) {
            error_log("set_setting error for key '{$key}': " . $e->getMessage());
            return false;
        }
    }
}

/**
 * Audit Log
 */
if (!function_exists('audit_log')) {
    function audit_log(string $action, string $entity, int|string|null $entityId = null, array|string|null $details = null): void
    {
        try {
            $userId    = !empty($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : null;
            $ipAddress = $_SERVER['REMOTE_ADDR'] ?? null;

            if ($details === null) {
                $detailsJson = null;
            } elseif (is_array($details)) {
                $detailsJson = json_encode($details, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            } else {
                $detailsJson = json_encode(['message' => $details], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            }

            $sql = 'INSERT INTO `audit_logs` (`user_id`, `action`, `entity`, `entity_id`, `details`, `ip_address`, `created_at`)
                    VALUES (:user_id, :action, :entity, :entity_id, :details, :ip, NOW())';
            $stmt = db()->prepare($sql);
            $stmt->execute([
                ':user_id'   => $userId,
                ':action'    => $action,
                ':entity'    => $entity,
                ':entity_id' => $entityId !== null ? (int)$entityId : null,
                ':details'   => $detailsJson,
                ':ip'        => $ipAddress,
            ]);
        } catch (PDOException $e) {
            error_log('Audit Log Error: ' . $e->getMessage());
        }
    }
}

/**
 * Active navigation menu helper
 */
if (!function_exists('is_active_nav')) {
    function is_active_nav(string $targetPath): string
    {
        $currentUri = parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH) ?? '';
        $basePath = parse_url(BASE_URL, PHP_URL_PATH) ?? '';
        $relativeCurrent = '/' . ltrim(substr($currentUri, strlen($basePath)), '/');
        $normalizedTarget = '/' . ltrim($targetPath, '/');

        return $relativeCurrent === $normalizedTarget ? 'active' : '';
    }
}