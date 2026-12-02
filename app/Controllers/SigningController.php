<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Helpers\Auth;
use App\Helpers\Csrf;
use App\Helpers\Session;
use App\Models\Document;
use App\Models\User;
use App\Services\ProsesKriptografi;
use App\Services\QrCodeService;
use Throwable;

class SigningController extends Controller
{
    // Halaman Antrean Dokumen & Bulk Sign (Dosen / Mahasiswa Berpangkat) atau Pemantauan Berkas (Admin Jurusan)
    public function index(): void
    {
        Auth::requireAuth();

        $user = Auth::user();
        $userName = $user['name'] ?? 'Pengguna';
        $userRole = $user['role'] ?? 'mahasiswa';

        if (Document::isAdminRole($userRole)) {
            $prodiScope = Document::resolveAdminProdiScope($user);
            $monitoring = Document::adminMonitoringDocuments($_GET, $prodiScope);

            $this->render('signing/index', [
                'pageTitle'        => 'Pemantauan Berkas Antrean - Tandaku',
                'activeMenu'       => 'pemantauan',
                'searchAction'     => '/pemantauan',
                'userName'         => $userName,
                'userRole'         => $userRole,
                'isAdmin'          => true,
                'pendingDocuments' => $monitoring['items'],
                'pendingCount'     => $monitoring['pending_count'],
                'categories'       => $monitoring['categories'],
                'filters'          => $monitoring['filters'],
                'hasFilters'       => $monitoring['has_filters'],
                'pagination'       => $monitoring['pagination'],
                'extraStyles'      => ['/assets/css/admin-monitoring.css'],
                'extraScripts'     => ['/assets/js/admin-monitoring.js'],
            ], 'main');
            return;
        }

        if (!in_array($userRole, ['dosen', 'mahasiswa_berpangkat'], true)) {
            Session::setFlash('danger', 'Akses ditolak: hanya Dosen dan penandatangan berwenang yang dapat mengakses halaman Pengesahan PDF.');
            $this->redirect('/dokumen');
            return;
        }

        if (!User::hasActiveSigningAuthority($user)) {
            Session::setFlash('danger', 'Masa jabatan penandatangan Anda telah berakhir sehingga hak menandatangani dicabut.');
            $this->redirect('/dokumen');
            return;
        }

        // Bila parameter ?id= diberikan, tampilkan halaman Pengesahan PDF (Frames 2 & 3: 34:8735 & 34:8783)
        $requestedId = $this->scalarInput($_GET, 'id');
        if ($requestedId !== '') {
            $this->detail();
            return;
        }

        $queueDocuments = Document::signingQueueForUser($user);
        $result = Document::filterAndPaginate($queueDocuments, $_GET, true);

        $modeParam = strtolower($this->scalarInput($_GET, 'mode'));
        $bulkFlag = $this->scalarInput($_GET, 'bulk');
        $bulkMode = ($modeParam === 'bulk' || $bulkFlag === '1');

        $selectedIds = $this->extractSelectedIds($_GET['selected'] ?? null);
        if (!empty($selectedIds)) {
            $bulkMode = true;
        }

        $this->render('signing/index', [
            'pageTitle'    => 'Antrean Dokumen - Tandaku',
            'activeMenu'   => 'pengesahan',
            'searchAction' => '/pengesahan',
            'userName'     => $userName,
            'userRole'     => $userRole,
            'isAdmin'      => false,
            'documents'    => $result['items'],
            'categories'   => $result['categories'],
            'filters'      => $result['filters'],
            'hasFilters'   => $result['has_filters'],
            'pagination'   => $result['pagination'],
            'bulkMode'     => $bulkMode,
            'selectedIds'  => $selectedIds,
            'pinLock'      => User::getPinLockStatus($user),
            'extraStyles'  => ['/assets/css/dosen-signing.css'],
            'extraScripts' => ['/assets/js/dosen-signing.js'],
        ], 'main');
    }

    // Halaman detail Pengesahan PDF dengan input PIN 6-digit dan form Tolak / Minta Revisi (Figma 34:8735 & 34:8783)
    public function detail(): void
    {
        Auth::requireAuth();

        $user = Auth::user();
        $userName = $user['name'] ?? 'Pengguna';
        $userRole = $user['role'] ?? 'mahasiswa';

        if (!in_array($userRole, ['dosen', 'mahasiswa_berpangkat'], true)) {
            Session::setFlash('danger', 'Akses ditolak: Anda tidak memiliki izin untuk membuka halaman Pengesahan PDF.');
            $this->redirect('/dokumen');
            return;
        }

        if (!User::hasActiveSigningAuthority($user)) {
            Session::setFlash('danger', 'Masa jabatan penandatangan Anda telah berakhir sehingga hak menandatangani dicabut.');
            $this->redirect('/pengesahan');
            return;
        }

        $docId = $this->scalarInput($_GET, 'id');
        if ($docId === '') {
            $this->redirect('/pengesahan');
            return;
        }

        // Cegah Mahasiswa Berpangkat membuka halaman pengesahan untuk dokumen miliknya sendiri
        $ownCheck = Document::findForUser($docId, $user);
        if (
            $ownCheck !== null
            && strtolower(trim((string) ($ownCheck['owner_email'] ?? ''))) === strtolower(trim((string) ($user['email'] ?? '')))
        ) {
            Session::setFlash('danger', 'Anda tidak diperbolehkan menandatangani dokumen yang Anda ajukan sendiri.');
            $this->redirect('/pengesahan');
            return;
        }

        $doc = Document::findForSigning($docId, $user);
        if ($doc === null) {
            Session::setFlash('danger', 'Dokumen tidak ditemukan atau tidak ditugaskan kepada Anda untuk disahkan.');
            $this->redirect('/pengesahan');
            return;
        }

        if (($doc['status'] ?? '') !== 'MENUNGGU TTD' || empty($doc['is_active_signer'])) {
            Session::setFlash('info', 'Dokumen ini tidak sedang menunggu tanda tangan pada tahap aktif Anda.');
            $this->redirect('/pelacakan/detail?id=' . rawurlencode($doc['id']));
            return;
        }

        $pinState = 'empty';

        $oldRejectForm = Session::get('_old_reject_form', []);
        Session::remove('_old_reject_form');
        if (!is_array($oldRejectForm)) {
            $oldRejectForm = [];
        }

        $rawBytes = $this->resolveSourcePdfBytes($doc, $user);
        $totalPages = max(1, count(\App\Services\HashMachine::extractDeterministicPages($rawBytes)));

        $sigState = User::getSignatureState($user);
        $activeSignatureSrc = (string) ($sigState['preview_src'] ?? '');
        $hasActiveSignature = (($sigState['active_cert'] ?? null) !== null)
            && Document::decodePngDataUri($activeSignatureSrc) !== null;

        $existingStamps = [];
        foreach (Document::signatureStampsForDocument((int) ($doc['db_id'] ?? 0)) as $st) {
            $stInfo = @getimagesizefromstring($st['image']);
            $stAspect = (is_array($stInfo) && (int) ($stInfo[0] ?? 0) > 0 && (int) ($stInfo[1] ?? 0) > 0)
                ? round(((int) $stInfo[1]) / ((int) $stInfo[0]), 6)
                : 0.50;
            $existingStamps[] = [
                'page'     => (int) $st['page'],
                'x'        => (float) $st['x'],
                'y'        => (float) $st['y'],
                'w'        => (float) $st['w'],
                'aspect'   => $stAspect,
                'data_uri' => 'data:image/png;base64,' . base64_encode($st['image']),
            ];
        }

        $anchorContext = $this->buildSignerAnchorContext($user, $doc);

        $this->render('signing/detail', [
            'pageTitle'          => 'Pengesahan PDF - ' . $doc['id'] . ' - Tandaku',
            'activeMenu'         => 'pengesahan',
            'searchAction'       => '/pengesahan',
            'userName'           => $userName,
            'userRole'           => $userRole,
            'doc'                => $doc,
            'totalPages'         => $totalPages,
            'pinState'           => $pinState,
            'pinLock'            => User::getPinLockStatus($user),
            'oldRejectForm'      => $oldRejectForm,
            'pdfPreviewUrl'      => '/pengesahan/preview?id=' . rawurlencode($doc['id']),
            'activeSignatureSrc' => $activeSignatureSrc,
            'hasActiveSignature' => $hasActiveSignature,
            'existingStamps'     => $existingStamps,
            'anchorContext'      => $anchorContext,
            'extraStyles'        => ['/assets/css/dosen-signing.css'],
            'extraScripts'       => ['/assets/js/dosen-signing.js'],
        ], 'main');
    }

    // Sajikan berkas PDF asli untuk pratinjau di halaman Pengesahan PDF (GET /pengesahan/preview?id=...)
    public function previewPdf(): void
    {
        Auth::requireAuth();

        $user = Auth::user();
        $userRole = $user['role'] ?? 'mahasiswa';
        $docId = $this->scalarInput($_GET, 'id');

        if (
            !in_array($userRole, ['dosen', 'mahasiswa_berpangkat'], true)
            || !User::hasActiveSigningAuthority($user)
            || $docId === ''
        ) {
            http_response_code(403);
            exit;
        }

        $ownCheck = Document::findForUser($docId, $user);
        if (
            $ownCheck !== null
            && strtolower(trim((string) ($ownCheck['owner_email'] ?? ''))) === strtolower(trim((string) ($user['email'] ?? '')))
        ) {
            http_response_code(403);
            exit;
        }

        $doc = Document::findForSigning($docId, $user);
        if ($doc === null || ($doc['status'] ?? '') !== 'MENUNGGU TTD' || empty($doc['is_active_signer'])) {
            http_response_code(403);
            exit;
        }

        $pdfBytes = $this->resolveSourcePdfBytes($doc, $user);
        $safeFileName = preg_replace('/[^A-Za-z0-9._\-]+/', '_', (string) ($doc['files'][0]['name'] ?? ($doc['id'] . '.pdf')));
        if (!is_string($safeFileName) || $safeFileName === '') {
            $safeFileName = 'dokumen.pdf';
        }

        header('Content-Type: application/pdf');
        header('Content-Disposition: inline; filename="' . $safeFileName . '"');
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: private, no-store, max-age=0');
        header('Content-Length: ' . strlen($pdfBytes));
        echo $pdfBytes;
        exit;
    }

    // Proses konfirmasi tanda tangan digital dengan PIN 6-digit & finalisasi kriptografis (POST /pengesahan/sign)
    public function sign(): void
    {
        Auth::requireAuth();

        $user = Auth::user();
        $userRole = $user['role'] ?? 'mahasiswa';

        if (!in_array($userRole, ['dosen', 'mahasiswa_berpangkat'], true)) {
            Session::setFlash('danger', 'Akses ditolak: peran Anda tidak diizinkan menandatangani dokumen.');
            $this->redirect('/dokumen');
            return;
        }

        if (!User::hasActiveSigningAuthority($user)) {
            Session::setFlash('danger', 'Masa jabatan penandatangan Anda telah berakhir sehingga hak menandatangani dicabut.');
            $this->redirect('/pengesahan');
            return;
        }

        $csrfToken = $this->scalarInput($_POST, '_csrf_token');
        if (!Csrf::validate($csrfToken)) {
            Session::setFlash('danger', 'Sesi formulir kedaluwarsa. Silakan ulangi kembali.');
            $this->redirect('/pengesahan');
            return;
        }

        $docId = $this->scalarInput($_POST, 'doc_id');
        if ($docId === '') {
            Session::setFlash('danger', 'Identitas dokumen pengesahan tidak valid.');
            $this->redirect('/pengesahan');
            return;
        }

        $ownCheck = Document::findForUser($docId, $user);
        if (
            $ownCheck !== null
            && strtolower(trim((string) ($ownCheck['owner_email'] ?? ''))) === strtolower(trim((string) ($user['email'] ?? '')))
        ) {
            Session::setFlash('danger', 'Anda tidak diperbolehkan menandatangani dokumen yang Anda ajukan sendiri.');
            $this->redirect('/pengesahan');
            return;
        }

        $doc = Document::findForSigning($docId, $user);
        if ($doc === null) {
            Session::setFlash('danger', 'Dokumen tidak ditemukan atau tidak ditugaskan kepada Anda.');
            $this->redirect('/pengesahan');
            return;
        }

        // Idempotency guard (AGENTS.md §4): klik ganda tidak menggandakan tanda tangan
        if (($doc['status'] ?? '') !== 'MENUNGGU TTD' || empty($doc['is_active_signer'])) {
            Session::setFlash('info', "Dokumen {$doc['id']} sudah disahkan sebelumnya atau bukan giliran tahap aktif Anda.");
            $this->redirect('/pengesahan');
            return;
        }

        $visualMode = strtolower($this->scalarInput($_POST, 'visual_mode'));
        if (!in_array($visualMode, ['qr_and_signature', 'signature_only', 'qr_only'], true)) {
            $visualMode = 'qr_and_signature';
        }

        $sigState = User::getSignatureState($user);
        $sigDataUri = (string) ($sigState['preview_src'] ?? '');
        $sigPngBin = Document::decodePngDataUri($sigDataUri);
        if ($visualMode !== 'qr_only' && (($sigState['active_cert'] ?? null) === null || $sigPngBin === null)) {
            Session::setFlash('danger', 'Anda belum memiliki Tanda Tangan Digital aktif. Silakan gambar dan simpan TTD di menu Kelola TTD & PIN terlebih dahulu.');
            $this->redirect('/master-ttd');
            return;
        }

        $pin = $this->extractPinFromPost($_POST);
        $pinVerification = User::verifyPin($user, $pin);
        if (!$pinVerification['ok']) {
            Session::setFlash('danger', $pinVerification['error']);
            $this->redirect('/pengesahan?id=' . rawurlencode($doc['id']));
            return;
        }

        $stampAsset = $this->resolveStampAssetForMode($visualMode, (string) $doc['id'], $sigPngBin, $sigDataUri);
        $stampBin = $stampAsset['bin'];
        $stampDataUri = $stampAsset['data_uri'];

        $rawPdfBytes = $this->resolveSourcePdfBytes($doc, $user);
        $totalPages = max(1, count(\App\Services\HashMachine::extractDeterministicPages($rawPdfBytes)));
        $placement = $this->extractPlacementFromPost($_POST, $totalPages, $stampDataUri);

        $cryptoResult = [];
        $isFinalStep = Document::isFinalSigningStep($doc, $user);
        try {
            if ($isFinalStep) {
                $allStamps = Document::signatureStampsForDocument((int) ($doc['db_id'] ?? 0));
                $allStamps[] = [
                    'image' => $stampBin,
                    'page'  => $placement['page'],
                    'x'     => $placement['x'],
                    'y'     => $placement['y'],
                    'w'     => $placement['w'],
                ];
                $cryptoResult = ProsesKriptografi::finalize($doc, $user, null, null, $allStamps);
            }
            Document::recordSignature($user, $doc, $cryptoResult, $placement);
        } catch (Throwable) {
            $encName = basename((string) ($cryptoResult['encrypted_file'] ?? ''));
            if ($encName !== '') {
                $encPath = dirname(__DIR__, 2) . '/storage/encrypted/' . $encName;
                if (is_file($encPath)) {
                    @unlink($encPath);
                }
            }
            Session::setFlash('danger', 'Terjadi kegagalan saat memproses pengesahan atau finalisasi kriptografis dokumen. Status dokumen tidak diubah.');
            $this->redirect('/pengesahan?id=' . rawurlencode($doc['id']));
            return;
        }

        if ($isFinalStep && !empty($cryptoResult['document_hash'])) {
            $shortHash = substr($cryptoResult['document_hash'], 0, 12);
            Session::setFlash(
                'success',
                "Dokumen '{$doc['title']}' ({$doc['id']}) berhasil disahkan dengan PIN 6-digit dan difinalisasi secara kriptografis (SHA-256: {$shortHash}…)."
            );
        } else {
            Session::setFlash(
                'success',
                "Tahap Anda pada dokumen '{$doc['title']}' ({$doc['id']}) berhasil disahkan dan diteruskan ke penandatangan berikutnya."
            );
        }
        $this->notifyOwnerOnSigning($doc, $user, $isFinalStep);
        $this->redirect('/pengesahan');
    }

    // Proses penandatanganan massal beberapa dokumen sekaligus (POST /pengesahan/bulk)
    public function bulkSign(): void
    {
        Auth::requireAuth();

        $user = Auth::user();
        $userRole = $user['role'] ?? 'mahasiswa';

        if (!in_array($userRole, ['dosen', 'mahasiswa_berpangkat'], true) || !Auth::can('bulk_sign')) {
            Session::setFlash('danger', 'Akses ditolak: peran Anda tidak diizinkan melakukan TTD Massal.');
            $this->redirect('/dokumen');
            return;
        }

        if (!User::hasActiveSigningAuthority($user)) {
            Session::setFlash('danger', 'Masa jabatan penandatangan Anda telah berakhir sehingga hak menandatangani dicabut.');
            $this->redirect('/pengesahan');
            return;
        }

        $csrfToken = $this->scalarInput($_POST, '_csrf_token');
        if (!Csrf::validate($csrfToken)) {
            Session::setFlash('danger', 'Sesi formulir kedaluwarsa. Silakan ulangi kembali.');
            $this->redirect('/pengesahan?mode=bulk');
            return;
        }

        $rawDocIds = $_POST['doc_ids'] ?? null;
        if (!is_array($rawDocIds) || empty($rawDocIds)) {
            Session::setFlash('danger', 'Pilih minimal satu dokumen berstatus Menunggu TTD untuk melakukan TTD Massal.');
            $this->redirect('/pengesahan?mode=bulk');
            return;
        }

        $requestedIds = [];
        foreach ($rawDocIds as $entry) {
            if (!is_scalar($entry)) {
                Session::setFlash('danger', 'Format pilihan dokumen TTD Massal tidak valid.');
                $this->redirect('/pengesahan?mode=bulk');
                return;
            }
            $cleanId = strtoupper(trim((string) $entry));
            if ($cleanId !== '' && !in_array($cleanId, $requestedIds, true)) {
                $requestedIds[] = $cleanId;
            }
        }

        if (empty($requestedIds)) {
            Session::setFlash('danger', 'Pilih minimal satu dokumen berstatus Menunggu TTD untuk melakukan TTD Massal.');
            $this->redirect('/pengesahan?mode=bulk');
            return;
        }

        $validDocs = [];
        foreach ($requestedIds as $reqId) {
            $ownCheck = Document::findForUser($reqId, $user);
            if (
                $ownCheck !== null
                && strtolower(trim((string) ($ownCheck['owner_email'] ?? ''))) === strtolower(trim((string) ($user['email'] ?? '')))
            ) {
                Session::setFlash('danger', 'Anda tidak diperbolehkan menandatangani dokumen yang Anda ajukan sendiri dalam TTD Massal.');
                $this->redirect('/pengesahan?mode=bulk');
                return;
            }

            $doc = Document::findForSigning($reqId, $user);
            if ($doc === null || ($doc['status'] ?? '') !== 'MENUNGGU TTD' || empty($doc['is_active_signer'])) {
                Session::setFlash('danger', "Dokumen {$reqId} tidak valid, tidak berada di tahap aktif Anda, atau tidak berstatus Menunggu TTD.");
                $this->redirect('/pengesahan?mode=bulk');
                return;
            }
            $validDocs[] = $doc;
        }

        $visualMode = strtolower($this->scalarInput($_POST, 'visual_mode'));
        if (!in_array($visualMode, ['qr_and_signature', 'signature_only', 'qr_only'], true)) {
            $visualMode = 'qr_and_signature';
        }

        $sigState = User::getSignatureState($user);
        $sigDataUri = (string) ($sigState['preview_src'] ?? '');
        $sigPngBin = Document::decodePngDataUri($sigDataUri);
        if ($visualMode !== 'qr_only' && (($sigState['active_cert'] ?? null) === null || $sigPngBin === null)) {
            Session::setFlash('danger', 'Anda belum memiliki Tanda Tangan Digital aktif. Silakan gambar dan simpan TTD di menu Kelola TTD & PIN terlebih dahulu.');
            $this->redirect('/master-ttd');
            return;
        }

        $pin = $this->extractPinFromPost($_POST);
        $pinVerification = User::verifyPin($user, $pin);
        if (!$pinVerification['ok']) {
            Session::setFlash('danger', $pinVerification['error']);
            $selectedQuery = implode(',', array_column($validDocs, 'id'));
            $redirectParams = [
                'mode'     => 'bulk',
                'selected' => $selectedQuery,
            ];
            $returnPage = (int) ($this->scalarInput($_POST, 'page') ?: 1);
            if ($returnPage > 1) {
                $redirectParams['page'] = $returnPage;
            }
            $returnPerPage = (int) ($this->scalarInput($_POST, 'per_page') ?: 0);
            if (in_array($returnPerPage, Document::ALLOWED_PER_PAGE, true) && $returnPerPage !== 5) {
                $redirectParams['per_page'] = $returnPerPage;
            }
            $returnSort = strtolower($this->scalarInput($_POST, 'sort'));
            if ($returnSort === 'asc') {
                $redirectParams['sort'] = 'asc';
            }
            $this->redirect('/pengesahan?' . http_build_query($redirectParams));
            return;
        }

        $finalizedBatch = [];
        $finalizedCount = 0;
        try {
            foreach ($validDocs as $docItem) {
                $docStampAsset = $this->resolveStampAssetForMode($visualMode, (string) $docItem['id'], $sigPngBin, $sigDataUri);
                $docStampBin = $docStampAsset['bin'];
                $docPlacement = [
                    'image' => $docStampAsset['data_uri'],
                    'page'  => 1,
                    'x'     => 0.62,
                    'y'     => 0.74,
                    'w'     => $this->computeNaturalSignatureWidth($docStampBin),
                ];

                $isFinal = Document::isFinalSigningStep($docItem, $user);
                $crypto = [];
                if ($isFinal) {
                    $allStamps = Document::signatureStampsForDocument((int) ($docItem['db_id'] ?? 0));
                    $allStamps[] = [
                        'image' => $docStampBin,
                        'page'  => $docPlacement['page'],
                        'x'     => $docPlacement['x'],
                        'y'     => $docPlacement['y'],
                        'w'     => $docPlacement['w'],
                    ];
                    $crypto = ProsesKriptografi::finalize($docItem, $user, null, null, $allStamps);
                    $finalizedCount++;
                }
                $finalizedBatch[] = [
                    'doc'       => $docItem,
                    'crypto'    => $crypto,
                    'placement' => $docPlacement,
                ];
            }
            foreach ($finalizedBatch as $batchEntry) {
                Document::recordSignature($user, $batchEntry['doc'], $batchEntry['crypto'], $batchEntry['placement']);
            }
        } catch (Throwable) {
            // Bersihkan berkas .enc yang sudah telanjur dibuat pada batch ini bila terjadi kegagalan di tengah
            $encDir = dirname(__DIR__, 2) . '/storage/encrypted';
            foreach ($finalizedBatch as $batchEntry) {
                $encName = basename((string) ($batchEntry['crypto']['encrypted_file'] ?? ''));
                if ($encName !== '' && is_file($encDir . DIRECTORY_SEPARATOR . $encName)) {
                    @unlink($encDir . DIRECTORY_SEPARATOR . $encName);
                }
            }
            Session::setFlash('danger', 'Terjadi kegagalan saat memproses TTD Massal. Tidak ada dokumen yang diubah statusnya.');
            $this->redirect('/pengesahan?mode=bulk');
            return;
        }

        $countSigned = count($finalizedBatch);
        foreach ($finalizedBatch as $batchEntry) {
            $isFin = !empty($batchEntry['crypto']);
            $this->notifyOwnerOnSigning($batchEntry['doc'], $user, $isFin);
        }
        $bulkMsg = $finalizedCount > 0
            ? "{$countSigned} dokumen berhasil disahkan secara massal (TTD Massal), termasuk {$finalizedCount} dokumen yang difinalisasi dengan enkripsi AES-256-GCM."
            : "{$countSigned} dokumen berhasil disahkan secara massal (TTD Massal) dan diteruskan ke penandatangan tahap berikutnya.";
        Session::setFlash('success', $bulkMsg);
        $this->redirect('/pengesahan');
    }

    // Proses Tolak / Minta Revisi oleh Dosen / Penandatangan (POST /pengesahan/revisi)
    public function reject(): void
    {
        Auth::requireAuth();

        $user = Auth::user();
        $userRole = $user['role'] ?? 'mahasiswa';

        if (!in_array($userRole, ['dosen', 'mahasiswa_berpangkat'], true) || !Auth::can('catatan_revisi')) {
            Session::setFlash('danger', 'Akses ditolak: peran Anda tidak diizinkan mengirimkan catatan revisi peninjau.');
            $this->redirect('/dokumen');
            return;
        }

        if (!User::hasActiveSigningAuthority($user)) {
            Session::setFlash('danger', 'Masa jabatan penandatangan Anda telah berakhir sehingga hak meminta revisi dicabut.');
            $this->redirect('/pengesahan');
            return;
        }

        $csrfToken = $this->scalarInput($_POST, '_csrf_token');
        if (!Csrf::validate($csrfToken)) {
            Session::setFlash('danger', 'Sesi formulir kedaluwarsa. Silakan ulangi kembali.');
            $this->redirect('/pengesahan');
            return;
        }

        $docId = $this->scalarInput($_POST, 'doc_id');
        if ($docId === '') {
            Session::setFlash('danger', 'Identitas dokumen tidak valid.');
            $this->redirect('/pengesahan');
            return;
        }

        $doc = Document::findForSigning($docId, $user);
        if ($doc === null || ($doc['status'] ?? '') !== 'MENUNGGU TTD' || empty($doc['is_active_signer'])) {
            Session::setFlash('danger', 'Dokumen tidak ditemukan, bukan giliran tahap aktif Anda, atau tidak berstatus Menunggu TTD.');
            $this->redirect('/pengesahan');
            return;
        }

        $revisionTitle = $this->scalarInput($_POST, 'revision_title');
        $revisionComment = $this->scalarInput($_POST, 'revision_comment');

        $saveOldReject = static function () use ($revisionTitle, $revisionComment): void {
            Session::set('_old_reject_form', [
                'revision_title'   => $revisionTitle,
                'revision_comment' => $revisionComment,
            ]);
        };

        if ($revisionTitle === '') {
            $saveOldReject();
            Session::setFlash('danger', 'Pokok catatan revisi wajib diisi.');
            $this->redirect('/pengesahan?id=' . rawurlencode($doc['id']));
            return;
        }

        if (mb_strlen($revisionTitle, 'UTF-8') > 150) {
            $saveOldReject();
            Session::setFlash('danger', 'Pokok catatan revisi maksimal 150 karakter.');
            $this->redirect('/pengesahan?id=' . rawurlencode($doc['id']));
            return;
        }

        if ($revisionComment === '') {
            $saveOldReject();
            Session::setFlash('danger', 'Detail instruksi perbaikan revisi wajib diisi.');
            $this->redirect('/pengesahan?id=' . rawurlencode($doc['id']));
            return;
        }

        if (mb_strlen($revisionComment, 'UTF-8') > 1000) {
            $saveOldReject();
            Session::setFlash('danger', 'Detail instruksi perbaikan revisi maksimal 1000 karakter.');
            $this->redirect('/pengesahan?id=' . rawurlencode($doc['id']));
            return;
        }

        Session::remove('_old_reject_form');

        Document::recordReviewerRevisionRequest($user, $doc, [
            'revision_title'   => $revisionTitle,
            'revision_comment' => $revisionComment,
        ]);

        $this->notifyOwnerOnReject($doc, $user, $revisionTitle);

        Session::setFlash(
            'success',
            "Catatan revisi untuk dokumen '{$doc['title']}' ({$doc['id']}) berhasil dikirimkan kepada mahasiswa pengaju."
        );
        $this->redirect('/pengesahan');
    }

    // Kirim notifikasi pengingat ke dosen penanggung jawab tahap aktif (Super Admin & Admin Prodi)
    public function sendReminder(): void
    {
        Auth::requireAuth();

        $user = Auth::user();
        $userRole = $user['role'] ?? 'mahasiswa';

        if (!Document::isAdminRole($userRole)) {
            Session::setFlash('danger', 'Hanya Admin yang memiliki wewenang mengirimkan notifikasi pengingat.');
            $this->redirect('/dashboard');
            return;
        }

        $csrfToken = $this->scalarInput($_POST, '_csrf_token');
        if (!Csrf::validate($csrfToken)) {
            Session::setFlash('danger', 'Sesi formulir kedaluwarsa. Silakan coba kembali.');
            $this->redirect('/pemantauan');
            return;
        }

        $docId = $this->scalarInput($_POST, 'doc_id');
        if ($docId === '' || Document::findForUser($docId, $user) === null) {
            Session::setFlash('danger', 'Akses ditolak: dokumen tidak ditemukan atau berada di luar cakupan program studi Anda.');
            $this->redirect('/pemantauan');
            return;
        }

        $signerName = $this->scalarInput($_POST, 'signer_name') ?: 'Dosen Penanggung Jawab';
        $docTitle = $this->scalarInput($_POST, 'doc_title');

        Document::recordAdminReminderAudit($user, $docId, $signerName);

        if (class_exists('\\App\\Models\\Notification') && class_exists('\\App\\Core\\Database')) {
            try {
                $pdo = \App\Core\Database::getConnection();
                if ($pdo) {
                    $stmt = $pdo->prepare(
                        "SELECT d.id AS document_id, d.title, ss.assigned_user_id, ss.stage_name
                         FROM documents d
                         JOIN signing_steps ss ON ss.document_id = d.id
                         WHERE d.doc_code = :code AND ss.status = 'active'
                         ORDER BY ss.step_order ASC
                         LIMIT 1"
                    );
                    $stmt->execute([':code' => $docId]);
                    $stepRow = $stmt->fetch(\PDO::FETCH_ASSOC);
                    if ($stepRow && (int) ($stepRow['assigned_user_id'] ?? 0) > 0) {
                        $resolvedTitle = $docTitle !== '' ? $docTitle : (string) ($stepRow['title'] ?? $docId);
                        $stageName = (string) ($stepRow['stage_name'] ?? 'Tahap Aktif');
                        \App\Models\Notification::create(
                            (int) $stepRow['assigned_user_id'],
                            "Pengingat TTD SLA: {$docId}",
                            "Admin Jurusan TIK mengirimkan pengingat pengesahan untuk berkas '{$resolvedTitle}' ({$docId}) pada tahap {$stageName}.",
                            'warning',
                            (int) $stepRow['document_id'],
                            null,
                            '/pengesahan/detail?id=' . rawurlencode($docId)
                        );
                    }
                }
            } catch (\Throwable) {
                // Notification delivery failure must not interrupt reminder audit logging
            }
        }

        Session::setFlash('success', "Pengingat berhasil dikirimkan ke {$signerName} untuk segera menindaklanjuti berkas {$docId} ('{$docTitle}').");

        $redirectUrl = '/pemantauan';
        $referer = trim((string) ($_SERVER['HTTP_REFERER'] ?? ''));
        if ($referer !== '') {
            $parsed = parse_url($referer);
            $currentHost = strtolower((string) ($_SERVER['HTTP_HOST'] ?? ''));
            $refHost = strtolower((string) ($parsed['host'] ?? ''));
            $refPort = isset($parsed['port']) ? ':' . $parsed['port'] : '';
            $isSameOrigin = ($refHost === '') || (($refHost . $refPort) === $currentHost) || ($refHost === $currentHost);
            $refPath = (string) ($parsed['path'] ?? '');
            if ($isSameOrigin && $refPath !== '' && str_starts_with($refPath, '/') && !str_starts_with($refPath, '//')) {
                $redirectUrl = $refPath . (!empty($parsed['query']) ? ('?' . $parsed['query']) : '');
            }
        }
        $this->redirect($redirectUrl);
    }

    private function scalarInput(array $source, string $key): string
    {
        $val = $source[$key] ?? '';
        if (is_string($val)) {
            return trim($val);
        }
        if (is_int($val) || is_float($val)) {
            return trim((string) $val);
        }
        return '';
    }

    private function extractPinFromPost(array $post): string
    {
        $directPin = $this->scalarInput($post, 'pin');
        if ($directPin !== '') {
            return $directPin;
        }

        $digitsRaw = $post['pin_digits'] ?? null;
        if (is_array($digitsRaw)) {
            $combined = '';
            foreach ($digitsRaw as $d) {
                if (is_scalar($d)) {
                    $combined .= trim((string) $d);
                }
            }
            return $combined;
        }

        return '';
    }

    private function extractSelectedIds(mixed $raw): array
    {
        if (is_string($raw)) {
            $parts = explode(',', $raw);
            $ids = [];
            foreach ($parts as $part) {
                $clean = strtoupper(trim($part));
                if ($clean !== '' && !in_array($clean, $ids, true)) {
                    $ids[] = $clean;
                }
            }
            return $ids;
        }

        if (is_array($raw)) {
            $ids = [];
            foreach ($raw as $item) {
                if (is_scalar($item)) {
                    $clean = strtoupper(trim((string) $item));
                    if ($clean !== '' && !in_array($clean, $ids, true)) {
                        $ids[] = $clean;
                    }
                }
            }
            return $ids;
        }

        return [];
    }

    private function resolveSourcePdfBytes(array $doc, ?array $user = null): string
    {
        $storedFile = (string) ($doc['files'][0]['stored_file'] ?? '');
        $safeBase = basename($storedFile);
        if ($safeBase !== '' && preg_match('/^[a-f0-9]{32}\.pdf$/', $safeBase) === 1) {
            $uploadPath = dirname(__DIR__, 2) . '/storage/uploads/' . $safeBase;
            if (is_file($uploadPath) && is_readable($uploadPath)) {
                $rawBytes = file_get_contents($uploadPath);
                if (is_string($rawBytes) && str_starts_with(ltrim(substr($rawBytes, 0, 1024)), '%PDF-')) {
                    return $rawBytes;
                }
            }
        }

        return ProsesKriptografi::buildFinalWatermarkedPdf(
            $doc,
            $user ?? ['name' => (string) ($doc['signer'] ?? 'Penandatangan')],
            'PREVIEW'
        );
    }

    /**
     * Siapkan metadata non-sensitif penandatangan aktif dari sisi server untuk Smart Auto-Anchor di viewer PDF.
     *
     * @return array{signer_name: string, signer_nip: string, stage: string, position: string}
     */
    private function buildSignerAnchorContext(array $user, array $doc): array
    {
        $signerName = trim((string) ($user['name'] ?? ($doc['signer'] ?? '')));
        $signerNip = trim((string) ($user['nip'] ?? ($user['nim'] ?? '')));
        $email = strtolower(trim((string) ($user['email'] ?? '')));

        $directoryRole = '';
        if ($email !== '') {
            foreach (Document::signersDirectory() as $dirEntry) {
                if (strtolower((string) ($dirEntry['email'] ?? '')) === $email) {
                    if ($signerNip === '' && !empty($dirEntry['nip'])) {
                        $signerNip = trim((string) $dirEntry['nip']);
                    }
                    $directoryRole = trim((string) ($dirEntry['role'] ?? ''));
                    break;
                }
            }
        }

        $activePosition = '';
        if (!empty($user['id'])) {
            try {
                $posRow = User::getActivePosition((int) $user['id']);
                if (is_array($posRow) && !empty($posRow['position_name'])) {
                    $activePosition = trim((string) $posRow['position_name']);
                }
            } catch (Throwable) {
                $activePosition = '';
            }
        }
        if ($activePosition === '' && $directoryRole !== '') {
            $activePosition = $directoryRole;
        }

        return [
            'signer_name' => $signerName,
            'signer_nip'  => $signerNip,
            'stage'       => trim((string) ($doc['stage'] ?? '')),
            'position'    => $activePosition,
        ];
    }

    /**
     * Hitung lebar proporsional alami tanda tangan (pecahan 0..1 dari lebar halaman A4) berdasarkan rasio aspek citra PNG.
     */
    private function computeNaturalSignatureWidth(?string $sigPngBin): float
    {
        $sigInfo = $sigPngBin !== null ? @getimagesizefromstring($sigPngBin) : false;
        $aspect = (is_array($sigInfo) && (int) ($sigInfo[0] ?? 0) > 0 && (int) ($sigInfo[1] ?? 0) > 0)
            ? (((int) $sigInfo[1]) / ((int) $sigInfo[0]))
            : 0.50;
        return max(0.06, min(0.24, round(0.050 / ((595.0 / 842.0) * max(0.15, $aspect)), 6)));
    }

    /**
     * Validasi dan clamp koordinat posisi bebas tanda tangan (dalam pecahan 0..1 dari halaman yang tampil).
     *
     * @return array{image: string, page: int, x: float, y: float, w: float}
     */
    private function extractPlacementFromPost(array $post, int $totalPages, string $sigDataUri): array
    {
        $page = (int) ($this->scalarInput($post, 'sig_page') ?: 1);
        $page = max(1, min(max(1, $totalPages), $page));

        $defaultW = $this->computeNaturalSignatureWidth(Document::decodePngDataUri($sigDataUri));
        $rawW = $this->scalarInput($post, 'sig_w');
        $w = is_numeric($rawW) ? (float) $rawW : $defaultW;
        if (!is_finite($w)) {
            $w = $defaultW;
        }
        $w = max(0.06, min(0.65, $w));

        $rawX = $this->scalarInput($post, 'sig_x');
        $x = is_numeric($rawX) ? (float) $rawX : 0.60;
        if (!is_finite($x)) {
            $x = 0.60;
        }
        $x = max(0.0, min(max(0.0, 1.0 - $w), $x));

        $rawY = $this->scalarInput($post, 'sig_y');
        $y = is_numeric($rawY) ? (float) $rawY : 0.72;
        if (!is_finite($y)) {
            $y = 0.72;
        }
        $y = max(0.0, min(0.98, $y));

        return [
            'image' => $sigDataUri,
            'page'  => $page,
            'x'     => round($x, 6),
            'y'     => round($y, 6),
            'w'     => round($w, 6),
        ];
    }

    private function notifyOwnerOnSigning(array $doc, array $signer, bool $isFinalStep): void
    {
        if (!class_exists('\App\Models\Notification') || !method_exists('\App\Models\Notification', 'create')) {
            return;
        }

        try {
            $db = \App\Core\Database::getConnection();
            $docDbId = (int) ($doc['db_id'] ?? 0);
            $docCode = (string) ($doc['id'] ?? '');
            $docTitle = (string) ($doc['title'] ?? 'Dokumen');
            $signerName = (string) ($signer['name'] ?? 'Penandatangan');
            if (!$db || $docDbId <= 0) {
                return;
            }

            $ownerStmt = $db->prepare("SELECT owner_user_id FROM documents WHERE id = :id LIMIT 1");
            $ownerStmt->execute([':id' => $docDbId]);
            $ownerUid = (int) $ownerStmt->fetchColumn();
            if ($ownerUid > 0) {
                $title = $isFinalStep ? 'Dokumen Selesai Disahkan' : 'Tahap Tanda Tangan Disetujui';
                $msg = $isFinalStep
                    ? "Dokumen '{$docTitle}' ({$docCode}) telah selesai disahkan dan difinalisasi secara kriptografis oleh {$signerName}."
                    : "{$signerName} telah menandatangani dokumen '{$docTitle}' ({$docCode}) dan meneruskan ke tahap berikutnya.";
                \App\Models\Notification::create(
                    $ownerUid,
                    $title,
                    $msg,
                    $isFinalStep ? 'success' : 'signing',
                    $docDbId,
                    null,
                    '/pelacakan/detail?id=' . rawurlencode($docCode)
                );
            }

            if (!$isFinalStep) {
                $nextStmt = $db->prepare("
                    SELECT assigned_user_id
                    FROM signing_steps
                    WHERE document_id = :doc_id AND status = 'active'
                    ORDER BY step_order ASC
                    LIMIT 1
                ");
                $nextStmt->execute([':doc_id' => $docDbId]);
                $nextSignerUid = (int) $nextStmt->fetchColumn();
                if ($nextSignerUid > 0 && $nextSignerUid !== (int) ($signer['id'] ?? 0)) {
                    \App\Models\Notification::create(
                        $nextSignerUid,
                        'Giliran Pengesahan Dokumen',
                        "Dokumen '{$docTitle}' ({$docCode}) telah masuk ke giliran tahap tanda tangan Anda.",
                        'signing',
                        $docDbId,
                        null,
                        '/pengesahan/detail?id=' . rawurlencode($docCode)
                    );
                }
            }
        } catch (Throwable) {
            // Abaikan error notifikasi agar transaksi tanda tangan tetap aman
        }
    }

    private function notifyOwnerOnReject(array $doc, array $reviewer, string $revisionTitle): void
    {
        if (!class_exists('\App\Models\Notification') || !method_exists('\App\Models\Notification', 'create')) {
            return;
        }

        try {
            $db = \App\Core\Database::getConnection();
            $docDbId = (int) ($doc['db_id'] ?? 0);
            $docCode = (string) ($doc['id'] ?? '');
            $docTitle = (string) ($doc['title'] ?? 'Dokumen');
            $reviewerName = (string) ($reviewer['name'] ?? 'Peninjau');
            if (!$db || $docDbId <= 0) {
                return;
            }

            $ownerStmt = $db->prepare("SELECT owner_user_id FROM documents WHERE id = :id LIMIT 1");
            $ownerStmt->execute([':id' => $docDbId]);
            $ownerUid = (int) $ownerStmt->fetchColumn();

            $revStmt = $db->prepare("SELECT rev_code FROM revision_notes WHERE document_id = :doc_id ORDER BY id DESC LIMIT 1");
            $revStmt->execute([':doc_id' => $docDbId]);
            $revCode = (string) ($revStmt->fetchColumn() ?: '');

            if ($ownerUid > 0) {
                \App\Models\Notification::create(
                    $ownerUid,
                    'Dokumen Perlu Revisi',
                    "{$reviewerName} meminta perbaikan pada dokumen '{$docTitle}' ({$docCode}): {$revisionTitle}.",
                    'revision',
                    $docDbId,
                    $revCode !== '' ? $revCode : null,
                    $revCode !== '' ? ('/revisi?rev=' . rawurlencode($revCode)) : ('/revisi?id=' . rawurlencode($docCode))
                );
            }
        } catch (Throwable) {
            // Abaikan error notifikasi agar permintaan revisi tetap aman
        }
    }

    /**
     * Pratinjau PNG QR Code berlogo PNJ (atau komposit QR + TTD) untuk kotak draggable di viewer PDF.
     */
    public function qrPreview(): void
    {
        Auth::requireAuth();

        $user = Auth::user();
        $userRole = $user['role'] ?? 'mahasiswa';
        if (!in_array($userRole, ['dosen', 'mahasiswa_berpangkat'], true)) {
            http_response_code(403);
            exit;
        }

        $docId = $this->scalarInput($_GET, 'id');
        $mode = strtolower($this->scalarInput($_GET, 'mode'));
        if (!in_array($mode, ['qr_and_signature', 'qr_only', 'signature_only'], true)) {
            $mode = 'qr_and_signature';
        }

        $doc = Document::findForSigning($docId, $user);
        if ($doc === null) {
            http_response_code(404);
            exit;
        }

        $sigState = User::getSignatureState($user);
        $sigDataUri = (string) ($sigState['preview_src'] ?? '');
        $sigPngBin = Document::decodePngDataUri($sigDataUri);

        if ($mode === 'signature_only' && $sigPngBin !== null) {
            $png = $sigPngBin;
        } else {
            $asset = $this->resolveStampAssetForMode($mode, (string) $doc['id'], $sigPngBin, $sigDataUri);
            $png = $asset['bin'];
        }

        header('Content-Type: image/png');
        header('Cache-Control: private, no-store, max-age=0');
        header('X-Content-Type-Options: nosniff');
        echo $png;
    }

    /**
     * @return array{bin: string, data_uri: string}
     */
    private function resolveStampAssetForMode(
        string $visualMode,
        string $docCode,
        ?string $sigPngBin,
        string $sigDataUri
    ): array {
        if ($visualMode === 'signature_only' && $sigPngBin !== null) {
            return [
                'bin'      => $sigPngBin,
                'data_uri' => $sigDataUri,
            ];
        }

        $qrSize = $visualMode === 'qr_only' ? 320 : 260;
        $qrPng = QrCodeService::generateVerificationQrPng($docCode, '', $qrSize);

        if ($visualMode === 'qr_and_signature' && $sigPngBin !== null) {
            $comboPng = QrCodeService::composeQrAndSignaturePng($qrPng, $sigPngBin);
            return [
                'bin'      => $comboPng,
                'data_uri' => 'data:image/png;base64,' . base64_encode($comboPng),
            ];
        }

        return [
            'bin'      => $qrPng,
            'data_uri' => 'data:image/png;base64,' . base64_encode($qrPng),
        ];
    }
}
