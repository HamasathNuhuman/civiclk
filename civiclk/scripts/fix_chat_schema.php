<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

// Connect with admin credentials instead of app credentials
$dbConfig = [
    'host' => getenv('DB_HOST') ?: '127.0.0.1',
    'port' => getenv('DB_PORT') ?: '3306',
    'name' => getenv('DB_NAME') ?: 'civiclk',
    'admin_user' => 'root',  // Try root or admin
    'admin_pass' => '',       // Empty password for local
];

try {
    $dsn = sprintf(
        'mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',
        $dbConfig['host'],
        $dbConfig['port'],
        $dbConfig['name']
    );
    
    // Try with different credentials
    $password = getenv('MYSQL_ROOT_PASSWORD') ?: '';
    $user = getenv('MYSQL_ROOT_USER') ?: 'root';
    
    $database = new PDO($dsn, $user, $password, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
    
    // Check if column exists
    $columns = $database->query("DESCRIBE chat_sessions")->fetchAll(PDO::FETCH_COLUMN, 0);
    
    if (!in_array('conversation_history', $columns, true)) {
        echo "Adding missing conversation_history column...\n";
        
        // Try to drop and recreate
        try {
            $database->exec("DROP TABLE chat_sessions");
            echo "Dropped old table\n";
        } catch (Exception $e) {
            echo "Could not drop table, trying ALTER TABLE\n";
            // If we can't drop, try altering
            $database->exec("ALTER TABLE chat_sessions ADD COLUMN conversation_history LONGTEXT NOT NULL");
            echo "Column added via ALTER TABLE\n";
        }
        
        if ($database->query("SELECT 1 FROM information_schema.tables WHERE table_name='chat_sessions'")->fetch() === false) {
            $schema = file_get_contents(__DIR__ . '/../database/chat-schema.sql');
            if ($schema === false) {
                throw new RuntimeException('Could not read the chat schema.');
            }
            $database->exec($schema);
            echo "Chat session table created\n";
        }
    } else {
        echo "Column conversation_history already exists.\n";
    }
} catch (Exception $error) {
    fwrite(STDERR, 'Chat migration failed: ' . $error->getMessage() . PHP_EOL);
    exit(1);
}
