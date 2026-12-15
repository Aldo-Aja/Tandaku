<?php
declare(strict_types=1);

/**
 * Halaman Antrean Dokumen & Bulk Sign (Dosen / Penandatangan — Figma Section 34:8262 Frames 1, 4, 5)
 * serta Pemantauan Berkas Antrean (Admin Jurusan).
 */
$isAdmin = $isAdmin ?? \App\Models\Document::isAdminRole((string) ($userRole ?? ''));

if ($isAdmin):
    $extraStyles = $extraStyles ?? ['/assets/css/admin-monitoring.css'];
    $extraScripts = $extraScripts ?? ['/assets/js/admin-monitoring.js'];
    $adminDocs = isset($pendingDocuments) && is_array($pendingDocuments) ? array_values($pendingDocuments) : [];
    $pag = $pagination ?? [
        'total'       => count($adminDocs),
        'total_all'   => count($adminDocs),
        'per_page'    => 5,
        'per_options' => [3, 5, 10, 25, 50],
        'page'        => 1,
        'total_pages' => 1,
        'from'        => !empty($adminDocs) ? 1 : 0,
        'to'          => count($adminDocs),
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

    $buildMonitoringUrl = static function (array $overrides) use ($pag, $preservedParams): string {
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

        return empty($clean) ? '/pemantauan' : ('/pemantauan?' . http_build_query($clean));
    };

    $resetUrl = ((int) ($pag['per_page'] ?? 5) !== 5)
        ? '/pemantauan?' . http_build_query(['per_page' => (int) $pag['per_page']])
        : '/pemantauan';
    $clearSearchUrl = $buildMonitoringUrl(['q' => '', 'page' => 1]);
    $adminStatusOptions = [
        'MENUNGGU TTD' => 'Menunggu TTD',
        'DIPROSES'     => 'Diproses',
        'PERLU REVISI' => 'Perlu Revisi',
        'SELESAI'      => 'Selesai',
    ];
?>
<div class="signing-page admin-monitoring-page">
    <div class="page-header-strip page-header-with-search mb-4">
        <div>
            <span class="page-eyebrow">PEMANTAUAN ANTREAN &amp; SLA DOKUMEN</span>
            <h1 class="page-title mb-1">Pemantauan Berkas Antrean</h1>
            <p class="page-subtitle mb-0">Pantau berkas mahasiswa yang sedang menunggu tanda tangan dosen dan kirimkan notifikasi pengingat jika berkas tertahan.</p>
        </div>
        <?php partial('header-search', ['searchAction' => $searchAction ?? '/pemantauan']); ?>
    </div>

    <div class="dashboard-table-card document-list-card admin-monitoring-card">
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
            <span class="admin-queue-count-pill font-mono">
                <?= (int) ($pendingCount ?? 0) ?> Antrean Aktif
            </span>
        </div>

        <!-- Bar Filter Status, Kategori, Rentang Tanggal, & Reset (Figma 61:6175) -->
        <form method="get" action="/pemantauan" class="document-filter-bar admin-doc-filter-bar" data-admin-filter-form aria-label="Filter pemantauan berkas antrean">
            <input type="hidden" name="sort" value="<?= e((string) ($pag['sort'] ?? 'desc')) ?>">
            <input type="hidden" name="per_page" value="<?= (int) ($pag['per_page'] ?? 5) ?>">
            <?php if (($activeFilters['q'] ?? '') !== ''): ?>
                <input type="hidden" name="q" value="<?= e($activeFilters['q']) ?>">
            <?php endif; ?>

            <div class="doc-filter-group">
                <label for="adminMonitorStatus" class="doc-filter-label">Status</label>
                <select name="status" id="adminMonitorStatus" class="doc-filter-select" data-admin-filter-select>
                    <option value="">Semua Status</option>
                    <?php foreach ($adminStatusOptions as $val => $label): ?>
                        <option value="<?= e($val) ?>" <?= ($activeFilters['status'] ?? '') === $val ? 'selected' : '' ?>>
                            <?= e($label) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="doc-filter-group">
                <label for="adminMonitorCategory" class="doc-filter-label">Kategori</label>
                <select name="category" id="adminMonitorCategory" class="doc-filter-select doc-filter-select-wide" data-admin-filter-select>
                    <option value="">Semua Kategori</option>
                    <?php foreach ($categories ?? [] as $cat): ?>
                        <option value="<?= e($cat) ?>" <?= ($activeFilters['category'] ?? '') === $cat ? 'selected' : '' ?>>
                            <?= e($cat) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <?php
            $rawMonitorFrom = (string) ($activeFilters['date_from'] ?? '');
            $displayMonitorFrom = preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $rawMonitorFrom, $mfMatch)
                ? ($mfMatch[3] . '-' . $mfMatch[2] . '-' . $mfMatch[1])
                : 'DD-MM-YYYY';
            $rawMonitorTo = (string) ($activeFilters['date_to'] ?? '');
            $displayMonitorTo = preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $rawMonitorTo, $mtMatch)
                ? ($mtMatch[3] . '-' . $mtMatch[2] . '-' . $mtMatch[1])
                : 'DD-MM-YYYY';
            ?>
            <div class="doc-filter-group">
                <span id="adminMonitorDateFromLabel" class="doc-filter-label">Dari Tanggal</span>
                <div class="admin-dp" data-admin-datepicker data-placeholder="DD-MM-YYYY">
                    <input type="hidden" name="date_from" id="adminMonitorDateFrom" value="<?= e($rawMonitorFrom) ?>" data-admin-dp-value>
                    <button
                        type="button"
                        class="admin-dp-trigger<?= $rawMonitorFrom !== '' ? ' has-value' : '' ?>"
                        data-admin-dp-trigger
                        aria-labelledby="adminMonitorDateFromLabel"
                        aria-expanded="false"
                        aria-haspopup="dialog"
                    >
                        <span data-admin-dp-label><?= e($displayMonitorFrom) ?></span>
                        <i class="fa-regular fa-calendar admin-dp-icon" aria-hidden="true"></i>
                    </button>
                    <div class="admin-dp-popover" data-admin-dp-popover role="dialog" aria-label="Pilih tanggal mulai" hidden></div>
                </div>
            </div>

            <div class="doc-filter-group">
                <span id="adminMonitorDateToLabel" class="doc-filter-label">Sampai Tanggal</span>
                <div class="admin-dp" data-admin-datepicker data-placeholder="DD-MM-YYYY">
                    <input type="hidden" name="date_to" id="adminMonitorDateTo" value="<?= e($rawMonitorTo) ?>" data-admin-dp-value>
                    <button
                        type="button"
                        class="admin-dp-trigger<?= $rawMonitorTo !== '' ? ' has-value' : '' ?>"
                        data-admin-dp-trigger
                        aria-labelledby="adminMonitorDateToLabel"
                        aria-expanded="false"
                        aria-haspopup="dialog"
                    >
                        <span data-admin-dp-label><?= e($displayMonitorTo) ?></span>
                        <i class="fa-regular fa-calendar admin-dp-icon" aria-hidden="true"></i>
                    </button>
                    <div class="admin-dp-popover" data-admin-dp-popover role="dialog" aria-label="Pilih tanggal akhir" hidden></div>
                </div>
            </div>

            <div class="doc-filter-actions">
                <?php partial('filter-result-badge', [
                    'hasFilter' => !empty($hasFilters),
                    'total'     => (int) ($pag['total'] ?? count($adminDocs)),
                    'unit'      => 'berkas',
                ]); ?>
                <?php if (!empty($hasFilters)): ?>
                    <a href="<?= e($resetUrl) ?>" class="btn-doc-filter-reset">Atur Ulang</a>
                <?php endif; ?>
            </div>
        </form>

        <div class="table-responsive document-table-responsive">
            <table class="table document-table compact-document-table admin-monitoring-table mb-0 align-middle" role="table">
                <thead role="rowgroup">
                    <tr role="row">
                        <th scope="col" role="columnheader" style="width: 25%;">DOKUMEN</th>
                        <th scope="col" role="columnheader" style="width: 20%;">PENGAJU</th>
                        <th scope="col" role="columnheader" style="width: 23%;">TAHAP &amp; DOSEN PENANGGUNG JAWAB</th>
                        <th scope="col" role="columnheader" style="width: 17%;">STATUS</th>
                        <th scope="col" role="columnheader" class="text-center" style="width: 15%;">AKSI</th>
                    </tr>
                </thead>
                <tbody role="rowgroup">
                    <?php if (empty($adminDocs)): ?>
                        <tr role="row">
                            <td colspan="5" role="cell" class="document-empty-cell">
                                <?php
                                $emptySubtitle = !empty($hasFilters)
                                    ? 'Tidak ada dokumen pemantauan yang sesuai dengan filter atau pencarian saat ini.'
                                    : 'Belum ada dokumen terdaftar pada antrean Jurusan TIK.';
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
                        <?php foreach ($adminDocs as $doc):
                            $detailUrl = '/pelacakan/detail?id=' . rawurlencode((string) $doc['id']) . '&from=pemantauan';
                            $canRemind = !empty($doc['can_remind']);
                        ?>
                            <tr class="admin-monitoring-row compact-document-row" role="row">
                                <td class="compact-document-wide" role="cell">
                                    <a href="<?= e($detailUrl) ?>" class="doc-title doc-title-link">
                                        <?= e($doc['title']) ?>
                                    </a>
                                    <div class="doc-meta font-mono">
                                        <?= e($doc['id']) ?> | <?= e($doc['version']) ?>
                                    </div>
                                </td>
                                <td role="cell">
                                    <span class="compact-document-label" aria-hidden="true">Pengaju</span>
                                    <div class="admin-cell-primary"><?= e($doc['submitter']) ?></div>
                                    <div class="admin-cell-secondary compact-document-date font-mono"><?= e($doc['submitted_at']) ?></div>
                                </td>
                                <td role="cell">
                                    <span class="compact-document-label" aria-hidden="true">Tahap</span>
                                    <div class="admin-cell-primary fw-semibold"><?= e($doc['stage']) ?></div>
                                    <?php if (!empty($doc['signer'])): ?>
                                        <div class="admin-cell-secondary"><?= e($doc['signer']) ?></div>
                                    <?php endif; ?>
                                </td>
                                <td class="compact-document-wide" role="cell">
                                    <?php partial('status-badge', ['status' => $doc['display_status'] ?? $doc['status']]); ?>
                                    <?php if (!empty($doc['days_waiting'])): ?>
                                        <div class="admin-sla-subtext <?= !empty($doc['sla_alert']) ? 'is-overdue' : '' ?>">
                                            <?= e($doc['days_waiting']) ?>
                                        </div>
                                    <?php endif; ?>
                                </td>
                                <td role="cell" class="compact-document-wide text-center">
                                    <?php
                                    $isDocAdminVerified = !empty($doc['admin_verified']);
                                    $docStatusUpper = strtoupper((string) ($doc['status'] ?? ''));
                                    $isAwaitingAdminAcc = !$isDocAdminVerified && in_array($docStatusUpper, ['MENUNGGU TTD', 'DIPROSES'], true);
                                    ?>
                                    <div class="compact-document-actions d-inline-flex align-items-center justify-content-center gap-2">
                                        <?php if ($isAwaitingAdminAcc): ?>
                                            <span class="admin-unverified-text">DOKUMEN BELUM DI ACC</span>
                                        <?php elseif ($canRemind): ?>
                                            <form action="/pemantauan/ingatkan" method="POST" class="d-inline m-0">
                                                <?= \App\Helpers\Csrf::field() ?>
                                                <input type="hidden" name="doc_id" value="<?= e($doc['id']) ?>">
                                                <input type="hidden" name="doc_title" value="<?= e($doc['title']) ?>">
                                                <input type="hidden" name="signer_name" value="<?= e($doc['signer'] ?? 'Dosen Penanggung Jawab') ?>">
                                                <button type="submit" class="btn-admin-row-action" title="Kirim pengingat SLA ke <?= e($doc['signer'] ?? 'dosen') ?>">
                                                    Ingatkan
                                                </button>
                                            </form>
                                        <?php else: ?>
                                            <button type="button" class="btn-admin-row-action is-disabled" disabled title="Dokumen tidak sedang menunggu tanda tangan">
                                                Ingatkan
                                            </button>
                                        <?php endif; ?>
                                        <a href="<?= e($detailUrl) ?>" class="btn-admin-eye" title="Lihat rincian alur berkas" aria-label="Lihat rincian <?= e($doc['title']) ?>">
                                            <img src="/assets/images/icon_admin_eye.svg" alt="" width="14.3172" height="10.8333" aria-hidden="true">
                                        </a>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <?php partial('table-pagination', [
            'pagination'  => $pag,
            'basePath'    => '/pemantauan',
            'queryParams' => $preservedParams,
            'selectId'    => 'adminMonitoringPerPage',
            'ariaLabel'   => 'Navigasi halaman pemantauan berkas',
        ]); ?>
    </div>
</div>
<?php
    return;
endif;

// Mode Dosen / Mahasiswa Berpangkat: Antrean Dokumen & Bulk Sign (Figma 61:5149 & 61:5449)
$extraStyles = $extraStyles ?? ['/assets/css/dosen-signing.css'];
$extraScripts = $extraScripts ?? ['/assets/js/dosen-signing.js'];

$docsList = isset($documents) && is_array($documents) ? array_values($documents) : [];
$pag = $pagination ?? [
    'total'       => count($docsList),
    'total_all'   => count($docsList),
    'per_page'    => 5,
    'per_options' => [5, 10, 25, 50],
    'page'        => 1,
    'total_pages' => 1,
    'from'        => !empty($docsList) ? 1 : 0,
    'to'          => count($docsList),
    'sort'        => 'desc',
];

$activeFilters = $filters ?? [
    'status'    => '',
    'category'  => '',
    'date_from' => '',
    'date_to'   => '',
    'q'         => '',
];

$isBulkMode = !empty($bulkMode);
$selectedMap = [];
if (isset($selectedIds) && is_array($selectedIds)) {
    foreach ($selectedIds as $sid) {
        if (is_scalar($sid)) {
            $cleanSid = strtoupper(trim((string) $sid));
            if ($cleanSid !== '') {
                $selectedMap[$cleanSid] = true;
            }
        }
    }
}

// Hitung dokumen MENUNGGU TTD pada tahap aktif pengguna yang benar-benar terpilih
$checkedIds = [];
foreach ($docsList as $dItem) {
    $dIdUpper = strtoupper((string) ($dItem['id'] ?? ''));
    if (($dItem['status'] ?? '') === 'MENUNGGU TTD' && !empty($dItem['is_active_signer']) && isset($selectedMap[$dIdUpper])) {
        $checkedIds[$dIdUpper] = (string) $dItem['id'];
    }
}
if (!empty($checkedIds)) {
    $isBulkMode = true;
}
$hasCheckedItems = !empty($checkedIds);

$bulkBtnModeClass = 'is-mode-standard';
if ($isBulkMode) {
    $bulkBtnModeClass = $hasCheckedItems ? 'is-mode-bulk-ready' : 'is-mode-bulk-idle';
}

$preservedParams = array_filter([
    'status'    => $activeFilters['status'] ?? '',
    'category'  => $activeFilters['category'] ?? '',
    'date_from' => $activeFilters['date_from'] ?? '',
    'date_to'   => $activeFilters['date_to'] ?? '',
    'q'         => $activeFilters['q'] ?? '',
    'mode'      => $isBulkMode ? 'bulk' : '',
], static fn($val): bool => $val !== '');

$buildQueueUrl = static function (array $overrides) use ($pag, $preservedParams): string {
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

    return empty($clean) ? '/pengesahan' : ('/pengesahan?' . http_build_query($clean));
};

$nextSort = ($pag['sort'] ?? 'desc') === 'asc' ? 'desc' : 'asc';
$sortUrl = $buildQueueUrl(['sort' => $nextSort, 'page' => 1]);

$resetParams = [];
if ((int) ($pag['per_page'] ?? 5) !== 5) {
    $resetParams['per_page'] = (int) $pag['per_page'];
}
if ($isBulkMode) {
    $resetParams['mode'] = 'bulk';
}
$resetUrl = empty($resetParams) ? '/pengesahan' : ('/pengesahan?' . http_build_query($resetParams));
$clearSearchUrl = $buildQueueUrl(['q' => '', 'page' => 1]);
$isTableFilled = count($docsList) >= 8;
$signableCount = count(array_filter(
    $docsList,
    static fn(array $d): bool => strtoupper((string) ($d['status'] ?? '')) === 'MENUNGGU TTD' && !empty($d['is_active_signer'])
));
$bulkBtnDisabled = ($signableCount === 0 && !$isBulkMode);

$statusOptions = [
    'MENUNGGU TTD'         => 'Menunggu TTD',
    'SUDAH DITANDATANGANI' => 'Sudah Ditandatangani',
    'PERLU REVISI'         => 'Perlu Revisi',
    'DIPROSES'             => 'Diproses',
    'SELESAI'              => 'Selesai',
];
?>
<div class="document-page antrean-dosen-page">
    <!-- Header Halaman Antrean Dokumen (Figma 61:5149 & 61:5449) -->
    <div class="page-header-strip antrean-header-strip mb-4">
        <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-start gap-3">
            <div>
                <h1 class="page-title antrean-page-title mb-1">Antrean Dokumen</h1>
                <p class="page-subtitle mb-0"><?= e($userName ?? 'Pengguna') ?> | Jurusan Teknik Informatika &amp; Komputer PNJ</p>
            </div>

            <div class="page-header-actions d-flex align-items-center flex-wrap gap-2">
                <?php partial('header-search', ['searchAction' => $searchAction ?? '/pengesahan']); ?>
                <button
                    type="button"
                    id="btnBulkSignToggle"
                    class="btn-bulk-sign-header dosen-bulk-pill-btn <?= e($bulkBtnModeClass) ?>"
                    aria-pressed="<?= $isBulkMode ? 'true' : 'false' ?>"
                    <?= $bulkBtnDisabled ? 'disabled aria-disabled="true"' : '' ?>
                    title="<?= $bulkBtnDisabled ? 'Belum ada berkas menunggu TTD untuk TTD Massal' : ($isBulkMode ? 'Keluar dari mode TTD Massal' : 'Aktifkan mode penandatanganan massal (TTD Massal)') ?>"
                >
                    <img
                        src="/assets/images/icon_bulk_sign.svg"
                        alt=""
                        width="20"
                        height="16"
                        class="bulk-sign-btn-icon"
                        aria-hidden="true"
                    >
                    <span class="bulk-sign-btn-label" id="bulkSignBtnLabel">TTD Massal</span>
                    <span class="bulk-header-count font-mono <?= $hasCheckedItems ? '' : 'd-none' ?>" id="bulkHeaderCount"><?= count($checkedIds) ?></span>
                </button>
            </div>
        </div>
    </div>

    <!-- Card Tabel Semua Dokumen Terdaftar -->
    <div class="dashboard-table-card document-list-card antrean-list-card">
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
        <form method="get" action="/pengesahan" class="document-filter-bar dosen-queue-filter-bar" id="queueFilterForm" data-admin-filter-form aria-label="Filter antrean dokumen">
            <input type="hidden" name="sort" value="<?= e((string) ($pag['sort'] ?? 'desc')) ?>">
            <input type="hidden" name="per_page" value="<?= (int) ($pag['per_page'] ?? 5) ?>">
            <input type="hidden" name="mode" id="filterModeInput" value="<?= $isBulkMode ? 'bulk' : '' ?>">
            <?php if (($activeFilters['q'] ?? '') !== ''): ?>
                <input type="hidden" name="q" value="<?= e($activeFilters['q']) ?>">
            <?php endif; ?>

            <div class="doc-filter-group">
                <label for="queueFilterStatus" class="doc-filter-label">Status</label>
                <select name="status" id="queueFilterStatus" class="doc-filter-select" onchange="this.form.submit()">
                    <option value="">Semua Status</option>
                    <?php foreach ($statusOptions as $val => $label): ?>
                        <option value="<?= e($val) ?>" <?= ($activeFilters['status'] ?? '') === $val ? 'selected' : '' ?>>
                            <?= e($label) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="doc-filter-group">
                <label for="queueFilterCategory" class="doc-filter-label">Kategori</label>
                <select name="category" id="queueFilterCategory" class="doc-filter-select doc-filter-select-wide" onchange="this.form.submit()">
                    <option value="">Semua Kategori</option>
                    <?php foreach ($categories ?? [] as $cat): ?>
                        <option value="<?= e($cat) ?>" <?= ($activeFilters['category'] ?? '') === $cat ? 'selected' : '' ?>>
                            <?= e($cat) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <?php
            $rawQueueFrom = (string) ($activeFilters['date_from'] ?? '');
            $displayQueueFrom = preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $rawQueueFrom, $qfMatch)
                ? ($qfMatch[3] . '-' . $qfMatch[2] . '-' . $qfMatch[1])
                : 'DD-MM-YYYY';
            $rawQueueTo = (string) ($activeFilters['date_to'] ?? '');
            $displayQueueTo = preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $rawQueueTo, $qtMatch)
                ? ($qtMatch[3] . '-' . $qtMatch[2] . '-' . $qtMatch[1])
                : 'DD-MM-YYYY';
            ?>
            <div class="doc-filter-group">
                <span id="queueFilterDateFromLabel" class="doc-filter-label">Dari Tanggal</span>
                <div class="admin-dp" data-admin-datepicker data-placeholder="DD-MM-YYYY">
                    <input type="hidden" name="date_from" id="queueFilterDateFrom" value="<?= e($rawQueueFrom) ?>" data-admin-dp-value>
                    <button
                        type="button"
                        class="admin-dp-trigger<?= $rawQueueFrom !== '' ? ' has-value' : '' ?>"
                        data-admin-dp-trigger
                        aria-labelledby="queueFilterDateFromLabel"
                        aria-expanded="false"
                        aria-haspopup="dialog"
                    >
                        <span data-admin-dp-label><?= e($displayQueueFrom) ?></span>
                        <i class="fa-regular fa-calendar admin-dp-icon" aria-hidden="true"></i>
                    </button>
                    <div class="admin-dp-popover" data-admin-dp-popover role="dialog" aria-label="Pilih tanggal mulai" hidden></div>
                </div>
            </div>

            <div class="doc-filter-group">
                <span id="queueFilterDateToLabel" class="doc-filter-label">Sampai Tanggal</span>
                <div class="admin-dp" data-admin-datepicker data-placeholder="DD-MM-YYYY">
                    <input type="hidden" name="date_to" id="queueFilterDateTo" value="<?= e($rawQueueTo) ?>" data-admin-dp-value>
                    <button
                        type="button"
                        class="admin-dp-trigger<?= $rawQueueTo !== '' ? ' has-value' : '' ?>"
                        data-admin-dp-trigger
                        aria-labelledby="queueFilterDateToLabel"
                        aria-expanded="false"
                        aria-haspopup="dialog"
                    >
                        <span data-admin-dp-label><?= e($displayQueueTo) ?></span>
                        <i class="fa-regular fa-calendar admin-dp-icon" aria-hidden="true"></i>
                    </button>
                    <div class="admin-dp-popover" data-admin-dp-popover role="dialog" aria-label="Pilih tanggal akhir" hidden></div>
                </div>
            </div>

            <div class="doc-filter-actions">
                <?php partial('filter-result-badge', [
                    'hasFilter' => !empty($hasFilters),
                    'total'     => (int) ($pag['total'] ?? count($docsList)),
                    'unit'      => 'berkas',
                ]); ?>
                <?php if (!empty($hasFilters)): ?>
                    <a href="<?= e($resetUrl) ?>" class="btn-doc-filter-reset" id="queueResetLink">Atur Ulang</a>
                <?php endif; ?>
            </div>
        </form>

        <!-- Form Penandatanganan Massal (Bulk Sign) -->
        <?php $bulkAnchorJson = (string) json_encode($bulkAnchorContext ?? [], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE); ?>
        <form
            action="/pengesahan/bulk"
            method="POST"
            id="bulkSignForm"
            class="d-flex flex-column flex-grow-1"
            data-anchor-context="<?= e($bulkAnchorJson) ?>"
            novalidate
        >
            <?= \App\Helpers\Csrf::field() ?>
            <input type="hidden" name="page" value="<?= (int) ($pag['page'] ?? 1) ?>">
            <input type="hidden" name="per_page" value="<?= (int) ($pag['per_page'] ?? 5) ?>">
            <input type="hidden" name="sort" value="<?= e((string) ($pag['sort'] ?? 'desc')) ?>">

            <?php partial('bulk-action-bar', ['checkedCount' => count($checkedIds), 'isBulkMode' => $isBulkMode, 'pinLock' => $pinLock ?? null]); ?>

            <?php if (empty($docsList)): ?>
                <div class="empty-state-slot">
                    <?php
                    $emptySubtitle = !empty($hasFilters)
                        ? 'Tidak ada dokumen antrean yang sesuai dengan filter atau pencarian saat ini.'
                        : 'Tidak ada berkas yang sedang menunggu pengesahan tanda tangan Anda.';
                    partial('empty-state', [
                        'title'      => 'Belum Ada Berkas',
                        'subtitle'   => $emptySubtitle,
                        'resetUrl'   => !empty($hasFilters) ? $resetUrl : '',
                        'resetLabel' => 'Atur Ulang Filter',
                    ]);
                    ?>
                </div>
            <?php else: ?>
            <div class="table-responsive document-table-responsive">
                <table
                    class="table document-table compact-document-table antrean-table <?= $isTableFilled ? 'is-table-filled' : '' ?> <?= $isBulkMode ? 'is-bulk-mode' : '' ?> <?= $hasCheckedItems ? 'has-bulk-selection' : '' ?> mb-0 align-middle"
                    id="antreanTable"
                    role="table"
                >
                    <thead role="rowgroup">
                        <tr role="row">
                            <th scope="col" role="columnheader" class="bulk-checkbox-col <?= $isBulkMode ? '' : 'd-none' ?>" id="bulkHeaderCol">
                                <span class="visually-hidden">Pilih Dokumen</span>
                            </th>
                            <th scope="col" role="columnheader" class="antrean-doc-col">DOKUMEN</th>
                            <th scope="col" role="columnheader" class="antrean-date-col" aria-sort="<?= ($pag['sort'] ?? 'desc') === 'asc' ? 'ascending' : 'descending' ?>">
                                <a href="<?= e($sortUrl) ?>" class="table-sort-trigger" title="Urutkan berdasarkan tanggal pengajuan">
                                    <span>DIAJUKAN PADA</span>
                                    <i class="fa-solid fa-chevron-down table-sort-icon <?= ($pag['sort'] ?? 'desc') === 'asc' ? 'is-asc' : '' ?>" aria-hidden="true"></i>
                                </a>
                            </th>
                            <th scope="col" role="columnheader" class="antrean-sender-col">PENGIRIM</th>
                            <th scope="col" role="columnheader" class="text-center antrean-status-col">STATUS</th>
                            <th scope="col" role="columnheader" class="text-center antrean-aksi-col <?= $isBulkMode ? 'd-none' : '' ?>" id="antreanAksiHeader">AKSI</th>
                        </tr>
                    </thead>
                    <tbody role="rowgroup">
                            <?php foreach ($docsList as $doc):
                                $docId = (string) ($doc['id'] ?? '');
                                $docIdUpper = strtoupper($docId);
                                $isSignable = (($doc['status'] ?? '') === 'MENUNGGU TTD') && !empty($doc['is_active_signer']);
                                $isRowChecked = ($isSignable && isset($checkedIds[$docIdUpper]));
                                $checkboxId = 'bulkCheck_' . preg_replace('/[^A-Za-z0-9_\-]/', '_', $docId);
                                $actionLabel = (string) ($doc['action_label'] ?? ($isSignable ? 'Bubuhi' : 'Lihat'));
                                $actionUrl = $isSignable
                                    ? ('/pengesahan/detail?id=' . rawurlencode($docId))
                                    : ('/pelacakan/detail?id=' . rawurlencode($docId));
                            ?>
                                <tr class="antrean-row compact-document-row <?= $isRowChecked ? 'is-row-selected' : '' ?>" role="row" data-doc-id="<?= e($docId) ?>">
                                    <td class="bulk-checkbox-cell <?= $isBulkMode ? '' : 'd-none' ?>" role="cell">
                                        <?php if ($isSignable): ?>
                                            <input
                                                type="checkbox"
                                                name="doc_ids[]"
                                                value="<?= e($docId) ?>"
                                                id="<?= e($checkboxId) ?>"
                                                class="bulk-row-checkbox visually-hidden"
                                                <?= $isRowChecked ? 'checked' : '' ?>
                                            >
                                            <label
                                                for="<?= e($checkboxId) ?>"
                                                class="bulk-checkbox-label"
                                                title="Pilih dokumen <?= e($docId) ?> untuk TTD Massal"
                                            >
                                                <img
                                                    src="/assets/images/icon_checkbox_unchecked.svg"
                                                    alt=""
                                                    width="17.7514"
                                                    height="18"
                                                    class="bulk-checkbox-svg unchecked-svg <?= $isRowChecked ? 'd-none' : '' ?>"
                                                    aria-hidden="true"
                                                >
                                                <span class="bulk-checkbox-checked-wrap <?= $isRowChecked ? '' : 'd-none' ?>" aria-hidden="true">
                                                    <img
                                                        src="/assets/images/icon_checkbox_checked_bg.svg"
                                                        alt=""
                                                        width="17.7514"
                                                        height="18"
                                                        class="bulk-checkbox-svg checked-bg-svg"
                                                    >
                                                    <img
                                                        src="/assets/images/icon_checkbox_checked_mark.svg"
                                                        alt=""
                                                        width="10.3514"
                                                        height="9.12735"
                                                        class="bulk-checkbox-svg checked-mark-svg"
                                                    >
                                                </span>
                                                <span class="visually-hidden">Pilih dokumen <?= e($doc['title']) ?> (<?= e($docId) ?>)</span>
                                            </label>
                                        <?php else: ?>
                                            <span class="bulk-checkbox-disabled" title="Dokumen ini tidak dalam status Menunggu TTD" aria-hidden="true"></span>
                                        <?php endif; ?>
                                    </td>

                                    <td class="antrean-doc-cell compact-document-wide" role="cell">
                                        <a href="<?= e($actionUrl) ?>" class="doc-title doc-title-link">
                                            <?= e($doc['title']) ?>
                                        </a>
                                        <div class="doc-meta font-mono">
                                            <?= e($docId) ?> | <?= e($doc['version']) ?>
                                        </div>
                                    </td>

                                    <td class="doc-date font-mono antrean-date-cell" role="cell">
                                        <span class="compact-document-label" aria-hidden="true">Diajukan pada</span>
                                        <?= e($doc['submitted_at']) ?>
                                    </td>

                                    <td class="doc-sender antrean-sender-cell" role="cell">
                                        <span class="compact-document-label" aria-hidden="true">Pengirim</span>
                                        <?= e($doc['owner']) ?>
                                    </td>

                                    <td class="text-center antrean-status-cell compact-document-wide" role="cell">
                                        <?php partial('status-badge', ['status' => $doc['display_status'] ?? $doc['status']]); ?>
                                        <?php if (!empty($doc['next_turn_label'])): ?>
                                            <div class="text-muted mt-1" style="font-size: 11px; line-height: 1.3;">
                                                <?= e($doc['next_turn_label']) ?>
                                            </div>
                                        <?php endif; ?>
                                    </td>

                                    <td class="text-center antrean-aksi-cell compact-document-wide <?= $isBulkMode ? 'd-none' : '' ?>" role="cell">
                                        <?php
                                        $isRowCompleted = (strtoupper((string) ($doc['status'] ?? '')) === 'SELESAI');
                                        $rowPreviewHref = '/dokumen/pratinjau?id=' . rawurlencode($docId);
                                        $rowTrackingHref = '/pelacakan/detail?id=' . rawurlencode($docId) . '&from=pengesahan';
                                        ?>
                                        <div class="antrean-aksi-group compact-document-actions">
                                            <?php if ($isRowCompleted): ?>
                                                <button
                                                    type="button"
                                                    class="btn-table-action-preview btn-doc-preview-completed"
                                                    data-doc-id="<?= e($docId) ?>"
                                                    data-doc-title="<?= e($doc['title']) ?>"
                                                    data-doc-version="<?= e($doc['version']) ?>"
                                                    data-preview-url="<?= e($rowPreviewHref) ?>"
                                                    data-download-url="#"
                                                    data-tracking-url="<?= e($rowTrackingHref) ?>"
                                                    data-can-download="0"
                                                    title="Pratinjau dokumen PDF selesai <?= e($doc['title']) ?>"
                                                >
                                                    <i class="fa-regular fa-eye" aria-hidden="true"></i>
                                                    <span>Pratinjau</span>
                                                </button>
                                                <a
                                                    href="<?= e($rowTrackingHref) ?>"
                                                    class="btn-table-action btn-antrean-detail"
                                                    title="Lihat rincian dan riwayat <?= e($docId) ?>"
                                                >
                                                    Rincian
                                                </a>
                                            <?php else: ?>
                                                <a href="<?= e($actionUrl) ?>" class="btn-table-action <?= $actionLabel === 'Bubuhi' ? 'btn-bubuhi' : '' ?>">
                                                    <?= e($actionLabel) ?>
                                                </a>
                                                <?php if ($isSignable): ?>
                                                    <a
                                                        href="<?= e($rowTrackingHref) ?>"
                                                        class="btn-table-action btn-antrean-detail"
                                                        title="Lihat rincian, alur tahap, dan riwayat revisi <?= e($docId) ?>"
                                                    >
                                                        Rincian
                                                    </a>
                                                <?php endif; ?>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php endif; ?>
        </form>

        <?php partial('table-pagination', [
            'pagination'  => $pag,
            'basePath'    => '/pengesahan',
            'queryParams' => $preservedParams,
            'selectId'    => 'queuePerPage',
            'ariaLabel'   => 'Navigasi halaman antrean dokumen',
        ]); ?>
    </div>
</div>

<?php partial('document-preview-modal'); ?>
<script src="/assets/vendor/pdfjs/pdf.min.js"></script>

