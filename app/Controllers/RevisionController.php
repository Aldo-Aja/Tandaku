<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Helpers\Auth;
use App\Helpers\Csrf;
use App\Helpers\Session;
use App\Models\Document;

class RevisionController extends Controller
{
    // Halaman catatan revisi mahasiswa (Figma Section 34:1340 — Frames 34:1434 & 34:1341)
    public function index(): void
    {
        Auth::requireAuth();

        $user = Auth::user();
        $userName = $user['name'] ?? 'Pengguna';
        $userRole = $user['role'] ?? 'mahasiswa';

        if (!in_array($userRole, ['mahasiswa', 'mahasiswa_berpangkat', 'dosen'], true)) {
            Session::setFlash('danger', 'Role Anda tidak memiliki hak untuk mengakses atau mengunggah catatan revisi.');
            $this->redirect('/dokumen');
            return;
        }

        $requestedId = $this->scalarInput($_GET, 'id');
        $requestedRev = $this->scalarInput($_GET, 'rev');
        $searchQuery = $this->scalarInput($_GET, 'q');
        $targetIdentifier = $requestedRev !== '' ? $requestedRev : $requestedId;

        if ($targetIdentifier !== '') {
            $matchedTarget = Document::findRevisionForUser($targetIdentifier, $user);
            if ($matchedTarget === null) {
                Session::setFlash('danger', 'Catatan revisi tidak ditemukan atau Anda tidak memiliki hak akses terhadap dokumen tersebut.');
                $this->redirect('/revisi');
                return;
            }
        } else {
            $matchedTarget = null;
        }

        $oldForm = Session::get('_old_revisi_form');
        Session::remove('_old_revisi_form');
        $oldRevId = '';
        $oldNote = null;
        if (is_array($oldForm)) {
            $oldRevId = isset($oldForm['rev_id']) && is_string($oldForm['rev_id']) ? trim($oldForm['rev_id']) : '';
            $oldNote = isset($oldForm['student_note']) && is_string($oldForm['student_note']) ? $oldForm['student_note'] : null;
        }

        $lookupHint = $targetIdentifier !== ''
            ? $targetIdentifier
            : ($oldRevId !== '' ? $oldRevId : $searchQuery);
        $allRevisions = Document::revisionsForUser($user, $lookupHint);

        if ($oldRevId !== '') {
            foreach ($allRevisions as &$revItem) {
                if (strcasecmp($revItem['id'], $oldRevId) === 0 && $oldNote !== null) {
                    $revItem['student_note'] = $oldNote;
                    if ($matchedTarget === null) {
                        $matchedTarget = $revItem;
                    }
                    break;
                }
            }
            unset($revItem);
        }

        $searchLower = mb_strtolower($searchQuery, 'UTF-8');

        $revisions = array_values(array_filter($allRevisions, static function (array $rev) use ($searchLower): bool {
            if ($searchLower === '') {
                return true;
            }
            $haystack = mb_strtolower(
                implode(' ', [
                    (string) ($rev['id'] ?? ''),
                    (string) ($rev['doc_id'] ?? ''),
                    (string) ($rev['title'] ?? ''),
                    (string) ($rev['summary'] ?? ''),
                    (string) ($rev['reviewer'] ?? ''),
                    (string) ($rev['prev_version']['title'] ?? ''),
                    (string) ($rev['next_version']['title'] ?? ''),
                ]),
                'UTF-8'
            );
            return str_contains($haystack, $searchLower);
        }));

        $counts = [
            'all'          => count($revisions),
            'perlu_revisi' => 0,
            'selesai'      => 0,
        ];
        foreach ($revisions as $rev) {
            if (($rev['status'] ?? '') === 'perlu_revisi') {
                $counts['perlu_revisi']++;
            } elseif (($rev['status'] ?? '') === 'selesai') {
                $counts['selesai']++;
            }
        }

        $statusParam = strtolower($this->scalarInput($_GET, 'status'));
        $allowedFilters = ['all', 'perlu_revisi', 'selesai'];
        $activeFilter = in_array($statusParam, $allowedFilters, true) ? $statusParam : 'all';

        $matchedIndex = null;
        if ($matchedTarget !== null) {
            foreach ($revisions as $idx => $rev) {
                if (strcasecmp($rev['id'], $matchedTarget['id']) === 0) {
                    $matchedIndex = $idx;
                    $matchedTarget = $rev;
                    break;
                }
            }
            if ($matchedIndex === null) {
                $matchedTarget = null;
            }
        }

        if ($matchedTarget !== null && $activeFilter !== 'all' && ($matchedTarget['status'] ?? '') !== $activeFilter) {
            $activeFilter = 'all';
        }

        $selectedIndex = 0;
        if ($matchedIndex !== null) {
            $selectedIndex = $matchedIndex;
        } elseif ($activeFilter !== 'all') {
            foreach ($revisions as $idx => $rev) {
                if (($rev['status'] ?? '') === $activeFilter) {
                    $selectedIndex = $idx;
                    break;
                }
            }
        }

        $maxUploadBytes = $this->maxUploadBytes();
        $maxUploadLabel = $this->maxUploadLabel($maxUploadBytes);

        $this->render('revision/index', [
            'pageTitle'      => 'Catatan Revisi - Tandaku',
            'activeMenu'     => 'revisi',
            'searchAction'   => '/revisi',
            'userName'       => $userName,
            'userRole'       => $userRole,
            'revisions'      => $revisions,
            'counts'         => $counts,
            'activeFilter'   => $activeFilter,
            'selectedIndex'  => $selectedIndex,
            'searchQuery'    => $searchQuery,
            'hasFilters'     => ($searchQuery !== '' || $activeFilter !== 'all'),
            'maxUploadBytes' => $maxUploadBytes,
            'maxUploadLabel' => $maxUploadLabel,
            'csrfToken'      => Csrf::getToken(),
            'extraStyles'    => ['/assets/css/mahasiswa-submission-revision.css'],
            'extraScripts'   => ['/assets/js/mahasiswa-submission-revision.js'],
        ], 'main');
    }

    // Proses kirim berkas perbaikan PDF (POST /revisi)
    public function submit(): void
    {
        Auth::requireAuth();

        $user = Auth::user();
        $userRole = $user['role'] ?? 'mahasiswa';

        if (!in_array($userRole, ['mahasiswa', 'mahasiswa_berpangkat', 'dosen'], true)) {
            Session::setFlash('danger', 'Akses ditolak: role Anda tidak dapat mengirimkan berkas revisi.');
            $this->redirect('/dokumen');
            return;
        }

        $maxUploadBytes = $this->maxUploadBytes();
        $maxUploadLabel = $this->maxUploadLabel($maxUploadBytes);

        $contentLength = (int) ($_SERVER['CONTENT_LENGTH'] ?? 0);
        $postMaxBytes = $this->parseIniBytes((string) ini_get('post_max_size'));
        if (empty($_POST) && empty($_FILES) && $postMaxBytes > 0 && $contentLength > $postMaxBytes) {
            Session::setFlash('danger', "Ukuran berkas PDF perbaikan tidak boleh melebihi {$maxUploadLabel}.");
            $this->redirect('/revisi');
            return;
        }

        $csrfToken = $this->scalarInput($_POST, '_csrf_token');
        if (!Csrf::validate($csrfToken)) {
            Session::setFlash('danger', 'Sesi formulir kedaluwarsa. Silakan ulangi kembali.');
            $this->redirect('/revisi');
            return;
        }

        $revId = $this->scalarInput($_POST, 'rev_id');
        $docId = $this->scalarInput($_POST, 'doc_id');
        $studentNote = $this->scalarInput($_POST, 'student_note');

        $lookupKey = $revId !== '' ? $revId : $docId;
        if ($lookupKey === '') {
            Session::setFlash('danger', 'Identitas catatan revisi tidak valid.');
            $this->redirect('/revisi');
            return;
        }

        $targetRev = Document::findRevisionForUser($lookupKey, $user);
        if ($targetRev === null) {
            Session::setFlash('danger', 'Catatan revisi tidak ditemukan atau Anda tidak memiliki hak akses terhadap dokumen tersebut.');
            $this->redirect('/revisi');
            return;
        }

        if ($revId !== '' && strcasecmp($targetRev['id'], $revId) !== 0) {
            Session::setFlash('danger', 'Identitas catatan revisi tidak cocok.');
            $this->redirect('/revisi');
            return;
        }

        if ($docId !== '' && strcasecmp($targetRev['doc_id'], $docId) !== 0) {
            Session::setFlash('danger', 'Identitas dokumen revisi tidak cocok.');
            $this->redirect('/revisi');
            return;
        }

        $targetUrl = '/revisi?rev=' . rawurlencode($targetRev['id']);

        if (($targetRev['status'] ?? '') !== 'perlu_revisi') {
            Session::setFlash('danger', 'Dokumen ini sudah selesai direvisi dan tidak memerlukan pengajuan ulang.');
            $this->redirect($targetUrl);
            return;
        }

        $saveOldInput = static function () use ($targetRev, $studentNote): void {
            Session::set('_old_revisi_form', [
                'rev_id'       => $targetRev['id'],
                'doc_id'       => $targetRev['doc_id'],
                'student_note' => $studentNote,
            ]);
        };

        if (mb_strlen($studentNote, 'UTF-8') > 500) {
            $saveOldInput();
            Session::setFlash('danger', 'Catatan detail revisi maksimal 500 karakter.');
            $this->redirect($targetUrl);
            return;
        }

        if (!isset($_FILES['revision_file']) || !is_array($_FILES['revision_file'])) {
            $saveOldInput();
            Session::setFlash('danger', 'Berkas PDF perbaikan wajib diunggah.');
            $this->redirect($targetUrl);
            return;
        }

        $uploadError = (int) ($_FILES['revision_file']['error'] ?? UPLOAD_ERR_NO_FILE);
        if ($uploadError === UPLOAD_ERR_NO_FILE) {
            $saveOldInput();
            Session::setFlash('danger', 'Berkas PDF perbaikan wajib diunggah.');
            $this->redirect($targetUrl);
            return;
        }
        if ($uploadError === UPLOAD_ERR_INI_SIZE || $uploadError === UPLOAD_ERR_FORM_SIZE) {
            $saveOldInput();
            Session::setFlash('danger', "Ukuran berkas PDF perbaikan tidak boleh melebihi {$maxUploadLabel}.");
            $this->redirect($targetUrl);
            return;
        }
        if ($uploadError !== UPLOAD_ERR_OK) {
            $saveOldInput();
            Session::setFlash('danger', 'Gagal mengunggah berkas PDF perbaikan. Silakan coba kembali.');
            $this->redirect($targetUrl);
            return;
        }

        $tmpPath = (string) ($_FILES['revision_file']['tmp_name'] ?? '');
        $origName = (string) ($_FILES['revision_file']['name'] ?? 'revisi.pdf');
        $fileSize = (int) ($_FILES['revision_file']['size'] ?? 0);

        if ($tmpPath === '' || !is_uploaded_file($tmpPath) || $fileSize <= 0) {
            $saveOldInput();
            Session::setFlash('danger', 'Berkas PDF perbaikan tidak valid atau kosong.');
            $this->redirect($targetUrl);
            return;
        }

        if ($fileSize > $maxUploadBytes) {
            $saveOldInput();
            Session::setFlash('danger', "Ukuran berkas PDF perbaikan tidak boleh melebihi {$maxUploadLabel}.");
            $this->redirect($targetUrl);
            return;
        }

        $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $mime = $finfo->file($tmpPath);
        $header = is_readable($tmpPath) ? file_get_contents($tmpPath, false, null, 0, 5) : '';

        if ($ext !== 'pdf' || $mime !== 'application/pdf' || $header !== '%PDF-') {
            $saveOldInput();
            Session::setFlash('danger', 'Berkas perbaikan wajib berformat PDF yang valid.');
            $this->redirect($targetUrl);
            return;
        }

        $storageDir = dirname(__DIR__, 2) . '/storage/uploads';
        if (!is_dir($storageDir) && !mkdir($storageDir, 0750, true) && !is_dir($storageDir)) {
            $saveOldInput();
            Session::setFlash('danger', 'Gagal menyiapkan penyimpanan berkas PDF perbaikan.');
            $this->redirect($targetUrl);
            return;
        }

        $storedName = bin2hex(random_bytes(16)) . '.pdf';
        $destPath = $storageDir . DIRECTORY_SEPARATOR . $storedName;
        if (!move_uploaded_file($tmpPath, $destPath)) {
            $saveOldInput();
            Session::setFlash('danger', 'Gagal menyimpan berkas PDF perbaikan. Silakan coba kembali.');
            $this->redirect($targetUrl);
            return;
        }

        $sizeLabel = $fileSize >= 1048576
            ? number_format($fileSize / 1048576, 1) . ' MB'
            : max(1, (int) round($fileSize / 1024)) . ' KB';
        $uploadedName = basename($origName);
        $finalNote = $studentNote !== '' ? $studentNote : (string) ($targetRev['student_note'] ?? 'Perbaikan berkas revisi telah diunggah sesuai catatan peninjau.');

        Session::remove('_old_revisi_form');

        Document::recordRevisionSubmission($user, $targetRev, [
            'file_name'    => $uploadedName,
            'stored_file'  => $storedName,
            'size'         => $sizeLabel,
            'student_note' => $finalNote,
        ]);

        $this->notifyOnRevisionSubmit($user, $targetRev);

        Session::setFlash(
            'success',
            "Berkas perbaikan '{$uploadedName}' untuk {$targetRev['id']} ({$targetRev['title']}) berhasil diajukan ulang kepada {$targetRev['reviewer']}."
        );
        $this->redirect($targetUrl);
    }

    private function notifyOnRevisionSubmit(array $user, array $targetRev): void
    {
        if (!class_exists('\App\Models\Notification') || !method_exists('\App\Models\Notification', 'create')) {
            return;
        }

        try {
            $db = \App\Core\Database::getConnection();
            if (!$db) {
                return;
            }
            $stmt = $db->prepare("SELECT reviewer_user_id FROM revision_notes WHERE rev_code = :rev_code LIMIT 1");
            $stmt->execute([':rev_code' => (string) ($targetRev['id'] ?? '')]);
            $reviewerUserId = (int) $stmt->fetchColumn();
            if ($reviewerUserId <= 0) {
                return;
            }

            $studentName = (string) ($user['name'] ?? 'Mahasiswa');
            $docCode = (string) ($targetRev['doc_id'] ?? '');
            $revCode = (string) ($targetRev['id'] ?? '');
            $docTitle = (string) ($targetRev['title'] ?? 'Dokumen');
            $docDbId = !empty($targetRev['document_db_id']) ? (int) $targetRev['document_db_id'] : null;

            \App\Models\Notification::create(
                $reviewerUserId,
                'Berkas Revisi Diajukan Ulang',
                "{$studentName} telah mengunggah berkas perbaikan untuk {$docCode} ({$revCode} · {$docTitle}).",
                'revision',
                $docDbId,
                $revCode !== '' ? $revCode : null,
                '/pengesahan?id=' . rawurlencode($docCode)
            );
        } catch (\Throwable) {
            // Jangan gagalkan pengajuan revisi bila notifikasi tidak tersedia
        }
    }

    private function scalarInput(array $source, string $key): string
    {
        if (!isset($source[$key])) {
            return '';
        }
        $val = $source[$key];
        if (is_string($val)) {
            return trim($val);
        }
        if (is_int($val) || is_float($val)) {
            return trim((string) $val);
        }
        return '';
    }

    private function parseIniBytes(string $value): int
    {
        $trimmed = trim($value);
        if ($trimmed === '' || $trimmed === '0' || $trimmed === '-1') {
            return 0;
        }

        $unit = strtolower(substr($trimmed, -1));
        $number = (float) $trimmed;
        return match ($unit) {
            'g'     => (int) ($number * 1024 * 1024 * 1024),
            'm'     => (int) ($number * 1024 * 1024),
            'k'     => (int) ($number * 1024),
            default => (int) $number,
        };
    }

    private function maxUploadBytes(): int
    {
        // Sesuai DESIGN.md §5 & AGENTS.md §6: batas kebijakan unggah revisi adalah maks 10 MB,
        // disesuaikan dengan batas efektif runtime PHP bila lebih rendah.
        $policyMax = 10 * 1024 * 1024;
        $uploadMax = $this->parseIniBytes((string) ini_get('upload_max_filesize'));
        $postMax = $this->parseIniBytes((string) ini_get('post_max_size'));

        $effective = $policyMax;
        if ($uploadMax > 0) {
            $effective = min($effective, $uploadMax);
        }
        if ($postMax > 65536) {
            $effective = min($effective, $postMax - 65536);
        } elseif ($postMax > 0) {
            $effective = min($effective, $postMax);
        }

        return max(1024, $effective);
    }

    private function maxUploadLabel(int $bytes): string
    {
        $mb = $bytes / 1048576;
        if (abs($mb - round($mb)) < 0.05) {
            return (string) round($mb) . ' MB';
        }
        return number_format($mb, 1, '.', '') . ' MB';
    }
}
