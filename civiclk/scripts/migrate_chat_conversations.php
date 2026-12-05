<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require __DIR__ . '/../lib/requirements.php';

try {
    $database = requirementsDatabase();
    
    // Check if column already exists
    $check = $database->query("SHOW COLUMNS FROM chat_sessions LIKE 'conversation_history'")->fetch();
    
    if ($check === false) {
        // Try to add the column if it doesn't exist
        try {
            $database->exec("ALTER TABLE chat_sessions ADD COLUMN conversation_history LONGTEXT NOT NULL AFTER document_answers");
            echo "Migration completed: conversation_history column added to chat_sessions.\n";
        } catch (PDOException $e) {
            if (strpos($e->getMessage(), '1142') !== false || strpos($e->getMessage(), '1054') !== false) {
                echo "Migration skipped: insufficient permissions or column already exists. Run as admin: ALTER TABLE chat_sessions ADD COLUMN conversation_history LONGTEXT NOT NULL AFTER document_answers;\n";
                exit(0);
            }
            throw $e;
        }
    } else {
        echo "Migration skipped: conversation_history column already exists.\n";
    }
} catch (RuntimeException | PDOException $error) {
    fwrite(STDERR, 'Chat migration check failed: ' . $error->getMessage() . PHP_EOL);
    exit(1);
}
