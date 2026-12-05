<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require __DIR__ . '/../lib/requirements.php';

try {
    $deleted = requirementsDatabase()->exec('DELETE FROM chat_sessions WHERE last_active_at <= UTC_TIMESTAMP() - INTERVAL 24 HOUR');
    echo "Expired chat sessions deleted: {$deleted}\n";
} catch (RuntimeException $error) {
    fwrite(STDERR, 'Chat cleanup failed: ' . $error->getMessage() . PHP_EOL);
    exit(1);
}
