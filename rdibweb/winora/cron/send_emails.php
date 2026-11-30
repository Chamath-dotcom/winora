<?php
declare(strict_types=1);

// Prevent direct HTTP execution from web browsers
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI access only.');
}

require_once dirname(__DIR__) . '/includes/mailer.php';

// Acquire an exclusive file lock so overlapping 1-minute cron ticks never double-send
$lockFile = sys_get_temp_dir() . '/winora_send_emails.lock';
$fp = fopen($lockFile, 'c');

if ($fp === false || !flock($fp, LOCK_EX | LOCK_NB)) {
    // Another worker is still running
    exit(0);
}

try {
    $result = send_queued_emails(30);
    if ($result['processed'] > 0) {
        echo sprintf(
            "[%s] Processed: %d | Sent: %d | Failed/Retrying: %d\n",
            date('Y-m-d H:i:s'),
            $result['processed'],
            $result['sent'],
            $result['failed']
        );
    }
} finally {
    flock($fp, LOCK_UN);
    fclose($fp);
}