<?php

// Ensure serverless /tmp directories exist for Laravel caching and view compilation
$storageDirs = [
    '/tmp/views',
    '/tmp/cache',
    '/tmp/cache/data',
    '/tmp/sessions',
    '/tmp/logs',
];

foreach ($storageDirs as $dir) {
    if (!is_dir($dir)) {
        @mkdir($dir, 0755, true);
    }
}

// Automatic SQLite initialization in /tmp if using local SQLite database
$dbConnection = getenv('DB_CONNECTION') ?: ($_ENV['DB_CONNECTION'] ?? 'sqlite');
if ($dbConnection === 'sqlite') {
    $targetDb = '/tmp/database.sqlite';
    if (!file_exists($targetDb) || filesize($targetDb) === 0) {
        $sourceDb = __DIR__ . '/../database/database.sqlite';
        if (file_exists($sourceDb) && filesize($sourceDb) > 0) {
            @copy($sourceDb, $targetDb);
        } else {
            @touch($targetDb);
        }
    }
    putenv("DB_DATABASE={$targetDb}");
    $_ENV['DB_DATABASE'] = $targetDb;
    $_SERVER['DB_DATABASE'] = $targetDb;
}

// Forward inbound requests to Laravel public entry point
require __DIR__ . '/../public/index.php';
