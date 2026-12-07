<?php
$extraStyles = array_values(array_unique(array_merge(
    is_array($extraStyles ?? null) ? $extraStyles : [],
    ['/assets/css/mahasiswa-dashboard-docs.css']
)));
$extraScripts = array_values(array_unique(array_merge(
    is_array($extraScripts ?? null) ? $extraScripts : [],
    ['/assets/vendor/pdfjs/pdf.min.js', '/assets/js/mahasiswa-dashboard-docs.js']
)));

$pag = $pagination ?? [
    'total'       => count($documents ?? []),
    'total_all'   => count($documents ?? []),
    'per_page'    => 5,
    'per_options' => [5, 10, 25, 50],
    'page'        => 1,
    'total_pages' => 1,
    'from'        => !empty($documents) ? 1 : 0,
    'to'          => count($documents ?? []),
    'sort'        => 'desc',
];

$activeFilters = $filters ?? [
    'status'    => '',
    'category'  => '',
    'date_from' => '',
    'date_to'   => '',
    'q'         => '',
];

$preservedParams = array_filter([
    'status'    => $activeFilters['status'] ?? '',
    'category'  => $activeFilters['category'] ?? '',
    'date_from' => $activeFilters['date_from'] ?? '',
    'date_to'   => $activeFilters['date_to'] ?? '',
    'q'         => $activeFilters['q'] ?? '',
], static fn($val): bool => $val !== '');

$buildDocumentUrl = static function (array $overrides) use ($pag, $preservedParams): string {
    $params = array_merge($preservedParams, [
        'page'     => (int) ($pag['page'] ?? 1),
        'per_page' => (int) ($pag['per_page'] ?? 5),
        'sort'     => (string) ($pag['sort'] ?? 'desc'),
    ], $overrides);

    $clean = [];
    foreach ($params as $k => $v) {
        if ($v !== '' && $v !== null) {
            $clean[$k] = $v;
        }
    }

    return '/dokumen?' . http_build_query($clean);
};

$formatIsoToDisplay = static function (string $iso): string {
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $iso)) {
        return '';
    }
    $dt = \DateTimeImmutable::createFromFormat('!Y-m-d', $iso);
    return ($dt && $dt->format('Y-m-d') === $iso) ? $dt->format('d-m-Y') : '';
};

$nextSort = ($pag['sort'] ?? 'desc') === 'asc' ? 'desc' : 'asc';
$sortUrl = $buildDocumentUrl(['sort' => $nextSort, 'page' => 1]);
$resetUrl = ((int) ($pag['per_page'] ?? 5) !== 5)
    ? '/dokumen?' . http_build_query(['per_page' => (int) $pag['per_page']])
    : '/dokumen';

$clearSearchUrl = $buildDocumentUrl(['q' => '', 'page' => 1]);
$isTableFilled = count($documents ?? []) >= 8;

$currentDocRole = $userRole ?? 'mahasiswa';
$canSubmitDocs = ($currentDocRole !== 'admin_jurusan');
$docPageHeading = ($currentDocRole === 'admin_jurusan') ? 'Dokumen Jurusan TIK' : 'Dokumen Saya';
$statusOptions = [
    'MENUNGGU TTD' => 'Menunggu TTD',
    'PERLU REVISI' => 'Perlu Revisi',
    'DIPROSES'     => 'Diproses',
    'SELESAI'      => 'Selesai',
];

$dateFromDisplay = $formatIsoToDisplay((string) ($activeFilters['date_from'] ?? ''));
$dateToDisplay = $formatIsoToDisplay((string) ($activeFilters['date_to'] ?? ''));
?>
<div class="document-page">
    <!-- Header Halaman Dokumen (Figma 61:2418) -->
    <div class="page-header-strip d-flex flex-column flex-md-row justify-content-between align-items-md-start gap-3 mb-4">
        <div>
            <span class="page-eyebrow">REPOSITORI DOKUMEN DIGITAL</span>
            <h1 class="page-title mb-1"><?= e($docPageHeading) ?></h1>
            <p class="page-subtitle mb-0"><?= e($userName ?? 'Pengguna') ?> | Jurusan Teknik Informatika &amp; Komputer PNJ</p>
        </div>

        <?php if ($canSubmitDocs): ?>
        <div class="page-header-actions d-flex align-items-center flex-wrap gap-2">
            <?php partial('header-search', ['searchAction' => $searchAction ?? '/dokumen']); ?>
            <a href="/ajukan" class="btn-doc-header-action" title="Katalog Template Surat">
                <img src="/assets/images/icon_ajukan.svg" alt="" width="16" height="18" class="btn-doc-header-icon" aria-hidden="true">
                <span>Ajukan TTD</span>
            </a>
            <a href="/minta" class="btn-doc-header-action" title="Unggah dan Minta Tanda Tangan Mandiri">
                <img src="/assets/images/icon_meminta.svg" alt="" width="22" height="16" class="btn-doc-header-icon" aria-hidden="true">
                <span>Minta TTD</span>
            </a>
        </div>
        <?php else: ?>
        <div class="page-header-actions d-flex align-items-center flex-wrap gap-2">
            <?php partial('header-search', ['searchAction' => $searchAction ?? '/dokumen']); ?>
        </div>
        <?php endif; ?>
    </div>

    <!-- Bar Filter Status, Kategori, Datepicker Kalender (61:8304), & Reset langsung di bawah garis header (Figma 61:2418) -->
    <form method="get" action="/dokumen" class="document-filter-bar mhs-doc-filter-bar" aria-label="Filter daftar dokumen">
        <input type="hidden" name="sort" value="<?= e((string) ($pag['sort'] ?? 'desc')) ?>">
        <input type="hidden" name="per_page" value="<?= (int) ($pag['per_page'] ?? 5) ?>">
        <?php if (($activeFilters['q'] ?? '') !== ''): ?>
            <input type="hidden" name="q" value="<?= e($activeFilters['q']) ?>">
        <?php endif; ?>

        <div class="doc-filter-group">
            <label for="filterStatus" class="doc-filter-label">Status</label>
            <select name="status" id="filterStatus" class="doc-filter-select" onchange="this.form.submit()">
                <option value="">Semua Status</option>
                <?php foreach ($statusOptions as $val => $label): ?>
                    <option value="<?= e($val) ?>" <?= ($activeFilters['status'] ?? '') === $val ? 'selected' : '' ?>>
                        <?= e($label) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="doc-filter-group">
            <label for="filterCategory" class="doc-filter-label">Kategori</label>
            <select name="category" id="filterCategory" class="doc-filter-select doc-filter-select-wide" onchange="this.form.submit()">
                <option value="">Semua Kategori</option>
                <?php foreach ($categories ?? [] as $cat): ?>
                    <option value="<?= e($cat) ?>" <?= ($activeFilters['category'] ?? '') === $cat ? 'selected' : '' ?>>
                        <?= e($cat) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="doc-filter-group mhs-datepicker-wrap" data-mhs-datepicker>
            <label for="filterDateFromTrigger" class="doc-filter-label">Dari Tanggal</label>
            <input
                type="hidden"
                name="date_from"
                id="filterDateFrom"
                data-dp-input
                value="<?= e($activeFilters['date_from'] ?? '') ?>"
            >
            <button
                type="button"
                id="filterDateFromTrigger"
                class="mhs-datepicker-trigger"
                data-dp-trigger
                aria-haspopup="dialog"
                aria-expanded="false"
            >
                <span class="mhs-datepicker-value <?= $dateFromDisplay === '' ? 'is-placeholder' : '' ?>" data-dp-value>
                    <?= $dateFromDisplay !== '' ? e($dateFromDisplay) : 'dd/mm/yyyy' ?>
                </span>
                <i class="fa-regular fa-calendar mhs-datepicker-icon" aria-hidden="true"></i>
            </button>
            <div class="mhs-datepicker-popover d-none" data-dp-popover role="dialog" aria-label="Pilih tanggal awal"></div>
        </div>

        <div class="doc-filter-group mhs-datepicker-wrap" data-mhs-datepicker>
            <label for="filterDateToTrigger" class="doc-filter-label">Sampai Tanggal</label>
            <input
                type="hidden"
                name="date_to"
                id="filterDateTo"
                data-dp-input
                value="<?= e($activeFilters['date_to'] ?? '') ?>"
            >
            <button
                type="button"
                id="filterDateToTrigger"
                class="mhs-datepicker-trigger"
                data-dp-trigger
                aria-haspopup="dialog"
                aria-expanded="false"
            >
                <span class="mhs-datepicker-value <?= $dateToDisplay === '' ? 'is-placeholder' : '' ?>" data-dp-value>
                    <?= $dateToDisplay !== '' ? e($dateToDisplay) : 'dd/mm/yyyy' ?>
                </span>
                <i class="fa-regular fa-calendar mhs-datepicker-icon" aria-hidden="true"></i>
            </button>
            <div class="mhs-datepicker-popover d-none" data-dp-popover role="dialog" aria-label="Pilih tanggal akhir"></div>
        </div>

        <div class="doc-filter-actions">
            <a href="<?= e($resetUrl) ?>" class="btn-doc-filter-reset">Atur Ulang</a>
        </div>

        <?php if (($activeFilters['q'] ?? '') !== ''): ?>
            <div class="doc-filter-search-chip-wrap">
                <a href="<?= e($clearSearchUrl) ?>" class="doc-search-chip" title="Hapus kata kunci pencarian">
                    <span>Pencarian: &ldquo;<?= e($activeFilters['q']) ?>&rdquo;</span>
                    <i class="fa-solid fa-xmark" aria-hidden="true"></i>
                </a>
            </div>
        <?php endif; ?>
    </form>

    <!-- Card Tabel & Paginasi Dokumen (Figma 61:2476) -->
    <div class="dashboard-table-card document-list-card">
        <!-- Tampilan Kartu Khusus Mobile (d-md-none) -->
        <div class="d-md-none mob-doc-page-list">
            <?php if (empty($documents)): ?>
                <div class="mob-empty-box">
                    <?php
                    $emptySubtitleMob = !empty($hasFilters)
                        ? 'Tidak ada dokumen yang sesuai dengan filter atau pencarian saat ini.'
                        : '';
                    partial('empty-state', [
                        'title'      => 'Belum Ada Berkas',
                        'subtitle'   => $emptySubtitleMob,
                        'resetUrl'   => !empty($hasFilters) ? $resetUrl : '',
                        'resetLabel' => 'Atur Ulang Filter',
                    ]);
                    ?>
                </div>
            <?php else: ?>
                <div class="mob-doc-list">
                    <?php foreach ($documents as $doc):
                        $docId = (string) ($doc['id'] ?? '');
                        $docStatusUpper = strtoupper((string) ($doc['status'] ?? ''));
                        $isCompletedRow = ($docStatusUpper === 'SELESAI' && $currentDocRole !== 'admin_jurusan');
                        $trackingHref = '/pelacakan/detail?id=' . rawurlencode($docId);
                        $previewHref = '/dokumen/pratinjau?id=' . rawurlencode($docId);
                        $downloadHref = '/dokumen/unduh?id=' . rawurlencode($docId);
                        $actionLabel = (string) ($doc['action_label'] ?? 'Lihat');
                        $actionUrl = (string) ($doc['action_url'] ?? $trackingHref);
                    ?>
                        <article class="mob-doc-item">
                            <div class="mob-doc-item-top">
                                <span class="mob-doc-code font-mono"><?= e($docId) ?></span>
                                <?php partial('status-badge', ['status' => $doc['status']]); ?>
                            </div>
                            <a href="<?= e($trackingHref) ?>" class="mob-doc-title">
                                <?= e($doc['title']) ?>
                            </a>
                            <div class="mob-doc-meta-row">
                                <span><i class="fa-regular fa-user" aria-hidden="true"></i> <?= e($doc['stage']) ?> | <?= e($doc['signer']) ?></span>
                                <span class="font-mono"><i class="fa-regular fa-calendar" aria-hidden="true"></i> <?= e($doc['submitted_at']) ?></span>
                            </div>
                            <div class="mob-doc-item-foot">
                                <span class="mob-doc-ver font-mono"><?= e($doc['version']) ?></span>
                                <?php if ($isCompletedRow): ?>
                                    <div class="mob-doc-btn-group">
                                        <button
                                            type="button"
                                            class="mob-doc-action-btn is-primary btn-doc-preview-completed"
                                            data-doc-id="<?= e($docId) ?>"
                                            data-doc-title="<?= e($doc['title']) ?>"
                                            data-doc-version="<?= e($doc['version']) ?>"
                                            data-preview-url="<?= e($previewHref) ?>"
                                            data-download-url="<?= e($downloadHref) ?>"
                                            data-tracking-url="<?= e($trackingHref) ?>"
                                        >
                                            <i class="fa-regular fa-eye" aria-hidden="true"></i> Pratinjau
                                        </button>
                                        <a href="<?= e($downloadHref) ?>" class="mob-doc-action-btn">
                                            <i class="fa-solid fa-download" aria-hidden="true"></i> Unduh
                                        </a>
                                    </div>
                                <?php else: ?>
                                    <a href="<?= e($actionUrl) ?>" class="mob-doc-action-btn">
                                        <?= e($actionLabel) ?> <i class="fa-solid fa-chevron-right" aria-hidden="true"></i>
                                    </a>
                                <?php endif; ?>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>

        <!-- Tabel Desktop (100% Asli, d-none d-md-block) -->
        <div class="table-responsive document-table-responsive d-none d-md-block">
            <table class="table document-table <?= $isTableFilled ? 'is-table-filled' : '' ?> mb-0 align-middle">
                <caption class="visually-hidden">Semua Dokumen Terdaftar</caption>
                <thead>
                    <tr>
                        <th scope="col" style="width: 31%;">DOKUMEN</th>
                        <th scope="col" style="width: 14%;" aria-sort="<?= ($pag['sort'] ?? 'desc') === 'asc' ? 'ascending' : 'descending' ?>">
                            <a href="<?= e($sortUrl) ?>" class="table-sort-trigger" title="Urutkan berdasarkan tanggal pengajuan">
                                <span>DIAJUKAN PADA</span>
                                <i class="fa-solid fa-chevron-down table-sort-icon <?= ($pag['sort'] ?? 'desc') === 'asc' ? 'is-asc' : '' ?>" aria-hidden="true"></i>
                            </a>
                        </th>
                        <th scope="col" style="width: 24%;">TAHAP SAAT INI</th>
                        <th scope="col" class="text-center" style="width: 15%;">STATUS</th>
                        <th scope="col" class="text-center" style="width: 16%;">AKSI</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($documents)): ?>
                        <tr>
                            <td colspan="5" class="document-empty-cell">
                                <?php
                                $emptySubtitle = !empty($hasFilters)
                                    ? 'Tidak ada dokumen yang sesuai dengan filter atau pencarian saat ini.'
                                    : '';
                                partial('empty-state', [
                                    'title'      => 'Belum Ada Berkas',
                                    'subtitle'   => $emptySubtitle,
                                    'resetUrl'   => !empty($hasFilters) ? $resetUrl : '',
                                    'resetLabel' => 'Atur Ulang Filter',
                                ]);
                                ?>
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($documents as $doc):
                            $docId = (string) ($doc['id'] ?? '');
                            $docStatusUpper = strtoupper((string) ($doc['status'] ?? ''));
                            $isCompletedRow = ($docStatusUpper === 'SELESAI' && $currentDocRole !== 'admin_jurusan');
                            $trackingHref = '/pelacakan/detail?id=' . rawurlencode($docId);
                            $previewHref = '/dokumen/pratinjau?id=' . rawurlencode($docId);
                            $downloadHref = '/dokumen/unduh?id=' . rawurlencode($docId);
                            $actionLabel = (string) ($doc['action_label'] ?? 'Lihat');
                            $actionUrl = (string) ($doc['action_url'] ?? $trackingHref);
                        ?>
                            <tr>
                                <td>
                                    <a href="<?= e($trackingHref) ?>" class="doc-title doc-title-link">
                                        <?= e($doc['title']) ?>
                                    </a>
                                    <div class="doc-meta font-mono">
                                        <?= e($docId) ?> | <?= e($doc['version']) ?>
                                    </div>
                                </td>

                                <td class="doc-date font-mono">
                                    <?= e($doc['submitted_at']) ?>
                                </td>

                                <td>
                                    <div class="doc-stage">
                                        <span class="fw-semibold text-body"><?= e($doc['stage']) ?></span>
                                        <span class="text-muted ms-1">| <?= e($doc['signer']) ?></span>
                                    </div>
                                </td>

                                <td class="text-center">
                                    <?php partial('status-badge', ['status' => $doc['status']]); ?>
                                </td>

                                <td class="text-center">
                                    <?php if ($isCompletedRow): ?>
                                        <div class="doc-action-group">
                                            <button
                                                type="button"
                                                class="btn-table-action-preview btn-doc-preview-completed"
                                                data-doc-id="<?= e($docId) ?>"
                                                data-doc-title="<?= e($doc['title']) ?>"
                                                data-doc-version="<?= e($doc['version']) ?>"
                                                data-preview-url="<?= e($previewHref) ?>"
                                                data-download-url="<?= e($downloadHref) ?>"
                                                data-tracking-url="<?= e($trackingHref) ?>"
                                                title="Pratinjau dokumen PDF selesai <?= e($doc['title']) ?>"
                                            >
                                                <i class="fa-regular fa-eye" aria-hidden="true"></i>
                                                <span>Pratinjau</span>
                                            </button>
                                            <a href="<?= e($downloadHref) ?>" class="btn-table-action" title="Unduh dokumen final <?= e($doc['title']) ?>">
                                                Unduh
                                            </a>
                                        </div>
                                    <?php else: ?>
                                        <a href="<?= e($actionUrl) ?>" class="btn-table-action">
                                            <?= e($actionLabel) ?>
                                        </a>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <?php partial('table-pagination', [
            'pagination'  => $pag,
            'basePath'    => '/dokumen',
            'queryParams' => $preservedParams,
            'selectId'    => 'documentPerPage',
            'ariaLabel'   => 'Navigasi halaman dokumen',
        ]); ?>
    </div>
</div>

<!-- Modal Pratinjau Dokumen Pengajuan Selesai (Figma 61:3598) -->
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
                    <div class="mhs-download-popover-wrap">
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
                            aria-label="Pengaturan Unduh dan Gabung Dokumen"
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
