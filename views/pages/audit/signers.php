<?php
$extraStyles = $extraStyles ?? ['/assets/css/admin-monitoring.css'];
$extraScripts = $extraScripts ?? ['/assets/js/admin-monitoring.js'];

$superAdminView = !empty($isSuperAdmin);
$scopedProdi = is_string($prodiScope ?? null) ? trim((string) $prodiScope) : '';
$activeFilters = $filters ?? ['q' => '', 'prodi' => '', 'sort' => 'fastest'];

$pag = $pagination ?? [
    'total'       => 0,
    'per_page'    => 10,
    'per_options' => [5, 10, 25, 50],
    'page'        => 1,
    'total_pages' => 1,
    'from'        => 0,
    'to'          => 0,
    'sort'        => 'fastest',
];

$basePath = '/audit-trail/durasi-dosen';
$preservedParams = array_filter([
    'q'     => $activeFilters['q'] ?? '',
    'prodi' => ($superAdminView && $scopedProdi === '') ? ($activeFilters['prodi'] ?? '') : '',
    'sort'  => $activeFilters['sort'] ?? 'fastest',
], static fn($v): bool => $v !== '');

$resetUrl = ((int) ($pag['per_page'] ?? 10) !== 10)
    ? $basePath . '?' . http_build_query(['per_page' => (int) $pag['per_page']])
    : $basePath;

$clearSearchParams = array_filter(array_merge($preservedParams, [
    'q'        => '',
    'page'     => 1,
    'per_page' => (int) ($pag['per_page'] ?? 10),
]), static fn($v): bool => $v !== '' && $v !== null);
$clearSearchUrl = $basePath . (!empty($clearSearchParams) ? ('?' . http_build_query($clearSearchParams)) : '');

$sortOptions = [
    'fastest'   => 'Durasi Tercepat',
    'slowest'   => 'Durasi Terlama',
    'most_docs' => 'Berkas Terbanyak',
    'name_asc'  => 'Nama A-Z',
];
?>
<div class="audit-trail-page">
    <div class="dashboard-hero d-flex flex-wrap align-items-start justify-content-between gap-3 mb-4">
        <div>
            <a href="/dashboard" class="audit-back-link mb-2">
                <img src="/assets/images/icon_back_chevron.svg" alt="" width="7" height="12" aria-hidden="true">
                <span>Kembali ke Dasbor</span>
            </a>
            <h1 class="page-title mb-1">Rata-Rata Durasi TTD per Dosen</h1>
            <p class="page-subtitle mb-0">Pantau kecepatan penyelesaian tanda tangan berjenjang seluruh dosen penandatangan.</p>
        </div>
        <div class="d-flex align-items-center flex-wrap gap-2">
            <?php partial('header-search', [
                'searchAction'      => $searchAction ?? $basePath,
                'searchPlaceholder' => 'Cari nama dosen, prodi, atau jabatan...',
                'hiddenParams'      => [
                    'prodi'    => $preservedParams['prodi'] ?? '',
                    'sort'     => $activeFilters['sort'] ?? 'fastest',
                    'per_page' => (int) ($pag['per_page'] ?? 10),
                ],
            ]); ?>
            <?php if (!$superAdminView && $scopedProdi !== ''): ?>
                <span class="audit-prodi-scope-pill">
                    <i class="fa-solid fa-building-columns" aria-hidden="true"></i>
                    <span>Prodi: <?= e($scopedProdi) ?></span>
                </span>
            <?php endif; ?>
        </div>
    </div>

    <section class="card card-custom audit-panel-card audit-signer-card p-0 overflow-hidden" aria-labelledby="allSignersTitle">
        <div class="card-header bg-white border-0 py-3 px-4">
            <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
                <div class="d-flex align-items-center flex-wrap gap-2">
                    <h2 class="card-title-main mb-0" id="allSignersTitle">Semua Penandatangan Dosen</h2>
                    <?php if (($activeFilters['q'] ?? '') !== ''): ?>
                        <a href="<?= e($clearSearchUrl) ?>" class="doc-search-chip" title="Hapus kata kunci pencarian">
                            <span>Pencarian: &ldquo;<?= e($activeFilters['q']) ?>&rdquo;</span>
                            <i class="fa-solid fa-xmark" aria-hidden="true"></i>
                        </a>
                    <?php endif; ?>
                </div>
                <span class="admin-queue-count-pill font-mono">
                    <?= (int) ($pag['total'] ?? 0) ?> Dosen
                </span>
            </div>
        </div>

        <form method="get" action="<?= e($basePath) ?>" class="document-filter-bar admin-doc-filter-bar" data-admin-filter-form aria-label="Filter rata-rata durasi TTD per dosen">
            <input type="hidden" name="per_page" value="<?= (int) ($pag['per_page'] ?? 10) ?>">
            <?php if (($activeFilters['q'] ?? '') !== ''): ?>
                <input type="hidden" name="q" value="<?= e($activeFilters['q']) ?>">
            <?php endif; ?>

            <?php if ($superAdminView && $scopedProdi === ''): ?>
                <div class="doc-filter-group">
                    <label for="signerFilterProdi" class="doc-filter-label">Prodi</label>
                    <select name="prodi" id="signerFilterProdi" class="doc-filter-select doc-filter-select-wide" data-admin-filter-select>
                        <option value="">Semua Prodi</option>
                        <?php foreach ($prodiOptions ?? [] as $pOpt): ?>
                            <option value="<?= e($pOpt) ?>" <?= ($activeFilters['prodi'] ?? '') === $pOpt ? 'selected' : '' ?>>
                                <?= e($pOpt) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            <?php endif; ?>

            <div class="doc-filter-group">
                <label for="signerFilterSort" class="doc-filter-label">Urutkan</label>
                <select name="sort" id="signerFilterSort" class="doc-filter-select" data-admin-filter-select>
                    <?php foreach ($sortOptions as $sortVal => $sortLabel): ?>
                        <option value="<?= e($sortVal) ?>" <?= ($activeFilters['sort'] ?? 'fastest') === $sortVal ? 'selected' : '' ?>>
                            <?= e($sortLabel) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="doc-filter-actions">
                <?php
                $hasSignerBarFilter = (($activeFilters['q'] ?? '') !== '' || ($activeFilters['prodi'] ?? '') !== '' || (($activeFilters['sort'] ?? 'fastest') !== 'fastest'));
                partial('filter-result-badge', [
                    'hasFilter' => (($activeFilters['q'] ?? '') !== '' || ($activeFilters['prodi'] ?? '') !== ''),
                    'total'     => (int) ($pag['total'] ?? count($signerDurations ?? [])),
                    'unit'      => 'dosen',
                ]);
                ?>
                <?php if ($hasSignerBarFilter): ?>
                    <a href="<?= e($resetUrl) ?>" class="btn-doc-filter-reset">Atur Ulang</a>
                <?php endif; ?>
            </div>
        </form>

        <div class="card-body p-0">
            <?php if (empty($signerDurations)): ?>
                <div class="py-4">
                    <?php
                    $hasSignerFilter = (($activeFilters['q'] ?? '') !== '' || ($activeFilters['prodi'] ?? '') !== '');
                    partial('empty-state', [
                        'title'      => 'Belum Ada Data Penandatangan',
                        'subtitle'   => $hasSignerFilter
                            ? 'Tidak ada dosen penandatangan yang sesuai dengan filter saat ini.'
                            : 'Belum ada riwayat pengesahan selesai untuk menghitung rata-rata durasi TTD per dosen.',
                        'resetUrl'   => $hasSignerFilter ? $resetUrl : '',
                        'resetLabel' => 'Atur Ulang Filter',
                    ]);
                    ?>
                </div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table audit-signer-table mb-0 align-middle">
                        <thead>
                            <tr>
                                <th scope="col" style="width: 34%;">DOSEN</th>
                                <th scope="col" style="width: 30%;">PRODI / JABATAN</th>
                                <th scope="col" class="text-center" style="width: 16%;">BERKAS DISAHKAN</th>
                                <th scope="col" class="text-end" style="width: 20%;">RATA-RATA DURASI</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($signerDurations as $sd):
                                $signerProdi = trim((string) ($sd['prodi'] ?? ''));
                                $signerPos = trim((string) ($sd['position'] ?? ''));
                                $prodiPosParts = array_values(array_filter([$signerProdi, $signerPos], static fn(string $v): bool => $v !== ''));
                                $prodiPosLabel = !empty($prodiPosParts) ? implode(' | ', $prodiPosParts) : 'Dosen Penandatangan';
                            ?>
                                <tr>
                                    <td>
                                        <div class="signer-name-text fw-semibold"><?= e((string) ($sd['name'] ?? '')) ?></div>
                                    </td>
                                    <td>
                                        <span class="signer-meta-text d-inline-block"><?= e($prodiPosLabel) ?></span>
                                    </td>
                                    <td class="text-center">
                                        <span class="signer-count-pill font-mono"><?= (int) ($sd['completed_count'] ?? 0) ?> Berkas</span>
                                    </td>
                                    <td class="text-end">
                                        <span class="signer-duration-badge font-mono">
                                            <i class="fa-regular fa-clock" aria-hidden="true"></i>
                                            <span><?= e((string) ($sd['duration_label'] ?? '< 1 Jam')) ?></span>
                                        </span>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>

        <?php partial('table-pagination', [
            'pagination'  => $pag,
            'basePath'    => $basePath,
            'queryParams' => $preservedParams,
            'selectId'    => 'signersListPerPage',
            'ariaLabel'   => 'Navigasi halaman rata-rata durasi TTD per dosen',
        ]); ?>
    </section>
</div>
