<?php
declare(strict_types=1);

/**
 * Isolated Read-Only-Source -> TiDB Cloud Data Transfer Script.
 * - Reads local MySQL config from .env in memory (never modifies .env or local DB).
 * - Reads TiDB target credentials strictly from TIDB_* process env vars.
 * - Enforces SET time_zone = '+00:00' on BOTH source and destination.
 * - Preserves original `id` values and transfers 14 domain tables in FK order.
 * - Uses batched multi-row prepared INSERTs (100-200 rows) inside a transaction.
 */

const TABLES_IN_FK_ORDER = [
    'users',
    'carriers',
    'locations',
    'system_settings',
    'vessels',
    'shipments',
    'tracking_events',
    'shipment_items',
    'shipment_exceptions',
    'vessel_positions',
    'port_calls',
    'vessel_data_sources',
    'notifications',
    'audit_logs',
];

const ALL_EXPECTED_TABLES = [
    'audit_logs',
    'cache',
    'cache_locks',
    'carriers',
    'failed_jobs',
    'job_batches',
    'jobs',
    'locations',
    'migrations',
    'notifications',
    'password_reset_tokens',
    'personal_access_tokens',
    'port_calls',
    'sessions',
    'shipment_exceptions',
    'shipment_items',
    'shipments',
    'system_settings',
    'tracking_events',
    'users',
    'vessel_data_sources',
    'vessel_positions',
    'vessels',
];

function stderrLog(string $message): void
{
    file_put_contents('php://stderr', $message . PHP_EOL);
}

function parseDotEnvFile(string $path): array
{
    if (!is_file($path)) {
        throw new RuntimeException("File .env tidak ditemukan di {$path}");
    }

    $vars = [];
    $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    if ($lines === false) {
        throw new RuntimeException('Gagal membaca file .env');
    }

    foreach ($lines as $line) {
        $trimmed = trim($line);
        if ($trimmed === '' || str_starts_with($trimmed, '#')) {
            continue;
        }
        $pos = strpos($trimmed, '=');
        if ($pos === false) {
            continue;
        }
        $key = trim(substr($trimmed, 0, $pos));
        $val = trim(substr($trimmed, $pos + 1));

        if ($val !== '' && (($val[0] === '"' && str_ends_with($val, '"')) || ($val[0] === "'" && str_ends_with($val, "'")))) {
            $val = substr($val, 1, -1);
        } elseif (($hashPos = strpos($val, ' #')) !== false) {
            $val = trim(substr($val, 0, $hashPos));
        }

        $vars[$key] = $val;
    }

    return $vars;
}

function redactSecrets(string $text, array $secrets): string
{
    $filtered = array_values(array_filter($secrets, static fn ($s) => is_string($s) && $s !== ''));
    if ($filtered === []) {
        return $text;
    }
    return str_replace($filtered, '[REDACTED]', $text);
}

function getExpectedMigrationFiles(string $migrationsDir): array
{
    $files = glob($migrationsDir . DIRECTORY_SEPARATOR . '*.php') ?: [];
    sort($files);
    return array_map(static fn (string $f): string => pathinfo($f, PATHINFO_FILENAME), $files);
}

function getMigrationNames(PDO $pdo): array
{
    $stmt = $pdo->query('SELECT `migration`, `batch` FROM `migrations` ORDER BY `id` ASC');
    $map = [];
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $map[(string) $row['migration']] = (int) $row['batch'];
    }
    return $map;
}

function getTableList(PDO $pdo): array
{
    $stmt = $pdo->query('SHOW TABLES');
    $tables = [];
    while ($row = $stmt->fetch(PDO::FETCH_NUM)) {
        $tables[] = (string) $row[0];
    }
    sort($tables);
    return $tables;
}

function getColumnNames(PDO $pdo, string $table): array
{
    $stmt = $pdo->query("SHOW COLUMNS FROM `{$table}`");
    $cols = [];
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $cols[] = $row['Field'];
    }
    return $cols;
}

function getTableStats(PDO $pdo, string $table): array
{
    $row = $pdo->query("SELECT COUNT(*) AS cnt, MIN(`id`) AS min_id, MAX(`id`) AS max_id FROM `{$table}`")->fetch(PDO::FETCH_ASSOC);
    return [
        'count'  => (int) ($row['cnt'] ?? 0),
        'min_id' => $row['min_id'] !== null ? (int) $row['min_id'] : null,
        'max_id' => $row['max_id'] !== null ? (int) $row['max_id'] : null,
    ];
}

function bindTypedValue(PDOStatement $stmt, int $index, mixed $value): void
{
    if ($value === null) {
        $stmt->bindValue($index, null, PDO::PARAM_NULL);
    } elseif (is_int($value)) {
        $stmt->bindValue($index, $value, PDO::PARAM_INT);
    } else {
        $stmt->bindValue($index, (string) $value, PDO::PARAM_STR);
    }
}

$options = getopt('', ['check-only', 'check-local', 'batch-size:']);
$checkOnly = array_key_exists('check-only', $options);
$checkLocal = array_key_exists('check-local', $options);
$batchSize = isset($options['batch-size']) ? (int) $options['batch-size'] : 150;
if ($batchSize < 100 || $batchSize > 200) {
    stderrLog('ERROR: --batch-size harus berada di rentang 100 sampai 200.');
    exit(1);
}

$projectRoot = dirname(__DIR__);
$envPath = $projectRoot . DIRECTORY_SEPARATOR . '.env';
$migrationsDir = $projectRoot . DIRECTORY_SEPARATOR . 'database' . DIRECTORY_SEPARATOR . 'migrations';
$secretsToRedact = [];

try {
    $expectedMigrations = getExpectedMigrationFiles($migrationsDir);
    if ($expectedMigrations === []) {
        throw new RuntimeException("Tidak ada file migration di {$migrationsDir}");
    }

    $localEnv = parseDotEnvFile($envPath);

    $srcHost = $localEnv['DB_HOST'] ?? '127.0.0.1';
    $srcPort = $localEnv['DB_PORT'] ?? '3306';
    $srcDb   = $localEnv['DB_DATABASE'] ?? 'cargotrace_db';
    $srcUser = $localEnv['DB_USERNAME'] ?? 'root';
    $srcPass = $localEnv['DB_PASSWORD'] ?? '';

    $secretsToRedact = [$srcPass, $srcUser];

    $srcDsn = "mysql:host={$srcHost};port={$srcPort};dbname={$srcDb};charset=utf8mb4";
    $src = new PDO($srcDsn, $srcUser, $srcPass, [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ]);
    $src->exec("SET time_zone = '+00:00'");
    $srcTz = (string) $src->query("SELECT @@session.time_zone")->fetchColumn();
    if ($srcTz !== '+00:00') {
        throw new RuntimeException("Timezone sumber tidak valid ({$srcTz}). Wajib +00:00.");
    }

    $srcTables = getTableList($src);
    $srcMigs = in_array('migrations', $srcTables, true) ? getMigrationNames($src) : [];

    if ($checkLocal) {
        $missingLocalTables = array_values(array_diff(ALL_EXPECTED_TABLES, $srcTables));
        $missingLocalMigs = array_values(array_diff($expectedMigrations, array_keys($srcMigs)));
        echo "SOURCE_TZ={$srcTz} | MIGRATION_FILES=" . count($expectedMigrations) . " | LOCAL_TABLES=" . count($srcTables) . " | LOCAL_MIGRATIONS=" . count($srcMigs) . PHP_EOL;
        echo "MISSING_LOCAL_TABLES=" . ($missingLocalTables === [] ? 'NONE' : implode(', ', $missingLocalTables)) . PHP_EOL;
        echo "MISSING_LOCAL_MIGRATIONS=" . ($missingLocalMigs === [] ? 'NONE' : implode(', ', $missingLocalMigs)) . PHP_EOL;
        exit(($missingLocalTables === [] && $missingLocalMigs === []) ? 0 : 2);
    }

    $dstHost = trim((string) getenv('TIDB_HOST'));
    $dstPort = trim((string) (getenv('TIDB_PORT') ?: '4000'));
    $dstDb   = trim((string) (getenv('TIDB_DATABASE') ?: 'cargotrace_db'));
    $dstUser = trim((string) getenv('TIDB_USERNAME'));
    $dstPass = (string) getenv('TIDB_PASSWORD');
    $dstCa   = trim((string) getenv('TIDB_SSL_CA'));

    $secretsToRedact = [$srcPass, $srcUser, $dstPass, $dstUser, $dstHost];

    if ($dstHost === '' || $dstUser === '' || $dstPass === '') {
        throw new RuntimeException('TIDB_HOST, TIDB_USERNAME, atau TIDB_PASSWORD belum diisi.');
    }
    if ($dstCa === '' || !is_file($dstCa)) {
        throw new RuntimeException('File sertifikat CA (TIDB_SSL_CA) tidak ditemukan.');
    }

    $dstDsn = "mysql:host={$dstHost};port={$dstPort};dbname={$dstDb};charset=utf8mb4";
    $dst = new PDO($dstDsn, $dstUser, $dstPass, [
        PDO::ATTR_ERRMODE                      => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE           => PDO::FETCH_ASSOC,
        PDO::ATTR_TIMEOUT                      => 20,
        PDO::ATTR_EMULATE_PREPARES             => false,
        PDO::MYSQL_ATTR_SSL_CA                 => $dstCa,
        PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT => true,
    ]);

    // Strict timezone normalization: +00:00 on BOTH source and destination
    $dst->exec("SET time_zone = '+00:00'");
    $dstTz = (string) $dst->query("SELECT @@session.time_zone")->fetchColumn();

    if ($dstTz !== '+00:00') {
        throw new RuntimeException("Timezone target tidak valid ({$dstTz}). Wajib +00:00.");
    }

    $dstVersion = (string) $dst->query("SELECT VERSION()")->fetchColumn();
    $dstSsl     = $dst->query("SHOW SESSION STATUS LIKE 'Ssl_cipher'")->fetch(PDO::FETCH_ASSOC);
    $cipher     = (string) ($dstSsl['Value'] ?? '');
    if ($cipher === '') {
        throw new RuntimeException('Koneksi TiDB tidak menggunakan enkripsi TLS (Ssl_cipher kosong).');
    }

    echo "SOURCE_TZ={$srcTz} | TARGET_TZ={$dstTz} | TIDB_VERSION={$dstVersion} | SSL_CIPHER={$cipher}" . PHP_EOL;

    // 1. Validate all 23 expected tables exist in TiDB
    $dstTables = getTableList($dst);
    $missingTidbTables = array_values(array_diff(ALL_EXPECTED_TABLES, $dstTables));
    $extraTidbTables = array_values(array_diff($dstTables, ALL_EXPECTED_TABLES));

    echo PHP_EOL . "=== 1. KELENGKAPAN 23 TABEL ===" . PHP_EOL;
    echo "EXPECTED_TABLES=" . count(ALL_EXPECTED_TABLES) . " | LOCAL_TABLES=" . count($srcTables) . " | TIDB_TABLES=" . count($dstTables) . PHP_EOL;
    echo "MISSING_TIDB_TABLES=" . ($missingTidbTables === [] ? 'NONE' : implode(', ', $missingTidbTables)) . PHP_EOL;
    if ($extraTidbTables !== []) {
        echo "EXTRA_TIDB_TABLES=" . implode(', ', $extraTidbTables) . PHP_EOL;
    }

    // 2. Compare all expected migrations against local & TiDB migrations tables
    $dstMigs = in_array('migrations', $dstTables, true) ? getMigrationNames($dst) : [];
    $missingInLocal = [];
    $missingInTidb = [];

    echo PHP_EOL . "=== 2. PENCOCOKAN NAMA MIGRATION (" . count($expectedMigrations) . " FILE) ===" . PHP_EOL;
    echo "EXPECTED_FILES=" . count($expectedMigrations) . " | LOCAL_MIGRATIONS_COUNT=" . count($srcMigs) . " | TIDB_MIGRATIONS_COUNT=" . count($dstMigs) . PHP_EOL;
    foreach ($expectedMigrations as $idx => $migName) {
        $inSrc = array_key_exists($migName, $srcMigs);
        $inDst = array_key_exists($migName, $dstMigs);
        if (!$inSrc) {
            $missingInLocal[] = $migName;
        }
        if (!$inDst) {
            $missingInTidb[] = $migName;
        }
        echo sprintf(
            "%2d. %-74s | LOCAL=%-10s | TIDB=%s\n",
            $idx + 1,
            $migName,
            $inSrc ? ("Ran[b{$srcMigs[$migName]}]") : 'MISSING',
            $inDst ? ("Ran[b{$dstMigs[$migName]}]") : 'MISSING'
        );
    }

    $extraTidbMigs = array_values(array_diff(array_keys($dstMigs), $expectedMigrations));
    if ($extraTidbMigs !== []) {
        echo "EXTRA_TIDB_MIGRATIONS=" . implode(', ', $extraTidbMigs) . PHP_EOL;
    }

    // 3. Compare column structures & row counts across all 14 data tables (without early abort in CheckOnly)
    echo PHP_EOL . "=== 3. STRUKTUR KOLOM & JUMLAH DATA (14 TABEL TRANSFER) ===" . PHP_EOL;
    $srcBaseline = [];
    $nonEmptyTargets = [];
    $columnMismatches = [];
    $tableColumns = [];

    foreach (TABLES_IN_FK_ORDER as $table) {
        $sStat = getTableStats($src, $table);
        $srcBaseline[$table] = $sStat;

        if (!in_array($table, $dstTables, true)) {
            echo sprintf("%-22s local=%-6d tidb=MISSING_TABLE\n", $table, $sStat['count']);
            $columnMismatches[$table] = 'Tabel tidak ditemukan di TiDB';
            continue;
        }

        $dStat = getTableStats($dst, $table);
        $srcCols = getColumnNames($src, $table);
        $dstCols = getColumnNames($dst, $table);
        $missingCols = array_values(array_diff($srcCols, $dstCols));
        $extraCols = array_values(array_diff($dstCols, $srcCols));

        $colStatus = 'COLS_OK';
        if ($missingCols !== [] || $extraCols !== []) {
            $parts = [];
            if ($missingCols !== []) {
                $parts[] = 'missing=' . implode(',', $missingCols);
            }
            if ($extraCols !== []) {
                $parts[] = 'extra=' . implode(',', $extraCols);
            }
            $colStatus = implode(';', $parts);
            $columnMismatches[$table] = $colStatus;
        } else {
            $tableColumns[$table] = $srcCols;
        }

        echo sprintf(
            "%-22s local=%-6d tidb=%-6d [%s]\n",
            $table,
            $sStat['count'],
            $dStat['count'],
            $colStatus
        );

        if ($dStat['count'] !== 0) {
            $nonEmptyTargets[] = "{$table} ({$dStat['count']})";
        }
    }

    // Also verify column parity for remaining runtime/meta tables present in TiDB
    foreach (array_diff(ALL_EXPECTED_TABLES, TABLES_IN_FK_ORDER) as $metaTable) {
        if (!in_array($metaTable, $dstTables, true) || !in_array($metaTable, $srcTables, true)) {
            continue;
        }
        $srcCols = getColumnNames($src, $metaTable);
        $dstCols = getColumnNames($dst, $metaTable);
        $missingCols = array_values(array_diff($srcCols, $dstCols));
        $extraCols = array_values(array_diff($dstCols, $srcCols));
        if ($missingCols !== [] || $extraCols !== []) {
            $columnMismatches[$metaTable] = 'missing=' . implode(',', $missingCols) . ';extra=' . implode(',', $extraCols);
        }
    }

    echo PHP_EOL . "=== 4. RINGKASAN PRE-FLIGHT ===" . PHP_EOL;
    echo "MISSING_TIDB_TABLES_COUNT=" . count($missingTidbTables) . PHP_EOL;
    echo "MISSING_TIDB_MIGRATIONS_COUNT=" . count($missingInTidb) . PHP_EOL;
    echo "COLUMN_MISMATCH_TABLES_COUNT=" . count($columnMismatches) . PHP_EOL;
    echo "NON_EMPTY_TARGET_TABLES_COUNT=" . count($nonEmptyTargets) . PHP_EOL;

    $isSchemaReady = ($missingTidbTables === [] && $columnMismatches === [] && $missingInTidb === []);
    $isTransferReady = ($isSchemaReady && $nonEmptyTargets === []);

    if ($checkOnly) {
        echo "PREFLIGHT_STATUS=" . ($isTransferReady ? 'READY_FOR_TRANSFER' : 'NOT_READY') . PHP_EOL;
        exit($isTransferReady ? 0 : 2);
    }

    if ($missingTidbTables !== []) {
        throw new RuntimeException('Tabel TiDB belum lengkap. Kurang: ' . implode(', ', $missingTidbTables));
    }
    if ($columnMismatches !== []) {
        $details = [];
        foreach ($columnMismatches as $t => $err) {
            $details[] = "{$t}({$err})";
        }
        throw new RuntimeException('Struktur kolom TiDB belum sesuai: ' . implode(', ', $details));
    }
    if ($missingInTidb !== []) {
        throw new RuntimeException('Daftar migration di TiDB belum lengkap (' . count($dstMigs) . '/' . count($expectedMigrations) . '). Belum tercatat: ' . implode(', ', $missingInTidb));
    }
    if ($nonEmptyTargets !== []) {
        throw new RuntimeException('Target TiDB tidak kosong pada tabel: ' . implode(', ', $nonEmptyTargets) . '. Transfer dibatalkan tanpa menulis.');
    }

    echo "=== STARTING TRANSACTIONAL TRANSFER (batch_size={$batchSize}) ===" . PHP_EOL;
    $dst->beginTransaction();

    foreach (TABLES_IN_FK_ORDER as $table) {
        $cols = $tableColumns[$table];
        $colCount = count($cols);
        $quotedCols = implode(', ', array_map(static fn ($c) => "`{$c}`", $cols));
        $rowPlaceholder = '(' . implode(', ', array_fill(0, $colCount, '?')) . ')';

        $selectSql = "SELECT {$quotedCols} FROM `{$table}` ORDER BY `id` ASC";
        $readStmt = $src->query($selectSql);

        $batch = [];
        $inserted = 0;

        $flushBatch = static function (array $rows) use ($dst, $table, $quotedCols, $rowPlaceholder): int {
            $placeholders = implode(', ', array_fill(0, count($rows), $rowPlaceholder));
            $insertSql = "INSERT INTO `{$table}` ({$quotedCols}) VALUES {$placeholders}";
            $insStmt = $dst->prepare($insertSql);
            $paramIdx = 1;
            foreach ($rows as $r) {
                foreach ($r as $val) {
                    bindTypedValue($insStmt, $paramIdx++, $val);
                }
            }
            $insStmt->execute();
            return count($rows);
        };

        while ($row = $readStmt->fetch(PDO::FETCH_NUM)) {
            $batch[] = $row;
            if (count($batch) >= $batchSize) {
                $inserted += $flushBatch($batch);
                $batch = [];
            }
        }
        if ($batch !== []) {
            $inserted += $flushBatch($batch);
        }

        echo sprintf("TRANSFERRED %-22s rows=%d\n", $table, $inserted);
    }

    $dst->commit();
    echo "TRANSACTION=COMMITTED" . PHP_EOL;

    // Post-transfer verification
    echo "=== POST-TRANSFER VERIFICATION ===" . PHP_EOL;
    $allMatched = true;
    foreach (TABLES_IN_FK_ORDER as $table) {
        $expected = $srcBaseline[$table];
        $actual = getTableStats($dst, $table);
        $ok = ($expected['count'] === $actual['count'])
            && ($expected['min_id'] === $actual['min_id'])
            && ($expected['max_id'] === $actual['max_id']);
        if (!$ok) {
            $allMatched = false;
        }
        echo sprintf(
            "%-22s src=%-5d(%s..%s) tidb=%-5d(%s..%s) [%s]\n",
            $table,
            $expected['count'],
            $expected['min_id'] ?? '-',
            $expected['max_id'] ?? '-',
            $actual['count'],
            $actual['min_id'] ?? '-',
            $actual['max_id'] ?? '-',
            $ok ? 'MATCH' : 'MISMATCH'
        );
    }

    if (!$allMatched) {
        stderrLog('PERINGATAN: Ada ketidaksesuaian jumlah/rentang ID pasca-transfer.');
        exit(2);
    }

    echo "VERIFICATION=ALL_14_TABLES_MATCH" . PHP_EOL;
    exit(0);
} catch (Throwable $e) {
    if (isset($dst) && $dst instanceof PDO && $dst->inTransaction()) {
        try {
            $dst->rollBack();
            stderrLog('ROLLBACK=EXECUTED');
        } catch (Throwable $rbErr) {
            stderrLog('ROLLBACK_ERR=' . redactSecrets($rbErr->getMessage(), $secretsToRedact));
        }
    }
    stderrLog('STATUS=GAGAL');
    stderrLog('ERROR=' . redactSecrets($e->getMessage(), $secretsToRedact));
    exit(1);
}
