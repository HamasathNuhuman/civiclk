<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require __DIR__ . '/../lib/requirements.php';

try {
    $schema = file_get_contents(__DIR__ . '/../database/chat-schema.sql');
    if ($schema === false) {
        throw new RuntimeException('Could not read the chat schema.');
    }
    requirementsDatabase()->exec($schema);
    echo "Chat session table is ready.\n";
} catch (RuntimeException $error) {
    fwrite(STDERR, 'Chat installation failed: ' . $error->getMessage() . PHP_EOL);
    exit(1);
}
