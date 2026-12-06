<?php
declare(strict_types=1);

/**
 * Non-destructive repair for partial migration 2026_11_10_100001_create_notifications_table on TiDB.
 * - Strictly checks target is TiDB cargotrace_db over TLS.
 * - Never runs DROP, TRUNCATE, DELETE, or migrate:fresh.
 * - Adds missing FK & indexes on `notifications`, verifies parity, and records migration #12 if absent.
 */

$host = getenv('TIDB_HOST');
$port = getenv('TIDB_PORT') ?: '4000';
$db   = getenv('TIDB_DATABASE') ?: 'cargotrace_db';
$user = getenv('TIDB_USERNAME');
$pass = getenv('TIDB_PASSWORD');
$ca   = getenv('TIDB_SSL_CA');

$redact = static function (string $txt) use ($pass, $user, $host): string {
    $items = array_values(array_filter([$pass, $user, $host], static fn ($v) => is_string($v) && $v !== ''));
    return $items ? str_replace($items, '[REDACTED]', $txt) : $txt;
};

if (!$host || !$user || $pass === false || $pass === '') {
    fwrite(STDERR, "REPAIR_GAGAL: TIDB_HOST, TIDB_USERNAME, atau TIDB_PASSWORD kosong.\n");
    exit(1);
}
if (!$ca || !is_file($ca)) {
    fwrite(STDERR, "REPAIR_GAGAL: File sertifikat CA tidak ditemukan.\n");
    exit(1);
}

try {
    $dst = new PDO(
        "mysql:host={$host};port={$port};dbname={$db};charset=utf8mb4",
        $user,
        $pass,
        [
            PDO::ATTR_ERRMODE                      => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE           => PDO::FETCH_ASSOC,
            PDO::ATTR_TIMEOUT                      => 30,
            PDO::ATTR_EMULATE_PREPARES             => false,
            PDO::MYSQL_ATTR_SSL_CA                 => $ca,
            PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT => true,
        ]
    );
    $dst->exec("SET time_zone = '+00:00'");

    $ver = (string) $dst->query("SELECT VERSION()")->fetchColumn();
    $activeDb = (string) $dst->query("SELECT DATABASE()")->fetchColumn();
    $ssl = $dst->query("SHOW SESSION STATUS LIKE 'Ssl_cipher'")->fetch();
    $cipher = (string) ($ssl['Value'] ?? '');

    if (stripos($ver, 'TiDB') === false || $activeDb !== 'cargotrace_db' || $cipher === '') {
        fwrite(STDERR, "ABORT: Target bukan TiDB cargotrace_db dengan TLS.\n");
        exit(1);
    }
    echo "TARGET_VERIFIED=OK | VERSION={$ver} | DATABASE={$activeDb} | SSL_CIPHER={$cipher}" . PHP_EOL;

    // 1. Verify `notifications` table exists and check existing indexes/FKs
    $tables = [];
    foreach ($dst->query("SHOW TABLES")->fetchAll(PDO::FETCH_NUM) as $r) {
        $tables[] = (string) $r[0];
    }
    if (!in_array('notifications', $tables, true)) {
        echo "NOTIFICATIONS_MISSING=Tabel belum ada, akan dibuat normal oleh artisan migrate." . PHP_EOL;
        exit(0);
    }

    // Verify all 9 expected columns exist before adding indexes/FK
    $actualCols = [];
    foreach ($dst->query("SHOW COLUMNS FROM `notifications`")->fetchAll() as $c) {
        $actualCols[] = $c['Field'];
    }
    $expectedCols = ['id','user_id','title','message','type','data','read_at','created_at','updated_at'];
    $missingCols = array_values(array_diff($expectedCols, $actualCols));
    if ($missingCols !== []) {
        fwrite(STDERR, "REPAIR_GAGAL: Kolom `notifications` tidak lengkap: " . implode(', ', $missingCols) . "\n");
        exit(1);
    }

    // Check existing indexes
    $idxMap = [];
    foreach ($dst->query("SHOW INDEX FROM `notifications`")->fetchAll() as $ir) {
        $idxMap[$ir['Key_name']][(int) $ir['Seq_in_index']] = $ir['Column_name'];
    }
    $hasIdxUserRead = false;
    $hasIdxUserCreated = false;
    foreach ($idxMap as $cols) {
        ksort($cols);
        $vals = array_values($cols);
        if ($vals === ['user_id', 'read_at']) { $hasIdxUserRead = true; }
        if ($vals === ['user_id', 'created_at']) { $hasIdxUserCreated = true; }
    }

    // Check existing FK
    $fkStmt = $dst->prepare("
        SELECT kcu.COLUMN_NAME, rc.REFERENCED_TABLE_NAME, kcu.REFERENCED_COLUMN_NAME, rc.DELETE_RULE
        FROM information_schema.REFERENTIAL_CONSTRAINTS rc
        JOIN information_schema.KEY_COLUMN_USAGE kcu
          ON rc.CONSTRAINT_SCHEMA = kcu.CONSTRAINT_SCHEMA
         AND rc.CONSTRAINT_NAME = kcu.CONSTRAINT_NAME
         AND rc.TABLE_NAME = kcu.TABLE_NAME
        WHERE rc.CONSTRAINT_SCHEMA = ? AND rc.TABLE_NAME = 'notifications'
    ");
    $fkStmt->execute([$db]);
    $hasUserFk = false;
    foreach ($fkStmt->fetchAll() as $fk) {
        if (
            $fk['COLUMN_NAME'] === 'user_id'
            && $fk['REFERENCED_TABLE_NAME'] === 'users'
            && $fk['REFERENCED_COLUMN_NAME'] === 'id'
            && strtoupper((string) $fk['DELETE_RULE']) === 'CASCADE'
        ) {
            $hasUserFk = true;
        }
    }

    // 2. Apply ONLY missing non-destructive constraints/indexes
    if (!$hasUserFk) {
        $dst->exec("ALTER TABLE `notifications` ADD CONSTRAINT `notifications_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE");
        echo "ADDED_FK=notifications_user_id_foreign" . PHP_EOL;
    } else {
        echo "FK_ALREADY_EXISTS=notifications_user_id_foreign" . PHP_EOL;
    }

    if (!$hasIdxUserRead) {
        $dst->exec("ALTER TABLE `notifications` ADD INDEX `notifications_user_id_read_at_index`(`user_id`, `read_at`)");
        echo "ADDED_INDEX=notifications_user_id_read_at_index" . PHP_EOL;
    } else {
        echo "INDEX_ALREADY_EXISTS=notifications_user_id_read_at_index" . PHP_EOL;
    }

    if (!$hasIdxUserCreated) {
        $dst->exec("ALTER TABLE `notifications` ADD INDEX `notifications_user_id_created_at_index`(`user_id`, `created_at`)");
        echo "ADDED_INDEX=notifications_user_id_created_at_index" . PHP_EOL;
    } else {
        echo "INDEX_ALREADY_EXISTS=notifications_user_id_created_at_index" . PHP_EOL;
    }

    // 3. Record 2026_11_10_100001_create_notifications_table in `migrations` if absent
    $migName = '2026_11_10_100001_create_notifications_table';
    $checkStmt = $dst->prepare("SELECT COUNT(*) FROM `migrations` WHERE `migration` = ?");
    $checkStmt->execute([$migName]);
    $existsMig = (int) $checkStmt->fetchColumn();

    if ($existsMig === 0) {
        $maxBatch = (int) $dst->query("SELECT COALESCE(MAX(`batch`), 0) FROM `migrations`")->fetchColumn();
        $nextBatch = $maxBatch + 1;
        $insStmt = $dst->prepare("INSERT INTO `migrations` (`migration`, `batch`) VALUES (?, ?)");
        $insStmt->execute([$migName, $nextBatch]);
        echo "RECORDED_MIGRATION={$migName} (batch={$nextBatch})" . PHP_EOL;
    } else {
        echo "MIGRATION_ALREADY_RECORDED={$migName}" . PHP_EOL;
    }

    echo "NOTIFICATIONS_REPAIR_DONE=OK" . PHP_EOL;
} catch (Throwable $e) {
    fwrite(STDERR, "REPAIR_GAGAL: " . $redact($e->getMessage()) . "\n");
    exit(1);
}
