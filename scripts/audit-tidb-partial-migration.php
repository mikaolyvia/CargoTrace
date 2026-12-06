<?php
declare(strict_types=1);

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
    fwrite(STDERR, "AUDIT_GAGAL: TIDB_HOST, TIDB_USERNAME, atau TIDB_PASSWORD kosong.\n");
    exit(1);
}
if (!$ca || !is_file($ca)) {
    fwrite(STDERR, "AUDIT_GAGAL: File sertifikat CA tidak ditemukan.\n");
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
            PDO::ATTR_TIMEOUT                      => 20,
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

    echo "=== 0. KONEKSI READ-ONLY TIDB ===" . PHP_EOL;
    echo "VERSION={$ver} | DATABASE={$activeDb} | SSL_CIPHER={$cipher}" . PHP_EOL;
    if (stripos($ver, 'TiDB') === false || $activeDb !== 'cargotrace_db' || $cipher === '') {
        fwrite(STDERR, "ABORT: Target bukan TiDB cargotrace_db dengan TLS.\n");
        exit(1);
    }

    // 1. SHOW TABLES
    $tables = [];
    foreach ($dst->query("SHOW TABLES")->fetchAll(PDO::FETCH_NUM) as $r) {
        $tables[] = (string) $r[0];
    }
    sort($tables);
    echo PHP_EOL . "=== 1. DAFTAR TABEL DI TIDB (" . count($tables) . ") ===" . PHP_EOL;
    echo implode(', ', $tables) . PHP_EOL;

    // 2. Recorded migrations
    $recorded = [];
    if (in_array('migrations', $tables, true)) {
        $rows = $dst->query("SELECT id, migration, batch FROM `migrations` ORDER BY id ASC")->fetchAll();
        echo PHP_EOL . "=== 2. ISI TABEL MIGRATIONS DI TIDB (" . count($rows) . ") ===" . PHP_EOL;
        foreach ($rows as $r) {
            $recorded[(string) $r['migration']] = (int) $r['batch'];
            echo sprintf("  id=%-2d batch=%-2d %s\n", $r['id'], $r['batch'], $r['migration']);
        }
    }

    // 3. Detailed audit of `notifications`
    $notifConflicts = [];
    $notifCnt = 0;
    echo PHP_EOL . "=== 3. SHOW CREATE TABLE notifications & PERBANDINGAN ===" . PHP_EOL;
    if (!in_array('notifications', $tables, true)) {
        echo "NOTIFICATIONS_EXISTS=NO\n";
    } else {
        $notifCnt = (int) $dst->query("SELECT COUNT(*) FROM `notifications`")->fetchColumn();
        echo "NOTIFICATIONS_ROW_COUNT={$notifCnt}\n";
        $createRow = $dst->query("SHOW CREATE TABLE `notifications`")->fetch(PDO::FETCH_NUM);
        echo "--- SHOW CREATE TABLE notifications ---\n" . ($createRow[1] ?? '') . "\n---------------------------------------\n";

        $actualCols = [];
        foreach ($dst->query("SHOW FULL COLUMNS FROM `notifications`")->fetchAll() as $c) {
            $actualCols[$c['Field']] = $c;
        }

        // Expected from 2026_11_10_100001_create_notifications_table.php
        $expectedCols = [
            'id'         => ['type_substr' => 'bigint', 'unsigned' => true, 'null' => 'NO',  'key' => 'PRI'],
            'user_id'    => ['type_substr' => 'bigint', 'unsigned' => true, 'null' => 'NO',  'default' => null],
            'title'      => ['type_substr' => 'varchar(150)', 'null' => 'NO', 'default' => null],
            'message'    => ['type_substr' => 'text', 'null' => 'NO', 'default' => null],
            'type'       => ['type_substr' => 'varchar(50)', 'null' => 'NO', 'default' => 'INFO'],
            'data'       => ['type_substr' => 'json', 'null' => 'YES', 'default' => null],
            'read_at'    => ['type_substr' => 'timestamp', 'null' => 'YES', 'default' => null],
            'created_at' => ['type_substr' => 'timestamp', 'null' => 'YES', 'default' => null],
            'updated_at' => ['type_substr' => 'timestamp', 'null' => 'YES', 'default' => null],
        ];

        foreach ($expectedCols as $col => $exp) {
            if (!isset($actualCols[$col])) {
                $notifConflicts[] = "Kolom hilang: {$col}";
                continue;
            }
            $act = $actualCols[$col];
            $t = strtolower((string) $act['Type']);
            if (!str_contains($t, $exp['type_substr'])) {
                $notifConflicts[] = "Tipe {$col}: aktual='{$act['Type']}', ekspektasi='{$exp['type_substr']}'";
            }
            if (!empty($exp['unsigned']) && !str_contains($t, 'unsigned')) {
                $notifConflicts[] = "Kolom {$col} harus unsigned (aktual='{$act['Type']}')";
            }
            if ($act['Null'] !== $exp['null']) {
                $notifConflicts[] = "Nullable {$col}: aktual='{$act['Null']}', ekspektasi='{$exp['null']}'";
            }
            if (array_key_exists('default', $exp) && $act['Default'] !== $exp['default']) {
                $notifConflicts[] = "Default {$col}: aktual=" . var_export($act['Default'], true) . ", ekspektasi=" . var_export($exp['default'], true);
            }
        }
        $extraNotifCols = array_values(array_diff(array_keys($actualCols), array_keys($expectedCols)));
        if ($extraNotifCols !== []) {
            $notifConflicts[] = "Kolom tambahan tak terduga: " . implode(', ', $extraNotifCols);
        }

        // Check indexes on notifications
        $idxStmt = $dst->query("SHOW INDEX FROM `notifications`");
        $idxMap = [];
        foreach ($idxStmt->fetchAll() as $ir) {
            $idxMap[$ir['Key_name']][(int) $ir['Seq_in_index']] = $ir['Column_name'];
        }
        $hasPrimary = isset($idxMap['PRIMARY']) && array_values($idxMap['PRIMARY']) === ['id'];
        $hasIdxUserRead = false;
        $hasIdxUserCreated = false;
        foreach ($idxMap as $kName => $cols) {
            ksort($cols);
            $vals = array_values($cols);
            if ($vals === ['user_id', 'read_at']) { $hasIdxUserRead = true; }
            if ($vals === ['user_id', 'created_at']) { $hasIdxUserCreated = true; }
        }
        if (!$hasPrimary) { $notifConflicts[] = "PRIMARY KEY (id) tidak ditemukan"; }
        if (!$hasIdxUserRead) { $notifConflicts[] = "Index (user_id, read_at) tidak ditemukan"; }
        if (!$hasIdxUserCreated) { $notifConflicts[] = "Index (user_id, created_at) tidak ditemukan"; }

        // Check foreign key notifications.user_id -> users.id ON DELETE CASCADE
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
        $fks = $fkStmt->fetchAll();
        $hasUserFk = false;
        foreach ($fks as $fk) {
            if (
                $fk['COLUMN_NAME'] === 'user_id'
                && $fk['REFERENCED_TABLE_NAME'] === 'users'
                && $fk['REFERENCED_COLUMN_NAME'] === 'id'
                && strtoupper((string) $fk['DELETE_RULE']) === 'CASCADE'
            ) {
                $hasUserFk = true;
            }
        }
        if (!$hasUserFk) {
            $notifConflicts[] = "Foreign key user_id -> users.id (ON DELETE CASCADE) tidak sesuai/hilang";
        }

        echo "NOTIF_INDEXES_FOUND=" . implode(', ', array_keys($idxMap)) . PHP_EOL;
        echo "NOTIF_FKS_FOUND=" . json_encode($fks) . PHP_EOL;
        echo "NOTIF_MATCH=" . ($notifConflicts === [] ? 'EXACT_MATCH' : 'CONFLICT: ' . implode(' | ', $notifConflicts)) . PHP_EOL;
    }

    // 4. Audit all 10 pending migrations (#12..#21) against actual TiDB schema
    $getCols = static function (PDO $pdo, string $tbl) use ($tables): array {
        if (!in_array($tbl, $tables, true)) {
            return [];
        }
        $res = [];
        foreach ($pdo->query("SHOW COLUMNS FROM `{$tbl}`")->fetchAll() as $c) {
            $res[] = $c['Field'];
        }
        return $res;
    };

    $checks = [
        '2026_11_10_100001_create_notifications_table' => [
            'type' => 'create', 'table' => 'notifications',
            'expected_cols' => ['id','user_id','title','message','type','data','read_at','created_at','updated_at'],
        ],
        '2026_11_10_100002_create_audit_logs_table' => [
            'type' => 'create', 'table' => 'audit_logs',
            'expected_cols' => ['id','user_id','action','entity_type','entity_id','old_values','new_values','ip_address','user_agent','created_at','updated_at'],
        ],
        '2026_11_10_123700_add_pricing_and_currency_to_shipments_and_items_table' => [
            'type' => 'alter',
            'targets' => [
                'shipments'      => ['total_declared_value','currency'],
                'shipment_items' => ['unit_price','total_price'],
                'locations'      => ['currency_code','currency_symbol'],
            ],
        ],
        '2026_11_10_200001_create_vessels_table' => [
            'type' => 'create', 'table' => 'vessels',
            'expected_cols' => ['id','carrier_id','name','imo_number','mmsi','flag_country','vessel_type','capacity_teu','status','last_latitude','last_longitude','last_speed_knots','last_heading_degrees','last_position_at','created_at','updated_at','deleted_at'],
        ],
        '2026_11_10_200002_create_vessel_positions_table' => [
            'type' => 'create', 'table' => 'vessel_positions',
            'expected_cols' => ['id','vessel_id','latitude','longitude','speed_knots','heading_degrees','status','source','recorded_at','created_at','updated_at'],
        ],
        '2026_11_10_200003_add_vessel_and_container_to_shipments_table' => [
            'type' => 'alter',
            'targets' => [
                'shipments' => ['container_number','vessel_id'],
            ],
        ],
        '2026_12_04_000001_add_ais_metadata_to_vessels_and_locations_table' => [
            'type' => 'alter',
            'targets' => [
                'vessels'   => ['last_course_degrees','last_data_source','last_data_type','last_validity_status','last_ais_timestamp','last_received_at'],
                'locations' => ['unlocode','ais_trail_port_id'],
            ],
        ],
        '2026_12_04_000002_add_telemetry_columns_to_vessel_positions_table' => [
            'type' => 'alter',
            'targets' => [
                'vessel_positions' => ['mmsi','course_degrees','nav_status','source_provider','data_type','validity_status','ais_timestamp','received_at','raw_metadata'],
            ],
        ],
        '2026_12_04_000003_create_port_calls_table' => [
            'type' => 'create', 'table' => 'port_calls',
            'expected_cols' => ['id','vessel_id','port_id','mmsi','imo_number','vessel_name','port_name','port_locode','external_port_id','event_type','arrival_time','departure_time','previous_port_name','previous_port_locode','next_port_name','next_port_locode','draught_meters','status','source_provider','is_historical','event_hash','fetched_at','raw_payload','created_at','updated_at'],
        ],
        '2026_12_04_000004_create_vessel_data_sources_table' => [
            'type' => 'create', 'table' => 'vessel_data_sources',
            'expected_cols' => ['id','provider_key','name','data_category','is_enabled','is_free_tier','status','rate_limit_description','monthly_credit_limit','credits_used_this_month','credits_remaining','credit_reset_at','requests_count','last_sync_at','last_success_at','last_error','limitations_note','created_at','updated_at'],
        ],
    ];

    echo PHP_EOL . "=== 4. AUDIT 10 MIGRATION PENDING DI TIDB ===" . PHP_EOL;
    foreach ($checks as $mig => $spec) {
        $isRecorded = array_key_exists($mig, $recorded);
        if ($spec['type'] === 'create') {
            $tbl = $spec['table'];
            if (!in_array($tbl, $tables, true)) {
                $status = 'BELUM_DITERAPKAN';
                $detail = "Tabel `{$tbl}` belum ada";
            } else {
                $actual = $getCols($dst, $tbl);
                $missing = array_values(array_diff($spec['expected_cols'], $actual));
                if ($tbl === 'notifications') {
                    $status = ($notifConflicts === []) ? 'SUDAH_SESUAI_BELUM_TERCATAT' : 'KONFLIK_STRUKTUR';
                    $detail = ($notifConflicts === []) ? "Tabel `notifications` identik, row={$notifCnt}" : implode('; ', $notifConflicts);
                } elseif ($missing === []) {
                    $cnt = (int) $dst->query("SELECT COUNT(*) FROM `{$tbl}`")->fetchColumn();
                    $status = $isRecorded ? 'SUDAH_TERCATAT' : 'SUDAH_SESUAI_BELUM_TERCATAT';
                    $detail = "Tabel `{$tbl}` ada & semua kolom awal tersedia, row={$cnt}";
                } else {
                    $status = 'SUDAH_DITERAPKAN_SEBAGIAN_ATAU_KONFLIK';
                    $detail = "Tabel `{$tbl}` ada tetapi kolom kurang: " . implode(',', $missing);
                }
            }
        } else {
            $totalCols = 0;
            $presentCols = 0;
            $missingList = [];
            $presentList = [];
            foreach ($spec['targets'] as $tbl => $cols) {
                $actual = $getCols($dst, $tbl);
                foreach ($cols as $c) {
                    $totalCols++;
                    if (in_array($c, $actual, true)) {
                        $presentCols++;
                        $presentList[] = "{$tbl}.{$c}";
                    } else {
                        $missingList[] = "{$tbl}.{$c}";
                    }
                }
            }
            if ($presentCols === 0) {
                $status = 'BELUM_DITERAPKAN';
                $detail = 'Belum ada kolom tambahan yang terbentuk';
            } elseif ($presentCols === $totalCols) {
                $status = $isRecorded ? 'SUDAH_TERCATAT' : 'SUDAH_SESUAI_BELUM_TERCATAT';
                $detail = 'Semua kolom tambahan sudah ada (' . implode(', ', $presentList) . ')';
            } else {
                $status = 'SUDAH_DITERAPKAN_SEBAGIAN';
                $detail = 'Sudah ada: [' . implode(', ', $presentList) . '] | Kurang: [' . implode(', ', $missingList) . ']';
            }
        }
        echo sprintf("%-74s | %-32s | %s\n", $mig, $status, $detail);
    }

    echo PHP_EOL . "=== 5. RINGKASAN JUMLAH BARIS SELURUH TABEL TIDB ===" . PHP_EOL;
    foreach ($tables as $t) {
        $c = (int) $dst->query("SELECT COUNT(*) FROM `{$t}`")->fetchColumn();
        echo sprintf("%-26s rows=%d\n", $t, $c);
    }

    echo PHP_EOL . "AUDIT_READ_ONLY_SELESAI=OK" . PHP_EOL;
} catch (Throwable $e) {
    fwrite(STDERR, "AUDIT_GAGAL: " . $redact($e->getMessage()) . "\n");
    exit(1);
}
