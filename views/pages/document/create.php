<?php
// Halaman ajukan dokumen / meminta tanda tangan digital
$prefilledTitle = trim($_GET['title'] ?? '');
?>
<div class="submission-page">
    <!-- Judul Halaman -->
    <h1 class="page-title submission-main-title mb-4">Ajukan Dokumen</h1>

    <form action="/ajukan" method="POST" enctype="multipart/form-data" id="submissionForm">
        <?= \App\Helpers\Csrf::field() ?>

        <div class="row g-4 submission-grid-row">
            <!-- Kolom Kiri: 1. Berkas & Informasi Dokumen -->
            <div class="col-12 col-xl-8 submission-col-left">
                <div class="submission-card-box">
                    <h2 class="submission-section-heading">1. Berkas &amp; Informasi Dokumen</h2>

                    <!-- Input Judul Dokumen -->
                    <div class="mb-4">
                        <label for="docTitle" class="submission-field-label">Judul Dokumen</label>
                        <input 
                            type="text" 
                            name="title" 
                            id="docTitle" 
                            class="form-control submission-text-input" 
                            placeholder="Contoh: Surat Pengantar Magang Industri TIK"
                            value="<?= e($prefilledTitle) ?>"
                            required
                        >
                    </div>

                    <!-- Upload & Pratinjau Dokumen -->
                    <div class="mb-2">
                        <label class="submission-field-label mb-2">Upload Dokumen</label>

                        <!-- Input File PDF Tersembunyi -->
                        <input 
                            type="file" 
                            name="document_file" 
                            id="documentFileInput" 
                            accept=".pdf,application/pdf" 
                            class="d-none"
                            required
                        >

                        <!-- State 1: Dropzone Kosong Awal -->
                        <div class="submission-empty-dropzone" id="emptyDropzoneContainer">
                            <div class="submission-empty-icon-box">
                                <i class="fa-solid fa-cloud-arrow-up"></i>
                            </div>
                            <h5 class="fw-bold text-dark mb-1">Unggah Berkas PDF</h5>
                            <p class="text-muted small mb-3">Klik untuk memilih berkas atau seret berkas PDF Anda ke area ini</p>
                            <span class="badge bg-light text-secondary border font-mono small px-3 py-2 mb-3">
                                Format PDF - Maksimal 2.5 MB
                            </span>
                            <div>
                                <button type="button" class="btn btn-outline-primary btn-sm px-4 py-2 rounded-pill" id="btnBrowseEmpty">
                                    <i class="fa-solid fa-folder-open me-1"></i> Pilih Dokumen PDF
                                </button>
                            </div>
                        </div>

                        <!-- State 2: Box Review Dokumen PDF (Tampil Setelah Berkas Dipilih) -->
                        <div class="submission-review-box d-none" id="reviewContainer">
                            <!-- Toolbar Review Berkas -->
                            <div class="submission-review-toolbar">
                                <div class="d-flex align-items-center">
                                    <span class="badge bg-light text-dark border font-mono small py-2 px-3" id="reviewFileBadge">
                                        <i class="fa-solid fa-file-pdf text-danger me-1"></i>
                                        <span id="reviewFileName" class="fw-semibold">dokumen.pdf</span>
                                        <span id="reviewFileSize" class="text-muted ms-2">(0 MB)</span>
                                    </span>
                                </div>
                                <div class="d-flex align-items-center gap-2">
                                    <button type="button" class="btn btn-sm btn-outline-secondary" id="btnOpenNewTab" title="Buka pratinjau penuh di tab baru">
                                        <i class="fa-solid fa-arrow-up-right-from-square me-1"></i> Tab Baru
                                    </button>
                                    <button type="button" class="btn btn-sm btn-outline-primary" id="btnChangeFile" title="Ganti berkas PDF">
                                        <i class="fa-solid fa-arrows-rotate me-1"></i> Ganti Berkas
                                    </button>
                                    <button type="button" class="btn btn-sm btn-outline-danger" id="btnRemoveFile" title="Hapus dan unggah ulang">
                                        <i class="fa-solid fa-trash-can me-1"></i> Hapus
                                    </button>
                                </div>
                            </div>

                            <!-- PDF Iframe Review Viewer -->
                            <iframe id="pdfReviewIframe" class="submission-pdf-viewer-frame" src="" title="Pratinjau Review Dokumen PDF"></iframe>

                            <div class="d-flex align-items-center justify-content-between mt-2 pt-2 border-top">
                                <span class="text-muted small">
                                    <i class="fa-solid fa-circle-check text-success me-1"></i> Berkas siap diajukan. Silakan tinjau seluruh halaman sebelum mengirim.
                                </span>
                                <span class="badge bg-success-soft text-success border-success-subtle small font-mono">
                                    Mode Review Aktif
                                </span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Kolom Kanan: 2. Informasi Penanda tangan -->
            <div class="col-12 col-xl-4 submission-col-right">
                <div class="submission-card-box submission-signer-box">
                    <h2 class="submission-section-heading">2. Informasi Penanda tangan</h2>

                    <!-- Daftar Urutan Penandatangan (Maksimal 4) -->
                    <div id="signerStepsContainer" class="d-flex flex-column gap-3 mb-3">
                        <!-- Step 1: Urutan Pertama -->
                        <div class="signer-step-item" data-step="1">
                            <div class="signer-step-badge-wrapper d-flex justify-content-between align-items-center mb-2">
                                <span class="signer-order-pill">Urutan Pertama</span>
                            </div>
                            <div class="signer-select-wrapper">
                                <select name="signers[]" class="form-select signer-dropdown-select" required>
                                    <option value="" disabled selected>Pilih dosen untuk ditanda tangani</option>
                                    <?php foreach ($signers as $signer): ?>
                                        <option value="<?= e($signer['id']) ?>">
                                            <?= e($signer['name']) ?> (<?= e($signer['role']) ?>)
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                    </div>

                    <!-- Tombol Tambah Penandatangan (+) -->
                    <button type="button" class="btn-add-signer-step mb-2" id="btnAddSigner" title="Tambah Urutan Penandatangan (Maksimal 4)">
                        <i class="fa-solid fa-plus"></i>
                    </button>

                    <!-- Info Batas Maksimal 4 Penandatangan -->
                    <div id="maxSignerNotice" class="text-muted small text-center mb-3 d-none">
                        <i class="fa-solid fa-circle-info me-1"></i> Batas maksimal 4 penandatangan telah tercapai.
                    </div>

                    <!-- Garis Pemisah Sesuai Figma Vector 6 -->
                    <div class="signer-divider-line mb-3"></div>

                    <!-- Tombol Kirim Pengesahan -->
                    <button type="submit" class="btn-submit-action" id="btnSubmitForm">
                        <span class="btn-submit-text">Kirim</span>
                        <img src="/assets/images/icon_send.svg" alt="Ikon Kirim" class="btn-submit-icon" onerror="this.outerHTML='<i class=\'fa-solid fa-paper-plane ms-1\'></i>'">
                    </button>
                </div>
            </div>
        </div>
    </form>
</div>

<script>
// Logika upload, review PDF langsung, dan batas maksimal 4 penandatangan
document.addEventListener('DOMContentLoaded', () => {
    const fileInput = document.getElementById('documentFileInput');
    const emptyDropzone = document.getElementById('emptyDropzoneContainer');
    const reviewContainer = document.getElementById('reviewContainer');
    const btnBrowseEmpty = document.getElementById('btnBrowseEmpty');
    const btnChangeFile = document.getElementById('btnChangeFile');
    const btnRemoveFile = document.getElementById('btnRemoveFile');
    const btnOpenNewTab = document.getElementById('btnOpenNewTab');
    const reviewFileName = document.getElementById('reviewFileName');
    const reviewFileSize = document.getElementById('reviewFileSize');
    const pdfReviewIframe = document.getElementById('pdfReviewIframe');

    const btnAddSigner = document.getElementById('btnAddSigner');
    const signerStepsContainer = document.getElementById('signerStepsContainer');
    const maxSignerNotice = document.getElementById('maxSignerNotice');

    let currentBlobUrl = null;

    // Trigger pilih file dari dropzone kosong
    if (btnBrowseEmpty && fileInput) {
        btnBrowseEmpty.addEventListener('click', (e) => {
            e.stopPropagation();
            fileInput.click();
        });
    }

    if (emptyDropzone && fileInput) {
        emptyDropzone.addEventListener('click', () => fileInput.click());

        // Drag & drop handlers
        emptyDropzone.addEventListener('dragover', (e) => {
            e.preventDefault();
            emptyDropzone.classList.add('drag-active');
        });

        emptyDropzone.addEventListener('dragleave', () => {
            emptyDropzone.classList.remove('drag-active');
        });

        emptyDropzone.addEventListener('drop', (e) => {
            e.preventDefault();
            emptyDropzone.classList.remove('drag-active');
            if (e.dataTransfer.files && e.dataTransfer.files[0]) {
                handleSelectedFile(e.dataTransfer.files[0]);
            }
        });
    }

    // Ganti file saat di mode review
    if (btnChangeFile && fileInput) {
        btnChangeFile.addEventListener('click', () => fileInput.click());
    }

    // Hapus file dan kembali ke dropzone kosong
    if (btnRemoveFile && fileInput) {
        btnRemoveFile.addEventListener('click', () => {
            resetUploadState();
        });
    }

    // Listener change input file
    if (fileInput) {
        fileInput.addEventListener('change', () => {
            if (fileInput.files && fileInput.files[0]) {
                handleSelectedFile(fileInput.files[0]);
            }
        });
    }

    // Handler proses dan review berkas PDF
    function handleSelectedFile(file) {
        if (!file) return;

        // Validasi tipe berkas
        if (file.type !== 'application/pdf' && !file.name.toLowerCase().endsWith('.pdf')) {
            alert('Harap unggah berkas berformat PDF.');
            resetUploadState();
            return;
        }

        // Validasi ukuran maks 2.5 MB
        if (file.size > 2.5 * 1024 * 1024) {
            alert('Ukuran berkas melebihi batas maksimum 2.5 MB.');
            resetUploadState();
            return;
        }

        // Bersihkan blob URL sebelumnya jika ada
        if (currentBlobUrl) {
            URL.revokeObjectURL(currentBlobUrl);
        }

        // Buat blob URL untuk preview di iframe
        currentBlobUrl = URL.createObjectURL(file);
        pdfReviewIframe.src = currentBlobUrl + '#toolbar=1&navpanes=0&scrollbar=1';

        // Update metadata tampilan
        const sizeMb = (file.size / (1024 * 1024)).toFixed(2);
        reviewFileName.textContent = file.name;
        reviewFileSize.textContent = `(${sizeMb} MB)`;

        // Tampilkan review container dan sembunyikan dropzone kosong
        emptyDropzone.classList.add('d-none');
        reviewContainer.classList.remove('d-none');

        // Handler buka di tab baru
        if (btnOpenNewTab) {
            btnOpenNewTab.onclick = () => {
                if (currentBlobUrl) {
                    window.open(currentBlobUrl, '_blank');
                }
            };
        }
    }

    // Reset ke kondisi kosong
    function resetUploadState() {
        if (currentBlobUrl) {
            URL.revokeObjectURL(currentBlobUrl);
            currentBlobUrl = null;
        }
        fileInput.value = '';
        pdfReviewIframe.src = '';
        reviewContainer.classList.add('d-none');
        emptyDropzone.classList.remove('d-none');
    }

    // Urutan teks penandatangan (Maksimal 4)
    const stepLabels = [
        'Urutan Pertama',
        'Urutan Kedua',
        'Urutan Ketiga',
        'Urutan Keempat'
    ];
    const MAX_SIGNERS = 4;

    // Tambah penandatangan baru (Maksimal 4)
    if (btnAddSigner && signerStepsContainer) {
        btnAddSigner.addEventListener('click', () => {
            const currentSteps = signerStepsContainer.querySelectorAll('.signer-step-item');
            const nextIndex = currentSteps.length;

            if (nextIndex >= MAX_SIGNERS) {
                return;
            }

            const stepLabel = stepLabels[nextIndex] || `Urutan Ke-${nextIndex + 1}`;
            const stepDiv = document.createElement('div');
            stepDiv.className = 'signer-step-item';
            stepDiv.dataset.step = (nextIndex + 1).toString();

            stepDiv.innerHTML = `
                <div class="signer-step-badge-wrapper d-flex justify-content-between align-items-center mb-2">
                    <span class="signer-order-pill">${stepLabel}</span>
                    <button type="button" class="btn btn-sm text-danger p-0 border-0 btn-remove-step" title="Hapus urutan ini">
                        <i class="fa-solid fa-xmark"></i>
                    </button>
                </div>
                <div class="signer-select-wrapper">
                    <select name="signers[]" class="form-select signer-dropdown-select" required>
                        <option value="" disabled selected>Pilih dosen untuk ditanda tangani</option>
                        <?php foreach ($signers as $signer): ?>
                            <option value="<?= e($signer['id']) ?>">
                                <?= e($signer['name']) ?> (<?= e($signer['role']) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            `;

            signerStepsContainer.appendChild(stepDiv);

            // Handler tombol hapus urutan
            const removeBtn = stepDiv.querySelector('.btn-remove-step');
            if (removeBtn) {
                removeBtn.addEventListener('click', () => {
                    stepDiv.remove();
                    reindexSignerSteps();
                });
            }

            checkMaxSignerLimit();
        });
    }

    // Urutkan ulang label saat ada yang dihapus
    function reindexSignerSteps() {
        const allSteps = signerStepsContainer.querySelectorAll('.signer-step-item');
        allSteps.forEach((item, index) => {
            item.dataset.step = (index + 1).toString();
            const pill = item.querySelector('.signer-order-pill');
            if (pill) {
                pill.textContent = stepLabels[index] || `Urutan Ke-${index + 1}`;
            }
        });
        checkMaxSignerLimit();
    }

    // Cek status batas maksimal 4 penandatangan
    function checkMaxSignerLimit() {
        const count = signerStepsContainer.querySelectorAll('.signer-step-item').length;
        if (count >= MAX_SIGNERS) {
            btnAddSigner.classList.add('d-none');
            maxSignerNotice.classList.remove('d-none');
        } else {
            btnAddSigner.classList.remove('d-none');
            maxSignerNotice.classList.add('d-none');
        }
    }
});
</script>
