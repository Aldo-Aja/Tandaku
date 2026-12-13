<?php
declare(strict_types=1);

/**
 * Partial Komponen Viewer PDF & Penempatan TTD Bebas (DESIGN.md §5, §6, §10).
 * Merender berkas PDF asli menggunakan pdf.js lokal serta menyediakan kotak TTD
 * yang dapat digeser (drag) dan diubah ukurannya (resize) secara bebas.
 */
$fileName = isset($pdfFileName) && is_string($pdfFileName) && trim($pdfFileName) !== ''
    ? trim($pdfFileName)
    : 'Dokumen_Pengajuan.pdf';
$docTitle = isset($documentTitle) && is_string($documentTitle) && trim($documentTitle) !== ''
    ? trim($documentTitle)
    : $fileName;
$pageCount = isset($totalPages) && (int) $totalPages > 0 ? (int) $totalPages : 1;
$initialPage = isset($currentPage) && (int) $currentPage > 0 ? min($pageCount, (int) $currentPage) : 1;
$previewUrl = isset($pdfPreviewUrl) && is_string($pdfPreviewUrl) ? trim($pdfPreviewUrl) : '';
$sigSrc = isset($activeSignatureSrc) && is_string($activeSignatureSrc)
    ? \App\Models\User::normalizeSignatureDataUri(trim($activeSignatureSrc))
    : '';
$canPlaceSig = !empty($hasActiveSignature) && $sigSrc !== '';
$sigAspectRatio = 0.50;
if ($sigSrc !== '') {
    $sigBin = \App\Models\Document::decodePngDataUri($sigSrc);
    $sigInfo = $sigBin !== null ? @getimagesizefromstring($sigBin) : false;
    if (is_array($sigInfo) && (int) ($sigInfo[0] ?? 0) > 0 && (int) ($sigInfo[1] ?? 0) > 0) {
        $sigAspectRatio = round(((int) $sigInfo[1]) / ((int) $sigInfo[0]), 6);
    }
}
$initialSigWFrac = max(0.06, min(0.24, round(0.050 / ((595.0 / 842.0) * max(0.15, $sigAspectRatio)), 6)));
$initialSigWPct = number_format($initialSigWFrac * 100, 4, '.', '');
$stampsList = isset($existingStamps) && is_array($existingStamps) ? $existingStamps : [];
$stampsJson = (string) json_encode($stampsList, JSON_UNESCAPED_SLASHES);

$rawAnchor = isset($anchorContext) && is_array($anchorContext) ? $anchorContext : [];
$resolvedAnchor = [
    'signer_name' => isset($rawAnchor['signer_name']) && is_string($rawAnchor['signer_name'])
        ? trim($rawAnchor['signer_name'])
        : (isset($signerName) && is_string($signerName) ? trim($signerName) : ''),
    'signer_nip'  => isset($rawAnchor['signer_nip']) && is_string($rawAnchor['signer_nip'])
        ? trim($rawAnchor['signer_nip'])
        : '',
    'stage'       => isset($rawAnchor['stage']) && is_string($rawAnchor['stage'])
        ? trim($rawAnchor['stage'])
        : (isset($docStage) && is_string($docStage) ? trim($docStage) : ''),
    'position'    => isset($rawAnchor['position']) && is_string($rawAnchor['position'])
        ? trim($rawAnchor['position'])
        : '',
];
$anchorJson = (string) json_encode($resolvedAnchor, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
?>
<section class="signing-pdf-viewer-panel" id="signingPdfViewer" aria-label="Pratinjau Dokumen PDF <?= e($docTitle) ?>">
    <!-- Toolbar Atas Viewer PDF -->
    <div class="signing-pdf-toolbar">
        <div class="signing-pdf-toolbar-left">
            <span class="signing-pdf-filename" id="pdfViewerFileName" title="<?= e($fileName) ?>">
                <?= e($fileName) ?>
            </span>
            <span class="signing-pdf-page-status" id="pdfViewerPageText">
                HALAMAN <span id="pdfCurrentPageNum"><?= $initialPage ?></span> / <span id="pdfTotalPageNum"><?= $pageCount ?></span>
            </span>
            <div class="signing-pdf-nav-btns" role="group" aria-label="Navigasi halaman PDF">
                <button
                    type="button"
                    class="btn-pdf-control"
                    id="btnPdfPrevPage"
                    aria-label="Halaman PDF sebelumnya"
                    title="Halaman sebelumnya"
                    <?= $initialPage <= 1 ? 'disabled' : '' ?>
                >
                    <i class="fa-solid fa-chevron-left" aria-hidden="true"></i>
                </button>
                <button
                    type="button"
                    class="btn-pdf-control"
                    id="btnPdfNextPage"
                    aria-label="Halaman PDF berikutnya"
                    title="Halaman berikutnya"
                    <?= $initialPage >= $pageCount ? 'disabled' : '' ?>
                >
                    <i class="fa-solid fa-chevron-right" aria-hidden="true"></i>
                </button>
            </div>
        </div>

        <div class="signing-pdf-toolbar-right" role="group" aria-label="Kontrol perbesaran PDF">
            <button
                type="button"
                class="btn-pdf-control"
                id="btnPdfZoomOut"
                aria-label="Perkecil tampilan PDF"
                title="Perkecil tampilan"
            >
                <i class="fa-solid fa-minus" aria-hidden="true"></i>
            </button>
            <span class="signing-pdf-zoom-text" id="pdfViewerZoomLabel">SKALA 100%</span>
            <button
                type="button"
                class="btn-pdf-control"
                id="btnPdfZoomIn"
                aria-label="Perbesar tampilan PDF"
                title="Perbesar tampilan"
            >
                <i class="fa-solid fa-plus" aria-hidden="true"></i>
            </button>
        </div>
    </div>

    <!-- Bar Pengaturan Posisi TTD Bebas & Smart Auto-Anchor -->
    <div class="signing-sig-placement-bar" id="sigPlacementBar">
        <?php if ($canPlaceSig): ?>
            <div class="signing-sig-placement-meta">
                <div class="signing-sig-placement-info">
                    <i class="fa-solid fa-up-down-left-right" aria-hidden="true"></i>
                    <span>
                        Geser &amp; ubah ukuran kotak TTD pada dokumen,
                        <strong id="sigPlacementPageBadge">Posisi: Halaman 1</strong>
                    </span>
                </div>
                <div class="signing-sig-auto-status" id="sigAutoDetectStatus" role="status" aria-live="polite">
                    <i class="fa-solid fa-wand-magic-sparkles" id="sigAutoDetectIcon" aria-hidden="true"></i>
                    <span id="sigAutoDetectText">Mendeteksi posisi tanda tangan otomatis…</span>
                </div>
            </div>
            <div class="signing-sig-placement-actions">
                <button
                    type="button"
                    class="btn-sig-auto-detect"
                    id="btnAutoDetectSig"
                    title="Deteksi otomatis posisi tanda tangan berdasarkan nama atau jabatan aktif"
                >
                    <i class="fa-solid fa-wand-magic-sparkles" aria-hidden="true"></i>
                    <span id="btnAutoDetectSigLabel">Deteksi Otomatis</span>
                </button>
                <button type="button" class="btn-sig-place-here d-none" id="btnPlaceSigHere">
                    Pindahkan TTD ke Hal. <span id="btnPlaceSigHereNum">1</span>
                </button>
                <button type="button" class="btn-sig-reset-pos" id="btnResetSigPos" title="Kembalikan posisi TTD ke kanan bawah halaman aktif">
                    Atur Ulang Posisi
                </button>
            </div>
        <?php else: ?>
            <div class="signing-sig-placement-warn" id="pdfViewerMissingSigNotice">
                <i class="fa-solid fa-qrcode" aria-hidden="true"></i>
                <span>
                    Mode <strong>Kode QR Saja</strong> aktif — Anda belum memiliki TTD visual, sehingga tidak ada kotak tanda tangan yang dipindahkan pada PDF.
                    <a href="/master-ttd" class="signing-sig-master-link">Buat TTD di Kelola TTD &amp; PIN</a>
                    jika ingin membubuhkan tanda tangan visual.
                </span>
            </div>
        <?php endif; ?>
    </div>

    <!-- Area Kanvas PDF Asli + Layer Penempatan TTD Bebas -->
    <div class="signing-pdf-canvas-viewport" id="pdfCanvasViewport" tabindex="0" aria-label="Lembar dokumen PDF, gunakan tombol panah untuk navigasi">
        <div
            class="signing-pdf-sheet-frame"
            id="pdfSheetFrame"
            data-doc-id="<?= e($docId ?? '') ?>"
            data-pdf-url="<?= e($previewUrl) ?>"
            data-sig-src="<?= e($sigSrc) ?>"
            data-sig-aspect="<?= e((string) $sigAspectRatio) ?>"
            data-can-place="<?= $canPlaceSig ? '1' : '0' ?>"
            data-existing-stamps="<?= e($stampsJson) ?>"
            data-anchor-context="<?= e($anchorJson) ?>"
        >
            <div class="signing-pdf-page-stage" id="pdfPageStage">
                <canvas id="signingPdfCanvas" class="signing-pdf-canvas" aria-label="Halaman dokumen PDF <?= e($docTitle) ?>"></canvas>

                <div class="signing-pdf-loading-state" id="pdfRenderStatus">
                    <i class="fa-solid fa-spinner fa-spin" aria-hidden="true"></i>
                    <span>Memuat dokumen PDF asli…</span>
                </div>

                <!-- Overlay TTD tahap sebelumnya (read-only) & kotak TTD interaktif penandatangan saat ini -->
                <div class="signing-sig-overlay" id="pdfSignatureOverlay">
                    <div id="existingStampsLayer" class="signing-existing-stamps-layer" aria-hidden="true"></div>

                    <?php if ($canPlaceSig): ?>
                        <div
                            class="signing-sig-draggable"
                            id="draggableSigBox"
                            style="left: 62.0000%; top: 72.0000%; width: <?= e($initialSigWPct) ?>%;"
                            tabindex="0"
                            role="application"
                            aria-label="Kotak posisi tanda tangan digital. Geser dengan tetikus atau gunakan tombol panah untuk memindahkan."
                        >
                            <span class="signing-sig-box-tag">TTD Anda</span>
                            <img
                                src="<?= e($sigSrc) ?>"
                                alt="Pratinjau tanda tangan Anda"
                                class="signing-sig-box-img"
                                id="draggableSigImg"
                                draggable="false"
                            >
                            <button
                                type="button"
                                class="signing-sig-resize-handle"
                                id="sigResizeHandle"
                                aria-label="Tarik untuk mengubah ukuran tanda tangan"
                                title="Ubah ukuran TTD"
                            ></button>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</section>
