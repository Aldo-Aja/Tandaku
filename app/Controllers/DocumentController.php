<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Database;
use App\Helpers\Auth;
use App\Helpers\Csrf;
use App\Helpers\Session;
use App\Models\Document;
use App\Services\SigningDurationEstimator;
use PDO;
use Throwable;

class DocumentController extends Controller
{
    private const ALLOWED_SUBMISSION_CATEGORIES = [
        'Administrasi Akademik',
        'Kerjasama & Magang',
        'Akademik / Tugas Akhir',
        'Kegiatan & Lomba',
        'Kemahasiswaan',
        'Penelitian',
        'Lainnya',
    ];

    private const ALLOWED_FLOW_MODES = [
        'berjenjang' => 'Berjenjang (Sekuensial)',
        'paralel'    => 'Paralel (Bersamaan)',
    ];

    // Halaman arsip dan daftar dokumen
    public function index(): void
    {
        Auth::requireAuth();

        $user = Auth::user();
        $userName = $user['name'] ?? 'Pengguna';
        $userRole = $user['role'] ?? 'mahasiswa';

        if (Document::isAdminRole($userRole)) {
            $prodiScope = Document::resolveAdminProdiScope($user);
            $incoming = Document::adminIncomingDocuments($_GET, $prodiScope);

            $this->render('document/admin_incoming', [
                'pageTitle'          => 'Persetujuan Dokumen Masuk - Tandaku',
                'activeMenu'         => 'dokumen',
                'searchAction'       => '/dokumen',
                'userName'           => $userName,
                'userRole'           => $userRole,
                'documents'          => $incoming['items'],
                'pendingAcceptCount' => $incoming['pending_accept_count'],
                'categories'         => $incoming['categories'],
                'filters'            => $incoming['filters'],
                'hasFilters'         => $incoming['has_filters'],
                'pagination'         => $incoming['pagination'],
                'extraStyles'        => ['/assets/css/admin-monitoring.css'],
                'extraScripts'       => ['/assets/js/admin-monitoring.js'],
            ], 'main');
            return;
        }

        $allDocuments = ($userRole === 'dosen')
            ? Document::ownDocumentsForUser($user)
            : Document::allForUser($user);
        $result = Document::filterAndPaginate($allDocuments, $_GET);

        $this->render('document/index', [
            'pageTitle'   => 'Dokumen Saya - Tandaku',
            'activeMenu'  => 'dokumen',
            'userName'    => $userName,
            'userRole'    => $userRole,
            'documents'   => $result['items'],
            'categories'  => $result['categories'],
            'filters'     => $result['filters'],
            'hasFilters'  => $result['has_filters'],
            'pagination'  => $result['pagination'],
        ], 'main');
    }

    // Proses verifikasi penerimaan berkas masuk oleh Admin Jurusan (POST /dokumen/terima)
    public function acceptIncoming(): void
    {
        Auth::requireAuth();

        $user = Auth::user();
        $userRole = $user['role'] ?? 'mahasiswa';

        if (!Document::isAdminRole($userRole)) {
            Session::setFlash('danger', 'Akses ditolak: hanya Admin yang memiliki wewenang menerima berkas masuk.');
            $this->redirect('/dokumen');
            return;
        }

        $csrfToken = $this->scalarInput($_POST, '_csrf_token');
        if (!Csrf::validate($csrfToken)) {
            Session::setFlash('danger', 'Sesi formulir kedaluwarsa. Silakan ulangi kembali.');
            $this->redirect('/dokumen');
            return;
        }

        $docId = $this->scalarInput($_POST, 'doc_id');
        if ($docId === '') {
            Session::setFlash('danger', 'Identitas dokumen pengajuan tidak valid.');
            $this->redirect('/dokumen');
            return;
        }

        try {
            $result = Document::acceptIncomingByAdmin($user, $docId);
            if (!empty($result['already_verified'])) {
                Session::setFlash('info', "Dokumen '{$result['title']}' ({$result['doc_code']}) sudah diterima sebelumnya.");
            } else {
                Session::setFlash('success', "Dokumen '{$result['title']}' ({$result['doc_code']}) berhasil diterima dan dicatat ke log audit.");
                if (class_exists('\\App\\Models\\Notification') && class_exists('\\App\\Core\\Database')) {
                    try {
                        $pdo = \App\Core\Database::getConnection();
                        if ($pdo) {
                            $stmt = $pdo->prepare('SELECT id, owner_user_id, title FROM documents WHERE doc_code = :code LIMIT 1');
                            $stmt->execute([':code' => (string) ($result['doc_code'] ?? $docId)]);
                            $docRow = $stmt->fetch(\PDO::FETCH_ASSOC);
                            if ($docRow && (int) ($docRow['owner_user_id'] ?? 0) > 0) {
                                $docCode = (string) ($result['doc_code'] ?? $docId);
                                $docTitle = (string) ($docRow['title'] ?? $result['title'] ?? $docCode);
                                \App\Models\Notification::create(
                                    (int) $docRow['owner_user_id'],
                                    'Berkas Masuk Diterima Admin',
                                    "Berkas '{$docTitle}' ({$docCode}) telah diterima oleh Admin Jurusan TIK dan siap diproses penandatanganan berjenjang.",
                                    'success',
                                    (int) $docRow['id'],
                                    null,
                                    '/pelacakan/detail?id=' . rawurlencode($docCode)
                                );
                            }
                        }
                    } catch (\Throwable) {
                        // Notification delivery failure must not fail incoming acceptance
                    }
                }
            }
        } catch (\RuntimeException $e) {
            Session::setFlash('danger', $e->getMessage());
        } catch (\Throwable) {
            Session::setFlash('danger', 'Terjadi kesalahan saat menerima dokumen masuk. Silakan coba kembali.');
        }

        $redirectUrl = '/dokumen';
        $referer = trim((string) ($_SERVER['HTTP_REFERER'] ?? ''));
        if ($referer !== '') {
            $parsed = parse_url($referer);
            $currentHost = strtolower((string) ($_SERVER['HTTP_HOST'] ?? ''));
            $refHost = strtolower((string) ($parsed['host'] ?? ''));
            $refPort = isset($parsed['port']) ? ':' . $parsed['port'] : '';
            $isSameOrigin = ($refHost === '') || (($refHost . $refPort) === $currentHost) || ($refHost === $currentHost);
            $refPath = (string) ($parsed['path'] ?? '');
            if ($isSameOrigin && $refPath === '/dokumen' && !str_starts_with($refPath, '//')) {
                $redirectUrl = $refPath . (!empty($parsed['query']) ? ('?' . $parsed['query']) : '');
            }
        }

        $this->redirect($redirectUrl);
    }

    // Halaman ajukan tanda tangan (katalog template dokumen)
    public function templates(): void
    {
        Auth::requireAuth();

        $user = Auth::user();
        $userName = $user['name'] ?? 'Pengguna';
        $userRole = $user['role'] ?? 'mahasiswa';

        if (!in_array($userRole, ['mahasiswa', 'mahasiswa_berpangkat', 'dosen'], true)) {
            Session::setFlash('danger', 'Peran Anda tidak memiliki hak untuk mengajukan dokumen baru.');
            $this->redirect('/dokumen');
            return;
        }

        $catalog = $this->templateCatalog($user);
        $filtered = $this->filterTemplates($catalog, $_GET);
        $templatesWithEstimates = $this->enrichTemplatesWithEstimates($filtered['items']);
        $studentData = $this->studentProfileForUser($user);

        $this->render('document/templates', [
            'pageTitle'         => 'Ajukan Tanda Tangan - Tandaku',
            'activeMenu'        => 'dokumen',
            'userName'          => $userName,
            'userRole'          => $userRole,
            'searchAction'      => '/ajukan',
            'templates'         => $templatesWithEstimates,
            'allTemplatesCount' => count($catalog),
            'statuses'          => $filtered['statuses'],
            'categories'        => $filtered['categories'],
            'filters'           => $filtered['filters'],
            'hasFilters'        => $filtered['has_filters'],
            'studentData'       => $studentData,
            'csrfToken'         => Csrf::getToken(),
            'extraStyles'       => ['/assets/css/mahasiswa-submission-revision.css', '/assets/css/admin-monitoring.css'],
            'extraScripts'      => ['/assets/js/mahasiswa-submission-revision.js', '/assets/js/admin-monitoring.js'],
        ], 'main');
    }

    // Unduh template PDF otomatis dengan identitas mahasiswa
    public function downloadTemplate(): void
    {
        Auth::requireAuth();

        $user = Auth::user();
        $userRole = $user['role'] ?? 'mahasiswa';
        if (!in_array($userRole, ['mahasiswa', 'mahasiswa_berpangkat', 'dosen'], true)) {
            Session::setFlash('danger', 'Akses ditolak: peran Anda tidak dapat mengunduh template pengajuan.');
            $this->redirect('/dokumen');
            return;
        }

        $slug = $this->scalarInput($_GET, 'template');
        if ($slug === '') {
            $slug = $this->scalarInput($_GET, 'slug');
        }

        $matched = $this->findTemplateBySlugOrTitle($slug, '', $user);
        if ($matched === null) {
            Session::setFlash('danger', 'Template dokumen tidak valid atau tidak ditemukan.');
            $this->redirect('/ajukan');
            return;
        }

        $studentData = $this->studentProfileForUser($user);
        $pdfBytes = $this->buildTemplatePdf($matched, $studentData);
        $safeSlug = preg_replace('/[^a-z0-9\-]+/', '-', strtolower($matched['slug']));
        $fileName = 'Template_' . trim((string) $safeSlug, '-') . '.pdf';

        $isInline = ($this->scalarInput($_GET, 'inline') === '1');
        $disposition = $isInline ? 'inline' : 'attachment';

        header('Content-Type: application/pdf');
        header('Content-Disposition: ' . $disposition . '; filename="' . $fileName . '"');
        header('Content-Length: ' . strlen($pdfBytes));
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: private, no-store, max-age=0');
        echo $pdfBytes;
        exit;
    }

    // Proses pengajuan instan dari template otomatis
    public function submitInstant(): void
    {
        Auth::requireAuth();

        $user = Auth::user();
        $userRole = $user['role'] ?? 'mahasiswa';
        if (!in_array($userRole, ['mahasiswa', 'mahasiswa_berpangkat', 'dosen'], true) || !Auth::can('ajukan_dokumen')) {
            Session::setFlash('danger', 'Akses ditolak: peran Anda tidak memiliki izin mengajukan dokumen.');
            $this->redirect('/dokumen');
            return;
        }

        $csrfToken = $this->scalarInput($_POST, '_csrf_token');
        if (!Csrf::validate($csrfToken)) {
            Session::setFlash('danger', 'Sesi formulir kedaluwarsa. Silakan ulangi kembali.');
            $this->redirect('/ajukan');
            return;
        }

        $templateSlug = $this->scalarInput($_POST, 'template_slug');
        $templateTitle = $this->scalarInput($_POST, 'template_title');
        $matchedTemplate = $this->findTemplateBySlugOrTitle($templateSlug, $templateTitle, $user);
        if ($matchedTemplate === null) {
            Session::setFlash('danger', 'Template dokumen tidak valid atau tidak ditemukan.');
            $this->redirect('/ajukan');
            return;
        }

        $selfSignerIds = $this->selfSignerIdsForUser($user);
        foreach ($matchedTemplate['signer_ids'] ?? [] as $tplSignerId) {
            if (in_array((string) $tplSignerId, $selfSignerIds, true)) {
                Session::setFlash('danger', 'Anda tidak dapat mengajukan template yang menugaskan diri sendiri sebagai penandatangan.');
                $this->redirect('/ajukan');
                return;
            }
        }

        $userName = $user['name'] ?? 'Pengguna';
        $studentData = $this->studentProfileForUser($user);
        $pdfBytes = $this->buildTemplatePdf($matchedTemplate, $studentData);

        $storageDir = dirname(__DIR__, 2) . '/storage/uploads';
        if (!is_dir($storageDir) && !mkdir($storageDir, 0750, true) && !is_dir($storageDir)) {
            Session::setFlash('danger', 'Gagal menyiapkan penyimpanan berkas PDF pengajuan. Silakan coba kembali.');
            $this->redirect('/ajukan');
            return;
        }

        $storedName = bin2hex(random_bytes(16)) . '.pdf';
        $destPath = $storageDir . DIRECTORY_SEPARATOR . $storedName;
        if (file_put_contents($destPath, $pdfBytes, LOCK_EX) === false) {
            Session::setFlash('danger', 'Gagal menyimpan berkas PDF pengajuan. Silakan coba kembali.');
            $this->redirect('/ajukan');
            return;
        }

        $byteLen = strlen($pdfBytes);
        $sizeLabel = $byteLen >= 1048576
            ? number_format($byteLen / 1048576, 1) . ' MB'
            : max(1, (int) round($byteLen / 1024)) . ' KB';

        $doc = Document::recordSubmission($user, [
            'title'             => $matchedTemplate['title'],
            'category'          => $matchedTemplate['doc_category'],
            'signers'           => $matchedTemplate['signer_ids'],
            'size'              => $sizeLabel,
            'stored_file'       => $storedName,
            'auto_verify_admin' => true,
        ]);
        $docId = $doc['id'];

        $this->notifyOnSubmission($user, $doc);

        Session::setFlash('success', "Dokumen '{$matchedTemplate['title']}' ({$docId}) berhasil diajukan otomatis atas nama {$userName} dan langsung diteruskan ke antrean tanda tangan.");
        $this->redirect('/dokumen');
    }

    // Halaman ajukan dokumen / meminta tanda tangan
    public function create(): void
    {
        Auth::requireAuth();

        $user = Auth::user();
        $userName = $user['name'] ?? 'Pengguna';
        $userRole = $user['role'] ?? 'mahasiswa';

        if (!in_array($userRole, ['mahasiswa', 'mahasiswa_berpangkat', 'dosen'], true)) {
            Session::setFlash('danger', 'Peran Anda tidak memiliki hak untuk meminta tanda tangan dokumen.');
            $this->redirect('/dokumen');
            return;
        }

        $maxUploadBytes = $this->maxUploadBytes();
        $maxUploadLabel = $this->maxUploadLabel($maxUploadBytes);

        $signers = $this->attachEstimatesToSigners($this->signerCatalogForUser($user));
        $oldForm = Session::get('_old_minta_form');
        Session::remove('_old_minta_form');

        $oldTitle = $this->scalarInput($_GET, 'title');
        $oldCategory = 'Administrasi Akademik';
        $oldFlowMode = 'berjenjang';
        $oldSigners = [];
        if (is_array($oldForm)) {
            if (isset($oldForm['title']) && is_string($oldForm['title'])) {
                $oldTitle = trim($oldForm['title']);
            }
            if (isset($oldForm['category']) && is_string($oldForm['category']) && in_array($oldForm['category'], self::ALLOWED_SUBMISSION_CATEGORIES, true)) {
                $oldCategory = $oldForm['category'];
            }
            if (isset($oldForm['flow_mode']) && is_string($oldForm['flow_mode']) && array_key_exists($oldForm['flow_mode'], self::ALLOWED_FLOW_MODES)) {
                $oldFlowMode = $oldForm['flow_mode'];
            }
            if (isset($oldForm['signers']) && is_array($oldForm['signers'])) {
                $allowedIds = array_column($signers, 'id');
                $seenIds = [];
                foreach ($oldForm['signers'] as $sid) {
                    if ($sid === '') {
                        $oldSigners[] = '';
                    } elseif (is_string($sid) && in_array($sid, $allowedIds, true) && !in_array($sid, $seenIds, true)) {
                        $oldSigners[] = $sid;
                        $seenIds[] = $sid;
                    }
                }
            }
        }

        $this->render('document/create', [
            'pageTitle'      => 'Meminta Dokumen - Tandaku',
            'activeMenu'     => 'dokumen',
            'userName'       => $userName,
            'userRole'       => $userRole,
            'signers'        => $signers,
            'categories'     => self::ALLOWED_SUBMISSION_CATEGORIES,
            'flowModes'      => self::ALLOWED_FLOW_MODES,
            'oldTitle'       => $oldTitle,
            'oldCategory'    => $oldCategory,
            'oldFlowMode'    => $oldFlowMode,
            'oldSigners'     => array_slice($oldSigners, 0, 4),
            'maxSigners'     => min(4, count($signers)),
            'maxUploadBytes' => $maxUploadBytes,
            'maxUploadLabel' => $maxUploadLabel,
            'csrfToken'      => Csrf::getToken(),
            'extraStyles'    => ['/assets/css/mahasiswa-submission-revision.css'],
            'extraScripts'   => ['/assets/js/mahasiswa-submission-revision.js'],
        ], 'main');
    }

    // Proses kirim formulir pengajuan dokumen
    public function store(): void
    {
        Auth::requireAuth();

        $user = Auth::user();
        $userRole = $user['role'] ?? 'mahasiswa';
        if (!in_array($userRole, ['mahasiswa', 'mahasiswa_berpangkat', 'dosen'], true) || !Auth::can('ajukan_dokumen')) {
            Session::setFlash('danger', 'Akses ditolak: peran Anda tidak memiliki izin mengajukan dokumen.');
            $this->redirect('/dokumen');
            return;
        }

        $maxUploadBytes = $this->maxUploadBytes();
        $maxUploadLabel = $this->maxUploadLabel($maxUploadBytes);

        $contentLength = (int) ($_SERVER['CONTENT_LENGTH'] ?? 0);
        $postMaxBytes = $this->parseIniBytes((string) ini_get('post_max_size'));
        if (empty($_POST) && empty($_FILES) && $postMaxBytes > 0 && $contentLength > $postMaxBytes) {
            Session::setFlash('danger', "Ukuran berkas PDF tidak boleh melebihi {$maxUploadLabel}.");
            $this->redirect('/minta');
            return;
        }

        $csrfToken = $this->scalarInput($_POST, '_csrf_token');
        if (!Csrf::validate($csrfToken)) {
            Session::setFlash('danger', 'Sesi formulir kedaluwarsa. Silakan ulangi kembali.');
            $this->redirect('/minta');
            return;
        }

        $title = $this->scalarInput($_POST, 'title');
        $rawCategory = $this->scalarInput($_POST, 'category');
        $customCategory = trim($this->scalarInput($_POST, 'category_custom'));
        if ($rawCategory === 'Lainnya') {
            $category = $customCategory !== '' ? mb_substr($customCategory, 0, 80, 'UTF-8') : 'Lainnya';
        } else {
            $category = in_array($rawCategory, self::ALLOWED_SUBMISSION_CATEGORIES, true)
                ? $rawCategory
                : 'Administrasi Akademik';
        }
        $rawFlowMode = $this->scalarInput($_POST, 'flow_mode');
        $flowMode = array_key_exists($rawFlowMode, self::ALLOWED_FLOW_MODES)
            ? $rawFlowMode
            : 'berjenjang';

        $allowedSigners = $this->signerCatalogForUser($user);
        $allowedSignerIds = array_column($allowedSigners, 'id');
        $selfSignerIds = $this->selfSignerIdsForUser($user);

        $rawSigners = $_POST['signers'] ?? null;
        $signers = [];
        $preservedSigners = [];
        $hasInvalidSigner = false;
        $hasSelfSigner = false;
        $hasDuplicateSigner = false;
        $hasEmptySigner = false;

        if (is_array($rawSigners)) {
            if (count($rawSigners) > 4) {
                $hasInvalidSigner = true;
            }
            foreach ($rawSigners as $entry) {
                if (!is_scalar($entry)) {
                    $hasInvalidSigner = true;
                    continue;
                }
                $sid = trim((string) $entry);
                if ($sid === '') {
                    $hasEmptySigner = true;
                    if (count($preservedSigners) < 4) {
                        $preservedSigners[] = '';
                    }
                    continue;
                }
                if (in_array($sid, $selfSignerIds, true)) {
                    $hasSelfSigner = true;
                    if (count($preservedSigners) < 4) {
                        $preservedSigners[] = '';
                    }
                    continue;
                }
                if (!in_array($sid, $allowedSignerIds, true)) {
                    $hasInvalidSigner = true;
                    if (count($preservedSigners) < 4) {
                        $preservedSigners[] = '';
                    }
                    continue;
                }
                if (in_array($sid, $signers, true)) {
                    $hasDuplicateSigner = true;
                    if (count($preservedSigners) < 4) {
                        $preservedSigners[] = '';
                    }
                    continue;
                }
                $signers[] = $sid;
                if (count($preservedSigners) < 4) {
                    $preservedSigners[] = $sid;
                }
            }
        }

        $saveOldInput = static function () use ($title, $category, $flowMode, $preservedSigners): void {
            Session::set('_old_minta_form', [
                'title'     => $title,
                'category'  => $category,
                'flow_mode' => $flowMode,
                'signers'   => array_slice($preservedSigners, 0, 4),
            ]);
        };

        if ($title === '') {
            $saveOldInput();
            Session::setFlash('danger', 'Judul dokumen wajib diisi.');
            $this->redirect('/minta');
            return;
        }
        if (mb_strlen($title, 'UTF-8') > 200) {
            $saveOldInput();
            Session::setFlash('danger', 'Judul dokumen maksimal 200 karakter.');
            $this->redirect('/minta');
            return;
        }

        if (!is_array($rawSigners)) {
            $saveOldInput();
            Session::setFlash('danger', 'Format urutan penandatangan tidak valid.');
            $this->redirect('/minta');
            return;
        }

        if ($hasSelfSigner) {
            $saveOldInput();
            Session::setFlash('danger', 'Anda tidak dapat memilih diri sendiri sebagai penandatangan dokumen yang Anda ajukan.');
            $this->redirect('/minta');
            return;
        }

        if ($hasInvalidSigner) {
            $saveOldInput();
            Session::setFlash('danger', 'Pilihan penandatangan tidak valid.');
            $this->redirect('/minta');
            return;
        }

        if ($hasDuplicateSigner) {
            $saveOldInput();
            Session::setFlash('danger', 'Setiap urutan penandatangan harus dipilih untuk orang yang berbeda.');
            $this->redirect('/minta');
            return;
        }

        if ($hasEmptySigner) {
            $saveOldInput();
            $msg = empty($signers)
                ? 'Urutan penandatangan harus ditentukan minimal 1 dan maksimal 4 orang yang valid.'
                : 'Harap pilih penandatangan untuk setiap urutan yang ditambahkan.';
            Session::setFlash('danger', $msg);
            $this->redirect('/minta');
            return;
        }

        // Batasi 1 sampai 4 penandatangan valid
        if (empty($signers) || count($signers) > 4) {
            $saveOldInput();
            Session::setFlash('danger', 'Urutan penandatangan harus ditentukan minimal 1 dan maksimal 4 orang yang valid.');
            $this->redirect('/minta');
            return;
        }

        // Validasi berkas PDF wajib (ekstensi, MIME, ukuran efektif, dan header %PDF-)
        if (!isset($_FILES['document_file']) || !is_array($_FILES['document_file'])) {
            $saveOldInput();
            Session::setFlash('danger', 'Berkas PDF wajib diunggah.');
            $this->redirect('/minta');
            return;
        }

        $uploadError = (int) ($_FILES['document_file']['error'] ?? UPLOAD_ERR_NO_FILE);
        if ($uploadError === UPLOAD_ERR_NO_FILE) {
            $saveOldInput();
            Session::setFlash('danger', 'Berkas PDF wajib diunggah.');
            $this->redirect('/minta');
            return;
        }
        if ($uploadError === UPLOAD_ERR_INI_SIZE || $uploadError === UPLOAD_ERR_FORM_SIZE) {
            $saveOldInput();
            Session::setFlash('danger', "Ukuran berkas PDF tidak boleh melebihi {$maxUploadLabel}.");
            $this->redirect('/minta');
            return;
        }
        if ($uploadError !== UPLOAD_ERR_OK) {
            $saveOldInput();
            Session::setFlash('danger', 'Gagal mengunggah berkas PDF. Silakan coba kembali.');
            $this->redirect('/minta');
            return;
        }

        $tmpPath = (string) ($_FILES['document_file']['tmp_name'] ?? '');
        $origName = (string) ($_FILES['document_file']['name'] ?? 'dokumen.pdf');
        $fileSize = (int) ($_FILES['document_file']['size'] ?? 0);

        if ($tmpPath === '' || !is_uploaded_file($tmpPath) || $fileSize <= 0) {
            $saveOldInput();
            Session::setFlash('danger', 'Berkas PDF tidak valid atau kosong.');
            $this->redirect('/minta');
            return;
        }

        if ($fileSize > $maxUploadBytes) {
            $saveOldInput();
            Session::setFlash('danger', "Ukuran berkas PDF tidak boleh melebihi {$maxUploadLabel}.");
            $this->redirect('/minta');
            return;
        }

        $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $mime = $finfo->file($tmpPath);
        $header = is_readable($tmpPath) ? file_get_contents($tmpPath, false, null, 0, 5) : '';

        if ($ext !== 'pdf' || $mime !== 'application/pdf' || $header !== '%PDF-') {
            $saveOldInput();
            Session::setFlash('danger', 'Berkas wajib berformat PDF yang valid.');
            $this->redirect('/minta');
            return;
        }

        $storageDir = dirname(__DIR__, 2) . '/storage/uploads';
        if (!is_dir($storageDir) && !mkdir($storageDir, 0750, true) && !is_dir($storageDir)) {
            $saveOldInput();
            Session::setFlash('danger', 'Gagal menyiapkan penyimpanan berkas PDF. Silakan coba kembali.');
            $this->redirect('/minta');
            return;
        }

        $storedName = bin2hex(random_bytes(16)) . '.pdf';
        $destPath = $storageDir . DIRECTORY_SEPARATOR . $storedName;
        if (!move_uploaded_file($tmpPath, $destPath)) {
            $saveOldInput();
            Session::setFlash('danger', 'Gagal menyimpan berkas PDF yang diunggah. Silakan coba kembali.');
            $this->redirect('/minta');
            return;
        }

        // Opsi kompresi otomatis PDF sebelum masuk ke antrean pengesahan
        if ($this->scalarInput($_POST, 'auto_compress') === '1') {
            try {
                $rawUploaded = file_get_contents($destPath);
                if (is_string($rawUploaded)) {
                    $compRes = \App\Services\PdfToolkit::compress($rawUploaded, 'medium');
                    if (!$compRes['already_optimal'] && $compRes['compressed_bytes'] > 0) {
                        file_put_contents($destPath, $compRes['bytes'], LOCK_EX);
                        $fileSize = $compRes['compressed_bytes'];
                    }
                }
            } catch (Throwable) {
                // Abaikan bila struktur PDF tidak bisa dikompres; tetap gunakan berkas asli
            }
        }

        $sizeLabel = $fileSize >= 1048576
            ? number_format($fileSize / 1048576, 1) . ' MB'
            : max(1, (int) round($fileSize / 1024)) . ' KB';
        $uploadedName = basename($origName);

        Session::remove('_old_minta_form');

        $doc = Document::recordSubmission($user, [
            'title'       => $title,
            'category'    => $category,
            'flow_mode'   => $flowMode,
            'signers'     => $signers,
            'size'        => $sizeLabel,
            'file_name'   => $uploadedName,
            'stored_file' => $storedName,
        ]);
        $docId = $doc['id'];

        $this->notifyOnSubmission($user, $doc);

        Session::setFlash('success', "Dokumen '{$title}' ({$docId}) berhasil diajukan dan masuk ke antrean verifikasi.");
        $this->redirect('/dokumen');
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
        $policyMax = 2 * 1024 * 1024;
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

    private function selfSignerIdsForUser(array $user): array
    {
        $userEmail = strtolower(trim((string) ($user['email'] ?? '')));
        if ($userEmail === '') {
            return [];
        }

        $ids = [];
        foreach (Document::signersDirectory() as $signer) {
            if ($signer['email'] !== '' && strtolower($signer['email']) === $userEmail) {
                $ids[] = $signer['id'];
            }
        }
        return $ids;
    }

    private function signerCatalogForUser(array $user): array
    {
        $selfIds = $this->selfSignerIdsForUser($user);
        $list = [];
        foreach (Document::signersDirectory() as $signer) {
            if (in_array($signer['id'], $selfIds, true)) {
                continue;
            }
            $list[] = [
                'id'    => $signer['id'],
                'name'  => $signer['name'],
                'role'  => $signer['role'],
                'stage' => $signer['stage'] ?? $signer['role'],
                'email' => $signer['email'] ?? '',
            ];
        }
        return $list;
    }

    /**
     * Petakan email & nama penandatangan direktori ke user_id PostgreSQL sebenarnya.
     *
     * @param array<int, string> $emails
     * @param array<int, string> $names
     * @return array{by_email: array<string, int>, by_name: array<string, int>}
     */
    private function lookupUserIdsByEmailOrName(array $emails, array $names): array
    {
        $byEmail = [];
        $byName = [];

        $cleanEmails = [];
        foreach ($emails as $email) {
            $norm = strtolower(trim($email));
            if ($norm !== '' && !in_array($norm, $cleanEmails, true)) {
                $cleanEmails[] = $norm;
            }
        }

        $cleanNames = [];
        foreach ($names as $name) {
            $norm = mb_strtolower(trim($name), 'UTF-8');
            if ($norm !== '' && !in_array($norm, $cleanNames, true)) {
                $cleanNames[] = $norm;
            }
        }

        if (empty($cleanEmails) && empty($cleanNames)) {
            return ['by_email' => $byEmail, 'by_name' => $byName];
        }

        try {
            $db = Database::getConnection();
            if (!$db) {
                return ['by_email' => $byEmail, 'by_name' => $byName];
            }

            $whereParts = [];
            $params = [];
            if (!empty($cleanEmails)) {
                $phs = [];
                foreach ($cleanEmails as $idx => $em) {
                    $ph = ':em_' . $idx;
                    $phs[] = $ph;
                    $params[$ph] = $em;
                }
                $whereParts[] = 'LOWER(email) IN (' . implode(', ', $phs) . ')';
            }
            if (!empty($cleanNames)) {
                $phs = [];
                foreach ($cleanNames as $idx => $nm) {
                    $ph = ':nm_' . $idx;
                    $phs[] = $ph;
                    $params[$ph] = $nm;
                }
                $whereParts[] = 'LOWER(TRIM(name)) IN (' . implode(', ', $phs) . ')';
            }

            $stmt = $db->prepare("
                SELECT id, LOWER(email) AS email_key, LOWER(TRIM(name)) AS name_key
                FROM users
                WHERE " . implode(' OR ', $whereParts) . "
                ORDER BY (role IN ('dosen', 'mahasiswa_berpangkat')) DESC, id ASC
            ");
            foreach ($params as $ph => $val) {
                $stmt->bindValue($ph, $val, PDO::PARAM_STR);
            }
            $stmt->execute();

            foreach ($stmt->fetchAll() as $row) {
                $uid = (int) ($row['id'] ?? 0);
                if ($uid <= 0) {
                    continue;
                }
                $eKey = (string) ($row['email_key'] ?? '');
                $nKey = (string) ($row['name_key'] ?? '');
                if ($eKey !== '' && !isset($byEmail[$eKey])) {
                    $byEmail[$eKey] = $uid;
                }
                if ($nKey !== '' && !isset($byName[$nKey])) {
                    $byName[$nKey] = $uid;
                }
            }
        } catch (Throwable) {
            // Fallback tetap aman ke stage/SLA default bila database tidak tersedia
        }

        return ['by_email' => $byEmail, 'by_name' => $byName];
    }

    /**
     * Lampirkan estimasi durasi TTD per dosen ke daftar pemilih penandatangan.
     *
     * @param array<int, array<string, mixed>> $signers
     * @return array<int, array<string, mixed>>
     */
    private function attachEstimatesToSigners(array $signers): array
    {
        if (empty($signers)) {
            return [];
        }

        $emails = array_map(static fn(array $s): string => (string) ($s['email'] ?? ''), $signers);
        $names = array_map(static fn(array $s): string => (string) ($s['name'] ?? ''), $signers);
        $lookup = $this->lookupUserIdsByEmailOrName($emails, $names);

        $signerIds = [];
        $stageByUser = [];
        $resolvedUidByKey = [];

        foreach ($signers as $idx => $s) {
            $emailKey = strtolower(trim((string) ($s['email'] ?? '')));
            $nameKey = mb_strtolower(trim((string) ($s['name'] ?? '')), 'UTF-8');
            $uid = $lookup['by_email'][$emailKey] ?? ($lookup['by_name'][$nameKey] ?? 0);
            $resolvedUidByKey[$idx] = $uid;
            if ($uid > 0) {
                $signerIds[] = $uid;
                $stageByUser[$uid] = (string) ($s['stage'] ?? $s['role'] ?? '');
            }
        }

        $estimateMap = !empty($signerIds)
            ? SigningDurationEstimator::estimateMapForUsers($signerIds, $stageByUser)
            : [];

        $enriched = [];
        foreach ($signers as $idx => $s) {
            $uid = $resolvedUidByKey[$idx] ?? 0;
            $stageName = (string) ($s['stage'] ?? $s['role'] ?? '');
            $est = ($uid > 0 && isset($estimateMap[$uid]))
                ? $estimateMap[$uid]
                : SigningDurationEstimator::estimateForUser(0, $stageName);

            unset($s['email']);
            $s['user_id'] = $uid;
            $s['estimate_hours'] = (float) ($est['avg_hours'] ?? SigningDurationEstimator::DEFAULT_SLA_HOURS);
            $s['estimate_label'] = (string) ($est['label'] ?? '± 3,0 Hari');
            $s['estimate_short'] = (string) ($est['short_label'] ?? '~3,0h');
            $s['sample_count'] = (int) ($est['sample_count'] ?? 0);
            $s['estimate_basis'] = (string) ($est['basis_text'] ?? 'Standar SLA prodi (3 Hari)');
            $s['estimate_source'] = (string) ($est['source'] ?? 'default_sla');
            $enriched[] = $s;
        }

        return $enriched;
    }

    /**
     * Lampirkan estimasi durasi per penandatangan dan total waktu TTD ke daftar template dokumen.
     *
     * @param array<int, array<string, mixed>> $templates
     * @return array<int, array<string, mixed>>
     */
    private function enrichTemplatesWithEstimates(array $templates): array
    {
        if (empty($templates)) {
            return [];
        }

        $dirById = [];
        foreach (Document::signersDirectory() as $entry) {
            $dirById[(string) $entry['id']] = $entry;
        }

        $emails = [];
        $names = [];
        foreach ($templates as $tpl) {
            foreach ((array) ($tpl['signer_ids'] ?? []) as $sid) {
                $dirEntry = $dirById[(string) $sid] ?? null;
                if ($dirEntry !== null && !empty($dirEntry['email'])) {
                    $emails[] = (string) $dirEntry['email'];
                }
            }
            foreach ((array) ($tpl['signers_detail'] ?? []) as $sd) {
                if (!empty($sd['name'])) {
                    $names[] = (string) $sd['name'];
                }
            }
        }

        $lookup = $this->lookupUserIdsByEmailOrName($emails, $names);

        $allUserIds = [];
        $stageByUser = [];
        foreach ($templates as $tpl) {
            $signerIds = array_values((array) ($tpl['signer_ids'] ?? []));
            foreach ((array) ($tpl['signers_detail'] ?? []) as $sIdx => $sd) {
                $sid = (string) ($signerIds[$sIdx] ?? '');
                $dirEmail = strtolower(trim((string) ($dirById[$sid]['email'] ?? '')));
                $nameKey = mb_strtolower(trim((string) ($sd['name'] ?? '')), 'UTF-8');
                $uid = ($dirEmail !== '' ? ($lookup['by_email'][$dirEmail] ?? 0) : 0);
                if ($uid <= 0 && $nameKey !== '') {
                    $uid = $lookup['by_name'][$nameKey] ?? 0;
                }
                if ($uid > 0) {
                    $allUserIds[] = $uid;
                    $stageByUser[$uid] = (string) ($sd['stage'] ?? $sd['role'] ?? '');
                }
            }
        }

        $estimateMap = !empty($allUserIds)
            ? SigningDurationEstimator::estimateMapForUsers($allUserIds, $stageByUser)
            : [];

        $enriched = [];
        foreach ($templates as $tpl) {
            $signerIds = array_values((array) ($tpl['signer_ids'] ?? []));
            $updatedSigners = [];
            $tplUserIds = [];
            $fallbackHours = 0.0;
            $hasUnmatchedUser = false;

            foreach ((array) ($tpl['signers_detail'] ?? []) as $sIdx => $sd) {
                $sid = (string) ($signerIds[$sIdx] ?? '');
                $dirEmail = strtolower(trim((string) ($dirById[$sid]['email'] ?? '')));
                $nameKey = mb_strtolower(trim((string) ($sd['name'] ?? '')), 'UTF-8');
                $uid = ($dirEmail !== '' ? ($lookup['by_email'][$dirEmail] ?? 0) : 0);
                if ($uid <= 0 && $nameKey !== '') {
                    $uid = $lookup['by_name'][$nameKey] ?? 0;
                }

                $stageName = (string) ($sd['stage'] ?? $sd['role'] ?? '');
                $est = ($uid > 0 && isset($estimateMap[$uid]))
                    ? $estimateMap[$uid]
                    : SigningDurationEstimator::estimateForUser(0, $stageName);

                if ($uid > 0) {
                    $tplUserIds[] = $uid;
                } else {
                    $hasUnmatchedUser = true;
                    $fallbackHours += (float) ($est['avg_hours'] ?? SigningDurationEstimator::DEFAULT_SLA_HOURS);
                }

                $sd['estimate_hours'] = (float) ($est['avg_hours'] ?? SigningDurationEstimator::DEFAULT_SLA_HOURS);
                $sd['estimate_label'] = (string) ($est['label'] ?? '± 3,0 Hari');
                $sd['estimate_short'] = (string) ($est['short_label'] ?? '~3,0h');
                $sd['sample_count'] = (int) ($est['sample_count'] ?? 0);
                $sd['estimate_basis'] = (string) ($est['basis_text'] ?? 'Standar SLA prodi (3 Hari)');
                $updatedSigners[] = $sd;
            }

            $totalEst = SigningDurationEstimator::estimateTotalForSigners($tplUserIds, 'sequential');
            if ($hasUnmatchedUser && empty($tplUserIds)) {
                $totalEst['source_summary'] = 'Berdasarkan standar SLA prodi (3 Hari per tahap)';
            }

            $sumSignerHours = round(array_sum(array_map(
                static fn(array $sd): float => (float) ($sd['estimate_hours'] ?? 0.0),
                $updatedSigners
            )), 2);

            if (!empty($updatedSigners) && ($hasUnmatchedUser || abs($sumSignerHours - (float) ($totalEst['total_hours'] ?? 0.0)) > 0.01)) {
                $totalEst['total_hours'] = $sumSignerHours;
                $totalEst['total_days'] = round($sumSignerHours / 24.0, 2);
                $totalEst['label'] = SigningDurationEstimator::formatDuration($sumSignerHours, true);
            }

            $tpl['signers_detail'] = $updatedSigners;
            $tpl['estimate_total_hours'] = (float) ($totalEst['total_hours'] ?? 0.0);
            $tpl['estimate_total_label'] = (string) ($totalEst['label'] ?? '± 3,0 Hari');
            $tpl['estimate_source_summary'] = (string) ($totalEst['source_summary'] ?? 'Standar SLA prodi (3 Hari per tahap)');
            $enriched[] = $tpl;
        }

        return $enriched;
    }

    // Pratinjau berkas PDF inline setelah otorisasi pemilik / penandatangan / admin verifikator terverifikasi (GET /dokumen/pratinjau?id=...)
    public function preview(): void
    {
        Auth::requireAuth();

        $user = Auth::user();
        $userRole = $user['role'] ?? 'mahasiswa';
        $isAdmin = Document::isAdminRole($userRole);

        $docId = $this->scalarInput($_GET, 'id');
        $doc = Document::findForUser($docId, $user);

        if ($doc === null) {
            http_response_code(403);
            header('Content-Type: text/plain; charset=utf-8');
            echo 'Dokumen tidak ditemukan atau Anda tidak memiliki hak akses untuk melihat berkas ini.';
            exit;
        }

        $requestedFile = $this->scalarInput($_GET, 'file');
        // Admin hanya meninjau PDF pengajuan asli (tanpa mendekripsi berkas final .enc)
        $resolved = $this->resolveDocumentPdf($doc, $requestedFile, !$isAdmin);
        if (!$resolved['ok']) {
            http_response_code(422);
            header('Content-Type: text/plain; charset=utf-8');
            echo $resolved['error'];
            exit;
        }

        $pdfBytes = $resolved['bytes'];
        $safeFilename = $resolved['filename'];

        header('Content-Type: application/pdf');
        header('Content-Disposition: inline; filename="' . $safeFilename . '"');
        header('Content-Length: ' . strlen($pdfBytes));
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: private, no-store, max-age=0');
        echo $pdfBytes;
        exit;
    }

    // Unduh berkas PDF resmi setelah otorisasi dokumen terverifikasi
    public function download(): void
    {
        Auth::requireAuth();

        $user = Auth::user();
        $userRole = $user['role'] ?? 'mahasiswa';

        // Sesuai AGENTS.md §2 & §6.4: Admin (Super Admin & Admin Prodi) hanya metadata dan audit, tidak boleh mengunduh isi dokumen
        if (Document::isAdminRole($userRole)) {
            Session::setFlash('danger', 'Akses ditolak: Admin hanya dapat melihat metadata dokumen, bukan mengunduh isi berkas.');
            $this->redirect('/dokumen');
            return;
        }

        $docId = $this->scalarInput($_GET, 'id');
        $doc = Document::findForUser($docId, $user);

        if ($doc === null) {
            Session::setFlash('danger', 'Dokumen tidak ditemukan atau Anda tidak memiliki hak akses untuk mengunduh berkas ini.');
            $this->redirect('/dokumen');
            return;
        }

        // Hanya pengaju (pemilik dokumen) yang boleh mengunduh berkas; penandatangan hanya boleh melihat pratinjau
        if (!Document::isOwnerUser($doc, $user)) {
            Session::setFlash('danger', 'Akses ditolak: Hanya pengaju (pemilik dokumen) yang dapat mengunduh berkas. Penandatangan hanya dapat melihat pratinjau.');
            $this->redirect('/dokumen');
            return;
        }

        $requestedFile = $this->scalarInput($_GET, 'file');
        $resolved = $this->resolveDocumentPdf($doc, $requestedFile);
        if (!$resolved['ok']) {
            Session::setFlash('danger', $resolved['error']);
            $this->redirect('/dokumen');
            return;
        }

        $pdfBytes = $resolved['bytes'];
        $safeFilename = $resolved['filename'];

        header('Content-Type: application/pdf');
        header('Content-Disposition: attachment; filename="' . $safeFilename . '"');
        header('Content-Length: ' . strlen($pdfBytes));
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: private, no-store, max-age=0');
        echo $pdfBytes;
        exit;
    }

    /**
     * Unduh dokumen dengan pengaturan ukuran (kompresi) dan/atau penggabungan (merge) PDF tambahan.
     * Endpoint: POST /dokumen/unduh-kustom
     */
    public function downloadCustom(): void
    {
        Auth::requireAuth();

        $user = Auth::user();
        $userRole = $user['role'] ?? 'mahasiswa';
        if (Document::isAdminRole($userRole)) {
            Session::setFlash('danger', 'Akses ditolak: Admin hanya dapat melihat metadata dokumen, bukan mengunduh isi berkas.');
            $this->redirect('/dokumen');
            return;
        }

        $csrfToken = $this->scalarInput($_POST, '_csrf_token');
        if (!Csrf::validate($csrfToken)) {
            Session::setFlash('danger', 'Sesi formulir kedaluwarsa. Silakan ulangi kembali.');
            $this->redirect('/dokumen');
            return;
        }

        $docId = $this->scalarInput($_POST, 'doc_id');
        $doc = Document::findForUser($docId, $user);
        if ($doc === null) {
            Session::setFlash('danger', 'Dokumen tidak ditemukan atau Anda tidak memiliki hak akses untuk mengunduh berkas ini.');
            $this->redirect('/dokumen');
            return;
        }

        // Hanya pengaju (pemilik dokumen) yang boleh mengunduh berkas; penandatangan hanya boleh melihat pratinjau
        if (!Document::isOwnerUser($doc, $user)) {
            Session::setFlash('danger', 'Akses ditolak: Hanya pengaju (pemilik dokumen) yang dapat mengunduh berkas. Penandatangan hanya dapat melihat pratinjau.');
            $this->redirect('/dokumen');
            return;
        }

        $resolved = $this->resolveDocumentPdf($doc);
        if (!$resolved['ok']) {
            Session::setFlash('danger', $resolved['error']);
            $this->redirect('/dokumen');
            return;
        }

        $pdfBytes = $resolved['bytes'];
        $safeFilename = $resolved['filename'];

        // 1. Jika opsi Merge Dokumen diaktifkan, gabungkan berkas tambahan yang valid (maks. 5 berkas / 10 MB total)
        $mergeEnabled = $this->scalarInput($_POST, 'merge_enabled') === '1';
        $didMerge = false;
        if ($mergeEnabled && isset($_FILES['merge_files']) && is_array($_FILES['merge_files']['name'] ?? null)) {
            $mergeInputs = [$pdfBytes];
            $files = $_FILES['merge_files'];
            $count = count($files['name']);
            $finfo = new \finfo(FILEINFO_MIME_TYPE);
            $extraFileCount = 0;
            $extraTotalBytes = 0;

            for ($i = 0; $i < $count; $i++) {
                $err = (int) ($files['error'][$i] ?? UPLOAD_ERR_NO_FILE);
                if ($err === UPLOAD_ERR_NO_FILE) {
                    continue;
                }
                $extraFileCount++;
                if ($extraFileCount > 5) {
                    Session::setFlash('danger', 'Maksimal 5 berkas PDF tambahan yang dapat digabungkan sekaligus.');
                    $this->redirect('/dokumen');
                    return;
                }
                if ($err !== UPLOAD_ERR_OK) {
                    Session::setFlash('danger', 'Gagal mengunggah salah satu berkas PDF tambahan untuk digabungkan.');
                    $this->redirect('/dokumen');
                    return;
                }
                $tmpPath = (string) ($files['tmp_name'][$i] ?? '');
                $origName = (string) ($files['name'][$i] ?? '');
                $size = (int) ($files['size'][$i] ?? 0);
                $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
                $mime = $tmpPath !== '' && is_file($tmpPath) ? (string) $finfo->file($tmpPath) : '';
                $extraBytes = ($tmpPath !== '' && is_readable($tmpPath)) ? file_get_contents($tmpPath) : false;

                if (
                    $ext !== 'pdf'
                    || $mime !== 'application/pdf'
                    || $size <= 0
                    || $size > 2097152
                    || !is_string($extraBytes)
                    || !str_starts_with(ltrim(substr($extraBytes, 0, 1024)), '%PDF-')
                ) {
                    Session::setFlash('danger', 'Setiap berkas tambahan untuk Gabung Dokumen wajib berupa PDF valid (maks. 2 MB).');
                    $this->redirect('/dokumen');
                    return;
                }
                $extraTotalBytes += strlen($extraBytes);
                if ($extraTotalBytes > 10485760) {
                    Session::setFlash('danger', 'Total ukuran berkas tambahan maksimal 10 MB.');
                    $this->redirect('/dokumen');
                    return;
                }
                $mergeInputs[] = $extraBytes;
            }

            if (count($mergeInputs) >= 2) {
                try {
                    $merged = \App\Services\PdfToolkit::merge($mergeInputs);
                    $pdfBytes = $merged['bytes'];
                    $didMerge = true;
                    $base = pathinfo($safeFilename, PATHINFO_FILENAME) ?: 'dokumen';
                    $safeFilename = $base . '_merged.pdf';
                } catch (Throwable $e) {
                    error_log('Tandaku PDF merge gagal: ' . $e->getMessage());
                    Session::setFlash('danger', 'Gagal menggabungkan berkas PDF. Pastikan seluruh berkas tidak rusak atau terenkripsi.');
                    $this->redirect('/dokumen');
                    return;
                }
            }
        }

        // Kompres ukuran PDF secara lossless hanya bila ukuran berkas saat ini melebihi target pengguna
        $sizeUnit = strtolower($this->scalarInput($_POST, 'size_unit')) === 'kb' ? 'kb' : 'mb';
        $rawTarget = $this->scalarInput($_POST, 'target_size');
        if ($rawTarget === '') {
            $rawTarget = $this->scalarInput($_POST, 'target_mb');
        }
        if ($sizeUnit === 'kb') {
            $targetKb = max(50.0, min(10240.0, (float) ($rawTarget ?: '500')));
            $targetBytes = (int) round($targetKb * 1024);
        } else {
            $targetMb = max(0.5, min(10.0, (float) ($rawTarget ?: '1')));
            $targetBytes = (int) round($targetMb * 1048576);
        }
        $level = $targetBytes <= 1048576 ? 'high' : ($targetBytes <= 3145728 ? 'medium' : 'low');

        $didCompress = false;
        if (strlen($pdfBytes) > $targetBytes) {
            try {
                $comp = \App\Services\PdfToolkit::compress($pdfBytes, $level);
                if (!$comp['already_optimal'] && $comp['compressed_bytes'] > 0) {
                    $pdfBytes = $comp['bytes'];
                    $didCompress = true;
                }
            } catch (Throwable $e) {
                error_log('Tandaku PDF compress gagal: ' . $e->getMessage());
            }
        }

        // Keamanan (CRIT-02): HANYA daftarkan varian lossless 'compressed' murni dari PDF final asli.
        // JANGAN PERNAH mendaftarkan hasil merge PDF eksternal ke document_export_variants agar
        // halaman tambahan buatan klien tidak dapat mem-bypass Verifikasi Publik.
        if ($didCompress && !$didMerge && !$mergeEnabled && $pdfBytes !== $resolved['bytes'] && strtoupper((string) ($doc['status'] ?? '')) === 'SELESAI') {
            try {
                $variantHash = \App\Services\HashMachine::compute($pdfBytes)['document_hash'] ?? '';
                if ($variantHash !== '') {
                    Document::recordExportVariantByDocCode(
                        (string) ($doc['id'] ?? ''),
                        $variantHash,
                        'compressed',
                        isset($user['id']) ? (int) $user['id'] : null
                    );
                }
            } catch (Throwable) {
                // Abaikan jika gagal menghitung/mencatat varian
            }
        }

        header('Content-Type: application/pdf');
        header('Content-Disposition: attachment; filename="' . str_replace('"', '', $safeFilename) . '"');
        header('Content-Length: ' . strlen($pdfBytes));
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: private, no-store, max-age=0');
        echo $pdfBytes;
        exit;
    }

    /**
     * Resolusi byte PDF dokumen secara aman di memori (dekripsi AES-256-GCM .enc jika final, atau berkas unggahan, atau receipt fallback).
     *
     * @return array{ok: bool, bytes: string, filename: string, error: string}
     */
    private function resolveDocumentPdf(array $doc, string $requestedFile = '', bool $allowDecrypt = true): array
    {
        $selectedEntry = $doc['files'][0] ?? null;
        if ($requestedFile !== '') {
            foreach ($doc['files'] ?? [] as $f) {
                if (($f['name'] ?? '') === $requestedFile) {
                    $selectedEntry = $f;
                    break;
                }
            }
        }

        $selectedFile = (string) ($selectedEntry['name'] ?? ($doc['id'] . '.pdf'));
        $safeFilename = preg_replace('/[^A-Za-z0-9._\-]+/', '_', basename($selectedFile));
        if (!is_string($safeFilename) || $safeFilename === '') {
            $safeFilename = (string) ($doc['id'] ?? 'dokumen') . '.pdf';
        }
        if (!str_ends_with(strtolower($safeFilename), '.pdf')) {
            $safeFilename .= '.pdf';
        }

        if (
            $allowDecrypt
            && !empty($doc['encrypted_file'])
            && !empty($doc['encrypted_key'])
            && !empty($doc['iv'])
            && !empty($doc['auth_tag'])
            && ($requestedFile === '' || $selectedEntry === ($doc['files'][0] ?? null))
        ) {
            $decrypted = \App\Services\EncryptMachine::decryptFromStorage(
                (string) $doc['encrypted_file'],
                (string) $doc['encrypted_key'],
                (string) $doc['iv'],
                (string) $doc['auth_tag']
            );
            if ($decrypted === null) {
                return [
                    'ok'       => false,
                    'bytes'    => '',
                    'filename' => $safeFilename,
                    'error'    => 'Integritas berkas terenkripsi (.enc) tidak valid atau gagal didekripsi.',
                ];
            }
            return [
                'ok'       => true,
                'bytes'    => $decrypted,
                'filename' => $safeFilename,
                'error'    => '',
            ];
        }

        if (is_array($selectedEntry) && !empty($selectedEntry['stored_file'])) {
            $storageDir = realpath(dirname(__DIR__, 2) . '/storage/uploads');
            $storedBase = basename((string) $selectedEntry['stored_file']);
            if ($storageDir !== false && preg_match('/^[a-f0-9]{32}\.pdf$/', $storedBase) === 1) {
                $storedPath = $storageDir . DIRECTORY_SEPARATOR . $storedBase;
                if (is_file($storedPath) && is_readable($storedPath)) {
                    $raw = file_get_contents($storedPath);
                    if (is_string($raw) && str_starts_with($raw, '%PDF-')) {
                        return [
                            'ok'       => true,
                            'bytes'    => $raw,
                            'filename' => $safeFilename,
                            'error'    => '',
                        ];
                    }
                }
            }
        }

        return [
            'ok'       => true,
            'bytes'    => $this->buildReceiptPdf($doc, $safeFilename),
            'filename' => $safeFilename,
            'error'    => '',
        ];
    }

    private function notifyOnSubmission(array $user, array $doc): void
    {
        // Notifikasi pengaju & penandatangan tahap aktif sudah dikirim secara atomik oleh sp_submit_document().
        return;
    }

    private function templateCatalog(?array $user = null): array
    {
        $directory = [];
        foreach (Document::signersDirectory() as $entry) {
            $directory[$entry['id']] = $entry;
        }

        $selfIds = $user !== null ? $this->selfSignerIdsForUser($user) : [];

        $rawTemplates = [];
        foreach (\App\Models\DocumentTemplate::all(true) as $dt) {
            $flowLabels = [];
            foreach ($dt['signer_ids'] ?? [] as $sid) {
                $flowLabels[] = isset($directory[(string) $sid])
                    ? (string) ($directory[(string) $sid]['stage'] ?? $directory[(string) $sid]['name'])
                    : 'Dosen';
            }
            $rawTemplates[] = [
                'slug'            => $dt['slug'],
                'title'           => $dt['title'],
                'category'        => $dt['category'],
                'doc_category'    => $dt['category'],
                'status'          => 'Aktif',
                'description'     => $dt['description'] !== '' ? $dt['description'] : 'Template resmi yang diterbitkan Admin Tandaku.',
                'flow'            => !empty($flowLabels) ? $flowLabels : ['Dosen'],
                'signer_ids'      => $dt['signer_ids'],
                'reviewer'        => $dt['creator_name'] ?? 'Admin',
                'version_number'  => 'Resmi',
                'updated_iso'     => $dt['updated_at'],
                'updated_display' => date('d-m-Y', strtotime((string) $dt['updated_at'])),
                'letter_number'   => 'TEMPLATE-RESMI',
                'body_paragraph'  => $dt['description'] !== '' ? $dt['description'] : 'Dokumen template resmi jurusan.',
                'stored_pdf_file' => $dt['stored_pdf_file'],
                'fields'          => $dt['fields'],
                'is_db_template'  => true,
            ];
        }

        $catalog = [];

        foreach ($rawTemplates as $tpl) {
            $filteredIds = [];
            $filteredFlow = [];
            foreach ($tpl['signer_ids'] as $i => $sid) {
                $sidStr = (string) $sid;
                if (!isset($directory[$sidStr]) || in_array($sidStr, $selfIds, true)) {
                    continue;
                }
                $filteredIds[] = $sidStr;
                $filteredFlow[] = (string) ($directory[$sidStr]['stage'] ?? ($tpl['flow'][$i] ?? 'Dosen'));
            }
            if (empty($filteredIds)) {
                // REG-03: fallback dinamis ke dosen aktif dari PostgreSQL (bukan hardcoded ['3', '4'])
                $fallbackIds = Document::defaultDosenSignerIds(2, $selfIds);
                foreach ($fallbackIds as $fid) {
                    $filteredIds[] = $fid;
                    $filteredFlow[] = (string) ($directory[$fid]['stage'] ?? 'Dosen');
                }
            }
            $tpl['signer_ids'] = $filteredIds;
            $tpl['flow'] = $filteredFlow;

            $signersDetail = [];
            foreach ($tpl['signer_ids'] as $sid) {
                if (isset($directory[$sid])) {
                    $signersDetail[] = [
                        'stage'    => $directory[$sid]['stage'],
                        'name'     => $directory[$sid]['name'],
                        'role'     => $directory[$sid]['role'],
                        'nip'      => $directory[$sid]['nip'] ?? '198001012005011001',
                        'id_label' => $directory[$sid]['id_label'] ?? 'NIP',
                    ];
                }
            }
            $tpl['badge'] = $tpl['status'];
            $tpl['version'] = $tpl['version_number'] . ' | Diperbarui ' . $tpl['updated_display'];
            $tpl['signers_detail'] = $signersDetail;
            $catalog[] = $tpl;
        }

        return $catalog;
    }

    private function filterTemplates(array $catalog, array $query): array
    {
        $allowedStatuses = ['Baru Diperbarui', 'Aktif'];
        $statusRaw = $this->scalarInput($query, 'status');
        $statusFilter = '';
        foreach ($allowedStatuses as $allowed) {
            if (strcasecmp($allowed, $statusRaw) === 0) {
                $statusFilter = $allowed;
                break;
            }
        }

        $categoriesMap = [];
        foreach ($catalog as $tpl) {
            $cat = trim((string) ($tpl['category'] ?? ''));
            if ($cat !== '') {
                $categoriesMap[$cat] = true;
            }
        }
        $categories = array_keys($categoriesMap);
        sort($categories, SORT_NATURAL | SORT_FLAG_CASE);

        $categoryRaw = $this->scalarInput($query, 'category');
        $categoryFilter = '';
        foreach ($categories as $cat) {
            if (strcasecmp($cat, $categoryRaw) === 0) {
                $categoryFilter = $cat;
                break;
            }
        }

        $parseDate = static function (string $val): string {
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $val)) {
                return '';
            }
            $dt = \DateTimeImmutable::createFromFormat('!Y-m-d', $val);
            if (!$dt || $dt->format('Y-m-d') !== $val) {
                return '';
            }
            return $dt->format('Y-m-d');
        };

        $dateFrom = $parseDate($this->scalarInput($query, 'date_from'));
        $dateTo = $parseDate($this->scalarInput($query, 'date_to'));
        if ($dateFrom !== '' && $dateTo !== '' && $dateFrom > $dateTo) {
            [$dateFrom, $dateTo] = [$dateTo, $dateFrom];
        }
        $searchQuery = $this->scalarInput($query, 'q');
        $searchLower = mb_strtolower($searchQuery, 'UTF-8');

        $items = array_values(array_filter($catalog, static function (array $tpl) use (
            $statusFilter,
            $categoryFilter,
            $dateFrom,
            $dateTo,
            $searchLower
        ): bool {
            if ($statusFilter !== '' && strcasecmp((string) ($tpl['status'] ?? ''), $statusFilter) !== 0) {
                return false;
            }
            if ($categoryFilter !== '' && strcasecmp((string) ($tpl['category'] ?? ''), $categoryFilter) !== 0) {
                return false;
            }
            $iso = (string) ($tpl['updated_iso'] ?? '');
            if ($dateFrom !== '' && ($iso === '' || $iso < $dateFrom)) {
                return false;
            }
            if ($dateTo !== '' && ($iso === '' || $iso > $dateTo)) {
                return false;
            }
            if ($searchLower !== '') {
                $haystack = mb_strtolower(implode(' ', [
                    (string) ($tpl['title'] ?? ''),
                    (string) ($tpl['category'] ?? ''),
                    (string) ($tpl['description'] ?? ''),
                    (string) ($tpl['reviewer'] ?? ''),
                    (string) ($tpl['version'] ?? ''),
                    implode(' ', $tpl['flow'] ?? []),
                ]), 'UTF-8');
                if (!str_contains($haystack, $searchLower)) {
                    return false;
                }
            }
            return true;
        }));

        $hasFilters = ($statusFilter !== '' || $categoryFilter !== '' || $dateFrom !== '' || $dateTo !== '' || $searchQuery !== '');

        return [
            'items'       => $items,
            'statuses'    => $allowedStatuses,
            'categories'  => $categories,
            'has_filters' => $hasFilters,
            'filters'     => [
                'status'    => $statusFilter,
                'category'  => $categoryFilter,
                'date_from' => $dateFrom,
                'date_to'   => $dateTo,
                'q'         => $searchQuery,
            ],
        ];
    }

    private function findTemplateBySlugOrTitle(string $slug, string $title, ?array $user = null): ?array
    {
        $catalog = $this->templateCatalog($user);
        if ($slug !== '') {
            foreach ($catalog as $tpl) {
                if (strcasecmp($tpl['slug'], $slug) === 0) {
                    if ($title !== '' && strcasecmp($tpl['title'], $title) !== 0) {
                        return null;
                    }
                    return $tpl;
                }
            }
            return null;
        }
        if ($title !== '') {
            foreach ($catalog as $tpl) {
                if (strcasecmp($tpl['title'], $title) === 0) {
                    return $tpl;
                }
            }
        }
        return null;
    }

    private function studentProfileForUser(array $user): array
    {
        $email = strtolower(trim((string) ($user['email'] ?? '')));
        $role = (string) ($user['role'] ?? 'mahasiswa');
        $userName = (string) ($user['name'] ?? 'Pengguna');

        $nim = trim((string) ($user['nim_nip'] ?? ($user['nim'] ?? '')));
        if ($nim === '') {
            $nim = $role === 'dosen'
                ? '197805122003121002'
                : ($email === 'kahim@stu.pnj.ac.id' ? '2207411015' : '2207411028');
        }

        $prodi = trim((string) ($user['prodi'] ?? ''));
        if ($prodi === '') {
            $prodi = $role === 'dosen' ? 'Dosen Jurusan TIK' : 'D4 Teknik Informatika';
        }

        $entryDate = trim((string) ($user['tanggal_masuk'] ?? ''));
        $effectiveKelas = \App\Models\User::resolveEffectiveKelas(
            (string) ($user['kelas'] ?? 'TI-3A'),
            $entryDate,
            $prodi
        );
        if ($effectiveKelas === '') {
            $effectiveKelas = 'TI-3A';
        }
        $semNum = $entryDate !== ''
            ? \App\Models\User::calculateSemesterFromEntryDate($entryDate)
            : (($parsedK = \App\Models\User::parseStructuredKelas($effectiveKelas)) !== null ? (int) $parsedK['semester'] : 3);
        $romanSem = [
            1 => 'Semester I (Satu)',
            2 => 'Semester II (Dua)',
            3 => 'Semester III (Tiga)',
            4 => 'Semester IV (Empat)',
            5 => 'Semester V (Lima)',
            6 => 'Semester VI (Enam)',
            7 => 'Semester VII (Tujuh)',
            8 => 'Semester VIII (Delapan)',
        ];

        return [
            'role'        => $role,
            'name'        => $userName,
            'nim'         => $nim,
            'prodi'       => $prodi,
            'kelas'       => $effectiveKelas,
            'email'       => $email,
            'jurusan'     => 'Jurusan Teknik Informatika & Komputer (TIK)',
            'institution' => 'Politeknik Negeri Jakarta',
            'semester'    => $role === 'dosen'
                ? 'Dosen Pengajar'
                : ($romanSem[$semNum] ?? ('Semester ' . $semNum)),
            'date'        => date('d-m-Y'),
        ];
    }

    private function scalarInput(array $source, string $key, string $default = ''): string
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

    private function buildTemplatePdf(array $template, array $studentData): string
    {
        if (!empty($template['is_db_template']) && !empty($template['stored_pdf_file'])) {
            return \App\Models\DocumentTemplate::buildFilledPdf($template, $studentData);
        }

        $escPdf = static function (string $text): string {
            $ascii = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $text);
            if ($ascii === false) {
                $ascii = $text;
            }
            $ascii = preg_replace('/[^\x20-\x7E]/', '', $ascii) ?? '';
            return str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $ascii);
        };

        $estimateWidth = static function (string $text, float $fontSize): float {
            $ascii = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $text);
            if ($ascii === false) {
                $ascii = $text;
            }
            $len = strlen($ascii);
            $units = 0.0;
            for ($i = 0; $i < $len; $i++) {
                $ch = $ascii[$i];
                if (str_contains('il.,:;!|\' ()[]', $ch)) {
                    $units += 0.29;
                } elseif (str_contains('MWmw@%', $ch)) {
                    $units += 0.80;
                } elseif ($ch >= 'A' && $ch <= 'Z') {
                    $units += 0.66;
                } else {
                    $units += 0.53;
                }
            }
            return $units * $fontSize;
        };

        $drawText = static function (string $font, float $size, float $x, float $y, string $text) use ($escPdf): string {
            $sizeStr = rtrim(rtrim(number_format($size, 2, '.', ''), '0'), '.');
            $xStr = rtrim(rtrim(number_format($x, 2, '.', ''), '0'), '.');
            $yStr = rtrim(rtrim(number_format($y, 2, '.', ''), '0'), '.');
            return sprintf("/%s %s Tf 1 0 0 1 %s %s Tm (%s) Tj\n", $font, $sizeStr, $xStr, $yStr, $escPdf($text));
        };

        $drawCentered = static function (string $font, float $size, float $centerX, float $y, string $text, float $minX = 40.0, float $maxX = 555.0) use ($estimateWidth, $drawText): string {
            $w = $estimateWidth($text, $size);
            $x = max($minX, min($maxX - min($w, $maxX - $minX), $centerX - ($w / 2.0)));
            return $drawText($font, $size, $x, $y, $text);
        };

        $isDosenSubmitter = (($studentData['role'] ?? '') === 'dosen');
        $docTitle = (string) ($template['title'] ?? 'Surat Pengajuan');
        $letterNo = (string) ($template['letter_number'] ?? '-');
        $dateText = 'Depok, ' . (string) ($studentData['date'] ?? date('d-m-Y'));

        // Wajib diawali "BT\n/F1 11 Tf\n" agar kompatibel penuh dengan ProsesKriptografi::applyFooterWatermarkIfSupported()
        $stream = "BT\n/F1 11 Tf\n";

        // Kop Surat Resmi Jurusan TIK PNJ
        $stream .= $drawCentered('F1', 9.0, 297.5, 792.0, 'KEMENTERIAN PENDIDIKAN TINGGI, SAINS, DAN TEKNOLOGI');
        $stream .= $drawCentered('F2', 13.0, 297.5, 776.0, 'POLITEKNIK NEGERI JAKARTA');
        $stream .= $drawCentered('F2', 11.0, 297.5, 761.0, 'JURUSAN TEKNIK INFORMATIKA DAN KOMPUTER');
        $stream .= $drawCentered('F1', 8.5, 297.5, 748.0, 'Jalan Prof. Dr. G.A. Siwabessy, Kampus UI Depok 16425 - Laman: www.pnj.ac.id');
        $stream .= $drawText('F1', 9.0, 50.0, 736.0, str_repeat('=', 86));

        // Nomor, Lampiran, Perihal, & Tanggal
        $stream .= $drawText('F1', 10.5, 50.0, 714.0, 'Nomor');
        $stream .= $drawText('F1', 10.5, 115.0, 714.0, ': ' . $letterNo);
        $stream .= $drawText('F1', 10.5, 405.0, 714.0, $dateText);

        $stream .= $drawText('F1', 10.5, 50.0, 699.0, 'Lampiran');
        $stream .= $drawText('F1', 10.5, 115.0, 699.0, ': -');

        $stream .= $drawText('F1', 10.5, 50.0, 684.0, 'Perihal');
        $stream .= $drawText('F2', 10.5, 115.0, 684.0, ': ' . $docTitle);

        // Judul Surat
        $stream .= $drawCentered('F2', 12.0, 297.5, 654.0, strtoupper($docTitle));

        // Pembuka & Tabel Identitas Pengaju
        $stream .= $drawText('F1', 10.5, 50.0, 628.0, 'Yang bertanda tangan di bawah ini menerangkan dengan sebenarnya bahwa:');

        $metaRows = [
            [$isDosenSubmitter ? 'Nama Pengaju' : 'Nama Mahasiswa', (string) ($studentData['name'] ?? '-'), true],
            [$isDosenSubmitter ? 'NIP' : 'NIM', (string) ($studentData['nim'] ?? '-'), false],
            ['Program Studi', (string) ($studentData['prodi'] ?? '-'), false],
            ['Jurusan', (string) ($studentData['jurusan'] ?? '-'), false],
            [$isDosenSubmitter ? 'Status' : 'Semester', (string) ($studentData['semester'] ?? '-'), false],
        ];

        $y = 606.0;
        foreach ($metaRows as [$label, $val, $boldVal]) {
            $stream .= $drawText('F1', 10.5, 64.0, $y, $label);
            $wrappedVal = explode("\n", wordwrap(': ' . $val, 58, "\n", true));
            foreach ($wrappedVal as $vIdx => $vLine) {
                $valFont = ($boldVal && $vIdx === 0) ? 'F2' : 'F1';
                $stream .= $drawText($valFont, 10.5, 182.0, $y, $vLine);
                $y -= 15.5;
            }
        }

        // Paragraf Isi & Penutup
        $y -= 8.0;
        $bodyLines = explode("\n", wordwrap((string) ($template['body_paragraph'] ?? ''), 78, "\n", true));
        foreach ($bodyLines as $bLine) {
            if (trim($bLine) === '') {
                continue;
            }
            $stream .= $drawText('F1', 10.5, 50.0, $y, $bLine);
            $y -= 15.0;
        }

        $y -= 6.0;
        $closingLines = explode("\n", wordwrap('Demikian surat keterangan ini dibuat dengan sebenarnya untuk dapat dipergunakan sebagaimana mestinya.', 78, "\n", true));
        foreach ($closingLines as $cLine) {
            $stream .= $drawText('F1', 10.5, 50.0, $y, $cLine);
            $y -= 15.0;
        }

        // Blok Kolom Tanda Tangan Resmi (Jabatan di atas -> Ruang Kosong TTD -> Nama & NIP/NIM di bawah)
        $signers = array_values($template['signers_detail'] ?? []);
        $signerCount = count($signers);

        if ($signerCount > 0) {
            $formatStageHeading = static function (array $s): string {
                $rawStage = trim((string) ($s['stage'] ?? ''));
                if (strcasecmp($rawStage, 'Pengesahan Kajur') === 0) {
                    return 'Ketua Jurusan TIK';
                }
                if (strcasecmp($rawStage, 'Koordinator Prodi') === 0) {
                    return 'Koordinator Program Studi';
                }
                if (strcasecmp($rawStage, 'Ketua Himpunan') === 0) {
                    return 'Ketua Himpunan Mahasiswa TIK';
                }
                return $rawStage !== '' ? $rawStage : (string) ($s['role'] ?? 'Penandatangan');
            };

            $cleanPrintedName = static function (string $name): string {
                $cleaned = trim((string) preg_replace('/\s*\([^)]*\)/', '', $name));
                return $cleaned !== '' ? $cleaned : trim($name);
            };

            // Susun penempatan kolom (maks 2 kolom per baris agar ruang TTD lebar & tidak saling bertabrakan)
            $blocks = [];
            $minRow1TopY = $signerCount >= 3 ? 280.0 : 160.0;
            $row1TopY = max($minRow1TopY, min($y - 18.0, $signerCount >= 3 ? 368.0 : 348.0));
            $ttdGap = $signerCount >= 3 ? 68.0 : 72.0;

            if ($signerCount === 1) {
                $blocks[] = ['signer' => $signers[0], 'cx' => 430.0, 'minX' => 315.0, 'maxX' => 545.0, 'topY' => $row1TopY, 'salutation' => 'Mengetahui / Menyetujui,'];
            } elseif ($signerCount === 2) {
                $blocks[] = ['signer' => $signers[0], 'cx' => 165.0, 'minX' => 50.0, 'maxX' => 280.0, 'topY' => $row1TopY, 'salutation' => 'Menyetujui,'];
                $blocks[] = ['signer' => $signers[1], 'cx' => 430.0, 'minX' => 315.0, 'maxX' => 545.0, 'topY' => $row1TopY, 'salutation' => 'Mengetahui,'];
            } elseif ($signerCount === 3) {
                $row2TopY = $row1TopY - ($ttdGap + 62.0);
                $blocks[] = ['signer' => $signers[0], 'cx' => 165.0, 'minX' => 50.0, 'maxX' => 280.0, 'topY' => $row1TopY, 'salutation' => 'Menyetujui,'];
                $blocks[] = ['signer' => $signers[1], 'cx' => 430.0, 'minX' => 315.0, 'maxX' => 545.0, 'topY' => $row1TopY, 'salutation' => 'Menyetujui,'];
                $blocks[] = ['signer' => $signers[2], 'cx' => 297.5, 'minX' => 180.0, 'maxX' => 415.0, 'topY' => $row2TopY, 'salutation' => 'Mengesahkan,'];
            } else {
                $row2TopY = $row1TopY - ($ttdGap + 62.0);
                $blocks[] = ['signer' => $signers[0], 'cx' => 165.0, 'minX' => 50.0, 'maxX' => 280.0, 'topY' => $row1TopY, 'salutation' => 'Menyetujui,'];
                $blocks[] = ['signer' => $signers[1], 'cx' => 430.0, 'minX' => 315.0, 'maxX' => 545.0, 'topY' => $row1TopY, 'salutation' => 'Menyetujui,'];
                $blocks[] = ['signer' => $signers[2], 'cx' => 165.0, 'minX' => 50.0, 'maxX' => 280.0, 'topY' => $row2TopY, 'salutation' => 'Mengetahui,'];
                $blocks[] = ['signer' => $signers[3], 'cx' => 430.0, 'minX' => 315.0, 'maxX' => 545.0, 'topY' => $row2TopY, 'salutation' => 'Mengesahkan,'];
            }

            foreach ($blocks as $blk) {
                $sInfo = $blk['signer'];
                $cx = $blk['cx'];
                $minX = $blk['minX'];
                $maxX = $blk['maxX'];
                $bTop = $blk['topY'];

                $stageHeading = $formatStageHeading($sInfo);
                $printedName = $cleanPrintedName((string) ($sInfo['name'] ?? '-'));
                $idLabel = (string) ($sInfo['id_label'] ?? 'NIP');
                $idNumber = (string) ($sInfo['nip'] ?? '-');

                $stageY = $bTop - 14.0;
                $nameY = $stageY - $ttdGap;
                $nipY = $nameY - 13.5;

                $stream .= $drawCentered('F1', 9.5, $cx, $bTop, $blk['salutation'], $minX, $maxX);
                $stream .= $drawCentered('F2', 10.0, $cx, $stageY, $stageHeading, $minX, $maxX);
                $stream .= $drawCentered('F2', 10.0, $cx, $nameY, $printedName, $minX, $maxX);
                $stream .= $drawCentered('F1', 9.5, $cx, $nipY, $idLabel . '. ' . $idNumber, $minX, $maxX);
            }
        }

        $stream .= "ET\n";

        $objects = [];
        $objects[] = "1 0 obj\n<< /Type /Catalog /Pages 2 0 R >>\nendobj\n";
        $objects[] = "2 0 obj\n<< /Type /Pages /Kids [3 0 R] /Count 1 >>\nendobj\n";
        $objects[] = "3 0 obj\n<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Contents 4 0 R /Resources << /Font << /F1 5 0 R /F2 6 0 R >> >> >>\nendobj\n";
        $objects[] = "4 0 obj\n<< /Length " . strlen($stream) . " >>\nstream\n" . $stream . "endstream\nendobj\n";
        $objects[] = "5 0 obj\n<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>\nendobj\n";
        $objects[] = "6 0 obj\n<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold >>\nendobj\n";

        $pdf = "%PDF-1.4\n";
        $offsets = [0];
        foreach ($objects as $obj) {
            $offsets[] = strlen($pdf);
            $pdf .= $obj;
        }
        $xrefPos = strlen($pdf);
        $pdf .= "xref\n0 " . (count($objects) + 1) . "\n";
        $pdf .= "0000000000 65535 f \n";
        for ($i = 1; $i <= count($objects); $i++) {
            $pdf .= sprintf("%010d 00000 n \n", $offsets[$i]);
        }
        $pdf .= "trailer\n<< /Size " . (count($objects) + 1) . " /Root 1 0 R >>\n";
        $pdf .= "startxref\n{$xrefPos}\n%%EOF";

        return $pdf;
    }

    private function buildReceiptPdf(array $doc, string $fileName): string
    {
        $lines = [
            'TANDAKU - JURUSAN TIK POLITEKNIK NEGERI JAKARTA',
            ['label' => 'ID Dokumen', 'value' => (string) ($doc['id'] ?? '-')],
            ['label' => 'Judul', 'value' => (string) ($doc['title'] ?? '-')],
            ['label' => 'Berkas', 'value' => $fileName],
            ['label' => 'Pemilik', 'value' => (string) ($doc['owner'] ?? '-')],
            ['label' => 'Tanggal', 'value' => (string) ($doc['submitted_at'] ?? '-')],
            ['label' => 'Status', 'value' => (string) ($doc['status'] ?? '-')],
        ];

        return $this->buildSimplePdfFromLines($lines);
    }

    private function buildSimplePdfFromLines(array $lines): string
    {
        $escPdf = static function (string $text): string {
            $ascii = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $text);
            if ($ascii === false) {
                $ascii = $text;
            }
            return str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $ascii);
        };

        $stream = "BT\n/F1 11 Tf\n";
        $y = 770;
        $lineHeight = 16;

        foreach ($lines as $entry) {
            if ($y < 52) {
                break;
            }
            if (is_array($entry)) {
                $label = (string) ($entry['label'] ?? '');
                $value = ': ' . (string) ($entry['value'] ?? '-');
                $wrappedVal = explode("\n", wordwrap($value, 54, "\n", true));
                $stream .= sprintf("1 0 0 1 50 %d Tm (%s) Tj\n", $y, $escPdf($label));
                foreach ($wrappedVal as $valLine) {
                    if ($y < 52) {
                        break;
                    }
                    $stream .= sprintf("1 0 0 1 160 %d Tm (%s) Tj\n", $y, $escPdf($valLine));
                    $y -= $lineHeight;
                }
            } else {
                $wrapped = explode("\n", wordwrap((string) $entry, 74, "\n", true));
                foreach ($wrapped as $textLine) {
                    if ($y < 52) {
                        break;
                    }
                    $stream .= sprintf("1 0 0 1 50 %d Tm (%s) Tj\n", $y, $escPdf($textLine));
                    $y -= $lineHeight;
                }
            }
        }
        $stream .= "ET\n";

        $objects = [];
        $objects[] = "1 0 obj\n<< /Type /Catalog /Pages 2 0 R >>\nendobj\n";
        $objects[] = "2 0 obj\n<< /Type /Pages /Kids [3 0 R] /Count 1 >>\nendobj\n";
        $objects[] = "3 0 obj\n<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Contents 4 0 R /Resources << /Font << /F1 5 0 R >> >> >>\nendobj\n";
        $objects[] = "4 0 obj\n<< /Length " . strlen($stream) . " >>\nstream\n" . $stream . "endstream\nendobj\n";
        $objects[] = "5 0 obj\n<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>\nendobj\n";

        $pdf = "%PDF-1.4\n";
        $offsets = [0];
        foreach ($objects as $obj) {
            $offsets[] = strlen($pdf);
            $pdf .= $obj;
        }
        $xrefPos = strlen($pdf);
        $pdf .= "xref\n0 " . (count($objects) + 1) . "\n";
        $pdf .= "0000000000 65535 f \n";
        for ($i = 1; $i <= count($objects); $i++) {
            $pdf .= sprintf("%010d 00000 n \n", $offsets[$i]);
        }
        $pdf .= "trailer\n<< /Size " . (count($objects) + 1) . " /Root 1 0 R >>\n";
        $pdf .= "startxref\n{$xrefPos}\n%%EOF";

        return $pdf;
    }
}
