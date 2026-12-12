<?php
declare(strict_types=1);

/**
 * Halaman Pengesahan PDF — PIN 6-Digit & Tolak / Minta Revisi (Figma 61:5355).
 */
$extraStyles = $extraStyles ?? ['/assets/css/dosen-signing.css'];
$extraScripts = $extraScripts ?? ['/assets/js/dosen-signing.js'];

$currentDoc = $doc ?? [
    'id'         => 'DOC-2026-00842',
    'title'      => 'Lembar Persetujuan Sidang Tugas Akhir',
    'owner'      => 'Dewi Lestari',
    'department' => 'Jurusan Teknik Informatika & Komputer PNJ',
    'stage'      => 'Koordinator Prodi',
    'status'     => 'MENUNGGU TTD',
    'files'      => [
        ['name' => 'Lembar_Persetujuan_Sidang_v2.pdf', 'version' => 'v2', 'size' => '2.4 MB', 'date' => '21-10-2026'],
    ],
];

$primaryFileName = (string) ($currentDoc['files'][0]['name'] ?? ($currentDoc['id'] . '.pdf'));
$pageCount = isset($totalPages) && (int) $totalPages > 0 ? (int) $totalPages : 2;
$currentPinState = isset($pinState) && is_string($pinState) && in_array($pinState, ['empty', 'partial', 'complete'], true)
    ? $pinState
    : 'empty';
$isPinComplete = ($currentPinState === 'complete');

$oldReject = $oldRejectForm ?? [];
$oldRejectTitle = isset($oldReject['revision_title']) && is_string($oldReject['revision_title'])
    ? $oldReject['revision_title']
    : '';
$oldRejectComment = isset($oldReject['revision_comment']) && is_string($oldReject['revision_comment'])
    ? $oldReject['revision_comment']
    : '';

$initialSigAspect = 0.50;
$normActiveSig = isset($activeSignatureSrc) && is_string($activeSignatureSrc)
    ? \App\Models\User::normalizeSignatureDataUri(trim($activeSignatureSrc))
    : '';
if ($normActiveSig !== '') {
    $sigBin = \App\Models\Document::decodePngDataUri($normActiveSig);
    $sigInfo = $sigBin !== null ? @getimagesizefromstring($sigBin) : false;
    if (is_array($sigInfo) && (int) ($sigInfo[0] ?? 0) > 0 && (int) ($sigInfo[1] ?? 0) > 0) {
        $initialSigAspect = ((int) $sigInfo[1]) / ((int) $sigInfo[0]);
    }
}
$initialSigW = max(0.06, min(0.24, round(0.050 / ((595.0 / 842.0) * max(0.15, $initialSigAspect)), 6)));

$pinLockInfo = isset($pinLock) && is_array($pinLock) ? $pinLock : [];
$isPinLocked = !empty($pinLockInfo['locked']);
$pinLockSeconds = max(0, (int) ($pinLockInfo['remaining_seconds'] ?? 0));
$pinLockMsg = $isPinLocked
    ? ((string) ($pinLockInfo['error'] ?? '') !== '' ? (string) $pinLockInfo['error'] : 'Terlalu banyak percobaan PIN yang gagal. Akun pengesahan dikunci sementara selama 15 menit demi keamanan.')
    : '';
$pinLockMm = (int) floor($pinLockSeconds / 60);
$pinLockSs = $pinLockSeconds % 60;
$pinLockFormatted = sprintf('%02d:%02d', $pinLockMm, $pinLockSs);
?>
<div class="signing-detail-page" data-pin-locked="<?= $isPinLocked ? '1' : '0' ?>" data-pin-lockout-seconds="<?= $pinLockSeconds ?>">
    <!-- Header Dokumen Pengesahan PDF (Figma 61:5355) -->
    <header class="signing-doc-header">
        <div class="signing-header-main-row">
            <div class="signing-header-info">
                <div class="signing-back-row">
                    <a href="/pengesahan" class="signing-back-link">
                        <img
                            src="/assets/images/icon_back_chevron.svg"
                            alt=""
                            width="6.92627"
                            height="12.0525"
                            class="signing-back-chevron"
                            aria-hidden="true"
                        >
                        <span>Semua Antrean</span>
                    </a>
                </div>

                <div class="signing-id-status-row">
                    <span class="signing-doc-id font-mono"><?= e($currentDoc['id']) ?></span>
                    <?php partial('status-badge', ['status' => $currentDoc['status']]); ?>
                </div>

                <h1 class="signing-page-title">Pengesahan PDF</h1>
                <p class="signing-page-subtitle mb-0">
                    <?= e($currentDoc['title']) ?>, Pengaju: <?= e($currentDoc['owner'] ?? 'Mahasiswa') ?> | <?= e($currentDoc['department'] ?? 'Jurusan Teknik Informatika & Komputer PNJ') ?>
                </p>
            </div>

            <div class="signing-header-cta page-header-actions d-flex align-items-center flex-wrap gap-2">
                <?php partial('header-search', ['searchAction' => $searchAction ?? '/pengesahan']); ?>
                <a
                    href="/pengesahan?mode=bulk"
                    class="btn-bulk-sign-header dosen-bulk-pill-btn is-mode-standard text-decoration-none"
                    title="Buka mode penandatanganan massal (TTD Massal)"
                >
                    <img
                        src="/assets/images/icon_bulk_sign.svg"
                        alt=""
                        width="20"
                        height="16"
                        class="bulk-sign-btn-icon"
                        aria-hidden="true"
                    >
                    <span class="bulk-sign-btn-label">TTD Massal</span>
                </a>
            </div>
        </div>

        <div class="signing-header-divider" aria-hidden="true"></div>
    </header>

    <!-- Area Kerja 2 Kolom: Viewer PDF di Kiri + Panel PIN & Tolak/Revisi di Kanan -->
    <div class="signing-workspace-grid">
        <!-- Kolom Kiri: Viewer PDF -->
        <div class="signing-viewer-col">
            <?php partial('pdf-viewer', [
                'pdfFileName'        => $primaryFileName,
                'documentTitle'      => $currentDoc['title'],
                'docId'              => $currentDoc['id'] ?? '',
                'docOwner'           => $currentDoc['owner'] ?? '',
                'docStage'           => $currentDoc['stage'] ?? '',
                'signerName'         => $userName ?? ($currentDoc['signer'] ?? ''),
                'anchorContext'      => $anchorContext ?? null,
                'totalPages'         => $pageCount,
                'currentPage'        => 1,
                'pdfPreviewUrl'      => $pdfPreviewUrl ?? ('/pengesahan/preview?id=' . rawurlencode((string) ($currentDoc['id'] ?? ''))),
                'activeSignatureSrc' => $activeSignatureSrc ?? '',
                'hasActiveSignature' => $hasActiveSignature ?? false,
                'existingStamps'     => $existingStamps ?? [],
            ]); ?>
        </div>

        <!-- Kolom Kanan: Kartu PIN 6-Digit & Kartu Tolak / Minta Revisi -->
        <div class="signing-actions-col">
            <!-- Kartu Atas: Masukkan PIN 6-Digit -->
            <section class="signing-card signing-pin-card" aria-labelledby="pinCardTitle">
                <form action="/pengesahan/sign" method="POST" id="pinSignForm" novalidate>
                    <?= \App\Helpers\Csrf::field() ?>
                    <input type="hidden" name="doc_id" id="signDocIdInput" value="<?= e($currentDoc['id']) ?>">
                    <input type="hidden" name="sig_page" id="sigPageInput" value="1">
                    <input type="hidden" name="sig_x" id="sigXInput" value="0.62">
                    <input type="hidden" name="sig_y" id="sigYInput" value="0.72">
                    <input type="hidden" name="sig_w" id="sigWInput" value="<?= e(number_format($initialSigW, 6, '.', '')) ?>">

                    <div class="signing-card-head">
                        <h2 class="signing-card-title" id="pinCardTitle">Masukkan PIN 6-Digit</h2>
                        <p class="signing-card-subtitle mb-0">
                            Masukkan 6 digit PIN keamanan penandatangan untuk mengesahkan dan mengenkripsi dokumen PDF ini.
                        </p>
                    </div>

                    <div class="signing-pin-boxes-wrap">
                        <?php partial('pin-input', [
                            'pinState'      => $currentPinState,
                            'inputPrefix'   => 'pinDigit',
                            'hiddenInputId' => 'combinedPinInput',
                            'errorId'       => 'pinValidationError',
                            'pinDisabled'   => $isPinLocked,
                        ]); ?>
                        <div class="signing-validation-error <?= $isPinLocked ? '' : 'd-none' ?>" id="pinValidationError" role="alert"><?= $isPinLocked ? e($pinLockMsg) : '' ?></div>
                        <div class="pin-lockout-countdown <?= $isPinLocked ? '' : 'd-none' ?>" id="pinLockoutBanner" role="status" aria-live="polite">
                            <i class="fa-solid fa-lock" aria-hidden="true"></i>
                            <span>Bisa diisi kembali dalam <strong id="pinLockoutCountdown"><?= e($pinLockFormatted) ?></strong></span>
                        </div>
                    </div>

                    <?php $missingMasterTtd = empty($hasActiveSignature); ?>
                    <?php if ($missingMasterTtd): ?>
                        <div class="alert alert-warning d-flex flex-column gap-1 py-2 px-3 mb-3" role="alert" id="missingMasterTtdBanner" style="font-size: 13px;">
                            <div>
                                <i class="fa-solid fa-triangle-exclamation me-1" aria-hidden="true"></i>
                                <strong>Master TTD belum tersedia.</strong> Anda perlu membuat tanda tangan digital terlebih dahulu (atau gunakan mode <em>QR Code Saja</em>).
                            </div>
                            <div>
                                <a href="/master-ttd" class="fw-semibold text-decoration-underline" style="color: inherit;">
                                    Atur Master TTD &amp; PIN sekarang &rarr;
                                </a>
                            </div>
                        </div>
                    <?php endif; ?>

                    <div class="dosen-visual-mode-group">
                        <label for="detailVisualMode" class="dosen-visual-mode-label">Mode Visual Tanda Tangan</label>
                        <div class="dosen-visual-select-wrap">
                            <select name="visual_mode" id="detailVisualMode" class="form-select dosen-visual-select" data-has-active-signature="<?= $missingMasterTtd ? '0' : '1' ?>">
                                <option value="qr_and_signature" selected>Kode QR + Tanda Tangan Visual</option>
                                <option value="signature_only">Tanda Tangan Visual Saja</option>
                                <option value="qr_only">Kode QR Saja</option>
                            </select>
                            <img
                                src="/assets/images/icon_chevron_down.svg"
                                alt=""
                                width="14"
                                height="8"
                                class="dosen-visual-chevron"
                                aria-hidden="true"
                            >
                        </div>
                    </div>

                    <div class="signing-pin-submit-wrap">
                        <button type="submit" class="btn-confirm-ttd" id="btnConfirmTtd" data-pin-locked="<?= $isPinLocked ? '1' : '0' ?>" <?= ($isPinLocked || $missingMasterTtd) ? 'disabled aria-disabled="true"' : '' ?>>
                            Konfirmasi TTD
                        </button>
                    </div>
                    <script>
                    (function () {
                        var modeSel = document.getElementById('detailVisualMode');
                        var banner = document.getElementById('missingMasterTtdBanner');
                        var submitBtn = document.getElementById('btnConfirmTtd');
                        if (!modeSel) return;
                        var hasActiveSig = modeSel.getAttribute('data-has-active-signature') === '1';
                        var pinLocked = submitBtn && submitBtn.getAttribute('data-pin-locked') === '1';
                        function syncQrOnlyNotice() {
                            var isQrOnly = modeSel.value === 'qr_only';
                            var shouldWarn = !hasActiveSig && !isQrOnly;
                            if (banner) {
                                banner.classList.toggle('d-none', !shouldWarn);
                            }
                            var viewerNotice = document.getElementById('pdfViewerMissingSigNotice');
                            if (viewerNotice) {
                                viewerNotice.classList.toggle('d-none', !shouldWarn);
                            }
                            if (submitBtn && !pinLocked) {
                                submitBtn.disabled = shouldWarn;
                                submitBtn.setAttribute('aria-disabled', shouldWarn ? 'true' : 'false');
                            }
                        }
                        modeSel.addEventListener('change', syncQrOnlyNotice);
                        syncQrOnlyNotice();
                    })();
                    </script>
                </form>
            </section>

            <!-- Kartu Bawah: Tolak / Minta Revisi -->
            <section class="signing-card signing-reject-card" aria-labelledby="rejectCardTitle">
                <form action="/pengesahan/revisi" method="POST" id="rejectRevisionForm" novalidate>
                    <?= \App\Helpers\Csrf::field() ?>
                    <input type="hidden" name="doc_id" id="rejectDocIdInput" value="<?= e($currentDoc['id']) ?>">

                    <div class="signing-card-head">
                        <h2 class="signing-card-title" id="rejectCardTitle">Tolak / Minta Revisi</h2>
                        <p class="signing-card-subtitle mb-0">
                            Berikan alasan penolakan atau instruksi bagian yang wajib diperbaiki oleh mahasiswa pengaju.
                        </p>
                    </div>

                    <div class="signing-reject-fields">
                        <div class="signing-field-group">
                            <label for="revisionReasonInput" class="visually-hidden">Pokok Catatan Revisi</label>
                            <input
                                type="text"
                                name="revision_title"
                                id="revisionReasonInput"
                                class="form-control signing-reject-input"
                                value="<?= e($oldRejectTitle) ?>"
                                placeholder="Pokok revisi (mis. Perbaikan Format Lembar Pengesahan)"
                                maxlength="150"
                                aria-describedby="rejectValidationError"
                                required
                            >
                        </div>

                        <div class="signing-field-group">
                            <label for="revisionNoteTextarea" class="visually-hidden">Detail Instruksi Perbaikan</label>
                            <textarea
                                name="revision_comment"
                                id="revisionNoteTextarea"
                                class="form-control signing-reject-textarea"
                                rows="3"
                                placeholder="Tuliskan detail bagian halaman atau lampiran yang perlu diperbaiki..."
                                maxlength="1000"
                                aria-describedby="rejectValidationError"
                                required
                            ><?= e($oldRejectComment) ?></textarea>
                        </div>

                        <div class="signing-validation-error d-none" id="rejectValidationError" role="alert"></div>
                    </div>

                    <div class="signing-reject-submit-wrap">
                        <button type="submit" class="btn-send-revision-note dosen-btn-reject-outline" id="btnSendRevisionNote">
                            Kirim Catatan Revisi
                        </button>
                    </div>
                </form>
            </section>
        </div>
    </div>
</div>

<script src="/assets/vendor/pdfjs/pdf.min.js"></script>
