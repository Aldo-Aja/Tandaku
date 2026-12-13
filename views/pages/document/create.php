<?php
// Halaman ajukan tanda tangan / meminta tanda tangan dokumen (Figma 61:2788)
$extraStyles = $extraStyles ?? ['/assets/css/mahasiswa-submission-revision.css'];
$extraScripts = $extraScripts ?? ['/assets/js/mahasiswa-submission-revision.js'];

$prefilledTitle = is_string($_GET['title'] ?? null) ? trim($_GET['title']) : '';
$initialTitle = isset($oldTitle) && is_string($oldTitle) && $oldTitle !== '' ? $oldTitle : $prefilledTitle;

$categoryOptions = isset($categories) && is_array($categories) && !empty($categories)
    ? $categories
    : [
        'Administrasi Akademik',
        'Kerjasama & Magang',
        'Akademik / Tugas Akhir',
        'Kegiatan & Lomba',
        'Kemahasiswaan',
        'Penelitian',
    ];
$selectedCategory = isset($oldCategory) && is_string($oldCategory) && in_array($oldCategory, $categoryOptions, true)
    ? $oldCategory
    : 'Administrasi Akademik';

$flowModeOptions = isset($flowModes) && is_array($flowModes) && !empty($flowModes)
    ? $flowModes
    : [
        'berjenjang' => 'Berjenjang (Sekuensial)',
    ];
$selectedFlowMode = isset($oldFlowMode) && is_string($oldFlowMode) && array_key_exists($oldFlowMode, $flowModeOptions)
    ? $oldFlowMode
    : 'berjenjang';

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

$formatSignerBadge = static function (array $signer): string {
    $estLabel = (string) ($signer['estimate_label'] ?? '± 3,0 Hari');
    $samples = (int) ($signer['sample_count'] ?? 0);
    $source = (string) ($signer['estimate_source'] ?? 'default_sla');
    if ($source === 'dosen_manual') {
        $basis = trim((string) ($signer['estimate_basis'] ?? ''));
        return $basis !== '' ? "Estimasi {$estLabel} | {$basis}" : "Estimasi {$estLabel} | Diatur Penandatangan";
    }
    if ($samples >= 1 && $source === 'user_history') {
        return "Estimasi {$estLabel} | Histori {$samples} berkas";
    }
    if ($samples >= 1 && $source === 'stage_history') {
        return "Estimasi {$estLabel} | Histori tahap ({$samples} berkas)";
    }
    return "Estimasi {$estLabel} | SLA Prodi";
};

$renderSignerOptions = static function (string $selectedId = '') use ($signersList, $formatSignerBadge): void {
    foreach ($signersList as $signer) {
        $sid = (string) ($signer['id'] ?? '');
        $roleLabel = (string) ($signer['stage'] ?? $signer['role'] ?? 'Dosen');
        $estLabel = (string) ($signer['estimate_label'] ?? '± 3,0 Hari');
        $estHours = (string) ($signer['estimate_hours'] ?? '72');
        $estShort = (string) ($signer['estimate_short'] ?? '~3,0h');
        $sampleCount = (int) ($signer['sample_count'] ?? 0);
        $estBasis = (string) ($signer['estimate_basis'] ?? 'Standar SLA prodi (3 Hari)');
        $estSource = (string) ($signer['estimate_source'] ?? 'default_sla');
        $badgeText = $formatSignerBadge($signer);
        ?>
        <option
            value="<?= e($sid) ?>"
            data-signer-name="<?= e((string) ($signer['name'] ?? '')) ?>"
            data-signer-role="<?= e($roleLabel) ?>"
            data-estimate-hours="<?= e($estHours) ?>"
            data-estimate-label="<?= e($estLabel) ?>"
            data-estimate-short="<?= e($estShort) ?>"
            data-sample-count="<?= $sampleCount ?>"
            data-estimate-basis="<?= e($estBasis) ?>"
            data-estimate-source="<?= e($estSource) ?>"
            data-badge-text="<?= e($badgeText) ?>"
            <?= $selectedId !== '' && $selectedId === $sid ? 'selected' : '' ?>
        >
            <?= e((string) ($signer['name'] ?? '')) ?> (<?= e($roleLabel) ?> | Estimasi <?= e($estLabel) ?>)
        </option>
        <?php
    }
};

$signerLookupById = [];
foreach ($signersList as $signerEntry) {
    $signerLookupById[(string) ($signerEntry['id'] ?? '')] = $signerEntry;
}

$renderSignerStep = static function (
    ?int $idx,
    string $selectedIdStr = '',
    bool $isSingle = false
) use ($stepLabels, $signerLookupById, $formatSignerBadge, $renderSignerOptions): void {
    $isTemplate = ($idx === null);
    $stepNum = $isTemplate ? '' : (string) ($idx + 1);
    $stepLabel = $isTemplate ? '' : ($stepLabels[$idx] ?? ('Urutan Ke-' . ($idx + 1)));
    $selectId = $isTemplate ? '' : ('signerSelect' . ($idx + 1));
    $selectedBadgeText = (!$isTemplate && $selectedIdStr !== '' && isset($signerLookupById[$selectedIdStr]))
        ? $formatSignerBadge($signerLookupById[$selectedIdStr])
        : '';
    $hideRemove = !$isTemplate && $idx === 0;
    ?>
    <div class="signer-step-item<?= (!$isTemplate && $isSingle) ? ' is-single-step' : '' ?>" data-step="<?= e($stepNum) ?>">
        <div class="signer-step-badge-wrapper">
            <div class="signer-step-header-left">
                <button
                    type="button"
                    class="signer-drag-handle"
                    aria-label="<?= $isTemplate ? 'Seret untuk mengubah urutan' : e('Seret untuk mengubah urutan ' . $stepLabel) ?>"
                    aria-disabled="<?= (!$isTemplate && $isSingle) ? 'true' : 'false' ?>"
                    title="Seret untuk mengubah urutan (atau gunakan Panah Atas/Bawah)"
                >
                    <svg class="signer-drag-handle-icon" width="12" height="16" viewBox="0 0 12 16" fill="currentColor" aria-hidden="true">
                        <circle cx="3.5" cy="3" r="1.35"/>
                        <circle cx="8.5" cy="3" r="1.35"/>
                        <circle cx="3.5" cy="8" r="1.35"/>
                        <circle cx="8.5" cy="8" r="1.35"/>
                        <circle cx="3.5" cy="13" r="1.35"/>
                        <circle cx="8.5" cy="13" r="1.35"/>
                    </svg>
                </button>
                <span class="signer-order-pill"><?= e($stepLabel) ?></span>
            </div>
            <button
                type="button"
                class="btn-remove-step<?= $hideRemove ? ' d-none' : '' ?>"
                aria-label="<?= $isTemplate ? 'Hapus urutan ini' : e('Hapus ' . $stepLabel) ?>"
                title="Hapus urutan ini"
            >
                <i class="fa-solid fa-xmark" aria-hidden="true"></i>
            </button>
        </div>
        <div class="signer-select-wrapper">
            <label<?= $selectId !== '' ? ' for="' . e($selectId) . '"' : '' ?> class="visually-hidden">
                <?= $isTemplate ? '' : e('Pilih penandatangan ' . $stepLabel) ?>
            </label>
            <select
                name="signers[]"
                <?= $selectId !== '' ? 'id="' . e($selectId) . '"' : '' ?>
                class="form-select signer-dropdown-select <?= $selectedIdStr === '' ? 'is-placeholder' : '' ?>"
                aria-describedby="signerError"
                required
            >
                <option value="" disabled <?= $selectedIdStr === '' ? 'selected' : '' ?>>Pilih dosen untuk ditanda tangani</option>
                <?php $renderSignerOptions($selectedIdStr); ?>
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
        <div class="signer-estimate-badge <?= $selectedBadgeText === '' ? 'd-none' : '' ?>" aria-live="polite">
            <i class="fa-regular fa-clock signer-estimate-icon" aria-hidden="true"></i>
            <span class="signer-estimate-badge-text"><?= e($selectedBadgeText) ?></span>
        </div>
    </div>
    <?php
};
?>
<div class="submission-page">
    <!-- Header Halaman (Figma 61:2791) -->
    <div class="submission-page-header page-header-with-search mb-4">
        <div>
            <span class="page-eyebrow submission-eyebrow">Pengajuan dokumen PDF DAN TENTUKAN URUTAN PENANDA TANGAN</span>
            <h1 class="page-title submission-main-title mb-1">Meminta Dokumen</h1>
            <p class="page-subtitle mb-0"><?= e($userName ?? 'Pengguna') ?> | Jurusan Teknik Informatika &amp; Komputer PNJ</p>
        </div>
        <?php partial('header-search', ['searchAction' => $searchAction ?? '/dokumen']); ?>
    </div>

    <form
        action="/ajukan"
        method="POST"
        enctype="multipart/form-data"
        id="submissionForm"
        data-max-bytes="<?= (int) $uploadLimitBytes ?>"
        data-max-label="<?= e($uploadLimitLabel) ?>"
        data-max-signers="<?= (int) $maxSignersCount ?>"
        novalidate
    >
        <?= \App\Helpers\Csrf::field() ?>

        <div class="submission-grid">
            <!-- Kolom Kiri: 1. Berkas & Informasi Dokumen -->
            <section class="submission-card-box submission-document-card" aria-labelledby="headingBerkasDokumen">
                <h2 class="submission-section-heading" id="headingBerkasDokumen">1. Berkas &amp; Informasi Dokumen</h2>

                <!-- Input Judul Dokumen -->
                <div class="submission-field-group mb-3">
                    <div class="d-flex justify-content-between align-items-center mb-1">
                        <label for="docTitle" class="submission-field-label mb-0">Judul Dokumen</label>
                        <small id="docTitleCounter" class="text-muted font-mono" style="font-size: 12px;"><?= mb_strlen((string) $initialTitle, 'UTF-8') ?>/200 karakter</small>
                    </div>
                    <input
                        type="text"
                        name="title"
                        id="docTitle"
                        class="form-control submission-text-input"
                        placeholder="Contoh: Surat Pengantar Magang Industri TIK"
                        value="<?= e($initialTitle) ?>"
                        aria-describedby="docTitleCounter docTitleError"
                        required
                    >
                    <div id="docTitleError" class="submission-field-error d-none" role="alert"></div>
                </div>

                <!-- Kategori & Mode Alur -->
                <div class="submission-meta-grid mb-3">
                    <div class="submission-field-group">
                        <label for="docCategory" class="submission-field-label submission-meta-label">Kategori</label>
                        <div class="submission-select-wrap">
                            <select name="category" id="docCategory" class="form-select submission-select-input">
                                <?php foreach ($categoryOptions as $catOption): ?>
                                    <option value="<?= e($catOption) ?>" <?= $selectedCategory === $catOption ? 'selected' : '' ?>>
                                        <?= e($catOption) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <img
                                src="/assets/images/icon_chevron_down.svg"
                                alt=""
                                width="18.6382"
                                height="9.93172"
                                class="submission-select-chevron"
                                aria-hidden="true"
                            >
                        </div>
                        <div id="customCategoryWrap" class="mt-2 <?= $selectedCategory === 'Lainnya' ? '' : 'd-none' ?>">
                            <label for="docCategoryCustom" class="visually-hidden">Masukkan kategori dokumen lainnya</label>
                            <input
                                type="text"
                                name="category_custom"
                                id="docCategoryCustom"
                                class="form-control submission-text-input"
                                maxlength="80"
                                placeholder="Ketik kategori dokumen Anda..."
                                value="<?= e(is_string($oldCategoryCustom ?? null) ? $oldCategoryCustom : '') ?>"
                            >
                        </div>
                        <script>
                        (function () {
                            var sel = document.getElementById('docCategory');
                            var wrap = document.getElementById('customCategoryWrap');
                            var inp = document.getElementById('docCategoryCustom');
                            if (!sel || !wrap || !inp) return;
                            function toggleCustomCat() {
                                var isOther = sel.value === 'Lainnya';
                                wrap.classList.toggle('d-none', !isOther);
                                inp.required = isOther;
                                if (isOther) inp.focus();
                            }
                            sel.addEventListener('change', toggleCustomCat);
                        })();
                        </script>
                    </div>

                    <div class="submission-field-group">
                        <label for="docFlowMode" class="submission-field-label submission-meta-label">Mode Alur</label>
                        <div class="submission-select-wrap">
                            <select name="flow_mode" id="docFlowMode" class="form-select submission-select-input">
                                <?php foreach ($flowModeOptions as $modeKey => $modeLabel): ?>
                                    <option value="<?= e($modeKey) ?>" <?= $selectedFlowMode === $modeKey ? 'selected' : '' ?>>
                                        <?= e($modeLabel) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <img
                                src="/assets/images/icon_chevron_down.svg"
                                alt=""
                                width="18.6382"
                                height="9.93172"
                                class="submission-select-chevron"
                                aria-hidden="true"
                            >
                        </div>
                    </div>
                </div>

                <!-- Upload & Pratinjau Dokumen -->
                <div class="submission-upload-group">
                    <label for="documentFileInput" class="submission-field-label">Unggah Dokumen</label>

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

                    <!-- State 1: Dropzone Kosong Awal -->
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
                        <span class="submission-upload-hint">Klik atau seret berkas PDF ke sini | Maksimal <?= e($uploadLimitLabel) ?></span>
                        <span class="submission-upload-badge">Format Wajib: PDF (%PDF-)</span>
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

                        <iframe id="pdfReviewIframe" class="submission-pdf-viewer-frame" src="about:blank" title="Pratinjau Tinjauan Dokumen PDF"></iframe>

                        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mt-2 pt-2 border-top">
                            <span class="submission-review-status-text">
                                <i class="fa-solid fa-circle-check text-success me-1" aria-hidden="true"></i>
                                Berkas siap diajukan | Tinjau sebelum mengirim.
                            </span>
                            <span class="badge bg-success-soft border small font-mono flex-shrink-0">
                                Mode Tinjauan Aktif
                            </span>
                        </div>
                    </div>

                    <div id="fileUploadError" class="submission-field-error mt-2 d-none" role="alert"></div>

                    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mt-3 px-1">
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" value="1" id="autoCompressPdf" name="auto_compress">
                            <label class="form-check-label small text-muted" for="autoCompressPdf">
                                Kompres ukuran PDF otomatis saat diunggah
                            </label>
                        </div>
                    </div>
                </div>
            </section>

            <!-- Kolom Kanan: 2. Informasi Penanda tangan -->
            <section class="submission-card-box submission-signer-card" aria-labelledby="headingPenandaTangan">
                <h2 class="submission-section-heading" id="headingPenandaTangan">2. Informasi Penanda tangan</h2>

                <!-- Frame Wrapper Langkah Penandatangan -->
                <div class="signer-steps-frame" id="signerStepsContainer">
                    <?php
                    $isSingleInitial = count($initialSigners) <= 1;
                    foreach ($initialSigners as $idx => $selectedSignerId) {
                        $selectedIdStr = is_scalar($selectedSignerId) ? (string) $selectedSignerId : '';
                        $renderSignerStep($idx, $selectedIdStr, $isSingleInitial);
                    }
                    ?>
                </div>

                <div id="signerError" class="submission-field-error mb-3 d-none" role="alert"></div>

                <!-- Tombol Tambah Penandatangan (+) -->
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
                        width="16"
                        height="16"
                        class="btn-add-signer-icon"
                        aria-hidden="true"
                    >
                    <span>Tambah Urutan Penandatangan</span>
                </button>

                <!-- Info Batas Maksimal Penandatangan -->
                <div
                    id="maxSignerNotice"
                    class="submission-max-signer-notice <?= count($initialSigners) >= $maxSignersCount ? '' : 'd-none' ?>"
                >
                    <i class="fa-solid fa-circle-info me-1" aria-hidden="true"></i>
                    Batas maksimal <?= (int) $maxSignersCount ?> penandatangan telah tercapai.
                </div>

                <!-- Ringkasan Estimasi Total Waktu TTD Live -->
                <div class="signer-total-estimate-box" id="signerTotalEstimateBox" aria-live="polite">
                    <div class="signer-total-estimate-top">
                        <span class="signer-total-estimate-title">
                            <i class="fa-regular fa-clock me-1" aria-hidden="true"></i>
                            Estimasi Total Waktu TTD
                        </span>
                        <span class="signer-total-mode-pill" id="signerTotalEstimateModePill">
                            <?= e($flowModeOptions[$selectedFlowMode] ?? 'Berjenjang (Sekuensial)') ?>
                        </span>
                    </div>
                    <div class="signer-total-estimate-value font-mono" id="signerTotalEstimateValue">
                        Belum ada penandatangan dipilih
                    </div>
                    <div class="signer-total-estimate-note" id="signerTotalEstimateNote">
                        Pilih dosen penandatangan untuk melihat perkiraan waktu selesai.
                    </div>
                </div>

                <!-- Garis Pemisah -->
                <div class="signer-divider-line" aria-hidden="true"></div>

                <!-- Tombol Kirim Pengesahan -->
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
    <?php $renderSignerStep(null); ?>
</template>
