<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use DateTimeImmutable;
use DateTimeZone;
use PDO;
use Throwable;

class Notification
{
    private const ALLOWED_TYPES = [
        'info',
        'success',
        'warning',
        'danger',
        'revision',
        'signing',
        'security',
    ];

    /**
     * Ambil daftar notifikasi milik pengguna tertentu (urut terbaru).
     */
    public static function forUser(int $userId, int $limit = 50): array
    {
        if ($userId <= 0) {
            return [];
        }

        $db = Database::getConnection();
        if (!$db) {
            return [];
        }

        $safeLimit = max(1, min(200, $limit));

        try {
            $stmt = $db->prepare("
                SELECT
                    n.id,
                    n.user_id,
                    n.document_id,
                    n.rev_code,
                    n.type,
                    n.title,
                    n.message,
                    n.target_url,
                    n.is_read,
                    n.created_at,
                    d.doc_code,
                    d.title AS document_title
                FROM notifications n
                LEFT JOIN documents d ON d.id = n.document_id
                WHERE n.user_id = :user_id
                  AND NOT (n.type = 'signing' AND n.document_id IS NOT NULL AND d.admin_verified_at IS NULL)
                ORDER BY n.is_read ASC, n.created_at DESC, n.id DESC
                LIMIT :limit
            ");
            $stmt->bindValue(':user_id', $userId, PDO::PARAM_INT);
            $stmt->bindValue(':limit', $safeLimit, PDO::PARAM_INT);
            $stmt->execute();

            $rows = $stmt->fetchAll();
            if (!is_array($rows)) {
                return [];
            }

            return array_map([self::class, 'hydrateRow'], $rows);
        } catch (Throwable) {
            return [];
        }
    }

    /**
     * Hitung jumlah notifikasi belum dibaca milik pengguna.
     */
    public static function countUnread(int $userId): int
    {
        if ($userId <= 0) {
            return 0;
        }

        $db = Database::getConnection();
        if (!$db) {
            return 0;
        }

        try {
            $stmt = $db->prepare("
                SELECT COUNT(*)
                FROM notifications n
                LEFT JOIN documents d ON d.id = n.document_id
                WHERE n.user_id = :user_id
                  AND n.is_read = FALSE
                  AND NOT (n.type = 'signing' AND n.document_id IS NOT NULL AND d.admin_verified_at IS NULL)
            ");
            $stmt->execute([':user_id' => $userId]);
            return max(0, (int) $stmt->fetchColumn());
        } catch (Throwable) {
            return 0;
        }
    }

    /**
     * Ambil satu notifikasi milik pengguna tertentu dengan penegakan kepemilikan user_id.
     */
    public static function findForUser(int $notificationId, int $userId): ?array
    {
        if ($notificationId <= 0 || $userId <= 0) {
            return null;
        }

        $db = Database::getConnection();
        if (!$db) {
            return null;
        }

        try {
            $stmt = $db->prepare("
                SELECT
                    n.id,
                    n.user_id,
                    n.document_id,
                    n.rev_code,
                    n.type,
                    n.title,
                    n.message,
                    n.target_url,
                    n.is_read,
                    n.created_at,
                    d.doc_code,
                    d.title AS document_title
                FROM notifications n
                LEFT JOIN documents d ON d.id = n.document_id
                WHERE n.id = :id
                  AND n.user_id = :user_id
                LIMIT 1
            ");
            $stmt->execute([
                ':id'      => $notificationId,
                ':user_id' => $userId,
            ]);
            $row = $stmt->fetch();
            return is_array($row) ? self::hydrateRow($row) : null;
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * Tandai satu notifikasi sebagai sudah dibaca dengan penegakan kepemilikan user_id.
     */
    public static function markRead(int $notificationId, int $userId): bool
    {
        if ($notificationId <= 0 || $userId <= 0) {
            return false;
        }

        $db = Database::getConnection();
        if (!$db) {
            return false;
        }

        try {
            $stmt = $db->prepare("
                UPDATE notifications
                SET is_read = TRUE
                WHERE id = :id
                  AND user_id = :user_id
            ");
            $stmt->execute([
                ':id'      => $notificationId,
                ':user_id' => $userId,
            ]);

            return $stmt->rowCount() > 0;
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * Tandai otomatis semua notifikasi terkait dokumen tertentu milik pengguna sebagai sudah dibaca.
     */
    public static function markReadByDocument(int $userId, ?string $docCode = null, ?int $documentId = null): int
    {
        if ($userId <= 0) {
            return 0;
        }

        $cleanCode = is_string($docCode) ? trim($docCode) : '';
        $docIdInt = ($documentId !== null && $documentId > 0) ? $documentId : 0;
        if ($cleanCode === '' && $docIdInt <= 0) {
            return 0;
        }

        $db = Database::getConnection();
        if (!$db) {
            return 0;
        }

        try {
            if ($docIdInt > 0) {
                $stmt = $db->prepare("
                    UPDATE notifications
                    SET is_read = TRUE
                    WHERE user_id = :user_id
                      AND document_id = :doc_id
                      AND is_read = FALSE
                ");
                $stmt->execute([':user_id' => $userId, ':doc_id' => $docIdInt]);
                return $stmt->rowCount();
            }

            $stmt = $db->prepare("
                UPDATE notifications n
                SET is_read = TRUE
                FROM documents d
                WHERE n.document_id = d.id
                  AND n.user_id = :user_id
                  AND UPPER(d.doc_code) = UPPER(:doc_code)
                  AND n.is_read = FALSE
            ");
            $stmt->execute([':user_id' => $userId, ':doc_code' => $cleanCode]);
            return $stmt->rowCount();
        } catch (Throwable) {
            return 0;
        }
    }

    /**
     * Tandai seluruh notifikasi belum dibaca milik pengguna sebagai sudah dibaca.
     */
    public static function markAllRead(int $userId): int
    {
        if ($userId <= 0) {
            return 0;
        }

        $db = Database::getConnection();
        if (!$db) {
            return 0;
        }

        try {
            $stmt = $db->prepare("
                UPDATE notifications
                SET is_read = TRUE
                WHERE user_id = :user_id
                  AND is_read = FALSE
            ");
            $stmt->execute([':user_id' => $userId]);

            return max(0, $stmt->rowCount());
        } catch (Throwable) {
            return 0;
        }
    }

    /**
     * Buat entri notifikasi baru untuk pengguna tertentu.
     */
    public static function create(
        int $userId,
        string $title,
        string $message,
        string $type = 'info',
        ?int $documentId = null,
        ?string $revCode = null,
        ?string $targetUrl = null
    ): int {
        if ($userId <= 0) {
            return 0;
        }

        $cleanTitle = trim($title);
        $cleanMessage = trim($message);
        if ($cleanTitle === '' || $cleanMessage === '') {
            return 0;
        }

        if (mb_strlen($cleanTitle, 'UTF-8') > 200) {
            $cleanTitle = mb_substr($cleanTitle, 0, 200, 'UTF-8');
        }

        $cleanType = strtolower(trim($type));
        if (!in_array($cleanType, self::ALLOWED_TYPES, true)) {
            $cleanType = 'info';
        }

        $cleanDocId = ($documentId !== null && $documentId > 0) ? $documentId : null;
        $cleanRevCode = $revCode !== null ? trim($revCode) : null;
        if ($cleanRevCode === '') {
            $cleanRevCode = null;
        } elseif ($cleanRevCode !== null && mb_strlen($cleanRevCode, 'UTF-8') > 32) {
            $cleanRevCode = mb_substr($cleanRevCode, 0, 32, 'UTF-8');
        }

        $cleanTargetUrl = self::sanitizeTargetUrl($targetUrl);

        $db = Database::getConnection();
        if (!$db) {
            return 0;
        }

        try {
            $stmt = $db->prepare("
                INSERT INTO notifications (user_id, document_id, rev_code, type, title, message, target_url, is_read)
                VALUES (:user_id, :document_id, :rev_code, :type, :title, :message, :target_url, FALSE)
                RETURNING id
            ");
            $stmt->bindValue(':user_id', $userId, PDO::PARAM_INT);
            if ($cleanDocId !== null) {
                $stmt->bindValue(':document_id', $cleanDocId, PDO::PARAM_INT);
            } else {
                $stmt->bindValue(':document_id', null, PDO::PARAM_NULL);
            }
            if ($cleanRevCode !== null) {
                $stmt->bindValue(':rev_code', $cleanRevCode, PDO::PARAM_STR);
            } else {
                $stmt->bindValue(':rev_code', null, PDO::PARAM_NULL);
            }
            $stmt->bindValue(':type', $cleanType, PDO::PARAM_STR);
            $stmt->bindValue(':title', $cleanTitle, PDO::PARAM_STR);
            $stmt->bindValue(':message', $cleanMessage, PDO::PARAM_STR);
            if ($cleanTargetUrl !== null) {
                $stmt->bindValue(':target_url', $cleanTargetUrl, PDO::PARAM_STR);
            } else {
                $stmt->bindValue(':target_url', null, PDO::PARAM_NULL);
            }
            $stmt->execute();

            return max(0, (int) $stmt->fetchColumn());
        } catch (Throwable) {
            return 0;
        }
    }

    private static function hydrateRow(array $row): array
    {
        $createdRaw = (string) ($row['created_at'] ?? '');
        $createdDisplay = self::formatTimestamp($createdRaw);
        $targetUrl = self::sanitizeTargetUrl($row['target_url'] ?? null);
        $docCode = trim((string) ($row['doc_code'] ?? ''));
        $revCode = trim((string) ($row['rev_code'] ?? ''));
        $documentId = !empty($row['document_id']) ? (int) $row['document_id'] : null;

        if ($targetUrl === null) {
            if ($revCode !== '') {
                $targetUrl = '/revisi?rev=' . rawurlencode($revCode);
            } elseif ($docCode !== '') {
                $targetUrl = '/pelacakan/detail?id=' . rawurlencode($docCode);
            }
        }

        $isDocumentLink = ($documentId !== null || $revCode !== '' || $docCode !== '' || (
            $targetUrl !== null && (
                str_starts_with($targetUrl, '/pelacakan')
                || str_starts_with($targetUrl, '/revisi')
                || str_starts_with($targetUrl, '/dokumen')
                || str_starts_with($targetUrl, '/pengesahan')
            )
        ));

        return [
            'id'               => (int) ($row['id'] ?? 0),
            'user_id'          => (int) ($row['user_id'] ?? 0),
            'document_id'      => $documentId,
            'doc_code'         => $docCode,
            'document_title'   => trim((string) ($row['document_title'] ?? '')),
            'rev_code'         => $revCode,
            'type'             => strtolower(trim((string) ($row['type'] ?? 'info'))),
            'title'            => (string) ($row['title'] ?? ''),
            'message'          => (string) ($row['message'] ?? ''),
            'target_url'       => $targetUrl,
            'action_label'     => $isDocumentLink ? 'Lihat Dokumen' : 'Buka Halaman',
            'is_read'          => filter_var($row['is_read'] ?? false, FILTER_VALIDATE_BOOLEAN),
            'created_at'       => $createdRaw,
            'created_display'  => $createdDisplay,
        ];
    }

    private static function formatTimestamp(string $raw): string
    {
        if (trim($raw) === '') {
            return date('d-m-Y H:i:s');
        }

        try {
            $dt = new DateTimeImmutable($raw);
            return $dt->setTimezone(new DateTimeZone('Asia/Jakarta'))->format('d-m-Y H:i:s');
        } catch (Throwable) {
            $ts = strtotime($raw);
            return $ts !== false ? date('d-m-Y H:i:s', $ts) : date('d-m-Y H:i:s');
        }
    }

    private static function sanitizeTargetUrl(?string $url): ?string
    {
        if ($url === null) {
            return null;
        }
        $trimmed = trim($url);
        if ($trimmed === '' || !str_starts_with($trimmed, '/') || str_starts_with($trimmed, '//')) {
            return null;
        }
        if (preg_match('/[\r\n\x00]/', $trimmed) === 1) {
            return null;
        }
        if (mb_strlen($trimmed, 'UTF-8') > 255) {
            $trimmed = mb_substr($trimmed, 0, 255, 'UTF-8');
        }
        return $trimmed;
    }
}
