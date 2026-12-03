<?php
$activeTab = $activeTab ?? (($_GET['tab'] ?? 'upload') === 'code' ? 'code' : 'upload');
$submittedCode = (isset($lastCode) && is_string($lastCode) && $lastCode !== '')
    ? $lastCode
    : ($submittedCode ?? (is_string($_GET['code'] ?? null) ? $_GET['code'] : ''));

$computeInitials = static function (string $name): string {
    $cleaned = trim(preg_replace('/\s+/', ' ', $name) ?? '');
    if ($cleaned === '') {
        return 'TT';
    }
    $parts = explode(' ', $cleaned);
    if (count($parts) >= 2) {
        return strtoupper(substr($parts[0], 0, 1) . substr($parts[1], 0, 1));
    }
    return strtoupper(substr($cleaned, 0, 2));
};
?>

<?php if (!empty($activeMenu)): ?>
    <div class="d-flex justify-content-end mb-3">
        <?php partial('header-search', ['searchAction' => $searchAction ?? '/dokumen']); ?>
    </div>
<?php endif; ?>

<section class="verif-portal-section" aria-label="Portal Verifikasi Dokumen">
    <div class="verif-portal-card">
        <div class="verif-shield-wrap">
            <img
                src="/assets/images/verif_shield.png"
                alt="Ikon Perisai Verifikasi Tandaku"
                class="verif-shield-emblem"
                width="150"
                height="159"
            >
        </div>

        <h1 class="verif-portal-title">Portal Verifikasi Dokumen</h1>

        <!-- Segmented Tab Switcher -->
        <div class="verif-tabs" role="tablist" aria-label="Metode Verifikasi Dokumen">
            <button
                type="button"
                id="tabUpload"
                class="verif-tab-btn <?= $activeTab === 'upload' ? 'is-active' : '' ?>"
                role="tab"
                aria-selected="<?= $activeTab === 'upload' ? 'true' : 'false' ?>"
                aria-controls="panelUpload"
                data-verif-tab="upload"
            >
                <i class="fa-solid fa-cloud-arrow-up" aria-hidden="true"></i>
                <span>Unggah Dokumen</span>
            </button>

            <button
                type="button"
                id="tabCode"
                class="verif-tab-btn <?= $activeTab === 'code' ? 'is-active' : '' ?>"
                role="tab"
                aria-selected="<?= $activeTab === 'code' ? 'true' : 'false' ?>"
                aria-controls="panelCode"
                data-verif-tab="code"
            >
                <i class="fa-solid fa-hashtag" aria-hidden="true"></i>
                <span>Cari Kode Verifikasi</span>
            </button>
        </div>

        <!-- Tab 1: Unggah Dokumen PDF -->
        <div
            id="panelUpload"
            class="verif-tab-panel <?= $activeTab === 'upload' ? 'is-active' : 'd-none' ?>"
            role="tabpanel"
            aria-labelledby="tabUpload"
        >
            <form action="/verifikasi" method="POST" enctype="multipart/form-data" id="verifUploadForm" novalidate>
                <?= \App\Helpers\Csrf::field() ?>
                <input type="hidden" name="mode" value="upload">

                <label for="documentPdfInput" class="verif-dropzone" id="verifDropzone">
                    <input
                        type="file"
                        id="documentPdfInput"
                        name="document_pdf"
                        accept=".pdf,application/pdf"
                        class="verif-file-input"
                        required
                    >
                    <div class="verif-dropzone-content">
                        <img
                            src="/assets/images/icon_verif_upload_doc.svg"
                            alt=""
                            width="40"
                            height="44"
                            class="verif-upload-icon"
                        >
                        <div class="verif-dropzone-text-group">
                            <span class="verif-dropzone-primary">Klik atau seret dokumen ke sini</span>
                            <span class="verif-dropzone-hint">Berkas PDF resmi Tandaku &middot; Maksimal 2 MB</span>
                        </div>
                    </div>
                    <div class="verif-selected-file d-none" id="verifSelectedFile">
                        <i class="fa-solid fa-file-pdf" aria-hidden="true"></i>
                        <span class="verif-selected-name" id="verifSelectedFileName"></span>
                        <span class="verif-selected-size" id="verifSelectedFileSize"></span>
                    </div>
                </label>

                <p class="verif-client-error d-none" id="verifUploadError" role="alert"></p>

                <button type="submit" class="btn-verif-submit" id="btnSubmitUpload">
                    <span class="spinner-border spinner-border-sm d-none" id="uploadSpinner" role="status" aria-hidden="true"></span>
                    <i class="fa-solid fa-shield-halved" aria-hidden="true"></i>
                    <span>Verifikasi Dokumen</span>
                </button>
            </form>
        </div>

        <!-- Tab 2: Cari Kode Verifikasi -->
        <div
            id="panelCode"
            class="verif-tab-panel <?= $activeTab === 'code' ? 'is-active' : 'd-none' ?>"
            role="tabpanel"
            aria-labelledby="tabCode"
        >
            <form action="/verifikasi" method="POST" id="verifCodeForm" novalidate>
                <?= \App\Helpers\Csrf::field() ?>
                <input type="hidden" name="mode" value="code">

                <div class="verif-code-field-group">
                    <label for="verificationCodeInput" class="verif-field-label">Kode verifikasi Dokumen</label>
                    <div class="verif-code-input-wrap">
                        <input
                            type="text"
                            id="verificationCodeInput"
                            name="verification_code"
                            class="verif-code-input"
                            placeholder="Contoh: DOC-2026-00842 atau A1B2C3D4"
                            value="<?= e($submittedCode) ?>"
                            autocomplete="off"
                            spellcheck="false"
                            maxlength="64"
                            required
                        >
                        <button
                            type="button"
                            id="btnPasteCode"
                            class="btn-verif-paste"
                            title="Tempel dari papan klip"
                            aria-label="Tempel kode verifikasi dari papan klip"
                        >
                            <i class="fa-regular fa-clipboard" aria-hidden="true"></i>
                        </button>
                    </div>
                    <p class="verif-client-error d-none" id="verifCodeError" role="alert"></p>
                </div>

                <button type="submit" class="btn-verif-submit" id="btnSubmitCode">
                    <span class="spinner-border spinner-border-sm d-none" id="codeSpinner" role="status" aria-hidden="true"></span>
                    <span>Verifikasi Kode</span>
                </button>
            </form>
        </div>
    </div>

    <?php if (isset($result) && is_array($result)): ?>
        <?php if (!empty($result['valid'])):
            $doc = is_array($result['document'] ?? null) ? $result['document'] : [];
            $ownerName = trim((string) ($doc['owner_name'] ?? '-'));
            $ownerEmail = trim((string) ($doc['owner_email'] ?? ''));
            $ownerDisplay = $ownerEmail !== '' ? $ownerName . ' (' . $ownerEmail . ')' : $ownerName;
            $signers = is_array($doc['signers'] ?? null) ? $doc['signers'] : [];
        ?>
            <article class="verif-result-card verif-result-valid" aria-live="polite">
                <header class="verif-result-banner verif-banner-valid">
                    <div class="verif-banner-badge-icon" aria-hidden="true">
                        <img src="/assets/images/verif_valid_badge.png" alt="Dokumen Sah" class="verif-banner-badge-img" width="76" height="76">
                    </div>
                    <div class="verif-banner-text">
                        <div class="verif-status-pill">Status: Dokumen Sah</div>
                        <h2 class="verif-banner-heading">DOKUMEN ASLI DAN SUDAH DIVERIFIKASI</h2>
                    </div>
                </header>

                <div class="verif-result-body">
                    <h3 class="verif-section-heading">Informasi Dokumen :</h3>
                    <div class="verif-info-grid">
                        <div class="verif-info-item">
                            <span class="verif-info-label">Judul Dokumen :</span>
                            <span class="verif-info-value"><?= e((string) ($doc['title'] ?? '-')) ?></span>
                        </div>
                        <div class="verif-info-item">
                            <span class="verif-info-label">Kode Dokumen :</span>
                            <span class="verif-info-value verif-mono">
                                <?= e((string) ($doc['doc_code'] ?? '-')) ?>
                                <?php if (!empty($doc['verification_code'])): ?>
                                    <span class="verif-code-chip"><?= e((string) $doc['verification_code']) ?></span>
                                <?php endif; ?>
                            </span>
                        </div>
                        <div class="verif-info-item">
                            <span class="verif-info-label">Pengaju Dokumen :</span>
                            <span class="verif-info-value"><?= e($ownerDisplay) ?></span>
                        </div>
                        <div class="verif-info-item">
                            <span class="verif-info-label">Tanggal Pengajuan Dokumen :</span>
                            <span class="verif-info-value verif-mono"><?= e((string) ($doc['submitted_at'] ?? '-')) ?></span>
                        </div>
                    </div>

                    <h3 class="verif-section-heading verif-section-heading-signers">Pihak Penanda Tangan Dokumen :</h3>
                    <?php if ($signers === []): ?>
                        <p class="verif-empty-signers">Belum ada data penanda tangan tercatat.</p>
                    <?php else: ?>
                        <ul class="verif-signer-list">
                            <?php foreach ($signers as $signer):
                                $signerName = (string) ($signer['name'] ?? '-');
                                $signerStage = (string) ($signer['stage'] ?? '-');
                                $isVerified = !empty($signer['verified']);
                                $signedAt = (string) ($signer['signed_at'] ?? '-');
                                $initials = $computeInitials($signerName);
                            ?>
                                <li class="verif-signer-item">
                                    <div class="verif-signer-identity">
                                        <span class="verif-signer-avatar" aria-hidden="true"><?= e($initials) ?></span>
                                        <div class="verif-signer-text">
                                            <span class="verif-signer-name"><?= e($signerName) ?></span>
                                            <span class="verif-signer-sep" aria-hidden="true">&bull;</span>
                                            <span class="verif-signer-stage"><?= e($signerStage) ?></span>
                                        </div>
                                    </div>
                                    <div class="verif-signer-status">
                                        <?php if ($isVerified): ?>
                                            <span class="verif-signer-badge is-verified">
                                                <i class="fa-solid fa-circle-check" aria-hidden="true"></i>
                                                <span>Terverifikasi</span>
                                            </span>
                                        <?php else: ?>
                                            <span class="verif-signer-badge is-pending">
                                                <i class="fa-solid fa-circle-xmark" aria-hidden="true"></i>
                                                <span>Belum Ditandatangani</span>
                                            </span>
                                        <?php endif; ?>
                                        <span class="verif-signer-time verif-mono"><?= e($signedAt) ?></span>
                                    </div>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                </div>
            </article>
        <?php else: ?>
            <article class="verif-result-card verif-result-invalid" aria-live="polite">
                <header class="verif-result-banner verif-banner-invalid">
                    <div class="verif-banner-badge-icon" aria-hidden="true">
                        <img src="/assets/images/verif_invalid_badge.png" alt="Dokumen Tidak Sah" class="verif-banner-badge-img" width="76" height="76">
                    </div>
                    <div class="verif-banner-text">
                        <div class="verif-status-pill">Status: Dokumen Tidak Sah / Tidak Ditemukan</div>
                        <h2 class="verif-banner-heading">DOKUMEN MEMILIKI KEMUNGKINAN PALSU</h2>
                    </div>
                </header>

                <div class="verif-result-body">
                    <p class="verif-invalid-lead">
                        Sistem Tandaku tidak dapat memverifikasi berkas atau kode yang Anda masukkan karena:
                    </p>
                    <ul class="verif-invalid-reasons">
                        <li>Dokumen bukan merupakan berkas PDF resmi yang dikeluarkan oleh sistem Tandaku.</li>
                        <li>Isi dokumen telah dimodifikasi (diedit, dipotong, dikompresi ulang, atau diubah tanda tangannya) setelah pengesahan selesai.</li>
                        <li>Kode verifikasi yang dimasukkan salah atau belum pernah terdaftar.</li>
                    </ul>
                </div>
            </article>
        <?php endif; ?>
    <?php endif; ?>
</section>

<script>
document.addEventListener('DOMContentLoaded', function () {
    var tabButtons = document.querySelectorAll('[data-verif-tab]');
    var panelUpload = document.getElementById('panelUpload');
    var panelCode = document.getElementById('panelCode');
    var codeInput = document.getElementById('verificationCodeInput');

    function activateTab(tabName) {
        tabButtons.forEach(function (btn) {
            var isMatch = btn.getAttribute('data-verif-tab') === tabName;
            btn.classList.toggle('is-active', isMatch);
            btn.setAttribute('aria-selected', isMatch ? 'true' : 'false');
        });
        if (panelUpload && panelCode) {
            panelUpload.classList.toggle('is-active', tabName === 'upload');
            panelUpload.classList.toggle('d-none', tabName !== 'upload');
            panelCode.classList.toggle('is-active', tabName === 'code');
            panelCode.classList.toggle('d-none', tabName !== 'code');
        }
        if (tabName === 'code' && codeInput) {
            codeInput.focus();
        }
    }

    tabButtons.forEach(function (btn) {
        btn.addEventListener('click', function () {
            activateTab(btn.getAttribute('data-verif-tab'));
        });
    });

    // Drag & drop + file preview
    var dropzone = document.getElementById('verifDropzone');
    var fileInput = document.getElementById('documentPdfInput');
    var selectedBox = document.getElementById('verifSelectedFile');
    var selectedName = document.getElementById('verifSelectedFileName');
    var selectedSize = document.getElementById('verifSelectedFileSize');
    var uploadError = document.getElementById('verifUploadError');
    var uploadForm = document.getElementById('verifUploadForm');
    var uploadSpinner = document.getElementById('uploadSpinner');
    var maxBytes = 2 * 1024 * 1024;
    var lastFileClientError = '';

    function formatSize(bytes) {
        if (bytes < 1024) return bytes + ' B';
        if (bytes < 1024 * 1024) return (bytes / 1024).toFixed(1) + ' KB';
        return (bytes / (1024 * 1024)).toFixed(2) + ' MB';
    }

    function showSelectedFile(file) {
        if (!uploadError || !selectedBox || !selectedName || !selectedSize) return;
        lastFileClientError = '';
        uploadError.classList.add('d-none');
        uploadError.textContent = '';

        if (!file) {
            selectedBox.classList.add('d-none');
            return;
        }
        var lower = file.name.toLowerCase();
        if (!lower.endsWith('.pdf')) {
            lastFileClientError = 'Hanya berkas berformat PDF (.pdf) yang dapat diverifikasi.';
            uploadError.textContent = lastFileClientError;
            uploadError.classList.remove('d-none');
            selectedBox.classList.add('d-none');
            fileInput.value = '';
            return;
        }
        if (file.size > maxBytes) {
            lastFileClientError = 'Ukuran berkas melebihi batas maksimal 2 MB.';
            uploadError.textContent = lastFileClientError;
            uploadError.classList.remove('d-none');
            selectedBox.classList.add('d-none');
            fileInput.value = '';
            return;
        }
        selectedName.textContent = file.name;
        selectedSize.textContent = '(' + formatSize(file.size) + ')';
        selectedBox.classList.remove('d-none');
    }

    if (fileInput) {
        fileInput.addEventListener('change', function () {
            showSelectedFile(fileInput.files && fileInput.files[0] ? fileInput.files[0] : null);
        });
    }

    if (dropzone && fileInput) {
        ['dragenter', 'dragover'].forEach(function (evt) {
            dropzone.addEventListener(evt, function (e) {
                e.preventDefault();
                e.stopPropagation();
                dropzone.classList.add('is-dragover');
            });
        });
        ['dragleave', 'drop'].forEach(function (evt) {
            dropzone.addEventListener(evt, function (e) {
                e.preventDefault();
                e.stopPropagation();
                dropzone.classList.remove('is-dragover');
            });
        });
        dropzone.addEventListener('drop', function (e) {
            var dt = e.dataTransfer;
            if (dt && dt.files && dt.files.length > 0) {
                fileInput.files = dt.files;
                showSelectedFile(dt.files[0]);
            }
        });
    }

    if (uploadForm && fileInput) {
        uploadForm.addEventListener('submit', function (e) {
            if (!fileInput.files || fileInput.files.length === 0) {
                e.preventDefault();
                if (uploadError) {
                    uploadError.textContent = lastFileClientError || 'Silakan pilih atau seret berkas PDF terlebih dahulu.';
                    uploadError.classList.remove('d-none');
                }
                return;
            }
            if (uploadSpinner) {
                uploadSpinner.classList.remove('d-none');
            }
        });
    }

    // Paste button & code form
    var btnPaste = document.getElementById('btnPasteCode');
    var codeForm = document.getElementById('verifCodeForm');
    var codeError = document.getElementById('verifCodeError');
    var codeSpinner = document.getElementById('codeSpinner');

    if (btnPaste && codeInput) {
        btnPaste.addEventListener('click', function () {
            if (navigator.clipboard && navigator.clipboard.readText) {
                navigator.clipboard.readText().then(function (text) {
                    if (text) {
                        codeInput.value = text.trim();
                        codeInput.focus();
                    }
                }).catch(function () {
                    codeInput.focus();
                });
            } else {
                codeInput.focus();
            }
        });
    }

    if (codeForm && codeInput) {
        codeForm.addEventListener('submit', function (e) {
            if (!codeInput.value.trim()) {
                e.preventDefault();
                if (codeError) {
                    codeError.textContent = 'Masukkan kode verifikasi atau kode dokumen terlebih dahulu.';
                    codeError.classList.remove('d-none');
                }
                codeInput.focus();
                return;
            }
            if (codeSpinner) {
                codeSpinner.classList.remove('d-none');
            }
        });
    }
});
</script>
