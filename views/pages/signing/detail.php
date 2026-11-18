<?php
declare(strict_types=1);

/**
 * Halaman Pengesahan PDF — PIN 6-Digit & Tolak / Minta Revisi (Figma Section 34:8262 Frames 2 & 3: 34:8735 & 34:8783).
 */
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
?>
<div class="signing-detail-page">
    <!-- Header Dokumen Pengesahan PDF (Figma 34:8756 / 34:8804 + Tombol 34:8748 / 34:8796) -->
    <header class="signing-doc-header">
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
                <span>Semua pengajuan</span>
            </a>
        </div>

        <div class="signing-header-main-row">
            <div class="signing-header-info">
                <div class="signing-id-status-row">
                    <span class="signing-doc-id font-mono"><?= e($currentDoc['id']) ?></span>
                    <?php partial('status-badge', ['status' => $currentDoc['status']]); ?>
                </div>

                <h1 class="signing-page-title">Pengesahan PDF</h1>
                <p class="signing-page-subtitle mb-0">
                    <?= e($currentDoc['title']) ?> &mdash; Pengaju: <?= e($currentDoc['owner'] ?? 'Mahasiswa') ?> | <?= e($currentDoc['department'] ?? 'Jurusan Teknik Informatika & Komputer PNJ') ?>
                </p>
            </div>

            <div class="signing-header-cta">
                <button
                    type="button"
                    id="btnHeaderTandaTangani"
                    class="btn-header-tanda-tangani <?= $isPinComplete ? 'is-pin-ready' : 'is-pin-incomplete' ?>"
                    title="Bubuhkan tanda tangan digital setelah mengisi 6 digit PIN"
                >
                    <span>Tanda Tangani</span>
                </button>
            </div>
        </div>

        <div class="signing-header-divider" aria-hidden="true"></div>
    </header>

    <!-- Area Kerja 2 Kolom: Viewer PDF di Kiri + Panel PIN & Tolak/Revisi di Kanan -->
    <div class="signing-workspace-grid">
        <!-- Kolom Kiri: Viewer PDF (Figma 34:8751 / 34:8799) -->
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
            <!-- Kartu Atas: Masukkan PIN 6-Digit (Figma 34:8764 / 34:8812) -->
            <section class="signing-card signing-pin-card" aria-labelledby="pinCardTitle">
                <form action="/pengesahan/sign" method="POST" id="pinSignForm" novalidate>
                    <?= \App\Helpers\Csrf::field() ?>
                    <input type="hidden" name="doc_id" id="signDocIdInput" value="<?= e($currentDoc['id']) ?>">
                    <input type="hidden" name="sig_page" id="sigPageInput" value="1">
                    <input type="hidden" name="sig_x" id="sigXInput" value="0.60">
                    <input type="hidden" name="sig_y" id="sigYInput" value="0.72">
                    <input type="hidden" name="sig_w" id="sigWInput" value="0.24">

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
                        ]); ?>
                        <div class="signing-validation-error d-none" id="pinValidationError" role="alert"></div>
                    </div>

                    <div class="signing-pin-submit-wrap">
                        <button type="submit" class="btn-confirm-ttd" id="btnConfirmTtd">
                            Konfirmasi TTD
                        </button>
                    </div>
                </form>
            </section>

            <!-- Kartu Bawah: Tolak / Minta Revisi (Figma 34:8738 / 34:8786) -->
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
                        <button type="submit" class="btn-send-revision-note" id="btnSendRevisionNote">
                            Kirim Catatan Revisi
                        </button>
                    </div>
                </form>
            </section>
        </div>
    </div>
</div>

<script src="/assets/vendor/pdfjs/pdf.min.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
    const pinInputs = Array.from(document.querySelectorAll('.pin-digit-box'));
    const pinBoxesRow = document.querySelector('.pin-boxes-row');
    const combinedPinInput = document.getElementById('combinedPinInput');
    const btnHeaderTandaTangani = document.getElementById('btnHeaderTandaTangani');
    const pinSignForm = document.getElementById('pinSignForm');
    const pinValidationError = document.getElementById('pinValidationError');

    const rejectRevisionForm = document.getElementById('rejectRevisionForm');
    const revisionReasonInput = document.getElementById('revisionReasonInput');
    const revisionNoteTextarea = document.getElementById('revisionNoteTextarea');
    const rejectValidationError = document.getElementById('rejectValidationError');

    const btnPdfPrevPage = document.getElementById('btnPdfPrevPage');
    const btnPdfNextPage = document.getElementById('btnPdfNextPage');
    const pdfCurrentPageNum = document.getElementById('pdfCurrentPageNum');
    const pdfTotalPageNum = document.getElementById('pdfTotalPageNum');
    const btnPdfZoomOut = document.getElementById('btnPdfZoomOut');
    const btnPdfZoomIn = document.getElementById('btnPdfZoomIn');
    const pdfViewerZoomLabel = document.getElementById('pdfViewerZoomLabel');
    const pdfSheetFrame = document.getElementById('pdfSheetFrame');
    const pdfCanvasViewport = document.getElementById('pdfCanvasViewport');
    const pdfPageStage = document.getElementById('pdfPageStage');
    const signingPdfCanvas = document.getElementById('signingPdfCanvas');
    const pdfRenderStatus = document.getElementById('pdfRenderStatus');
    const pdfSignatureOverlay = document.getElementById('pdfSignatureOverlay');
    const existingStampsLayer = document.getElementById('existingStampsLayer');
    const draggableSigBox = document.getElementById('draggableSigBox');
    const draggableSigImg = document.getElementById('draggableSigImg');
    const sigResizeHandle = document.getElementById('sigResizeHandle');
    const sigPlacementPageBadge = document.getElementById('sigPlacementPageBadge');
    const sigAutoDetectStatus = document.getElementById('sigAutoDetectStatus');
    const sigAutoDetectIcon = document.getElementById('sigAutoDetectIcon');
    const sigAutoDetectText = document.getElementById('sigAutoDetectText');
    const btnAutoDetectSig = document.getElementById('btnAutoDetectSig');
    const btnAutoDetectSigLabel = document.getElementById('btnAutoDetectSigLabel');
    const btnPlaceSigHere = document.getElementById('btnPlaceSigHere');
    const btnPlaceSigHereNum = document.getElementById('btnPlaceSigHereNum');
    const btnResetSigPos = document.getElementById('btnResetSigPos');
    const sigPageInput = document.getElementById('sigPageInput');
    const sigXInput = document.getElementById('sigXInput');
    const sigYInput = document.getElementById('sigYInput');
    const sigWInput = document.getElementById('sigWInput');

    function hidePinError() {
        if (pinValidationError) {
            pinValidationError.textContent = '';
            pinValidationError.classList.add('d-none');
        }
    }

    function showPinError(msg) {
        if (pinValidationError) {
            pinValidationError.textContent = msg;
            pinValidationError.classList.remove('d-none');
        }
    }

    function hideRejectError() {
        if (rejectValidationError) {
            rejectValidationError.textContent = '';
            rejectValidationError.classList.add('d-none');
        }
    }

    function showRejectError(msg) {
        if (rejectValidationError) {
            rejectValidationError.textContent = msg;
            rejectValidationError.classList.remove('d-none');
        }
    }

    function syncPinState(activeIndex) {
        let combined = '';
        let firstEmptyIdx = -1;

        pinInputs.forEach(function (inp, idx) {
            const cleanDigit = String(inp.value || '').replace(/\D+/g, '').slice(0, 1);
            inp.value = cleanDigit;
            combined += cleanDigit;
            if (cleanDigit === '' && firstEmptyIdx === -1) {
                firstEmptyIdx = idx;
            }
        });

        const isComplete = (combined.length === 6 && pinInputs.length === 6);
        const focusTargetIdx = (typeof activeIndex === 'number' && activeIndex >= 0)
            ? activeIndex
            : (firstEmptyIdx !== -1 ? firstEmptyIdx : (pinInputs.length - 1));

        if (combinedPinInput) {
            combinedPinInput.value = combined;
        }
        if (pinBoxesRow) {
            pinBoxesRow.classList.toggle('is-pin-complete', isComplete);
        }

        pinInputs.forEach(function (inp, idx) {
            const hasVal = inp.value !== '';
            inp.classList.toggle('is-filled', hasVal);
            inp.classList.toggle('is-pin-complete', isComplete);
            inp.classList.toggle('is-active-box', !isComplete && idx === focusTargetIdx);
        });

        // Transisi Frame 2 (34:8735: #64748b) <-> Frame 3 (34:8783: #5e4ae3)
        if (btnHeaderTandaTangani) {
            btnHeaderTandaTangani.classList.toggle('is-pin-ready', isComplete);
            btnHeaderTandaTangani.classList.toggle('is-pin-incomplete', !isComplete);
        }

        if (isComplete) {
            hidePinError();
        }
    }

    pinInputs.forEach(function (inp, idx) {
        inp.addEventListener('focus', function () {
            syncPinState(idx);
        });

        inp.addEventListener('input', function () {
            const raw = String(inp.value || '').replace(/\D+/g, '');
            if (raw.length > 1) {
                // Jika beberapa digit diketik/ditempel sekaligus
                for (let k = 0; k < raw.length && (idx + k) < pinInputs.length; k++) {
                    pinInputs[idx + k].value = raw.charAt(k);
                }
                const nextIdx = Math.min(pinInputs.length - 1, idx + raw.length);
                pinInputs[nextIdx].focus();
                syncPinState(nextIdx);
                return;
            }

            inp.value = raw;
            hidePinError();

            if (raw !== '' && idx < pinInputs.length - 1) {
                pinInputs[idx + 1].focus();
                syncPinState(idx + 1);
            } else {
                syncPinState(idx);
            }
        });

        inp.addEventListener('keydown', function (e) {
            if (e.key === 'Backspace') {
                if (inp.value === '' && idx > 0) {
                    e.preventDefault();
                    pinInputs[idx - 1].value = '';
                    pinInputs[idx - 1].focus();
                    syncPinState(idx - 1);
                } else {
                    inp.value = '';
                    syncPinState(idx);
                }
            } else if (e.key === 'ArrowLeft' && idx > 0) {
                e.preventDefault();
                pinInputs[idx - 1].focus();
                syncPinState(idx - 1);
            } else if (e.key === 'ArrowRight' && idx < pinInputs.length - 1) {
                e.preventDefault();
                pinInputs[idx + 1].focus();
                syncPinState(idx + 1);
            }
        });

        inp.addEventListener('paste', function (e) {
            const pasted = (e.clipboardData && typeof e.clipboardData.getData === 'function')
                ? e.clipboardData.getData('text')
                : '';
            const digits = String(pasted || '').replace(/\D+/g, '').slice(0, 6);
            if (digits !== '') {
                e.preventDefault();
                for (let i = 0; i < pinInputs.length; i++) {
                    pinInputs[i].value = digits.charAt(i) || '';
                }
                const targetIdx = Math.min(pinInputs.length - 1, digits.length);
                pinInputs[targetIdx].focus();
                syncPinState(targetIdx);
            }
        });
    });

    if (btnHeaderTandaTangani) {
        btnHeaderTandaTangani.addEventListener('click', function () {
            syncPinState();
            const pinVal = combinedPinInput ? String(combinedPinInput.value || '') : '';
            if (/^\d{6}$/.test(pinVal) && pinSignForm) {
                hidePinError();
                pinSignForm.submit();
            } else {
                showPinError('Harap lengkapi ke-6 digit PIN otorisasi terlebih dahulu sebelum menandatangani dokumen.');
                const emptyBox = pinInputs.find(function (inp) { return inp.value === ''; }) || pinInputs[0];
                if (emptyBox) {
                    emptyBox.focus();
                }
            }
        });
    }

    if (pinSignForm) {
        pinSignForm.addEventListener('submit', function (e) {
            syncPinState();
            const pinVal = combinedPinInput ? String(combinedPinInput.value || '') : '';
            if (!/^\d{6}$/.test(pinVal)) {
                e.preventDefault();
                showPinError('PIN otorisasi wajib terdiri dari tepat 6 digit angka.');
                const emptyBox = pinInputs.find(function (inp) { return inp.value === ''; }) || pinInputs[0];
                if (emptyBox) {
                    emptyBox.focus();
                }
                return;
            }
            hidePinError();
        });
    }

    if (revisionReasonInput) {
        revisionReasonInput.addEventListener('input', hideRejectError);
    }
    if (revisionNoteTextarea) {
        revisionNoteTextarea.addEventListener('input', hideRejectError);
    }

    if (rejectRevisionForm) {
        rejectRevisionForm.addEventListener('submit', function (e) {
            const titleVal = revisionReasonInput ? String(revisionReasonInput.value || '').trim() : '';
            const commentVal = revisionNoteTextarea ? String(revisionNoteTextarea.value || '').trim() : '';

            if (titleVal === '') {
                e.preventDefault();
                showRejectError('Pokok catatan revisi wajib diisi.');
                if (revisionReasonInput) {
                    revisionReasonInput.focus();
                }
                return;
            }

            if (commentVal === '') {
                e.preventDefault();
                showRejectError('Detail instruksi perbaikan revisi wajib diisi.');
                if (revisionNoteTextarea) {
                    revisionNoteTextarea.focus();
                }
                return;
            }

            hideRejectError();
        });
    }

    // Rendering PDF Asli (pdf.js lokal), Smart Auto-Anchor Bertingkat, & Penempatan TTD Bebas (Drag & Resize)
    let totalPages = pdfTotalPageNum ? Math.max(1, parseInt(pdfTotalPageNum.textContent || '1', 10) || 1) : 1;
    let currentPage = pdfCurrentPageNum ? Math.max(1, parseInt(pdfCurrentPageNum.textContent || '1', 10) || 1) : 1;
    const zoomLevels = [75, 100, 125, 150];
    let zoomIndex = 1;

    let pdfDoc = null;
    let renderTask = null;

    // Posisi TTD aktif dalam pecahan 0..1 terhadap dimensi halaman yang tampil
    let sigPlacement = {
        page: 1,
        x: 0.62,
        y: 0.72,
        w: 0.24,
    };

    const canPlaceSignature = pdfSheetFrame
        ? (pdfSheetFrame.getAttribute('data-can-place') === '1')
        : Boolean(draggableSigBox);

    const existingStamps = (function () {
        if (!pdfSheetFrame) return [];
        const raw = pdfSheetFrame.getAttribute('data-existing-stamps') || '[]';
        try {
            const parsed = JSON.parse(raw);
            return Array.isArray(parsed) ? parsed : [];
        } catch (err) {
            return [];
        }
    })();

    const anchorContext = (function () {
        if (!pdfSheetFrame) return { signer_name: '', signer_nip: '', stage: '', position: '' };
        const raw = pdfSheetFrame.getAttribute('data-anchor-context') || '{}';
        try {
            const parsed = JSON.parse(raw);
            return (parsed && typeof parsed === 'object') ? parsed : {};
        } catch (err) {
            return {};
        }
    })();

    let anchorCandidates = [];
    let activeCandidateIndex = -1;
    let hasManualInteraction = false;
    let isScanningAnchors = false;
    let fallbackReason = 'no_match'; // 'scanned_pdf' | 'no_match'
    let snapHighlightTimer = null;

    function getImageAspectRatio() {
        if (draggableSigImg && draggableSigImg.naturalWidth > 0 && draggableSigImg.naturalHeight > 0) {
            return draggableSigImg.naturalHeight / draggableSigImg.naturalWidth;
        }
        return 0.38;
    }

    function getSignatureHeightFraction() {
        if (!pdfPageStage || pdfPageStage.clientWidth <= 0 || pdfPageStage.clientHeight <= 0) {
            return Math.min(0.85, sigPlacement.w * (595 / 842) * getImageAspectRatio());
        }
        const boxWpx = sigPlacement.w * pdfPageStage.clientWidth;
        const boxHpx = boxWpx * getImageAspectRatio();
        return Math.min(0.85, boxHpx / pdfPageStage.clientHeight);
    }

    function overlapsExistingStamp(pageNo, x, y, w, hFrac, pageRatioOpt) {
        const ratio = (typeof pageRatioOpt === 'number' && pageRatioOpt > 0)
            ? pageRatioOpt
            : ((pdfPageStage && pdfPageStage.clientWidth > 0 && pdfPageStage.clientHeight > 0)
                ? (pdfPageStage.clientWidth / pdfPageStage.clientHeight)
                : (595 / 842));
        const stampAspect = getImageAspectRatio();
        for (let i = 0; i < existingStamps.length; i++) {
            const st = existingStamps[i];
            if (!st || Number(st.page) !== pageNo) continue;
            const sx = Number(st.x || 0);
            const sy = Number(st.y || 0);
            const sw = Number(st.w || 0.24);
            const sh = Math.max(0.045, sw * ratio * stampAspect);
            const overlapX = Math.min(x + w, sx + sw) - Math.max(x, sx);
            const overlapY = Math.min(y + hFrac, sy + sh) - Math.max(y, sy);
            if (overlapX > 0.015 && overlapY > 0.012) {
                return true;
            }
        }
        return false;
    }

    function computeSafeFallbackPlacement(targetPage) {
        const w = 0.24;
        const hFrac = Math.min(0.35, w * (595 / 842) * getImageAspectRatio());
        const slots = [
            { x: 0.62, y: 0.72 },
            { x: 0.12, y: 0.72 },
            { x: 0.37, y: 0.72 },
            { x: 0.62, y: 0.56 },
            { x: 0.12, y: 0.56 },
            { x: 0.37, y: 0.56 },
            { x: 0.62, y: 0.40 },
            { x: 0.12, y: 0.40 },
        ];
        for (let i = 0; i < slots.length; i++) {
            if (!overlapsExistingStamp(targetPage, slots[i].x, slots[i].y, w, hFrac)) {
                return { page: targetPage, x: slots[i].x, y: slots[i].y, w: w };
            }
        }
        return { page: targetPage, x: 0.62, y: 0.72, w: w };
    }

    function syncAutoDetectButtonLabel() {
        if (!btnAutoDetectSig) return;
        btnAutoDetectSig.disabled = isScanningAnchors;
        if (!btnAutoDetectSigLabel) return;
        if (isScanningAnchors) {
            btnAutoDetectSigLabel.textContent = 'Mendeteksi…';
            return;
        }
        const count = anchorCandidates.length;
        if (count > 1) {
            if (activeCandidateIndex >= 0 && activeCandidateIndex < count) {
                btnAutoDetectSigLabel.textContent = 'Deteksi Otomatis (Lokasi ' + (activeCandidateIndex + 1) + '/' + count + ')';
            } else {
                btnAutoDetectSigLabel.textContent = 'Deteksi Otomatis (' + count + ' Lokasi)';
            }
        } else {
            btnAutoDetectSigLabel.textContent = 'Deteksi Otomatis';
        }
    }

    function updateAutoDetectStatusUI(state, message) {
        if (sigAutoDetectStatus) {
            sigAutoDetectStatus.classList.toggle('is-matched', state === 'matched');
            sigAutoDetectStatus.classList.toggle('is-fallback', state === 'fallback');
            sigAutoDetectStatus.classList.toggle('is-manual', state === 'manual');
        }
        if (sigAutoDetectIcon) {
            if (state === 'scanning') {
                sigAutoDetectIcon.className = 'fa-solid fa-spinner fa-spin';
            } else if (state === 'matched') {
                sigAutoDetectIcon.className = 'fa-solid fa-wand-magic-sparkles';
            } else if (state === 'fallback') {
                sigAutoDetectIcon.className = 'fa-solid fa-circle-info';
            } else {
                sigAutoDetectIcon.className = 'fa-solid fa-arrows-up-down-left-right';
            }
        }
        if (sigAutoDetectText) {
            sigAutoDetectText.textContent = message;
        }
        syncAutoDetectButtonLabel();
    }

    function markManualAdjustment(customMessage) {
        hasManualInteraction = true;
        activeCandidateIndex = -1;
        updateAutoDetectStatusUI(
            'manual',
            customMessage || ('Posisi disesuaikan manual pada Halaman ' + sigPlacement.page)
        );
    }

    function flashAutoSnapHighlight() {
        if (!draggableSigBox) return;
        draggableSigBox.classList.add('is-auto-snapped');
        if (typeof setTimeout === 'function') {
            if (snapHighlightTimer && typeof clearTimeout === 'function') {
                clearTimeout(snapHighlightTimer);
            }
            snapHighlightTimer = setTimeout(function () {
                if (draggableSigBox) {
                    draggableSigBox.classList.remove('is-auto-snapped');
                }
            }, 900);
        }
    }

    function normalizeForMatch(raw) {
        return String(raw || '')
            .toLowerCase()
            .replace(/[^a-z0-9]+/g, ' ')
            .trim();
    }

    function escapeRegExp(str) {
        return String(str || '').replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
    }

    function containsPhraseBounded(haystackNorm, phraseNorm) {
        if (!haystackNorm || !phraseNorm) return false;
        const re = new RegExp('(?:^|\\s)' + escapeRegExp(phraseNorm) + '(?:$|\\s)');
        return re.test(haystackNorm);
    }

    function extractSignerIdentity(rawName, rawNip) {
        const noParen = String(rawName || '')
            .replace(/\([^)]*\)/g, ' ')
            .replace(/\[[^\]]*\]/g, ' ')
            .replace(/\s+/g, ' ')
            .trim();
        const beforeComma = noParen.split(',')[0].trim();

        const prefixTitles = new Set([
            'prof', 'dr', 'ir', 'drs', 'dra', 'eng', 'ing', 'rer', 'nat', 'phil', 'hc',
            'h', 'hj', 'kh', 'ny', 'tn', 'bpk', 'ibu', 'sdr', 'sdri',
        ]);
        const suffixDegrees = new Set([
            'st', 'mt', 'skom', 'mkom', 'msc', 'phd', 'msi', 'mpd', 'spd',
            'se', 'mm', 'ak', 'ca', 'str', 'strkom', 'amd', 'amdkom', 'sh', 'mh',
            'ipu', 'asean', 'mba', 'med', 'mhum', 'ssi', 'ssos', 'msos',
        ]);
        const roleOnlyWords = new Set([
            'dosen', 'pembimbing', 'pengampu', 'penguji', 'koordinator', 'program', 'studi',
            'prodi', 'ketua', 'kepala', 'jurusan', 'kajur', 'kaprodi', 'himpunan', 'kahim',
            'ksm', 'mahasiswa', 'penandatangan', 'admin', 'tik', 'pnj', 'pengesahan', 'utama',
            'akademik', 'peninjau', 'umum', 'wakil', 'sekretaris', 'i', 'ii', '1', '2',
        ]);

        const rawWords = normalizeForMatch(beforeComma).split(/\s+/).filter(Boolean);
        let start = 0;
        while (start < rawWords.length && prefixTitles.has(rawWords[start])) {
            start++;
        }
        let end = rawWords.length;
        while (end > start + 1) {
            if (end - start >= 4 && suffixDegrees.has(rawWords.slice(end - 3, end).join(''))) {
                end -= 3;
            } else if (end - start >= 3 && suffixDegrees.has(rawWords.slice(end - 2, end).join(''))) {
                end -= 2;
            } else if (suffixDegrees.has(rawWords[end - 1])) {
                end -= 1;
            } else {
                break;
            }
        }

        let coreWords = rawWords.slice(start, end);
        const isPureRoleLabel = coreWords.length > 0 && coreWords.every(function (w) {
            return roleOnlyWords.has(w) || /^\d+$/.test(w);
        });
        if (isPureRoleLabel) {
            coreWords = [];
        }

        const significantTokens = coreWords.filter(function (w) { return w.length >= 3; });
        const corePhrase = coreWords.join(' ');
        const cleanDigitsNip = String(rawNip || '').replace(/\D+/g, '');

        return {
            displayLabel: noParen || String(rawName || 'Penandatangan').trim(),
            corePhrase: corePhrase,
            coreWords: coreWords,
            significantTokens: significantTokens,
            cleanNip: cleanDigitsNip.length >= 8 ? cleanDigitsNip : '',
        };
    }

    function buildStageSearchPatterns(rawStage, rawPosition) {
        const expandRoleSource = function (sourceText) {
            const normSrc = normalizeForMatch(sourceText || '');
            const list = [];
            const add = function (p) {
                const norm = normalizeForMatch(p);
                if (norm.length >= 4 && list.indexOf(norm) === -1) {
                    list.push(norm);
                }
            };
            if (!normSrc) return list;

            if (normSrc.indexOf('pembimbing') !== -1) {
                ['dosen pembimbing', 'pembimbing akademik', 'pembimbing tugas akhir', 'pembimbing utama', 'pembimbing 1', 'pembimbing i', 'pembimbing'].forEach(add);
            }
            if (normSrc.indexOf('pengampu') !== -1) {
                ['dosen pengampu', 'pengampu mata kuliah', 'pengampu'].forEach(add);
            }
            if (normSrc.indexOf('penguji') !== -1) {
                ['dosen penguji', 'ketua penguji', 'penguji'].forEach(add);
            }
            if (normSrc.indexOf('koordinator') !== -1 || normSrc.indexOf('kaprodi') !== -1 || normSrc.indexOf('prodi') !== -1) {
                ['koordinator program studi', 'koordinator prodi', 'ketua program studi', 'ketua prodi', 'kaprodi'].forEach(add);
            }
            if (normSrc.indexOf('kajur') !== -1 || normSrc.indexOf('ketua jurusan') !== -1 || normSrc.indexOf('kepala jurusan') !== -1) {
                ['ketua jurusan', 'kepala jurusan', 'kajur', 'pengesahan kajur'].forEach(add);
            }
            if (normSrc.indexOf('himpunan') !== -1 || normSrc.indexOf('kahim') !== -1) {
                ['ketua himpunan mahasiswa', 'ketua umum himpunan', 'ketua himpunan', 'kahim'].forEach(add);
            }
            if (normSrc.indexOf('ksm') !== -1) {
                ['ketua ksm'].forEach(add);
            }

            const stripped = normalizeForMatch(String(sourceText || '').replace(/^pengesahan\s+/i, ''));
            if (stripped !== '' && stripped !== 'pengesahan' && stripped !== 'penandatangan') {
                add(stripped);
                add(sourceText || '');
            }
            return list;
        };

        // Utamakan jabatan tahap aktif dokumen (stage) agar akun berjabatan ganda tidak menyasar kolom tahap lain
        let patterns = expandRoleSource(rawStage);
        if (patterns.length === 0) {
            patterns = expandRoleSource(rawPosition);
        }

        patterns.sort(function (a, b) { return b.length - a.length; });
        return patterns;
    }

    function computeCandidateBox(cand) {
        const aspect = getImageAspectRatio();
        const pageRatio = (cand.vpWidth > 0 && cand.vpHeight > 0) ? (cand.vpWidth / cand.vpHeight) : (595 / 842);
        let w = 0.23;
        let hFrac = w * pageRatio * aspect;
        let y = 0.72;

        if (cand.mode === 'above') {
            if (cand.upperLimitFrac !== null) {
                const gapFrac = Math.max(0.025, cand.refTopFrac - cand.upperLimitFrac);
                if (hFrac > gapFrac * 0.88) {
                    w = Math.max(0.15, (gapFrac * 0.88) / Math.max(0.05, pageRatio * aspect));
                    hFrac = w * pageRatio * aspect;
                }
            }
            y = cand.refTopFrac - hFrac - 0.005;
            if (cand.upperLimitFrac !== null && y < cand.upperLimitFrac + 0.002) {
                y = Math.max(0.005, (cand.upperLimitFrac + cand.refTopFrac - hFrac) / 2);
            }
        } else if (cand.mode === 'below') {
            if (cand.lowerLimitFrac !== null && (cand.lowerLimitFrac - cand.refBottomFrac) <= 0.20) {
                const gapFrac = Math.max(0.025, cand.lowerLimitFrac - cand.refBottomFrac);
                if (hFrac > gapFrac * 0.88) {
                    w = Math.max(0.15, (gapFrac * 0.88) / Math.max(0.05, pageRatio * aspect));
                    hFrac = w * pageRatio * aspect;
                }
                y = cand.lowerLimitFrac - hFrac - 0.005;
                if (y < cand.refBottomFrac + 0.002) {
                    y = Math.max(0.005, (cand.refBottomFrac + cand.lowerLimitFrac - hFrac) / 2);
                }
            } else {
                y = cand.refBottomFrac + 0.008;
            }
        } else {
            y = ((cand.refTopFrac + cand.refBottomFrac) / 2) - (hFrac / 2);
        }

        const x = Math.max(0.02, Math.min(0.98 - w, cand.centerXFrac - (w / 2)));
        y = Math.max(0.01, Math.min(Math.max(0.01, 0.96 - hFrac), y));

        return {
            page: cand.page,
            x: x,
            y: y,
            w: w,
            hFrac: hFrac,
        };
    }

    async function extractSegmentsFromPage(page, pageNo) {
        const vp = page.getViewport({ scale: 1 });
        const tc = await page.getTextContent();
        const items = Array.isArray(tc && tc.items) ? tc.items : [];

        const rawRuns = [];
        let pageCharCount = 0;

        for (let i = 0; i < items.length; i++) {
            const it = items[i];
            if (!it || typeof it.str !== 'string') continue;
            const trimmed = it.str.trim();
            if (trimmed === '') continue;

            pageCharCount += trimmed.length;

            const tr = Array.isArray(it.transform) && it.transform.length >= 6
                ? it.transform
                : [11, 0, 0, 11, 50, 700];
            const ta = Number(tr[0]) || 0;
            const tb = Number(tr[1]) || 0;
            const tcMat = Number(tr[2]) || 0;
            const td = Number(tr[3]) || 0;
            const tx = Number(tr[4]) || 0;
            const ty = Number(tr[5]) || 0;

            const bLen = Math.hypot(ta, tb);
            const aLen = Math.hypot(tcMat, td);
            const fontH = Number(it.height) > 0 ? Number(it.height) : (aLen > 0 ? aLen : (bLen > 0 ? bLen : 11));
            const ux = bLen > 1e-6 ? (ta / bLen) : 1;
            const uy = bLen > 1e-6 ? (tb / bLen) : 0;
            const ax = aLen > 1e-6 ? ((tcMat / aLen) * fontH) : 0;
            const ay = aLen > 1e-6 ? ((td / aLen) * fontH) : fontH;
            const advW = Math.max(2, Number(it.width) || (trimmed.length * fontH * 0.5));

            const conv = typeof vp.convertToViewportPoint === 'function'
                ? function (px, py) { return vp.convertToViewportPoint(px, py); }
                : function (px, py) { return [px, vp.height - py]; };

            const p0 = conv(tx, ty);
            const p1 = conv(tx + ux * advW, ty + uy * advW);
            const p2 = conv(tx + ax, ty + ay);
            const p3 = conv(tx + ux * advW + ax, ty + uy * advW + ay);

            const left = Math.min(p0[0], p1[0], p2[0], p3[0]);
            const right = Math.max(p0[0], p1[0], p2[0], p3[0]);
            const top = Math.min(p0[1], p1[1], p2[1], p3[1]);
            const bottom = Math.max(p0[1], p1[1], p2[1], p3[1]);

            // Abaikan watermark footer sistem di tepi paling bawah halaman
            if ((top / Math.max(1, vp.height)) > 0.94 && (/\bkode\s*:/i.test(trimmed) || /\bDOC-\d{4}-\d+/i.test(trimmed))) {
                continue;
            }

            rawRuns.push({
                str: it.str,
                left: left,
                right: right,
                top: top,
                bottom: bottom,
                height: Math.max(4, bottom - top),
                cy: (top + bottom) / 2,
            });
        }

        // Kelompokkan ke baris horizontal berdasarkan kedekatan koordinat vertikal cy
        rawRuns.sort(function (a, b) {
            return (a.cy - b.cy) || (a.left - b.left);
        });

        const rows = [];
        for (let i = 0; i < rawRuns.length; i++) {
            const r = rawRuns[i];
            let matchedRow = null;
            for (let j = rows.length - 1; j >= 0; j--) {
                const candRow = rows[j];
                const tol = Math.max(4, Math.min(r.height, candRow.avgH) * 0.58);
                if (Math.abs(r.cy - candRow.cy) <= tol) {
                    matchedRow = candRow;
                    break;
                }
                if (r.cy - candRow.cy > 20) break;
            }
            if (matchedRow) {
                const n = matchedRow.runs.length;
                matchedRow.cy = (matchedRow.cy * n + r.cy) / (n + 1);
                matchedRow.avgH = (matchedRow.avgH * n + r.height) / (n + 1);
                matchedRow.runs.push(r);
            } else {
                rows.push({ cy: r.cy, avgH: r.height, runs: [r] });
            }
        }

        // Pisahkan setiap baris menjadi segmen per kolom agar blok TTD 2/3 kolom tidak menyatu ke tengah halaman
        const segments = [];
        for (let rIdx = 0; rIdx < rows.length; rIdx++) {
            const row = rows[rIdx];
            row.runs.sort(function (a, b) { return a.left - b.left; });

            const rowSegs = [];
            let cur = null;

            for (let k = 0; k < row.runs.length; k++) {
                const run = row.runs[k];
                if (!cur) {
                    cur = {
                        text: run.str,
                        left: run.left,
                        right: run.right,
                        top: run.top,
                        bottom: run.bottom,
                        avgH: run.height,
                        count: 1,
                    };
                    continue;
                }

                const gapX = run.left - cur.right;
                const colSplitGap = Math.max(11, Math.min(cur.avgH * 1.55, vp.width * 0.028));
                const curTrim = cur.text.trim();
                const runTrim = run.str.trim();
                const isOpenParenPair = (
                    curTrim.charAt(0) === '('
                    && curTrim.indexOf(')') === -1
                    && (/^[._\-…\s]+$/.test(run.str) || runTrim.charAt(0) === ')')
                    && (run.right - cur.left) <= vp.width * 0.48
                );

                if (gapX > colSplitGap && !isOpenParenPair) {
                    rowSegs.push(cur);
                    cur = {
                        text: run.str,
                        left: run.left,
                        right: run.right,
                        top: run.top,
                        bottom: run.bottom,
                        avgH: run.height,
                        count: 1,
                    };
                } else {
                    const needsSpace = gapX > cur.avgH * 0.18
                        && !/\s$/.test(cur.text)
                        && !/^\s/.test(run.str);
                    cur.text += (needsSpace ? ' ' : '') + run.str;
                    cur.left = Math.min(cur.left, run.left);
                    cur.right = Math.max(cur.right, run.right);
                    cur.top = Math.min(cur.top, run.top);
                    cur.bottom = Math.max(cur.bottom, run.bottom);
                    cur.avgH = (cur.avgH * cur.count + run.height) / (cur.count + 1);
                    cur.count++;
                }
            }
            if (cur) rowSegs.push(cur);

            let rowCharCount = 0;
            for (let s = 0; s < rowSegs.length; s++) {
                rowCharCount += rowSegs[s].text.trim().length;
            }

            const metaFieldLabelRegex = /^(nama|nip|nim|nidn|nrp|nik|dosen\s+pembimbing|pembimbing\b|penguji\b|koordinator\b|program\s+studi|prodi\b|jurusan\b|judul\b|semester\b|status\b|jabatan\b|instansi\b|perihal\b)/i;

            for (let s = 0; s < rowSegs.length; s++) {
                const seg = rowSegs[s];
                const cleanText = seg.text.replace(/\s+/g, ' ').trim();
                if (cleanText === '') continue;
                const prevInRow = s > 0 ? rowSegs[s - 1].text.replace(/\s+/g, ' ').trim() : '';
                const hasLeftLabelColon = s > 0 && (cleanText.charAt(0) === ':' || /:$/.test(prevInRow));
                const hasLeftMetaFieldLabel = (
                    rowSegs.length === 2
                    && s === 1
                    && rowSegs[0].left < vp.width * 0.24
                    && metaFieldLabelRegex.test(prevInRow)
                );

                segments.push({
                    page: pageNo,
                    text: cleanText,
                    norm: normalizeForMatch(cleanText),
                    digits: cleanText.replace(/\D+/g, ''),
                    left: seg.left,
                    right: seg.right,
                    top: seg.top,
                    bottom: seg.bottom,
                    width: Math.max(1, seg.right - seg.left),
                    height: Math.max(4, seg.bottom - seg.top),
                    centerXFrac: ((seg.left + seg.right) / 2) / Math.max(1, vp.width),
                    topFrac: seg.top / Math.max(1, vp.height),
                    bottomFrac: seg.bottom / Math.max(1, vp.height),
                    widthFrac: Math.max(1, seg.right - seg.left) / Math.max(1, vp.width),
                    colCount: rowSegs.length,
                    rowCharCount: rowCharCount,
                    hasLeftLabelColon: hasLeftLabelColon,
                    hasLeftMetaFieldLabel: hasLeftMetaFieldLabel,
                    vpWidth: vp.width,
                    vpHeight: vp.height,
                });
            }
        }

        // Hitung tetangga vertikal dalam kolom yang sama untuk tiap segmen
        const approvalStageRegex = /\b(mengetahui|menyetujui|mengesahkan|hormat\s+kami|pembimbing|koordinator|kaprodi|ketua|kepala\s+jurusan|kajur|dekan|direktur|pengampu|penguji|penanggung\s+jawab|tertanda)\b/i;
        const nipLineRegex = /\b(nip|nim|nidn|nrp|nik)\b/i;
        const isPlaceholderText = function (segObj) {
            if (!segObj) return false;
            if (/^\(\s*[._\-…\s]{3,}\s*\)$/.test(segObj.text) && segObj.widthFrac <= 0.58) return true;
            if (/^\(\s*\)$/.test(segObj.text) && segObj.widthFrac >= 0.08 && segObj.widthFrac <= 0.58) return true;
            return false;
        };

        for (let i = 0; i < segments.length; i++) {
            const seg = segments[i];
            let nearestAbove = null;
            let nearestBelow = null;
            let hasNipBelow = false;
            let hasStageAbove = false;
            let hasNipOrPlaceholderInBlockBelow = false;

            const segCenterX = (seg.left + seg.right) / 2;
            for (let j = 0; j < segments.length; j++) {
                if (i === j) continue;
                const other = segments[j];
                const rawHorizOverlap = Math.min(seg.right, other.right) - Math.max(seg.left, other.left);
                const minSegW = Math.max(1, Math.min(seg.width, other.width));
                const maxSegW = Math.max(1, Math.max(seg.width, other.width));
                const centerDist = Math.abs(segCenterX - ((other.left + other.right) / 2));
                const sameCol = rawHorizOverlap >= Math.min(12, minSegW * 0.35)
                    || (rawHorizOverlap >= -4 && centerDist <= maxSegW * 0.32);
                if (!sameCol) continue;

                if (other.bottom <= seg.top + 3) {
                    if (!nearestAbove || other.bottom > nearestAbove.bottom) {
                        nearestAbove = other;
                    }
                    const distUp = seg.top - other.bottom;
                    if (distUp >= 16 && distUp <= 155 && approvalStageRegex.test(other.text)) {
                        hasStageAbove = true;
                    }
                } else if (other.top >= seg.bottom - 3) {
                    if (!nearestBelow || other.top < nearestBelow.top) {
                        nearestBelow = other;
                    }
                    const distDown = other.top - seg.bottom;
                    if (distDown >= -2 && distDown <= 30 && (nipLineRegex.test(other.text) || other.digits.length >= 10)) {
                        hasNipBelow = true;
                    }
                    if (
                        distDown >= 18
                        && distDown <= 150
                        && (nipLineRegex.test(other.text) || other.digits.length >= 10 || isPlaceholderText(other))
                    ) {
                        hasNipOrPlaceholderInBlockBelow = true;
                    }
                }
            }

            seg.nearestAbove = nearestAbove;
            seg.nearestBelow = nearestBelow;
            seg.emptyGapAbovePt = nearestAbove ? Math.max(0, seg.top - nearestAbove.bottom) : seg.top;
            seg.emptyGapBelowPt = nearestBelow ? Math.max(0, nearestBelow.top - seg.bottom) : (vp.height - seg.bottom);
            seg.hasNipBelow = hasNipBelow;
            seg.hasStageAbove = hasStageAbove;
            seg.hasNipOrPlaceholderInBlockBelow = hasNipOrPlaceholderInBlockBelow;
        }

        return {
            vpWidth: vp.width,
            vpHeight: vp.height,
            pageCharCount: pageCharCount,
            segments: segments,
        };
    }

    async function scanPdfForSignatureAnchors() {
        if (!pdfDoc) return { candidates: [], totalChars: 0 };

        const identity = extractSignerIdentity(anchorContext.signer_name || '', anchorContext.signer_nip || '');
        const stagePatterns = buildStageSearchPatterns(anchorContext.stage || '', anchorContext.position || '');

        // Urutan pindai: halaman terakhir -> halaman pertama (dibatasi cerdas maks 30 halaman agar tetap instan pada dokumen tebal)
        const pageOrder = [];
        const seenPages = new Set();
        const pushPage = function (p) {
            if (p >= 1 && p <= totalPages && !seenPages.has(p)) {
                seenPages.add(p);
                pageOrder.push(p);
            }
        };

        if (totalPages <= 30) {
            for (let p = totalPages; p >= 1; p--) pushPage(p);
        } else {
            for (let p = totalPages; p >= Math.max(1, totalPages - 14); p--) pushPage(p);
            for (let p = 15; p >= 1; p--) pushPage(p);
        }

        const tier1 = [];
        const tier2 = [];
        const tier3 = [];
        let totalChars = 0;

        for (let idx = 0; idx < pageOrder.length; idx++) {
            const pNo = pageOrder[idx];
            const pageRecencyBonus = Math.max(0, 12 - idx * 2);
            let pageData = null;

            try {
                const page = await pdfDoc.getPage(pNo);
                pageData = await extractSegmentsFromPage(page, pNo);
            } catch (err) {
                continue;
            }

            totalChars += pageData.pageCharCount;
            const segs = pageData.segments;

            for (let s = 0; s < segs.length; s++) {
                const seg = segs[s];

                // --- PRIORITAS 1: Nama Inti / NIP Penandatangan Aktif ---
                let nameScore = 0;
                let matchedKind = '';
                let matchedLabel = '';
                let targetSeg = seg;

                if (identity.cleanNip !== '' && seg.digits.indexOf(identity.cleanNip) !== -1 && seg.text.length <= 48) {
                    nameScore = 108;
                    matchedKind = 'nip';
                    matchedLabel = seg.text;
                    // Jika baris ini adalah baris NIP tepat di bawah baris Nama, naikkan acuan ke baris Nama agar TTD tidak menimpa Nama
                    if (
                        seg.nearestAbove
                        && (seg.top - seg.nearestAbove.bottom) <= 28
                        && seg.nearestAbove.text.length <= 64
                        && !/^\s*:/.test(seg.nearestAbove.text)
                    ) {
                        targetSeg = seg.nearestAbove;
                        matchedKind = 'name';
                        matchedLabel = targetSeg.text;
                    }
                } else if (seg.text.length <= 68 && seg.widthFrac <= 0.68 && (seg.colCount > 1 || seg.rowCharCount <= 90)) {
                    if (identity.corePhrase.length >= 3 && containsPhraseBounded(seg.norm, identity.corePhrase)) {
                        nameScore = 100;
                        matchedKind = 'name';
                        matchedLabel = seg.text;
                    } else if (identity.significantTokens.length >= 2) {
                        const allTokensMatch = identity.significantTokens.every(function (tk) {
                            return containsPhraseBounded(seg.norm, tk);
                        });
                        if (allTokensMatch) {
                            nameScore = 92;
                            matchedKind = 'name';
                            matchedLabel = seg.text;
                        } else {
                            // Cocokkan singkatan nama depan + nama belakang utuh (mis. "B. Sutrisno")
                            const firstInit = identity.coreWords[0] ? identity.coreWords[0].charAt(0) : '';
                            const lastWord = identity.coreWords[identity.coreWords.length - 1] || '';
                            if (firstInit && lastWord.length >= 3 && containsPhraseBounded(seg.norm, firstInit + ' ' + lastWord)) {
                                nameScore = 86;
                                matchedKind = 'name';
                                matchedLabel = seg.text;
                            }
                        }
                    } else if (identity.coreWords.length >= 2 && identity.coreWords[0].length === 1) {
                        // Akun memakai inisial depan (mis. "Dr. M. Yusuf") sedangkan PDF menulis nama depan penuh ("Dr. Muhammad Yusuf")
                        const initChar = identity.coreWords[0];
                        const lastWord = identity.coreWords[identity.coreWords.length - 1] || '';
                        if (lastWord.length >= 3) {
                            const expRe = new RegExp('(?:^|\\s)' + escapeRegExp(initChar) + '[a-z]{2,}\\s+' + escapeRegExp(lastWord) + '(?:$|\\s)');
                            if (expRe.test(seg.norm)) {
                                nameScore = 88;
                                matchedKind = 'name';
                                matchedLabel = seg.text;
                            }
                        }
                    }
                }

                if (nameScore > 0) {
                    // Jika gelar depan terbungkus 1 baris rapat tepat di atas nama, naikkan batas atas ke baris gelar tersebut
                    let topAnchorSeg = targetSeg;
                    if (
                        topAnchorSeg.nearestAbove
                        && (topAnchorSeg.top - topAnchorSeg.nearestAbove.bottom) <= 10
                        && topAnchorSeg.nearestAbove.text.length <= 36
                        && /^(prof|dr|ir|drs|dra|eng|h|hj)\b/i.test(topAnchorSeg.nearestAbove.text)
                    ) {
                        topAnchorSeg = topAnchorSeg.nearestAbove;
                    }

                    const bottomBlockSeg = (
                        targetSeg.hasNipBelow
                        && targetSeg.nearestBelow
                        && (targetSeg.nearestBelow.top - targetSeg.bottom) <= 28
                    ) ? targetSeg.nearestBelow : targetSeg;

                    // Abaikan baris nilai tabel identitas (dengan maupun tanpa titik dua) serta baris yang terjepit rapat tanpa ruang tanda tangan
                    const isTableMetaValue = (
                        targetSeg.hasLeftLabelColon
                        || /^\s*:/.test(targetSeg.text)
                        || (targetSeg.hasLeftMetaFieldLabel && topAnchorSeg.emptyGapAbovePt < 22)
                    );
                    const hasSignatureSpace = (
                        topAnchorSeg.emptyGapAbovePt >= 16
                        || targetSeg.emptyGapBelowPt >= 28
                        || (!isTableMetaValue && bottomBlockSeg.emptyGapBelowPt >= 36 && !targetSeg.nearestBelow)
                    );

                    if (hasSignatureSpace && (!isTableMetaValue || (targetSeg.emptyGapBelowPt >= 45 && !targetSeg.nearestBelow))) {
                        let score = nameScore + pageRecencyBonus;
                        if (targetSeg.hasNipBelow || seg.digits.length >= 10) score += 45;
                        if (topAnchorSeg.hasStageAbove || targetSeg.hasStageAbove) score += 35;
                        if (topAnchorSeg.emptyGapAbovePt >= 30) score += 32;
                        else if (topAnchorSeg.emptyGapAbovePt < 18 && targetSeg.emptyGapBelowPt < 36) score -= 70;
                        if (topAnchorSeg.topFrac >= 0.35) score += 15;
                        if (isTableMetaValue) score -= 35;

                        if (score >= 65) {
                            const useBelowMode = (topAnchorSeg.emptyGapAbovePt < 22 && targetSeg.emptyGapBelowPt >= 28);
                            const upperNeighbor = topAnchorSeg.nearestAbove;
                            const lowerNeighbor = targetSeg.nearestBelow;
                            tier1.push({
                                page: pNo,
                                priority: 1,
                                score: score,
                                kind: matchedKind,
                                label: matchedLabel.replace(/^disahkan\s+oleh\s*:\s*/i, '').trim() || identity.displayLabel,
                                centerXFrac: targetSeg.centerXFrac,
                                mode: useBelowMode ? 'below' : 'above',
                                refTopFrac: topAnchorSeg.topFrac,
                                refBottomFrac: targetSeg.bottomFrac,
                                upperLimitFrac: (!useBelowMode && upperNeighbor && (topAnchorSeg.top - upperNeighbor.bottom) <= 160)
                                    ? upperNeighbor.bottomFrac
                                    : null,
                                lowerLimitFrac: (useBelowMode && lowerNeighbor && (lowerNeighbor.top - targetSeg.bottom) <= 160)
                                    ? lowerNeighbor.topFrac
                                    : null,
                                vpWidth: pageData.vpWidth,
                                vpHeight: pageData.vpHeight,
                            });
                            continue;
                        }
                    }
                }

                // --- PRIORITAS 2: Deteksi Jabatan Tahap Aktif (stage / position) ---
                if (
                    stagePatterns.length > 0
                    && seg.text.length <= 64
                    && seg.widthFrac <= 0.65
                    && (seg.colCount > 1 || seg.rowCharCount <= 85)
                    && !seg.hasLeftLabelColon
                    && !/^\s*:/.test(seg.text)
                    && !/^\s*(nip|nim|nidn|nrp|nik|nama)\b/i.test(seg.text)
                    && !(seg.topFrac < 0.18 && /^(jurusan|politeknik|kementerian)\b/i.test(seg.text))
                ) {
                    let matchedStagePhrase = '';
                    for (let sp = 0; sp < stagePatterns.length; sp++) {
                        if (containsPhraseBounded(seg.norm, stagePatterns[sp])) {
                            matchedStagePhrase = stagePatterns[sp];
                            break;
                        }
                    }
                    if (matchedStagePhrase !== '') {
                        // Lewati sub-baris lanjutan jabatan yang rapat (mis. "Koordinator Program Studi" + baris bawah "D4 Teknik Informatika")
                        let bottomStageSeg = seg;
                        for (let stepDown = 0; stepDown < 2; stepDown++) {
                            const nb = bottomStageSeg.nearestBelow;
                            if (
                                nb
                                && (nb.top - bottomStageSeg.bottom) <= 10
                                && nb.text.length <= 48
                                && nb.digits.length < 8
                                && !/\b(nip|nim|nidn|nrp|nik)\b/i.test(nb.text)
                                && !/^\(\s*[._\-…\s]*\)$/.test(nb.text)
                                && !/(\[\s*(ttd|tanda\s*tangan)\s*\])/i.test(nb.text)
                            ) {
                                bottomStageSeg = nb;
                            } else {
                                break;
                            }
                        }

                        if (bottomStageSeg.emptyGapBelowPt >= 18) {
                            let score = 80 + pageRecencyBonus + Math.min(10, Math.floor(matchedStagePhrase.length / 2));
                            if (bottomStageSeg.emptyGapBelowPt >= 26) score += 35;
                            if (bottomStageSeg.hasNipOrPlaceholderInBlockBelow || seg.hasNipOrPlaceholderInBlockBelow) score += 30;
                            if (seg.nearestAbove && (seg.top - seg.nearestAbove.bottom) <= 28 && /\b(mengetahui|menyetujui|mengesahkan|hormat)\b/i.test(seg.nearestAbove.text)) {
                                score += 25;
                            }
                            if (seg.topFrac >= 0.30) score += 12;

                            if (score >= 60) {
                                const afterStage = bottomStageSeg.nearestBelow;
                                const lowerBound = (afterStage && (afterStage.top - bottomStageSeg.bottom) >= 24 && (afterStage.top - bottomStageSeg.bottom) <= 160)
                                    ? afterStage.topFrac
                                    : null;
                                tier2.push({
                                    page: pNo,
                                    priority: 2,
                                    score: score,
                                    kind: 'stage',
                                    label: seg.text,
                                    centerXFrac: seg.centerXFrac,
                                    mode: 'below',
                                    refTopFrac: seg.topFrac,
                                    refBottomFrac: bottomStageSeg.bottomFrac,
                                    upperLimitFrac: null,
                                    lowerLimitFrac: lowerBound,
                                    vpWidth: pageData.vpWidth,
                                    vpHeight: pageData.vpHeight,
                                });
                                continue;
                            }
                        }
                    }
                }

                // --- PRIORITAS 3: Garis / Placeholder Tanda Tangan ([TTD], (........), (        ), ________) ---
                const isExplicitTag = /(\[\s*(ttd|tanda\s*tangan|sign(?:ature)?)\s*\]|\{\s*ttd\s*\}|<\s*ttd\s*>)/i.test(seg.text);
                const isParenPlaceholder = !isExplicitTag
                    && seg.widthFrac <= 0.58
                    && seg.topFrac >= 0.22
                    && (
                        /^\(\s*[._\-…]{3,}[\s._\-…]*\)$/.test(seg.text)
                        || (/^\(\s*\)$/.test(seg.text) && seg.widthFrac >= 0.08)
                    );
                const compactNoSpace = seg.text.replace(/\s+/g, '');
                const isLinePlaceholder = !isExplicitTag
                    && !isParenPlaceholder
                    && seg.widthFrac >= 0.08
                    && seg.widthFrac <= 0.55
                    && seg.topFrac >= 0.24
                    && seg.emptyGapAbovePt >= 20
                    && (/^[.…]{6,}$/.test(compactNoSpace) || /^_{5,}$/.test(compactNoSpace));

                if (isExplicitTag || isParenPlaceholder || isLinePlaceholder) {
                    let score = (isExplicitTag ? 76 : (isParenPlaceholder ? 68 : 62)) + pageRecencyBonus;
                    if (seg.emptyGapAbovePt >= 24) score += 18;
                    if (seg.hasNipBelow) score += 20;
                    if (seg.hasStageAbove) score += 20;

                    tier3.push({
                        page: pNo,
                        priority: 3,
                        score: score,
                        kind: 'placeholder',
                        label: isExplicitTag ? '[TTD]' : 'Garis TTD',
                        centerXFrac: seg.centerXFrac,
                        mode: isExplicitTag ? 'center' : 'above',
                        refTopFrac: seg.topFrac,
                        refBottomFrac: seg.bottomFrac,
                        upperLimitFrac: (!isExplicitTag && seg.nearestAbove && (seg.top - seg.nearestAbove.bottom) <= 160)
                            ? seg.nearestAbove.bottomFrac
                            : null,
                        lowerLimitFrac: null,
                        vpWidth: pageData.vpWidth,
                        vpHeight: pageData.vpHeight,
                    });
                }
            }
        }

        const finalizeTierCandidates = function (pool) {
            if (!pool || pool.length === 0) return [];
            for (let i = 0; i < pool.length; i++) {
                const c = pool[i];
                const box = computeCandidateBox(c);
                const candRatio = (c.vpWidth > 0 && c.vpHeight > 0) ? (c.vpWidth / c.vpHeight) : (595 / 842);
                c.x = box.x;
                c.y = box.y;
                c.w = box.w;
                c.overlapsExisting = overlapsExistingStamp(c.page, box.x, box.y, box.w, box.hFrac, candRatio);
                if (c.overlapsExisting) {
                    c.score -= 120;
                }
            }

            pool.sort(function (a, b) {
                if (a.overlapsExisting !== b.overlapsExisting) {
                    return a.overlapsExisting ? 1 : -1;
                }
                if (b.score !== a.score) return b.score - a.score;
                return b.page - a.page;
            });

            const deduped = [];
            for (let i = 0; i < pool.length; i++) {
                const cand = pool[i];
                if (cand.overlapsExisting) continue;
                const isDup = deduped.some(function (existing) {
                    return existing.page === cand.page
                        && Math.abs(existing.x - cand.x) < 0.12
                        && Math.abs(existing.y - cand.y) < 0.10;
                });
                if (!isDup) {
                    deduped.push(cand);
                }
            }
            return deduped;
        };

        // Pilih tier tertinggi yang memiliki slot bebas tanpa menumpuk existingStamps (Prioritas 1 -> 2 -> 3)
        let resolvedCandidates = finalizeTierCandidates(tier1);
        if (resolvedCandidates.length === 0) {
            resolvedCandidates = finalizeTierCandidates(tier2);
        }
        if (resolvedCandidates.length === 0) {
            resolvedCandidates = finalizeTierCandidates(tier3);
        }

        return {
            candidates: resolvedCandidates,
            totalChars: totalChars,
        };
    }

    function applyCandidateByIndex(idx, animateSnap) {
        if (idx < 0 || idx >= anchorCandidates.length) return;
        const cand = anchorCandidates[idx];
        const box = computeCandidateBox(cand);

        activeCandidateIndex = idx;
        sigPlacement.page = box.page;
        sigPlacement.x = box.x;
        sigPlacement.y = box.y;
        sigPlacement.w = box.w;

        let desc = '';
        const shortLabel = cand.label.length > 34 ? (cand.label.slice(0, 32) + '…') : cand.label;
        if (cand.kind === 'name') {
            desc = (cand.mode === 'below' ? 'Otomatis di area nama "' : 'Otomatis di atas nama "') + shortLabel + '" (Hal. ' + box.page + ')';
        } else if (cand.kind === 'nip') {
            desc = 'Otomatis terdeteksi dari "' + shortLabel + '" (Hal. ' + box.page + ')';
        } else if (cand.kind === 'stage') {
            desc = 'Otomatis di bawah jabatan "' + shortLabel + '" (Hal. ' + box.page + ')';
        } else {
            desc = 'Otomatis pada kolom ' + shortLabel + ' (Hal. ' + box.page + ')';
        }
        if (anchorCandidates.length > 1) {
            desc += ' · Lokasi ' + (idx + 1) + '/' + anchorCandidates.length;
        }

        updateAutoDetectStatusUI('matched', desc);

        if (currentPage !== box.page) {
            currentPage = box.page;
            updatePdfControls(true);
        } else {
            syncPlacementInputsAndOverlay();
        }

        if (animateSnap) {
            flashAutoSnapHighlight();
        }
    }

    function applyFallbackPlacement() {
        activeCandidateIndex = -1;
        const fb = computeSafeFallbackPlacement(totalPages);
        sigPlacement.page = fb.page;
        sigPlacement.x = fb.x;
        sigPlacement.y = fb.y;
        sigPlacement.w = fb.w;

        const msg = fallbackReason === 'scanned_pdf'
            ? ('PDF hasil scan (tanpa layer teks) — diletakkan di Hal. ' + fb.page + ', silakan geser manual')
            : ('Nama/jabatan tidak terdeteksi — diletakkan di kanan bawah Hal. ' + fb.page + ', silakan sesuaikan');
        updateAutoDetectStatusUI('fallback', msg);

        if (currentPage !== fb.page) {
            currentPage = fb.page;
            updatePdfControls(true);
        } else {
            syncPlacementInputsAndOverlay();
        }
    }

    function clampPlacement() {
        sigPlacement.page = Math.max(1, Math.min(totalPages, sigPlacement.page));
        sigPlacement.w = Math.max(0.08, Math.min(0.65, sigPlacement.w));
        const hFrac = getSignatureHeightFraction();
        sigPlacement.x = Math.max(0, Math.min(Math.max(0, 1 - sigPlacement.w), sigPlacement.x));
        sigPlacement.y = Math.max(0, Math.min(Math.max(0, 1 - hFrac), sigPlacement.y));
    }

    function syncPlacementInputsAndOverlay() {
        clampPlacement();
        if (sigPageInput) sigPageInput.value = String(sigPlacement.page);
        if (sigXInput) sigXInput.value = sigPlacement.x.toFixed(6);
        if (sigYInput) sigYInput.value = sigPlacement.y.toFixed(6);
        if (sigWInput) sigWInput.value = sigPlacement.w.toFixed(6);

        if (sigPlacementPageBadge) {
            sigPlacementPageBadge.textContent = 'Posisi: Halaman ' + sigPlacement.page;
        }
        if (btnPlaceSigHere && btnPlaceSigHereNum) {
            btnPlaceSigHereNum.textContent = String(currentPage);
            btnPlaceSigHere.classList.toggle('d-none', sigPlacement.page === currentPage);
        }

        if (draggableSigBox) {
            const onCurrentPage = (sigPlacement.page === currentPage);
            draggableSigBox.classList.toggle('d-none', !onCurrentPage);
            if (onCurrentPage) {
                draggableSigBox.style.left = (sigPlacement.x * 100).toFixed(4) + '%';
                draggableSigBox.style.top = (sigPlacement.y * 100).toFixed(4) + '%';
                draggableSigBox.style.width = (sigPlacement.w * 100).toFixed(4) + '%';
            }
        }

        renderExistingStampsForCurrentPage();
    }

    function renderExistingStampsForCurrentPage() {
        if (!existingStampsLayer) return;
        existingStampsLayer.innerHTML = '';
        existingStamps.forEach(function (st) {
            if (!st || Number(st.page) !== currentPage || !st.data_uri) return;
            const wrap = document.createElement('div');
            wrap.className = 'signing-sig-readonly-box';
            wrap.style.left = (Number(st.x || 0) * 100).toFixed(4) + '%';
            wrap.style.top = (Number(st.y || 0) * 100).toFixed(4) + '%';
            wrap.style.width = (Number(st.w || 0.24) * 100).toFixed(4) + '%';

            const img = document.createElement('img');
            img.src = String(st.data_uri);
            img.alt = 'TTD Penandatangan Sebelumnya';
            img.className = 'signing-sig-box-img';
            img.draggable = false;
            wrap.appendChild(img);
            existingStampsLayer.appendChild(wrap);
        });
    }

    async function renderPdfPage(pageNumber) {
        if (!pdfDoc || !signingPdfCanvas) return;
        const ctx = typeof signingPdfCanvas.getContext === 'function' ? signingPdfCanvas.getContext('2d') : null;
        if (!ctx) return;

        if (renderTask && typeof renderTask.cancel === 'function') {
            try { renderTask.cancel(); } catch (e) {}
        }

        try {
            const page = await pdfDoc.getPage(pageNumber);
            const zoomPct = zoomLevels[zoomIndex] || 100;
            const desiredWidthPx = Math.round(531 * (zoomPct / 100));
            const viewportCapPx = (zoomPct <= 100 && pdfCanvasViewport && pdfCanvasViewport.clientWidth > 80)
                ? Math.max(80, pdfCanvasViewport.clientWidth - 8)
                : desiredWidthPx;
            const frameWidthPx = Math.min(desiredWidthPx, viewportCapPx);
            const baseVp = page.getViewport({ scale: 1 });
            const cssScale = frameWidthPx / Math.max(1, baseVp.width);
            const rawDpr = (typeof window !== 'undefined' && window.devicePixelRatio) ? window.devicePixelRatio : 1;
            const dpr = Math.min(2.5, Math.max(1, rawDpr));

            const cssVp = page.getViewport({ scale: cssScale });
            const renderVp = page.getViewport({ scale: cssScale * dpr });

            signingPdfCanvas.width = Math.ceil(renderVp.width);
            signingPdfCanvas.height = Math.ceil(renderVp.height);
            signingPdfCanvas.style.width = Math.round(cssVp.width) + 'px';
            signingPdfCanvas.style.height = Math.round(cssVp.height) + 'px';

            if (pdfPageStage) {
                pdfPageStage.style.minHeight = '0px';
                pdfPageStage.style.width = Math.round(cssVp.width) + 'px';
                pdfPageStage.style.height = Math.round(cssVp.height) + 'px';
            }

            ctx.fillStyle = '#FFFFFF';
            ctx.fillRect(0, 0, signingPdfCanvas.width, signingPdfCanvas.height);

            renderTask = page.render({ canvasContext: ctx, viewport: renderVp });
            await renderTask.promise;
            renderTask = null;

            if (pdfRenderStatus) {
                pdfRenderStatus.classList.add('d-none');
            }
            syncPlacementInputsAndOverlay();
        } catch (err) {
            if (err && err.name === 'RenderingCancelledException') return;
            if (pdfRenderStatus) {
                pdfRenderStatus.classList.remove('d-none');
                pdfRenderStatus.innerHTML = '<i class="fa-solid fa-circle-exclamation" aria-hidden="true"></i><span>Gagal merender halaman PDF.</span>';
            }
        }
    }

    function updatePdfControls(rerenderPdf = true) {
        if (pdfCurrentPageNum) {
            pdfCurrentPageNum.textContent = String(currentPage);
        }
        if (pdfTotalPageNum) {
            pdfTotalPageNum.textContent = String(totalPages);
        }
        if (btnPdfPrevPage) {
            btnPdfPrevPage.disabled = (currentPage <= 1);
        }
        if (btnPdfNextPage) {
            btnPdfNextPage.disabled = (currentPage >= totalPages);
        }
        const zoomPct = zoomLevels[zoomIndex] || 100;
        if (pdfViewerZoomLabel) {
            pdfViewerZoomLabel.textContent = 'ZOOM ' + zoomPct + '%';
        }
        if (pdfSheetFrame) {
            pdfSheetFrame.style.width = Math.round(531 * (zoomPct / 100)) + 'px';
            pdfSheetFrame.style.maxWidth = zoomPct > 100 ? 'none' : '100%';
        }
        syncPlacementInputsAndOverlay();
        if (rerenderPdf && pdfDoc) {
            renderPdfPage(currentPage);
        }
    }

    // Muat berkas PDF asli menggunakan pdf.js lokal & jalankan Smart Auto-Anchor
    (async function initPdfViewer() {
        const pdfUrl = pdfSheetFrame ? (pdfSheetFrame.getAttribute('data-pdf-url') || '') : '';
        if (typeof pdfjsLib === 'undefined' || !pdfUrl) {
            if (pdfRenderStatus) {
                pdfRenderStatus.classList.add('d-none');
            }
            if (canPlaceSignature) {
                updateAutoDetectStatusUI('manual', 'Geser kotak TTD secara bebas ke posisi tanda tangan');
            }
            syncPlacementInputsAndOverlay();
            return;
        }

        try {
            pdfjsLib.GlobalWorkerOptions.workerSrc = '/assets/vendor/pdfjs/pdf.worker.min.js';
            const loadingTask = pdfjsLib.getDocument({
                url: pdfUrl,
                withCredentials: true,
                isEvalSupported: false,
            });
            pdfDoc = await loadingTask.promise;
            totalPages = Math.max(1, pdfDoc.numPages || 1);

            if (!canPlaceSignature) {
                currentPage = totalPages;
                sigPlacement.page = totalPages;
                updatePdfControls(true);
                return;
            }

            isScanningAnchors = true;
            updateAutoDetectStatusUI('scanning', 'Mendeteksi posisi tanda tangan otomatis…');

            const scanResult = await scanPdfForSignatureAnchors();
            isScanningAnchors = false;
            anchorCandidates = scanResult.candidates;
            fallbackReason = scanResult.totalChars < 10 ? 'scanned_pdf' : 'no_match';

            if (!hasManualInteraction) {
                if (anchorCandidates.length > 0) {
                    currentPage = anchorCandidates[0].page;
                    applyCandidateByIndex(0, true);
                } else {
                    currentPage = totalPages;
                    applyFallbackPlacement();
                }
            } else {
                syncAutoDetectButtonLabel();
            }

            updatePdfControls(true);
        } catch (err) {
            isScanningAnchors = false;
            if (canPlaceSignature) {
                updateAutoDetectStatusUI('fallback', 'Pratinjau PDF gagal dimuat — posisi default aktif');
            }
            if (pdfRenderStatus) {
                pdfRenderStatus.classList.remove('d-none');
                pdfRenderStatus.innerHTML = '<i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i><span>Pratinjau PDF asli tidak dapat dimuat.</span>';
            }
        }
    })();

    // Interaksi Drag & Resize Bebas Kotak TTD
    if (draggableSigImg) {
        draggableSigImg.addEventListener('load', function () {
            if (!hasManualInteraction && activeCandidateIndex >= 0 && activeCandidateIndex < anchorCandidates.length) {
                const refined = computeCandidateBox(anchorCandidates[activeCandidateIndex]);
                sigPlacement.x = refined.x;
                sigPlacement.y = refined.y;
                sigPlacement.w = refined.w;
            }
            syncPlacementInputsAndOverlay();
        });
    }

    if (draggableSigBox && pdfPageStage) {
        let activeAction = null; // 'drag' | 'resize'
        let startPointerX = 0;
        let startPointerY = 0;
        let startSigX = 0;
        let startSigY = 0;
        let startSigW = 0;

        draggableSigBox.addEventListener('pointerdown', function (e) {
            if (e.button !== 0 && e.pointerType === 'mouse') return;
            e.preventDefault();
            e.stopPropagation();

            const isResize = sigResizeHandle && (e.target === sigResizeHandle || sigResizeHandle.contains(e.target));
            activeAction = isResize ? 'resize' : 'drag';
            startPointerX = e.clientX;
            startPointerY = e.clientY;
            startSigX = sigPlacement.x;
            startSigY = sigPlacement.y;
            startSigW = sigPlacement.w;
            sigPlacement.page = currentPage;
            hasManualInteraction = true;

            draggableSigBox.classList.remove('is-auto-snapped');
            draggableSigBox.classList.add('is-dragging');
            if (typeof draggableSigBox.setPointerCapture === 'function') {
                try { draggableSigBox.setPointerCapture(e.pointerId); } catch (err) {}
            }
        });

        draggableSigBox.addEventListener('pointermove', function (e) {
            if (!activeAction) return;
            const stageW = Math.max(1, pdfPageStage.clientWidth);
            const stageH = Math.max(1, pdfPageStage.clientHeight);
            const dxFrac = (e.clientX - startPointerX) / stageW;
            const dyFrac = (e.clientY - startPointerY) / stageH;

            if (activeAction === 'drag') {
                sigPlacement.x = startSigX + dxFrac;
                sigPlacement.y = startSigY + dyFrac;
            } else if (activeAction === 'resize') {
                sigPlacement.w = startSigW + dxFrac;
            }
            markManualAdjustment();
            syncPlacementInputsAndOverlay();
        });

        const endPointerAction = function (e) {
            if (!activeAction) return;
            activeAction = null;
            draggableSigBox.classList.remove('is-dragging');
            if (typeof draggableSigBox.releasePointerCapture === 'function') {
                try { draggableSigBox.releasePointerCapture(e.pointerId); } catch (err) {}
            }
        };

        draggableSigBox.addEventListener('pointerup', endPointerAction);
        draggableSigBox.addEventListener('pointercancel', endPointerAction);

        // Aksesibilitas keyboard pada kotak TTD
        draggableSigBox.addEventListener('keydown', function (e) {
            const step = e.shiftKey ? 0.05 : 0.015;
            if (e.key === 'ArrowLeft') {
                e.preventDefault();
                sigPlacement.x -= step;
                markManualAdjustment();
                syncPlacementInputsAndOverlay();
            } else if (e.key === 'ArrowRight') {
                e.preventDefault();
                sigPlacement.x += step;
                markManualAdjustment();
                syncPlacementInputsAndOverlay();
            } else if (e.key === 'ArrowUp') {
                e.preventDefault();
                sigPlacement.y -= step;
                markManualAdjustment();
                syncPlacementInputsAndOverlay();
            } else if (e.key === 'ArrowDown') {
                e.preventDefault();
                sigPlacement.y += step;
                markManualAdjustment();
                syncPlacementInputsAndOverlay();
            } else if (e.key === ']' || e.key === '+') {
                e.preventDefault();
                sigPlacement.w += 0.03;
                markManualAdjustment();
                syncPlacementInputsAndOverlay();
            } else if (e.key === '[' || e.key === '-') {
                e.preventDefault();
                sigPlacement.w -= 0.03;
                markManualAdjustment();
                syncPlacementInputsAndOverlay();
            }
        });
    }

    if (btnAutoDetectSig) {
        btnAutoDetectSig.addEventListener('click', function () {
            if (isScanningAnchors) return;
            hasManualInteraction = false;
            if (anchorCandidates.length > 0) {
                const nextIdx = (activeCandidateIndex >= 0)
                    ? ((activeCandidateIndex + 1) % anchorCandidates.length)
                    : 0;
                applyCandidateByIndex(nextIdx, true);
            } else {
                applyFallbackPlacement();
                flashAutoSnapHighlight();
            }
        });
    }

    if (btnPlaceSigHere) {
        btnPlaceSigHere.addEventListener('click', function () {
            sigPlacement.page = currentPage;
            markManualAdjustment('TTD dipindahkan ke Halaman ' + currentPage);
            syncPlacementInputsAndOverlay();
        });
    }

    if (btnResetSigPos) {
        btnResetSigPos.addEventListener('click', function () {
            const resetSlot = computeSafeFallbackPlacement(currentPage);
            sigPlacement.page = currentPage;
            sigPlacement.x = resetSlot.x;
            sigPlacement.y = resetSlot.y;
            sigPlacement.w = resetSlot.w;
            markManualAdjustment('Posisi direset ke kanan bawah Halaman ' + currentPage);
            syncPlacementInputsAndOverlay();
        });
    }

    if (btnPdfPrevPage) {
        btnPdfPrevPage.addEventListener('click', function () {
            if (currentPage > 1) {
                currentPage--;
                updatePdfControls(true);
            }
        });
    }

    if (btnPdfNextPage) {
        btnPdfNextPage.addEventListener('click', function () {
            if (currentPage < totalPages) {
                currentPage++;
                updatePdfControls(true);
            }
        });
    }

    if (btnPdfZoomOut) {
        btnPdfZoomOut.addEventListener('click', function () {
            if (zoomIndex > 0) {
                zoomIndex--;
                updatePdfControls(true);
            }
        });
    }

    if (btnPdfZoomIn) {
        btnPdfZoomIn.addEventListener('click', function () {
            if (zoomIndex < zoomLevels.length - 1) {
                zoomIndex++;
                updatePdfControls(true);
            }
        });
    }

    if (pdfCanvasViewport) {
        pdfCanvasViewport.addEventListener('keydown', function (e) {
            if (e.target === draggableSigBox) return;
            if (e.key === 'ArrowRight' || e.key === 'PageDown') {
                if (currentPage < totalPages) {
                    e.preventDefault();
                    currentPage++;
                    updatePdfControls(true);
                }
            } else if (e.key === 'ArrowLeft' || e.key === 'PageUp') {
                if (currentPage > 1) {
                    e.preventDefault();
                    currentPage--;
                    updatePdfControls(true);
                }
            } else if (e.key === '+' || e.key === '=') {
                if (zoomIndex < zoomLevels.length - 1) {
                    e.preventDefault();
                    zoomIndex++;
                    updatePdfControls(true);
                }
            } else if (e.key === '-') {
                if (zoomIndex > 0) {
                    e.preventDefault();
                    zoomIndex--;
                    updatePdfControls(true);
                }
            }
        });
    }
});
</script>
