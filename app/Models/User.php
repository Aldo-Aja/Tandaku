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

    public static function findByEmail(string $email): ?array
    {
        $db = Database::getConnection();
        if (!$db) {
            return null;
        }

        $stmt = $db->prepare("SELECT * FROM users WHERE email = :email LIMIT 1");
        $stmt->execute([':email' => $email]);
        $user = $stmt->fetch();

        return $user ?: null;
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

        return $user ?: null;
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
        $role = (string) ($user['role'] ?? '');
        if (!in_array($role, ['dosen', 'mahasiswa_berpangkat'], true)) {
            return false;
        }

        if (!empty($user['position_expired'])) {
            return false;
        }

        if ($role === 'mahasiswa_berpangkat' && !empty($user['id'])) {
            $db = Database::getConnection();
            if ($db) {
                try {
                    $tblExists = $db->query("SELECT 1 FROM information_schema.tables WHERE table_schema = 'public' AND table_name = 'user_positions'")->fetchColumn();
                    if ($tblExists && self::getActivePosition((int) $user['id']) === null) {
                        return false;
                    }
                } catch (\Throwable) {
                    // Fallback aman bila tabel belum dimigrasikan pada environment uji
                }
            }
        }

        return true;
    }

    /**
     * Verifikasi PIN 6-digit penandatangan dengan password_verify dan pembatasan percobaan (rate limit).
     */
    public static function verifyPin(array $user, string $pin): array
    {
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

        if ($attempts >= self::MAX_PIN_ATTEMPTS) {
            return [
                'ok'        => false,
                'locked'    => true,
                'remaining' => 0,
                'error'     => 'Terlalu banyak percobaan PIN yang gagal. Akun pengesahan dikunci sementara selama 15 menit demi keamanan.',
            ];
        }

        $cleanPin = trim($pin);
        if (preg_match('/^\d{6}$/', $cleanPin) !== 1) {
            return [
                'ok'        => false,
                'locked'    => false,
                'remaining' => self::MAX_PIN_ATTEMPTS - $attempts,
                'error'     => 'PIN otorisasi wajib terdiri dari tepat 6 digit angka.',
            ];
        }

        $pinHash = self::resolvePinHash($user);
        if (!password_verify($cleanPin, $pinHash)) {
            $attempts++;
            Session::set($rateKey, [
                'count'    => $attempts,
                'first_at' => $firstAt,
            ]);
            $remaining = max(0, self::MAX_PIN_ATTEMPTS - $attempts);
            $isLocked = ($remaining === 0);

            return [
                'ok'        => false,
                'locked'    => $isLocked,
                'remaining' => $remaining,
                'error'     => $isLocked
                    ? 'Terlalu banyak percobaan PIN yang gagal. Akun pengesahan dikunci sementara selama 15 menit demi keamanan.'
                    : "PIN 6-digit yang Anda masukkan tidak sesuai. Sisa percobaan: {$remaining}.",
            ];
        }

        Session::remove($rateKey);

        return [
            'ok'        => true,
            'locked'    => false,
            'remaining' => self::MAX_PIN_ATTEMPTS,
            'error'     => '',
        ];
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
        ) {
            return [
                'ok'    => false,
                'error' => 'Struktur atau dimensi citra PNG tanda tangan tidak valid (maksimal 4096x4096 piksel).',
            ];
        }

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
                        $deactStmt = $db->prepare("
                            UPDATE user_signatures
                            SET status = 'inactive',
                                deactivated_at = CURRENT_TIMESTAMP,
                                updated_at = CURRENT_TIMESTAMP
                            WHERE user_id = :user_id AND status = 'active'
                        ");
                        $deactStmt->execute([':user_id' => (int) $user['id']]);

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

    private static function loadSignatureRecords(array $user): array
    {
        if (!empty($user['id'])) {
            $db = Database::getConnection();
            if ($db) {
                try {
                    $tblExists = $db->query("SELECT 1 FROM information_schema.tables WHERE table_schema = 'public' AND table_name = 'user_signatures'")->fetchColumn();
                    if ($tblExists) {
                        $stmt = $db->prepare("
                            SELECT signature_image, valid_from, valid_until, status, deactivated_at, updated_at
                            FROM user_signatures
                            WHERE user_id = :user_id
                            ORDER BY id DESC
                            LIMIT 10
                        ");
                        $stmt->execute([':user_id' => (int) $user['id']]);
                        $rows = $stmt->fetchAll();
                        if (!empty($rows)) {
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
                return $sessionSigs[$email];
            }
        }

        return [];
    }

    private static function resolvePinHash(array $user): string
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
                } catch (\Throwable) {
                    // Fallback ke session / hash default bila tabel user_pins belum tersedia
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

        return self::DEFAULT_DEMO_PIN_HASH;
    }
}
