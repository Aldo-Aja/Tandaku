<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use App\Services\PdfSignatureStamper;
use PDO;
use RuntimeException;
use Throwable;

class DocumentTemplate
{
    public const FIELD_CATALOG = [
        'name'  => ['label' => 'Nama', 'sample' => '{{Nama}}'],
        'nim'   => ['label' => 'NIM', 'sample' => '{{NIM}}'],
        'prodi' => ['label' => 'Prodi', 'sample' => '{{Prodi}}'],
        'kelas' => ['label' => 'Kelas', 'sample' => '{{Kelas}}'],
        'date'  => ['label' => 'Tanggal', 'sample' => '{{Tanggal}}'],
        'email' => ['label' => 'Email', 'sample' => '{{Email}}'],
    ];

    public static function storageDir(): string
    {
        return dirname(__DIR__, 2) . '/storage/templates';
    }

    public static function all(bool $onlyPublished = false): array
    {
        $db = Database::getConnection();
        if (!$db) {
            return [];
        }

        try {
            $where = $onlyPublished ? 'WHERE dt.is_published = TRUE' : '';
            $sql = "
                SELECT dt.*,
                       COALESCE(u.name, 'Admin') AS creator_name,
                       TO_CHAR(dt.updated_at AT TIME ZONE 'Asia/Jakarta', 'YYYY-MM-DD') AS updated_iso,
                       TO_CHAR(dt.updated_at AT TIME ZONE 'Asia/Jakarta', 'DD-MM-YYYY HH24:MI') AS updated_display
                FROM document_templates dt
                LEFT JOIN users u ON u.id = dt.created_by
                {$where}
                ORDER BY dt.updated_at DESC, dt.id DESC
            ";
            $rows = $db->query($sql)->fetchAll();
            return array_map([self::class, 'hydrateRow'], $rows);
        } catch (Throwable) {
            return [];
        }
    }

    public static function findById(int $id): ?array
    {
        if ($id <= 0) {
            return null;
        }
        $db = Database::getConnection();
        if (!$db) {
            return null;
        }
        try {
            $stmt = $db->prepare("
                SELECT dt.*,
                       COALESCE(u.name, 'Admin') AS creator_name,
                       TO_CHAR(dt.updated_at AT TIME ZONE 'Asia/Jakarta', 'YYYY-MM-DD') AS updated_iso,
                       TO_CHAR(dt.updated_at AT TIME ZONE 'Asia/Jakarta', 'DD-MM-YYYY HH24:MI') AS updated_display
                FROM document_templates dt
                LEFT JOIN users u ON u.id = dt.created_by
                WHERE dt.id = :id
                LIMIT 1
            ");
            $stmt->execute([':id' => $id]);
            $row = $stmt->fetch();
            return $row ? self::hydrateRow($row) : null;
        } catch (Throwable) {
            return null;
        }
    }

    public static function findPublishedBySlug(string $slug): ?array
    {
        $clean = trim($slug);
        if ($clean === '') {
            return null;
        }
        $db = Database::getConnection();
        if (!$db) {
            return null;
        }
        try {
            $stmt = $db->prepare("
                SELECT dt.*,
                       COALESCE(u.name, 'Admin') AS creator_name,
                       TO_CHAR(dt.updated_at AT TIME ZONE 'Asia/Jakarta', 'YYYY-MM-DD') AS updated_iso,
                       TO_CHAR(dt.updated_at AT TIME ZONE 'Asia/Jakarta', 'DD-MM-YYYY HH24:MI') AS updated_display
                FROM document_templates dt
                LEFT JOIN users u ON u.id = dt.created_by
                WHERE dt.slug = :slug AND dt.is_published = TRUE
                LIMIT 1
            ");
            $stmt->execute([':slug' => $clean]);
            $row = $stmt->fetch();
            return $row ? self::hydrateRow($row) : null;
        } catch (Throwable) {
            return null;
        }
    }

    public static function create(array $data, int $adminUserId): int
    {
        $db = Database::getConnection();
        if (!$db) {
            throw new RuntimeException('Koneksi basis data tidak tersedia.');
        }

        $title = trim((string) ($data['title'] ?? 'Template Dokumen'));
        $baseSlug = trim((string) preg_replace('/[^a-z0-9]+/', '-', strtolower($title)), '-');
        if ($baseSlug === '') {
            $baseSlug = 'template';
        }
        $slug = $baseSlug . '-' . substr(bin2hex(random_bytes(3)), 0, 6);

        $stmt = $db->prepare("
            INSERT INTO document_templates (slug, title, category, description, stored_pdf_file, signer_ids_json, fields_json, is_published, created_by)
            VALUES (:slug, :title, :category, :description, :stored_pdf_file, :signer_ids_json, :fields_json, FALSE, :created_by)
            RETURNING id
        ");
        $stmt->execute([
            ':slug'            => $slug,
            ':title'           => $title,
            ':category'        => trim((string) ($data['category'] ?? 'Administrasi Akademik')),
            ':description'     => trim((string) ($data['description'] ?? '')),
            ':stored_pdf_file' => basename((string) ($data['stored_pdf_file'] ?? '')),
            ':signer_ids_json' => json_encode(
                array_values(!empty($data['signer_ids']) ? $data['signer_ids'] : Document::defaultDosenSignerIds(1)),
                JSON_UNESCAPED_UNICODE
            ),
            ':fields_json'     => json_encode(array_values($data['fields'] ?? []), JSON_UNESCAPED_UNICODE),
            ':created_by'      => $adminUserId > 0 ? $adminUserId : null,
        ]);

        return (int) $stmt->fetchColumn();
    }

    public static function updateFields(int $id, array $fields): bool
    {
        $db = Database::getConnection();
        if (!$db || $id <= 0) {
            return false;
        }
        $normalized = [];
        foreach ($fields as $f) {
            if (!is_array($f)) {
                continue;
            }
            $key = (string) ($f['key'] ?? '');
            if (!array_key_exists($key, self::FIELD_CATALOG)) {
                continue;
            }
            $normalized[] = [
                'key'   => $key,
                'label' => self::FIELD_CATALOG[$key]['label'],
                'page'  => max(1, (int) ($f['page'] ?? 1)),
                'x'     => round(max(0.0, min(0.95, (float) ($f['x'] ?? 0.2))), 6),
                'y'     => round(max(0.0, min(0.96, (float) ($f['y'] ?? 0.2))), 6),
                'size'  => round(max(7.0, min(20.0, (float) ($f['size'] ?? 11.0))), 1),
            ];
        }

        $stmt = $db->prepare("
            UPDATE document_templates
            SET fields_json = :fields_json,
                updated_at = CURRENT_TIMESTAMP
            WHERE id = :id
        ");
        return $stmt->execute([
            ':fields_json' => json_encode($normalized, JSON_UNESCAPED_UNICODE),
            ':id'          => $id,
        ]);
    }

    public static function setPublished(int $id, bool $published): bool
    {
        $db = Database::getConnection();
        if (!$db || $id <= 0) {
            return false;
        }
        $stmt = $db->prepare("
            UPDATE document_templates
            SET is_published = :pub,
                updated_at = CURRENT_TIMESTAMP
            WHERE id = :id
        ");
        $stmt->bindValue(':pub', $published, PDO::PARAM_BOOL);
        $stmt->bindValue(':id', $id, PDO::PARAM_INT);
        return $stmt->execute();
    }

    public static function delete(int $id): bool
    {
        $tpl = self::findById($id);
        if (!$tpl) {
            return false;
        }
        $db = Database::getConnection();
        if (!$db) {
            return false;
        }
        $stmt = $db->prepare("DELETE FROM document_templates WHERE id = :id");
        $ok = $stmt->execute([':id' => $id]);
        if ($ok && !empty($tpl['stored_pdf_file'])) {
            $path = self::storageDir() . DIRECTORY_SEPARATOR . basename((string) $tpl['stored_pdf_file']);
            if (is_file($path)) {
                @unlink($path);
            }
        }
        return $ok;
    }

    public static function loadRawPdfBytes(array $template): ?string
    {
        $file = basename((string) ($template['stored_pdf_file'] ?? ''));
        if ($file === '' || preg_match('/^[a-f0-9]{32}\.pdf$/', $file) !== 1) {
            return null;
        }
        $path = self::storageDir() . DIRECTORY_SEPARATOR . $file;
        if (!is_file($path) || !is_readable($path)) {
            return null;
        }
        $bytes = file_get_contents($path);
        return (is_string($bytes) && str_starts_with(ltrim(substr($bytes, 0, 1024)), '%PDF-')) ? $bytes : null;
    }

    public static function buildFilledPdf(array $template, array $studentData): string
    {
        $raw = self::loadRawPdfBytes($template);
        if ($raw === null) {
            throw new RuntimeException('Berkas PDF template tidak ditemukan di penyimpanan.');
        }

        $fields = is_array($template['fields'] ?? null) ? $template['fields'] : [];
        if ($fields === []) {
            return $raw;
        }

        $textFields = [];
        foreach ($fields as $f) {
            $key = (string) ($f['key'] ?? '');
            $val = trim((string) ($studentData[$key] ?? (self::FIELD_CATALOG[$key]['sample'] ?? '')));
            if ($val === '') {
                continue;
            }
            $textFields[] = [
                'text' => $val,
                'page' => max(1, (int) ($f['page'] ?? 1)),
                'x'    => (float) ($f['x'] ?? 0.2),
                'y'    => (float) ($f['y'] ?? 0.2),
                'size' => (float) ($f['size'] ?? 11.0),
            ];
        }

        return PdfSignatureStamper::stampTextFields($raw, $textFields);
    }

    private static function hydrateRow(array $row): array
    {
        $signerIds = json_decode((string) ($row['signer_ids_json'] ?? '[]'), true);
        if (!is_array($signerIds)) {
            $signerIds = [];
        }
        $validDirIds = array_map(static fn(array $d): string => (string) $d['id'], Document::signersDirectory());
        $signerIds = array_values(array_filter(
            array_map('strval', $signerIds),
            static fn(string $sid): bool => $sid !== '' && in_array($sid, $validDirIds, true)
        ));
        if (empty($signerIds)) {
            $signerIds = Document::defaultDosenSignerIds(1);
        }
        $fields = json_decode((string) ($row['fields_json'] ?? '[]'), true);
        if (!is_array($fields)) {
            $fields = [];
        }

        $isPub = !empty($row['is_published']);

        return [
            'id'              => (int) $row['id'],
            'slug'            => (string) $row['slug'],
            'title'           => (string) $row['title'],
            'category'        => (string) ($row['category'] ?? 'Administrasi Akademik'),
            'doc_category'    => (string) ($row['category'] ?? 'Administrasi Akademik'),
            'description'     => (string) ($row['description'] ?? ''),
            'stored_pdf_file' => (string) ($row['stored_pdf_file'] ?? ''),
            'signer_ids'      => array_values(array_map('strval', $signerIds)),
            'fields'          => array_values($fields),
            'is_published'    => $isPub,
            'status'          => $isPub ? 'Aktif' : 'Draf',
            'status_tone'     => $isPub ? 'success' : 'warning',
            'creator_name'    => (string) ($row['creator_name'] ?? 'Admin'),
            'updated_at'      => (string) ($row['updated_iso'] ?? date('Y-m-d')),
            'updated_display' => (string) ($row['updated_display'] ?? ''),
            'is_db_template'  => true,
        ];
    }
}
