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
                    href="/pelacakan/detail?id=<?= e(rawurlencode((string) ($currentDoc['id'] ?? ''))) ?>&amp;from=pengesahan_detail"
                    class="btn-signing-detail-link text-decoration-none"
                    title="Buka halaman rincian pelacakan lengkap dokumen ini"
                >
                    <i class="fa-regular fa-file-lines" aria-hidden="true"></i>
                    <span>Rincian Lengkap</span>
                </a>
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
                        <div class="alert alert-light border d-flex flex-column gap-1 py-2 px-3 mb-3" role="note" id="missingMasterTtdBanner" style="font-size: 13px;">
                            <div>
                                <i class="fa-solid fa-qrcode me-1 text-primary" aria-hidden="true"></i>
                                <strong>Mode Kode QR Saja aktif.</strong> Anda belum memiliki Master TTD visual, sehingga tidak ada kotak tanda tangan untuk dipindahkan pada PDF.
                            </div>
                            <div>
                                <a href="/master-ttd" class="fw-semibold text-decoration-underline text-primary">
                                    Buat TTD visual di Kelola TTD &amp; PIN &rarr;
                                </a>
                            </div>
                        </div>
                    <?php endif; ?>

                    <div class="dosen-visual-mode-group">
                        <label for="detailVisualMode" class="dosen-visual-mode-label">Mode Visual Tanda Tangan</label>
                        <div class="dosen-visual-select-wrap">
                            <select name="visual_mode" id="detailVisualMode" class="form-select dosen-visual-select" data-has-active-signature="<?= $missingMasterTtd ? '0' : '1' ?>">
                                <?php if ($missingMasterTtd): ?>
                                    <option value="qr_only" selected>Kode QR Saja</option>
                                    <option value="qr_and_signature" disabled>Kode QR + Tanda Tangan Visual (Buat TTD terlebih dahulu)</option>
                                    <option value="signature_only" disabled>Tanda Tangan Visual Saja (Buat TTD terlebih dahulu)</option>
                                <?php else: ?>
                                    <option value="qr_and_signature" selected>Kode QR + Tanda Tangan Visual</option>
                                    <option value="signature_only">Tanda Tangan Visual Saja</option>
                                    <option value="qr_only">Kode QR Saja</option>
                                <?php endif; ?>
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
                        <button type="submit" class="btn-confirm-ttd" id="btnConfirmTtd" data-pin-locked="<?= $isPinLocked ? '1' : '0' ?>" <?= $isPinLocked ? 'disabled aria-disabled="true"' : '' ?>>
                            Konfirmasi TTD
                        </button>
                    </div>
                    <script>
                    (function () {
                        var modeSel = document.getElementById('detailVisualMode');
                        var submitBtn = document.getElementById('btnConfirmTtd');
                        if (!modeSel) return;
                        var hasActiveSig = modeSel.getAttribute('data-has-active-signature') === '1';
                        var pinLocked = submitBtn && submitBtn.getAttribute('data-pin-locked') === '1';
                        function syncQrOnlyNotice() {
                            if (!hasActiveSig && modeSel.value !== 'qr_only') {
                                modeSel.value = 'qr_only';
                            }
                            var isQrOnly = modeSel.value === 'qr_only';
                            var hideDraggable = (!hasActiveSig || isQrOnly);
                            var dragBox = document.getElementById('draggableSigBox');
                            if (dragBox) {
                                dragBox.classList.toggle('d-none', hideDraggable);
                            }
                            var placementBar = document.getElementById('sigPlacementBar');
                            if (placementBar && hasActiveSig) {
                                placementBar.classList.toggle('d-none', isQrOnly);
                            }
                            var shouldBlock = !hasActiveSig && !isQrOnly;
                            if (submitBtn && !pinLocked) {
                                submitBtn.disabled = shouldBlock;
                                submitBtn.setAttribute('aria-disabled', shouldBlock ? 'true' : 'false');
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

    <?php
    $docRevisions = is_array($currentDoc['revisions'] ?? null) ? $currentDoc['revisions'] : [];
    $docSteps     = is_array($currentDoc['steps'] ?? null) ? $currentDoc['steps'] : [];
    $docFiles     = is_array($currentDoc['files'] ?? null) ? $currentDoc['files'] : [];
    $docCategory  = (string) ($currentDoc['category'] ?? 'Administrasi Akademik');
    $docSubmitted = (string) ($currentDoc['submitted_at'] ?? '-');
    $docVersion   = (string) ($currentDoc['version'] ?? ($docFiles[0]['version'] ?? 'v1'));
    $docSla       = (string) ($currentDoc['sla_label'] ?? '3 Hari');
    ?>
    <!-- Bagian Detail Dokumen, Riwayat Revisi, Alur TTD, & Versi Berkas -->
    <section class="signing-detail-meta-section" aria-label="Detail dan riwayat dokumen">
        <div class="signing-detail-meta-grid">
            <!-- Kiri: Catatan Tinjauan & Riwayat Revisi -->
            <div class="signing-card signing-meta-card">
                <div class="signing-card-head d-flex flex-wrap align-items-center justify-content-between gap-2">
                    <div>
                        <h2 class="signing-card-title mb-1">Catatan Tinjauan &amp; Riwayat Revisi</h2>
                        <p class="signing-card-subtitle mb-0">
                            Riwayat permintaan revisi peninjau, catatan perbaikan mahasiswa, dan pengesahan tahap sebelumnya.
                        </p>
                    </div>
                    <span class="signing-meta-count-pill"><?= count($docRevisions) ?> Catatan</span>
                </div>

                <?php if (empty($docRevisions)): ?>
                    <div class="signing-meta-empty">
                        <i class="fa-regular fa-comment-dots" aria-hidden="true"></i>
                        <p class="mb-0">Belum ada catatan tinjauan atau riwayat revisi sebelumnya untuk dokumen ini.</p>
                    </div>
                <?php else: ?>
                    <div class="signing-revisions-list">
                        <?php foreach ($docRevisions as $idx => $rev): ?>
                            <article class="signing-revision-item">
                                <div class="signing-revision-index"><?= (int) ($idx + 1) ?></div>
                                <div class="signing-revision-body">
                                    <div class="signing-revision-top">
                                        <span class="signing-rev-code"><?= e((string) ($rev['rev_code'] ?? '-')) ?></span>
                                        <?php partial('status-badge', ['status' => (string) ($rev['badge_label'] ?? 'INFO')]); ?>
                                        <span class="signing-rev-actor">
                                            <?= e((string) ($rev['reviewer'] ?? '')) ?> <?= e((string) ($rev['action'] ?? '')) ?>
                                        </span>
                                    </div>
                                    <h3 class="signing-rev-title mb-1"><?= e((string) ($rev['title'] ?? '')) ?></h3>
                                    <p class="signing-rev-comment mb-0"><?= e((string) ($rev['comment'] ?? '')) ?></p>
                                </div>
                            </article>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>

            <!-- Kanan: Metadata, Tahap Penandatanganan, & Riwayat Versi Berkas -->
            <div class="signing-card signing-meta-card">
                <div class="signing-card-head">
                    <h2 class="signing-card-title mb-1">Informasi &amp; Alur Dokumen</h2>
                    <p class="signing-card-subtitle mb-0">
                        Ringkasan metadata, urutan penandatangan berjenjang, dan riwayat versi berkas PDF.
                    </p>
                </div>

                <div class="signing-meta-chips">
                    <div class="signing-meta-chip">
                        <span class="signing-meta-chip-label">Kategori</span>
                        <span class="signing-meta-chip-val"><?= e($docCategory) ?></span>
                    </div>
                    <div class="signing-meta-chip">
                        <span class="signing-meta-chip-label">Versi Aktif</span>
                        <span class="signing-meta-chip-val"><?= e($docVersion) ?></span>
                    </div>
                    <div class="signing-meta-chip">
                        <span class="signing-meta-chip-label">Diajukan</span>
                        <span class="signing-meta-chip-val"><?= e($docSubmitted) ?></span>
                    </div>
                    <div class="signing-meta-chip">
                        <span class="signing-meta-chip-label">SLA Prodi</span>
                        <span class="signing-meta-chip-val"><?= e($docSla) ?></span>
                    </div>
                </div>

                <?php if (!empty($docSteps)): ?>
                    <div class="signing-meta-subblock">
                        <h3 class="signing-meta-subhead">Tahap Penandatanganan Berjenjang</h3>
                        <ol class="signing-steps-compact">
                            <?php foreach ($docSteps as $step):
                                $sState = (string) ($step['status'] ?? 'pending');
                                $sActor = trim((string) ($step['actor'] ?? ''));
                                $sNote  = trim((string) ($step['note'] ?? ''));
                            ?>
                                <li class="signing-step-row is-<?= e($sState) ?>">
                                    <span class="signing-step-dot" aria-hidden="true">
                                        <?php if ($sState === 'completed'): ?>
                                            <i class="fa-solid fa-check"></i>
                                        <?php elseif ($sState === 'revision'): ?>
                                            <i class="fa-solid fa-triangle-exclamation"></i>
                                        <?php else: ?>
                                            <i class="fa-solid fa-hourglass-half"></i>
                                        <?php endif; ?>
                                    </span>
                                    <div class="signing-step-text">
                                        <div class="signing-step-name"><?= e((string) ($step['name'] ?? 'Tahap')) ?></div>
                                        <div class="signing-step-meta">
                                            <?= e($sNote) ?><?= $sActor !== '' ? ' · ' . e($sActor) : '' ?>
                                        </div>
                                    </div>
                                </li>
                            <?php endforeach; ?>
                        </ol>
                    </div>
                <?php endif; ?>

                <?php if (!empty($docFiles)): ?>
                    <div class="signing-meta-subblock">
                        <h3 class="signing-meta-subhead">Riwayat Versi Berkas</h3>
                        <div class="signing-files-list">
                            <?php foreach ($docFiles as $file):
                                $fName = (string) ($file['name'] ?? '');
                                $fVer  = (string) ($file['version'] ?? 'v1');
                                $fSize = (string) ($file['size'] ?? '');
                                $fDate = (string) ($file['date'] ?? '');
                                $pvUrl = '/dokumen/pratinjau?' . http_build_query([
                                    'id'   => (string) ($currentDoc['id'] ?? ''),
                                    'file' => $fName,
                                ]);
                                $trUrl = '/pelacakan/detail?id=' . rawurlencode((string) ($currentDoc['id'] ?? '')) . '&from=pengesahan_detail';
                            ?>
                                <div class="signing-file-row">
                                    <div class="signing-file-info">
                                        <span class="signing-file-ver-pill"><?= e($fVer) ?></span>
                                        <div class="min-w-0">
                                            <div class="signing-file-name text-truncate" title="<?= e($fName) ?>"><?= e($fName) ?></div>
                                            <div class="signing-file-sub"><?= e($fSize) ?><?= $fDate !== '' ? ' · ' . e($fDate) : '' ?></div>
                                        </div>
                                    </div>
                                    <button
                                        type="button"
                                        class="btn-signing-file-dl btn-doc-preview-completed"
                                        data-doc-id="<?= e((string) ($currentDoc['id'] ?? '')) ?>"
                                        data-doc-title="<?= e((string) ($currentDoc['title'] ?? $fName)) ?>"
                                        data-doc-version="<?= e($fVer) ?>"
                                        data-preview-url="<?= e($pvUrl) ?>"
                                        data-download-url="#"
                                        data-tracking-url="<?= e($trUrl) ?>"
                                        data-can-download="0"
                                        title="Pratinjau <?= e($fName) ?>"
                                    >
                                        <i class="fa-regular fa-eye" aria-hidden="true"></i>
                                        <span>Pratinjau</span>
                                    </button>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </section>
</div>

<?php partial('document-preview-modal'); ?>
<script src="/assets/vendor/pdfjs/pdf.min.js"></script>
