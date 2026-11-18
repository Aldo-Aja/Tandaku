<?php
$pag = $pagination ?? [
    'total'       => count($documents ?? []),
    'total_all'   => count($documents ?? []),
    'per_page'    => 10,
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
        'per_page' => (int) ($pag['per_page'] ?? 10),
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

$nextSort = ($pag['sort'] ?? 'desc') === 'asc' ? 'desc' : 'asc';
$sortUrl = $buildDocumentUrl(['sort' => $nextSort, 'page' => 1]);
$resetUrl = ((int) ($pag['per_page'] ?? 10) !== 10)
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
?>
<div class="document-page">
    <!-- Header Halaman Dokumen (Figma 241:498 / 241:756 / 260:1566) -->
    <div class="page-header-strip d-flex flex-column flex-md-row justify-content-between align-items-md-end gap-3 mb-4">
        <div>
            <span class="page-eyebrow">REPOSITORI DOKUMEN DIGITAL</span>
            <h1 class="page-title mb-1"><?= e($docPageHeading) ?></h1>
            <p class="page-subtitle mb-0"><?= e($userName ?? 'Pengguna') ?> | Jurusan Teknik Informatika &amp; Komputer PNJ</p>
        </div>

        <?php if ($canSubmitDocs): ?>
        <div class="d-flex align-items-center flex-wrap gap-2">
            <a href="/ajukan" class="btn-doc-header-action" title="Katalog Template Surat">
                <img src="/assets/images/icon_ajukan.svg" alt="" width="16" height="18" class="btn-doc-header-icon">
                <span>Ajukan TTD</span>
            </a>
            <a href="/minta" class="btn-doc-header-action" title="Unggah dan Minta Tanda Tangan Mandiri">
                <img src="/assets/images/icon_meminta.svg" alt="" width="22" height="16" class="btn-doc-header-icon">
                <span>Minta TTD</span>
            </a>
        </div>
        <?php endif; ?>
    </div>

    <!-- Card Tabel Semua Dokumen Terdaftar -->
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

        <!-- Bar Filter Status, Kategori, Rentang Tanggal, & Reset -->
        <form method="get" action="/dokumen" class="document-filter-bar" aria-label="Filter daftar dokumen">
            <input type="hidden" name="sort" value="<?= e((string) ($pag['sort'] ?? 'desc')) ?>">
            <input type="hidden" name="per_page" value="<?= (int) ($pag['per_page'] ?? 10) ?>">
            <?php if (($activeFilters['q'] ?? '') !== ''): ?>
                <input type="hidden" name="q" value="<?= e($activeFilters['q']) ?>">
            <?php endif; ?>

            <div class="doc-filter-group">
                <label for="filterStatus" class="doc-filter-label">STATUS</label>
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

            <div class="doc-filter-group">
                <label for="filterDateFrom" class="doc-filter-label">Dari Tanggal</label>
                <input
                    type="date"
                    name="date_from"
                    id="filterDateFrom"
                    class="doc-filter-date"
                    value="<?= e($activeFilters['date_from'] ?? '') ?>"
                    onchange="this.form.submit()"
                >
            </div>

            <div class="doc-filter-group">
                <label for="filterDateTo" class="doc-filter-label">Sampai Tanggal</label>
                <input
                    type="date"
                    name="date_to"
                    id="filterDateTo"
                    class="doc-filter-date"
                    value="<?= e($activeFilters['date_to'] ?? '') ?>"
                    onchange="this.form.submit()"
                >
            </div>

            <div class="doc-filter-actions">
                <a href="<?= e($resetUrl) ?>" class="btn-doc-filter-reset">Reset</a>
            </div>
        </form>

        <div class="table-responsive document-table-responsive">
            <table class="table document-table <?= $isTableFilled ? 'is-table-filled' : '' ?> mb-0 align-middle">
                <thead>
                    <tr>
                        <th scope="col" style="width: 32%;">DOKUMEN</th>
                        <th scope="col" style="width: 14%;" aria-sort="<?= ($pag['sort'] ?? 'desc') === 'asc' ? 'ascending' : 'descending' ?>">
                            <a href="<?= e($sortUrl) ?>" class="table-sort-trigger" title="Urutkan berdasarkan tanggal pengajuan">
                                <span>DIAJUKAN PADA</span>
                                <i class="fa-solid fa-chevron-down table-sort-icon <?= ($pag['sort'] ?? 'desc') === 'asc' ? 'is-asc' : '' ?>" aria-hidden="true"></i>
                            </a>
                        </th>
                        <th scope="col" style="width: 26%;">TAHAP SAAT INI</th>
                        <th scope="col" class="text-center" style="width: 15%;">STATUS</th>
                        <th scope="col" class="text-center" style="width: 13%;">AKSI</th>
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
                                    'title'      => 'Belum Ada File',
                                    'subtitle'   => $emptySubtitle,
                                    'resetUrl'   => !empty($hasFilters) ? $resetUrl : '',
                                    'resetLabel' => 'Reset Filter',
                                ]);
                                ?>
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($documents as $doc): ?>
                            <tr>
                                <td>
                                    <a href="/pelacakan/detail?id=<?= e(rawurlencode($doc['id'])) ?>" class="doc-title doc-title-link">
                                        <?= e($doc['title']) ?>
                                    </a>
                                    <div class="doc-meta font-mono">
                                        <?= e($doc['id']) ?> | <?= e($doc['version']) ?>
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
                                    <a href="<?= e($doc['action_url']) ?>" class="btn-table-action">
                                        <?= e($doc['action_label']) ?>
                                    </a>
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
