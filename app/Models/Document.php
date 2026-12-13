<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use App\Services\SigningDurationEstimator;
use DateTimeImmutable;
use PDO;
use RuntimeException;
use Throwable;

class Document
{
    public const ALLOWED_PER_PAGE = [5, 10, 25, 50];
    public const ALLOWED_ADMIN_PER_PAGE = [3, 5, 10, 25, 50];
    public const ALLOWED_STATUSES = ['MENUNGGU TTD', 'PERLU REVISI', 'DIPROSES', 'SELESAI'];
    public const ALLOWED_INCOMING_STATUSES = ['MENUNGGU BERKAS', 'DITERIMA', 'MENUNGGU TTD', 'PERLU REVISI', 'DIPROSES', 'SELESAI'];

    /**
     * Direktori penandatangan dinamis dari PostgreSQL (HIGH-06):
     * hanya mengembalikan akun aktif ber-role `dosen` atau `mahasiswa_berpangkat`
     * yang memiliki jabatan berlaku (CURRENT_DATE BETWEEN valid_from AND valid_until).
     */
    public static function signersDirectory(): array
    {
        $db = Database::getConnection();
        if (!$db) {
            return [];
        }

        try {
            $stmt = $db->query("
                SELECT u.id,
                       u.name,
                       u.email,
                       u.role,
                       COALESCE(u.nim_nip, '') AS nim_nip,
                       COALESCE(pos.position_name, '') AS position_name
                FROM users u
                LEFT JOIN LATERAL (
                    SELECT up.position_name
                    FROM user_positions up
                    WHERE up.user_id = u.id
                      AND CURRENT_DATE BETWEEN up.valid_from AND up.valid_until
                    ORDER BY up.valid_until DESC, up.id DESC
                    LIMIT 1
                ) pos ON TRUE
                WHERE LOWER(TRIM(COALESCE(u.status, 'active'))) = 'active'
                  AND (
                      u.role = 'dosen'
                      OR (u.role = 'mahasiswa_berpangkat' AND pos.position_name IS NOT NULL)
                  )
                ORDER BY
                    CASE WHEN u.role = 'dosen' THEN 0 ELSE 1 END ASC,
                    u.id ASC
            ");

            $list = [];
            foreach ($stmt->fetchAll() as $row) {
                $role = strtolower(trim((string) ($row['role'] ?? '')));
                $posName = trim((string) ($row['position_name'] ?? ''));
                $stage = self::deriveStageLabel($role, $posName);
                $roleLabel = $posName !== ''
                    ? $posName
                    : ($role === 'mahasiswa_berpangkat' ? 'Mahasiswa Berpangkat' : 'Dosen');

                $list[] = [
                    'id'            => (string) (int) $row['id'],
                    'stage'         => $stage,
                    'name'          => (string) ($row['name'] ?? ''),
                    'role'          => $roleLabel,
                    'account_role'  => $role,
                    'email'         => (string) ($row['email'] ?? ''),
                    'nip'           => trim((string) ($row['nim_nip'] ?? '')),
                    'id_label'      => $role === 'mahasiswa_berpangkat' ? 'NIM' : 'NIP',
                    'required_role' => $role,
                ];
            }

            return $list;
        } catch (Throwable) {
            return [];
        }
    }

    /**
     * Turunkan label tahap ringkas dari jabatan aktif atau role penandatangan.
     */
    private static function deriveStageLabel(string $role, string $positionName): string
    {
        if ($positionName !== '') {
            $lower = strtolower($positionName);
            if (str_contains($lower, 'ketua jurusan') || str_contains($lower, 'kajur')) {
                return 'Pengesahan Kajur';
            }
            if (str_contains($lower, 'koordinator prodi') || str_contains($lower, 'kaprodi')) {
                return str_contains($lower, 'pembimbing') ? 'Dosen Pembimbing' : 'Koordinator Prodi';
            }
            if (str_contains($lower, 'dosen pembimbing')) {
                return 'Dosen Pembimbing';
            }
            if (str_contains($lower, 'dosen pengampu')) {
                return 'Dosen Pengampu';
            }
            if (str_contains($lower, 'ketua himpunan') || str_contains($lower, 'kahim')) {
                return 'Ketua Himpunan';
            }
            return $positionName;
        }

        return $role === 'mahasiswa_berpangkat' ? 'Mahasiswa Berpangkat' : 'Dosen Pembimbing';
    }

    /**
     * Ambil daftar ID `users.id` dosen aktif secara dinamis sebagai pengganti fallback hardcoded (REG-03).
     *
     * @param list<string> $excludeIds
     * @return list<string>
     */
    public static function defaultDosenSignerIds(int $limit = 1, array $excludeIds = []): array
    {
        $out = [];
        foreach (self::signersDirectory() as $entry) {
            if (($entry['account_role'] ?? '') !== 'dosen') {
                continue;
            }
            $sid = (string) ($entry['id'] ?? '');
            if ($sid === '' || in_array($sid, $excludeIds, true)) {
                continue;
            }
            $out[] = $sid;
            if (count($out) >= max(1, $limit)) {
                break;
            }
        }
        return $out;
    }

    /**
     * Periksa apakah pengguna yang sedang login adalah pengaju (pemilik) dokumen.
     */
    public static function isOwnerUser(array $doc, ?array $user): bool
    {
        if (!is_array($user)) {
            return false;
        }
        $uid = (int) ($user['id'] ?? 0);
        $docOwnerId = (int) ($doc['owner_user_id'] ?? 0);
        if ($uid > 0 && $docOwnerId > 0) {
            return $uid === $docOwnerId;
        }
        $uEmail = strtolower(trim((string) ($user['email'] ?? '')));
        $docOwnerEmail = strtolower(trim((string) ($doc['owner_email'] ?? '')));
        return $uEmail !== '' && $docOwnerEmail !== '' && $uEmail === $docOwnerEmail;
    }

    /**
     * Ambil atau cadangkan kode verifikasi acak 64-bit (16 hex) untuk versi terbaru dokumen (REG-02).
     * Kode yang dicadangkan tetap tidak dapat memverifikasi dokumen hingga status = 'SELESAI' dan dv.is_final = TRUE,
     * namun memastikan seluruh penandatangan (tahap 1..n) membubuhkan QR code dengan kode verifikasi final yang sama.
     */
    public static function getOrCreateVerificationCode(int $docDbId): string
    {
        $db = Database::getConnection();
        if (!$db || $docDbId <= 0) {
            return \App\Services\ProsesKriptografi::generateVerificationCode();
        }

        try {
            $verStmt = $db->prepare("
                SELECT id
                FROM document_versions
                WHERE document_id = :doc_id
                ORDER BY version_no DESC, id DESC
                LIMIT 1
            ");
            $verStmt->execute([':doc_id' => $docDbId]);
            $verId = (int) ($verStmt->fetchColumn() ?: 0);
            if ($verId <= 0) {
                return \App\Services\ProsesKriptografi::generateVerificationCode();
            }

            $existingStmt = $db->prepare("
                SELECT code
                FROM verification_codes
                WHERE document_id = :doc_id AND document_version_id = :ver_id
                ORDER BY id DESC
                LIMIT 1
            ");
            $existingStmt->execute([
                ':doc_id' => $docDbId,
                ':ver_id' => $verId,
            ]);
            $existingCode = strtoupper(trim((string) ($existingStmt->fetchColumn() ?: '')));
            if ($existingCode !== '' && preg_match('/^[A-F0-9]{12,32}$/', $existingCode) === 1) {
                return $existingCode;
            }

            $newCode = \App\Services\ProsesKriptografi::generateVerificationCode();
            $ins = $db->prepare("
                INSERT INTO verification_codes (document_id, document_version_id, code)
                VALUES (:doc_id, :ver_id, :code)
                ON CONFLICT (code) DO NOTHING
            ");
            $ins->execute([
                ':doc_id' => $docDbId,
                ':ver_id' => $verId,
                ':code'   => $newCode,
            ]);
            return $newCode;
        } catch (Throwable) {
            return \App\Services\ProsesKriptografi::generateVerificationCode();
        }
    }

    /**
     * Periksa apakah role termasuk level Admin (Super Admin, Admin Prodi, atau alias lama Admin Jurusan).
     */
    public static function isAdminRole(string $role): bool
    {
        return in_array($role, ['super_admin', 'admin_prodi', 'admin_jurusan'], true);
    }

    /**
     * Periksa apakah role termasuk Super Admin (akses lintas semua program studi).
     */
    public static function isSuperAdminRole(string $role): bool
    {
        return in_array($role, ['super_admin', 'admin_jurusan'], true);
    }

    /**
     * Ambil batas cakupan program studi untuk Admin.
     * Mengembalikan null untuk Super Admin (lintas semua prodi), atau nama prodi untuk Admin Prodi ('' bila kosong).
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
     * Ambil seluruh dokumen yang boleh diakses oleh pengguna saat ini dari PostgreSQL.
     */
    public static function allForUser(array $user): array
    {
        $db = Database::getConnection();
        if (!$db) {
            return [];
        }

        $role = (string) ($user['role'] ?? 'mahasiswa');
        $email = strtolower(trim((string) ($user['email'] ?? '')));
        $userId = self::resolveUserId($db, $user);

        if (self::isAdminRole($role)) {
            $hasProfileCols = self::hasUserProfileColumns($db);
            $hasEntryDateCol = $hasProfileCols && \App\Models\User::hasTanggalMasukColumn($db);
            $profileCols = $hasProfileCols
                ? ', u.nim_nip AS owner_nim_nip, u.prodi AS owner_prodi, u.kelas AS owner_kelas'
                    . ($hasEntryDateCol ? ', u.tanggal_masuk AS owner_tanggal_masuk' : ', NULL::date AS owner_tanggal_masuk')
                : '';
            $prodiScope = self::resolveAdminProdiScope($user);

            if ($prodiScope !== null) {
                if (!$hasProfileCols || $prodiScope === '') {
                    return [];
                }
                $stmt = $db->prepare("
                    SELECT d.*, u.name AS owner_name, u.email AS owner_email, u.role AS owner_role{$profileCols}
                    FROM documents d
                    JOIN users u ON u.id = d.owner_user_id
                    WHERE LOWER(TRIM(COALESCE(u.prodi, ''))) = LOWER(TRIM(:prodi))
                    ORDER BY d.submitted_at DESC, d.id DESC
                ");
                $stmt->execute([':prodi' => $prodiScope]);
                $rows = $stmt->fetchAll();
                return self::hydrateDocumentRows($db, $rows, $role, $email, $userId);
            }

            $stmt = $db->query("
                SELECT d.*, u.name AS owner_name, u.email AS owner_email, u.role AS owner_role{$profileCols}
                FROM documents d
                JOIN users u ON u.id = d.owner_user_id
                ORDER BY d.submitted_at DESC, d.id DESC
            ");
            $rows = $stmt->fetchAll();
            return self::hydrateDocumentRows($db, $rows, $role, $email, $userId);
        }

        if ($userId <= 0) {
            return [];
        }

        if ($role === 'dosen' || $role === 'mahasiswa_berpangkat') {
            $stmt = $db->prepare("
                SELECT DISTINCT d.*, u.name AS owner_name, u.email AS owner_email, u.role AS owner_role
                FROM documents d
                JOIN users u ON u.id = d.owner_user_id
                LEFT JOIN signing_steps ss ON ss.document_id = d.id AND ss.assigned_user_id = :assigned_uid
                WHERE d.owner_user_id = :owner_uid OR ss.id IS NOT NULL
                ORDER BY d.submitted_at DESC, d.id DESC
            ");
            $stmt->execute([
                ':assigned_uid' => $userId,
                ':owner_uid'    => $userId,
            ]);
            return self::hydrateDocumentRows($db, $stmt->fetchAll(), $role, $email, $userId);
        }

        return self::ownDocumentsForUser($user);
    }

    /**
     * Ambil hanya dokumen yang diajukan oleh pengguna saat ini (owner_user_id === user.id).
     */
    public static function ownDocumentsForUser(array $user): array
    {
        $db = Database::getConnection();
        if (!$db) {
            return [];
        }

        $role = (string) ($user['role'] ?? 'mahasiswa');
        $email = strtolower(trim((string) ($user['email'] ?? '')));
        $userId = self::resolveUserId($db, $user);
        if ($userId <= 0) {
            return [];
        }

        $stmt = $db->prepare("
            SELECT d.*, u.name AS owner_name, u.email AS owner_email, u.role AS owner_role
            FROM documents d
            JOIN users u ON u.id = d.owner_user_id
            WHERE d.owner_user_id = :owner_uid
            ORDER BY d.submitted_at DESC, d.id DESC
        ");
        $stmt->execute([':owner_uid' => $userId]);

        return self::hydrateDocumentRows($db, $stmt->fetchAll(), $role, $email, $userId);
    }

    /**
     * Ambil daftar antrean penandatanganan untuk Dosen atau Mahasiswa Berpangkat.
     * Hanya dokumen yang menugaskan pengguna ini dan BUKAN miliknya sendiri (AGENTS.md §6.4).
     */
    public static function signingQueueForUser(array $user): array
    {
        $role = (string) ($user['role'] ?? 'mahasiswa');
        if (!in_array($role, ['dosen', 'mahasiswa_berpangkat'], true)) {
            return [];
        }

        $db = Database::getConnection();
        if (!$db) {
            return [];
        }

        $email = strtolower(trim((string) ($user['email'] ?? '')));
        $userId = self::resolveUserId($db, $user);
        if ($userId <= 0) {
            return [];
        }

        $verifiedGateSql = self::hasAdminVerifiedColumns($db)
            ? ' AND d.admin_verified_at IS NOT NULL'
            : '';

        $stmt = $db->prepare("
            SELECT DISTINCT d.*, u.name AS owner_name, u.email AS owner_email, u.role AS owner_role
            FROM documents d
            JOIN users u ON u.id = d.owner_user_id
            JOIN signing_steps ss ON ss.document_id = d.id AND ss.assigned_user_id = :assigned_uid
            WHERE d.owner_user_id <> :owner_uid{$verifiedGateSql}
            ORDER BY d.submitted_at DESC, d.id DESC
        ");
        $stmt->execute([
            ':assigned_uid' => $userId,
            ':owner_uid'    => $userId,
        ]);

        $hydrated = self::hydrateDocumentRows($db, $stmt->fetchAll(), $role, $email, $userId);
        foreach ($hydrated as &$doc) {
            if (!empty($doc['is_active_signer']) && ($doc['status'] ?? '') === 'MENUNGGU TTD') {
                $doc['action_label'] = 'Bubuhi';
                $doc['action_url'] = '/pengesahan?id=' . rawurlencode($doc['id']);
            } else {
                $doc['action_label'] = 'Lihat';
                $doc['action_url'] = '/pelacakan/detail?id=' . rawurlencode($doc['id']);
            }

            if (!empty($doc['viewer_has_signed']) && strtoupper((string) ($doc['status'] ?? '')) === 'MENUNGGU TTD') {
                $doc['display_status'] = 'SUDAH DITANDATANGANI';
                $turnStage = trim((string) ($doc['stage'] ?? ''));
                $turnSigner = trim((string) ($doc['signer'] ?? ''));
                $turnParts = array_filter([$turnStage, $turnSigner], static fn(string $v): bool => $v !== '');
                if (!empty($turnParts)) {
                    $doc['next_turn_label'] = 'Giliran: ' . implode(' | ', $turnParts);
                }
            }
        }
        unset($doc);

        return $hydrated;
    }

    /**
     * Ambil riwayat dokumen yang pernah dibubuhi tanda tangan / disahkan pengguna untuk halaman Master TTD & PIN.
     */
    public static function signedHistoryForUser(array $user): array
    {
        $db = Database::getConnection();
        if (!$db) {
            return [];
        }

        $role = (string) ($user['role'] ?? 'mahasiswa');
        $email = strtolower(trim((string) ($user['email'] ?? '')));
        $userId = self::resolveUserId($db, $user);
        if ($userId <= 0) {
            return [];
        }

        if (in_array($role, ['dosen', 'mahasiswa_berpangkat'], true)) {
            $stmt = $db->prepare("
                SELECT d.*, u.name AS owner_name, u.email AS owner_email, u.role AS owner_role,
                       MAX(sig.signed_at) AS user_signed_at
                FROM documents d
                JOIN users u ON u.id = d.owner_user_id
                JOIN signatures sig ON sig.document_id = d.id AND sig.signer_user_id = :signer_uid
                GROUP BY d.id, u.name, u.email, u.role
                ORDER BY user_signed_at DESC, d.id DESC
            ");
            $stmt->execute([':signer_uid' => $userId]);
            return self::hydrateDocumentRows($db, $stmt->fetchAll(), $role, $email, $userId);
        }

        $stmt = $db->prepare("
            SELECT d.*, u.name AS owner_name, u.email AS owner_email, u.role AS owner_role
            FROM documents d
            JOIN users u ON u.id = d.owner_user_id
            WHERE d.owner_user_id = :owner_uid AND d.status = 'SELESAI'
            ORDER BY d.completed_at DESC, d.id DESC
        ");
        $stmt->execute([':owner_uid' => $userId]);
        return self::hydrateDocumentRows($db, $stmt->fetchAll(), $role, $email, $userId);
    }

    /**
     * Ambil antrean dokumen tertunda untuk pemantauan Admin (metadata saja, dapat disaring per prodi).
     */
    public static function adminPendingQueue(?string $prodiScope = null): array
    {
        $db = Database::getConnection();
        if (!$db) {
            return [];
        }

        if ($prodiScope !== null) {
            if (!self::hasUserProfileColumns($db) || trim($prodiScope) === '') {
                return [];
            }
            $stmt = $db->prepare("
                SELECT d.*, u.name AS owner_name, u.email AS owner_email, u.role AS owner_role
                FROM documents d
                JOIN users u ON u.id = d.owner_user_id
                WHERE d.status IN ('MENUNGGU TTD', 'DIPROSES')
                  AND LOWER(TRIM(COALESCE(u.prodi, ''))) = LOWER(TRIM(:prodi))
                ORDER BY d.submitted_at ASC, d.id ASC
            ");
            $stmt->execute([':prodi' => trim($prodiScope)]);
            $docs = self::hydrateDocumentRows($db, $stmt->fetchAll(), 'admin_prodi', '', 0);
        } else {
            $stmt = $db->query("
                SELECT d.*, u.name AS owner_name, u.email AS owner_email, u.role AS owner_role
                FROM documents d
                JOIN users u ON u.id = d.owner_user_id
                WHERE d.status IN ('MENUNGGU TTD', 'DIPROSES')
                ORDER BY d.submitted_at ASC, d.id ASC
            ");
            $docs = self::hydrateDocumentRows($db, $stmt->fetchAll(), 'super_admin', '', 0);
        }

        $pending = [];
        foreach ($docs as $doc) {
            $roleLabel = match ($doc['owner_role'] ?? 'mahasiswa') {
                'dosen'                => 'Dosen',
                'mahasiswa_berpangkat' => 'Mahasiswa Berpangkat',
                default                => 'Mahasiswa',
            };
            $daysWait = self::daysElapsedFromIso((string) ($doc['submitted_iso'] ?? date('Y-m-d')));
            $slaAlert = ($daysWait >= 3);
            $waitLabel = $daysWait === 0
                ? 'Baru diajukan hari ini'
                : ($slaAlert ? "{$daysWait} hari tertahan (Melewati SLA)" : "{$daysWait} hari tertahan");

            $pending[] = [
                'id'           => $doc['id'],
                'title'        => $doc['title'],
                'submitter'    => $doc['owner'] . " ({$roleLabel})",
                'submitted_at' => $doc['submitted_at'],
                'stage'        => $doc['stage'],
                'signer'       => $doc['signer'],
                'status'       => $doc['status'],
                'file_size'    => trim(explode('|', (string) ($doc['version'] ?? '1.0 MB'))[1] ?? '1.0 MB'),
                'days_waiting' => $waitLabel,
                'sla_alert'    => $slaAlert,
            ];
        }

        return $pending;
    }

    /**
     * Ambil daftar dokumen antrean pemantauan Admin dengan filter, label SLA, cakupan prodi, dan paginasi.
     */
    public static function adminMonitoringDocuments(array $query, ?string $prodiScope = null): array
    {
        $scopeUser = $prodiScope !== null
            ? ['role' => 'admin_prodi', 'prodi' => trim($prodiScope)]
            : ['role' => 'super_admin'];
        $allDocs = self::allForUser($scopeUser);
        $enriched = [];
        $pendingCount = 0;

        foreach ($allDocs as $doc) {
            $roleLabel = match ($doc['owner_role'] ?? 'mahasiswa') {
                'dosen'                => 'Dosen',
                'mahasiswa_berpangkat' => 'Mahasiswa Berpangkat',
                default                => 'Mahasiswa',
            };
            $statusUpper = strtoupper((string) ($doc['status'] ?? 'MENUNGGU TTD'));
            $daysWait = self::daysElapsedFromIso((string) ($doc['submitted_iso'] ?? date('Y-m-d')));
            $isPendingQueue = in_array($statusUpper, ['MENUNGGU TTD', 'DIPROSES'], true);
            if ($isPendingQueue) {
                $pendingCount++;
                $slaAlert = ($daysWait >= 3);
                $waitLabel = $daysWait === 0
                    ? 'Baru diajukan hari ini'
                    : ($slaAlert ? "{$daysWait} hari tertahan (Melewati SLA)" : "{$daysWait} hari tertahan");
            } elseif ($statusUpper === 'PERLU REVISI') {
                $slaAlert = false;
                $waitLabel = 'Menunggu perbaikan pengaju';
            } else {
                $slaAlert = false;
                $waitLabel = 'Selesai disahkan';
            }

            $isAdminVerifiedDoc = !empty($doc['admin_verified']);
            $doc['submitter'] = $doc['owner'] . " ({$roleLabel})";
            $doc['file_size'] = trim(explode('|', (string) ($doc['version'] ?? '1.0 MB'))[1] ?? '1.0 MB');
            $doc['days_waiting'] = $waitLabel;
            $doc['sla_alert'] = $slaAlert;
            $doc['can_remind'] = $isPendingQueue && $isAdminVerifiedDoc;
            $enriched[] = $doc;
        }

        $result = self::filterAndPaginate(
            $enriched,
            $query,
            false,
            'submitted_iso',
            self::ALLOWED_ADMIN_PER_PAGE,
            5,
            true
        );
        $result['pending_count'] = $pendingCount;
        return $result;
    }

    /**
     * Ambil daftar dokumen masuk untuk halaman Persetujuan Dokumen Masuk Admin (dapat disaring per prodi).
     */
    public static function adminIncomingDocuments(array $query, ?string $prodiScope = null): array
    {
        $scopeUser = $prodiScope !== null
            ? ['role' => 'admin_prodi', 'prodi' => trim($prodiScope)]
            : ['role' => 'super_admin'];
        $allDocs = self::allForUser($scopeUser);
        $enriched = [];
        $pendingAcceptCount = 0;

        foreach ($allDocs as $doc) {
            $roleLabel = match ($doc['owner_role'] ?? 'mahasiswa') {
                'dosen'                => 'Dosen',
                'mahasiswa_berpangkat' => 'Mahasiswa Berpangkat',
                default                => 'Mahasiswa',
            };
            $isVerified = !empty($doc['admin_verified']);
            $workflowStatus = strtoupper((string) ($doc['status'] ?? 'MENUNGGU TTD'));
            $canAccept = false;
            if ($workflowStatus === 'PERLU REVISI') {
                $incomingStatus = 'PERLU REVISI';
                $slaAlert = false;
                $waitLabel = 'Menunggu perbaikan pengaju';
            } elseif ($workflowStatus === 'SELESAI') {
                $incomingStatus = 'SELESAI';
                $slaAlert = false;
                $waitLabel = !empty($doc['admin_verified_at'])
                    ? 'Selesai (diterima ' . $doc['admin_verified_at'] . ')'
                    : 'Selesai disahkan';
            } elseif (!$isVerified) {
                $incomingStatus = 'MENUNGGU BERKAS';
                $canAccept = true;
                $pendingAcceptCount++;
                $daysWait = self::daysElapsedFromIso((string) ($doc['submitted_iso'] ?? date('Y-m-d')));
                $slaAlert = ($daysWait >= 3);
                $waitLabel = $daysWait === 0
                    ? 'Baru diajukan hari ini'
                    : ($slaAlert ? "{$daysWait} hari tertahan (Melewati SLA)" : "{$daysWait} hari tertahan");
            } else {
                $incomingStatus = 'DITERIMA';
                $slaAlert = false;
                $waitLabel = !empty($doc['admin_verified_at'])
                    ? 'Diterima ' . $doc['admin_verified_at']
                    : 'Berkas telah diterima';
            }

            $doc['submitter'] = $doc['owner'] . " ({$roleLabel})";
            $doc['submitter_role_label'] = $roleLabel;
            $doc['file_size'] = trim(explode('|', (string) ($doc['version'] ?? '1.0 MB'))[1] ?? '1.0 MB');
            $doc['incoming_status'] = $incomingStatus;
            $doc['can_accept'] = $canAccept;
            $doc['days_waiting'] = $waitLabel;
            $doc['sla_alert'] = $slaAlert;
            $enriched[] = $doc;
        }

        $statusFilterRaw = strtoupper(self::scalarString($query['status'] ?? ''));
        $customQuery = $query;
        if (in_array($statusFilterRaw, ['MENUNGGU BERKAS', 'DITERIMA'], true)) {
            $enriched = array_values(array_filter(
                $enriched,
                static fn(array $d): bool => ($d['incoming_status'] ?? 'MENUNGGU BERKAS') === $statusFilterRaw
            ));
            unset($customQuery['status']);
        }

        $result = self::filterAndPaginate(
            $enriched,
            $customQuery,
            false,
            'submitted_iso',
            self::ALLOWED_ADMIN_PER_PAGE,
            5,
            false
        );

        if (in_array($statusFilterRaw, ['MENUNGGU BERKAS', 'DITERIMA'], true)) {
            $result['filters']['status'] = $statusFilterRaw;
            $result['has_filters'] = true;
        }
        $result['pending_accept_count'] = $pendingAcceptCount;
        $result['categories'] = self::categoriesFor($allDocs);
        return $result;
    }

    /**
     * Catat pengiriman notifikasi pengingat SLA oleh Admin Jurusan ke audit_logs secara imutabel.
     */
    public static function recordAdminReminderAudit(array $adminUser, string $docCode, string $signerName): void
    {
        $db = Database::getConnection();
        if (!$db) {
            return;
        }

        $cleanDocCode = trim($docCode) !== '' ? trim($docCode) : 'Dokumen';
        $cleanSigner = trim($signerName) !== '' ? trim($signerName) : 'Dosen Penanggung Jawab';
        $adminId = self::resolveUserId($db, $adminUser);
        $actorName = (string) ($adminUser['name'] ?? 'Admin Jurusan TIK');
        $actorRoleLabel = self::humanRoleLabel((string) ($adminUser['role'] ?? 'super_admin'));

        try {
            $db->beginTransaction();

            $docDbId = null;
            if ($cleanDocCode !== 'Dokumen') {
                $stmt = $db->prepare("SELECT id FROM documents WHERE doc_code = :code LIMIT 1");
                $stmt->execute([':code' => $cleanDocCode]);
                $foundId = $stmt->fetchColumn();
                if ($foundId !== false) {
                    $docDbId = (int) $foundId;
                }
            }

            self::appendAuditLog(
                $db,
                $adminId > 0 ? $adminId : null,
                $actorName,
                $actorRoleLabel,
                $docDbId,
                "Mengirim Pengingat SLA ke {$cleanSigner} ({$cleanDocCode})",
                hash('sha256', $cleanDocCode . '|' . $cleanSigner . '|' . microtime(true)),
                'VALID'
            );

            $db->commit();
        } catch (Throwable) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
        }
    }

    /**
     * Verifikasi penerimaan administratif berkas masuk oleh Admin tanpa menyentuh isi PDF/.enc.
     * Admin Prodi dibatasi hanya pada dokumen milik pengguna di prodi yang sama.
     *
     * @return array{ok: bool, already_verified: bool, doc_code: string, title: string}
     */
    public static function acceptIncomingByAdmin(array $adminUser, string $docCode): array
    {
        $adminRole = (string) ($adminUser['role'] ?? '');
        if (!self::isAdminRole($adminRole)) {
            throw new RuntimeException('Hanya Admin yang memiliki wewenang menerima dokumen masuk.');
        }

        $cleanDocCode = trim($docCode);
        if ($cleanDocCode === '') {
            throw new RuntimeException('Identitas dokumen tidak valid.');
        }

        $db = Database::getConnection();
        if (!$db) {
            throw new RuntimeException('Koneksi basis data PostgreSQL tidak tersedia.');
        }

        $adminId = self::resolveUserId($db, $adminUser);
        if ($adminId <= 0) {
            throw new RuntimeException('Akun Admin tidak ditemukan di basis data.');
        }

        if (!self::hasAdminVerifiedColumns($db)) {
            throw new RuntimeException('Kolom verifikasi admin pada tabel dokumen belum dimigrasikan.');
        }

        $prodiScope = self::resolveAdminProdiScope($adminUser);
        $hasProfileCols = self::hasUserProfileColumns($db);
        $ownerProdiSelect = $hasProfileCols ? ", COALESCE(u.prodi, '') AS owner_prodi" : ", '' AS owner_prodi";

        $db->beginTransaction();
        try {
            $stmt = $db->prepare("
                SELECT d.id, d.doc_code, d.title, d.status, d.admin_verified_at, u.name AS owner_name{$ownerProdiSelect}
                FROM documents d
                JOIN users u ON u.id = d.owner_user_id
                WHERE d.doc_code = :code
                LIMIT 1
                FOR UPDATE OF d
            ");
            $stmt->execute([':code' => $cleanDocCode]);
            $docRow = $stmt->fetch();

            if (!$docRow) {
                throw new RuntimeException('Dokumen tidak ditemukan.');
            }

            if ($prodiScope !== null) {
                $ownerProdi = trim((string) ($docRow['owner_prodi'] ?? ''));
                if (!$hasProfileCols || $prodiScope === '' || strcasecmp($ownerProdi, $prodiScope) !== 0) {
                    throw new RuntimeException('Akses ditolak: Admin Prodi hanya dapat menerima berkas dari program studi yang sama.');
                }
            }

            $currentDocStatus = strtoupper(trim((string) ($docRow['status'] ?? '')));
            if ($currentDocStatus === 'PERLU REVISI') {
                throw new RuntimeException('Dokumen sedang berstatus Perlu Revisi dan menunggu perbaikan dari pengaju.');
            }
            if ($currentDocStatus === 'SELESAI') {
                throw new RuntimeException('Dokumen sudah selesai disahkan.');
            }

            if (!empty($docRow['admin_verified_at'])) {
                $db->commit();
                return [
                    'ok'               => true,
                    'already_verified' => true,
                    'doc_code'         => (string) $docRow['doc_code'],
                    'title'            => (string) $docRow['title'],
                ];
            }

            $upd = $db->prepare("
                UPDATE documents
                SET admin_verified_at = CURRENT_TIMESTAMP,
                    admin_verified_by = :admin_uid,
                    updated_at = CURRENT_TIMESTAMP
                WHERE id = :doc_id
            ");
            $upd->execute([
                ':admin_uid' => $adminId,
                ':doc_id'    => (int) $docRow['id'],
            ]);

            // Kirim notifikasi permintaan tanda tangan ke penandatangan tahap aktif setelah berkas diterima Admin
            $ownerName = trim((string) ($docRow['owner_name'] ?? 'Pengaju'));
            $activeStepsStmt = $db->prepare("
                SELECT DISTINCT assigned_user_id
                FROM signing_steps
                WHERE document_id = :doc_id
                  AND status = 'active'
                  AND assigned_user_id IS NOT NULL
            ");
            $activeStepsStmt->execute([':doc_id' => (int) $docRow['id']]);
            $notifInsert = $db->prepare("
                INSERT INTO notifications (user_id, document_id, rev_code, type, title, message, target_url)
                VALUES (:uid, :doc_id, NULL, 'signing', :title, :msg, :url)
            ");
            foreach ($activeStepsStmt->fetchAll(PDO::FETCH_COLUMN) as $assignedUid) {
                $signerUid = (int) $assignedUid;
                if ($signerUid <= 0) {
                    continue;
                }
                $notifInsert->execute([
                    ':uid'    => $signerUid,
                    ':doc_id' => (int) $docRow['id'],
                    ':title'  => 'Permintaan Tanda Tangan Baru',
                    ':msg'    => "{$ownerName} mengajukan dokumen '{$docRow['title']}' ({$docRow['doc_code']}) untuk ditandatangani.",
                    ':url'    => '/pengesahan?id=' . $docRow['doc_code'],
                ]);
            }

            self::appendAuditLog(
                $db,
                $adminId,
                (string) ($adminUser['name'] ?? 'Admin Jurusan TIK'),
                self::humanRoleLabel($adminRole),
                (int) $docRow['id'],
                "Penerimaan Berkas Masuk ({$docRow['doc_code']}: {$docRow['title']})",
                hash('sha256', $docRow['doc_code'] . '|admin_accept|' . $adminId . '|' . microtime(true)),
                'VALID'
            );

            $db->commit();

            return [
                'ok'               => true,
                'already_verified' => false,
                'doc_code'         => (string) $docRow['doc_code'],
                'title'            => (string) $docRow['title'],
            ];
        } catch (Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Ambil metrik & log audit nyata dari PostgreSQL untuk Dashboard Admin (opsional disaring per prodi).
     */
    public static function auditDashboardData(string $searchQuery = '', ?string $prodiScope = null): array
    {
        $cleanSearch = trim($searchQuery);
        $defaultStages = [
            [
                'stage'      => 'Koordinator Prodi',
                'duration'   => '0,0 Hari',
                'percentage' => 0,
                'color'      => '#92400E',
                'text_color' => '#0F172A',
            ],
            [
                'stage'      => 'Pengesahan Kajur',
                'duration'   => '0,0 Hari',
                'percentage' => 0,
                'color'      => '#5E4AE3',
                'text_color' => '#0F172A',
            ],
            [
                'stage'      => 'Dosen Pembimbing',
                'duration'   => '0,0 Hari',
                'percentage' => 0,
                'color'      => '#14A35C',
                'text_color' => '#0F172A',
            ],
        ];

        $db = Database::getConnection();
        if (!$db) {
            return [
                'summary' => [
                    'total_documents'  => '0',
                    'average_duration' => '0,0 Hari',
                    'stuck_documents'  => '0 Berkas',
                ],
                'stage_durations'  => $defaultStages,
                'signer_durations' => [],
                'audit_logs'       => [],
                'search_query'     => $cleanSearch,
            ];
        }

        $scopedProdi = $prodiScope !== null ? trim($prodiScope) : null;
        if ($scopedProdi !== null && (!self::hasUserProfileColumns($db) || $scopedProdi === '')) {
            return [
                'summary' => [
                    'total_documents'  => '0',
                    'average_duration' => '0,0 Hari',
                    'stuck_documents'  => '0 Berkas',
                ],
                'stage_durations'  => $defaultStages,
                'signer_durations' => [],
                'audit_logs'       => [],
                'search_query'     => $cleanSearch,
            ];
        }

        if ($scopedProdi !== null) {
            $totStmt = $db->prepare("
                SELECT COUNT(*)
                FROM documents d
                JOIN users u ON u.id = d.owner_user_id
                WHERE LOWER(TRIM(COALESCE(u.prodi, ''))) = LOWER(TRIM(:prodi))
            ");
            $totStmt->execute([':prodi' => $scopedProdi]);
            $totalDocs = (int) $totStmt->fetchColumn();

            $stuckStmt = $db->prepare("
                SELECT COUNT(*)
                FROM documents d
                JOIN users u ON u.id = d.owner_user_id
                WHERE d.status IN ('MENUNGGU TTD', 'DIPROSES')
                  AND d.submitted_at <= CURRENT_TIMESTAMP - INTERVAL '3 days'
                  AND LOWER(TRIM(COALESCE(u.prodi, ''))) = LOWER(TRIM(:prodi))
            ");
            $stuckStmt->execute([':prodi' => $scopedProdi]);
            $stuckDocs = (int) $stuckStmt->fetchColumn();

            $avgStmt = $db->prepare("
                SELECT COALESCE(AVG(EXTRACT(EPOCH FROM (COALESCE(d.completed_at, CURRENT_TIMESTAMP) - d.submitted_at)) / 86400.0), 0)
                FROM documents d
                JOIN users u ON u.id = d.owner_user_id
                WHERE LOWER(TRIM(COALESCE(u.prodi, ''))) = LOWER(TRIM(:prodi))
            ");
            $avgStmt->execute([':prodi' => $scopedProdi]);
            $avgDays = (float) $avgStmt->fetchColumn();
        } else {
            $totalDocs = (int) $db->query("SELECT COUNT(*) FROM documents")->fetchColumn();
            $stuckDocs = (int) $db->query("
                SELECT COUNT(*) FROM documents
                WHERE status IN ('MENUNGGU TTD', 'DIPROSES')
                  AND submitted_at <= CURRENT_TIMESTAMP - INTERVAL '3 days'
            ")->fetchColumn();

            $avgDaysStmt = $db->query("
                SELECT COALESCE(AVG(EXTRACT(EPOCH FROM (COALESCE(completed_at, CURRENT_TIMESTAMP) - submitted_at)) / 86400.0), 0)
                FROM documents
            ");
            $avgDays = (float) $avgDaysStmt->fetchColumn();
        }
        $avgLabel = number_format($avgDays, 1, ',', '.') . ' Hari';

        $stageDurations = [];
        $palette = [
            ['#92400E', '#0F172A'],
            ['#5E4AE3', '#0F172A'],
            ['#14A35C', '#0F172A'],
            ['#6C5AFB', '#0F172A'],
            ['#C21313', '#0F172A'],
        ];
        $stageWaitRows = \App\Services\SigningDurationEstimator::stageWaitAverages($scopedProdi);
        if (empty($stageWaitRows)) {
            $stageDurations = $defaultStages;
        } else {
            $maxHours = 0.0;
            foreach ($stageWaitRows as $sr) {
                $hVal = max(0.0, (float) ($sr['avg_hours'] ?? 0.0));
                if ($hVal > $maxHours) {
                    $maxHours = $hVal;
                }
            }
            foreach ($stageWaitRows as $idx => $sr) {
                $hours = max(0.0, (float) ($sr['avg_hours'] ?? 0.0));
                $pct = ($hours > 0.0 && $maxHours > 0.0)
                    ? min(100, max(10, (int) round(($hours / $maxHours) * 100)))
                    : 0;
                [$barColor, $textColor] = $palette[$idx % count($palette)];
                $stageDurations[] = [
                    'stage'      => (string) ($sr['stage'] ?? ''),
                    'duration'   => (string) ($sr['duration_label'] ?? \App\Services\SigningDurationEstimator::formatDuration($hours, false)),
                    'percentage' => $pct,
                    'color'      => $barColor,
                    'text_color' => $textColor,
                ];
            }
        }
        $signerDurations = \App\Services\SigningDurationEstimator::signerAverages($scopedProdi, null);

        if ($scopedProdi !== null) {
            $logSql = "
                SELECT al.log_code, al.actor_name, al.actor_role, al.activity, al.prev_hash, al.chain_hash, al.status,
                       TO_CHAR(al.created_at AT TIME ZONE 'Asia/Jakarta', 'DD-MM-YYYY | HH24:MI') AS formatted_ts
                FROM audit_logs al
                LEFT JOIN documents d ON d.id = al.document_id
                LEFT JOIN users du ON du.id = d.owner_user_id
                LEFT JOIN users au ON au.id = al.actor_user_id
                WHERE (
                    (al.document_id IS NOT NULL AND LOWER(TRIM(COALESCE(du.prodi, ''))) = LOWER(TRIM(:prodi_doc)))
                    OR (al.document_id IS NULL AND LOWER(TRIM(COALESCE(au.prodi, ''))) = LOWER(TRIM(:prodi_actor)))
                )
            ";
            $logParams = [
                ':prodi_doc'   => $scopedProdi,
                ':prodi_actor' => $scopedProdi,
            ];
            if ($cleanSearch !== '') {
                $escaped = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $cleanSearch);
                $logSql .= " AND CONCAT_WS(' ', al.log_code, al.actor_name, al.actor_role, al.activity, COALESCE(al.prev_hash, ''), COALESCE(al.chain_hash, ''), al.status) ILIKE :q ESCAPE '!'";
                $logParams[':q'] = '%' . $escaped . '%';
            }
            $logSql .= " ORDER BY al.id DESC";
            $logStmt = $db->prepare($logSql);
            $logStmt->execute($logParams);
            $logRows = $logStmt->fetchAll();
        } elseif ($cleanSearch !== '') {
            $escaped = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $cleanSearch);
            $logStmt = $db->prepare("
                SELECT log_code, actor_name, actor_role, activity, prev_hash, chain_hash, status,
                       TO_CHAR(created_at AT TIME ZONE 'Asia/Jakarta', 'DD-MM-YYYY | HH24:MI') AS formatted_ts
                FROM audit_logs
                WHERE CONCAT_WS(' ', log_code, actor_name, actor_role, activity, COALESCE(prev_hash, ''), COALESCE(chain_hash, ''), status) ILIKE :q ESCAPE '!'
                ORDER BY id DESC
            ");
            $logStmt->execute([':q' => '%' . $escaped . '%']);
            $logRows = $logStmt->fetchAll();
        } else {
            $logRows = $db->query("
                SELECT log_code, actor_name, actor_role, activity, prev_hash, chain_hash, status,
                       TO_CHAR(created_at AT TIME ZONE 'Asia/Jakarta', 'DD-MM-YYYY | HH24:MI') AS formatted_ts
                FROM audit_logs
                ORDER BY id DESC
            ")->fetchAll();
        }

        $auditLogs = [];
        foreach ($logRows as $lr) {
            $prevShort = !empty($lr['prev_hash']) ? substr((string) $lr['prev_hash'], 0, 6) . '...' : 'genesis';
            $chainShort = !empty($lr['chain_hash']) ? substr((string) $lr['chain_hash'], 0, 12) : '-';
            $statusUpper = strtoupper((string) ($lr['status'] ?? 'VALID'));
            $statusType = match ($statusUpper) {
                'PERLU REVISI', 'WARNING' => 'warning',
                'DIPROSES'                => 'processing',
                'DITOLAK', 'TIDAK SAH'    => 'danger',
                default                   => 'success',
            };
            $auditLogs[] = [
                'log_id'      => (string) $lr['log_code'],
                'timestamp'   => (string) ($lr['formatted_ts'] ?? date('d-m-Y | H:i')),
                'user_name'   => (string) $lr['actor_name'],
                'user_role'   => (string) $lr['actor_role'],
                'activity'    => (string) $lr['activity'],
                'chain_hash'  => $prevShort . ' → ' . $chainShort,
                'status'      => $statusUpper,
                'status_type' => $statusType,
            ];
        }

        return [
            'summary' => [
                'total_documents'  => number_format($totalDocs, 0, ',', '.'),
                'average_duration' => $avgLabel,
                'stuck_documents'  => $stuckDocs . ' Berkas',
            ],
            'stage_durations'  => $stageDurations,
            'signer_durations' => $signerDurations,
            'audit_logs'       => $auditLogs,
            'search_query'     => $cleanSearch,
        ];
    }

    /**
     * Ambil daftar lengkap log audit dengan filter pencarian, status, peran, dan rentang tanggal.
     *
     * @return array{items: array<int, array<string, mixed>>, role_options: array<int, string>}
     */
    public static function listAuditLogs(array $filters = [], ?string $prodiScope = null): array
    {
        $db = Database::getConnection();
        if (!$db) {
            return [
                'items'        => [],
                'role_options' => [],
            ];
        }

        $scopedProdi = $prodiScope !== null ? trim($prodiScope) : null;
        if ($scopedProdi !== null && (!self::hasUserProfileColumns($db) || $scopedProdi === '')) {
            return [
                'items'        => [],
                'role_options' => [],
            ];
        }

        $whereParts = [];
        $params = [];

        if ($scopedProdi !== null) {
            $whereParts[] = "(
                (al.document_id IS NOT NULL AND LOWER(TRIM(COALESCE(du.prodi, ''))) = LOWER(TRIM(:prodi_doc)))
                OR (al.document_id IS NULL AND LOWER(TRIM(COALESCE(au.prodi, ''))) = LOWER(TRIM(:prodi_actor)))
            )";
            $params[':prodi_doc'] = $scopedProdi;
            $params[':prodi_actor'] = $scopedProdi;
        }

        // Ambil daftar peran unik dalam cakupan admin untuk opsi filter
        $roleOptions = [];
        try {
            $roleSql = "
                SELECT DISTINCT TRIM(al.actor_role) AS actor_role
                FROM audit_logs al
                LEFT JOIN documents d ON d.id = al.document_id
                LEFT JOIN users du ON du.id = d.owner_user_id
                LEFT JOIN users au ON au.id = al.actor_user_id
                WHERE TRIM(COALESCE(al.actor_role, '')) <> ''
            ";
            if ($scopedProdi !== null) {
                $roleSql .= " AND (
                    (al.document_id IS NOT NULL AND LOWER(TRIM(COALESCE(du.prodi, ''))) = LOWER(TRIM(:prodi_doc)))
                    OR (al.document_id IS NULL AND LOWER(TRIM(COALESCE(au.prodi, ''))) = LOWER(TRIM(:prodi_actor)))
                )";
            }
            $roleSql .= ' ORDER BY actor_role ASC';
            $roleStmt = $db->prepare($roleSql);
            $roleStmt->execute($params);
            foreach ($roleStmt->fetchAll(PDO::FETCH_COLUMN) as $roleItem) {
                $cleanRoleItem = trim((string) $roleItem);
                if ($cleanRoleItem !== '') {
                    $roleOptions[] = $cleanRoleItem;
                }
            }
        } catch (Throwable) {
            $roleOptions = [];
        }

        $cleanSearch = is_string($filters['q'] ?? null) ? trim((string) $filters['q']) : '';
        if ($cleanSearch !== '') {
            $escaped = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $cleanSearch);
            $whereParts[] = "CONCAT_WS(' ', al.log_code, al.actor_name, al.actor_role, al.activity, COALESCE(al.prev_hash, ''), COALESCE(al.chain_hash, ''), al.status) ILIKE :q ESCAPE '!'";
            $params[':q'] = '%' . $escaped . '%';
        }

        $cleanStatus = is_string($filters['status'] ?? null) ? strtoupper(trim((string) $filters['status'])) : '';
        if ($cleanStatus !== '') {
            $whereParts[] = "UPPER(TRIM(COALESCE(al.status, ''))) = :status";
            $params[':status'] = $cleanStatus;
        }

        $cleanRole = is_string($filters['role'] ?? null) ? trim((string) $filters['role']) : '';
        if ($cleanRole !== '') {
            $whereParts[] = "LOWER(TRIM(COALESCE(al.actor_role, ''))) = LOWER(TRIM(:role))";
            $params[':role'] = $cleanRole;
        }

        $dateFrom = is_string($filters['date_from'] ?? null) ? trim((string) $filters['date_from']) : '';
        $dateFrom = preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateFrom) === 1 ? $dateFrom : '';
        $dateTo = is_string($filters['date_to'] ?? null) ? trim((string) $filters['date_to']) : '';
        $dateTo = preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateTo) === 1 ? $dateTo : '';
        if ($dateFrom !== '' && $dateTo !== '' && $dateFrom > $dateTo) {
            [$dateFrom, $dateTo] = [$dateTo, $dateFrom];
        }
        if ($dateFrom !== '') {
            $whereParts[] = "(al.created_at AT TIME ZONE 'Asia/Jakarta')::date >= :date_from";
            $params[':date_from'] = $dateFrom;
        }
        if ($dateTo !== '') {
            $whereParts[] = "(al.created_at AT TIME ZONE 'Asia/Jakarta')::date <= :date_to";
            $params[':date_to'] = $dateTo;
        }

        $sql = "
            SELECT al.log_code, al.actor_name, al.actor_role, al.activity, al.prev_hash, al.chain_hash, al.status,
                   TO_CHAR(al.created_at AT TIME ZONE 'Asia/Jakarta', 'DD-MM-YYYY | HH24:MI') AS formatted_ts
            FROM audit_logs al
            LEFT JOIN documents d ON d.id = al.document_id
            LEFT JOIN users du ON du.id = d.owner_user_id
            LEFT JOIN users au ON au.id = al.actor_user_id
        ";
        if (!empty($whereParts)) {
            $sql .= ' WHERE ' . implode(' AND ', $whereParts);
        }
        $sql .= ' ORDER BY al.id DESC';

        try {
            $stmt = $db->prepare($sql);
            $stmt->execute($params);
            $logRows = $stmt->fetchAll();
        } catch (Throwable) {
            return [
                'items'        => [],
                'role_options' => $roleOptions,
            ];
        }

        $auditLogs = [];
        foreach ($logRows as $lr) {
            $prevShort = !empty($lr['prev_hash']) ? substr((string) $lr['prev_hash'], 0, 6) . '...' : 'genesis';
            $chainShort = !empty($lr['chain_hash']) ? substr((string) $lr['chain_hash'], 0, 12) : '-';
            $statusUpper = strtoupper((string) ($lr['status'] ?? 'VALID'));
            $statusType = match ($statusUpper) {
                'PERLU REVISI', 'WARNING' => 'warning',
                'DIPROSES'                => 'processing',
                'DITOLAK', 'TIDAK SAH'    => 'danger',
                default                   => 'success',
            };
            $auditLogs[] = [
                'log_id'      => (string) $lr['log_code'],
                'timestamp'   => (string) ($lr['formatted_ts'] ?? date('d-m-Y | H:i')),
                'user_name'   => (string) $lr['actor_name'],
                'user_role'   => (string) $lr['actor_role'],
                'activity'    => (string) $lr['activity'],
                'chain_hash'  => $prevShort . ' → ' . $chainShort,
                'status'      => $statusUpper,
                'status_type' => $statusType,
            ];
        }

        return [
            'items'        => $auditLogs,
            'role_options' => $roleOptions,
        ];
    }

    /**
     * Cari satu dokumen yang berhak ditandatangani atau ditolak oleh penandatangan saat ini.
     */
    public static function findForSigning(string $docId, array $user): ?array
    {
        $cleanId = trim($docId);
        if ($cleanId === '') {
            return null;
        }

        foreach (self::signingQueueForUser($user) as $doc) {
            if (strcasecmp($doc['id'], $cleanId) === 0) {
                return $doc;
            }
        }

        return null;
    }

    /**
     * Cari satu dokumen berdasarkan ID dengan pemeriksaan otorisasi akses.
     */
    public static function findForUser(string $docId, array $user): ?array
    {
        $cleanId = trim($docId);
        if ($cleanId === '') {
            return null;
        }

        foreach (self::allForUser($user) as $doc) {
            if (strcasecmp($doc['id'], $cleanId) === 0) {
                return $doc;
            }
        }

        return null;
    }

    /**
     * Ambil daftar catatan revisi milik pengguna saat ini dari PostgreSQL.
     */
    public static function revisionsForUser(array $user, string $requestedIdentifier = ''): array
    {
        $role = (string) ($user['role'] ?? 'mahasiswa');
        if (!in_array($role, ['mahasiswa', 'mahasiswa_berpangkat', 'dosen'], true)) {
            return [];
        }

        $db = Database::getConnection();
        if (!$db) {
            return [];
        }

        $email = strtolower(trim((string) ($user['email'] ?? '')));
        $userId = self::resolveUserId($db, $user);
        if ($userId <= 0) {
            return [];
        }

        $stmt = $db->prepare("
            SELECT rn.*,
                   d.doc_code,
                   d.title AS doc_title,
                   rev_u.name AS reviewer_name,
                   TO_CHAR(rn.created_at AT TIME ZONE 'Asia/Jakarta', 'DD-MM-YYYY') AS date_display,
                   TO_CHAR(rn.created_at AT TIME ZONE 'Asia/Jakarta', 'YYYY-MM-DD') AS date_iso,
                   TO_CHAR(rn.resolved_at AT TIME ZONE 'Asia/Jakarta', 'DD-MM-YYYY') AS resolved_display,
                   pv.file_name AS prev_file_name,
                   sv.file_name AS sub_file_name,
                   sv.stored_upload_file AS sub_stored_file,
                   sv.size_label AS sub_size_label
            FROM revision_notes rn
            JOIN documents d ON d.id = rn.document_id
            JOIN users rev_u ON rev_u.id = rn.reviewer_user_id
            LEFT JOIN document_versions pv ON pv.document_id = d.id AND pv.version_no = GREATEST(1, rn.target_version_no - 1)
            LEFT JOIN document_versions sv ON sv.id = rn.submitted_version_id
            WHERE d.owner_user_id = :owner_uid
            ORDER BY rn.created_at DESC, rn.id DESC
        ");
        $stmt->execute([':owner_uid' => $userId]);
        $rows = $stmt->fetchAll();

        $revisions = [];
        foreach ($rows as $row) {
            $status = (string) ($row['status'] ?? 'perlu_revisi');
            $isSelesai = ($status === 'selesai');
            $targetVersionNo = max(2, (int) ($row['target_version_no'] ?? 2));
            $prevVersionNo = $targetVersionNo - 1;
            $prevFile = (string) ($row['prev_file_name'] ?? ($row['doc_code'] . '_v' . $prevVersionNo . '.pdf'));
            $dateDisplay = (string) ($row['date_display'] ?? date('d-m-Y'));
            $resolvedDisplay = (string) ($row['resolved_display'] ?? $dateDisplay);
            $subFileName = (string) ($row['sub_file_name'] ?? '');
            $subSize = (string) ($row['sub_size_label'] ?? '1.2 MB');

            $revisions[] = [
                'db_id'          => (int) $row['id'],
                'document_db_id' => (int) $row['document_id'],
                'id'             => (string) $row['rev_code'],
                'doc_id'         => (string) $row['doc_code'],
                'owner_email'    => $email,
                'badge'          => $isSelesai ? 'SUDAH REVISI' : 'REVISI',
                'badge_type'     => $isSelesai ? 'processing' : 'warning',
                'status'         => $status,
                'target_version' => 'v' . $targetVersionNo,
                'target_ver_no'  => $targetVersionNo,
                'title'          => (string) $row['doc_title'],
                'summary'        => (string) $row['summary'],
                'reviewer'       => (string) $row['reviewer_name'],
                'date'           => $dateDisplay,
                'date_iso'       => (string) ($row['date_iso'] ?? date('Y-m-d')),
                'reviewer_text'  => (string) $row['reviewer_name'] . ' | ' . $dateDisplay,
                'prev_version'   => [
                    'label' => 'VERSI SEBELUMNYA (V' . $prevVersionNo . ')',
                    'title' => $prevFile,
                    'desc'  => (string) $row['title'],
                ],
                'next_version'   => $isSelesai
                    ? [
                        'label' => 'VERSI PERBAIKAN (V' . $targetVersionNo . ')',
                        'title' => $subFileName !== '' ? $subFileName : ($row['doc_code'] . '_v' . $targetVersionNo . '.pdf'),
                        'desc'  => "Berkas perbaikan ({$subSize}) telah diajukan ulang pada {$resolvedDisplay}",
                    ]
                    : [
                        'label' => 'CATATAN PERBAIKAN (V' . $targetVersionNo . ')',
                        'title' => (string) $row['title'],
                        'desc'  => (string) $row['summary'],
                    ],
                'student_note'   => (string) ($row['student_note'] ?? ''),
                'uploaded_file'  => $subFileName,
                'stored_file'    => (string) ($row['sub_stored_file'] ?? ''),
            ];
        }

        return $revisions;
    }

    /**
     * Cari satu item catatan revisi berdasarkan ID revisi (REV-xxxx) atau ID dokumen (DOC-2026-xxxxx) milik pengguna.
     */
    public static function findRevisionForUser(string $identifier, array $user): ?array
    {
        $clean = trim($identifier);
        if ($clean === '') {
            return null;
        }

        foreach (self::revisionsForUser($user, $clean) as $rev) {
            if (strcasecmp($rev['id'], $clean) === 0 || strcasecmp($rev['doc_id'], $clean) === 0) {
                return $rev;
            }
        }

        return null;
    }

    /**
     * Simpan pengajuan baru ke PostgreSQL (documents, document_versions, signing_steps, audit_logs).
     */
    public static function recordSubmission(array $user, array $payload): array
    {
        $db = Database::getConnection();
        if (!$db) {
            throw new RuntimeException('Koneksi basis data PostgreSQL tidak tersedia.');
        }

        $ownerId = self::resolveUserId($db, $user);
        if ($ownerId <= 0) {
            throw new RuntimeException('Akun pengaju tidak terdaftar di basis data.');
        }

        $email = strtolower(trim((string) ($user['email'] ?? '')));
        $name = (string) ($user['name'] ?? 'Pengguna');
        $role = (string) ($user['role'] ?? 'mahasiswa');

        $signers = $payload['signers'] ?? [];
        if (!is_array($signers) || empty($signers)) {
            $signers = self::defaultDosenSignerIds(1, [(string) $ownerId]);
        }

        $resolvedSigners = self::resolveSignerUsers($db, $signers, $ownerId, $email);
        if (empty($resolvedSigners)) {
            throw new RuntimeException('Penandatangan tujuan tidak ditemukan di basis data atau menunjuk diri sendiri.');
        }

        $title = (string) ($payload['title'] ?? 'Dokumen Pengajuan');
        $sizeLabel = (string) ($payload['size'] ?? '100 KB');
        $category = (string) ($payload['category'] ?? 'Administrasi Akademik');
        $rawFlowMode = strtolower(trim((string) ($payload['flow_mode'] ?? 'berjenjang')));
        $flowMode = ($rawFlowMode === 'paralel') ? 'paralel' : 'berjenjang';
        $autoVerifyAdmin = !empty($payload['auto_verify_admin']);
        $safeBaseName = trim((string) preg_replace('/[^A-Za-z0-9_\-]+/', '_', $title), '_');
        if ($safeBaseName === '') {
            $safeBaseName = 'dokumen';
        }
        $fileName = (string) ($payload['file_name'] ?? ($safeBaseName . '_v1.pdf'));
        $storedFile = isset($payload['stored_file']) && is_string($payload['stored_file'])
            ? basename($payload['stored_file'])
            : '';

        $db->beginTransaction();
        try {
            $explicitId = isset($payload['id']) && is_string($payload['id']) ? trim($payload['id']) : '';
            $stepsPayload = [];
            foreach ($resolvedSigners as $sUser) {
                $stepsPayload[] = [
                    'stage_name'        => $sUser['stage_name'],
                    'required_role'     => $sUser['required_role'],
                    'required_position' => $sUser['stage_name'],
                    'assigned_user_id'  => (int) $sUser['user_id'],
                ];
            }

            $roleDisplay = self::humanRoleLabel($role);
            $stmt = $db->prepare("
                CALL sp_submit_document(
                    :owner_user_id,
                    :title,
                    :category,
                    :department,
                    :flow_mode,
                    :sla_label,
                    :file_name,
                    :stored_upload_file,
                    :size_label,
                    CAST(:steps_json AS jsonb),
                    :actor_name,
                    :actor_role,
                    :explicit_doc_code,
                    NULL,
                    NULL,
                    NULL
                )
            ");
            $stmt->execute([
                ':owner_user_id'      => $ownerId,
                ':title'              => $title,
                ':category'           => $category,
                ':department'         => 'Jurusan Teknik Informatika & Komputer PNJ',
                ':flow_mode'          => $flowMode,
                ':sla_label'          => '3 Hari',
                ':file_name'          => $fileName,
                ':stored_upload_file' => $storedFile,
                ':size_label'         => $sizeLabel,
                ':steps_json'         => json_encode($stepsPayload, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                ':actor_name'         => $name,
                ':actor_role'         => $roleDisplay,
                ':explicit_doc_code'  => $explicitId,
            ]);
            $outRow = $stmt->fetch();
            $docCode = (string) ($outRow['out_doc_code'] ?? $explicitId);
            $newDocId = (int) ($outRow['out_document_id'] ?? 0);

            // Dokumen dari Template Resmi otomatis lolos verifikasi Admin dan langsung masuk antrean penandatangan
            if ($autoVerifyAdmin && $newDocId > 0 && self::hasAdminVerifiedColumns($db)) {
                $db->prepare("
                    UPDATE documents
                    SET admin_verified_at = CURRENT_TIMESTAMP,
                        updated_at = CURRENT_TIMESTAMP
                    WHERE id = :doc_id
                ")->execute([':doc_id' => $newDocId]);

                $activeStepsStmt = $db->prepare("
                    SELECT DISTINCT assigned_user_id
                    FROM signing_steps
                    WHERE document_id = :doc_id
                      AND status = 'active'
                      AND assigned_user_id IS NOT NULL
                ");
                $activeStepsStmt->execute([':doc_id' => $newDocId]);
                $notifIns = $db->prepare("
                    INSERT INTO notifications (user_id, document_id, rev_code, type, title, message, target_url)
                    VALUES (:uid, :doc_id, NULL, 'signing', :title, :msg, :url)
                ");
                foreach ($activeStepsStmt->fetchAll(PDO::FETCH_COLUMN) as $assignedUid) {
                    $signerUid = (int) $assignedUid;
                    if ($signerUid <= 0) {
                        continue;
                    }
                    $notifIns->execute([
                        ':uid'    => $signerUid,
                        ':doc_id' => $newDocId,
                        ':title'  => 'Permintaan Tanda Tangan Baru',
                        ':msg'    => "{$name} mengajukan dokumen template '{$title}' ({$docCode}) untuk ditandatangani.",
                        ':url'    => '/pengesahan?id=' . $docCode,
                    ]);
                }
            }

            $db->commit();
        } catch (Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }

        return self::findForUser($docCode, $user) ?? ['id' => $docCode, 'title' => $title];
    }

    /**
     * Simpan pengajuan ulang berkas revisi ke PostgreSQL (document_versions, revision_notes, signing_steps, documents).
     */
    public static function recordRevisionSubmission(array $user, array $revisionItem, array $payload): array
    {
        $db = Database::getConnection();
        if (!$db) {
            throw new RuntimeException('Koneksi basis data PostgreSQL tidak tersedia.');
        }

        $ownerId = self::resolveUserId($db, $user);
        $revId = (string) $revisionItem['id'];
        $docCode = (string) $revisionItem['doc_id'];
        $docDbId = (int) ($revisionItem['document_db_id'] ?? 0);
        $targetVersionNo = max(2, (int) ($revisionItem['target_ver_no'] ?? 2));
        $fileName = (string) ($payload['file_name'] ?? ($docCode . '_v' . $targetVersionNo . '.pdf'));
        $storedFile = isset($payload['stored_file']) && is_string($payload['stored_file'])
            ? basename($payload['stored_file'])
            : '';
        $sizeLabel = (string) ($payload['size'] ?? '1.2 MB');
        $studentNote = (string) ($payload['student_note'] ?? '');

        $db->beginTransaction();
        try {
            $stmt = $db->prepare("
                CALL sp_submit_revision_version(
                    :rev_code,
                    :owner_user_id,
                    :owner_name,
                    :owner_role,
                    :target_version_no,
                    :file_name,
                    :stored_upload_file,
                    :size_label,
                    :student_note,
                    NULL,
                    NULL
                )
            ");
            $stmt->execute([
                ':rev_code'           => $revId,
                ':owner_user_id'      => $ownerId,
                ':owner_name'         => (string) ($user['name'] ?? 'Pengguna'),
                ':owner_role'         => self::humanRoleLabel((string) ($user['role'] ?? 'mahasiswa')),
                ':target_version_no'  => $targetVersionNo,
                ':file_name'          => $fileName,
                ':stored_upload_file' => $storedFile,
                ':size_label'         => $sizeLabel,
                ':student_note'       => $studentNote,
            ]);

            $db->commit();
        } catch (Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }

        return self::findRevisionForUser($revId, $user) ?? $revisionItem;
    }

    /**
     * Ambil seluruh tanda tangan yang sudah dibubuhkan pada dokumen (satu per tahap, urut tahap) beserta posisinya,
     * dalam format yang dipakai PdfSignatureStamper. Gambar berupa biner PNG hasil snapshot saat pengesahan.
     *
     * @return list<array{image: string, page: int, x: float, y: float, w: float}>
     */
    public static function signatureStampsForDocument(int $docDbId): array
    {
        $db = Database::getConnection();
        if (!$db || $docDbId <= 0) {
            return [];
        }

        $stmt = $db->prepare("
            SELECT DISTINCT ON (s.signing_step_id)
                   s.signature_image, s.place_page, s.place_x, s.place_y, s.place_w, st.step_order
            FROM signatures s
            JOIN signing_steps st ON st.id = s.signing_step_id
            WHERE s.document_id = :doc_id
              AND s.document_version_id = (
                  SELECT dv.id
                  FROM document_versions dv
                  WHERE dv.document_id = :doc_id_ver
                  ORDER BY dv.version_no DESC
                  LIMIT 1
              )
              AND s.signature_image IS NOT NULL
              AND s.place_page IS NOT NULL
            ORDER BY s.signing_step_id, s.signed_at DESC
        ");
        $stmt->execute([
            ':doc_id'     => $docDbId,
            ':doc_id_ver' => $docDbId,
        ]);
        $rows = $stmt->fetchAll();
        usort($rows, static fn(array $a, array $b): int => (int) $a['step_order'] <=> (int) $b['step_order']);

        $stamps = [];
        foreach ($rows as $row) {
            $png = self::decodePngDataUri((string) $row['signature_image']);
            if ($png === null) {
                continue;
            }
            $png = \App\Services\PdfSignatureStamper::trimTransparentPng($png);
            $stamps[] = [
                'image' => $png,
                'page'  => (int) $row['place_page'],
                'x'     => (float) $row['place_x'],
                'y'     => (float) $row['place_y'],
                'w'     => (float) $row['place_w'],
            ];
        }
        return $stamps;
    }

    /**
     * Decode data URI PNG (data:image/png;base64,...) menjadi biner; null bila bukan PNG valid.
     */
    public static function decodePngDataUri(string $dataUri): ?string
    {
        if (!preg_match('#^data:image/png;base64,([A-Za-z0-9+/=\s]+)$#', $dataUri, $m)) {
            return null;
        }
        $bin = base64_decode(preg_replace('/\s+/', '', $m[1]) ?? '', true);
        if ($bin === false || !str_starts_with($bin, "\x89PNG\r\n\x1a\n")) {
            return null;
        }
        return $bin;
    }

    /**
     * Periksa apakah tahap aktif pengguna pada dokumen ini adalah tahap terakhir.
     */
    public static function isFinalSigningStep(array $doc, array $user): bool
    {
        $db = Database::getConnection();
        if (!$db) {
            return true;
        }

        $signerId = self::resolveUserId($db, $user);
        $docDbId = (int) ($doc['db_id'] ?? 0);
        if ($docDbId <= 0 || $signerId <= 0) {
            return true;
        }

        $activeStmt = $db->prepare("
            SELECT id, step_order, status, assigned_user_id FROM signing_steps
            WHERE document_id = :doc_id AND status <> 'completed'
            ORDER BY step_order ASC
            LIMIT 1
        ");
        $activeStmt->execute([':doc_id' => $docDbId]);
        $activeRow = $activeStmt->fetch();
        if (!$activeRow || ($activeRow['status'] ?? '') !== 'active' || (int) ($activeRow['assigned_user_id'] ?? 0) !== $signerId) {
            return false;
        }

        // Berlaku wajib berjenjang: final bila tidak ada tahap lain setelah tahap terawal ini yang belum selesai
        $remainingStmt = $db->prepare("
            SELECT 1 FROM signing_steps
            WHERE document_id = :doc_id AND id <> :active_id AND status <> 'completed'
            LIMIT 1
        ");
        $remainingStmt->execute([':doc_id' => $docDbId, ':active_id' => (int) $activeRow['id']]);
        return !(bool) $remainingStmt->fetchColumn();
    }

    /**
     * Catat pengesahan tanda tangan di PostgreSQL. Jika tahap terakhir, simpan hash chain, .enc, kode verifikasi, & log audit secara atomik.
     * Parameter $manageTransaction = false dipakai oleh bulkSign() agar seluruh batch berada dalam satu transaksi PostgreSQL tunggal (HIGH-03).
     */
    public static function recordSignature(
        array $user,
        array $doc,
        array $cryptoMeta = [],
        array $placement = [],
        bool $manageTransaction = true
    ): array {
        $db = Database::getConnection();
        if (!$db) {
            throw new RuntimeException('Koneksi basis data PostgreSQL tidak tersedia.');
        }

        $signerId = self::resolveUserId($db, $user);
        $docCode = (string) ($doc['id'] ?? '');
        if ($signerId <= 0 || $docCode === '') {
            throw new RuntimeException('Identitas penandatangan atau dokumen tidak valid.');
        }

        if ($manageTransaction) {
            $db->beginTransaction();
        }
        try {
            $signerName = (string) ($user['name'] ?? 'Penandatangan');
            // Buang payload biner PDF mentah sebelum json_encode ke JSONB PostgreSQL
            $serializableCrypto = $cryptoMeta;
            unset($serializableCrypto['finalized_pdf_bytes']);
            $cryptoJson = !empty($serializableCrypto)
                ? json_encode($serializableCrypto, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)
                : '{}';

            $stmt = $db->prepare("
                CALL sp_process_signature(
                    :doc_code,
                    :signer_user_id,
                    :signer_name,
                    :signature_image,
                    :place_page,
                    :place_x,
                    :place_y,
                    :place_w,
                    CAST(:crypto_meta AS jsonb),
                    FALSE,
                    NULL
                )
            ");
            $stmt->execute([
                ':doc_code'        => $docCode,
                ':signer_user_id'  => $signerId,
                ':signer_name'     => $signerName,
                ':signature_image' => isset($placement['image']) && is_string($placement['image']) ? $placement['image'] : null,
                ':place_page'      => isset($placement['page']) ? (int) $placement['page'] : null,
                ':place_x'         => isset($placement['x']) ? round((float) $placement['x'], 6) : null,
                ':place_y'         => isset($placement['y']) ? round((float) $placement['y'], 6) : null,
                ':place_w'         => isset($placement['w']) ? round((float) $placement['w'], 6) : null,
                ':crypto_meta'     => $cryptoJson,
            ]);

            if ($manageTransaction) {
                $db->commit();
            }
        } catch (Throwable $e) {
            if ($manageTransaction && $db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }

        return $manageTransaction ? (self::findForSigning($docCode, $user) ?? $doc) : $doc;
    }

    /**
     * Hapus berkas PDF plaintext sementara di storage/uploads/ setelah dokumen selesai
     * difinalisasi dan berkas .enc AES-256-GCM tersimpan aman (MED-05 / AGENTS.md §6.2).
     */
    public static function cleanupFinalizedPlaintextUploads(int $docDbId): void
    {
        if ($docDbId <= 0) {
            return;
        }
        $db = Database::getConnection();
        if (!$db) {
            return;
        }

        try {
            $statusStmt = $db->prepare("
                SELECT d.status, dv.encrypted_file
                FROM documents d
                JOIN document_versions dv ON dv.document_id = d.id AND dv.is_final = TRUE
                WHERE d.id = :doc_id
                ORDER BY dv.version_no DESC
                LIMIT 1
            ");
            $statusStmt->execute([':doc_id' => $docDbId]);
            $finRow = $statusStmt->fetch();
            if (!$finRow || strtoupper(trim((string) ($finRow['status'] ?? ''))) !== 'SELESAI') {
                return;
            }
            $encFile = basename((string) ($finRow['encrypted_file'] ?? ''));
            $encPath = dirname(__DIR__, 2) . '/storage/encrypted/' . $encFile;
            if ($encFile === '' || !is_file($encPath)) {
                return;
            }

            $filesStmt = $db->prepare("
                SELECT DISTINCT stored_upload_file
                FROM document_versions
                WHERE document_id = :doc_id
                  AND stored_upload_file IS NOT NULL
                  AND TRIM(stored_upload_file) <> ''
            ");
            $filesStmt->execute([':doc_id' => $docDbId]);
            $uploadFiles = $filesStmt->fetchAll(PDO::FETCH_COLUMN);

            $uploadDir = dirname(__DIR__, 2) . '/storage/uploads';
            foreach ($uploadFiles as $rawName) {
                $safeName = basename((string) $rawName);
                if ($safeName === '' || preg_match('/^[a-zA-Z0-9._\-]+\.pdf$/i', $safeName) !== 1) {
                    continue;
                }
                // Pastikan tidak ada dokumen lain yang masih merujuk berkas yang sama
                $refStmt = $db->prepare("
                    SELECT 1 FROM document_versions
                    WHERE document_id <> :doc_id AND stored_upload_file = :fname
                    LIMIT 1
                ");
                $refStmt->execute([':doc_id' => $docDbId, ':fname' => $safeName]);
                if ($refStmt->fetchColumn() === false) {
                    $fullPath = $uploadDir . DIRECTORY_SEPARATOR . $safeName;
                    if (is_file($fullPath)) {
                        @unlink($fullPath);
                    }
                }
            }

            $clearStmt = $db->prepare("
                UPDATE document_versions
                SET stored_upload_file = NULL
                WHERE document_id = :doc_id
                  AND stored_upload_file IS NOT NULL
            ");
            $clearStmt->execute([':doc_id' => $docDbId]);
        } catch (Throwable) {
            // Jangan gagalkan alur pengesahan yang sudah ter-commit bila cleanup file gagal
        }
    }

    /**
     * Catat penolakan / permintaan revisi dokumen oleh penandatangan tahap aktif ke PostgreSQL.
     */
    public static function recordReviewerRevisionRequest(array $user, array $doc, array $payload): array
    {
        $db = Database::getConnection();
        if (!$db) {
            throw new RuntimeException('Koneksi basis data PostgreSQL tidak tersedia.');
        }

        $reviewerId = self::resolveUserId($db, $user);
        $docCode = (string) ($doc['id'] ?? '');
        if ($reviewerId <= 0 || $docCode === '') {
            throw new RuntimeException('Identitas peninjau atau dokumen tidak valid.');
        }

        $revTitle = trim((string) ($payload['revision_title'] ?? 'Catatan Perbaikan Dokumen'));
        $revComment = trim((string) ($payload['revision_comment'] ?? ''));

        $db->beginTransaction();
        try {
            $explicitRevId = isset($payload['rev_id']) && is_string($payload['rev_id']) ? trim($payload['rev_id']) : '';
            $stmt = $db->prepare("
                CALL sp_request_revision(
                    :doc_code,
                    :reviewer_user_id,
                    :reviewer_name,
                    :rev_title,
                    :rev_comment,
                    :explicit_rev_code,
                    NULL
                )
            ");
            $stmt->execute([
                ':doc_code'          => $docCode,
                ':reviewer_user_id'  => $reviewerId,
                ':reviewer_name'     => (string) ($user['name'] ?? 'Peninjau'),
                ':rev_title'         => $revTitle,
                ':rev_comment'       => $revComment,
                ':explicit_rev_code' => $explicitRevId,
            ]);

            $db->commit();
        } catch (Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }

        return self::findForSigning($docCode, $user) ?? $doc;
    }

    /**
     * Ambil daftar kategori unik untuk dropdown filter.
     */
    public static function categoriesFor(array $documents): array
    {
        $categories = [];
        foreach ($documents as $doc) {
            $cat = trim((string) ($doc['category'] ?? ''));
            if ($cat !== '') {
                $categories[$cat] = true;
            }
        }
        $list = array_keys($categories);
        sort($list, SORT_NATURAL | SORT_FLAG_CASE);
        return $list;
    }

    /**
     * Filter, urutkan, dan paginasi daftar dokumen secara deterministik di sisi server.
     */
    public static function filterAndPaginate(
        array $documents,
        array $query,
        bool $prioritizeWaiting = false,
        string $dateField = 'submitted_iso',
        array $allowedPerPage = self::ALLOWED_PER_PAGE,
        int $defaultPerPage = 5,
        bool $prioritizePendingQueue = false
    ): array {
        $statusFilter = strtoupper(self::scalarString($query['status'] ?? ''));
        $allowedStatusFilters = array_merge(self::ALLOWED_STATUSES, ['SUDAH DITANDATANGANI']);
        if (!in_array($statusFilter, $allowedStatusFilters, true)) {
            $statusFilter = '';
        }

        $categoryFilter = self::scalarString($query['category'] ?? '');
        $availableCategories = self::categoriesFor($documents);
        if ($categoryFilter !== '' && !in_array($categoryFilter, $availableCategories, true)) {
            $categoryFilter = '';
        }

        $dateFromRaw = self::scalarString($query['date_from'] ?? '');
        $dateToRaw = self::scalarString($query['date_to'] ?? '');
        $dateFromObj = self::parseIsoDate($dateFromRaw);
        $dateToObj = self::parseIsoDate($dateToRaw);
        $dateFrom = $dateFromObj ? $dateFromObj->format('Y-m-d') : '';
        $dateTo = $dateToObj ? $dateToObj->format('Y-m-d') : '';
        if ($dateFrom !== '' && $dateTo !== '' && $dateFrom > $dateTo) {
            [$dateFrom, $dateTo] = [$dateTo, $dateFrom];
        }

        $searchQuery = self::scalarString($query['q'] ?? '');
        $searchLower = mb_strtolower($searchQuery, 'UTF-8');

        $useSignedField = ($dateField === 'signed_iso');

        $filtered = array_values(array_filter($documents, static function (array $doc) use (
            $statusFilter,
            $categoryFilter,
            $dateFrom,
            $dateTo,
            $searchLower,
            $useSignedField
        ): bool {
            if ($statusFilter !== '') {
                $rawStatus = strtoupper((string) ($doc['status'] ?? ''));
                $dispStatus = strtoupper((string) ($doc['display_status'] ?? $rawStatus));
                if ($statusFilter === 'SUDAH DITANDATANGANI') {
                    if (empty($doc['viewer_has_signed']) && $dispStatus !== 'SUDAH DITANDATANGANI') {
                        return false;
                    }
                } elseif ($statusFilter === 'MENUNGGU TTD') {
                    if ($rawStatus !== 'MENUNGGU TTD' || $dispStatus === 'SUDAH DITANDATANGANI') {
                        return false;
                    }
                } elseif ($rawStatus !== $statusFilter) {
                    return false;
                }
            }

            if ($categoryFilter !== '' && (string) ($doc['category'] ?? '') !== $categoryFilter) {
                return false;
            }

            $docIso = $useSignedField
                ? (string) ($doc['signed_iso'] ?? $doc['submitted_iso'] ?? '')
                : (string) ($doc['submitted_iso'] ?? '');
            if ($docIso === '') {
                $fallbackDisp = $useSignedField
                    ? (string) ($doc['signed_at'] ?? $doc['submitted_at'] ?? '')
                    : (string) ($doc['submitted_at'] ?? '');
                if ($fallbackDisp !== '') {
                    $parsed = DateTimeImmutable::createFromFormat('d-m-Y', $fallbackDisp);
                    $docIso = $parsed ? $parsed->format('Y-m-d') : '';
                }
            }

            if ($dateFrom !== '' && ($docIso === '' || $docIso < $dateFrom)) {
                return false;
            }

            if ($dateTo !== '' && ($docIso === '' || $docIso > $dateTo)) {
                return false;
            }

            if ($searchLower !== '') {
                $haystack = mb_strtolower(
                    implode(' ', [
                        (string) ($doc['id'] ?? ''),
                        (string) ($doc['title'] ?? ''),
                        (string) ($doc['version'] ?? ''),
                        (string) ($doc['category'] ?? ''),
                        (string) ($doc['stage'] ?? ''),
                        (string) ($doc['signer'] ?? ''),
                        (string) ($doc['owner'] ?? ''),
                    ]),
                    'UTF-8'
                );
                if (!str_contains($haystack, $searchLower)) {
                    return false;
                }
            }

            return true;
        }));

        $sort = (self::scalarString($query['sort'] ?? 'desc') === 'asc') ? 'asc' : 'desc';
        usort($filtered, static function (array $a, array $b) use ($sort, $prioritizeWaiting, $prioritizePendingQueue, $useSignedField): int {
            if ($prioritizeWaiting) {
                $waitA = (!empty($a['is_active_signer']) && strtoupper((string) ($a['status'] ?? '')) === 'MENUNGGU TTD') ? 0 : 1;
                $waitB = (!empty($b['is_active_signer']) && strtoupper((string) ($b['status'] ?? '')) === 'MENUNGGU TTD') ? 0 : 1;
                if ($waitA !== $waitB) {
                    return $waitA <=> $waitB;
                }
            }

            if ($prioritizePendingQueue) {
                $queueA = in_array(strtoupper((string) ($a['status'] ?? '')), ['MENUNGGU TTD', 'DIPROSES'], true) ? 0 : 1;
                $queueB = in_array(strtoupper((string) ($b['status'] ?? '')), ['MENUNGGU TTD', 'DIPROSES'], true) ? 0 : 1;
                if ($queueA !== $queueB) {
                    return $queueA <=> $queueB;
                }
            }

            $isoA = $useSignedField
                ? (string) ($a['signed_iso'] ?? $a['submitted_iso'] ?? '')
                : (string) ($a['submitted_iso'] ?? '');
            $isoB = $useSignedField
                ? (string) ($b['signed_iso'] ?? $b['submitted_iso'] ?? '')
                : (string) ($b['submitted_iso'] ?? '');
            $cmp = $sort === 'asc' ? ($isoA <=> $isoB) : ($isoB <=> $isoA);
            if ($cmp !== 0) {
                return $cmp;
            }
            return $sort === 'asc'
                ? strcmp((string) $a['id'], (string) $b['id'])
                : strcmp((string) $b['id'], (string) $a['id']);
        });

        $validPerOptions = !empty($allowedPerPage) ? array_values($allowedPerPage) : self::ALLOWED_PER_PAGE;
        $fallbackPer = in_array($defaultPerPage, $validPerOptions, true) ? $defaultPerPage : $validPerOptions[0];
        $rawPerPage = $query['per_page'] ?? $fallbackPer;
        $requestedPerPage = is_scalar($rawPerPage) ? (int) $rawPerPage : $fallbackPer;
        $perPage = in_array($requestedPerPage, $validPerOptions, true) ? $requestedPerPage : $fallbackPer;

        $totalItems = count($filtered);
        $totalPages = $totalItems > 0 ? (int) ceil($totalItems / $perPage) : 1;
        $rawPage = $query['page'] ?? 1;
        $requestedPage = is_scalar($rawPage) ? (int) $rawPage : 1;
        $currentPage = max(1, min($totalPages, $requestedPage));
        $offset = ($currentPage - 1) * $perPage;
        $items = array_slice($filtered, $offset, $perPage);

        $hasActiveFilters = ($statusFilter !== '' || $categoryFilter !== '' || $dateFrom !== '' || $dateTo !== '' || $searchQuery !== '');

        return [
            'items'       => $items,
            'categories'  => $availableCategories,
            'has_filters' => $hasActiveFilters,
            'filters'     => [
                'status'    => $statusFilter,
                'category'  => $categoryFilter,
                'date_from' => $dateFrom,
                'date_to'   => $dateTo,
                'q'         => $searchQuery,
            ],
            'pagination'  => [
                'total'       => $totalItems,
                'total_all'   => count($documents),
                'per_page'    => $perPage,
                'per_options' => $validPerOptions,
                'page'        => $currentPage,
                'total_pages' => $totalPages,
                'from'        => $totalItems > 0 ? $offset + 1 : 0,
                'to'          => min($totalItems, $offset + count($items)),
                'sort'        => $sort,
            ],
        ];
    }

    private static function hydrateDocumentRows(
        PDO $db,
        array $docRows,
        string $viewerRole,
        string $viewerEmail,
        int $viewerUserId
    ): array {
        if (empty($docRows)) {
            return [];
        }

        $docIds = array_map(static fn(array $r): int => (int) $r['id'], $docRows);
        $placeholders = implode(',', array_fill(0, count($docIds), '?'));

        $stepsByDoc = [];
        $allAssignedUserIds = [];
        $stageByUser = [];
        $stepStmt = $db->prepare("
            SELECT ss.*, u.name AS assigned_name, u.email AS assigned_email,
                   TO_CHAR(ss.acted_at AT TIME ZONE 'Asia/Jakarta', 'DD-MM-YYYY HH24:MI') AS acted_display
            FROM signing_steps ss
            JOIN users u ON u.id = ss.assigned_user_id
            WHERE ss.document_id IN ({$placeholders})
            ORDER BY ss.document_id ASC, ss.step_order ASC
        ");
        $stepStmt->execute($docIds);
        foreach ($stepStmt->fetchAll() as $st) {
            $stepsByDoc[(int) $st['document_id']][] = $st;
            $assignedUid = (int) ($st['assigned_user_id'] ?? 0);
            if ($assignedUid > 0) {
                $allAssignedUserIds[$assignedUid] = $assignedUid;
                if (!isset($stageByUser[$assignedUid]) && !empty($st['stage_name'])) {
                    $stageByUser[$assignedUid] = (string) $st['stage_name'];
                }
            }
        }
        $estimateMap = !empty($allAssignedUserIds)
            ? \App\Services\SigningDurationEstimator::estimateMapForUsers(array_values($allAssignedUserIds), $stageByUser)
            : [];

        $versByDoc = [];
        $verStmt = $db->prepare("
            SELECT dv.*,
                   TO_CHAR(dv.created_at AT TIME ZONE 'Asia/Jakarta', 'DD-MM-YYYY') AS created_display,
                   vc.code AS verification_code
            FROM document_versions dv
            LEFT JOIN verification_codes vc ON vc.document_version_id = dv.id
            WHERE dv.document_id IN ({$placeholders})
            ORDER BY dv.document_id ASC, dv.version_no DESC
        ");
        $verStmt->execute($docIds);
        foreach ($verStmt->fetchAll() as $vr) {
            $versByDoc[(int) $vr['document_id']][] = $vr;
        }

        $revsByDoc = [];
        $rnStmt = $db->prepare("
            SELECT rn.*, u.name AS reviewer_name,
                   TO_CHAR(rn.created_at AT TIME ZONE 'Asia/Jakarta', 'DD-MM-YYYY HH24:MI') AS created_dt,
                   TO_CHAR(rn.resolved_at AT TIME ZONE 'Asia/Jakarta', 'DD-MM-YYYY HH24:MI') AS resolved_dt,
                   sv.file_name AS sub_file_name
            FROM revision_notes rn
            JOIN users u ON u.id = rn.reviewer_user_id
            LEFT JOIN document_versions sv ON sv.id = rn.submitted_version_id
            WHERE rn.document_id IN ({$placeholders})
            ORDER BY rn.created_at ASC, rn.id ASC
        ");
        $rnStmt->execute($docIds);
        foreach ($rnStmt->fetchAll() as $rn) {
            $revsByDoc[(int) $rn['document_id']][] = $rn;
        }

        $sigsByDoc = [];
        $sigStmt = $db->prepare("
            SELECT sig.*, u.name AS signer_name, ss.stage_name,
                   TO_CHAR(sig.signed_at AT TIME ZONE 'Asia/Jakarta', 'DD-MM-YYYY HH24:MI') AS signed_dt,
                   TO_CHAR(sig.signed_at AT TIME ZONE 'Asia/Jakarta', 'DD-MM-YYYY') AS signed_d,
                   TO_CHAR(sig.signed_at AT TIME ZONE 'Asia/Jakarta', 'YYYY-MM-DD') AS signed_iso
            FROM signatures sig
            JOIN users u ON u.id = sig.signer_user_id
            JOIN signing_steps ss ON ss.id = sig.signing_step_id
            WHERE sig.document_id IN ({$placeholders})
            ORDER BY sig.signed_at ASC, sig.id ASC
        ");
        $sigStmt->execute($docIds);
        foreach ($sigStmt->fetchAll() as $sg) {
            $sigsByDoc[(int) $sg['document_id']][] = $sg;
        }

        $hasAdminVerCols = self::hasAdminVerifiedColumns($db);

        $results = [];
        foreach ($docRows as $row) {
            $dbId = (int) $row['id'];
            $docCode = (string) $row['doc_code'];
            $status = (string) $row['status'];
            $ownerEmail = strtolower(trim((string) ($row['owner_email'] ?? '')));
            $ownerUserId = (int) $row['owner_user_id'];
            $ownerName = (string) ($row['owner_name'] ?? 'Pengguna');
            $ownerRole = (string) ($row['owner_role'] ?? 'mahasiswa');

            $submittedTs = strtotime((string) ($row['submitted_at'] ?? 'now')) ?: time();
            $submittedDisplay = date('d-m-Y', $submittedTs);
            $submittedIso = date('Y-m-d', $submittedTs);
            $submittedDatetime = date('d-m-Y H:i', $submittedTs);

            $completedIso = '';
            $completedDisplay = '';
            if (!empty($row['completed_at'])) {
                $cts = strtotime((string) $row['completed_at']) ?: time();
                $completedDisplay = date('d-m-Y', $cts);
                $completedIso = date('Y-m-d', $cts);
            }

            $versions = $versByDoc[$dbId] ?? [];
            $latestVer = $versions[0] ?? null;
            $latestVerNo = $latestVer ? (int) $latestVer['version_no'] : 1;
            $latestSize = $latestVer ? (string) $latestVer['size_label'] : '100 KB';

            $rawRevs = $revsByDoc[$dbId] ?? [];
            $activeRevNote = null;
            foreach (array_reverse($rawRevs) as $rr) {
                if (($rr['status'] ?? '') === 'perlu_revisi') {
                    $activeRevNote = $rr;
                    break;
                }
            }

            $versionText = $activeRevNote !== null && $status === 'PERLU REVISI'
                ? ($activeRevNote['rev_code'] . ' | ' . $latestSize)
                : ('v' . $latestVerNo . ' | ' . $latestSize);

            $files = [];
            foreach ($versions as $ver) {
                $fEntry = [
                    'name'     => (string) $ver['file_name'],
                    'version'  => 'v' . (int) $ver['version_no'],
                    'size'     => (string) $ver['size_label'],
                    'date'     => (string) ($ver['created_display'] ?? $submittedDisplay),
                    'is_final' => !empty($ver['is_final']),
                ];
                if (!empty($ver['stored_upload_file'])) {
                    $fEntry['stored_file'] = (string) $ver['stored_upload_file'];
                }
                $files[] = $fEntry;
            }

            $isAdminVerified = $hasAdminVerCols && !empty($row['admin_verified_at']);
            $adminVerifiedDisplay = '';
            if ($isAdminVerified) {
                $avTs = strtotime((string) $row['admin_verified_at']) ?: time();
                $adminVerifiedDisplay = date('d-m-Y H:i', $avTs);
            }
            $isEffectivelyAdminVerified = $isAdminVerified || !$hasAdminVerCols || strtoupper($status) === 'SELESAI';

            $isAutoVerifiedTemplate = $isAdminVerified && empty($row['admin_verified_by']);
            $steps = [
                [
                    'number'         => 1,
                    'name'           => 'Diajukan',
                    'actor'          => self::humanRoleLabel($ownerRole),
                    'note'           => 'Diajukan',
                    'date'           => $submittedDatetime,
                    'status'         => 'completed',
                    'duration_label' => 'Diajukan ' . $submittedDisplay,
                    'estimate_basis' => '',
                ],
                [
                    'number'         => 2,
                    'name'           => 'Verifikasi Admin',
                    'actor'          => $isAutoVerifiedTemplate ? 'Template Resmi (Otomatis)' : 'Admin Prodi / Jurusan',
                    'note'           => $isAutoVerifiedTemplate
                        ? 'Lolos Otomatis (Template Resmi)'
                        : ($isEffectivelyAdminVerified ? 'Diterima (ACC Admin)' : 'Menunggu ACC Admin'),
                    'date'           => $isEffectivelyAdminVerified
                        ? ($adminVerifiedDisplay !== '' ? $adminVerifiedDisplay : $submittedDatetime)
                        : 'Menunggu ACC Admin',
                    'status'         => $isEffectivelyAdminVerified ? 'completed' : 'active',
                    'duration_label' => $isAutoVerifiedTemplate
                        ? 'Otomatis lolos verifikasi'
                        : ($isEffectivelyAdminVerified
                            ? ($adminVerifiedDisplay !== '' ? ('ACC ' . $adminVerifiedDisplay) : 'Sudah di-ACC Admin')
                            : 'Menunggu persetujuan Admin'),
                    'estimate_basis' => '',
                ],
            ];
            $signerEmails = [];
            $activeParallelSigners = [];
            $currentStage = 'Pengesahan';
            $currentSigner = $ownerName;
            $isActiveSigner = false;
            $isFinalStep = false;
            $remainingHours = 0.0;
            $remainingStepsCount = 0;

            $docFlowMode = strtolower(trim((string) ($row['flow_mode'] ?? 'berjenjang')));
            $isParallelFlow = ($docFlowMode === 'paralel');
            $rawSteps = $stepsByDoc[$dbId] ?? [];
            $totalSigningSteps = count($rawSteps);
            $uncompletedStepsCount = 0;
            $firstUncompletedIdx = null;
            foreach ($rawSteps as $rIdx => $rSt) {
                if ((string) ($rSt['status'] ?? 'pending') !== 'completed') {
                    $uncompletedStepsCount++;
                    if ($firstUncompletedIdx === null) {
                        $firstUncompletedIdx = $rIdx;
                    }
                }
            }
            foreach ($rawSteps as $idx => $st) {
                $sEmail = strtolower(trim((string) ($st['assigned_email'] ?? '')));
                if ($sEmail !== '' && !in_array($sEmail, $signerEmails, true)) {
                    $signerEmails[] = $sEmail;
                }
                $stStatus = (string) ($st['status'] ?? 'pending');
                $isEarliestPendingStep = ($firstUncompletedIdx !== null && $idx === $firstUncompletedIdx);
                if (!$isEffectivelyAdminVerified && $stStatus === 'active') {
                    // Berkas masih menunggu ACC Admin — tahap dosen belum aktif
                    $stStatus = 'pending';
                } elseif (!$isParallelFlow && $firstUncompletedIdx !== null && $idx > $firstUncompletedIdx && $stStatus === 'active') {
                    $stStatus = 'pending';
                }
                $assignedUid = (int) ($st['assigned_user_id'] ?? 0);
                $est = $estimateMap[$assignedUid] ?? [
                    'avg_hours'  => \App\Services\SigningDurationEstimator::DEFAULT_SLA_HOURS,
                    'label'      => \App\Services\SigningDurationEstimator::formatDuration(\App\Services\SigningDurationEstimator::DEFAULT_SLA_HOURS, true),
                    'basis_text' => 'Estimasi standar SLA prodi',
                ];

                $stepStartTs = !empty($st['activated_at'])
                    ? (strtotime((string) $st['activated_at']) ?: $submittedTs)
                    : $submittedTs;

                if ($stStatus === 'completed') {
                    $actedTs = !empty($st['acted_at']) ? (strtotime((string) $st['acted_at']) ?: time()) : time();
                    $stepHours = max(0.0, ($actedTs - $stepStartTs) / 3600.0);
                    $stepDurationLabel = 'Selesai dalam ' . \App\Services\SigningDurationEstimator::formatDuration($stepHours, false);
                    $stepEstimateBasis = '';
                } elseif ($stStatus === 'active') {
                    $waitHours = max(0.0, (time() - $stepStartTs) / 3600.0);
                    $runningWait = \App\Services\SigningDurationEstimator::formatDuration($waitHours, false);
                    $stepDurationLabel = 'Menunggu ' . $runningWait . ' | Estimasi ' . $est['label'];
                    $stepEstimateBasis = (string) ($est['basis_text'] ?? '');
                    $remainingHours += (float) ($est['avg_hours'] ?? \App\Services\SigningDurationEstimator::DEFAULT_SLA_HOURS);
                    $remainingStepsCount++;
                } elseif ($stStatus === 'revision') {
                    $stepDurationLabel = 'Perlu revisi | Estimasi ulang ' . $est['label'];
                    $stepEstimateBasis = (string) ($est['basis_text'] ?? '');
                    $remainingHours += (float) ($est['avg_hours'] ?? \App\Services\SigningDurationEstimator::DEFAULT_SLA_HOURS);
                    $remainingStepsCount++;
                } else {
                    $stepDurationLabel = 'Estimasi ' . $est['label'] . ' | ' . ($est['basis_text'] ?? 'Estimasi standar SLA prodi');
                    $stepEstimateBasis = (string) ($est['basis_text'] ?? '');
                    $remainingHours += (float) ($est['avg_hours'] ?? \App\Services\SigningDurationEstimator::DEFAULT_SLA_HOURS);
                    $remainingStepsCount++;
                }

                $steps[] = [
                    'number'         => $idx + 3,
                    'name'           => (string) $st['stage_name'],
                    'actor'          => (string) $st['assigned_name'],
                    'note'           => $stStatus === 'pending' && (($st['note'] ?? '') === 'Menunggu TTD') ? 'Belum dimulai' : (string) ($st['note'] ?? ''),
                    'date'           => !empty($st['acted_display']) ? (string) $st['acted_display'] : ($stStatus === 'active' ? 'Menunggu TTD' : 'Belum dimulai'),
                    'status'         => $stStatus,
                    'duration_label' => $stepDurationLabel,
                    'estimate_basis' => $stepEstimateBasis,
                ];
                if (($isParallelFlow || $isEarliestPendingStep) && ($stStatus === 'active' || $stStatus === 'revision')) {
                    if ($isEarliestPendingStep || $currentStage === '') {
                        $currentStage = (string) $st['stage_name'];
                        $currentSigner = (string) $st['assigned_name'];
                    }
                    if ($stStatus === 'active') {
                        $activeParallelSigners[] = [
                            'stage' => (string) $st['stage_name'],
                            'actor' => (string) $st['assigned_name'],
                        ];
                    }
                    if ($stStatus === 'active' && $viewerUserId > 0 && $assignedUid === $viewerUserId && $ownerUserId !== $viewerUserId) {
                        $isActiveSigner = true;
                        $isFinalStep = $isParallelFlow
                            ? ($uncompletedStepsCount <= 1)
                            : ($idx === ($totalSigningSteps - 1));
                    }
                }
            }

            if ($isParallelFlow && $status !== 'SELESAI' && $status !== 'PERLU REVISI' && count($activeParallelSigners) > 1) {
                $currentStage = 'Paralel: ' . count($activeParallelSigners) . ' Menunggu';
                $currentSigner = implode(', ', array_map(
                    static fn(array $s): string => $s['actor'],
                    $activeParallelSigners
                ));
            }

            if ($status === 'SELESAI' && !empty($rawSteps)) {
                $lastStep = end($rawSteps);
                $currentStage = (string) ($lastStep['stage_name'] ?? 'Selesai');
                $currentSigner = 'Tahap akhir disahkan';
            }

            $estimatedRemainingLabel = ($status === 'SELESAI' || $remainingStepsCount === 0)
                ? 'Selesai'
                : \App\Services\SigningDurationEstimator::formatDuration($remainingHours, true);

            $revisionsTimeline = [];
            foreach ($rawRevs as $rr) {
                $revisionsTimeline[] = [
                    'rev_code'    => (string) $rr['rev_code'],
                    'badge_label' => 'PERLU REVISI',
                    'reviewer'    => (string) $rr['reviewer_name'],
                    'action'      => 'meminta perbaikan berkas',
                    'date'        => (string) ($rr['created_dt'] ?? $submittedDatetime),
                    'title'       => (string) $rr['title'],
                    'comment'     => (string) $rr['summary'],
                ];
                if (($rr['status'] ?? '') === 'selesai') {
                    $revisionsTimeline[] = [
                        'rev_code'    => (string) $rr['rev_code'],
                        'badge_label' => 'DIPROSES',
                        'reviewer'    => $ownerName,
                        'action'      => 'mengajukan ulang berkas perbaikan (v' . (int) $rr['target_version_no'] . ')',
                        'date'        => (string) ($rr['resolved_dt'] ?? $submittedDatetime),
                        'title'       => 'Berkas Perbaikan: ' . (string) ($rr['sub_file_name'] ?? ($docCode . '.pdf')),
                        'comment'     => (string) ($rr['student_note'] ?? 'Perbaikan berkas revisi telah diunggah sesuai catatan peninjau.'),
                    ];
                }
            }

            $rawSigs = $sigsByDoc[$dbId] ?? [];
            $userSignedDate = '';
            $userSignedIso = '';
            foreach ($rawSigs as $sg) {
                if ($viewerUserId > 0 && (int) $sg['signer_user_id'] === $viewerUserId) {
                    $userSignedDate = (string) ($sg['signed_d'] ?? '');
                    $userSignedIso = (string) ($sg['signed_iso'] ?? '');
                }
                $revisionsTimeline[] = [
                    'rev_code'    => 'SIG-' . substr(preg_replace('/\D+/', '', $docCode) ?: '0001', -4),
                    'badge_label' => 'DISETUJUI',
                    'reviewer'    => (string) $sg['signer_name'],
                    'action'      => 'telah menandatangani (' . (string) $sg['stage_name'] . ')',
                    'date'        => (string) ($sg['signed_dt'] ?? $submittedDatetime),
                    'title'       => 'Pengesahan Digital Disetujui',
                    'comment'     => 'Tahap ' . (string) $sg['stage_name'] . ' disahkan dengan PIN 6-digit.',
                ];
            }

            $daysElapsed = self::daysElapsedFromIso($submittedIso);
            $durationLabel = $status === 'SELESAI' ? 'Selesai' : ($daysElapsed . ' Hari');

            if (self::isAdminRole($viewerRole)) {
                $actionLabel = 'Lihat';
                $actionUrl = '/pelacakan/detail?id=' . rawurlencode($docCode);
            } elseif ($ownerEmail === $viewerEmail) {
                if ($status === 'SELESAI') {
                    $actionLabel = 'Unduh';
                    $actionUrl = '/dokumen/unduh?id=' . rawurlencode($docCode);
                } elseif ($status === 'PERLU REVISI') {
                    $actionLabel = 'Ajukan Ulang';
                    $actionUrl = '/revisi?id=' . rawurlencode($docCode);
                } else {
                    $actionLabel = 'Lihat';
                    $actionUrl = '/pelacakan/detail?id=' . rawurlencode($docCode);
                }
            } elseif ($isActiveSigner && $status === 'MENUNGGU TTD') {
                $actionLabel = 'Bubuhi';
                $actionUrl = '/pengesahan?id=' . rawurlencode($docCode);
            } elseif ($status === 'SELESAI') {
                $actionLabel = 'Unduh';
                $actionUrl = '/dokumen/unduh?id=' . rawurlencode($docCode);
            } else {
                $actionLabel = 'Lihat';
                $actionUrl = '/pelacakan/detail?id=' . rawurlencode($docCode);
            }

            $signedAtDisplay = $userSignedDate !== '' ? $userSignedDate : ($completedDisplay !== '' ? $completedDisplay : $submittedDisplay);
            $signedAtIso = $userSignedIso !== '' ? $userSignedIso : ($completedIso !== '' ? $completedIso : $submittedIso);

            $viewerHasSigned = false;
            if ($viewerUserId > 0) {
                foreach ($rawSteps as $sRowCheck) {
                    if ((int) ($sRowCheck['assigned_user_id'] ?? 0) === $viewerUserId && (string) ($sRowCheck['status'] ?? '') === 'completed') {
                        $viewerHasSigned = true;
                        break;
                    }
                }
            }

            $displayStatus = $status;
            if ($hasAdminVerCols && !$isAdminVerified && strtoupper($status) === 'MENUNGGU TTD') {
                $displayStatus = 'MENUNGGU ACC ADMIN';
                $currentStage = 'Verifikasi Admin';
                $currentSigner = 'Menunggu ACC Admin';
            }

            $results[] = [
                'db_id'             => $dbId,
                'id'                => $docCode,
                'title'             => (string) $row['title'],
                'version'           => $versionText,
                'file_format'       => 'PDF (' . $versionText . ')',
                'category'          => (string) $row['category'],
                'owner'             => $ownerName,
                'author'            => $ownerName,
                'owner_user_id'     => $ownerUserId,
                'owner_email'       => $ownerEmail,
                'owner_role'        => $ownerRole,
                'owner_nim_nip'     => (string) ($row['owner_nim_nip'] ?? ''),
                'owner_prodi'       => (string) ($row['owner_prodi'] ?? ''),
                'owner_kelas'       => \App\Models\User::resolveEffectiveKelas(
                    (string) ($row['owner_kelas'] ?? ''),
                    !empty($row['owner_tanggal_masuk']) ? substr((string) $row['owner_tanggal_masuk'], 0, 10) : '',
                    (string) ($row['owner_prodi'] ?? '')
                ),
                'signer_emails'     => $signerEmails,
                'department'        => (string) $row['department'],
                'submitted_at'              => $submittedDisplay,
                'submitted_iso'             => $submittedIso,
                'signed_at'                 => $signedAtDisplay,
                'signed_iso'                => $signedAtIso,
                'duration'                  => $durationLabel,
                'estimated_remaining_label' => $estimatedRemainingLabel,
                'sla'                       => (string) ($row['sla_label'] ?? '3 Hari'),
                'stage'                     => $currentStage,
                'signer'                    => $currentSigner,
                'status'                    => $status,
                'display_status'            => $displayStatus,
                'viewer_has_signed'         => $viewerHasSigned,
                'admin_verified'            => $isAdminVerified,
                'admin_verified_at'         => $adminVerifiedDisplay,
                'admin_verified_by'         => $isAdminVerified && isset($row['admin_verified_by']) ? (int) $row['admin_verified_by'] : null,
                'is_active_signer'          => $isActiveSigner,
                'is_final_step'             => $isFinalStep,
                'action_label'              => $actionLabel,
                'action_url'                => $actionUrl,
                'steps'                     => $steps,
                'revisions'                 => $revisionsTimeline,
                'files'                     => $files,
                'document_hash'             => (string) ($latestVer['document_hash'] ?? ''),
                'encrypted_file'            => (string) ($latestVer['encrypted_file'] ?? ''),
                'encrypted_key'             => (string) ($latestVer['encrypted_key'] ?? ''),
                'iv'                        => (string) ($latestVer['iv'] ?? ''),
                'auth_tag'                  => (string) ($latestVer['auth_tag'] ?? ''),
                'verification_code'         => (string) ($latestVer['verification_code'] ?? ''),
            ];
        }

        return $results;
    }

    private static function hasStepActivatedAtColumn(PDO $db): bool
    {
        try {
            $stmt = $db->query("
                SELECT 1
                FROM information_schema.columns
                WHERE table_schema = 'public'
                  AND table_name = 'signing_steps'
                  AND column_name = 'activated_at'
                LIMIT 1
            ");
            return (bool) $stmt->fetchColumn();
        } catch (Throwable) {
            return false;
        }
    }

    private static function hasAdminVerifiedColumns(PDO $db): bool
    {
        try {
            $stmt = $db->query("
                SELECT COUNT(*) FROM information_schema.columns
                WHERE table_schema = 'public'
                  AND table_name = 'documents'
                  AND column_name IN ('admin_verified_at', 'admin_verified_by')
            ");
            return ((int) $stmt->fetchColumn()) >= 2;
        } catch (Throwable) {
            return false;
        }
    }

    private static function hasFlowModeColumn(PDO $db): bool
    {
        try {
            $stmt = $db->query("
                SELECT 1 FROM information_schema.columns
                WHERE table_schema = 'public'
                  AND table_name = 'documents'
                  AND column_name = 'flow_mode'
                LIMIT 1
            ");
            return (bool) $stmt->fetchColumn();
        } catch (Throwable) {
            return false;
        }
    }

    private static function hasUserProfileColumns(PDO $db): bool
    {
        try {
            $stmt = $db->query("
                SELECT COUNT(*) FROM information_schema.columns
                WHERE table_schema = 'public'
                  AND table_name = 'users'
                  AND column_name IN ('nim_nip', 'prodi', 'kelas')
            ");
            return ((int) $stmt->fetchColumn()) >= 3;
        } catch (Throwable) {
            return false;
        }
    }

    private static function resolveUserId(PDO $db, array $user): int
    {
        if (!empty($user['id']) && (int) $user['id'] > 0) {
            return (int) $user['id'];
        }
        $email = strtolower(trim((string) ($user['email'] ?? '')));
        if ($email === '') {
            return 0;
        }
        $stmt = $db->prepare("SELECT id FROM users WHERE LOWER(email) = :email LIMIT 1");
        $stmt->execute([':email' => $email]);
        $id = $stmt->fetchColumn();
        return $id !== false ? (int) $id : 0;
    }

    private static function resolveSignerUsers(PDO $db, array $signerInputs, int $ownerId, string $ownerEmail): array
    {
        $byId = [];
        foreach (self::signersDirectory() as $entry) {
            $byId[(string) $entry['id']] = $entry;
        }

        $resolved = [];
        $seenUserIds = [];

        foreach ($signerInputs as $rawSigner) {
            $key = trim((string) $rawSigner);
            if ($key === '' || !isset($byId[$key])) {
                continue;
            }
            $dir = $byId[$key];
            $uid = (int) $dir['id'];
            if ($uid <= 0 || $uid === $ownerId || in_array($uid, $seenUserIds, true)) {
                continue;
            }

            // Verifikasi ulang di DB bahwa penandatangan masih aktif dan berwenang
            $stmt = $db->prepare("
                SELECT u.id, u.name, u.email, u.role
                FROM users u
                WHERE u.id = :id
                  AND LOWER(TRIM(COALESCE(u.status, 'active'))) = 'active'
                  AND u.role IN ('dosen', 'mahasiswa_berpangkat')
                LIMIT 1
            ");
            $stmt->execute([':id' => $uid]);
            $uRow = $stmt->fetch();
            if (!$uRow) {
                continue;
            }
            if ($ownerEmail !== '' && strtolower(trim((string) ($uRow['email'] ?? ''))) === strtolower(trim($ownerEmail))) {
                continue;
            }
            if ((string) $uRow['role'] === 'mahasiswa_berpangkat') {
                $posStmt = $db->prepare("
                    SELECT 1 FROM user_positions
                    WHERE user_id = :uid AND CURRENT_DATE BETWEEN valid_from AND valid_until
                    LIMIT 1
                ");
                $posStmt->execute([':uid' => $uid]);
                if ($posStmt->fetchColumn() === false) {
                    continue;
                }
            }

            $seenUserIds[] = $uid;
            $resolved[] = [
                'user_id'       => $uid,
                'stage_name'    => (string) ($dir['stage'] ?? 'Dosen Pembimbing'),
                'required_role' => (string) $uRow['role'],
            ];
        }

        return $resolved;
    }

    /**
     * Validasi integritas rantai hash pada tabel audit_logs melalui fungsi PostgreSQL fn_validate_audit_hash_chain().
     *
     * @return array{valid: bool, total: int, broken_count: int, issues: list<array<string, mixed>>}
     */
    public static function validateAuditHashChain(): array
    {
        $db = Database::getConnection();
        if (!$db) {
            return ['valid' => false, 'total' => 0, 'broken_count' => 0, 'issues' => []];
        }

        $rows = $db->query("
            SELECT log_id, log_code, is_valid, issue_detail
            FROM fn_validate_audit_hash_chain()
        ")->fetchAll();

        $issues = [];
        foreach ($rows as $row) {
            if (empty($row['is_valid'])) {
                $issues[] = [
                    'log_id'       => (int) ($row['log_id'] ?? 0),
                    'log_code'     => (string) ($row['log_code'] ?? ''),
                    'issue_detail' => (string) ($row['issue_detail'] ?? 'Rantai hash tidak valid'),
                ];
            }
        }

        return [
            'valid'        => empty($issues),
            'total'        => count($rows),
            'broken_count' => count($issues),
            'issues'       => $issues,
        ];
    }

    private static function appendAuditLog(
        PDO $db,
        ?int $actorUserId,
        string $actorName,
        string $actorRole,
        ?int $documentDbId,
        string $activity,
        string $payloadHash,
        string $status,
        string $explicitLogCode = ''
    ): void {
        $stmt = $db->prepare("
            SELECT fn_append_audit_log(
                :actor_uid, :actor_name, :actor_role, :doc_id, :activity, :payload_hash, :status, :explicit_code
            )
        ");
        $stmt->execute([
            ':actor_uid'     => $actorUserId,
            ':actor_name'    => $actorName,
            ':actor_role'    => $actorRole,
            ':doc_id'        => $documentDbId,
            ':activity'      => $activity,
            ':payload_hash'  => $payloadHash,
            ':status'        => $status,
            ':explicit_code' => $explicitLogCode,
        ]);
    }

    private static function humanRoleLabel(string $role): string
    {
        return match ($role) {
            'super_admin'          => 'Super Admin',
            'admin_prodi'          => 'Admin Prodi',
            'admin_jurusan'        => 'Admin Jurusan TIK',
            'dosen'                => 'Dosen',
            'mahasiswa_berpangkat' => 'Mahasiswa Berpangkat',
            default                => 'Mahasiswa',
        };
    }

    private static function daysElapsedFromIso(string $isoDate): int
    {
        $dt = self::parseIsoDate($isoDate);
        if (!$dt) {
            return 0;
        }
        $today = new DateTimeImmutable('today');
        return max(0, (int) $dt->diff($today)->format('%r%a'));
    }

    private static function scalarString(mixed $value): string
    {
        if (is_string($value)) {
            return trim($value);
        }
        if (is_int($value) || is_float($value)) {
            return trim((string) $value);
        }
        return '';
    }

    private static function parseIsoDate(string $value): ?DateTimeImmutable
    {
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return null;
        }
        $dt = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        if (!$dt || $dt->format('Y-m-d') !== $value) {
            return null;
        }
        return $dt;
    }

    /**
     * Verifikasi publik keaslian dokumen berdasarkan byte PDF yang diunggah (AGENTS.md §6.1).
     */
    public static function verifyPublicByPdfBytes(string $pdfBytes): array
    {
        if ($pdfBytes === '' || !str_starts_with($pdfBytes, '%PDF-')) {
            return ['valid' => false];
        }

        $computed = \App\Services\HashMachine::compute($pdfBytes);
        $uploadedHash = strtolower(trim((string) ($computed['document_hash'] ?? '')));
        if (preg_match('/^[a-f0-9]{64}$/', $uploadedHash) !== 1) {
            return ['valid' => false];
        }

        $db = Database::getConnection();
        if (!$db) {
            return ['valid' => false];
        }

        // LOW-02: gunakan query terindeks pada LOWER(dv.document_hash) agar tidak full-table scan di PHP
        $stmt = $db->prepare("
            SELECT dv.id AS document_version_id,
                   dv.document_id,
                   dv.document_hash,
                   d.title,
                   d.doc_code,
                   d.submitted_at,
                   u.name AS owner_name,
                   u.email AS owner_email,
                   vc.code AS verification_code
            FROM document_versions dv
            JOIN documents d ON d.id = dv.document_id
            JOIN users u ON u.id = d.owner_user_id
            LEFT JOIN verification_codes vc ON vc.document_version_id = dv.id
            WHERE d.status = 'SELESAI'
              AND dv.is_final = TRUE
              AND dv.document_hash IS NOT NULL
              AND LOWER(dv.document_hash) = :hash
            ORDER BY dv.id DESC
            LIMIT 1
        ");
        $stmt->execute([':hash' => $uploadedHash]);

        $matchedRow = null;
        $row = $stmt->fetch();
        if (is_array($row)) {
            $dbHash = strtolower(trim((string) ($row['document_hash'] ?? '')));
            if ($dbHash !== '' && hash_equals($dbHash, $uploadedHash)) {
                $matchedRow = $row;
            }
        }

        if ($matchedRow === null) {
            try {
                $tblExists = (bool) $db->query("
                    SELECT 1 FROM information_schema.tables
                    WHERE table_schema = 'public' AND table_name = 'document_export_variants'
                    LIMIT 1
                ")->fetchColumn();
                if ($tblExists) {
                    $vStmt = $db->prepare("
                        SELECT dev.variant_hash,
                               dv.id AS document_version_id,
                               dv.document_id,
                               dv.document_hash,
                               d.title,
                               d.doc_code,
                               d.submitted_at,
                               u.name AS owner_name,
                               u.email AS owner_email,
                               vc.code AS verification_code
                        FROM document_export_variants dev
                        JOIN document_versions dv ON dv.id = dev.document_version_id
                        JOIN documents d ON d.id = dv.document_id
                        JOIN users u ON u.id = d.owner_user_id
                        LEFT JOIN verification_codes vc ON vc.document_version_id = dv.id
                        WHERE d.status = 'SELESAI'
                          AND dv.is_final = TRUE
                          AND dev.variant_type = 'compressed'
                          AND LOWER(dev.variant_hash) = :vhash
                        ORDER BY dev.id DESC
                        LIMIT 1
                    ");
                    $vStmt->execute([':vhash' => $uploadedHash]);
                    $vRow = $vStmt->fetch();
                    if (is_array($vRow)) {
                        $varHash = strtolower(trim((string) ($vRow['variant_hash'] ?? '')));
                        if ($varHash !== '' && hash_equals($varHash, $uploadedHash)) {
                            $matchedRow = $vRow;
                        }
                    }
                }
            } catch (Throwable) {
                // Abaikan bila tabel varian belum tersedia
            }
        }

        if ($matchedRow === null) {
            return ['valid' => false];
        }

        return self::buildPublicVerificationPayload($db, $matchedRow);
    }

    /**
     * Catat hash varian resmi hasil kompresi lossless server Tandaku saat pengunduhan dokumen final.
     * Keamanan (CRIT-02): varian hasil 'merged' (berkas eksternal klien) dilarang dicatat.
     */
    public static function recordExportVariantByDocCode(
        string $docCode,
        string $variantHash,
        string $variantType = 'compressed',
        ?int $actorUserId = null
    ): void {
        if ($variantType !== 'compressed') {
            return;
        }
        $cleanHash = strtolower(trim($variantHash));
        if (preg_match('/^[a-f0-9]{64}$/', $cleanHash) !== 1) {
            return;
        }
        $db = Database::getConnection();
        if (!$db) {
            return;
        }

        try {
            $stmt = $db->prepare("
                SELECT d.id AS document_id, dv.id AS document_version_id
                FROM documents d
                JOIN document_versions dv ON dv.document_id = d.id
                WHERE d.doc_code = :code
                  AND d.status = 'SELESAI'
                  AND dv.is_final = TRUE
                ORDER BY dv.version_no DESC
                LIMIT 1
            ");
            $stmt->execute([':code' => $docCode]);
            $row = $stmt->fetch();
            if (!$row) {
                return;
            }

            $ins = $db->prepare("
                INSERT INTO document_export_variants (document_id, document_version_id, variant_hash, variant_type, created_by)
                VALUES (:doc_id, :ver_id, :vhash, 'compressed', :uid)
                ON CONFLICT (document_version_id, variant_hash) DO NOTHING
            ");
            $ins->execute([
                ':doc_id' => (int) $row['document_id'],
                ':ver_id' => (int) $row['document_version_id'],
                ':vhash'  => $cleanHash,
                ':uid'    => ($actorUserId !== null && $actorUserId > 0) ? $actorUserId : null,
            ]);
        } catch (Throwable) {
            // Jangan gagalkan unduhan jika pencatatan varian tidak tersedia
        }
    }

    /**
     * Verifikasi publik keaslian dokumen hanya berdasarkan kode verifikasi acak (verification_codes.code).
     * Keamanan (HIGH-02): tidak menerima doc_code berurutan untuk mencegah enumerasi PII publik.
     */
    public static function verifyPublicByCode(string $rawCode): array
    {
        $clean = strtoupper(trim($rawCode));
        if ($clean === '' || strlen($clean) > 64 || preg_match('/^[A-Z0-9\-]{6,64}$/', $clean) !== 1) {
            return ['valid' => false];
        }

        $db = Database::getConnection();
        if (!$db) {
            return ['valid' => false];
        }

        $stmt = $db->prepare("
            SELECT dv.id AS document_version_id,
                   dv.document_id,
                   dv.document_hash,
                   d.title,
                   d.doc_code,
                   d.submitted_at,
                   u.name AS owner_name,
                   u.email AS owner_email,
                   vc.code AS verification_code
            FROM document_versions dv
            JOIN documents d ON d.id = dv.document_id
            JOIN users u ON u.id = d.owner_user_id
            JOIN verification_codes vc ON vc.document_version_id = dv.id
            WHERE d.status = 'SELESAI'
              AND dv.is_final = TRUE
              AND dv.document_hash IS NOT NULL
              AND UPPER(vc.code) = :code
            ORDER BY dv.version_no DESC, dv.id DESC
            LIMIT 1
        ");
        $stmt->execute([
            ':code' => $clean,
        ]);

        $row = $stmt->fetch();
        if (!$row) {
            return ['valid' => false];
        }

        $vcUpper = strtoupper(trim((string) ($row['verification_code'] ?? '')));
        if ($vcUpper === '' || !hash_equals($clean, $vcUpper)) {
            return ['valid' => false];
        }

        return self::buildPublicVerificationPayload($db, $row);
    }

    /**
     * Samarkan alamat email pemilik untuk meminimalkan paparan PII di portal verifikasi publik.
     */
    private static function maskEmailForPublic(string $email): string
    {
        $trimmed = trim($email);
        if ($trimmed === '' || !str_contains($trimmed, '@')) {
            return '-';
        }
        [$local, $domain] = explode('@', $trimmed, 2);
        $len = strlen($local);
        if ($len <= 2) {
            $maskedLocal = substr($local, 0, 1) . '***';
        } else {
            $maskedLocal = substr($local, 0, 2) . str_repeat('*', max(3, min(6, $len - 3))) . substr($local, -1);
        }
        return $maskedLocal . '@' . $domain;
    }

    /**
     * Susun payload metadata dokumen sah dan daftar penandatangan untuk hasil verifikasi publik.
     */
    private static function buildPublicVerificationPayload(PDO $db, array $row): array
    {
        $docId = (int) ($row['document_id'] ?? 0);
        $dvId = (int) ($row['document_version_id'] ?? 0);

        $signerStmt = $db->prepare("
            SELECT ss.stage_name,
                   su.name AS signer_name,
                   sig.signed_at
            FROM signing_steps ss
            JOIN users su ON su.id = ss.assigned_user_id
            LEFT JOIN signatures sig
                   ON sig.signing_step_id = ss.id
                  AND sig.document_version_id = :dv_id
            WHERE ss.document_id = :doc_id
            ORDER BY ss.step_order ASC
        ");
        $signerStmt->execute([
            ':dv_id'  => $dvId,
            ':doc_id' => $docId,
        ]);

        $signers = [];
        foreach ($signerStmt->fetchAll() as $s) {
            $signedAtRaw = (string) ($s['signed_at'] ?? '');
            $hasSigned = $signedAtRaw !== '';
            $signedAtFmt = '-';
            if ($hasSigned) {
                $ts = strtotime($signedAtRaw);
                $signedAtFmt = $ts !== false ? date('d-m-Y, H:i', $ts) : '-';
            }

            $signers[] = [
                'name'      => (string) ($s['signer_name'] ?? ''),
                'stage'     => (string) ($s['stage_name'] ?? ''),
                'verified'  => $hasSigned,
                'signed_at' => $signedAtFmt,
            ];
        }

        $submittedRaw = (string) ($row['submitted_at'] ?? '');
        $submittedTs = $submittedRaw !== '' ? strtotime($submittedRaw) : false;
        $submittedFmt = $submittedTs !== false ? date('d-m-Y, H:i', $submittedTs) : '-';

        return [
            'valid'    => true,
            'document' => [
                'title'             => (string) ($row['title'] ?? ''),
                'doc_code'          => (string) ($row['doc_code'] ?? ''),
                'verification_code' => (string) ($row['verification_code'] ?? ''),
                'owner_name'        => (string) ($row['owner_name'] ?? ''),
                'owner_email'       => self::maskEmailForPublic((string) ($row['owner_email'] ?? '')),
                'submitted_at'      => $submittedFmt,
                'signers'           => $signers,
            ],
        ];
    }
}
