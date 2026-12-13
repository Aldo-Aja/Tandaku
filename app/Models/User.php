<?php

namespace App\Models;

use App\Core\Database;
use App\Helpers\Session;
use DateTimeImmutable;
use PDO;
use Throwable;

class User
{
    public const DEFAULT_DEMO_PIN_HASH = '$2y$10$R9y0lja8MbAYB/1HoHQqx.C.LK6gemB5kfEpmoPVUsQYedfm7Vy9C';
    public const MAX_PIN_ATTEMPTS = 5;
    public const PIN_LOCKOUT_SECONDS = 900;
    public const ALLOWED_EMAIL_DOMAIN = 'stu.pnj.ac.id';
    public const ALLOWED_EMAIL_DOMAIN_STAFF = 'tik.pnj.ac.id';

    public static function allowedEmailDomainForGroup(string $group): string
    {
        return match (strtolower(trim($group))) {
            'dosen', 'admin', 'super_admin', 'admin_prodi', 'admin_jurusan' => self::ALLOWED_EMAIL_DOMAIN_STAFF,
            default => self::ALLOWED_EMAIL_DOMAIN,
        };
    }
    public const ALLOWED_DOSEN_POSITIONS = [
        'Ketua Jurusan',
        'Sekretaris Jurusan',
        'Admin Jurusan',
        'Kepala Program Studi',
        'Admin',
        'Dosen Biasa',
    ];
    public const ALLOWED_PRODI_LIST = [
        'Teknik Informatika',
        'Teknik Multimedia Jaringan',
        'Teknik Multimedia Digital',
        'Rekayasa Keamanan Siber',
    ];
    public const PRODI_CLASS_PREFIX = [
        'Teknik Informatika'         => 'TI',
        'Teknik Multimedia Jaringan' => 'TMJ',
        'Teknik Multimedia Digital'  => 'TMD',
        'Rekayasa Keamanan Siber'    => 'RKS',
    ];
    public const ALLOWED_SEMESTERS = ['1', '2', '3', '4', '5', '6', '7', '8'];
    public const ALLOWED_CLASS_GROUPS = ['A', 'B', 'C', 'D', 'E', 'F', 'CCIT', 'MSU', 'LZPU'];

    /**
     * Normalisasi nama jabatan dosen (termasuk kompatibilitas data seed lama).
     */
    public static function normalizeAllowedDosenPosition(string $pos): string
    {
        $clean = trim($pos);
        if ($clean === '') {
            return '';
        }
        $lower = strtolower($clean);
        foreach (self::ALLOWED_DOSEN_POSITIONS as $allowed) {
            if (strtolower($allowed) === $lower) {
                return $allowed;
            }
        }
        if (str_contains($lower, 'ketua jurusan') || str_contains($lower, 'kajur')) {
            return 'Ketua Jurusan';
        }
        if (str_contains($lower, 'sekretaris') || str_contains($lower, 'sekre')) {
            return 'Sekretaris Jurusan';
        }
        if (str_contains($lower, 'admin jurusan')) {
            return 'Admin Jurusan';
        }
        if (str_contains($lower, 'koordinator prodi') || str_contains($lower, 'kaprodi') || str_contains($lower, 'ka program') || str_contains($lower, 'kepala program')) {
            return 'Kepala Program Studi';
        }
        if ($lower === 'admin') {
            return 'Admin';
        }
        if (str_contains($lower, 'dosen')) {
            return 'Dosen Biasa';
        }
        return $clean;
    }

    /**
     * Normalisasi nama program studi (termasuk kompatibilitas penulisan lama "Teknik Multimedia dan Jaringan").
     */
    public static function normalizeAllowedProdi(string $prodi): string
    {
        $clean = trim($prodi);
        if ($clean === '') {
            return '';
        }
        $lower = strtolower($clean);
        if ($lower === 'teknik multimedia dan jaringan') {
            return 'Teknik Multimedia Jaringan';
        }
        foreach (self::ALLOWED_PRODI_LIST as $allowed) {
            if (strtolower($allowed) === $lower) {
                return $allowed;
            }
        }
        return $clean;
    }

    /**
     * Ambil kode prefix kelas berdasarkan Program Studi (TI, TMJ, TMD, RKS).
     */
    public static function classPrefixForProdi(string $prodi): string
    {
        $normalized = self::normalizeAllowedProdi($prodi);
        return self::PRODI_CLASS_PREFIX[$normalized] ?? '';
    }

    private static ?bool $hasTanggalMasukColCache = null;

    /**
     * Cek ketersediaan kolom tanggal_masuk pada tabel users secara aman & ter-cache.
     */
    public static function hasTanggalMasukColumn(PDO $db): bool
    {
        if (self::$hasTanggalMasukColCache !== null) {
            return self::$hasTanggalMasukColCache;
        }
        try {
            $stmt = $db->query("
                SELECT 1
                FROM information_schema.columns
                WHERE table_schema = 'public'
                  AND table_name = 'users'
                  AND column_name = 'tanggal_masuk'
                LIMIT 1
            ");
            self::$hasTanggalMasukColCache = (bool) $stmt->fetchColumn();
        } catch (Throwable) {
            self::$hasTanggalMasukColCache = false;
        }
        return self::$hasTanggalMasukColCache;
    }

    /**
     * Normalisasi string tanggal (YYYY-MM-DD, DD-MM-YYYY, atau DD/MM/YYYY) menjadi ISO YYYY-MM-DD.
     */
    public static function normalizeDateInputToIso(string $raw): string
    {
        $clean = trim($raw);
        if ($clean === '') {
            return '';
        }
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $clean) === 1) {
            return self::parseIsoDate($clean) !== null ? $clean : '';
        }
        if (preg_match('/^(\d{2})[-\/](\d{2})[-\/](\d{4})$/', $clean, $m) === 1) {
            $iso = "{$m[3]}-{$m[2]}-{$m[1]}";
            return self::parseIsoDate($iso) !== null ? $iso : '';
        }
        return '';
    }

    /**
     * Hitung semester mahasiswa (1–8) otomatis setiap 6 bulan kalender sejak tanggal masuk pertama kali.
     */
    public static function calculateSemesterFromEntryDate(string $entryDateIso, ?DateTimeImmutable $asOf = null): int
    {
        $cleanIso = self::normalizeDateInputToIso($entryDateIso);
        if ($cleanIso === '') {
            return 1;
        }
        $tz = new \DateTimeZone('Asia/Jakarta');
        $entryDt = DateTimeImmutable::createFromFormat('!Y-m-d', $cleanIso, $tz);
        if (!$entryDt) {
            return 1;
        }
        $refDt = ($asOf ?? new DateTimeImmutable('today', $tz))->setTimezone($tz)->setTime(0, 0);
        if ($refDt <= $entryDt) {
            return 1;
        }
        $diff = $entryDt->diff($refDt);
        $monthsElapsed = ($diff->y * 12) + $diff->m;
        return max(1, min(8, intdiv($monthsElapsed, 6) + 1));
    }

    /**
     * Hitung kode kelas efektif (mis. "TI-3A") berdasarkan tanggal masuk (per 6 bulan) bila tersedia.
     */
    public static function resolveEffectiveKelas(?string $storedKelas, ?string $entryDateIso, ?string $prodi = null): string
    {
        $cleanKelas = strtoupper(trim((string) ($storedKelas ?? '')));
        $cleanEntry = self::normalizeDateInputToIso((string) ($entryDateIso ?? ''));
        if ($cleanEntry === '') {
            return $cleanKelas;
        }

        $prefix = '';
        $group = '';
        if (preg_match('/^([A-Z]{2,5})-([1-8])([A-F]|CCIT|MSU|LZPU)$/', $cleanKelas, $m) === 1) {
            $prefix = $m[1];
            $group = $m[3];
        } elseif ($prodi !== null && trim($prodi) !== '') {
            $prefix = self::classPrefixForProdi($prodi);
            if (preg_match('/^([A-F]|CCIT|MSU|LZPU)$/', $cleanKelas, $gm) === 1) {
                $group = $gm[1];
            }
        }

        if ($prefix === '' || $group === '') {
            return $cleanKelas;
        }

        $semester = self::calculateSemesterFromEntryDate($cleanEntry);
        return "{$prefix}-{$semester}{$group}";
    }

    /**
     * Ekspresi SQL PostgreSQL untuk menghitung kode kelas efektif secara dinamis dari tanggal_masuk.
     */
    private static function effectiveKelasSqlExpr(string $alias = 'u'): string
    {
        return "CASE
            WHEN {$alias}.tanggal_masuk IS NOT NULL AND {$alias}.kelas ~ '^[A-Z]{2,5}-[1-8]([A-F]|CCIT|MSU|LZPU)$' THEN
                regexp_replace(
                    {$alias}.kelas,
                    '^([A-Z]+)-[0-9]+([A-F]|CCIT|MSU|LZPU)$',
                    '\\1-' || LEAST(8, GREATEST(1,
                        (GREATEST(0, EXTRACT(YEAR FROM age(CURRENT_DATE, {$alias}.tanggal_masuk))::int * 12
                                     + EXTRACT(MONTH FROM age(CURRENT_DATE, {$alias}.tanggal_masuk))::int) / 6) + 1
                    ))::text || '\\2'
                )
            ELSE {$alias}.kelas
        END";
    }

    /**
     * Urai kode kelas terstruktur (mis. "TI-3A") menjadi komponen prefix, semester, dan rombel.
     *
     * @return ?array{prefix: string, semester: string, group: string}
     */
    public static function parseStructuredKelas(string $kelas): ?array
    {
        $clean = strtoupper(trim($kelas));
        if (preg_match('/^(TI|TMJ|TMD|RKS)-([1-8])([A-F]|CCIT|MSU|LZPU)$/', $clean, $m) !== 1) {
            return null;
        }
        return [
            'prefix'   => $m[1],
            'semester' => $m[2],
            'group'    => $m[3],
        ];
    }

    private static function hydrateEffectiveKelasOnUser(array $user): array
    {
        $rawEntry = !empty($user['tanggal_masuk']) ? substr((string) $user['tanggal_masuk'], 0, 10) : '';
        $user['tanggal_masuk'] = $rawEntry;
        $user['kelas'] = self::resolveEffectiveKelas(
            (string) ($user['kelas'] ?? ''),
            $rawEntry,
            (string) ($user['prodi'] ?? '')
        );
        return $user;
    }

    public static function findByEmail(string $email): ?array
    {
        $db = Database::getConnection();
        if (!$db) {
            return null;
        }

        $stmt = $db->prepare("SELECT * FROM users WHERE email = :email LIMIT 1");
        $stmt->execute([':email' => $email]);
        $user = $stmt->fetch();

        return $user ? self::hydrateEffectiveKelasOnUser($user) : null;
    }

    public static function findById(int|string $id): ?array
    {
        $db = Database::getConnection();
        if (!$db) {
            return null;
        }

        $stmt = $db->prepare("SELECT * FROM users WHERE id = :id LIMIT 1");
        $stmt->execute([':id' => $id]);
        $user = $stmt->fetch();

        return $user ? self::hydrateEffectiveKelasOnUser($user) : null;
    }

    // Ambil jabatan aktif pengguna
    public static function getActivePosition(int|string $userId): ?array
    {
        $db = Database::getConnection();
        if (!$db) {
            return null;
        }

        $stmt = $db->prepare("
            SELECT * FROM user_positions 
            WHERE user_id = :user_id 
              AND valid_from <= CURRENT_DATE 
              AND valid_until >= CURRENT_DATE 
            ORDER BY valid_until DESC 
            LIMIT 1
        ");
        $stmt->execute([':user_id' => $userId]);
        $position = $stmt->fetch();

        return $position ?: null;
    }

    /**
     * Periksa apakah pengguna memiliki wewenang aktif untuk menandatangani dokumen pada saat aksi.
     * Sesuai AGENTS.md §4 & §6.4: Mahasiswa Berpangkat diperiksa masa jabatan aktifnya di user_positions.
     */
    public static function hasActiveSigningAuthority(array $user): bool
    {
        if (isset($user['status']) && in_array(strtolower(trim((string) $user['status'])), ['inactive', 'suspended'], true)) {
            return false;
        }

        $role = (string) ($user['role'] ?? '');
        if (!in_array($role, ['dosen', 'mahasiswa_berpangkat'], true)) {
            return false;
        }

        if (!empty($user['position_expired'])) {
            return false;
        }

        if ($role === 'mahasiswa_berpangkat' && !empty($user['id'])) {
            $db = Database::getConnection();
            // Keamanan (MED-01 / Default Deny): bila DB tidak tersedia atau query jabatan gagal,
            // gagal-aman (false) agar jabatan kedaluwarsa tidak pernah lolos menandatangani.
            if (!$db) {
                return false;
            }
            try {
                if (self::getActivePosition((int) $user['id']) === null) {
                    return false;
                }
            } catch (\Throwable) {
                return false;
            }
        }

        return true;
    }

    /**
     * Ambil status penguncian PIN 6-digit pengguna saat ini (disimpan di PostgreSQL user_pins agar tahan hapus cookie/logout, dengan fallback Session untuk entitas non-DB).
     *
     * @return array{locked: bool, remaining_seconds: int, remaining_attempts: int, error: string}
     */
    public static function getPinLockStatus(array $user): array
    {
        $dbTarget = self::resolveDbPinLockContext($user);
        if ($dbTarget !== null) {
            $dbState = self::readDbPinLockState($dbTarget['db'], $dbTarget['user_id']);
            return [
                'locked'             => $dbState['locked'],
                'remaining_seconds'  => $dbState['remaining_seconds'],
                'remaining_attempts' => $dbState['remaining_attempts'],
                'error'              => $dbState['error'],
            ];
        }

        $email = strtolower(trim((string) ($user['email'] ?? 'unknown')));
        $rateKey = 'pin_rate_limit_' . md5($email);
        $now = time();

        $rateState = Session::get($rateKey, null);
        if (!is_array($rateState)) {
            return [
                'locked'             => false,
                'remaining_seconds'  => 0,
                'remaining_attempts' => self::MAX_PIN_ATTEMPTS,
                'error'              => '',
            ];
        }

        $firstAt = (int) ($rateState['first_at'] ?? $now);
        $attempts = (int) ($rateState['count'] ?? 0);
        $lockedUntil = (int) ($rateState['locked_until'] ?? 0);

        if ($attempts >= self::MAX_PIN_ATTEMPTS) {
            $effectiveUntil = $lockedUntil > 0 ? $lockedUntil : ($firstAt + self::PIN_LOCKOUT_SECONDS);
            $remainingSeconds = $effectiveUntil - $now;
            if ($remainingSeconds <= 0) {
                Session::remove($rateKey);
                return [
                    'locked'             => false,
                    'remaining_seconds'  => 0,
                    'remaining_attempts' => self::MAX_PIN_ATTEMPTS,
                    'error'              => '',
                ];
            }

            return [
                'locked'             => true,
                'remaining_seconds'  => $remainingSeconds,
                'remaining_attempts' => 0,
                'error'              => 'Terlalu banyak percobaan PIN yang gagal. Akun pengesahan dikunci sementara selama 15 menit demi keamanan.',
            ];
        }

        if (($now - $firstAt) >= self::PIN_LOCKOUT_SECONDS) {
            Session::remove($rateKey);
            return [
                'locked'             => false,
                'remaining_seconds'  => 0,
                'remaining_attempts' => self::MAX_PIN_ATTEMPTS,
                'error'              => '',
            ];
        }

        return [
            'locked'             => false,
            'remaining_seconds'  => 0,
            'remaining_attempts' => max(0, self::MAX_PIN_ATTEMPTS - $attempts),
            'error'              => '',
        ];
    }

    /**
     * Verifikasi PIN 6-digit penandatangan dengan password_verify dan pembatasan percobaan (persisten di PostgreSQL user_pins).
     */
    public static function verifyPin(array $user, string $pin): array
    {
        $lockStatus = self::getPinLockStatus($user);
        if ($lockStatus['locked']) {
            return [
                'ok'          => false,
                'locked'      => true,
                'remaining'   => 0,
                'retry_after' => $lockStatus['remaining_seconds'],
                'error'       => $lockStatus['error'],
            ];
        }

        $cleanPin = trim($pin);
        if (preg_match('/^\d{6}$/', $cleanPin) !== 1) {
            return [
                'ok'          => false,
                'locked'      => false,
                'remaining'   => $lockStatus['remaining_attempts'],
                'retry_after' => 0,
                'error'       => 'PIN otorisasi wajib terdiri dari tepat 6 digit angka.',
            ];
        }

        $pinHash = self::resolvePinHash($user);
        if ($pinHash === null || $pinHash === '') {
            return [
                'ok'          => false,
                'locked'      => false,
                'remaining'   => $lockStatus['remaining_attempts'],
                'retry_after' => 0,
                'error'       => 'PIN otorisasi 6-digit Anda belum diatur. Silakan buat PIN melalui menu Kelola TTD & PIN (Atur Ulang PIN) terlebih dahulu.',
            ];
        }
        $dbTarget = self::resolveDbPinLockContext($user);

        if (!password_verify($cleanPin, $pinHash)) {
            if ($dbTarget !== null) {
                $recorded = self::recordDbPinFailure($dbTarget['db'], $dbTarget['user_id'], $pinHash);
                return [
                    'ok'          => false,
                    'locked'      => $recorded['locked'],
                    'remaining'   => $recorded['remaining'],
                    'retry_after' => $recorded['retry_after'],
                    'error'       => $recorded['locked']
                        ? 'Terlalu banyak percobaan PIN yang gagal. Akun pengesahan dikunci sementara selama 15 menit demi keamanan.'
                        : "PIN 6-digit yang Anda masukkan tidak sesuai. Sisa percobaan: {$recorded['remaining']}.",
                ];
            }

            $email = strtolower(trim((string) ($user['email'] ?? 'unknown')));
            $rateKey = 'pin_rate_limit_' . md5($email);
            $now = time();
            $rateState = Session::get($rateKey, ['count' => 0, 'first_at' => $now]);
            if (!is_array($rateState)) {
                $rateState = ['count' => 0, 'first_at' => $now];
            }
            $firstAt = (int) ($rateState['first_at'] ?? $now);
            $attempts = (int) ($rateState['count'] ?? 0);
            if (($now - $firstAt) >= self::PIN_LOCKOUT_SECONDS) {
                $attempts = 0;
                $firstAt = $now;
            }
            $attempts++;
            $remaining = max(0, self::MAX_PIN_ATTEMPTS - $attempts);
            $isLocked = ($remaining === 0);
            $newState = [
                'count'    => $attempts,
                'first_at' => $firstAt,
            ];
            if ($isLocked) {
                $newState['locked_until'] = $now + self::PIN_LOCKOUT_SECONDS;
            }
            Session::set($rateKey, $newState);

            return [
                'ok'          => false,
                'locked'      => $isLocked,
                'remaining'   => $remaining,
                'retry_after' => $isLocked ? self::PIN_LOCKOUT_SECONDS : 0,
                'error'       => $isLocked
                    ? 'Terlalu banyak percobaan PIN yang gagal. Akun pengesahan dikunci sementara selama 15 menit demi keamanan.'
                    : "PIN 6-digit yang Anda masukkan tidak sesuai. Sisa percobaan: {$remaining}.",
            ];
        }

        if ($dbTarget !== null) {
            self::resetDbPinFailures($dbTarget['db'], $dbTarget['user_id']);
        }
        $email = strtolower(trim((string) ($user['email'] ?? 'unknown')));
        Session::remove('pin_rate_limit_' . md5($email));

        return [
            'ok'          => true,
            'locked'      => false,
            'remaining'   => self::MAX_PIN_ATTEMPTS,
            'retry_after' => 0,
            'error'       => '',
        ];
    }

    /**
     * Cek apakah pengguna nyata terdaftar di PostgreSQL dan tabel user_pins memiliki kolom cooldown.
     *
     * @return array{db: PDO, user_id: int}|null
     */
    private static function resolveDbPinLockContext(array $user): ?array
    {
        $db = Database::getConnection();
        if (!$db) {
            return null;
        }

        try {
            $colCount = (int) $db->query("
                SELECT COUNT(*)
                FROM information_schema.columns
                WHERE table_schema = 'public'
                  AND table_name = 'user_pins'
                  AND column_name IN ('failed_attempts', 'first_failed_at', 'locked_until')
            ")->fetchColumn();
            if ($colCount < 3) {
                return null;
            }

            $uid = !empty($user['id']) ? (int) $user['id'] : 0;
            if ($uid > 0) {
                $chk = $db->prepare("SELECT id FROM users WHERE id = :id LIMIT 1");
                $chk->execute([':id' => $uid]);
                $found = $chk->fetchColumn();
                if ($found !== false) {
                    return ['db' => $db, 'user_id' => (int) $found];
                }
                return null;
            }

            $email = strtolower(trim((string) ($user['email'] ?? '')));
            if ($email !== '') {
                $chk = $db->prepare("SELECT id FROM users WHERE LOWER(email) = :email LIMIT 1");
                $chk->execute([':email' => $email]);
                $found = $chk->fetchColumn();
                if ($found !== false) {
                    return ['db' => $db, 'user_id' => (int) $found];
                }
            }
        } catch (Throwable) {
            return null;
        }

        return null;
    }

    /**
     * Baca status percobaan gagal dan sisa waktu kunci dari tabel user_pins.
     *
     * @return array{locked: bool, remaining_seconds: int, remaining_attempts: int, error: string}
     */
    private static function readDbPinLockState(PDO $db, int $userId): array
    {
        $stmt = $db->prepare("
            SELECT is_locked, failed_attempts, remaining_attempts, remaining_seconds
            FROM fn_check_pin_lock(:user_id, :max_attempts, :lockout_secs)
        ");
        $stmt->execute([
            ':user_id'      => $userId,
            ':max_attempts' => self::MAX_PIN_ATTEMPTS,
            ':lockout_secs' => self::PIN_LOCKOUT_SECONDS,
        ]);
        $row = $stmt->fetch();

        if (!is_array($row)) {
            return [
                'locked'             => false,
                'remaining_seconds'  => 0,
                'remaining_attempts' => self::MAX_PIN_ATTEMPTS,
                'error'              => '',
            ];
        }

        $isLocked = !empty($row['is_locked']);
        $remainingSeconds = max(0, (int) ($row['remaining_seconds'] ?? 0));
        $remainingAttempts = max(0, (int) ($row['remaining_attempts'] ?? self::MAX_PIN_ATTEMPTS));

        return [
            'locked'             => $isLocked,
            'remaining_seconds'  => $isLocked ? min(self::PIN_LOCKOUT_SECONDS, max(1, $remainingSeconds)) : 0,
            'remaining_attempts' => $isLocked ? 0 : $remainingAttempts,
            'error'              => $isLocked
                ? 'Terlalu banyak percobaan PIN yang gagal. Akun pengesahan dikunci sementara selama 15 menit demi keamanan.'
                : '',
        ];
    }

    /**
     * Catat kegagalan verifikasi PIN ke PostgreSQL secara atomik melalui fn_record_pin_failure().
     *
     * @return array{locked: bool, remaining: int, retry_after: int}
     */
    private static function recordDbPinFailure(PDO $db, int $userId, string $fallbackPinHash): array
    {
        $stmt = $db->prepare("
            SELECT is_locked, failed_attempts, remaining_attempts, remaining_seconds
            FROM fn_record_pin_failure(:user_id, :pin_hash, :max_attempts, :lockout_secs)
        ");
        $stmt->execute([
            ':user_id'      => $userId,
            ':pin_hash'     => $fallbackPinHash,
            ':max_attempts' => self::MAX_PIN_ATTEMPTS,
            ':lockout_secs' => self::PIN_LOCKOUT_SECONDS,
        ]);
        $row = $stmt->fetch();
        $isLocked = is_array($row) && !empty($row['is_locked']);
        $remaining = is_array($row) ? max(0, (int) ($row['remaining_attempts'] ?? 0)) : max(0, self::MAX_PIN_ATTEMPTS - 1);
        $retryAfter = $isLocked
            ? max(1, (int) ($row['remaining_seconds'] ?? self::PIN_LOCKOUT_SECONDS))
            : 0;

        return [
            'locked'      => $isLocked,
            'remaining'   => $remaining,
            'retry_after' => $retryAfter,
        ];
    }

    private static function resetDbPinFailures(PDO $db, int $userId): void
    {
        try {
            $stmt = $db->prepare("SELECT fn_reset_pin_attempts(:user_id)");
            $stmt->execute([':user_id' => $userId]);
        } catch (Throwable) {
            // Abaikan bila tabel/fungsi belum tersedia
        }
    }

    /**
     * Perbarui PIN 6-digit penandatangan setelah memverifikasi PIN sebelumnya.
     */
    public static function updatePin(array $user, string $oldPin, string $newPin, string $confirmPin): array
    {
        $oldCheck = self::verifyPin($user, $oldPin);
        if (!$oldCheck['ok']) {
            return $oldCheck;
        }

        $cleanOld = trim($oldPin);
        $cleanNew = trim($newPin);
        $cleanConfirm = trim($confirmPin);

        if (preg_match('/^\d{6}$/', $cleanNew) !== 1) {
            return [
                'ok'    => false,
                'error' => 'PIN terbaru wajib terdiri dari tepat 6 digit angka.',
            ];
        }

        if (!hash_equals($cleanNew, $cleanConfirm)) {
            return [
                'ok'    => false,
                'error' => 'Verifikasi PIN terbaru tidak cocok dengan PIN terbaru.',
            ];
        }

        if (hash_equals($cleanOld, $cleanNew)) {
            return [
                'ok'    => false,
                'error' => 'PIN terbaru tidak boleh sama dengan PIN sebelumnya.',
            ];
        }

        $newHash = password_hash($cleanNew, PASSWORD_DEFAULT);
        $email = strtolower(trim((string) ($user['email'] ?? '')));

        if (!empty($user['id'])) {
            $db = Database::getConnection();
            if ($db) {
                try {
                    $stmt = $db->prepare("
                        INSERT INTO user_pins (user_id, pin_hash, created_at, updated_at)
                        VALUES (:user_id, :pin_hash, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)
                        ON CONFLICT (user_id) DO UPDATE
                        SET pin_hash = EXCLUDED.pin_hash,
                            updated_at = CURRENT_TIMESTAMP
                    ");
                    $stmt->execute([
                        ':user_id'  => (int) $user['id'],
                        ':pin_hash' => $newHash,
                    ]);
                } catch (Throwable) {
                    return [
                        'ok'    => false,
                        'error' => 'Gagal menyimpan pembaruan PIN ke basis data. Silakan coba kembali.',
                    ];
                }
            }
        }

        if ($email !== '') {
            $sessionPins = Session::get('user_pin_hashes', []);
            if (!is_array($sessionPins)) {
                $sessionPins = [];
            }
            $sessionPins[$email] = $newHash;
            Session::set('user_pin_hashes', $sessionPins);
        }

        return [
            'ok'    => true,
            'error' => '',
        ];
    }

    /**
     * Reset PIN 6-digit penandatangan setelah memverifikasi password akun dengan password_verify.
     * Juga mereset status lockout PIN jika sebelumnya terkunci akibat lupa/salah PIN.
     */
    public static function resetPin(array $user, string $password, string $newPin, string $confirmPin): array
    {
        $userId = !empty($user['id']) ? (int) $user['id'] : 0;
        $email = strtolower(trim((string) ($user['email'] ?? 'unknown')));
        $rateIdent = $userId > 0 ? ('uid:' . $userId) : ('email:' . $email);
        $resetRateKey = \App\Helpers\RateLimiter::key('pin_reset', $rateIdent);

        $rateCheck = \App\Helpers\RateLimiter::check($resetRateKey, self::MAX_PIN_ATTEMPTS, self::PIN_LOCKOUT_SECONDS);
        if (!$rateCheck['allowed']) {
            return [
                'ok'    => false,
                'error' => 'Terlalu banyak percobaan kata sandi yang gagal. Fitur Atur Ulang PIN dikunci sementara selama 15 menit demi keamanan.',
            ];
        }

        if ($password === '') {
            return [
                'ok'    => false,
                'error' => 'Kata sandi akun wajib diisi untuk mengatur ulang PIN.',
            ];
        }

        $cleanNew = trim($newPin);
        $cleanConfirm = trim($confirmPin);

        if (preg_match('/^\d{6}$/', $cleanNew) !== 1) {
            return [
                'ok'    => false,
                'error' => 'PIN terbaru wajib terdiri dari tepat 6 digit angka.',
            ];
        }

        if (!hash_equals($cleanNew, $cleanConfirm)) {
            return [
                'ok'    => false,
                'error' => 'Verifikasi PIN terbaru tidak cocok dengan PIN terbaru.',
            ];
        }

        if ($userId <= 0) {
            return [
                'ok'    => false,
                'error' => 'Identitas akun pengguna tidak valid.',
            ];
        }

        $db = Database::getConnection();
        if (!$db) {
            return [
                'ok'    => false,
                'error' => 'Koneksi basis data tidak tersedia. Silakan coba kembali.',
            ];
        }

        try {
            $db->beginTransaction();

            $stmt = $db->prepare("SELECT id, name, email, role, password_hash FROM users WHERE id = :id FOR UPDATE");
            $stmt->execute([':id' => $userId]);
            $existing = $stmt->fetch();

            if (!$existing) {
                $db->rollBack();
                return [
                    'ok'    => false,
                    'error' => 'Akun pengguna tidak ditemukan di basis data.',
                ];
            }

            if (!password_verify($password, (string) ($existing['password_hash'] ?? ''))) {
                $db->rollBack();

                $hit = \App\Helpers\RateLimiter::hit(
                    $resetRateKey,
                    self::MAX_PIN_ATTEMPTS,
                    self::PIN_LOCKOUT_SECONDS,
                    self::PIN_LOCKOUT_SECONDS
                );
                $remaining = (int) ($hit['remaining'] ?? 0);

                return [
                    'ok'    => false,
                    'error' => $remaining === 0
                        ? 'Terlalu banyak percobaan kata sandi yang gagal. Fitur Atur Ulang PIN dikunci sementara selama 15 menit demi keamanan.'
                        : "Kata sandi akun yang Anda masukkan tidak sesuai. Sisa percobaan: {$remaining}.",
                ];
            }

            $newHash = password_hash($cleanNew, PASSWORD_DEFAULT);

            $pinStmt = $db->prepare("
                INSERT INTO user_pins (user_id, pin_hash, created_at, updated_at)
                VALUES (:user_id, :pin_hash, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)
                ON CONFLICT (user_id) DO UPDATE
                SET pin_hash = EXCLUDED.pin_hash,
                    updated_at = CURRENT_TIMESTAMP
            ");
            $pinStmt->execute([
                ':user_id'  => $userId,
                ':pin_hash' => $newHash,
            ]);

            self::resetDbPinFailures($db, $userId);

            $activity = sprintf(
                'Keamanan Akun: %s mengatur ulang PIN 6-digit melalui verifikasi kata sandi',
                (string) ($existing['name'] ?? 'Pengguna')
            );
            $payloadHash = hash('sha256', (string) json_encode([
                'action'  => 'reset_pin',
                'user_id' => $userId,
            ], JSON_UNESCAPED_UNICODE));
            self::appendAuditLog($db, $existing, $activity, $payloadHash, 'VALID');

            $db->commit();
        } catch (Throwable) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            return [
                'ok'    => false,
                'error' => 'Gagal mengatur ulang PIN ke basis data. Silakan coba kembali.',
            ];
        }

        \App\Helpers\RateLimiter::clear($resetRateKey);
        $cleanEmail = strtolower(trim((string) ($user['email'] ?? '')));
        if ($cleanEmail !== '') {
            Session::remove('pin_rate_limit_' . md5($cleanEmail));
            $sessionPins = Session::get('user_pin_hashes', []);
            if (!is_array($sessionPins)) {
                $sessionPins = [];
            }
            $sessionPins[$cleanEmail] = $newHash;
            Session::set('user_pin_hashes', $sessionPins);
        }

        return [
            'ok'    => true,
            'error' => '',
        ];
    }

    /**
     * Ambil status tanda tangan digital aktif & riwayat masa aktif sertifikat TTD pengguna.
     */
    public static function getSignatureState(array $user): array
    {
        $today = new DateTimeImmutable('today');
        $records = self::loadSignatureRecords($user);

        if (empty($records)) {
            return [
                'preview_src' => '',
                'is_default'  => false,
                'active_cert' => null,
                'history'     => [],
            ];
        }

        $activeCert = null;
        $previewSrc = '';
        $isDefault = false;
        $history = [];

        foreach ($records as $rec) {
            $validUntilStr = (string) ($rec['valid_until'] ?? '');
            $validUntil = DateTimeImmutable::createFromFormat('!Y-m-d', $validUntilStr);
            $status = (string) ($rec['status'] ?? 'inactive');

            $isStillActive = ($status === 'active' && $validUntil !== false && $validUntil >= $today);
            if ($isStillActive && $activeCert === null) {
                $daysLeft = max(0, (int) $today->diff($validUntil)->format('%r%a'));
                $badgeText = $daysLeft === 0 ? 'HARI INI' : ($daysLeft . ' HARI');
                $subText = $daysLeft === 0
                    ? 'Berlaku Hingga Hari Ini (' . $validUntil->format('d-m-Y') . ')'
                    : 'Aktif Selama ' . $daysLeft . ' Hari (s/d ' . $validUntil->format('d-m-Y') . ')';
                $activeCert = [
                    'badge'       => $badgeText,
                    'title'       => 'Masa Aktif Sertifikat TTD',
                    'subtitle'    => $subText,
                    'valid_until' => $validUntil->format('Y-m-d'),
                    'days_left'   => $daysLeft,
                ];
                if (!empty($rec['signature_image'])) {
                    $previewSrc = (string) $rec['signature_image'];
                    $isDefault = false;
                }
                continue;
            }

            if (count($history) < 2) {
                $isNaturalExpiry = ($status === 'active' && $validUntil !== false && $validUntil < $today && empty($rec['deactivated_at']));
                $refRaw = $isNaturalExpiry
                    ? $validUntilStr
                    : (string) ($rec['deactivated_at'] ?? $rec['updated_at'] ?? $validUntilStr);
                $refDateStr = substr($refRaw, 0, 10);
                $refDate = DateTimeImmutable::createFromFormat('!Y-m-d', $refDateStr) ?: $today;
                $daysAgo = max(0, (int) $refDate->diff($today)->format('%r%a'));
                $historySubtitle = $daysAgo === 0
                    ? 'Dinonaktifkan Hari Ini (' . $refDate->format('d-m-Y') . ')'
                    : ($isNaturalExpiry
                        ? 'Kedaluwarsa ' . $daysAgo . ' Hari Lalu'
                        : 'Nonaktif ' . $daysAgo . ' Hari Lalu');

                $history[] = [
                    'badge'    => 'NonAktif',
                    'title'    => 'Masa Aktif Sertifikat TTD',
                    'subtitle' => $historySubtitle,
                ];
            }
        }

        return [
            'preview_src' => $previewSrc,
            'is_default'  => $isDefault,
            'active_cert' => $activeCert,
            'history'     => $history,
        ];
    }

    /**
     * Perbarui tanda tangan digital (HTML5 Canvas PNG) beserta masa berlaku setelah verifikasi PIN 6-digit.
     */
    public static function updateSignature(array $user, string $signatureData, string $validUntilIso, string $pin): array
    {
        $cleanData = trim($signatureData);
        $prefix = 'data:image/png;base64,';
        if (!str_starts_with($cleanData, $prefix)) {
            return [
                'ok'    => false,
                'error' => 'Silakan goreskan tanda tangan pada kanvas terlebih dahulu (format PNG wajib).',
            ];
        }

        $b64 = substr($cleanData, strlen($prefix));
        $rawPng = base64_decode($b64, true);
        if ($rawPng === false || strlen($rawPng) < 64 || strlen($rawPng) > 524288) {
            return [
                'ok'    => false,
                'error' => 'Data gambar tanda tangan tidak valid atau melebihi batas ukuran 512 KB.',
            ];
        }

        if (!str_starts_with($rawPng, "\x89PNG\r\n\x1a\n")) {
            return [
                'ok'    => false,
                'error' => 'Berkas tanda tangan kanvas bukan citra PNG yang sah.',
            ];
        }

        $imgInfo = @getimagesizefromstring($rawPng);
        if (
            !is_array($imgInfo)
            || ($imgInfo['mime'] ?? '') !== 'image/png'
            || (int) ($imgInfo[0] ?? 0) <= 0
            || (int) ($imgInfo[1] ?? 0) <= 0
            || (int) ($imgInfo[0] ?? 0) > 4096
            || (int) ($imgInfo[1] ?? 0) > 4096
            || ((int) ($imgInfo[0] ?? 0) * (int) ($imgInfo[1] ?? 0)) > 2500000
        ) {
            return [
                'ok'    => false,
                'error' => 'Struktur atau dimensi citra PNG tanda tangan tidak valid (maksimal 4096x4096 piksel).',
            ];
        }

        $trimResult = \App\Services\PdfSignatureStamper::inspectAndTrimPng($rawPng, 6);
        if (!$trimResult['has_ink'] && ((int) $imgInfo[0] > 4 || (int) $imgInfo[1] > 4)) {
            return [
                'ok'    => false,
                'error' => 'Silakan goreskan tanda tangan pada kanvas terlebih dahulu.',
            ];
        }
        $rawPng = $trimResult['png'];

        $cleanDate = trim($validUntilIso);
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $cleanDate) !== 1) {
            return [
                'ok'    => false,
                'error' => 'Tanggal berlaku sampai wajib diisi dengan format yang valid.',
            ];
        }

        $validUntilDate = DateTimeImmutable::createFromFormat('!Y-m-d', $cleanDate);
        $today = new DateTimeImmutable('today');
        $maxDate = $today->modify('+1825 days');
        if (!$validUntilDate || $validUntilDate->format('Y-m-d') !== $cleanDate) {
            return [
                'ok'    => false,
                'error' => 'Tanggal berlaku sampai tidak valid.',
            ];
        }

        if ($validUntilDate < $today) {
            return [
                'ok'    => false,
                'error' => 'Tanggal berlaku sampai tidak boleh berada di masa lalu.',
            ];
        }

        if ($validUntilDate > $maxDate) {
            return [
                'ok'    => false,
                'error' => 'Masa berlaku tanda tangan maksimal 5 tahun dari hari ini.',
            ];
        }

        $pinCheck = self::verifyPin($user, $pin);
        if (!$pinCheck['ok']) {
            return $pinCheck;
        }

        $canonicalPngUri = $prefix . base64_encode($rawPng);
        $email = strtolower(trim((string) ($user['email'] ?? '')));
        $persistedToDb = false;

        if (!empty($user['id'])) {
            $db = Database::getConnection();
            if ($db) {
                try {
                    $tblExists = $db->query("SELECT 1 FROM information_schema.tables WHERE table_schema = 'public' AND table_name = 'user_signatures'")->fetchColumn();
                    if ($tblExists) {
                        $db->beginTransaction();
                        // Trigger trg_user_signatures_deactivate_old otomatis menonaktifkan TTD aktif lama milik user ini
                        $insStmt = $db->prepare("
                            INSERT INTO user_signatures (user_id, signature_image, valid_from, valid_until, status)
                            VALUES (:user_id, :signature_image, CURRENT_DATE, :valid_until, 'active')
                        ");
                        $insStmt->execute([
                            ':user_id'         => (int) $user['id'],
                            ':signature_image' => $canonicalPngUri,
                            ':valid_until'     => $cleanDate,
                        ]);
                        $db->commit();
                        $persistedToDb = true;
                    }
                } catch (Throwable) {
                    if ($db->inTransaction()) {
                        $db->rollBack();
                    }
                    return [
                        'ok'    => false,
                        'error' => 'Gagal menyimpan pembaruan tanda tangan ke basis data. Silakan coba kembali.',
                    ];
                }
            }
        }

        if (!$persistedToDb && $email !== '') {
            $sessionSigs = Session::get('user_signatures', []);
            if (!is_array($sessionSigs)) {
                $sessionSigs = [];
            }
            $userList = is_array($sessionSigs[$email] ?? null) ? $sessionSigs[$email] : [];
            $todayIso = $today->format('Y-m-d');
            foreach ($userList as &$item) {
                if (($item['status'] ?? '') === 'active') {
                    $item['status'] = 'inactive';
                    $item['deactivated_at'] = $todayIso;
                    $item['updated_at'] = $todayIso;
                }
            }
            unset($item);

            array_unshift($userList, [
                'signature_image' => $canonicalPngUri,
                'valid_from'      => $todayIso,
                'valid_until'     => $cleanDate,
                'status'          => 'active',
                'deactivated_at'  => null,
                'updated_at'      => $todayIso,
            ]);
            $sessionSigs[$email] = $userList;
            Session::set('user_signatures', $sessionSigs);
        }

        return [
            'ok'    => true,
            'error' => '',
        ];
    }

    /**
     * Normalisasi data URI PNG tanda tangan agar ruang kosong transparan di sekeliling goresan dipangkas.
     */
    public static function normalizeSignatureDataUri(string $dataUri): string
    {
        $prefix = 'data:image/png;base64,';
        $clean = trim($dataUri);
        if (!str_starts_with($clean, $prefix)) {
            return $dataUri;
        }
        $raw = base64_decode(substr($clean, strlen($prefix)), true);
        if ($raw === false || !str_starts_with($raw, "\x89PNG\r\n\x1a\n")) {
            return $dataUri;
        }
        if (str_contains($raw, \App\Services\PdfSignatureStamper::TRIMMED_MARKER)) {
            return $clean;
        }
        $trimmed = \App\Services\PdfSignatureStamper::trimTransparentPng($raw, 6);
        if ($trimmed === $raw) {
            return $clean;
        }
        return $prefix . base64_encode($trimmed);
    }

    private static function loadSignatureRecords(array $user): array
    {
        if (!empty($user['id'])) {
            $db = Database::getConnection();
            if ($db) {
                try {
                    $tblExists = $db->query("SELECT 1 FROM information_schema.tables WHERE table_schema = 'public' AND table_name = 'user_signatures'")->fetchColumn();
                    if ($tblExists) {
                        $stmt = $db->prepare("
                            SELECT id, signature_image, valid_from, valid_until, status, deactivated_at, updated_at
                            FROM user_signatures
                            WHERE user_id = :user_id
                            ORDER BY id DESC
                            LIMIT 10
                        ");
                        $stmt->execute([':user_id' => (int) $user['id']]);
                        $rows = $stmt->fetchAll();
                        if (!empty($rows)) {
                            foreach ($rows as &$row) {
                                $rawUri = (string) ($row['signature_image'] ?? '');
                                if ($rawUri !== '') {
                                    $normalizedUri = self::normalizeSignatureDataUri($rawUri);
                                    if ($normalizedUri !== $rawUri) {
                                        $row['signature_image'] = $normalizedUri;
                                        if (!empty($row['id'])) {
                                            try {
                                                $upStmt = $db->prepare("UPDATE user_signatures SET signature_image = :img WHERE id = :id");
                                                $upStmt->execute([
                                                    ':img' => $normalizedUri,
                                                    ':id'  => (int) $row['id'],
                                                ]);
                                            } catch (Throwable) {
                                                // Abaikan bila gagal memperbarui cache citra yang sudah dinormalisasi
                                            }
                                        }
                                    }
                                }
                            }
                            unset($row);
                            return $rows;
                        }
                    }
                } catch (Throwable) {
                    // Fallback ke session jika query DB belum tersedia
                }
            }
        }

        $email = strtolower(trim((string) ($user['email'] ?? '')));
        if ($email !== '') {
            $sessionSigs = Session::get('user_signatures', []);
            if (is_array($sessionSigs) && !empty($sessionSigs[$email]) && is_array($sessionSigs[$email])) {
                $changed = false;
                foreach ($sessionSigs[$email] as &$sRow) {
                    if (is_array($sRow) && !empty($sRow['signature_image'])) {
                        $norm = self::normalizeSignatureDataUri((string) $sRow['signature_image']);
                        if ($norm !== $sRow['signature_image']) {
                            $sRow['signature_image'] = $norm;
                            $changed = true;
                        }
                    }
                }
                unset($sRow);
                if ($changed) {
                    Session::set('user_signatures', $sessionSigs);
                }
                return $sessionSigs[$email];
            }
        }

        return [];
    }

    private static function resolvePinHash(array $user): ?string
    {
        if (!empty($user['pin_hash']) && is_string($user['pin_hash'])) {
            return $user['pin_hash'];
        }

        if (!empty($user['id'])) {
            $db = Database::getConnection();
            if ($db) {
                try {
                    $stmt = $db->prepare("SELECT pin_hash FROM user_pins WHERE user_id = :user_id LIMIT 1");
                    $stmt->execute([':user_id' => (int) $user['id']]);
                    $hash = $stmt->fetchColumn();
                    if (is_string($hash) && $hash !== '') {
                        return $hash;
                    }
                    // Keamanan (HIGH-04): jika user belum memiliki baris PIN di DB, gagal-aman (null),
                    // jangan pernah fallback ke hash PIN demo hardcoded (123456).
                    return null;
                } catch (\Throwable) {
                    return null;
                }
            }
        }

        $email = strtolower(trim((string) ($user['email'] ?? '')));
        if ($email !== '') {
            $sessionPins = Session::get('user_pin_hashes', []);
            if (is_array($sessionPins) && !empty($sessionPins[$email]) && is_string($sessionPins[$email])) {
                return $sessionPins[$email];
            }
        }

        return null;
    }

    public static function isSuperAdminRole(string $role): bool
    {
        return in_array($role, ['super_admin', 'admin_jurusan'], true);
    }

    public static function isAdminRole(string $role): bool
    {
        return in_array($role, ['super_admin', 'admin_prodi', 'admin_jurusan'], true);
    }

    /**
     * Kembalikan cakupan prodi untuk Admin Prodi, atau null untuk Super Admin.
     */
    public static function resolveAdminProdiScope(array $user): ?string
    {
        $role = (string) ($user['role'] ?? '');
        if (self::isSuperAdminRole($role)) {
            return null;
        }
        if ($role === 'admin_prodi') {
            return trim((string) ($user['prodi'] ?? ''));
        }
        return '';
    }

    /**
     * Ringkasan metrik peran dari data aktual PostgreSQL (mendukung filter prodi untuk Admin Prodi).
     */
    public static function roleManagementSummary(?string $prodiScope = null): array
    {
        $isScoped = ($prodiScope !== null);
        $totalRolesCount = $isScoped ? 2 : 3;

        $default = [
            'total_roles'     => $totalRolesCount,
            'total_users'     => 0,
            'active_roles'    => 0,
            'mahasiswa_count' => 0,
            'dosen_count'     => 0,
            'admin_count'     => 0,
        ];

        $db = Database::getConnection();
        if (!$db) {
            return $default;
        }

        try {
            $hasStatus = (bool) $db->query("
                SELECT 1
                FROM information_schema.columns
                WHERE table_schema = 'public' AND table_name = 'users' AND column_name = 'status'
            ")->fetchColumn();

            $activeExpr = $hasStatus ? "COALESCE(status, 'active') = 'active'" : "TRUE";

            if ($isScoped) {
                $cleanScope = trim($prodiScope);
                if ($cleanScope === '') {
                    return $default;
                }
                $stmt = $db->prepare("
                    SELECT
                        COALESCE(SUM(CASE WHEN role IN ('mahasiswa', 'mahasiswa_berpangkat') THEN 1 ELSE 0 END), 0) AS mahasiswa_count,
                        COALESCE(SUM(CASE WHEN role = 'dosen' THEN 1 ELSE 0 END), 0) AS dosen_count,
                        COALESCE(SUM(CASE WHEN role IN ('mahasiswa', 'mahasiswa_berpangkat') AND {$activeExpr} THEN 1 ELSE 0 END), 0) AS mahasiswa_active,
                        COALESCE(SUM(CASE WHEN role = 'dosen' AND {$activeExpr} THEN 1 ELSE 0 END), 0) AS dosen_active
                    FROM users
                    WHERE prodi = :prodi
                ");
                $stmt->execute([':prodi' => $cleanScope]);
                $row = $stmt->fetch();
                if (!$row) {
                    return $default;
                }

                $mhsCount = (int) ($row['mahasiswa_count'] ?? 0);
                $dosenCount = (int) ($row['dosen_count'] ?? 0);
                $activeRoles = ((int) ($row['mahasiswa_active'] ?? 0) > 0 ? 1 : 0)
                    + ((int) ($row['dosen_active'] ?? 0) > 0 ? 1 : 0);

                return [
                    'total_roles'     => 2,
                    'total_users'     => $mhsCount + $dosenCount,
                    'active_roles'    => $activeRoles,
                    'mahasiswa_count' => $mhsCount,
                    'dosen_count'     => $dosenCount,
                    'admin_count'     => 0,
                ];
            }

            $stmt = $db->prepare("
                SELECT
                    COUNT(*) AS total_users,
                    COALESCE(SUM(CASE WHEN role IN ('mahasiswa', 'mahasiswa_berpangkat') THEN 1 ELSE 0 END), 0) AS mahasiswa_count,
                    COALESCE(SUM(CASE WHEN role = 'dosen' THEN 1 ELSE 0 END), 0) AS dosen_count,
                    COALESCE(SUM(CASE WHEN role IN ('super_admin', 'admin_prodi', 'admin_jurusan') THEN 1 ELSE 0 END), 0) AS admin_count,
                    COALESCE(SUM(CASE WHEN role IN ('mahasiswa', 'mahasiswa_berpangkat') AND {$activeExpr} THEN 1 ELSE 0 END), 0) AS mahasiswa_active,
                    COALESCE(SUM(CASE WHEN role = 'dosen' AND {$activeExpr} THEN 1 ELSE 0 END), 0) AS dosen_active,
                    COALESCE(SUM(CASE WHEN role IN ('super_admin', 'admin_prodi', 'admin_jurusan') AND {$activeExpr} THEN 1 ELSE 0 END), 0) AS admin_active
                FROM users
            ");
            $stmt->execute();
            $row = $stmt->fetch();
            if (!$row) {
                return $default;
            }

            $activeRoles = ((int) ($row['mahasiswa_active'] ?? 0) > 0 ? 1 : 0)
                + ((int) ($row['dosen_active'] ?? 0) > 0 ? 1 : 0)
                + ((int) ($row['admin_active'] ?? 0) > 0 ? 1 : 0);

            return [
                'total_roles'     => 3,
                'total_users'     => (int) ($row['total_users'] ?? 0),
                'active_roles'    => $activeRoles,
                'mahasiswa_count' => (int) ($row['mahasiswa_count'] ?? 0),
                'dosen_count'     => (int) ($row['dosen_count'] ?? 0),
                'admin_count'     => (int) ($row['admin_count'] ?? 0),
            ];
        } catch (Throwable) {
            return $default;
        }
    }

    /**
     * Daftar pengguna per kelompok peran (mahasiswa, dosen, admin) beserta jabatan terbaru, filter, dan paginasi.
     */
    public static function listUsersByGroup(string $group, array $queryParams = [], ?string $prodiScope = null): array
    {
        $normalizedGroup = self::normalizeGroup($group);
        $perPageOptions = [5, 10, 25, 50];

        $isScoped = ($prodiScope !== null);
        $prodi = $isScoped ? '' : self::scalarInput($queryParams, 'prodi');
        $kelas = self::scalarInput($queryParams, 'kelas');
        $q = self::scalarInput($queryParams, 'q');
        $sort = strtolower(self::scalarInput($queryParams, 'sort')) === 'asc' ? 'asc' : 'desc';

        $perPageRaw = (int) ($queryParams['per_page'] ?? 5);
        $perPage = in_array($perPageRaw, $perPageOptions, true) ? $perPageRaw : 5;
        $page = max(1, (int) ($queryParams['page'] ?? 1));

        $emptyResult = [
            'items'         => [],
            'prodi_options' => [],
            'kelas_options' => [],
            'filters'       => [
                'prodi' => $prodi,
                'kelas' => $kelas,
                'q'     => $q,
            ],
            'has_filters'   => ($prodi !== '' || $kelas !== '' || $q !== ''),
            'pagination'    => [
                'total'       => 0,
                'per_page'    => $perPage,
                'per_options' => $perPageOptions,
                'page'        => 1,
                'total_pages' => 1,
                'from'        => 0,
                'to'          => 0,
                'sort'        => $sort,
            ],
        ];

        $db = Database::getConnection();
        if (!$db || $normalizedGroup === null) {
            return $emptyResult;
        }

        if ($isScoped && ($normalizedGroup === 'admin' || trim($prodiScope) === '')) {
            return $emptyResult;
        }

        $roleList = self::rolesForGroup($normalizedGroup);
        $rolePlaceholders = [];
        $baseParams = [];
        foreach ($roleList as $idx => $rName) {
            $ph = ':role_' . $idx;
            $rolePlaceholders[] = $ph;
            $baseParams[$ph] = $rName;
        }
        $roleInSql = implode(', ', $rolePlaceholders);

        $scopeClause = '';
        if ($isScoped) {
            $scopeClause = ' AND prodi = :scope_prodi';
            $baseParams[':scope_prodi'] = trim($prodiScope);
        }

        try {
            $prodiOptions = [];
            if (!$isScoped) {
                $prodiStmt = $db->prepare("
                    SELECT DISTINCT prodi
                    FROM users
                    WHERE role IN ({$roleInSql})
                      AND prodi IS NOT NULL
                      AND TRIM(prodi) <> ''
                    ORDER BY prodi ASC
                ");
                $prodiStmt->execute($baseParams);
                $prodiOptions = array_values(array_map('strval', $prodiStmt->fetchAll(PDO::FETCH_COLUMN)));
            } else {
                $prodiOptions = [trim($prodiScope)];
            }

            $hasTanggalMasuk = self::hasTanggalMasukColumn($db);
            $effectiveKelasExpr = $hasTanggalMasuk ? self::effectiveKelasSqlExpr('u') : 'u.kelas';
            $tanggalMasukCol = $hasTanggalMasuk ? 'u.tanggal_masuk' : 'NULL::date AS tanggal_masuk';

            $kelasOptions = [];
            if ($normalizedGroup === 'mahasiswa') {
                $kelasStmt = $db->prepare("
                    SELECT DISTINCT {$effectiveKelasExpr} AS effective_kelas
                    FROM users u
                    WHERE u.role IN ({$roleInSql})
                      " . ($isScoped ? 'AND u.prodi = :scope_prodi' : '') . "
                      AND u.kelas IS NOT NULL
                      AND TRIM(u.kelas) <> ''
                    ORDER BY effective_kelas ASC
                ");
                $kelasStmt->execute($baseParams);
                $kelasOptions = array_values(array_map('strval', $kelasStmt->fetchAll(PDO::FETCH_COLUMN)));
            }

            $where = ["u.role IN ({$roleInSql})"];
            $filterParams = $baseParams;

            if ($isScoped) {
                $where[] = 'u.prodi = :scope_prodi';
            } elseif ($prodi !== '') {
                $where[] = 'u.prodi = :prodi';
                $filterParams[':prodi'] = $prodi;
            }

            if ($normalizedGroup === 'mahasiswa' && $kelas !== '') {
                $where[] = "{$effectiveKelasExpr} = :kelas";
                $filterParams[':kelas'] = $kelas;
            }

            if ($q !== '') {
                $escapedQ = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $q);
                $where[] = "(
                    u.name ILIKE :q ESCAPE '!'
                    OR u.email ILIKE :q ESCAPE '!'
                    OR COALESCE(u.nim_nip, '') ILIKE :q ESCAPE '!'
                    OR COALESCE(u.prodi, '') ILIKE :q ESCAPE '!'
                    OR COALESCE({$effectiveKelasExpr}, '') ILIKE :q ESCAPE '!'
                    OR COALESCE(pos.position_name, '') ILIKE :q ESCAPE '!'
                )";
                $filterParams[':q'] = '%' . $escapedQ . '%';
            }

            $whereSql = implode(' AND ', $where);
            $lateralJoin = "
                LEFT JOIN LATERAL (
                    SELECT up.id AS position_id,
                           up.position_name,
                           up.valid_from,
                           up.valid_until,
                           (up.valid_from <= CURRENT_DATE AND up.valid_until >= CURRENT_DATE) AS position_is_active
                    FROM user_positions up
                    WHERE up.user_id = u.id
                    ORDER BY
                        (up.valid_from <= CURRENT_DATE AND up.valid_until >= CURRENT_DATE) DESC,
                        up.valid_until DESC,
                        up.id DESC
                    LIMIT 1
                ) pos ON TRUE
            ";

            $countStmt = $db->prepare("SELECT COUNT(*) FROM users u {$lateralJoin} WHERE {$whereSql}");
            $countStmt->execute($filterParams);
            $total = (int) $countStmt->fetchColumn();

            $totalPages = max(1, (int) ceil($total / $perPage));
            $page = min($page, $totalPages);
            $offset = ($page - 1) * $perPage;
            $orderBy = $sort === 'asc' ? 'u.name ASC, u.id ASC' : 'u.id DESC';

            $dataStmt = $db->prepare("
                SELECT u.id,
                       u.name,
                       u.email,
                       u.role,
                       u.nim_nip,
                       u.prodi,
                       u.kelas,
                       {$tanggalMasukCol},
                       COALESCE(u.status, 'active') AS status,
                       u.created_at,
                       u.updated_at,
                       pos.position_id,
                       pos.position_name,
                       pos.valid_from,
                       pos.valid_until,
                       COALESCE(pos.position_is_active, FALSE) AS position_is_active
                FROM users u
                {$lateralJoin}
                WHERE {$whereSql}
                ORDER BY {$orderBy}
                LIMIT :limit OFFSET :offset
            ");
            foreach ($filterParams as $k => $v) {
                $dataStmt->bindValue($k, $v, PDO::PARAM_STR);
            }
            $dataStmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
            $dataStmt->bindValue(':offset', $offset, PDO::PARAM_INT);
            $dataStmt->execute();
            $rows = $dataStmt->fetchAll();

            $items = [];
            foreach ($rows as $r) {
                $items[] = self::hydrateManagedUserRow($r);
            }

            $emptyResult['items'] = $items;
            $emptyResult['prodi_options'] = $prodiOptions;
            $emptyResult['kelas_options'] = $kelasOptions;
            $emptyResult['pagination'] = [
                'total'       => $total,
                'per_page'    => $perPage,
                'per_options' => $perPageOptions,
                'page'        => $page,
                'total_pages' => $totalPages,
                'from'        => $total > 0 ? ($offset + 1) : 0,
                'to'          => min($total, $offset + $perPage),
                'sort'        => $sort,
            ];

            return $emptyResult;
        } catch (Throwable) {
            return $emptyResult;
        }
    }

    /**
     * Ambil satu data pengguna terkelola beserta jabatan aktif/terakhir (tanpa hash sensitif).
     */
    public static function findManagedUser(int $id, ?string $prodiScope = null): ?array
    {
        if ($id <= 0) {
            return null;
        }

        $db = Database::getConnection();
        if (!$db) {
            return null;
        }

        try {
            $tanggalMasukCol = self::hasTanggalMasukColumn($db) ? 'u.tanggal_masuk' : 'NULL::date AS tanggal_masuk';
            $stmt = $db->prepare("
                SELECT u.id,
                       u.name,
                       u.email,
                       u.role,
                       u.nim_nip,
                       u.prodi,
                       u.kelas,
                       {$tanggalMasukCol},
                       COALESCE(u.status, 'active') AS status,
                       u.created_at,
                       u.updated_at,
                       pos.position_id,
                       pos.position_name,
                       pos.valid_from,
                       pos.valid_until,
                       COALESCE(pos.position_is_active, FALSE) AS position_is_active,
                       EXISTS (SELECT 1 FROM user_pins upin WHERE upin.user_id = u.id) AS has_pin
                FROM users u
                LEFT JOIN LATERAL (
                    SELECT up.id AS position_id,
                           up.position_name,
                           up.valid_from,
                           up.valid_until,
                           (up.valid_from <= CURRENT_DATE AND up.valid_until >= CURRENT_DATE) AS position_is_active
                    FROM user_positions up
                    WHERE up.user_id = u.id
                    ORDER BY
                        (up.valid_from <= CURRENT_DATE AND up.valid_until >= CURRENT_DATE) DESC,
                        up.valid_until DESC,
                        up.id DESC
                    LIMIT 1
                ) pos ON TRUE
                WHERE u.id = :id
                LIMIT 1
            ");
            $stmt->execute([':id' => $id]);
            $row = $stmt->fetch();
            if (!$row) {
                return null;
            }

            $hydrated = self::hydrateManagedUserRow($row);
            $hydrated['has_pin'] = (bool) ($row['has_pin'] ?? false);

            if ($prodiScope !== null) {
                $cleanScope = trim($prodiScope);
                if ($cleanScope === '' || strcasecmp(trim((string) $hydrated['prodi']), $cleanScope) !== 0) {
                    return null;
                }
            }

            return $hydrated;
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * Hitung PIN default 6-digit untuk Mahasiswa Berpangkat dari 6 digit tengah NIM.
     * Contoh NIM 10 digit: 2507411090 -> 741109 (digit indeks 3..8).
     */
    public static function deriveDefaultPinFromNim(string $nim): string
    {
        $digits = preg_replace('/\D+/', '', $nim) ?? '';
        $len = strlen($digits);
        if ($len < 6) {
            return '';
        }
        if ($len === 10) {
            return substr($digits, 3, 6);
        }
        $start = (int) floor(($len - 6) / 2);
        return substr($digits, $start, 6);
    }

    /**
     * Buat akun Mahasiswa / Mahasiswa Berpangkat / Dosen / Admin baru oleh Super Admin atau Admin Prodi.
     */
    public static function createManagedUser(array $actorUser, string $group, array $input): array
    {
        $actorRole = (string) ($actorUser['role'] ?? '');
        if (!self::isAdminRole($actorRole)) {
            return [
                'ok'     => false,
                'errors' => ['general' => 'Hanya Administrator yang dapat menambahkan pengguna.'],
                'user'   => null,
            ];
        }

        $normalizedGroup = self::normalizeGroup($group);
        if (!in_array($normalizedGroup, ['mahasiswa', 'dosen', 'admin'], true)) {
            return [
                'ok'     => false,
                'errors' => ['general' => 'Kelompok peran tidak didukung untuk pembuatan akun.'],
                'user'   => null,
            ];
        }

        $prodiScope = self::resolveAdminProdiScope($actorUser);
        if ($prodiScope !== null) {
            if ($normalizedGroup === 'admin') {
                return [
                    'ok'     => false,
                    'errors' => ['general' => 'Akses ditolak: hanya Super Admin yang dapat menambahkan akun Administrator.'],
                    'user'   => null,
                ];
            }
            if ($prodiScope === '') {
                return [
                    'ok'     => false,
                    'errors' => ['general' => 'Program studi akun Admin Prodi Anda belum ditetapkan.'],
                    'user'   => null,
                ];
            }
            // Paksa prodi dari sesi server Admin Prodi (tidak pernah dari input klien)
            $input['prodi'] = $prodiScope;
        }

        $db = Database::getConnection();
        if (!$db) {
            return [
                'ok'     => false,
                'errors' => ['general' => 'Koneksi basis data tidak tersedia.'],
                'user'   => null,
            ];
        }

        $validated = self::validateManagedUserInput($db, $normalizedGroup, $input, null);
        if (!$validated['ok']) {
            return [
                'ok'     => false,
                'errors' => $validated['errors'],
                'user'   => null,
            ];
        }

        $data = $validated['data'];
        $passwordHash = password_hash($data['password'], PASSWORD_DEFAULT);
        $usedDefaultNimPin = !empty($data['default_pin_applied']);

        try {
            $db->beginTransaction();

            $hasTanggalMasuk = self::hasTanggalMasukColumn($db);
            if ($hasTanggalMasuk) {
                $insUser = $db->prepare("
                    INSERT INTO users (name, email, password_hash, role, nim_nip, prodi, kelas, tanggal_masuk, status, created_at, updated_at)
                    VALUES (:name, :email, :password_hash, :role, :nim_nip, :prodi, :kelas, :tanggal_masuk, :status, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)
                    RETURNING id
                ");
                $insUser->execute([
                    ':name'          => $data['name'],
                    ':email'         => $data['email'],
                    ':password_hash' => $passwordHash,
                    ':role'          => $data['role'],
                    ':nim_nip'       => $data['nim_nip'],
                    ':prodi'         => $data['prodi'],
                    ':kelas'         => $data['kelas'],
                    ':tanggal_masuk' => $data['tanggal_masuk'],
                    ':status'        => $data['status'],
                ]);
            } else {
                $insUser = $db->prepare("
                    INSERT INTO users (name, email, password_hash, role, nim_nip, prodi, kelas, status, created_at, updated_at)
                    VALUES (:name, :email, :password_hash, :role, :nim_nip, :prodi, :kelas, :status, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)
                    RETURNING id
                ");
                $insUser->execute([
                    ':name'          => $data['name'],
                    ':email'         => $data['email'],
                    ':password_hash' => $passwordHash,
                    ':role'          => $data['role'],
                    ':nim_nip'       => $data['nim_nip'],
                    ':prodi'         => $data['prodi'],
                    ':kelas'         => $data['kelas'],
                    ':status'        => $data['status'],
                ]);
            }
            $newUserId = (int) $insUser->fetchColumn();

            if ($data['pin'] !== '') {
                $pinStmt = $db->prepare("
                    INSERT INTO user_pins (user_id, pin_hash, created_at, updated_at)
                    VALUES (:user_id, :pin_hash, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)
                ");
                $pinStmt->execute([
                    ':user_id'  => $newUserId,
                    ':pin_hash' => password_hash($data['pin'], PASSWORD_DEFAULT),
                ]);
            }

            self::syncManagedPosition($db, $newUserId, $data['role'], $data['position_name'], $data['valid_from'], $data['valid_until']);

            $posAudit = $data['position_name'] !== ''
                ? "{$data['position_name']} ({$data['valid_from']}..{$data['valid_until']})"
                : '-';
            $activity = sprintf(
                'Manajemen Pengguna: %s menambahkan akun %s (%s) [role: - -> %s; status: - -> %s; nim_nip: %s; prodi: %s; kelas: %s%s; jabatan: - -> %s%s]',
                (string) ($actorUser['name'] ?? 'Admin Jurusan TIK'),
                $data['name'],
                $data['email'],
                $data['role'],
                $data['status'],
                $data['nim_nip'],
                $data['prodi'],
                $data['kelas'] ?? '-',
                !empty($data['tanggal_masuk']) ? '; tanggal_masuk: ' . $data['tanggal_masuk'] : '',
                $posAudit,
                $data['pin'] !== '' ? '; pin_diatur' : ''
            );

            $payloadHash = hash('sha256', json_encode([
                'action'    => 'create_user',
                'actor_id'  => (int) ($actorUser['id'] ?? 0),
                'target_id' => $newUserId,
                'role'      => $data['role'],
                'status'    => $data['status'],
            ], JSON_UNESCAPED_UNICODE));

            self::appendAuditLog($db, $actorUser, $activity, $payloadHash, 'VALID');

            $db->commit();

            return [
                'ok'                  => true,
                'errors'              => [],
                'user'                => self::findManagedUser($newUserId),
                'default_pin_applied' => $usedDefaultNimPin,
            ];
        } catch (Throwable) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            return [
                'ok'     => false,
                'errors' => ['general' => 'Gagal menyimpan data pengguna baru. Pastikan email belum terdaftar.'],
                'user'   => null,
            ];
        }
    }

    /**
     * Perbarui data akun Mahasiswa / Mahasiswa Berpangkat / Dosen / Admin oleh Super Admin atau Admin Prodi.
     */
    public static function updateManagedUser(array $actorUser, string $group, int $targetUserId, array $input): array
    {
        $actorRole = (string) ($actorUser['role'] ?? '');
        if (!self::isAdminRole($actorRole)) {
            return [
                'ok'     => false,
                'errors' => ['general' => 'Hanya Administrator yang dapat memperbarui pengguna.'],
                'user'   => null,
            ];
        }

        $normalizedGroup = self::normalizeGroup($group);
        if (!in_array($normalizedGroup, ['mahasiswa', 'dosen', 'admin'], true) || $targetUserId <= 0) {
            return [
                'ok'     => false,
                'errors' => ['general' => 'Target pengguna atau kelompok peran tidak valid.'],
                'user'   => null,
            ];
        }

        $prodiScope = self::resolveAdminProdiScope($actorUser);
        if ($prodiScope !== null) {
            if ($normalizedGroup === 'admin') {
                return [
                    'ok'     => false,
                    'errors' => ['general' => 'Akses ditolak: hanya Super Admin yang dapat memperbarui akun Administrator.'],
                    'user'   => null,
                ];
            }
            if ($prodiScope === '') {
                return [
                    'ok'     => false,
                    'errors' => ['general' => 'Program studi akun Admin Prodi Anda belum ditetapkan.'],
                    'user'   => null,
                ];
            }
        }

        $db = Database::getConnection();
        if (!$db) {
            return [
                'ok'     => false,
                'errors' => ['general' => 'Koneksi basis data tidak tersedia.'],
                'user'   => null,
            ];
        }

        $oldUser = self::findManagedUser($targetUserId, $prodiScope);
        if (!$oldUser) {
            return [
                'ok'     => false,
                'errors' => ['general' => 'Pengguna yang dimaksud tidak ditemukan atau berada di luar wewenang program studi Anda.'],
                'user'   => null,
            ];
        }

        if ($prodiScope !== null) {
            // Paksa prodi sesuai Admin Prodi yang login
            $input['prodi'] = $prodiScope;
        }

        $actorId = (int) ($actorUser['id'] ?? 0);
        if ($targetUserId === $actorId) {
            $reqRole = self::scalarInput($input, 'role', (string) $oldUser['role']);
            $reqStatus = strtolower(self::scalarInput($input, 'status', (string) ($oldUser['status'] ?? 'active')));
            if ($reqRole !== $oldUser['role'] || $reqStatus !== 'active') {
                return [
                    'ok'     => false,
                    'errors' => ['general' => 'Administrator tidak diperbolehkan mengubah peran atau menonaktifkan akunnya sendiri.'],
                    'user'   => null,
                ];
            }
        }

        $allowedExistingRoles = self::rolesForGroup($normalizedGroup);
        if (!in_array($oldUser['role'], $allowedExistingRoles, true)) {
            return [
                'ok'     => false,
                'errors' => ['general' => 'Pengguna tersebut tidak termasuk dalam kelompok peran ini.'],
                'user'   => null,
            ];
        }

        $validated = self::validateManagedUserInput($db, $normalizedGroup, $input, $targetUserId);
        if (!$validated['ok']) {
            return [
                'ok'     => false,
                'errors' => $validated['errors'],
                'user'   => null,
            ];
        }

        $data = $validated['data'];
        $usedDefaultNimPin = false;

        // Jika akun Mahasiswa biasa dinaikkan menjadi Mahasiswa Berpangkat dan belum memiliki PIN,
        // otomatis tetapkan PIN default dari 6 digit tengah NIM (contoh: 2507411090 -> 741109)
        if ($data['role'] === 'mahasiswa_berpangkat' && $data['pin'] === '' && empty($oldUser['has_pin'])) {
            $derivedPin = self::deriveDefaultPinFromNim($data['nim_nip']);
            if ($derivedPin !== '') {
                $data['pin'] = $derivedPin;
                $usedDefaultNimPin = true;
            }
        }

        // Proteksi ganda eskalasi / self-lockout sesuai AGENTS.md §6.4
        if ($targetUserId === $actorId && ($data['role'] !== $oldUser['role'] || $data['status'] !== 'active')) {
            return [
                'ok'     => false,
                'errors' => ['general' => 'Admin Jurusan tidak diperbolehkan mengubah peran atau menonaktifkan akunnya sendiri.'],
                'user'   => null,
            ];
        }

        try {
            $db->beginTransaction();

            // Lock baris target selama transaksi
            $lockStmt = $db->prepare("SELECT id FROM users WHERE id = :id FOR UPDATE");
            $lockStmt->execute([':id' => $targetUserId]);
            if (!$lockStmt->fetchColumn()) {
                $db->rollBack();
                return [
                    'ok'     => false,
                    'errors' => ['general' => 'Pengguna tidak ditemukan saat menyimpan perubahan.'],
                    'user'   => null,
                ];
            }

            $hasTanggalMasuk = self::hasTanggalMasukColumn($db);
            $tanggalMasukColSql = $hasTanggalMasuk ? ",\n                        tanggal_masuk = :tanggal_masuk" : '';

            if ($data['password'] !== '') {
                $updStmt = $db->prepare("
                    UPDATE users
                    SET name = :name,
                        email = :email,
                        password_hash = :password_hash,
                        role = :role,
                        nim_nip = :nim_nip,
                        prodi = :prodi,
                        kelas = :kelas{$tanggalMasukColSql},
                        status = :status,
                        updated_at = CURRENT_TIMESTAMP
                    WHERE id = :id
                ");
                $updParams = [
                    ':name'          => $data['name'],
                    ':email'         => $data['email'],
                    ':password_hash' => password_hash($data['password'], PASSWORD_DEFAULT),
                    ':role'          => $data['role'],
                    ':nim_nip'       => $data['nim_nip'],
                    ':prodi'         => $data['prodi'],
                    ':kelas'         => $data['kelas'],
                    ':status'        => $data['status'],
                    ':id'            => $targetUserId,
                ];
                if ($hasTanggalMasuk) {
                    $updParams[':tanggal_masuk'] = $data['tanggal_masuk'];
                }
                $updStmt->execute($updParams);
            } else {
                $updStmt = $db->prepare("
                    UPDATE users
                    SET name = :name,
                        email = :email,
                        role = :role,
                        nim_nip = :nim_nip,
                        prodi = :prodi,
                        kelas = :kelas{$tanggalMasukColSql},
                        status = :status,
                        updated_at = CURRENT_TIMESTAMP
                    WHERE id = :id
                ");
                $updParams = [
                    ':name'    => $data['name'],
                    ':email'   => $data['email'],
                    ':role'    => $data['role'],
                    ':nim_nip' => $data['nim_nip'],
                    ':prodi'   => $data['prodi'],
                    ':kelas'   => $data['kelas'],
                    ':status'  => $data['status'],
                    ':id'      => $targetUserId,
                ];
                if ($hasTanggalMasuk) {
                    $updParams[':tanggal_masuk'] = $data['tanggal_masuk'];
                }
                $updStmt->execute($updParams);
            }

            if ($data['pin'] !== '') {
                $pinStmt = $db->prepare("
                    INSERT INTO user_pins (user_id, pin_hash, created_at, updated_at)
                    VALUES (:user_id, :pin_hash, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)
                    ON CONFLICT (user_id) DO UPDATE
                    SET pin_hash = EXCLUDED.pin_hash,
                        updated_at = CURRENT_TIMESTAMP
                ");
                $pinStmt->execute([
                    ':user_id'  => $targetUserId,
                    ':pin_hash' => password_hash($data['pin'], PASSWORD_DEFAULT),
                ]);
            }

            self::syncManagedPosition($db, $targetUserId, $data['role'], $data['position_name'], $data['valid_from'], $data['valid_until']);

            $changes = [];
            $compareFields = [
                'name'          => [(string) $oldUser['name'], $data['name']],
                'email'         => [(string) $oldUser['email'], $data['email']],
                'role'          => [(string) $oldUser['role'], $data['role']],
                'nim_nip'       => [(string) ($oldUser['nim_nip'] ?? '-'), $data['nim_nip']],
                'prodi'         => [(string) ($oldUser['prodi'] ?? '-'), $data['prodi']],
                'kelas'         => [(string) ($oldUser['kelas'] ?? '-'), (string) ($data['kelas'] ?? '-')],
                'tanggal_masuk' => [(string) (($oldUser['tanggal_masuk'] ?? '') !== '' ? $oldUser['tanggal_masuk'] : '-'), (string) ($data['tanggal_masuk'] ?? '-')],
                'status'        => [(string) ($oldUser['status'] ?? 'active'), $data['status']],
            ];
            foreach ($compareFields as $fName => [$oldVal, $newVal]) {
                if ($oldVal !== $newVal) {
                    $changes[] = "{$fName}: {$oldVal} -> {$newVal}";
                }
            }

            $oldPosStr = !empty($oldUser['position_name']) && !empty($oldUser['position_is_active'])
                ? "{$oldUser['position_name']} ({$oldUser['valid_from']}..{$oldUser['valid_until']})"
                : '-';
            $newPosStr = $data['position_name'] !== ''
                ? "{$data['position_name']} ({$data['valid_from']}..{$data['valid_until']})"
                : '-';
            if ($oldPosStr !== $newPosStr) {
                $changes[] = "jabatan: {$oldPosStr} -> {$newPosStr}";
            }
            if ($data['password'] !== '') {
                $changes[] = 'password_diperbarui';
            }
            if ($data['pin'] !== '') {
                $changes[] = 'pin_diperbarui';
            }

            $diffSummary = !empty($changes) ? implode('; ', $changes) : 'tanpa_perubahan_nilai';
            $activity = sprintf(
                'Manajemen Pengguna: %s memperbarui akun #%d %s (%s) [%s]',
                (string) ($actorUser['name'] ?? 'Admin Jurusan TIK'),
                $targetUserId,
                $data['name'],
                $data['email'],
                $diffSummary
            );

            $payloadHash = hash('sha256', json_encode([
                'action'    => 'update_user',
                'actor_id'  => $actorId,
                'target_id' => $targetUserId,
                'diff'      => $diffSummary,
            ], JSON_UNESCAPED_UNICODE));

            self::appendAuditLog($db, $actorUser, $activity, $payloadHash, 'VALID');

            $db->commit();

            return [
                'ok'                  => true,
                'errors'              => [],
                'user'                => self::findManagedUser($targetUserId),
                'default_pin_applied' => $usedDefaultNimPin,
            ];
        } catch (Throwable) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            return [
                'ok'     => false,
                'errors' => ['general' => 'Gagal memperbarui data pengguna di basis data.'],
                'user'   => null,
            ];
        }
    }

    /**
     * Nonaktifkan (Deactive) atau aktifkan kembali akun pengguna dengan otorisasi cakupan prodi & audit log.
     *
     * @return array{ok: bool, error: string, user: ?array}
     */
    public static function setAccountStatus(
        int $targetUserId,
        string $newStatus,
        int $actorUserId,
        string $actorName,
        string $actorRole
    ): array {
        $cleanStatus = strtolower(trim($newStatus));
        if (!in_array($cleanStatus, ['active', 'inactive'], true)) {
            return [
                'ok'    => false,
                'error' => 'Status akun target tidak valid.',
                'user'  => null,
            ];
        }

        if (!self::isAdminRole($actorRole)) {
            return [
                'ok'    => false,
                'error' => 'Akses ditolak: hanya Administrator yang dapat mengubah status akun.',
                'user'  => null,
            ];
        }

        if ($targetUserId <= 0) {
            return [
                'ok'    => false,
                'error' => 'Identitas akun pengguna target tidak valid.',
                'user'  => null,
            ];
        }

        if ($targetUserId === $actorUserId) {
            return [
                'ok'    => false,
                'error' => 'Anda tidak diperbolehkan menonaktifkan atau mengubah status akun Anda sendiri.',
                'user'  => null,
            ];
        }

        $db = Database::getConnection();
        if (!$db) {
            return [
                'ok'    => false,
                'error' => 'Koneksi basis data tidak tersedia.',
                'user'  => null,
            ];
        }

        try {
            $db->beginTransaction();

            $actorProdi = null;
            if ($actorRole === 'admin_prodi') {
                $actorStmt = $db->prepare("SELECT prodi FROM users WHERE id = :id LIMIT 1");
                $actorStmt->execute([':id' => $actorUserId]);
                $actorRow = $actorStmt->fetch();
                $actorProdi = trim((string) ($actorRow['prodi'] ?? ''));
                if ($actorProdi === '') {
                    $db->rollBack();
                    return [
                        'ok'    => false,
                        'error' => 'Program studi Admin Prodi Anda belum ditetapkan.',
                        'user'  => null,
                    ];
                }
            }

            $lockStmt = $db->prepare("
                SELECT id, name, email, role, prodi, COALESCE(status, 'active') AS status
                FROM users
                WHERE id = :id
                FOR UPDATE
            ");
            $lockStmt->execute([':id' => $targetUserId]);
            $target = $lockStmt->fetch();

            if (!$target) {
                $db->rollBack();
                return [
                    'ok'    => false,
                    'error' => 'Akun pengguna yang dimaksud tidak ditemukan.',
                    'user'  => null,
                ];
            }

            if ($actorRole === 'admin_prodi') {
                if (self::isAdminRole((string) ($target['role'] ?? ''))) {
                    $db->rollBack();
                    return [
                        'ok'    => false,
                        'error' => 'Akses ditolak: Admin Prodi tidak dapat mengubah status akun Administrator.',
                        'user'  => null,
                    ];
                }
                if (strcasecmp(trim((string) ($target['prodi'] ?? '')), (string) $actorProdi) !== 0) {
                    $db->rollBack();
                    return [
                        'ok'    => false,
                        'error' => 'Akses ditolak: akun tersebut berasal dari program studi lain.',
                        'user'  => null,
                    ];
                }
            }

            $oldStatus = strtolower(trim((string) ($target['status'] ?? 'active')));

            $updStmt = $db->prepare("
                UPDATE users
                SET status = :status,
                    updated_at = CURRENT_TIMESTAMP
                WHERE id = :id
            ");
            $updStmt->execute([
                ':status' => $cleanStatus,
                ':id'     => $targetUserId,
            ]);

            $actionLabel = $cleanStatus === 'inactive' ? 'Nonaktifkan Akun' : 'Aktifkan Akun';
            $activity = sprintf(
                '%s: %s mengubah status akun #%d %s (%s) [status: %s -> %s]',
                $actionLabel,
                $actorName !== '' ? $actorName : 'Administrator',
                $targetUserId,
                (string) ($target['name'] ?? ''),
                (string) ($target['email'] ?? ''),
                $oldStatus,
                $cleanStatus
            );
            $payloadHash = hash('sha256', (string) json_encode([
                'action'     => 'set_account_status',
                'actor_id'   => $actorUserId,
                'target_id'  => $targetUserId,
                'old_status' => $oldStatus,
                'new_status' => $cleanStatus,
            ], JSON_UNESCAPED_UNICODE));

            self::appendAuditLog(
                $db,
                ['id' => $actorUserId, 'name' => $actorName, 'role' => $actorRole],
                $activity,
                $payloadHash,
                'VALID'
            );

            $db->commit();

            return [
                'ok'    => true,
                'error' => '',
                'user'  => self::findManagedUser($targetUserId),
            ];
        } catch (Throwable) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            return [
                'ok'    => false,
                'error' => 'Gagal memperbarui status akun di basis data.',
                'user'  => null,
            ];
        }
    }

    /**
     * Ambil matriks hak akses tugas dari database dan terapkan invarian keamanan sistem.
     */
    public static function getRolePermissionsMatrix(): array
    {
        $defaults = self::defaultRolePermissionsCatalog();
        $db = Database::getConnection();

        if (!$db) {
            return array_map([self::class, 'normalizePermissionRow'], $defaults);
        }

        try {
            $tblExists = (bool) $db->query("
                SELECT 1
                FROM information_schema.tables
                WHERE table_schema = 'public' AND table_name = 'role_permissions'
            ")->fetchColumn();

            if (!$tblExists) {
                return array_map([self::class, 'normalizePermissionRow'], $defaults);
            }

            $hasAdminProdiCol = (bool) $db->query("
                SELECT 1
                FROM information_schema.columns
                WHERE table_schema = 'public' AND table_name = 'role_permissions' AND column_name = 'allow_admin_prodi'
            ")->fetchColumn();

            $selectSql = $hasAdminProdiCol
                ? "SELECT task_key, task_label, sort_order, allow_mahasiswa, allow_dosen, allow_admin, allow_admin_prodi FROM role_permissions ORDER BY sort_order ASC, id ASC"
                : "SELECT task_key, task_label, sort_order, allow_mahasiswa, allow_dosen, allow_admin FROM role_permissions ORDER BY sort_order ASC, id ASC";

            $stmt = $db->prepare($selectSql);
            $stmt->execute();
            $rows = $stmt->fetchAll();

            if (empty($rows)) {
                return array_map([self::class, 'normalizePermissionRow'], $defaults);
            }

            return array_map([self::class, 'normalizePermissionRow'], $rows);
        } catch (Throwable) {
            return array_map([self::class, 'normalizePermissionRow'], $defaults);
        }
    }

    /**
     * Periksa apakah pengguna memiliki izin runtime untuk task_key tertentu berdasarkan tabel role_permissions.
     */
    public static function hasRolePermission(?array $user, string $taskKey): bool
    {
        if (!$user) {
            return false;
        }

        if (!empty($user['id']) && (int) $user['id'] > 0) {
            $db = Database::getConnection();
            if ($db) {
                try {
                    $stmt = $db->prepare("SELECT fn_check_role_permission(:user_id, :task_key)");
                    $stmt->execute([
                        ':user_id'  => (int) $user['id'],
                        ':task_key' => $taskKey,
                    ]);
                    $result = $stmt->fetchColumn();
                    if ($result !== false && $result !== null) {
                        return filter_var($result, FILTER_VALIDATE_BOOLEAN);
                    }
                } catch (Throwable) {
                    // Fallback ke matriks lokal bila fungsi DB belum terpasang
                }
            }
        }

        $role = strtolower(trim((string) ($user['role'] ?? 'mahasiswa')));

        if (
            $role === 'mahasiswa_berpangkat'
            && in_array($taskKey, ['ttd_dokumen', 'catatan_revisi', 'pengesahan_final', 'bulk_sign'], true)
        ) {
            return self::hasActiveSigningAuthority($user);
        }

        $columnKey = match ($role) {
            'super_admin', 'admin_jurusan' => 'admin',
            'admin_prodi'                  => 'admin_prodi',
            'dosen'                        => 'dosen',
            default                        => 'mahasiswa',
        };

        foreach (self::getRolePermissionsMatrix() as $row) {
            if (($row['task_key'] ?? '') === $taskKey) {
                return !empty($row[$columnKey]);
            }
        }

        return false;
    }

    /**
     * Perbarui hak akses peran tertentu dengan menegakkan invarian keamanan keras + audit log.
     */
    public static function updateGroupPermissions(array $actorUser, string $group, array $submittedKeys): array
    {
        $actorRole = (string) ($actorUser['role'] ?? '');
        // Keamanan (HIGH-01): role_permissions bersifat global lintas prodi -> khusus Super Admin.
        if (!self::isSuperAdminRole($actorRole)) {
            return [
                'ok'    => false,
                'error' => 'Akses ditolak: hanya Super Admin yang dapat mengubah matriks hak akses global.',
            ];
        }

        $rawNorm = strtolower(trim($group));
        $normalizedGroup = match ($rawNorm) {
            'mahasiswa'                              => 'mahasiswa',
            'dosen'                                  => 'dosen',
            'admin_prodi'                            => 'admin_prodi',
            'admin', 'super_admin', 'admin_jurusan'  => 'admin',
            default                                  => null,
        };
        if ($normalizedGroup === null) {
            return [
                'ok'    => false,
                'error' => 'Kelompok peran tidak valid.',
            ];
        }

        $db = Database::getConnection();
        if (!$db) {
            return [
                'ok'    => false,
                'error' => 'Koneksi basis data tidak tersedia.',
            ];
        }

        $cleanKeys = [];
        foreach ($submittedKeys as $k) {
            if (is_scalar($k)) {
                $cleanKeys[] = trim((string) $k);
            }
        }
        $cleanKeys = array_values(array_unique($cleanKeys));

        $column = match ($normalizedGroup) {
            'mahasiswa'   => 'allow_mahasiswa',
            'dosen'       => 'allow_dosen',
            'admin_prodi' => 'allow_admin_prodi',
            'admin'       => 'allow_admin',
        };

        try {
            $db->beginTransaction();

            $hasAdminProdiCol = (bool) $db->query("
                SELECT 1
                FROM information_schema.columns
                WHERE table_schema = 'public' AND table_name = 'role_permissions' AND column_name = 'allow_admin_prodi'
            ")->fetchColumn();

            if ($normalizedGroup === 'admin_prodi' && !$hasAdminProdiCol) {
                $db->rollBack();
                return [
                    'ok'    => false,
                    'error' => 'Kolom hak akses Admin Prodi belum dimigrasikan.',
                ];
            }

            $selCols = $hasAdminProdiCol
                ? 'id, task_key, task_label, sort_order, allow_mahasiswa, allow_dosen, allow_admin, allow_admin_prodi'
                : 'id, task_key, task_label, sort_order, allow_mahasiswa, allow_dosen, allow_admin';

            $selStmt = $db->prepare("
                SELECT {$selCols}
                FROM role_permissions
                ORDER BY sort_order ASC, id ASC
                FOR UPDATE
            ");
            $selStmt->execute();
            $rows = $selStmt->fetchAll();

            if (empty($rows)) {
                $db->rollBack();
                return [
                    'ok'    => false,
                    'error' => 'Tabel hak akses belum diinisialisasi.',
                ];
            }

            $updStmt = $db->prepare("
                UPDATE role_permissions
                SET {$column} = :allowed,
                    updated_at = CURRENT_TIMESTAMP
                WHERE id = :id
            ");

            $changes = [];
            $blockedEscalations = [];

            foreach ($rows as $row) {
                $taskKey = (string) $row['task_key'];
                $oldVal = (bool) $row[$column];
                $requestedVal = in_array($taskKey, $cleanKeys, true);

                $locks = self::permissionLocksForTask($taskKey);
                $lockedVal = $locks[$normalizedGroup] ?? null;

                if ($lockedVal !== null) {
                    if ($requestedVal !== $lockedVal) {
                        $blockedEscalations[] = $taskKey;
                    }
                    $newVal = $lockedVal;
                } else {
                    $newVal = $requestedVal;
                }

                if ($newVal !== $oldVal) {
                    $updStmt->bindValue(':allowed', $newVal, PDO::PARAM_BOOL);
                    $updStmt->bindValue(':id', (int) $row['id'], PDO::PARAM_INT);
                    $updStmt->execute();
                    $changes[] = $taskKey . ': ' . ($oldVal ? 'true' : 'false') . ' -> ' . ($newVal ? 'true' : 'false');
                }
            }

            $groupLabel = match ($normalizedGroup) {
                'mahasiswa'   => 'Mahasiswa',
                'dosen'       => 'Dosen Pembimbing',
                'admin_prodi' => 'Admin Prodi',
                'admin'       => 'Super Admin',
            };
            $summaryText = !empty($changes) ? implode('; ', $changes) : 'tidak_ada_perubahan_diizinkan';
            if (!empty($blockedEscalations)) {
                $summaryText .= ' (invarian_terkunci: ' . implode(', ', $blockedEscalations) . ')';
            }

            $activity = sprintf(
                'Matriks Hak Akses: %s memperbarui hak akses kelompok %s [%s]',
                (string) ($actorUser['name'] ?? 'Admin Jurusan TIK'),
                $groupLabel,
                $summaryText
            );
            $payloadHash = hash('sha256', json_encode([
                'action'   => 'update_role_permissions',
                'actor_id' => (int) ($actorUser['id'] ?? 0),
                'group'    => $normalizedGroup,
                'changes'  => $changes,
            ], JSON_UNESCAPED_UNICODE));

            self::appendAuditLog($db, $actorUser, $activity, $payloadHash, 'VALID');

            $db->commit();

            return [
                'ok'               => true,
                'error'            => '',
                'changed_count'    => count($changes),
                'blocked_invariants' => $blockedEscalations,
            ];
        } catch (Throwable) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            return [
                'ok'    => false,
                'error' => 'Gagal menyimpan perubahan matriks hak akses.',
            ];
        }
    }

    private static function normalizeGroup(string $group): ?string
    {
        return match (strtolower(trim($group))) {
            'mahasiswa'                                => 'mahasiswa',
            'dosen'                                    => 'dosen',
            'admin', 'super_admin', 'admin_jurusan', 'admin_prodi' => 'admin',
            default                                    => null,
        };
    }

    private static function rolesForGroup(string $group): array
    {
        return match ($group) {
            'mahasiswa' => ['mahasiswa', 'mahasiswa_berpangkat'],
            'dosen'     => ['dosen'],
            'admin'     => ['super_admin', 'admin_prodi', 'admin_jurusan'],
            default     => [],
        };
    }

    private static function hydrateManagedUserRow(array $row): array
    {
        $role = (string) ($row['role'] ?? 'mahasiswa');
        $status = strtolower(trim((string) ($row['status'] ?? 'active')));
        if (!in_array($status, ['active', 'inactive', 'suspended'], true)) {
            $status = 'active';
        }

        $roleLabel = match ($role) {
            'super_admin'          => 'Super Admin',
            'admin_prodi'          => 'Admin Prodi',
            'admin_jurusan'        => 'Super Admin',
            'dosen'                => 'Dosen',
            'mahasiswa_berpangkat' => 'Mahasiswa Berpangkat',
            default                => 'Mahasiswa',
        };

        $posActive = (bool) ($row['position_is_active'] ?? false);
        $entryDateIso = !empty($row['tanggal_masuk']) ? substr((string) $row['tanggal_masuk'], 0, 10) : '';
        $prodiStr = (string) ($row['prodi'] ?? '');
        $effectiveKelas = self::resolveEffectiveKelas((string) ($row['kelas'] ?? ''), $entryDateIso, $prodiStr);

        return [
            'id'                 => (int) ($row['id'] ?? 0),
            'name'               => (string) ($row['name'] ?? ''),
            'email'              => (string) ($row['email'] ?? ''),
            'role'               => $role,
            'role_label'         => $roleLabel,
            'nim_nip'            => (string) ($row['nim_nip'] ?? ''),
            'prodi'              => $prodiStr,
            'kelas'              => $effectiveKelas,
            'tanggal_masuk'      => $entryDateIso,
            'status'             => $status,
            'status_label'       => $status === 'active' ? 'Aktif' : 'Nonaktif',
            'position_name'      => (string) ($row['position_name'] ?? ''),
            'valid_from'         => !empty($row['valid_from']) ? substr((string) $row['valid_from'], 0, 10) : '',
            'valid_until'        => !empty($row['valid_until']) ? substr((string) $row['valid_until'], 0, 10) : '',
            'position_is_active' => $posActive,
            'created_at'         => (string) ($row['created_at'] ?? ''),
            'updated_at'         => (string) ($row['updated_at'] ?? ''),
        ];
    }

    private static function validateManagedUserInput(PDO $db, string $group, array $input, ?int $editingUserId): array
    {
        $errors = [];

        $name = self::scalarInput($input, 'name');
        $email = strtolower(self::scalarInput($input, 'email'));
        $nimNip = self::scalarInput($input, 'nim_nip');
        $prodi = self::scalarInput($input, 'prodi');
        $kelas = self::scalarInput($input, 'kelas');
        $status = strtolower(self::scalarInput($input, 'status', 'active'));
        $password = is_string($input['password'] ?? null) ? $input['password'] : '';
        $passwordConfirm = is_string($input['password_confirmation'] ?? null)
            ? $input['password_confirmation']
            : (is_string($input['confirm_password'] ?? null) ? $input['confirm_password'] : '');
        $pin = self::scalarInput($input, 'pin');
        $positionName = self::scalarInput($input, 'position_name');
        $validFrom = self::scalarInput($input, 'valid_from');
        $validUntil = self::scalarInput($input, 'valid_until');

        if ($group === 'mahasiswa') {
            $role = self::scalarInput($input, 'role', 'mahasiswa');
            if (!in_array($role, ['mahasiswa', 'mahasiswa_berpangkat'], true)) {
                $errors['role'] = 'Peran tidak valid untuk kelompok Mahasiswa.';
            }
        } elseif ($group === 'admin') {
            $role = self::scalarInput($input, 'role', 'admin_prodi');
            if (!in_array($role, ['super_admin', 'admin_prodi', 'admin_jurusan'], true)) {
                $errors['role'] = 'Tingkat peran tidak valid untuk kelompok Administrator.';
            }
            if (in_array($role, ['super_admin', 'admin_jurusan'], true)) {
                $prodi = 'Jurusan TIK';
            }
        } else {
            $requestedRole = self::scalarInput($input, 'role', 'dosen');
            if ($requestedRole !== '' && $requestedRole !== 'dosen') {
                $errors['role'] = 'Peran tidak valid untuk kelompok Dosen.';
            }
            $role = 'dosen';
        }

        if ($name === '' || mb_strlen($name, 'UTF-8') < 2 || mb_strlen($name, 'UTF-8') > 150) {
            $errors['name'] = 'Nama lengkap wajib diisi (2 hingga 150 karakter).';
        }

        $requiredEmailDomain = self::allowedEmailDomainForGroup($group);
        if ($email === '' || strlen($email) > 255 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors['email'] = 'Alamat email kampus wajib diisi dengan format yang valid.';
        } elseif (!str_ends_with($email, '@' . $requiredEmailDomain)) {
            $errors['email'] = 'Email kampus wajib menggunakan domain @' . $requiredEmailDomain . ' (contoh: nama@' . $requiredEmailDomain . ').';
        } else {
            $emailSql = $editingUserId !== null
                ? "SELECT id FROM users WHERE LOWER(email) = LOWER(:email) AND id <> :id LIMIT 1"
                : "SELECT id FROM users WHERE LOWER(email) = LOWER(:email) LIMIT 1";
            $emailStmt = $db->prepare($emailSql);
            $emailParams = [':email' => $email];
            if ($editingUserId !== null) {
                $emailParams[':id'] = $editingUserId;
            }
            $emailStmt->execute($emailParams);
            if ($emailStmt->fetchColumn()) {
                $errors['email'] = 'Alamat email sudah digunakan oleh akun lain.';
            }
        }

        $nimLabel = $group === 'mahasiswa' ? 'NIM' : 'NIP';
        if ($nimNip === '' || strlen($nimNip) < 3 || strlen($nimNip) > 50 || preg_match('/^[A-Za-z0-9._\-\/\s]+$/', $nimNip) !== 1) {
            $errors['nim_nip'] = "{$nimLabel} wajib diisi dengan format yang valid (3-50 karakter).";
        }

        $prodi = self::normalizeAllowedProdi($prodi);
        $allowedProdi = in_array($role, ['super_admin', 'admin_jurusan'], true)
            ? array_merge(self::ALLOWED_PRODI_LIST, ['Jurusan TIK'])
            : self::ALLOWED_PRODI_LIST;
        if ($prodi === '' || !in_array($prodi, $allowedProdi, true)) {
            $errors['prodi'] = 'Program studi wajib dipilih dari daftar yang tersedia.';
        }

        $tanggalMasuk = null;
        if ($group === 'mahasiswa') {
            $expectedPrefix = self::classPrefixForProdi($prodi);
            $kelasGroup = strtoupper(self::scalarInput($input, 'kelas_group'));
            $rawTahunMasuk = self::scalarInput($input, 'tahun_masuk');
            $rawTanggalMasuk = self::scalarInput($input, 'tanggal_masuk');
            $normalizedTanggalMasuk = '';
            $hasEntryInput = false;

            if ($rawTahunMasuk !== '') {
                $hasEntryInput = true;
                if (preg_match('/^\d{4}$/', $rawTahunMasuk) === 1) {
                    // Semua mahasiswa satu angkatan masuk serentak pada awal tahun ajaran (18 Agustus)
                    $normalizedTanggalMasuk = $rawTahunMasuk . '-08-18';
                }
            } elseif ($rawTanggalMasuk !== '') {
                $hasEntryInput = true;
                $normalizedTanggalMasuk = self::normalizeDateInputToIso($rawTanggalMasuk);
            }

            if ($kelasGroup === '' && $kelas !== '') {
                $parsedFallback = self::parseStructuredKelas($kelas);
                if ($parsedFallback !== null) {
                    $kelasGroup = $parsedFallback['group'];
                } elseif (preg_match('/^[A-Z]{2,5}-([1-8])([A-F]|CCIT|MSU|LZPU)$/', strtoupper($kelas), $legacyMatch) === 1) {
                    $kelasGroup = $legacyMatch[2];
                }
            }

            if ($expectedPrefix === '') {
                $errors['kelas'] = 'Pilih Program Studi terlebih dahulu agar kode kelas dapat ditentukan.';
            } elseif (!in_array($kelasGroup, self::ALLOWED_CLASS_GROUPS, true)) {
                $errors['kelas'] = 'Kode Kelas wajib dipilih (A–F, CCIT, MSU, atau LZPU).';
            } elseif ($hasEntryInput) {
                if ($normalizedTanggalMasuk === '') {
                    $errors['kelas'] = 'Tahun Ajaran Masuk tidak valid.';
                } else {
                    $entryYear = (int) substr($normalizedTanggalMasuk, 0, 4);
                    $maxYear = (int) date('Y') + 1;
                    if ($entryYear < 1990 || $entryYear > $maxYear) {
                        $errors['kelas'] = "Tahun Ajaran Masuk harus di antara 1990 dan {$maxYear}.";
                    } else {
                        $tanggalMasuk = $normalizedTanggalMasuk;
                        $computedSem = (string) self::calculateSemesterFromEntryDate($tanggalMasuk);
                        $kelas = "{$expectedPrefix}-{$computedSem}{$kelasGroup}";
                    }
                }
            } else {
                // Izinkan data warisan yang belum memiliki tanggal_masuk tetap tersimpan saat edit non-kelas
                $legacySemester = '';
                if ($editingUserId !== null) {
                    $existingStmt = $db->prepare(
                        self::hasTanggalMasukColumn($db)
                            ? 'SELECT kelas, tanggal_masuk FROM users WHERE id = :id LIMIT 1'
                            : 'SELECT kelas, NULL::date AS tanggal_masuk FROM users WHERE id = :id LIMIT 1'
                    );
                    $existingStmt->execute([':id' => $editingUserId]);
                    $existingRow = $existingStmt->fetch();
                    $existingEntry = is_array($existingRow) && !empty($existingRow['tanggal_masuk'])
                        ? substr((string) $existingRow['tanggal_masuk'], 0, 10)
                        : '';
                    if ($existingEntry === '' && is_array($existingRow)) {
                        $existingKelasStr = strtoupper(trim((string) ($existingRow['kelas'] ?? '')));
                        if (preg_match('/^[A-Z]{2,5}-([1-8])(?:[A-F]|CCIT|MSU|LZPU)$/', $existingKelasStr, $exMatch) === 1) {
                            $legacySemester = $exMatch[1];
                        }
                    }
                }
                if ($legacySemester !== '') {
                    $kelas = "{$expectedPrefix}-{$legacySemester}{$kelasGroup}";
                } else {
                    $errors['kelas'] = 'Pilih Kode Kelas (A–F, CCIT, MSU, LZPU) dan Tahun Ajaran Masuk mahasiswa.';
                }
            }
        } else {
            $kelas = null;
            $tanggalMasuk = null;
        }

        if (!in_array($status, ['active', 'inactive'], true)) {
            $errors['status'] = 'Status akun wajib dipilih antara Aktif atau Nonaktif.';
        }

        if ($editingUserId === null) {
            if (strlen($password) < 8 || strlen($password) > 128) {
                $errors['password'] = 'Kata sandi wajib diisi minimal 8 karakter.';
            }
            if ($passwordConfirm === '') {
                $errors['password_confirmation'] = 'Verifikasi kata sandi wajib diisi.';
            } elseif (!hash_equals($password, $passwordConfirm)) {
                $errors['password_confirmation'] = 'Verifikasi kata sandi tidak cocok dengan kata sandi.';
            }
        } elseif ($password !== '' || $passwordConfirm !== '') {
            if (strlen($password) < 8 || strlen($password) > 128) {
                $errors['password'] = 'Kata sandi baru minimal 8 karakter (atau kosongkan bila tidak diubah).';
            } elseif (!hash_equals($password, $passwordConfirm)) {
                $errors['password_confirmation'] = 'Verifikasi kata sandi tidak cocok dengan kata sandi baru.';
            }
        }

        $defaultPinApplied = false;
        if ($group === 'admin' || $role === 'mahasiswa') {
            // Administrator & Mahasiswa biasa tidak diatur PIN penandatangan dari form admin
            $pin = '';
        } elseif ($pin !== '' && preg_match('/^\d{6}$/', $pin) !== 1) {
            $errors['pin'] = 'PIN otorisasi opsional wajib terdiri dari tepat 6 digit angka.';
        } elseif ($role === 'mahasiswa_berpangkat' && $pin === '' && $editingUserId === null) {
            $derivedPin = self::deriveDefaultPinFromNim($nimNip);
            if ($derivedPin !== '') {
                $pin = $derivedPin;
                $defaultPinApplied = true;
            }
        }

        if ($role === 'mahasiswa_berpangkat') {
            if ($positionName === '' || mb_strlen($positionName, 'UTF-8') < 2 || mb_strlen($positionName, 'UTF-8') > 255) {
                $errors['position_name'] = 'Nama jabatan organisasi wajib diisi untuk Mahasiswa Berpangkat.';
            }
            $fromDt = self::parseIsoDate($validFrom);
            $untilDt = self::parseIsoDate($validUntil);
            if ($fromDt === null) {
                $errors['valid_from'] = 'Tanggal mulai berlaku jabatan wajib diisi (DD-MM-YYYY).';
            }
            if ($untilDt === null) {
                $errors['valid_until'] = 'Tanggal berlaku sampai jabatan wajib diisi (DD-MM-YYYY).';
            }
            if ($fromDt !== null && $untilDt !== null && $fromDt > $untilDt) {
                $errors['valid_until'] = 'Tanggal berlaku sampai harus sama atau lebih besar dari tanggal mulai berlaku.';
            }
        } elseif ($role === 'dosen') {
            if ($positionName === '__custom__') {
                $positionName = self::scalarInput($input, 'position_name_custom');
            }
            if ($positionName !== '') {
                if (mb_strlen($positionName, 'UTF-8') < 2 || mb_strlen($positionName, 'UTF-8') > 255) {
                    $errors['position_name'] = 'Nama jabatan dosen wajib terdiri dari 2 hingga 255 karakter.';
                }
                if ($validFrom === '' && $validUntil === '') {
                    $validFrom = (new DateTimeImmutable('today'))->format('Y-m-d');
                    $validUntil = (new DateTimeImmutable('today'))->modify('+2 years')->format('Y-m-d');
                } else {
                    $fromDt = self::parseIsoDate($validFrom);
                    $untilDt = self::parseIsoDate($validUntil);
                    if ($fromDt === null) {
                        $errors['valid_from'] = 'Tanggal mulai berlaku jabatan harus berformat DD-MM-YYYY.';
                    }
                    if ($untilDt === null) {
                        $errors['valid_until'] = 'Tanggal berlaku sampai jabatan harus berformat DD-MM-YYYY.';
                    }
                    if ($fromDt !== null && $untilDt !== null && $fromDt > $untilDt) {
                        $errors['valid_until'] = 'Tanggal berlaku sampai harus sama atau lebih besar dari tanggal mulai berlaku.';
                    }
                }
            } else {
                $validFrom = '';
                $validUntil = '';
            }
        } else {
            // Mahasiswa biasa tidak menyimpan jabatan organisasi aktif
            $positionName = '';
            $validFrom = '';
            $validUntil = '';
        }

        if (!empty($errors)) {
            return [
                'ok'     => false,
                'errors' => $errors,
                'data'   => [],
            ];
        }

        return [
            'ok'     => true,
            'errors' => [],
            'data'   => [
                'name'          => $name,
                'email'         => $email,
                'role'          => $role,
                'nim_nip'       => $nimNip,
                'prodi'         => $prodi,
                'kelas'         => $kelas,
                'tanggal_masuk' => $tanggalMasuk,
                'status'        => $status,
                'password'            => $password,
                'pin'                 => $pin,
                'default_pin_applied' => $defaultPinApplied,
                'position_name'       => $positionName,
                'valid_from'    => $validFrom,
                'valid_until'   => $validUntil,
            ],
        ];
    }

    private static function syncManagedPosition(
        PDO $db,
        int $userId,
        string $role,
        string $positionName,
        string $validFrom,
        string $validUntil
    ): void {
        if ($role === 'mahasiswa' || $positionName === '') {
            $expireStmt = $db->prepare("
                UPDATE user_positions
                SET valid_from = LEAST(valid_from, (CURRENT_DATE - INTERVAL '1 day')::date),
                    valid_until = LEAST(valid_until, (CURRENT_DATE - INTERVAL '1 day')::date),
                    updated_at = CURRENT_TIMESTAMP
                WHERE user_id = :user_id
                  AND valid_until >= CURRENT_DATE
            ");
            $expireStmt->execute([':user_id' => $userId]);
            return;
        }

        $expireOthers = $db->prepare("
            UPDATE user_positions
            SET valid_from = LEAST(valid_from, (CURRENT_DATE - INTERVAL '1 day')::date),
                valid_until = LEAST(valid_until, (CURRENT_DATE - INTERVAL '1 day')::date),
                updated_at = CURRENT_TIMESTAMP
            WHERE user_id = :user_id
              AND position_name <> :position_name
              AND valid_until >= CURRENT_DATE
        ");
        $expireOthers->execute([
            ':user_id'       => $userId,
            ':position_name' => $positionName,
        ]);

        $upsertPos = $db->prepare("
            INSERT INTO user_positions (user_id, position_name, valid_from, valid_until, created_at, updated_at)
            VALUES (:user_id, :position_name, :valid_from, :valid_until, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)
            ON CONFLICT (user_id, position_name) DO UPDATE
            SET valid_from = EXCLUDED.valid_from,
                valid_until = EXCLUDED.valid_until,
                updated_at = CURRENT_TIMESTAMP
        ");
        $upsertPos->execute([
            ':user_id'       => $userId,
            ':position_name' => $positionName,
            ':valid_from'    => $validFrom,
            ':valid_until'   => $validUntil,
        ]);
    }

    private static function appendAuditLog(
        PDO $db,
        array $actorUser,
        string $activity,
        string $payloadHash,
        string $status = 'VALID'
    ): void {
        $actorRoleLabel = match ((string) ($actorUser['role'] ?? 'super_admin')) {
            'super_admin'          => 'Super Admin',
            'admin_prodi'          => 'Admin Prodi',
            'admin_jurusan'        => 'Super Admin',
            'dosen'                => 'Dosen',
            'mahasiswa_berpangkat' => 'Mahasiswa Berpangkat',
            default                => 'Mahasiswa',
        };

        $stmt = $db->prepare("
            SELECT fn_append_audit_log(
                :actor_uid, :actor_name, :actor_role, NULL, :activity, :payload_hash, :status, ''
            )
        ");
        $stmt->execute([
            ':actor_uid'    => !empty($actorUser['id']) ? (int) $actorUser['id'] : null,
            ':actor_name'   => (string) ($actorUser['name'] ?? 'Admin Jurusan TIK'),
            ':actor_role'   => $actorRoleLabel,
            ':activity'     => $activity,
            ':payload_hash' => $payloadHash,
            ':status'       => $status,
        ]);
    }

    private static function defaultRolePermissionsCatalog(): array
    {
        return [
            ['task_key' => 'ajukan_dokumen',   'task_label' => 'Ajukan Dokumen Baru',      'sort_order' => 1, 'allow_mahasiswa' => true,  'allow_dosen' => true,  'allow_admin' => false, 'allow_admin_prodi' => false],
            ['task_key' => 'lihat_status',     'task_label' => 'Lihat Status Pengajuan',   'sort_order' => 2, 'allow_mahasiswa' => true,  'allow_dosen' => true,  'allow_admin' => true,  'allow_admin_prodi' => true],
            ['task_key' => 'ttd_dokumen',      'task_label' => 'Tanda Tangani Dokumen',    'sort_order' => 3, 'allow_mahasiswa' => false, 'allow_dosen' => true,  'allow_admin' => false, 'allow_admin_prodi' => false],
            ['task_key' => 'catatan_revisi',   'task_label' => 'Beri Catatan Revisi',      'sort_order' => 4, 'allow_mahasiswa' => false, 'allow_dosen' => true,  'allow_admin' => false, 'allow_admin_prodi' => false],
            ['task_key' => 'pengesahan_final', 'task_label' => 'Pengesahan Final PDF',     'sort_order' => 5, 'allow_mahasiswa' => false, 'allow_dosen' => true,  'allow_admin' => false, 'allow_admin_prodi' => false],
            ['task_key' => 'bulk_sign',        'task_label' => 'TTD Massal Dokumen',        'sort_order' => 6, 'allow_mahasiswa' => false, 'allow_dosen' => true,  'allow_admin' => false, 'allow_admin_prodi' => false],
            ['task_key' => 'akses_audit',      'task_label' => 'Akses Jejak Audit Hash',   'sort_order' => 7, 'allow_mahasiswa' => false, 'allow_dosen' => false, 'allow_admin' => true,  'allow_admin_prodi' => true],
            ['task_key' => 'kelola_peran',     'task_label' => 'Kelola Pengguna & Peran',  'sort_order' => 8, 'allow_mahasiswa' => false, 'allow_dosen' => false, 'allow_admin' => true,  'allow_admin_prodi' => true],
            ['task_key' => 'master_ttd_pin',   'task_label' => 'Kelola TTD & PIN',         'sort_order' => 9, 'allow_mahasiswa' => true,  'allow_dosen' => true,  'allow_admin' => false, 'allow_admin_prodi' => false],
        ];
    }

    private static function permissionLocksForTask(string $taskKey): array
    {
        $adminLock = match ($taskKey) {
            'ajukan_dokumen', 'ttd_dokumen', 'catatan_revisi', 'pengesahan_final', 'bulk_sign', 'master_ttd_pin' => false,
            'lihat_status', 'akses_audit', 'kelola_peran' => true,
            default => null,
        };

        return [
            'mahasiswa' => match ($taskKey) {
                'ttd_dokumen', 'catatan_revisi', 'pengesahan_final', 'bulk_sign', 'akses_audit', 'kelola_peran' => false,
                'master_ttd_pin' => true,
                default => null,
            },
            'dosen' => match ($taskKey) {
                'akses_audit', 'kelola_peran' => false,
                'ttd_dokumen', 'master_ttd_pin' => true,
                default => null,
            },
            'admin'       => $adminLock,
            'admin_prodi' => $adminLock,
        ];
    }

    private static function normalizePermissionRow(array $row): array
    {
        $taskKey = (string) ($row['task_key'] ?? '');
        $taskLabel = (string) ($row['task_label'] ?? '');
        $locks = self::permissionLocksForTask($taskKey);

        $mhs = $locks['mahasiswa'] !== null ? $locks['mahasiswa'] : (bool) ($row['allow_mahasiswa'] ?? false);
        $dosen = $locks['dosen'] !== null ? $locks['dosen'] : (bool) ($row['allow_dosen'] ?? false);
        $admin = $locks['admin'] !== null ? $locks['admin'] : (bool) ($row['allow_admin'] ?? false);
        $adminProdi = $locks['admin_prodi'] !== null
            ? $locks['admin_prodi']
            : (bool) ($row['allow_admin_prodi'] ?? $admin);

        return [
            'task_key'          => $taskKey,
            'task'              => $taskLabel,
            'task_label'        => $taskLabel,
            'sort_order'        => (int) ($row['sort_order'] ?? 0),
            'mahasiswa'         => $mhs,
            'dosen'             => $dosen,
            'admin'             => $admin,
            'admin_prodi'       => $adminProdi,
            'allow_mahasiswa'   => $mhs,
            'allow_dosen'       => $dosen,
            'allow_admin'       => $admin,
            'allow_admin_prodi' => $adminProdi,
            'locks'             => $locks,
        ];
    }

    private static function parseIsoDate(string $value): ?DateTimeImmutable
    {
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1) {
            return null;
        }
        $dt = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        if (!$dt || $dt->format('Y-m-d') !== $value) {
            return null;
        }
        return $dt;
    }

    private static function scalarInput(array $source, string $key, string $default = ''): string
    {
        $val = $source[$key] ?? null;
        if (is_string($val)) {
            return trim($val);
        }
        if (is_int($val) || is_float($val)) {
            return trim((string) $val);
        }
        return $default;
    }

    /**
     * Perbarui profil akun pengguna sendiri (hanya nama lengkap dan program studi).
     * Peran, NIM/NIP, email kampus, dan jabatan tidak pernah dapat diubah melalui metode ini.
     *
     * @return array{ok: bool, errors: array<string, string>, user: ?array}
     */
    /**
     * Perbarui estimasi waktu tanda tangan langsung oleh Dosen / Mahasiswa Berpangkat.
     */
    public static function updateSigningEstimate(int $userId, ?float $hours, string $note = ''): bool
    {
        if ($userId <= 0) {
            return false;
        }
        $db = Database::getConnection();
        if (!$db) {
            return false;
        }
        $cleanHours = ($hours !== null && is_finite($hours) && $hours > 0)
            ? round(min(720.0, max(0.5, $hours)), 2)
            : null;
        $cleanNote = mb_substr(trim($note), 0, 120, 'UTF-8');
        try {
            $stmt = $db->prepare("
                UPDATE users
                SET signing_estimate_hours = :hours,
                    signing_estimate_note = :note,
                    updated_at = CURRENT_TIMESTAMP
                WHERE id = :uid
            ");
            $stmt->execute([
                ':hours' => $cleanHours,
                ':note'  => $cleanNote !== '' ? $cleanNote : null,
                ':uid'   => $userId,
            ]);
            return true;
        } catch (Throwable) {
            return false;
        }
    }

    public static function updateProfile(int $userId, string $name, string $prodi): array
    {
        $cleanName = trim($name);
        $cleanProdi = trim($prodi);
        $errors = [];

        if ($userId <= 0) {
            return [
                'ok'     => false,
                'errors' => ['general' => 'Identitas akun pengguna tidak valid.'],
                'user'   => null,
            ];
        }

        if ($cleanName === '') {
            $errors['name'] = 'Nama lengkap wajib diisi.';
        } elseif (mb_strlen($cleanName, 'UTF-8') > 150) {
            $errors['name'] = 'Nama lengkap maksimal 150 karakter.';
        }

        if ($cleanProdi !== '' && mb_strlen($cleanProdi, 'UTF-8') > 120) {
            $errors['prodi'] = 'Program studi maksimal 120 karakter.';
        }

        if (!empty($errors)) {
            return [
                'ok'     => false,
                'errors' => $errors,
                'user'   => null,
            ];
        }

        $db = Database::getConnection();
        if (!$db) {
            return [
                'ok'     => false,
                'errors' => ['general' => 'Koneksi basis data tidak tersedia.'],
                'user'   => null,
            ];
        }

        try {
            $db->beginTransaction();

            $lockStmt = $db->prepare("SELECT id, name, email, role, prodi FROM users WHERE id = :id FOR UPDATE");
            $lockStmt->execute([':id' => $userId]);
            $existing = $lockStmt->fetch();

            if (!$existing) {
                $db->rollBack();
                return [
                    'ok'     => false,
                    'errors' => ['general' => 'Akun pengguna tidak ditemukan di basis data.'],
                    'user'   => null,
                ];
            }

            // Keamanan & integritas akademik: Program Studi tidak dapat diubah sendiri lewat halaman /profil
            // oleh pengguna mana pun (hanya dapat diubah Administrator melalui Manajemen Peran dengan audit log).
            $existingProdi = trim((string) ($existing['prodi'] ?? ''));
            $effectiveProdi = $existingProdi;

            $updStmt = $db->prepare("
                UPDATE users
                SET name = :name,
                    prodi = :prodi,
                    updated_at = CURRENT_TIMESTAMP
                WHERE id = :id
            ");
            $updStmt->execute([
                ':name'  => $cleanName,
                ':prodi' => $effectiveProdi,
                ':id'    => $userId,
            ]);

            $changes = [];
            if ((string) ($existing['name'] ?? '') !== $cleanName) {
                $changes[] = 'name: ' . (string) ($existing['name'] ?? '') . ' -> ' . $cleanName;
            }
            if ($existingProdi !== $effectiveProdi) {
                $changes[] = 'prodi: ' . ($existingProdi !== '' ? $existingProdi : '-') . ' -> ' . $effectiveProdi;
            }

            if (!empty($changes)) {
                $diffSummary = implode('; ', $changes);
                $activity = sprintf(
                    'Pengaturan Profil: %s memperbarui profil akun (%s)',
                    $cleanName,
                    $diffSummary
                );
                $payloadHash = hash('sha256', (string) json_encode([
                    'action'  => 'update_profile',
                    'user_id' => $userId,
                    'diff'    => $diffSummary,
                ], JSON_UNESCAPED_UNICODE));

                self::appendAuditLog($db, $existing, $activity, $payloadHash, 'VALID');
            }

            $db->commit();

            return [
                'ok'     => true,
                'errors' => [],
                'user'   => self::findById($userId),
            ];
        } catch (Throwable) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            return [
                'ok'     => false,
                'errors' => ['general' => 'Gagal menyimpan pembaruan profil ke basis data.'],
                'user'   => null,
            ];
        }
    }

    /**
     * Perbarui kata sandi akun pengguna setelah memverifikasi password lama dengan password_verify.
     *
     * @return array{ok: bool, errors: array<string, string>}
     */
    public static function updatePassword(
        int $userId,
        string $currentPassword,
        string $newPassword,
        string $confirmPassword
    ): array {
        $errors = [];

        if ($userId <= 0) {
            return [
                'ok'     => false,
                'errors' => ['general' => 'Identitas akun pengguna tidak valid.'],
            ];
        }

        if ($currentPassword === '') {
            $errors['current_password'] = 'Kata sandi lama wajib diisi.';
        }

        if (mb_strlen($newPassword, 'UTF-8') < 8) {
            $errors['new_password'] = 'Kata sandi baru minimal terdiri dari 8 karakter.';
        } elseif (mb_strlen($newPassword, 'UTF-8') > 128) {
            $errors['new_password'] = 'Kata sandi baru maksimal 128 karakter.';
        }

        if ($confirmPassword === '') {
            $errors['confirm_password'] = 'Verifikasi kata sandi baru wajib diisi.';
        } elseif (!hash_equals($newPassword, $confirmPassword)) {
            $errors['confirm_password'] = 'Verifikasi kata sandi baru tidak cocok dengan kata sandi baru.';
        }

        if (!empty($errors)) {
            return [
                'ok'     => false,
                'errors' => $errors,
            ];
        }

        $db = Database::getConnection();
        if (!$db) {
            return [
                'ok'     => false,
                'errors' => ['general' => 'Koneksi basis data tidak tersedia.'],
            ];
        }

        try {
            $db->beginTransaction();

            $stmt = $db->prepare("SELECT id, name, email, role, password_hash FROM users WHERE id = :id FOR UPDATE");
            $stmt->execute([':id' => $userId]);
            $existing = $stmt->fetch();

            if (!$existing) {
                $db->rollBack();
                return [
                    'ok'     => false,
                    'errors' => ['general' => 'Akun pengguna tidak ditemukan di basis data.'],
                ];
            }

            if (!password_verify($currentPassword, (string) ($existing['password_hash'] ?? ''))) {
                $db->rollBack();
                return [
                    'ok'     => false,
                    'errors' => ['current_password' => 'Kata sandi lama yang Anda masukkan tidak sesuai.'],
                ];
            }

            $newHash = password_hash($newPassword, PASSWORD_DEFAULT);
            $updStmt = $db->prepare("
                UPDATE users
                SET password_hash = :password_hash,
                    updated_at = CURRENT_TIMESTAMP
                WHERE id = :id
            ");
            $updStmt->execute([
                ':password_hash' => $newHash,
                ':id'            => $userId,
            ]);

            $activity = sprintf(
                'Keamanan Akun: %s memperbarui kata sandi akun',
                (string) ($existing['name'] ?? 'Pengguna')
            );
            $payloadHash = hash('sha256', (string) json_encode([
                'action'  => 'update_password',
                'user_id' => $userId,
            ], JSON_UNESCAPED_UNICODE));

            self::appendAuditLog($db, $existing, $activity, $payloadHash, 'VALID');

            $db->commit();

            return [
                'ok'     => true,
                'errors' => [],
            ];
        } catch (Throwable) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            return [
                'ok'     => false,
                'errors' => ['general' => 'Gagal menyimpan kata sandi baru ke basis data.'],
            ];
        }
    }
}
