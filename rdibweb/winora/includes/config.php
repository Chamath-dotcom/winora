<?php
declare(strict_types=1);

/**
 * Winora - Configuration File
 */
date_default_timezone_set('Asia/Colombo');

if (session_status() === PHP_SESSION_NONE) {
    ini_set('session.cookie_httponly', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.cookie_samesite', 'Lax');
    if (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') {
        ini_set('session.cookie_secure', '1');
    }
    session_start();
}

// Application Info
define('APP_NAME', 'Winora');
define('BASE_URL', 'https://rdibweb.site/winora'); // No trailing slash

// Database Credentials
define('DB_HOST', 'sdb-74.hosting.stackcp.net');
define('DB_PORT', '3306');
define('DB_NAME', 'winora-353036353746');
define('DB_USER', 'winora-353036353746');
define('DB_PASS', 'Q~Q7XX4GD>,j');
define('DB_CHARSET', 'utf8mb4');

// SMTP Settings (Port 465 uses SSL)
define('SMTP_HOST', 'smtp.rdibweb.site');
define('SMTP_PORT', 465);
define('SMTP_USER', 'info@rdibweb.site');
define('SMTP_PASS', 'DPFrW}7g9e4N');
define('SMTP_ENCRYPTION', 'ssl');
define('SMTP_FROM', 'info@rdibweb.site');
define('SMTP_FROM_NAME', 'Winora Platform');
define('MAIL_FROM_EMAIL', SMTP_FROM);
define('MAIL_FROM_NAME', SMTP_FROM_NAME);

// File Upload Paths (Inside /winora/uploads/ for StackCP compatibility)
define('ROOT_PATH', dirname(__DIR__));
define('UPLOAD_PATH', ROOT_PATH . '/uploads/');
define('UPLOAD_BASE_PATH', ROOT_PATH . '/uploads');
define('UPLOAD_RECEIPTS_PATH', UPLOAD_BASE_PATH . '/receipts');
define('UPLOAD_KYC_PATH', UPLOAD_BASE_PATH . '/kyc');
define('UPLOAD_COURSES_PATH', UPLOAD_BASE_PATH . '/courses');

// Publicly accessible course thumbnails
define('PUBLIC_UPLOAD_PATH', UPLOAD_BASE_PATH . '/public');
define('PUBLIC_UPLOAD_URL', BASE_URL . '/uploads/public');

// Upload Size Limits
define('MAX_FILE_SIZE', 5 * 1024 * 1024); // 5MB limit
define('MAX_UPLOAD_SIZE', MAX_FILE_SIZE);

// PayHere Payment Gateway Settings
define('PAYHERE_SANDBOX', true); // Set to false for live payments
define('PAYHERE_MERCHANT_ID', '121XXXX'); // Your PayHere Merchant ID
define('PAYHERE_MERCHANT_SECRET', 'YOUR_PAYHERE_MERCHANT_SECRET'); // Your PayHere Merchant Secret