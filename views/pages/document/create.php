<?php
// Halaman ajukan dokumen / meminta tanda tangan digital (Figma Section 34:1165 — Frames 1..3)
$prefilledTitle = is_string($_GET['title'] ?? null) ? trim($_GET['title']) : '';
$initialTitle = isset($oldTitle) && is_string($oldTitle) && $oldTitle !== '' ? $oldTitle : $prefilledTitle;
$signersList = isset($signers) && is_array($signers) ? $signers : [];
$maxSignersCount = isset($maxSigners) ? max(1, min(4, (int) $maxSigners)) : max(1, min(4, count($signersList)));
$initialSigners = (isset($oldSigners) && is_array($oldSigners) && !empty($oldSigners))
    ? array_slice(array_values($oldSigners), 0, $maxSignersCount)
    : [''];
$uploadLimitBytes = isset($maxUploadBytes) && (int) $maxUploadBytes > 0 ? (int) $maxUploadBytes : (int) (2 * 1024 * 1024);
$uploadLimitLabel = isset($maxUploadLabel) && is_string($maxUploadLabel) && $maxUploadLabel !== '' ? $maxUploadLabel : '2 MB';

$stepLabels = [
    'Urutan Pertama',
    'Urutan Kedua',
    'Urutan Ketiga',
    'Urutan Keempat',
];
?>
<div class="submission-page">
    <!-- Header Halaman (Figma 34:1170 + DESIGN.md §8) -->
    <div class="submission-page-header mb-4">
        <span class="page-eyebrow submission-eyebrow">PENGAJUAN DOKUMEN PDF DAN TENTUKAN URUTAN PENANDA TANGAN</span>
        <h1 class="page-title submission-main-title mb-1">MEMINTA DOKUMEN</h1>
        <p class="page-subtitle mb-0"><?= e($userName ?? 'Pengguna') ?> | Jurusan Teknik Informatika &amp; Komputer PNJ</p>
    </div>

    <form action="/ajukan" method="POST" enctype="multipart/form-data" id="submissionForm" novalidate>
        <?= \App\Helpers\Csrf::field() ?>

        <div class="submission-grid">
            <!-- Kolom Kiri: 1. Berkas & Informasi Dokumen -->
            <section class="submission-card-box submission-document-card" aria-labelledby="headingBerkasDokumen">
                <h2 class="submission-section-heading" id="headingBerkasDokumen">1. Berkas &amp; Informasi Dokumen</h2>

                <!-- Input Judul Dokumen -->
                <div class="submission-field-group mb-3">
                    <label for="docTitle" class="submission-field-label">Judul Dokumen</label>
                    <input
                        type="text"
                        name="title"
                        id="docTitle"
                        class="form-control submission-text-input"
                        placeholder="Contoh: Surat Pengantar Magang Industri TIK"
                        maxlength="200"
                        value="<?= e($initialTitle) ?>"
                        aria-describedby="docTitleError"
                        required
                    >
                    <div id="docTitleError" class="submission-field-error d-none" role="alert"></div>
                </div>

                <!-- Upload & Pratinjau Dokumen -->
                <div class="submission-upload-group">
                    <label for="documentFileInput" class="submission-field-label">Upload Dokumen</label>

                    <!-- Input File PDF Tersembunyi Secara Visual (Trigger Keyboard via Dropzone / Tombol) -->
                    <input
                        type="file"
                        name="document_file"
                        id="documentFileInput"
                        accept=".pdf,application/pdf"
                        class="visually-hidden"
                        tabindex="-1"
                        aria-describedby="fileUploadError"
                    >

                    <!-- State 1: Dropzone Kosong Awal (Figma 34:1182 - 34:1186) -->
                    <div
                        class="submission-empty-dropzone"
                        id="emptyDropzoneContainer"
                        role="button"
                        tabindex="0"
                        aria-label="Unggah dokumen PDF. Klik atau seret berkas PDF maksimal <?= e($uploadLimitLabel) ?> ke area ini."
                    >
                        <img
                            src="/assets/images/icon_upload_dokumen.svg"
                            alt=""
                            width="58.5085"
                            height="65.197"
                            class="submission-upload-svg"
                            aria-hidden="true"
                        >
                        <span class="submission-upload-title">Unggah Dokumen</span>
                        <span class="submission-upload-hint">Klik atau seret berkas PDF ke sini · Maksimal <?= e($uploadLimitLabel) ?></span>
                    </div>

                    <!-- State 2: Box Review Dokumen PDF (Tampil Setelah Berkas Dipilih) -->
                    <div class="submission-review-box d-none" id="reviewContainer">
                        <div class="submission-review-toolbar">
                            <div class="submission-review-file-wrap">
                                <span class="badge bg-light text-dark border font-mono small py-2 px-3 submission-review-file-badge" id="reviewFileBadge">
                                    <i class="fa-solid fa-file-pdf text-danger flex-shrink-0" aria-hidden="true"></i>
                                    <span id="reviewFileName" class="fw-semibold submission-review-file-name">dokumen.pdf</span>
                                    <span id="reviewFileSize" class="text-muted flex-shrink-0">(0 MB)</span>
                                </span>
                            </div>
                            <div class="d-flex align-items-center flex-wrap gap-2">
                                <button type="button" class="btn btn-sm btn-outline-secondary" id="btnOpenNewTab" title="Buka pratinjau penuh di tab baru">
                                    <i class="fa-solid fa-arrow-up-right-from-square me-1" aria-hidden="true"></i> Tab Baru
                                </button>
                                <button type="button" class="btn btn-sm btn-outline-primary" id="btnChangeFile" title="Ganti berkas PDF">
                                    <i class="fa-solid fa-arrows-rotate me-1" aria-hidden="true"></i> Ganti Berkas
                                </button>
                                <button type="button" class="btn btn-sm btn-outline-danger" id="btnRemoveFile" title="Hapus dan unggah ulang">
                                    <i class="fa-solid fa-trash-can me-1" aria-hidden="true"></i> Hapus
                                </button>
                            </div>
                        </div>

                        <iframe id="pdfReviewIframe" class="submission-pdf-viewer-frame" src="about:blank" title="Pratinjau Review Dokumen PDF"></iframe>

                        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mt-2 pt-2 border-top">
                            <span class="submission-review-status-text">
                                <i class="fa-solid fa-circle-check text-success me-1" aria-hidden="true"></i>
                                Berkas siap diajukan · Tinjau sebelum mengirim.
                            </span>
                            <span class="badge bg-success-soft border small font-mono flex-shrink-0">
                                Mode Review Aktif
                            </span>
                        </div>
                    </div>

                    <div id="fileUploadError" class="submission-field-error mt-2 d-none" role="alert"></div>
                </div>
            </section>

            <!-- Kolom Kanan: 2. Informasi Penanda tangan -->
            <section class="submission-card-box submission-signer-card" aria-labelledby="headingPenandaTangan">
                <h2 class="submission-section-heading" id="headingPenandaTangan">2. Informasi Penanda tangan</h2>

                <!-- Frame Wrapper Langkah Penandatangan (Figma Frame 856) -->
                <div class="signer-steps-frame" id="signerStepsContainer">
                    <?php foreach ($initialSigners as $idx => $selectedSignerId):
                        $stepNum = $idx + 1;
                        $stepLabel = $stepLabels[$idx] ?? ('Urutan Ke-' . $stepNum);
                        $selectId = 'signerSelect' . $stepNum;
                        $selectedIdStr = is_scalar($selectedSignerId) ? (string) $selectedSignerId : '';
                    ?>
                        <div class="signer-step-item" data-step="<?= $stepNum ?>">
                            <div class="signer-step-badge-wrapper">
                                <span class="signer-order-pill"><?= e($stepLabel) ?></span>
                                <?php if ($idx > 0): ?>
                                    <button
                                        type="button"
                                        class="btn-remove-step"
                                        aria-label="Hapus <?= e($stepLabel) ?>"
                                        title="Hapus urutan ini"
                                    >
                                        <i class="fa-solid fa-xmark" aria-hidden="true"></i>
                                    </button>
                                <?php endif; ?>
                            </div>
                            <div class="signer-select-wrapper">
                                <label for="<?= e($selectId) ?>" class="visually-hidden">
                                    Pilih penandatangan <?= e($stepLabel) ?>
                                </label>
                                <select
                                    name="signers[]"
                                    id="<?= e($selectId) ?>"
                                    class="form-select signer-dropdown-select <?= $selectedIdStr === '' ? 'is-placeholder' : '' ?>"
                                    aria-describedby="signerError"
                                    required
                                >
                                    <option value="" disabled <?= $selectedIdStr === '' ? 'selected' : '' ?>>Pilih dosen untuk ditanda tangani</option>
                                    <?php foreach ($signersList as $signer): ?>
                                        <option value="<?= e($signer['id']) ?>" <?= $selectedIdStr === (string) $signer['id'] ? 'selected' : '' ?>>
                                            <?= e($signer['name']) ?> (<?= e($signer['role']) ?>)
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <img
                                    src="/assets/images/icon_chevron_down.svg"
                                    alt=""
                                    width="18.6382"
                                    height="9.93172"
                                    class="signer-select-chevron"
                                    aria-hidden="true"
                                >
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>

                <div id="signerError" class="submission-field-error mb-3 d-none" role="alert"></div>

                <!-- Tombol Tambah Penandatangan (+) (Figma Group 70) -->
                <button
                    type="button"
                    class="btn-add-signer-step <?= count($initialSigners) >= $maxSignersCount ? 'd-none' : '' ?>"
                    id="btnAddSigner"
                    aria-label="Tambah urutan penandatangan"
                    title="Tambah Urutan Penandatangan (Maksimal <?= (int) $maxSignersCount ?>)"
                >
                    <img
                        src="/assets/images/icon_plus_signer.svg"
                        alt=""
                        width="17.6014"
                        height="16.278"
                        class="btn-add-signer-icon"
                        aria-hidden="true"
                    >
                </button>

                <!-- Info Batas Maksimal Penandatangan -->
                <div
                    id="maxSignerNotice"
                    class="submission-max-signer-notice <?= count($initialSigners) >= $maxSignersCount ? '' : 'd-none' ?>"
                >
                    <i class="fa-solid fa-circle-info me-1" aria-hidden="true"></i>
                    Batas maksimal <?= (int) $maxSignersCount ?> penandatangan telah tercapai.
                </div>

                <!-- Garis Pemisah Sesuai Figma Vector 6 -->
                <div class="signer-divider-line" aria-hidden="true"></div>

                <!-- Tombol Kirim Pengesahan (Figma Group 75) -->
                <button type="submit" class="btn-submit-action" id="btnSubmitForm">
                    <span class="btn-submit-text">Kirim</span>
                    <span class="spinner-border spinner-border-sm btn-submit-spinner d-none" role="status" aria-hidden="true"></span>
                    <img
                        src="/assets/images/icon_send_outline.svg"
                        alt=""
                        width="16.1208"
                        height="16.1208"
                        class="btn-submit-icon"
                        aria-hidden="true"
                    >
                </button>
            </section>
        </div>
    </form>
</div>

<!-- Template Step Penandatangan Dinamis (XSS-Safe, Tanpa Duplikasi Markup) -->
<template id="signerStepTemplate">
    <div class="signer-step-item" data-step="">
        <div class="signer-step-badge-wrapper">
            <span class="signer-order-pill"></span>
            <button
                type="button"
                class="btn-remove-step"
                aria-label="Hapus urutan ini"
                title="Hapus urutan ini"
            >
                <i class="fa-solid fa-xmark" aria-hidden="true"></i>
            </button>
        </div>
        <div class="signer-select-wrapper">
            <label class="visually-hidden"></label>
            <select name="signers[]" class="form-select signer-dropdown-select is-placeholder" aria-describedby="signerError" required>
                <option value="" disabled selected>Pilih dosen untuk ditanda tangani</option>
                <?php foreach ($signersList as $signer): ?>
                    <option value="<?= e($signer['id']) ?>">
                        <?= e($signer['name']) ?> (<?= e($signer['role']) ?>)
                    </option>
                <?php endforeach; ?>
            </select>
            <img
                src="/assets/images/icon_chevron_down.svg"
                alt=""
                width="18.6382"
                height="9.93172"
                class="signer-select-chevron"
                aria-hidden="true"
            >
        </div>
    </div>
</template>

<script>
document.addEventListener('DOMContentLoaded', () => {
    const MAX_FILE_BYTES = <?= (int) $uploadLimitBytes ?>;
    const MAX_FILE_LABEL = <?= json_encode($uploadLimitLabel, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
    const MAX_SIGNERS = <?= (int) $maxSignersCount ?>;
    const stepLabels = [
        'Urutan Pertama',
        'Urutan Kedua',
        'Urutan Ketiga',
        'Urutan Keempat'
    ];

    const form = document.getElementById('submissionForm');
    const titleInput = document.getElementById('docTitle');
    const titleError = document.getElementById('docTitleError');

    const fileInput = document.getElementById('documentFileInput');
    const emptyDropzone = document.getElementById('emptyDropzoneContainer');
    const reviewContainer = document.getElementById('reviewContainer');
    const btnChangeFile = document.getElementById('btnChangeFile');
    const btnRemoveFile = document.getElementById('btnRemoveFile');
    const btnOpenNewTab = document.getElementById('btnOpenNewTab');
    const reviewFileName = document.getElementById('reviewFileName');
    const reviewFileSize = document.getElementById('reviewFileSize');
    const pdfReviewIframe = document.getElementById('pdfReviewIframe');
    const fileUploadError = document.getElementById('fileUploadError');

    const signerStepsContainer = document.getElementById('signerStepsContainer');
    const signerStepTemplate = document.getElementById('signerStepTemplate');
    const signerError = document.getElementById('signerError');
    const btnAddSigner = document.getElementById('btnAddSigner');
    const maxSignerNotice = document.getElementById('maxSignerNotice');
    const btnSubmitForm = document.getElementById('btnSubmitForm');

    let currentBlobUrl = null;
    let fileReadToken = 0;

    function showError(errorEl, inputEl, message) {
        if (errorEl) {
            errorEl.textContent = message;
            errorEl.classList.remove('d-none');
        }
        if (inputEl) {
            inputEl.setAttribute('aria-invalid', 'true');
            inputEl.classList.add('is-invalid-field');
        }
    }

    function clearError(errorEl, inputEl) {
        if (errorEl) {
            errorEl.textContent = '';
            errorEl.classList.add('d-none');
        }
        if (inputEl) {
            inputEl.removeAttribute('aria-invalid');
            inputEl.classList.remove('is-invalid-field');
        }
    }

    function formatSizeLabel(bytes) {
        if (bytes >= 1048576) {
            return `(${(bytes / 1048576).toFixed(2)} MB)`;
        }
        return `(${Math.max(1, Math.round(bytes / 1024))} KB)`;
    }

    function syncInputFiles(file) {
        if (!fileInput || typeof DataTransfer === 'undefined') {
            return;
        }
        const dt = new DataTransfer();
        dt.items.add(file);
        fileInput.files = dt.files;
    }

    function resetUploadState(focusDropzone = false) {
        fileReadToken += 1;
        if (currentBlobUrl) {
            URL.revokeObjectURL(currentBlobUrl);
            currentBlobUrl = null;
        }
        if (fileInput) {
            fileInput.value = '';
        }
        if (pdfReviewIframe) {
            pdfReviewIframe.src = 'about:blank';
        }
        if (reviewContainer) {
            reviewContainer.classList.add('d-none');
        }
        if (emptyDropzone) {
            emptyDropzone.classList.remove('d-none');
            if (focusDropzone) {
                emptyDropzone.focus();
            }
        }
    }

    async function isPdfHeaderValid(file) {
        if (!file || typeof file.slice !== 'function') {
            return true;
        }
        try {
            const chunk = file.slice(0, 5);
            const buffer = await chunk.arrayBuffer();
            const bytes = new Uint8Array(buffer);
            // %PDF- -> 37, 80, 68, 70, 45
            return bytes.length === 5 &&
                bytes[0] === 0x25 &&
                bytes[1] === 0x50 &&
                bytes[2] === 0x44 &&
                bytes[3] === 0x46 &&
                bytes[4] === 0x2D;
        } catch (_err) {
            return true;
        }
    }

    async function handleSelectedFile(file, fromDrop = false) {
        if (!file) {
            return;
        }
        clearError(fileUploadError, emptyDropzone);

        const lowerName = (file.name || '').toLowerCase();
        const isPdfType = file.type === 'application/pdf' || lowerName.endsWith('.pdf');
        if (!isPdfType) {
            resetUploadState();
            showError(fileUploadError, emptyDropzone, 'Harap unggah berkas berformat PDF yang valid.');
            return;
        }

        if (file.size <= 0) {
            resetUploadState();
            showError(fileUploadError, emptyDropzone, 'Berkas PDF tidak boleh kosong.');
            return;
        }

        if (file.size > MAX_FILE_BYTES) {
            resetUploadState();
            showError(fileUploadError, emptyDropzone, `Ukuran berkas melebihi batas maksimum ${MAX_FILE_LABEL}.`);
            return;
        }

        const token = ++fileReadToken;
        const validMagic = await isPdfHeaderValid(file);
        if (token !== fileReadToken) {
            return;
        }
        if (!validMagic) {
            resetUploadState();
            showError(fileUploadError, emptyDropzone, 'Isi berkas bukan PDF yang valid (%PDF- tidak ditemukan).');
            return;
        }

        if (fromDrop) {
            syncInputFiles(file);
        }

        if (currentBlobUrl) {
            URL.revokeObjectURL(currentBlobUrl);
        }

        currentBlobUrl = URL.createObjectURL(file);
        if (pdfReviewIframe) {
            pdfReviewIframe.src = currentBlobUrl + '#toolbar=1&navpanes=0&scrollbar=1';
        }
        if (reviewFileName) {
            reviewFileName.textContent = file.name;
        }
        if (reviewFileSize) {
            reviewFileSize.textContent = formatSizeLabel(file.size);
        }

        if (emptyDropzone) {
            emptyDropzone.classList.add('d-none');
        }
        if (reviewContainer) {
            reviewContainer.classList.remove('d-none');
        }
    }

    if (emptyDropzone && fileInput) {
        emptyDropzone.addEventListener('click', () => fileInput.click());
        emptyDropzone.addEventListener('keydown', (e) => {
            if (e.key === 'Enter' || e.key === ' ') {
                e.preventDefault();
                fileInput.click();
            }
        });

        emptyDropzone.addEventListener('dragover', (e) => {
            e.preventDefault();
            emptyDropzone.classList.add('drag-active');
        });

        emptyDropzone.addEventListener('dragleave', (e) => {
            if (!e.relatedTarget || !emptyDropzone.contains(e.relatedTarget)) {
                emptyDropzone.classList.remove('drag-active');
            }
        });

        emptyDropzone.addEventListener('drop', (e) => {
            e.preventDefault();
            emptyDropzone.classList.remove('drag-active');
            if (e.dataTransfer && e.dataTransfer.files && e.dataTransfer.files[0]) {
                handleSelectedFile(e.dataTransfer.files[0], true);
            }
        });
    }

    if (btnChangeFile && fileInput) {
        btnChangeFile.addEventListener('click', () => fileInput.click());
    }

    if (btnRemoveFile) {
        btnRemoveFile.addEventListener('click', () => {
            clearError(fileUploadError, emptyDropzone);
            resetUploadState(true);
        });
    }

    if (btnOpenNewTab) {
        btnOpenNewTab.addEventListener('click', () => {
            if (currentBlobUrl) {
                window.open(currentBlobUrl, '_blank', 'noopener,noreferrer');
            }
        });
    }

    if (fileInput) {
        fileInput.addEventListener('change', () => {
            if (fileInput.files && fileInput.files[0]) {
                handleSelectedFile(fileInput.files[0], false);
            }
        });
    }

    if (titleInput) {
        titleInput.addEventListener('input', () => {
            if (titleInput.value.trim() !== '' && titleInput.value.trim().length <= 200) {
                clearError(titleError, titleInput);
            }
        });
    }

    function syncSignerControls() {
        if (!signerStepsContainer) {
            return;
        }
        const steps = Array.from(signerStepsContainer.querySelectorAll('.signer-step-item'));
        const selects = steps.map((step) => step.querySelector('.signer-dropdown-select')).filter(Boolean);
        const chosenValues = selects.map((sel) => sel.value).filter((val) => val !== '');

        steps.forEach((stepEl, idx) => {
            const stepNumber = idx + 1;
            const stepLabel = stepLabels[idx] || `Urutan Ke-${stepNumber}`;
            stepEl.dataset.step = String(stepNumber);

            const pill = stepEl.querySelector('.signer-order-pill');
            if (pill) {
                pill.textContent = stepLabel;
            }

            const labelEl = stepEl.querySelector('label');
            const selectEl = stepEl.querySelector('.signer-dropdown-select');
            const selectId = `signerSelect${stepNumber}`;
            if (labelEl) {
                labelEl.setAttribute('for', selectId);
                labelEl.textContent = `Pilih penandatangan ${stepLabel}`;
            }
            if (selectEl) {
                selectEl.id = selectId;
                selectEl.classList.toggle('is-placeholder', selectEl.value === '');

                const ownValue = selectEl.value;
                Array.from(selectEl.options).forEach((opt) => {
                    if (opt.value === '') {
                        return;
                    }
                    const isUsedElsewhere = opt.value !== ownValue && chosenValues.includes(opt.value);
                    opt.disabled = isUsedElsewhere;
                });
            }

            const removeBtn = stepEl.querySelector('.btn-remove-step');
            if (removeBtn) {
                removeBtn.setAttribute('aria-label', `Hapus ${stepLabel}`);
            }
        });

        const atLimit = steps.length >= MAX_SIGNERS;
        if (btnAddSigner) {
            btnAddSigner.classList.toggle('d-none', atLimit);
        }
        if (maxSignerNotice) {
            maxSignerNotice.classList.toggle('d-none', !atLimit);
        }
    }

    function bindStepEvents(stepEl) {
        const selectEl = stepEl.querySelector('.signer-dropdown-select');
        if (selectEl) {
            selectEl.addEventListener('change', () => {
                clearError(signerError, selectEl);
                syncSignerControls();
            });
        }

        const removeBtn = stepEl.querySelector('.btn-remove-step');
        if (removeBtn) {
            removeBtn.addEventListener('click', () => {
                stepEl.remove();
                clearError(signerError, null);
                syncSignerControls();
            });
        }
    }

    if (signerStepsContainer) {
        signerStepsContainer.querySelectorAll('.signer-step-item').forEach(bindStepEvents);
        syncSignerControls();
    }

    if (btnAddSigner && signerStepsContainer && signerStepTemplate) {
        btnAddSigner.addEventListener('click', () => {
            const currentCount = signerStepsContainer.querySelectorAll('.signer-step-item').length;
            if (currentCount >= MAX_SIGNERS) {
                return;
            }

            const fragment = signerStepTemplate.content.cloneNode(true);
            const newStep = fragment.querySelector('.signer-step-item');
            if (!newStep) {
                return;
            }

            signerStepsContainer.appendChild(newStep);
            bindStepEvents(newStep);
            syncSignerControls();

            const newSelect = newStep.querySelector('.signer-dropdown-select');
            if (newSelect) {
                newSelect.focus();
            }
        });
    }

    if (form) {
        form.addEventListener('submit', (e) => {
            let firstInvalidFocus = null;
            let hasError = false;

            const titleVal = titleInput ? titleInput.value.trim() : '';
            if (titleVal === '') {
                showError(titleError, titleInput, 'Judul dokumen wajib diisi.');
                firstInvalidFocus = firstInvalidFocus || titleInput;
                hasError = true;
            } else if (titleVal.length > 200) {
                showError(titleError, titleInput, 'Judul dokumen maksimal 200 karakter.');
                firstInvalidFocus = firstInvalidFocus || titleInput;
                hasError = true;
            } else {
                clearError(titleError, titleInput);
            }

            const hasFile = Boolean(fileInput && fileInput.files && fileInput.files.length > 0);
            if (!hasFile) {
                showError(fileUploadError, emptyDropzone, 'Berkas PDF wajib diunggah sebelum mengirim.');
                firstInvalidFocus = firstInvalidFocus || emptyDropzone;
                hasError = true;
            } else {
                clearError(fileUploadError, emptyDropzone);
            }

            const selects = signerStepsContainer
                ? Array.from(signerStepsContainer.querySelectorAll('.signer-dropdown-select'))
                : [];
            let emptySelect = null;
            const seenSigners = new Set();
            let duplicateSelect = null;

            selects.forEach((sel) => {
                sel.removeAttribute('aria-invalid');
                sel.classList.remove('is-invalid-field');
                if (sel.value === '') {
                    if (!emptySelect) {
                        emptySelect = sel;
                    }
                    sel.setAttribute('aria-invalid', 'true');
                    sel.classList.add('is-invalid-field');
                } else if (seenSigners.has(sel.value)) {
                    if (!duplicateSelect) {
                        duplicateSelect = sel;
                    }
                    sel.setAttribute('aria-invalid', 'true');
                    sel.classList.add('is-invalid-field');
                } else {
                    seenSigners.add(sel.value);
                }
            });

            if (emptySelect) {
                showError(signerError, null, 'Harap pilih penandatangan untuk setiap urutan yang ditambahkan.');
                firstInvalidFocus = firstInvalidFocus || emptySelect;
                hasError = true;
            } else if (duplicateSelect) {
                showError(signerError, null, 'Setiap urutan penandatangan harus dipilih untuk orang yang berbeda.');
                firstInvalidFocus = firstInvalidFocus || duplicateSelect;
                hasError = true;
            } else {
                clearError(signerError, null);
            }

            if (hasError) {
                e.preventDefault();
                if (firstInvalidFocus && typeof firstInvalidFocus.focus === 'function') {
                    firstInvalidFocus.focus();
                }
                return;
            }

            if (btnSubmitForm) {
                const submitText = btnSubmitForm.querySelector('.btn-submit-text');
                const submitSpinner = btnSubmitForm.querySelector('.btn-submit-spinner');
                const submitIcon = btnSubmitForm.querySelector('.btn-submit-icon');
                if (submitText) {
                    submitText.textContent = 'Mengirim...';
                }
                if (submitSpinner) {
                    submitSpinner.classList.remove('d-none');
                }
                if (submitIcon) {
                    submitIcon.classList.add('d-none');
                }
                btnSubmitForm.disabled = true;
            }
        });
    }

    window.addEventListener('pageshow', () => {
        syncSignerControls();
        if (btnSubmitForm) {
            const submitText = btnSubmitForm.querySelector('.btn-submit-text');
            const submitSpinner = btnSubmitForm.querySelector('.btn-submit-spinner');
            const submitIcon = btnSubmitForm.querySelector('.btn-submit-icon');
            if (submitText) {
                submitText.textContent = 'Kirim';
            }
            if (submitSpinner) {
                submitSpinner.classList.add('d-none');
            }
            if (submitIcon) {
                submitIcon.classList.remove('d-none');
            }
            btnSubmitForm.disabled = false;
        }
    });

    window.addEventListener('beforeunload', () => {
        if (currentBlobUrl) {
            URL.revokeObjectURL(currentBlobUrl);
        }
    });
});
</script>
