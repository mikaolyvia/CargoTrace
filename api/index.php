<?php

// 1. Mark VERCEL environment flag and enforce HTTPS behind Vercel reverse proxy
putenv('VERCEL=true');
$_ENV['VERCEL'] = 'true';
$_SERVER['VERCEL'] = 'true';
$_SERVER['HTTPS'] = 'on';
$_SERVER['SERVER_PORT'] = '443';

// Normalize SCRIPT_NAME and PHP_SELF so Symfony Request::prepareBaseUrl() does not strip /api/*
$_SERVER['SCRIPT_NAME'] = '/index.php';
$_SERVER['PHP_SELF'] = '/index.php';

// 2. Prepare /tmp directories for serverless Laravel (writable storage)
$storageDirs = [
    '/tmp/storage',
    '/tmp/storage/framework',
    '/tmp/storage/framework/cache',
    '/tmp/storage/framework/cache/data',
    '/tmp/storage/framework/views',
    '/tmp/storage/framework/sessions',
    '/tmp/storage/logs',
    '/tmp/views',
    '/tmp/cache',
];

foreach ($storageDirs as $dir) {
    if (!is_dir($dir)) {
        @mkdir($dir, 0755, true);
    }
}

// 3. Configure TiDB/MySQL TLS CA certificate or fallback SQLite only if no external DB is configured
$dbConnection = getenv('DB_CONNECTION') ?: ($_ENV['DB_CONNECTION'] ?? '');
$dbHost = getenv('DB_HOST') ?: ($_ENV['DB_HOST'] ?? '');
$dbUrl = getenv('DB_URL') ?: ($_ENV['DB_URL'] ?? '');
$hasExternalDb = $dbUrl !== '' || ($dbHost !== '' && $dbHost !== '127.0.0.1' && $dbHost !== 'localhost');

if (!$hasExternalDb && ($dbConnection === '' || $dbConnection === 'sqlite')) {
    putenv('DB_CONNECTION=sqlite');
    $_ENV['DB_CONNECTION'] = 'sqlite';
    $_SERVER['DB_CONNECTION'] = 'sqlite';

    $targetDb = '/tmp/database.sqlite';
    $candidatePaths = [
        __DIR__ . '/../database/database.sqlite',
        dirname(__DIR__) . '/database/database.sqlite',
        (getenv('LAMBDA_TASK_ROOT') ?: '/var/task') . '/database/database.sqlite',
    ];
    $sourceDb = null;
    foreach ($candidatePaths as $path) {
        if (file_exists($path) && filesize($path) > 0) {
            $sourceDb = $path;
            break;
        }
    }
    if ($sourceDb) {
        if (!file_exists($targetDb) || filesize($targetDb) !== filesize($sourceDb)) {
            @copy($sourceDb, $targetDb);
        }
    } elseif (!file_exists($targetDb)) {
        @touch($targetDb);
    }
    putenv("DB_DATABASE={$targetDb}");
    $_ENV['DB_DATABASE'] = $targetDb;
    $_SERVER['DB_DATABASE'] = $targetDb;
} elseif (($dbConnection === '' || $dbConnection === 'mysql') && empty(getenv('MYSQL_ATTR_SSL_CA')) && empty($_ENV['MYSQL_ATTR_SSL_CA'])) {
    $caCandidates = [
        __DIR__ . '/../certs/isrgrootx1.pem',
        dirname(__DIR__) . '/certs/isrgrootx1.pem',
        (getenv('LAMBDA_TASK_ROOT') ?: '/var/task') . '/certs/isrgrootx1.pem',
        '/etc/ssl/certs/ca-certificates.crt',
    ];
    foreach ($caCandidates as $caPath) {
        if (is_file($caPath)) {
            $resolvedCa = realpath($caPath) ?: $caPath;
            putenv("MYSQL_ATTR_SSL_CA={$resolvedCa}");
            $_ENV['MYSQL_ATTR_SSL_CA'] = $resolvedCa;
            $_SERVER['MYSQL_ATTR_SSL_CA'] = $resolvedCa;
            break;
        }
    }
}

// 4. Forward request to Laravel public entry point with friendly error catching
try {
    require __DIR__ . '/../public/index.php';
} catch (\Throwable $e) {
    http_response_code(500);
    header('Content-Type: text/html; charset=utf-8');
    echo "<!DOCTYPE html><html lang='id'><head><meta charset='utf-8'><title>CargoTrace Vercel Diagnostic</title>";
    echo "<style>body{background:#0b1326;color:#f1f5f9;font-family:sans-serif;padding:2rem;}pre{background:#070e1b;padding:1.5rem;border-radius:12px;overflow:auto;border:1px solid #334155;color:#f43f5e;font-size:12px;}</style></head><body>";
    echo "<h2>CargoTrace - Serverless Execution Diagnostic</h2>";
    echo "<p><b>Error:</b> " . htmlspecialchars($e->getMessage()) . "</p>";
    echo "<p><b>File:</b> " . htmlspecialchars($e->getFile()) . " (Baris: " . $e->getLine() . ")</p>";
    echo "<details open><summary><b>Stack Trace</b></summary><pre>" . htmlspecialchars($e->getTraceAsString()) . "</pre></details>";
    echo "</body></html>";
}
