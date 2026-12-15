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
$isAdminDocRole = \App\Models\Document::isAdminRole($currentDocRole);
$canSubmitDocs = !$isAdminDocRole;
$docPageHeading = $isAdminDocRole ? 'Dokumen Jurusan TIK' : 'Dokumen Saya';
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

    <!-- Card Tabel & Paginasi Dokumen (Filter di dalam card Semua Dokumen Terdaftar) -->
    <div class="dashboard-table-card document-list-card">
        <div class="dashboard-table-header document-table-header">
            <div class="d-flex align-items-center flex-wrap gap-2">
                <h2 class="section-card-title mb-0">Semua Dokumen Terdaftar</h2>
                <?php if (($activeFilters['q'] ?? '') !== ''): ?>
                    <a href="<?= e($clearSearchUrl) ?>" class="doc-search-chip" title="Hapus kata kunci pencarian">
                        <span>Pencarian: &ldquo;<?= e($activeFilters['q']) ?>&rdquo;</span>
                        <i class="fa-solid fa-xmark" aria-hidden="true"></i>
                    </a>
                <?php endif; ?>
            </div>
        </div>

        <!-- Bar Filter Status, Kategori, Datepicker Kalender (61:8304), & Reset -->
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
                        <?= $dateFromDisplay !== '' ? e($dateFromDisplay) : 'DD-MM-YYYY' ?>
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
                        <?= $dateToDisplay !== '' ? e($dateToDisplay) : 'DD-MM-YYYY' ?>
                    </span>
                    <i class="fa-regular fa-calendar mhs-datepicker-icon" aria-hidden="true"></i>
                </button>
                <div class="mhs-datepicker-popover d-none" data-dp-popover role="dialog" aria-label="Pilih tanggal akhir"></div>
            </div>

            <div class="doc-filter-actions">
                <?php partial('filter-result-badge', [
                    'hasFilter' => !empty($hasFilters),
                    'total'     => (int) ($pag['total'] ?? count($documents ?? [])),
                    'unit'      => 'berkas',
                ]); ?>
                <?php if (!empty($hasFilters)): ?>
                    <a href="<?= e($resetUrl) ?>" class="btn-doc-filter-reset">Atur Ulang</a>
                <?php endif; ?>
            </div>
        </form>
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
                        $isCompletedRow = ($docStatusUpper === 'SELESAI' && !$isAdminDocRole);
                        $trackingHref = '/pelacakan/detail?id=' . rawurlencode($docId);
                        $previewHref = '/dokumen/pratinjau?id=' . rawurlencode($docId);
                        $downloadHref = '/dokumen/unduh?id=' . rawurlencode($docId);
                        $actionLabel = (string) ($doc['action_label'] ?? 'Lihat');
                        $actionUrl = (string) ($doc['action_url'] ?? $trackingHref);
                    ?>
                        <article class="mob-doc-item">
                            <div class="mob-doc-item-top">
                                <span class="mob-doc-code font-mono"><?= e($docId) ?></span>
                                <?php partial('status-badge', ['status' => $doc['display_status'] ?? $doc['status']]); ?>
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
                                <?php if ($isCompletedRow):
                                    $isDocOwner = \App\Models\Document::isOwnerUser($doc, \App\Helpers\Auth::user());
                                ?>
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
                                            data-can-download="<?= $isDocOwner ? '1' : '0' ?>"
                                        >
                                            <i class="fa-regular fa-eye" aria-hidden="true"></i> Pratinjau
                                        </button>
                                        <?php if ($isDocOwner): ?>
                                            <a href="<?= e($downloadHref) ?>" class="mob-doc-action-btn">
                                                <i class="fa-solid fa-download" aria-hidden="true"></i> Unduh
                                            </a>
                                        <?php endif; ?>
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
        <?php if (empty($documents)): ?>
            <div class="d-none d-md-flex empty-state-slot">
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
            </div>
        <?php else: ?>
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
                        <?php foreach ($documents as $doc):
                            $docId = (string) ($doc['id'] ?? '');
                            $docStatusUpper = strtoupper((string) ($doc['status'] ?? ''));
                            $isCompletedRow = ($docStatusUpper === 'SELESAI' && !$isAdminDocRole);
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
                                    <?php partial('status-badge', ['status' => $doc['display_status'] ?? $doc['status']]); ?>
                                </td>

                                <td class="text-center">
                                    <?php if ($isCompletedRow):
                                        $isDocOwnerDesktop = \App\Models\Document::isOwnerUser($doc, \App\Helpers\Auth::user());
                                    ?>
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
                                                data-can-download="<?= $isDocOwnerDesktop ? '1' : '0' ?>"
                                                title="Pratinjau dokumen PDF selesai <?= e($doc['title']) ?>"
                                            >
                                                <i class="fa-regular fa-eye" aria-hidden="true"></i>
                                                <span>Pratinjau</span>
                                            </button>
                                            <?php if ($isDocOwnerDesktop): ?>
                                                <a href="<?= e($downloadHref) ?>" class="btn-table-action" title="Unduh dokumen final <?= e($doc['title']) ?>">
                                                    Unduh
                                                </a>
                                            <?php endif; ?>
                                        </div>
                                    <?php else: ?>
                                        <a href="<?= e($actionUrl) ?>" class="btn-table-action">
                                            <?= e($actionLabel) ?>
                                        </a>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>

        <?php partial('table-pagination', [
            'pagination'  => $pag,
            'basePath'    => '/dokumen',
            'queryParams' => $preservedParams,
            'selectId'    => 'documentPerPage',
            'ariaLabel'   => 'Navigasi halaman dokumen',
        ]); ?>
    </div>
</div>

<?php partial('document-preview-modal'); ?>
