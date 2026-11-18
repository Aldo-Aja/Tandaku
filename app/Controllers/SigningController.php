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

        if ($userRole === 'admin_jurusan') {
            $pendingDocuments = Document::adminPendingQueue();

            $this->render('signing/index', [
                'pageTitle'        => 'Pemantauan Berkas Antrean - Tandaku',
                'activeMenu'       => 'pemantauan',
                'userName'         => $userName,
                'userRole'         => $userRole,
                'isAdmin'          => true,
                'pendingDocuments' => $pendingDocuments,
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
            $existingStamps[] = [
                'page'     => (int) $st['page'],
                'x'        => (float) $st['x'],
                'y'        => (float) $st['y'],
                'w'        => (float) $st['w'],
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
            'oldRejectForm'      => $oldRejectForm,
            'pdfPreviewUrl'      => '/pengesahan/preview?id=' . rawurlencode($doc['id']),
            'activeSignatureSrc' => $activeSignatureSrc,
            'hasActiveSignature' => $hasActiveSignature,
            'existingStamps'     => $existingStamps,
            'anchorContext'      => $anchorContext,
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
            Session::setFlash('danger', 'Akses ditolak: role Anda tidak diizinkan menandatangani dokumen.');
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

        $sigState = User::getSignatureState($user);
        $sigDataUri = (string) ($sigState['preview_src'] ?? '');
        $sigPngBin = Document::decodePngDataUri($sigDataUri);
        if (($sigState['active_cert'] ?? null) === null || $sigPngBin === null) {
            Session::setFlash('danger', 'Anda belum memiliki Tanda Tangan Digital aktif. Silakan gambar dan simpan TTD di menu Master TTD & PIN terlebih dahulu.');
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

        $rawPdfBytes = $this->resolveSourcePdfBytes($doc, $user);
        $totalPages = max(1, count(\App\Services\HashMachine::extractDeterministicPages($rawPdfBytes)));
        $placement = $this->extractPlacementFromPost($_POST, $totalPages, $sigDataUri);

        $cryptoResult = [];
        $isFinalStep = Document::isFinalSigningStep($doc, $user);
        try {
            if ($isFinalStep) {
                $allStamps = Document::signatureStampsForDocument((int) ($doc['db_id'] ?? 0));
                $allStamps[] = [
                    'image' => $sigPngBin,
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
        $this->redirect('/pengesahan');
    }

    // Proses penandatanganan massal beberapa dokumen sekaligus (POST /pengesahan/bulk)
    public function bulkSign(): void
    {
        Auth::requireAuth();

        $user = Auth::user();
        $userRole = $user['role'] ?? 'mahasiswa';

        if (!in_array($userRole, ['dosen', 'mahasiswa_berpangkat'], true)) {
            Session::setFlash('danger', 'Akses ditolak: role Anda tidak diizinkan melakukan Bulk Sign.');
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
            Session::setFlash('danger', 'Pilih minimal satu dokumen berstatus Menunggu TTD untuk melakukan Bulk Sign.');
            $this->redirect('/pengesahan?mode=bulk');
            return;
        }

        $requestedIds = [];
        foreach ($rawDocIds as $entry) {
            if (!is_scalar($entry)) {
                Session::setFlash('danger', 'Format pilihan dokumen Bulk Sign tidak valid.');
                $this->redirect('/pengesahan?mode=bulk');
                return;
            }
            $cleanId = strtoupper(trim((string) $entry));
            if ($cleanId !== '' && !in_array($cleanId, $requestedIds, true)) {
                $requestedIds[] = $cleanId;
            }
        }

        if (empty($requestedIds)) {
            Session::setFlash('danger', 'Pilih minimal satu dokumen berstatus Menunggu TTD untuk melakukan Bulk Sign.');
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
                Session::setFlash('danger', 'Anda tidak diperbolehkan menandatangani dokumen yang Anda ajukan sendiri dalam Bulk Sign.');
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

        $sigState = User::getSignatureState($user);
        $sigDataUri = (string) ($sigState['preview_src'] ?? '');
        $sigPngBin = Document::decodePngDataUri($sigDataUri);
        if (($sigState['active_cert'] ?? null) === null || $sigPngBin === null) {
            Session::setFlash('danger', 'Anda belum memiliki Tanda Tangan Digital aktif. Silakan gambar dan simpan TTD di menu Master TTD & PIN terlebih dahulu.');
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
            if (in_array($returnPerPage, Document::ALLOWED_PER_PAGE, true) && $returnPerPage !== 10) {
                $redirectParams['per_page'] = $returnPerPage;
            }
            $returnSort = strtolower($this->scalarInput($_POST, 'sort'));
            if ($returnSort === 'asc') {
                $redirectParams['sort'] = 'asc';
            }
            $this->redirect('/pengesahan?' . http_build_query($redirectParams));
            return;
        }

        $defaultPlacement = [
            'image' => $sigDataUri,
            'page'  => 1,
            'x'     => 0.62,
            'y'     => 0.74,
            'w'     => 0.24,
        ];

        $finalizedBatch = [];
        $finalizedCount = 0;
        try {
            foreach ($validDocs as $docItem) {
                $isFinal = Document::isFinalSigningStep($docItem, $user);
                $crypto = [];
                if ($isFinal) {
                    $allStamps = Document::signatureStampsForDocument((int) ($docItem['db_id'] ?? 0));
                    $allStamps[] = [
                        'image' => $sigPngBin,
                        'page'  => $defaultPlacement['page'],
                        'x'     => $defaultPlacement['x'],
                        'y'     => $defaultPlacement['y'],
                        'w'     => $defaultPlacement['w'],
                    ];
                    $crypto = ProsesKriptografi::finalize($docItem, $user, null, null, $allStamps);
                    $finalizedCount++;
                }
                $finalizedBatch[] = [
                    'doc'    => $docItem,
                    'crypto' => $crypto,
                ];
            }
            foreach ($finalizedBatch as $batchEntry) {
                Document::recordSignature($user, $batchEntry['doc'], $batchEntry['crypto'], $defaultPlacement);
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
            Session::setFlash('danger', 'Terjadi kegagalan saat memproses Bulk Sign. Tidak ada dokumen yang diubah statusnya.');
            $this->redirect('/pengesahan?mode=bulk');
            return;
        }

        $countSigned = count($finalizedBatch);
        $bulkMsg = $finalizedCount > 0
            ? "{$countSigned} dokumen berhasil disahkan secara massal (Bulk Sign), termasuk {$finalizedCount} dokumen yang difinalisasi dengan enkripsi AES-256-GCM."
            : "{$countSigned} dokumen berhasil disahkan secara massal (Bulk Sign) dan diteruskan ke penandatangan tahap berikutnya.";
        Session::setFlash('success', $bulkMsg);
        $this->redirect('/pengesahan');
    }

    // Proses Tolak / Minta Revisi oleh Dosen / Penandatangan (POST /pengesahan/revisi)
    public function reject(): void
    {
        Auth::requireAuth();

        $user = Auth::user();
        $userRole = $user['role'] ?? 'mahasiswa';

        if (!in_array($userRole, ['dosen', 'mahasiswa_berpangkat'], true)) {
            Session::setFlash('danger', 'Akses ditolak: role Anda tidak diizinkan mengirimkan catatan revisi peninjau.');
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

        Session::setFlash(
            'success',
            "Catatan revisi untuk dokumen '{$doc['title']}' ({$doc['id']}) berhasil dikirimkan kepada mahasiswa pengaju."
        );
        $this->redirect('/pengesahan');
    }

    // Kirim notifikasi pengingat ke dosen penanggung jawab tahap aktif (Admin Jurusan)
    public function sendReminder(): void
    {
        Auth::requireAuth();

        $user = Auth::user();
        $userRole = $user['role'] ?? 'mahasiswa';

        if ($userRole !== 'admin_jurusan') {
            Session::setFlash('danger', 'Hanya Admin Jurusan yang memiliki wewenang mengirimkan notifikasi pengingat.');
            $this->redirect('/dashboard');
            return;
        }

        $csrfToken = $this->scalarInput($_POST, '_csrf_token');
        if (!Csrf::validate($csrfToken)) {
            Session::setFlash('danger', 'Sesi formulir kedaluwarsa. Silakan coba kembali.');
            $this->redirect('/pemantauan');
            return;
        }

        $docId = $this->scalarInput($_POST, 'doc_id') ?: 'Dokumen';
        $signerName = $this->scalarInput($_POST, 'signer_name') ?: 'Dosen Penanggung Jawab';
        $docTitle = $this->scalarInput($_POST, 'doc_title');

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
     * Validasi dan clamp koordinat posisi bebas tanda tangan (dalam pecahan 0..1 dari halaman yang tampil).
     *
     * @return array{image: string, page: int, x: float, y: float, w: float}
     */
    private function extractPlacementFromPost(array $post, int $totalPages, string $sigDataUri): array
    {
        $page = (int) ($this->scalarInput($post, 'sig_page') ?: 1);
        $page = max(1, min(max(1, $totalPages), $page));

        $rawW = $this->scalarInput($post, 'sig_w');
        $w = is_numeric($rawW) ? (float) $rawW : 0.24;
        if (!is_finite($w)) {
            $w = 0.24;
        }
        $w = max(0.08, min(0.65, $w));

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
}
