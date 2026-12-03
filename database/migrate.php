<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/vendor/autoload.php';
\App\Core\Env::load(dirname(__DIR__) . '/.env');

$host = \App\Core\Env::get('DB_HOST', '127.0.0.1');
$port = \App\Core\Env::get('DB_PORT', '5432');
$user = \App\Core\Env::get('DB_USER', 'postgres');
$pass = \App\Core\Env::get('DB_PASS', 'postgres');
$dbName = \App\Core\Env::get('DB_NAME', 'tandaku_db');
$sslMode = trim((string) \App\Core\Env::get('DB_SSLMODE', ''));
$sslSuffix = $sslMode !== '' ? ";sslmode={$sslMode}" : '';

$appEnv = strtolower(trim((string) \App\Core\Env::get('APP_ENV', 'local')));
$isProduction = ($appEnv === 'production');

$args = array_slice($argv, 1);
$isEmpty = in_array('--empty', $args, true);
$isFresh = in_array('--fresh', $args, true);
$isForce = in_array('--force', $args, true);
$explicitNoSeed = in_array('--no-seed', $args, true);
$explicitSeed = in_array('--seed', $args, true);
$shouldSeed = $explicitSeed ? true : (!$explicitNoSeed && !$isProduction);

echo "===========================================\n";
echo "   Tandaku - PostgreSQL Database Manager    \n";
echo "   Environment: {$appEnv}\n";
echo "===========================================\n";

if ($isProduction && ($isEmpty || $isFresh) && !$isForce) {
    echo "[DIBLOKIR] Mode destruktif (--fresh / --empty) tidak diizinkan pada APP_ENV=production tanpa flag --force.\n";
    exit(1);
}

try {
    // Prioritaskan koneksi langsung ke database aplikasi (kompatibel dengan Shared Hosting / Managed PostgreSQL)
    $appPdo = null;
    try {
        $appPdo = new PDO("pgsql:host={$host};port={$port};dbname={$dbName}{$sslSuffix}", $user, $pass, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]);
    } catch (PDOException $directErr) {
        // Fallback: buat database jika belum ada (lingkungan lokal / superuser PostgreSQL)
        $pdo = new PDO("pgsql:host={$host};port={$port};dbname=postgres{$sslSuffix}", $user, $pass, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        ]);

        $checkDbStmt = $pdo->prepare("SELECT 1 FROM pg_database WHERE datname = :dbname");
        $checkDbStmt->execute([':dbname' => $dbName]);
        if (!$checkDbStmt->fetch()) {
            $safeDbName = str_replace('"', '""', (string) $dbName);
            $pdo->exec("CREATE DATABASE \"{$safeDbName}\"");
            echo "[✓] Database '{$dbName}' berhasil dibuat.\n";
        }

        $appPdo = new PDO("pgsql:host={$host};port={$port};dbname={$dbName}{$sslSuffix}", $user, $pass, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]);
    }

    if ($isEmpty) {
        // Kosongkan seluruh tabel
        echo "Mengosongkan seluruh data tabel di database '{$dbName}'...\n";
        
        $tablesStmt = $appPdo->query("SELECT table_name FROM information_schema.tables WHERE table_schema = 'public' AND table_type = 'BASE TABLE'");
        $tables = $tablesStmt->fetchAll(PDO::FETCH_COLUMN);

        if (!empty($tables)) {
            $tableList = implode(', ', array_map(fn($t) => "\"$t\"", $tables));
            $appPdo->exec("TRUNCATE TABLE {$tableList} RESTART IDENTITY CASCADE");
            echo "[✓] Berhasil mengosongkan tabel: {$tableList}.\n";
        } else {
            echo "[i] Tidak ada tabel untuk dikosongkan.\n";
        }

        echo "\n🎉 Semua data berhasil dihapus (database kini kosong 0 baris)!\n";
        exit(0);
    }

    if ($isFresh) {
        // Reset skema public
        echo "Membersihkan skema lama (Clean Wipe public schema)...\n";
        $appPdo->exec("DROP SCHEMA public CASCADE; CREATE SCHEMA public; GRANT ALL ON SCHEMA public TO \"{$user}\"; GRANT ALL ON SCHEMA public TO public;");
        echo "[✓] Skema database berhasil dibersihkan total.\n";
    }

    // Normalisasi constraint role jika bukan fresh
    $hasUsers = $appPdo->query("SELECT 1 FROM information_schema.tables WHERE table_name = 'users'")->fetch();
    if ($hasUsers) {
        $appPdo->exec("ALTER TABLE users DROP CONSTRAINT IF EXISTS users_role_check");
        $appPdo->exec("UPDATE users SET role = 'super_admin' WHERE role = 'admin'");
        $appPdo->exec("UPDATE users SET role = 'mahasiswa_berpangkat' WHERE role = 'ketua'");
        $appPdo->exec("ALTER TABLE users ADD CONSTRAINT users_role_check CHECK (role IN ('super_admin', 'admin_prodi', 'admin_jurusan', 'dosen', 'mahasiswa_berpangkat', 'mahasiswa'))");
    }

    // Eksekusi schema.sql
    $schemaFile = __DIR__ . '/schema.sql';
    if (file_exists($schemaFile)) {
        echo "Mengeksekusi skema tabel dari database/schema.sql...\n";
        $schemaSql = file_get_contents($schemaFile);
        $appPdo->exec($schemaSql);
        echo "[✓] Skema tabel berhasil dibuat.\n";
    }

    // Eksekusi routines.sql (Trigger, Function, Stored Procedure)
    $routinesFile = __DIR__ . '/routines.sql';
    if (file_exists($routinesFile)) {
        echo "Mengeksekusi trigger, function, dan procedure dari database/routines.sql...\n";
        $routinesSql = file_get_contents($routinesFile);
        $appPdo->exec($routinesSql);
        echo "[✓] Trigger, function, dan stored procedure berhasil diterapkan.\n";
    }

    // Eksekusi seed.sql (otomatis dilewati pada produksi atau saat --no-seed)
    $seedFile = __DIR__ . '/seed.sql';
    if ($shouldSeed && file_exists($seedFile)) {
        if ($isProduction) {
            echo "[PERINGATAN] Menjalankan database/seed.sql di produksi atas permintaan eksplisit (--seed). Pastikan segera mengganti seluruh kata sandi/PIN bawaan!\n";
        }
        echo "Memasukkan data awal akun dari database/seed.sql...\n";
        $seedSql = file_get_contents($seedFile);
        $appPdo->exec($seedSql);
        echo "[✓] Data awal (seed) berhasil dimasukkan.\n";
    } elseif (!$shouldSeed) {
        echo "[i] Melewati database/seed.sql (mode produksi / --no-seed).\n";
    }

    // Backfill idempoten activated_at pada signing_steps untuk estimasi durasi TTD
    $hasActivatedAt = (bool) $appPdo->query("
        SELECT 1
        FROM information_schema.columns
        WHERE table_schema = 'public'
          AND table_name = 'signing_steps'
          AND column_name = 'activated_at'
    ")->fetchColumn();

    if ($hasActivatedAt) {
        $backfillStep1 = $appPdo->exec("
            UPDATE signing_steps ss
            SET activated_at = d.submitted_at
            FROM documents d
            WHERE d.id = ss.document_id
              AND ss.step_order = 1
              AND ss.activated_at IS NULL
        ");

        $backfillNext = $appPdo->exec("
            UPDATE signing_steps ss
            SET activated_at = COALESCE(
                (
                    SELECT prev.acted_at
                    FROM signing_steps prev
                    WHERE prev.document_id = ss.document_id
                      AND prev.step_order = ss.step_order - 1
                    LIMIT 1
                ),
                d.submitted_at
            )
            FROM documents d
            WHERE d.id = ss.document_id
              AND ss.step_order > 1
              AND ss.status IN ('active', 'completed', 'revision')
              AND ss.activated_at IS NULL
        ");

        echo "[✓] Backfill signing_steps.activated_at selesai (step 1: {$backfillStep1}, step >1: {$backfillNext}).\n";
    }

    if ($isProduction) {
        $userCount = (int) $appPdo->query("SELECT COUNT(*) FROM users")->fetchColumn();
        $posCount = (int) $appPdo->query("SELECT COUNT(*) FROM user_positions")->fetchColumn();
        echo "\n[✓] Ringkasan produksi: {$userCount} pengguna, {$posCount} data jabatan.\n";
    } else {
        // Verifikasi tabel users
        echo "\n--- Data Pengguna (Tabel users) ---\n";
        $usersStmt = $appPdo->query("SELECT id, name, email, role FROM users ORDER BY id ASC");
        $users = $usersStmt->fetchAll();
        foreach ($users as $u) {
            printf("  [ID %2d] %-30s | %-28s | %s\n", $u['id'], $u['name'], $u['email'], $u['role']);
        }

        // Verifikasi tabel user_positions
        echo "\n--- Data Jabatan Aktif (Tabel user_positions) ---\n";
        $posStmt = $appPdo->query("SELECT up.id, u.name, up.position_name, up.valid_from, up.valid_until FROM user_positions up JOIN users u ON u.id = up.user_id");
        $positions = $posStmt->fetchAll();
        foreach ($positions as $p) {
            printf("  [ID %2d] %-28s | %-36s | %s s/d %s\n", $p['id'], $p['name'], $p['position_name'], $p['valid_from'], $p['valid_until']);
        }
    }

    echo "\n===========================================\n";
    echo "🎉 Database siap digunakan!\n";
    echo "===========================================\n";

} catch (PDOException $e) {
    echo "\n[ERROR] Gagal memproses database: " . $e->getMessage() . "\n";
    exit(1);
}
