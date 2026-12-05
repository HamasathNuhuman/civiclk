<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

// Try connecting with common default credentials
$configs = [
    ['host' => '127.0.0.1', 'user' => 'root', 'pass' => ''],
    ['host' => 'localhost', 'user' => 'root', 'pass' => ''],
    ['host' => 'localhost', 'user' => 'root', 'pass' => 'root'],
];

$dbName = getenv('DB_NAME') ?: 'civiclk';
$dbPort = getenv('DB_PORT') ?: '3306';

foreach ($configs as $config) {
    try {
        $dsn = "mysql:host={$config['host']};port={$dbPort};dbname={$dbName};charset=utf8mb4";
        $database = new PDO($dsn, $config['user'], $config['pass'], [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        ]);
        
        echo "Connected with {$config['user']}@{$config['host']}\n";
        
        // Check if column exists
        $columns = $database->query("DESCRIBE chat_sessions")->fetchAll(PDO::FETCH_COLUMN, 0);
        
        if (!in_array('conversation_history', $columns, true)) {
            echo "Adding missing conversation_history column...\n";
            $database->exec("ALTER TABLE chat_sessions ADD COLUMN conversation_history LONGTEXT NOT NULL");
            echo "✓ Column added successfully!\n";
        } else {
            echo "✓ Column already exists\n";
        }
        
        exit(0);
    } catch (Exception $e) {
        // Try next config
        continue;
    }
}

fwrite(STDERR, "Could not connect to database with any default credentials\n");
exit(1);
