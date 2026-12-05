<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require __DIR__ . '/../lib/requirements.php';

try {
    $database = requirementsDatabase();
    
    // Check if column exists
    $columns = $database->query("DESCRIBE chat_sessions")->fetchAll(PDO::FETCH_COLUMN, 0);
    
    if (!in_array('conversation_history', $columns, true)) {
        echo "Adding missing conversation_history column...\n";
        
        // Drop and recreate the table
        $database->exec("DROP TABLE chat_sessions");
        
        $schema = file_get_contents(__DIR__ . '/../database/chat-schema.sql');
        if ($schema === false) {
            throw new RuntimeException('Could not read the chat schema.');
        }
        $database->exec($schema);
        
        echo "Chat session table recreated with all columns.\n";
    } else {
        echo "Column conversation_history already exists.\n";
    }
} catch (RuntimeException | Exception $error) {
    fwrite(STDERR, 'Chat migration failed: ' . $error->getMessage() . PHP_EOL);
    exit(1);
}
