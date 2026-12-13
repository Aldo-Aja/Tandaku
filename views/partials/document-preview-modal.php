<?php
declare(strict_types=1);

/**
 * Partial Modal Pratinjau Dokumen Terpadu (PDF.js + Skala + Navigasi Halaman + Atur Unduh & Kompresi khusus Pengaju).
 * Reuse-First (AGENTS.md §5): dipakai di /dokumen, /dashboard, /pengesahan, /pengesahan/detail, dan /pelacakan/detail.
 */
?>
<div class="modal fade" id="completedDocPreviewModal" tabindex="-1" aria-labelledby="completedPreviewModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable mhs-preview-modal-dialog">
        <div class="modal-content mhs-preview-modal-content">
            <div class="mhs-preview-modal-header">
                <div class="mhs-preview-header-left">
                    <h2 class="mhs-preview-title" id="completedPreviewModalLabel">Pratinjau Dokumen Pengajuan</h2>
                    <div class="mhs-preview-meta-row">
                        <?php partial('status-badge', ['status' => 'SELESAI']); ?>
                        <span class="mhs-preview-doc-id font-mono" id="completedPreviewDocMeta">DOC-2026-00001</span>
                        <span class="text-muted small text-truncate" id="completedPreviewDocTitle">Dokumen Final</span>
                    </div>
                </div>

                <div class="mhs-preview-header-actions position-relative">
                    <a href="/pelacakan/detail" id="completedPreviewTrackingLink" class="btn-mhs-modal-secondary">
                        <i class="fa-solid fa-route" aria-hidden="true"></i>
                        <span>Pelacakan Berkas</span>
                    </a>
                    <div class="mhs-download-popover-wrap" id="completedDownloadPopoverWrap">
                        <button
                            type="button"
                            id="btnToggleDownloadOptions"
                            class="btn-mhs-modal-primary"
                            aria-expanded="false"
                            aria-controls="completedDownloadPopover"
                        >
                            <span>Atur Unduh</span>
                        </button>

                        <div
                            id="completedDownloadPopover"
                            class="mhs-download-popover d-none"
                            role="dialog"
                            aria-label="Pengaturan Unduh, Kompresi, dan Gabung Dokumen"
                        >
                            <form
                                action="/dokumen/unduh-kustom"
                                method="POST"
                                enctype="multipart/form-data"
                                id="completedCustomDownloadForm"
                            >
                                <?= \App\Helpers\Csrf::field() ?>
                                <input type="hidden" name="doc_id" id="customDownloadDocId" value="">

                                <div class="mhs-dl-section">
                                    <div class="mhs-dl-label-row">
                                        <label for="customDownloadSizeNumber" class="mhs-dl-label mb-0" id="customDownloadSizeLabel">Ukuran (dalam MB)</label>
                                        <input type="hidden" name="size_unit" id="customDownloadSizeUnit" value="mb">
                                        <button
                                            type="button"
                                            class="mhs-unit-toggle"
                                            id="btnToggleSizeUnit"
                                            data-unit="mb"
                                            aria-label="Ubah satuan ukuran antara MB dan KB"
                                        >
                                            <span class="mhs-unit-thumb" id="sizeUnitThumb">MB</span>
                                        </button>
                                    </div>
                                    <div class="mhs-dl-slider-row">
                                        <input
                                            type="range"
                                            class="mhs-dl-range"
                                            id="customDownloadSizeRange"
                                            min="0.5"
                                            max="10"
                                            step="0.5"
                                            value="1"
                                            aria-label="Penggeser ukuran maksimal"
                                        >
                                        <input
                                            type="number"
                                            class="mhs-dl-number"
                                            id="customDownloadSizeNumber"
                                            name="target_size"
                                            min="0.5"
                                            max="10"
                                            step="0.5"
                                            value="1"
                                        >
                                    </div>
                                </div>

                                <div class="mhs-dl-section">
                                    <div class="mhs-dl-label">Gabung Berkas</div>
                                    <div class="mhs-dl-toggle-row">
                                        <span class="mhs-dl-toggle-text">Gabung Dokumen</span>
                                        <label class="mhs-dl-switch" aria-label="Aktifkan Gabung Dokumen">
                                            <input type="checkbox" name="merge_enabled" value="1" id="toggleMergeDoc">
                                            <span class="mhs-dl-switch-slider"></span>
                                        </label>
                                    </div>
                                    <div id="mergeFileInputWrap" class="mhs-dl-merge-files d-none">
                                        <label for="mergeExtraFilesInput" class="form-label small text-muted mb-1">
                                            Pilih berkas PDF tambahan untuk digabungkan (Maks. 5 berkas, 2 MB per berkas):
                                        </label>
                                        <input
                                            type="file"
                                            class="form-control form-control-sm"
                                            id="mergeExtraFilesInput"
                                            name="merge_files[]"
                                            accept=".pdf,application/pdf"
                                            multiple
                                        >
                                        <div class="form-text text-muted small mt-1">
                                            Catatan: Berkas hasil penggabungan adalah salinan turunan dan tidak dapat diverifikasi lewat hash SHA-256 publik. Gunakan berkas final asli untuk verifikasi.
                                        </div>
                                    </div>
                                </div>

                                <button type="submit" class="mhs-dl-submit-btn" id="btnConfirmCustomDownload">
                                    Unduh
                                </button>
                            </form>
                        </div>
                    </div>
                    <button type="button" class="mhs-preview-close-btn" data-bs-dismiss="modal" aria-label="Tutup pratinjau">
                        <img src="/assets/images/icon_modal_close.svg" alt="" width="15" height="15" aria-hidden="true">
                    </button>
                </div>
            </div>

            <div class="mhs-preview-toolbar">
                <div class="mhs-preview-toolbar-group" role="group" aria-label="Navigasi halaman PDF">
                    <button type="button" class="btn-mhs-pdf-ctrl" id="btnCompletedPrevPage" aria-label="Halaman sebelumnya" disabled>
                        <i class="fa-solid fa-chevron-left" aria-hidden="true"></i>
                    </button>
                    <span class="mhs-preview-page-badge" id="completedPreviewPageBadge">HALAMAN 1 / 1</span>
                    <button type="button" class="btn-mhs-pdf-ctrl" id="btnCompletedNextPage" aria-label="Halaman berikutnya" disabled>
                        <i class="fa-solid fa-chevron-right" aria-hidden="true"></i>
                    </button>
                </div>

                <div class="mhs-preview-toolbar-group" role="group" aria-label="Kontrol perbesaran PDF">
                    <button type="button" class="btn-mhs-pdf-ctrl" id="btnCompletedZoomOut" aria-label="Perkecil pratinjau" disabled>
                        <i class="fa-solid fa-minus" aria-hidden="true"></i>
                    </button>
                    <span class="mhs-preview-zoom-badge" id="completedPreviewZoomBadge">SKALA 100%</span>
                    <button type="button" class="btn-mhs-pdf-ctrl" id="btnCompletedZoomIn" aria-label="Perbesar pratinjau" disabled>
                        <i class="fa-solid fa-plus" aria-hidden="true"></i>
                    </button>
                </div>
            </div>

            <div class="modal-body mhs-preview-modal-body">
                <div class="mhs-preview-canvas-stage">
                    <div class="mhs-preview-status-box" id="completedPreviewStatusBox" role="status" aria-live="polite">
                        <i class="fa-solid fa-spinner fa-spin fs-3 text-primary" id="completedPreviewStatusIcon" aria-hidden="true"></i>
                        <span id="completedPreviewStatusText">Memuat pratinjau dokumen PDF terenkripsi…</span>
                    </div>
                    <canvas id="completedPreviewPdfCanvas" class="mhs-preview-pdf-canvas d-none" aria-label="Pratinjau dokumen PDF selesai"></canvas>
                </div>
            </div>
        </div>
    </div>
</div>
