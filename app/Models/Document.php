<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use DateTimeImmutable;
use PDO;
use RuntimeException;
use Throwable;

class Document
{
    public const ALLOWED_PER_PAGE = [5, 10, 25, 50];
    public const ALLOWED_STATUSES = ['MENUNGGU TTD', 'PERLU REVISI', 'DIPROSES', 'SELESAI'];

    /**
     * Direktori penandatangan yang terpetakan ke akun PostgreSQL di tabel users.
     */
    public static function signersDirectory(): array
    {
        return [
            [
                'id'            => '1',
                'stage'         => 'Dosen Pembimbing',
                'name'          => 'Dr. Bambang Sutrisno, M.T.',
                'role'          => 'Dosen Pembimbing / Koordinator Prodi',
                'email'         => 'dosen@stu.pnj.ac.id',
                'nip'           => '197805122003121002',
                'id_label'      => 'NIP',
                'required_role' => 'dosen',
            ],
            [
                'id'            => '2',
                'stage'         => 'Dosen Pengampu',
                'name'          => 'Iwan Sonjaya, S.T., M.T.',
                'role'          => 'Dosen Pengampu',
                'email'         => 'iwan.sonjaya@stu.pnj.ac.id',
                'nip'           => '198103192006041001',
                'id_label'      => 'NIP',
                'required_role' => 'dosen',
            ],
            [
                'id'            => '3',
                'stage'         => 'Koordinator Prodi',
                'name'          => 'Budi Santoso, S.T., M.Kom.',
                'role'          => 'Koordinator Prodi Teknik Informatika',
                'email'         => 'budi.santoso@stu.pnj.ac.id',
                'nip'           => '198309142008121003',
                'id_label'      => 'NIP',
                'required_role' => 'dosen',
            ],
            [
                'id'            => '4',
                'stage'         => 'Pengesahan Kajur',
                'name'          => 'Dr. Eng. Rusmadi, S.T., M.T.',
                'role'          => 'Ketua Jurusan TIK',
                'email'         => 'rusmadi@stu.pnj.ac.id',
                'nip'           => '197511082001121001',
                'id_label'      => 'NIP',
                'required_role' => 'dosen',
            ],
            [
                'id'            => '5',
                'stage'         => 'Ketua Himpunan',
                'name'          => 'Ahmad Fauzi (Ketua Himpunan)',
                'role'          => 'Ketua Himpunan Mahasiswa TIK',
                'email'         => 'kahim@stu.pnj.ac.id',
                'nip'           => '2207411015',
                'id_label'      => 'NIM',
                'required_role' => 'mahasiswa_berpangkat',
            ],
        ];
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

        if ($role === 'admin_jurusan') {
            $stmt = $db->query("
                SELECT d.*, u.name AS owner_name, u.email AS owner_email, u.role AS owner_role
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

        $stmt = $db->prepare("
            SELECT DISTINCT d.*, u.name AS owner_name, u.email AS owner_email, u.role AS owner_role
            FROM documents d
            JOIN users u ON u.id = d.owner_user_id
            JOIN signing_steps ss ON ss.document_id = d.id AND ss.assigned_user_id = :assigned_uid
            WHERE d.owner_user_id <> :owner_uid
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
     * Ambil antrean dokumen tertunda untuk pemantauan Admin Jurusan (metadata saja).
     */
    public static function adminPendingQueue(): array
    {
        $db = Database::getConnection();
        if (!$db) {
            return [];
        }

        $stmt = $db->query("
            SELECT d.*, u.name AS owner_name, u.email AS owner_email, u.role AS owner_role
            FROM documents d
            JOIN users u ON u.id = d.owner_user_id
            WHERE d.status IN ('MENUNGGU TTD', 'DIPROSES')
            ORDER BY d.submitted_at ASC, d.id ASC
        ");
        $docs = self::hydrateDocumentRows($db, $stmt->fetchAll(), 'admin_jurusan', '', 0);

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
     * Ambil metrik & log audit nyata dari PostgreSQL untuk Dashboard Admin Jurusan.
     */
    public static function auditDashboardData(): array
    {
        $db = Database::getConnection();
        if (!$db) {
            return [
                'summary' => [
                    'total_documents'  => '0',
                    'average_duration' => '0 Hari',
                    'stuck_documents'  => '0 Berkas',
                ],
                'stage_durations' => [],
                'audit_logs'      => [],
            ];
        }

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
        $avgLabel = number_format($avgDays, 1, ',', '.') . ' Hari';

        $stageRows = $db->query("
            SELECT
                ss.stage_name,
                COALESCE(AVG(EXTRACT(EPOCH FROM (COALESCE(ss.acted_at, CURRENT_TIMESTAMP) - d.submitted_at)) / 86400.0), 0) AS avg_days,
                COUNT(*) AS total_steps
            FROM signing_steps ss
            JOIN documents d ON d.id = ss.document_id
            GROUP BY ss.stage_name
            ORDER BY avg_days DESC
            LIMIT 5
        ")->fetchAll();

        $stageDurations = [];
        $palette = [
            ['#D97706', '#92400E'],
            ['#5E4AE3', '#4338CA'],
            ['#10B981', '#166534'],
            ['#0284C7', '#075985'],
            ['#64748B', '#334155'],
        ];
        foreach ($stageRows as $idx => $sr) {
            $days = max(0.0, (float) ($sr['avg_days'] ?? 0));
            $pct = $days > 0 ? min(100, max(12, (int) round(($days / 4.0) * 100))) : 10;
            [$barColor, $textColor] = $palette[$idx % count($palette)];
            $stageDurations[] = [
                'stage'      => (string) $sr['stage_name'],
                'duration'   => number_format($days, 1, ',', '.') . ' Hari',
                'percentage' => $pct,
                'color'      => $barColor,
                'text_color' => $textColor,
            ];
        }

        $logRows = $db->query("
            SELECT log_code, actor_name, actor_role, activity, prev_hash, chain_hash, status,
                   TO_CHAR(created_at AT TIME ZONE 'Asia/Jakarta', 'YYYY-MM-DD | HH24:MI') AS formatted_ts
            FROM audit_logs
            ORDER BY id DESC
            LIMIT 50
        ")->fetchAll();

        $auditLogs = [];
        foreach ($logRows as $lr) {
            $prevShort = !empty($lr['prev_hash']) ? substr((string) $lr['prev_hash'], 0, 6) . '...' : 'genesis';
            $chainShort = !empty($lr['chain_hash']) ? substr((string) $lr['chain_hash'], 0, 12) : '-';
            $statusUpper = strtoupper((string) ($lr['status'] ?? 'VALID'));
            $statusType = match ($statusUpper) {
                'PERLU REVISI', 'WARNING' => 'warning',
                'DIPROSES'                => 'processing',
                default                   => 'success',
            };
            $auditLogs[] = [
                'log_id'      => (string) $lr['log_code'],
                'timestamp'   => (string) ($lr['formatted_ts'] ?? date('Y-m-d | H:i')),
                'user_name'   => (string) $lr['actor_name'],
                'user_role'   => (string) $lr['actor_role'],
                'activity'    => (string) $lr['activity'],
                'chain_hash'  => $prevShort . ' -> ' . $chainShort,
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
            'stage_durations' => $stageDurations,
            'audit_logs'      => $auditLogs,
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

        $signers = $payload['signers'] ?? ['1'];
        if (!is_array($signers) || empty($signers)) {
            $signers = ['1'];
        }

        $resolvedSigners = self::resolveSignerUsers($db, $signers, $ownerId, $email);
        if (empty($resolvedSigners)) {
            throw new RuntimeException('Penandatangan tujuan tidak ditemukan di basis data atau menunjuk diri sendiri.');
        }

        $title = (string) ($payload['title'] ?? 'Dokumen Pengajuan');
        $sizeLabel = (string) ($payload['size'] ?? '100 KB');
        $category = (string) ($payload['category'] ?? 'Administrasi Akademik');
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
            if ($explicitId !== '') {
                $docCode = $explicitId;
            } else {
                $nextNum = (int) $db->query("SELECT COALESCE(MAX(id), 0) + 1 FROM documents")->fetchColumn();
                $year = date('Y');
                do {
                    $docCode = sprintf('DOC-%s-%05d', $year, $nextNum);
                    $chk = $db->prepare("SELECT 1 FROM documents WHERE doc_code = :code LIMIT 1");
                    $chk->execute([':code' => $docCode]);
                    $exists = (bool) $chk->fetchColumn();
                    if ($exists) {
                        $nextNum++;
                    }
                } while ($exists);
            }

            $docStmt = $db->prepare("
                INSERT INTO documents (doc_code, title, category, owner_user_id, department, status, current_step_order, sla_label)
                VALUES (:doc_code, :title, :category, :owner_user_id, :department, 'MENUNGGU TTD', 1, '3 Hari')
                RETURNING id
            ");
            $docStmt->execute([
                ':doc_code'      => $docCode,
                ':title'         => $title,
                ':category'      => $category,
                ':owner_user_id' => $ownerId,
                ':department'    => 'Jurusan Teknik Informatika & Komputer PNJ',
            ]);
            $documentDbId = (int) $docStmt->fetchColumn();

            $verStmt = $db->prepare("
                INSERT INTO document_versions (document_id, version_no, file_name, stored_upload_file, size_label, is_final)
                VALUES (:document_id, 1, :file_name, :stored_upload_file, :size_label, FALSE)
            ");
            $verStmt->execute([
                ':document_id'        => $documentDbId,
                ':file_name'          => $fileName,
                ':stored_upload_file' => $storedFile !== '' ? $storedFile : null,
                ':size_label'         => $sizeLabel,
            ]);

            $stepStmt = $db->prepare("
                INSERT INTO signing_steps (document_id, step_order, stage_name, required_role, required_position, assigned_user_id, status, note)
                VALUES (:document_id, :step_order, :stage_name, :required_role, :required_position, :assigned_user_id, :status, :note)
            ");

            foreach ($resolvedSigners as $idx => $sUser) {
                $stepOrder = $idx + 1;
                $isFirst = ($idx === 0);
                $stepStmt->execute([
                    ':document_id'       => $documentDbId,
                    ':step_order'        => $stepOrder,
                    ':stage_name'        => $sUser['stage_name'],
                    ':required_role'     => $sUser['required_role'],
                    ':required_position' => $sUser['stage_name'],
                    ':assigned_user_id'  => $sUser['user_id'],
                    ':status'            => $isFirst ? 'active' : 'pending',
                    ':note'              => $isFirst ? 'Menunggu TTD' : 'Belum dimulai',
                ]);
            }

            $roleDisplay = self::humanRoleLabel($role);
            self::appendAuditLog(
                $db,
                $ownerId,
                $name,
                $roleDisplay,
                $documentDbId,
                "Pengajuan Dokumen Baru ({$docCode}: {$title})",
                hash('sha256', $docCode . '|' . $title . '|' . $ownerId),
                'VALID'
            );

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
            $revLockStmt = $db->prepare("
                SELECT rn.id, rn.document_id, rn.status, d.owner_user_id
                FROM revision_notes rn
                JOIN documents d ON d.id = rn.document_id
                WHERE rn.rev_code = :rev_code
                FOR UPDATE OF rn, d
            ");
            $revLockStmt->execute([':rev_code' => $revId]);
            $revRow = $revLockStmt->fetch();
            if (!$revRow || (int) $revRow['owner_user_id'] !== $ownerId || ($revRow['status'] ?? '') !== 'perlu_revisi') {
                throw new RuntimeException('Catatan revisi tidak valid atau sudah diselesaikan.');
            }
            $docDbId = (int) $revRow['document_id'];

            $verCheck = $db->prepare("SELECT COALESCE(MAX(version_no), 1) + 1 FROM document_versions WHERE document_id = :doc_id");
            $verCheck->execute([':doc_id' => $docDbId]);
            $nextVerNo = max($targetVersionNo, (int) $verCheck->fetchColumn());

            $verStmt = $db->prepare("
                INSERT INTO document_versions (document_id, version_no, file_name, stored_upload_file, size_label, is_final)
                VALUES (:document_id, :version_no, :file_name, :stored_upload_file, :size_label, FALSE)
                RETURNING id
            ");
            $verStmt->execute([
                ':document_id'        => $docDbId,
                ':version_no'         => $nextVerNo,
                ':file_name'          => $fileName,
                ':stored_upload_file' => $storedFile !== '' ? $storedFile : null,
                ':size_label'         => $sizeLabel,
            ]);
            $newVerId = (int) $verStmt->fetchColumn();

            $updRev = $db->prepare("
                UPDATE revision_notes
                SET status = 'selesai',
                    student_note = :student_note,
                    submitted_version_id = :ver_id,
                    resolved_at = CURRENT_TIMESTAMP
                WHERE id = :rn_id
            ");
            $updRev->execute([
                ':student_note' => $studentNote,
                ':ver_id'       => $newVerId,
                ':rn_id'        => (int) $revRow['id'],
            ]);

            $updSteps = $db->prepare("
                UPDATE signing_steps
                SET status = 'active',
                    note = 'Menunggu verifikasi ulang',
                    updated_at = CURRENT_TIMESTAMP
                WHERE document_id = :doc_id AND status = 'revision'
            ");
            $updSteps->execute([':doc_id' => $docDbId]);

            $updDoc = $db->prepare("
                UPDATE documents
                SET status = 'MENUNGGU TTD',
                    updated_at = CURRENT_TIMESTAMP
                WHERE id = :doc_id
            ");
            $updDoc->execute([':doc_id' => $docDbId]);

            self::appendAuditLog(
                $db,
                $ownerId,
                (string) ($user['name'] ?? 'Pengguna'),
                self::humanRoleLabel((string) ($user['role'] ?? 'mahasiswa')),
                $docDbId,
                "Unggah Revisi Berkas ({$docCode} v{$nextVerNo})",
                hash('sha256', $revId . '|' . $fileName . '|' . $nextVerNo),
                'VALID'
            );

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
            WHERE s.document_id = :doc_id AND s.signature_image IS NOT NULL AND s.place_page IS NOT NULL
            ORDER BY s.signing_step_id, s.signed_at DESC
        ");
        $stmt->execute([':doc_id' => $docDbId]);
        $rows = $stmt->fetchAll();
        usort($rows, static fn(array $a, array $b): int => (int) $a['step_order'] <=> (int) $b['step_order']);

        $stamps = [];
        foreach ($rows as $row) {
            $png = self::decodePngDataUri((string) $row['signature_image']);
            if ($png === null) {
                continue;
            }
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
            SELECT step_order FROM signing_steps
            WHERE document_id = :doc_id AND assigned_user_id = :uid AND status = 'active'
            ORDER BY step_order ASC
            LIMIT 1
        ");
        $activeStmt->execute([':doc_id' => $docDbId, ':uid' => $signerId]);
        $activeOrder = $activeStmt->fetchColumn();
        if ($activeOrder === false) {
            return true;
        }

        $nextStmt = $db->prepare("
            SELECT 1 FROM signing_steps
            WHERE document_id = :doc_id AND step_order > :step_order
            LIMIT 1
        ");
        $nextStmt->execute([':doc_id' => $docDbId, ':step_order' => (int) $activeOrder]);
        return !(bool) $nextStmt->fetchColumn();
    }

    /**
     * Catat pengesahan tanda tangan di PostgreSQL. Jika tahap terakhir, simpan hash chain, .enc, kode verifikasi, & log audit secara atomik.
     */
    public static function recordSignature(array $user, array $doc, array $cryptoMeta = [], array $placement = []): array
    {
        $db = Database::getConnection();
        if (!$db) {
            throw new RuntimeException('Koneksi basis data PostgreSQL tidak tersedia.');
        }

        $signerId = self::resolveUserId($db, $user);
        $docCode = (string) ($doc['id'] ?? '');
        if ($signerId <= 0 || $docCode === '') {
            throw new RuntimeException('Identitas penandatangan atau dokumen tidak valid.');
        }

        $db->beginTransaction();
        try {
            $docStmt = $db->prepare("SELECT * FROM documents WHERE doc_code = :code FOR UPDATE");
            $docStmt->execute([':code' => $docCode]);
            $docRow = $docStmt->fetch();
            if (!$docRow || (int) $docRow['owner_user_id'] === $signerId || ($docRow['status'] ?? '') !== 'MENUNGGU TTD') {
                throw new RuntimeException('Dokumen tidak tersedia untuk disahkan.');
            }
            $docDbId = (int) $docRow['id'];

            $stepStmt = $db->prepare("
                SELECT * FROM signing_steps
                WHERE document_id = :doc_id AND assigned_user_id = :uid AND status = 'active'
                ORDER BY step_order ASC
                LIMIT 1
                FOR UPDATE
            ");
            $stepStmt->execute([':doc_id' => $docDbId, ':uid' => $signerId]);
            $activeStep = $stepStmt->fetch();
            if (!$activeStep) {
                throw new RuntimeException('Anda bukan penandatangan tahap aktif pada dokumen ini.');
            }

            $verStmt = $db->prepare("
                SELECT id, version_no FROM document_versions
                WHERE document_id = :doc_id
                ORDER BY version_no DESC
                LIMIT 1
                FOR UPDATE
            ");
            $verStmt->execute([':doc_id' => $docDbId]);
            $latestVer = $verStmt->fetch();
            if (!$latestVer) {
                throw new RuntimeException('Versi berkas PDF dokumen tidak ditemukan.');
            }
            $latestVerId = (int) $latestVer['id'];

            $completeStepStmt = $db->prepare("
                UPDATE signing_steps
                SET status = 'completed',
                    note = :note,
                    acted_at = CURRENT_TIMESTAMP,
                    updated_at = CURRENT_TIMESTAMP
                WHERE id = :step_id
            ");
            $completeStepStmt->execute([
                ':note'    => empty($cryptoMeta) ? 'Disahkan tahap ini' : 'Disahkan final',
                ':step_id' => (int) $activeStep['id'],
            ]);

            $sigIns = $db->prepare("
                INSERT INTO signatures (document_id, document_version_id, signing_step_id, signer_user_id, signature_image, place_page, place_x, place_y, place_w)
                VALUES (:doc_id, :ver_id, :step_id, :signer_id, :sig_image, :place_page, :place_x, :place_y, :place_w)
                ON CONFLICT (signing_step_id, document_version_id) DO NOTHING
            ");
            $sigIns->execute([
                ':doc_id'     => $docDbId,
                ':ver_id'     => $latestVerId,
                ':step_id'    => (int) $activeStep['id'],
                ':signer_id'  => $signerId,
                ':sig_image'  => isset($placement['image']) && is_string($placement['image']) ? $placement['image'] : null,
                ':place_page' => isset($placement['page']) ? (int) $placement['page'] : null,
                ':place_x'    => isset($placement['x']) ? round((float) $placement['x'], 6) : null,
                ':place_y'    => isset($placement['y']) ? round((float) $placement['y'], 6) : null,
                ':place_w'    => isset($placement['w']) ? round((float) $placement['w'], 6) : null,
            ]);

            $nextStepStmt = $db->prepare("
                SELECT id, step_order FROM signing_steps
                WHERE document_id = :doc_id AND step_order > :current_order
                ORDER BY step_order ASC
                LIMIT 1
                FOR UPDATE
            ");
            $nextStepStmt->execute([
                ':doc_id'        => $docDbId,
                ':current_order' => (int) $activeStep['step_order'],
            ]);
            $nextStep = $nextStepStmt->fetch();

            $signerName = (string) ($user['name'] ?? 'Penandatangan');
            $signerStage = (string) ($activeStep['stage_name'] ?? 'Penandatangan');

            if ($nextStep) {
                $db->prepare("
                    UPDATE signing_steps
                    SET status = 'active',
                        note = 'Menunggu TTD',
                        updated_at = CURRENT_TIMESTAMP
                    WHERE id = :next_id
                ")->execute([':next_id' => (int) $nextStep['id']]);

                $db->prepare("
                    UPDATE documents
                    SET current_step_order = :step_order,
                        status = 'MENUNGGU TTD',
                        updated_at = CURRENT_TIMESTAMP
                    WHERE id = :doc_id
                ")->execute([
                    ':step_order' => (int) $nextStep['step_order'],
                    ':doc_id'     => $docDbId,
                ]);

                self::appendAuditLog(
                    $db,
                    $signerId,
                    $signerName,
                    $signerStage,
                    $docDbId,
                    "Pengesahan Tahap {$signerStage} ({$docCode})",
                    hash('sha256', $docCode . '|step|' . $activeStep['step_order'] . '|' . $signerId),
                    'VALID'
                );
            } else {
                $docHash = (string) ($cryptoMeta['document_hash'] ?? '');
                $encFile = (string) ($cryptoMeta['encrypted_file'] ?? '');
                $encKey = (string) ($cryptoMeta['encrypted_key'] ?? '');
                $iv = (string) ($cryptoMeta['iv'] ?? '');
                $authTag = (string) ($cryptoMeta['auth_tag'] ?? '');
                $pageCount = max(1, (int) ($cryptoMeta['page_count'] ?? 1));
                $verCode = (string) ($cryptoMeta['verification_code'] ?? '');
                $pages = is_array($cryptoMeta['pages'] ?? null) ? $cryptoMeta['pages'] : [];

                if ($docHash === '' || $encFile === '' || $encKey === '' || $iv === '' || $authTag === '') {
                    throw new RuntimeException('Metadata finalisasi kriptografis tidak lengkap.');
                }

                $updVer = $db->prepare("
                    UPDATE document_versions
                    SET document_hash = :doc_hash,
                        page_count = :page_count,
                        encrypted_file = :enc_file,
                        encrypted_key = :enc_key,
                        iv = :iv,
                        auth_tag = :auth_tag,
                        is_final = TRUE
                    WHERE id = :ver_id
                ");
                $updVer->execute([
                    ':doc_hash'   => $docHash,
                    ':page_count' => $pageCount,
                    ':enc_file'   => $encFile,
                    ':enc_key'    => $encKey,
                    ':iv'         => $iv,
                    ':auth_tag'   => $authTag,
                    ':ver_id'     => $latestVerId,
                ]);

                $pageStmt = $db->prepare("
                    INSERT INTO document_page_hashes (document_version_id, page_no, page_hash, chain_hash, domain_prefix)
                    VALUES (:ver_id, :page_no, :page_hash, :chain_hash, 'TANDAKU-PAGE-v1')
                ");
                foreach ($pages as $p) {
                    $pageStmt->execute([
                        ':ver_id'     => $latestVerId,
                        ':page_no'    => (int) ($p['page_no'] ?? 1),
                        ':page_hash'  => (string) ($p['page_hash'] ?? $docHash),
                        ':chain_hash' => (string) ($p['chain_hash'] ?? $docHash),
                    ]);
                }

                if ($verCode !== '') {
                    $vcStmt = $db->prepare("
                        INSERT INTO verification_codes (document_id, document_version_id, code)
                        VALUES (:doc_id, :ver_id, :code)
                        ON CONFLICT (code) DO NOTHING
                    ");
                    $vcStmt->execute([
                        ':doc_id' => $docDbId,
                        ':ver_id' => $latestVerId,
                        ':code'   => $verCode,
                    ]);
                }

                $db->prepare("
                    UPDATE documents
                    SET status = 'SELESAI',
                        completed_at = CURRENT_TIMESTAMP,
                        updated_at = CURRENT_TIMESTAMP
                    WHERE id = :doc_id
                ")->execute([':doc_id' => $docDbId]);

                self::appendAuditLog(
                    $db,
                    $signerId,
                    $signerName,
                    $signerStage,
                    $docDbId,
                    "Finalisasi Kriptografi & TTD Dokumen ({$docCode})",
                    $docHash,
                    'VALID',
                    (string) ($cryptoMeta['audit_log_id'] ?? '')
                );
            }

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
            $docStmt = $db->prepare("SELECT * FROM documents WHERE doc_code = :code FOR UPDATE");
            $docStmt->execute([':code' => $docCode]);
            $docRow = $docStmt->fetch();
            if (!$docRow || (int) $docRow['owner_user_id'] === $reviewerId || ($docRow['status'] ?? '') !== 'MENUNGGU TTD') {
                throw new RuntimeException('Dokumen tidak sedang berada dalam tahap aktif untuk diminta revisi.');
            }
            $docDbId = (int) $docRow['id'];

            $stepStmt = $db->prepare("
                SELECT * FROM signing_steps
                WHERE document_id = :doc_id AND assigned_user_id = :uid AND status = 'active'
                ORDER BY step_order ASC
                LIMIT 1
                FOR UPDATE
            ");
            $stepStmt->execute([':doc_id' => $docDbId, ':uid' => $reviewerId]);
            $activeStep = $stepStmt->fetch();
            if (!$activeStep) {
                throw new RuntimeException('Hanya penandatangan tahap aktif yang dapat meminta revisi.');
            }

            $maxVerStmt = $db->prepare("SELECT COALESCE(MAX(version_no), 1) FROM document_versions WHERE document_id = :doc_id");
            $maxVerStmt->execute([':doc_id' => $docDbId]);
            $targetVerNo = ((int) $maxVerStmt->fetchColumn()) + 1;

            $explicitRevId = isset($payload['rev_id']) && is_string($payload['rev_id']) ? trim($payload['rev_id']) : '';
            if ($explicitRevId !== '') {
                $revCode = $explicitRevId;
            } else {
                $nextRn = (int) $db->query("SELECT COALESCE(MAX(id), 0) + 1 FROM revision_notes")->fetchColumn();
                do {
                    $revCode = sprintf('REV-%04d', 8800 + $nextRn);
                    $chk = $db->prepare("SELECT 1 FROM revision_notes WHERE rev_code = :code LIMIT 1");
                    $chk->execute([':code' => $revCode]);
                    $exists = (bool) $chk->fetchColumn();
                    if ($exists) {
                        $nextRn++;
                    }
                } while ($exists);
            }

            $insRn = $db->prepare("
                INSERT INTO revision_notes (rev_code, document_id, reviewer_user_id, target_version_no, title, summary, status)
                VALUES (:rev_code, :doc_id, :rev_uid, :target_ver, :title, :summary, 'perlu_revisi')
            ");
            $insRn->execute([
                ':rev_code'   => $revCode,
                ':doc_id'     => $docDbId,
                ':rev_uid'    => $reviewerId,
                ':target_ver' => $targetVerNo,
                ':title'      => $revTitle,
                ':summary'    => $revComment,
            ]);

            $db->prepare("
                UPDATE signing_steps
                SET status = 'revision',
                    note = 'Perlu revisi',
                    acted_at = CURRENT_TIMESTAMP,
                    updated_at = CURRENT_TIMESTAMP
                WHERE id = :step_id
            ")->execute([':step_id' => (int) $activeStep['id']]);

            $db->prepare("
                UPDATE documents
                SET status = 'PERLU REVISI',
                    updated_at = CURRENT_TIMESTAMP
                WHERE id = :doc_id
            ")->execute([':doc_id' => $docDbId]);

            self::appendAuditLog(
                $db,
                $reviewerId,
                (string) ($user['name'] ?? 'Peninjau'),
                (string) ($activeStep['stage_name'] ?? 'Peninjau'),
                $docDbId,
                "Catatan Perbaikan Dokumen ({$revCode} - {$docCode})",
                hash('sha256', $revCode . '|' . $docCode . '|' . $revTitle),
                'PERLU REVISI'
            );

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
        string $dateField = 'submitted_iso'
    ): array {
        $statusFilter = strtoupper(self::scalarString($query['status'] ?? ''));
        if (!in_array($statusFilter, self::ALLOWED_STATUSES, true)) {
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
            if ($statusFilter !== '' && strtoupper((string) ($doc['status'] ?? '')) !== $statusFilter) {
                return false;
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
        usort($filtered, static function (array $a, array $b) use ($sort, $prioritizeWaiting, $useSignedField): int {
            if ($prioritizeWaiting) {
                $waitA = (!empty($a['is_active_signer']) && strtoupper((string) ($a['status'] ?? '')) === 'MENUNGGU TTD') ? 0 : 1;
                $waitB = (!empty($b['is_active_signer']) && strtoupper((string) ($b['status'] ?? '')) === 'MENUNGGU TTD') ? 0 : 1;
                if ($waitA !== $waitB) {
                    return $waitA <=> $waitB;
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

        $rawPerPage = $query['per_page'] ?? 10;
        $requestedPerPage = is_scalar($rawPerPage) ? (int) $rawPerPage : 10;
        $perPage = in_array($requestedPerPage, self::ALLOWED_PER_PAGE, true) ? $requestedPerPage : 10;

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
                'per_options' => self::ALLOWED_PER_PAGE,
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
        }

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

            $steps = [
                [
                    'number' => 1,
                    'name'   => 'Diajukan',
                    'actor'  => self::humanRoleLabel($ownerRole),
                    'note'   => 'Diajukan',
                    'date'   => $submittedDatetime,
                    'status' => 'completed',
                ],
            ];
            $signerEmails = [];
            $currentStage = 'Pengesahan';
            $currentSigner = $ownerName;
            $isActiveSigner = false;
            $isFinalStep = false;

            $rawSteps = $stepsByDoc[$dbId] ?? [];
            $totalSigningSteps = count($rawSteps);
            foreach ($rawSteps as $idx => $st) {
                $sEmail = strtolower(trim((string) ($st['assigned_email'] ?? '')));
                if ($sEmail !== '' && !in_array($sEmail, $signerEmails, true)) {
                    $signerEmails[] = $sEmail;
                }
                $stStatus = (string) ($st['status'] ?? 'pending');
                $steps[] = [
                    'number' => $idx + 2,
                    'name'   => (string) $st['stage_name'],
                    'actor'  => (string) $st['assigned_name'],
                    'note'   => (string) ($st['note'] ?? ''),
                    'date'   => !empty($st['acted_display']) ? (string) $st['acted_display'] : ($stStatus === 'active' ? 'Menunggu TTD' : 'Belum dimulai'),
                    'status' => $stStatus,
                ];
                if ($stStatus === 'active' || $stStatus === 'revision') {
                    $currentStage = (string) $st['stage_name'];
                    $currentSigner = (string) $st['assigned_name'];
                    if ($stStatus === 'active' && $viewerUserId > 0 && (int) $st['assigned_user_id'] === $viewerUserId && $ownerUserId !== $viewerUserId) {
                        $isActiveSigner = true;
                        $isFinalStep = ($idx === ($totalSigningSteps - 1));
                    }
                }
            }

            if ($status === 'SELESAI' && !empty($rawSteps)) {
                $lastStep = end($rawSteps);
                $currentStage = (string) ($lastStep['stage_name'] ?? 'Selesai');
                $currentSigner = 'Tahap akhir disahkan';
            }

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

            if ($viewerRole === 'admin_jurusan') {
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

            $results[] = [
                'db_id'             => $dbId,
                'id'                => $docCode,
                'title'             => (string) $row['title'],
                'version'           => $versionText,
                'file_format'       => 'PDF (' . $versionText . ')',
                'category'          => (string) $row['category'],
                'owner'             => $ownerName,
                'author'            => $ownerName,
                'owner_email'       => $ownerEmail,
                'owner_role'        => $ownerRole,
                'signer_emails'     => $signerEmails,
                'department'        => (string) $row['department'],
                'submitted_at'      => $submittedDisplay,
                'submitted_iso'     => $submittedIso,
                'signed_at'         => $signedAtDisplay,
                'signed_iso'        => $signedAtIso,
                'duration'          => $durationLabel,
                'sla'               => (string) ($row['sla_label'] ?? '3 Hari'),
                'stage'             => $currentStage,
                'signer'            => $currentSigner,
                'status'            => $status,
                'is_active_signer'  => $isActiveSigner,
                'is_final_step'     => $isFinalStep,
                'action_label'      => $actionLabel,
                'action_url'        => $actionUrl,
                'steps'             => $steps,
                'revisions'         => $revisionsTimeline,
                'files'             => $files,
                'document_hash'     => (string) ($latestVer['document_hash'] ?? ''),
                'encrypted_file'    => (string) ($latestVer['encrypted_file'] ?? ''),
                'encrypted_key'     => (string) ($latestVer['encrypted_key'] ?? ''),
                'iv'                => (string) ($latestVer['iv'] ?? ''),
                'auth_tag'          => (string) ($latestVer['auth_tag'] ?? ''),
                'verification_code' => (string) ($latestVer['verification_code'] ?? ''),
            ];
        }

        return $results;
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
            $byId[$entry['id']] = $entry;
        }

        $resolved = [];
        $seenUserIds = [];

        foreach ($signerInputs as $rawSigner) {
            $key = trim((string) $rawSigner);
            if ($key === '') {
                continue;
            }
            if (isset($byId[$key])) {
                $dir = $byId[$key];
                $stmt = $db->prepare("SELECT id, name, email, role FROM users WHERE LOWER(email) = :email LIMIT 1");
                $stmt->execute([':email' => strtolower($dir['email'])]);
                $uRow = $stmt->fetch();
                if ($uRow && (int) $uRow['id'] !== $ownerId && !in_array((int) $uRow['id'], $seenUserIds, true)) {
                    $seenUserIds[] = (int) $uRow['id'];
                    $resolved[] = [
                        'user_id'       => (int) $uRow['id'],
                        'stage_name'    => $dir['stage'],
                        'required_role' => in_array((string) $uRow['role'], ['dosen', 'mahasiswa_berpangkat'], true) ? (string) $uRow['role'] : $dir['required_role'],
                    ];
                }
            }
        }

        return $resolved;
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
        $prevHash = $db->query("SELECT chain_hash FROM audit_logs ORDER BY id DESC LIMIT 1")->fetchColumn();
        $prevHex = is_string($prevHash) && $prevHash !== '' ? $prevHash : str_repeat('0', 64);
        $chainHash = hash('sha256', $prevHex . '|' . $activity . '|' . $payloadHash);

        $logCode = $explicitLogCode !== '' ? $explicitLogCode : ('LOG-' . random_int(10000, 99999));
        $chk = $db->prepare("SELECT 1 FROM audit_logs WHERE log_code = :code LIMIT 1");
        while (true) {
            $chk->execute([':code' => $logCode]);
            if (!$chk->fetchColumn()) {
                break;
            }
            $logCode = 'LOG-' . random_int(10000, 99999);
        }

        $ins = $db->prepare("
            INSERT INTO audit_logs (log_code, actor_user_id, actor_name, actor_role, document_id, activity, prev_hash, chain_hash, status)
            VALUES (:log_code, :actor_uid, :actor_name, :actor_role, :doc_id, :activity, :prev_hash, :chain_hash, :status)
        ");
        $ins->execute([
            ':log_code'   => $logCode,
            ':actor_uid'  => $actorUserId,
            ':actor_name' => $actorName,
            ':actor_role' => $actorRole,
            ':doc_id'     => $documentDbId,
            ':activity'   => $activity,
            ':prev_hash'  => $prevHex,
            ':chain_hash' => $chainHash,
            ':status'     => $status,
        ]);
    }

    private static function humanRoleLabel(string $role): string
    {
        return match ($role) {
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
}
