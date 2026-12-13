<?php
$extraStyles = $extraStyles ?? ['/assets/css/admin-monitoring.css'];
$extraScripts = $extraScripts ?? ['/assets/js/admin-monitoring.js'];

$scopedProdi = is_string($prodiScope ?? null) ? trim((string) $prodiScope) : '';
$activeFilters = $filters ?? [
    'q'         => '',
    'status'    => '',
    'role'      => '',
    'date_from' => '',
    'date_to'   => '',
];

$pag = $pagination ?? [
    'total'       => 0,
    'per_page'    => 10,
    'per_options' => [5, 10, 25, 50],
    'page'        => 1,
    'total_pages' => 1,
    'from'        => 0,
    'to'          => 0,
    'sort'        => 'desc',
];

$basePath = '/audit-trail/riwayat';
$preservedParams = array_filter([
    'q'         => $activeFilters['q'] ?? '',
    'status'    => $activeFilters['status'] ?? '',
    'role'      => $activeFilters['role'] ?? '',
    'date_from' => $activeFilters['date_from'] ?? '',
    'date_to'   => $activeFilters['date_to'] ?? '',
], static fn($v): bool => $v !== '');

$resetUrl = ((int) ($pag['per_page'] ?? 10) !== 10)
    ? $basePath . '?' . http_build_query(['per_page' => (int) $pag['per_page']])
    : $basePath;

$clearSearchParams = array_filter(array_merge($preservedParams, [
    'q'        => '',
    'page'     => 1,
    'per_page' => (int) ($pag['per_page'] ?? 10),
    'sort'     => (string) ($pag['sort'] ?? 'desc'),
]), static fn($v): bool => $v !== '' && $v !== null);
$clearSearchUrl = $basePath . (!empty($clearSearchParams) ? ('?' . http_build_query($clearSearchParams)) : '');

$hasAnyFilter = !empty($preservedParams);
?>
<div class="audit-trail-page">
    <div class="dashboard-hero d-flex flex-wrap align-items-start justify-content-between gap-3 mb-4">
        <div>
            <a href="/dashboard" class="audit-back-link mb-2">
                <img src="/assets/images/icon_back_chevron.svg" alt="" width="7" height="12" aria-hidden="true">
                <span>Kembali ke Dasbor</span>
            </a>
            <h1 class="page-title mb-1">Riwayat Rantai Hash SHA-256</h1>
            <p class="page-subtitle mb-0">Telusuri seluruh jejak audit kriptografi, aktivitas pengguna, dan status integritas sistem.</p>
        </div>
        <div class="d-flex align-items-center flex-wrap gap-2">
            <?php partial('header-search', [
                'searchAction'      => $searchAction ?? $basePath,
                'searchPlaceholder' => 'Cari ID log, pengguna, aktivitas, atau hash...',
                'hiddenParams'      => [
                    'status'    => $activeFilters['status'] ?? '',
                    'role'      => $activeFilters['role'] ?? '',
                    'date_from' => $activeFilters['date_from'] ?? '',
                    'date_to'   => $activeFilters['date_to'] ?? '',
                    'per_page'  => (int) ($pag['per_page'] ?? 10),
                ],
            ]); ?>
            <?php if ($scopedProdi !== ''): ?>
                <span class="audit-prodi-scope-pill">
                    <i class="fa-solid fa-building-columns" aria-hidden="true"></i>
                    <span>Prodi: <?= e($scopedProdi) ?></span>
                </span>
            <?php endif; ?>
        </div>
    </div>

    <section class="card card-custom audit-log-card p-0 overflow-hidden" aria-labelledby="allAuditLogsTitle">
        <div class="card-header bg-white border-0 py-3 px-4">
            <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
                <div>
                    <div class="d-flex align-items-center flex-wrap gap-2">
                        <h2 class="card-title-main mb-1" id="allAuditLogsTitle">Semua Riwayat Audit</h2>
                        <?php if (($activeFilters['q'] ?? '') !== ''): ?>
                            <a href="<?= e($clearSearchUrl) ?>" class="doc-search-chip mb-1" title="Hapus kata kunci pencarian">
                                <span>Pencarian: &ldquo;<?= e($activeFilters['q']) ?>&rdquo;</span>
                                <i class="fa-solid fa-xmark" aria-hidden="true"></i>
                            </a>
                        <?php endif; ?>
                    </div>
                    <p class="panel-subtitle mb-0">Catatan Audit Permanen &amp; Terenkripsi</p>
                </div>
                <span class="admin-queue-count-pill font-mono">
                    <?= (int) ($pag['total'] ?? 0) ?> Catatan
                </span>
            </div>
        </div>

        <form method="get" action="<?= e($basePath) ?>" class="document-filter-bar admin-doc-filter-bar" data-admin-filter-form aria-label="Filter riwayat rantai hash SHA-256">
            <input type="hidden" name="per_page" value="<?= (int) ($pag['per_page'] ?? 10) ?>">
            <?php if (($activeFilters['q'] ?? '') !== ''): ?>
                <input type="hidden" name="q" value="<?= e($activeFilters['q']) ?>">
            <?php endif; ?>

            <div class="doc-filter-group">
                <label for="auditFilterStatus" class="doc-filter-label">Status</label>
                <select name="status" id="auditFilterStatus" class="doc-filter-select" data-admin-filter-select>
                    <option value="">Semua Status</option>
                    <?php foreach ($statusOptions ?? [] as $stOpt): ?>
                        <option value="<?= e($stOpt) ?>" <?= ($activeFilters['status'] ?? '') === $stOpt ? 'selected' : '' ?>>
                            <?= e($stOpt) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="doc-filter-group">
                <label for="auditFilterRole" class="doc-filter-label">Peran</label>
                <select name="role" id="auditFilterRole" class="doc-filter-select doc-filter-select-wide" data-admin-filter-select>
                    <option value="">Semua Peran</option>
                    <?php foreach ($roleOptions ?? [] as $rOpt): ?>
                        <option value="<?= e($rOpt) ?>" <?= strcasecmp((string) ($activeFilters['role'] ?? ''), (string) $rOpt) === 0 ? 'selected' : '' ?>>
                            <?= e($rOpt) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <?php
            $rawFrom = (string) ($activeFilters['date_from'] ?? '');
            $displayFrom = preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $rawFrom, $fMatch)
                ? ($fMatch[3] . '-' . $fMatch[2] . '-' . $fMatch[1])
                : 'dd/mm/yyyy';
            $rawTo = (string) ($activeFilters['date_to'] ?? '');
            $displayTo = preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $rawTo, $tMatch)
                ? ($tMatch[3] . '-' . $tMatch[2] . '-' . $tMatch[1])
                : 'dd/mm/yyyy';
            ?>
            <div class="doc-filter-group">
                <span id="auditLogDateFromLabel" class="doc-filter-label">Dari Tanggal</span>
                <div class="admin-dp" data-admin-datepicker data-placeholder="dd/mm/yyyy">
                    <input type="hidden" name="date_from" id="auditLogDateFrom" value="<?= e($rawFrom) ?>" data-admin-dp-value>
                    <button
                        type="button"
                        class="admin-dp-trigger<?= $rawFrom !== '' ? ' has-value' : '' ?>"
                        data-admin-dp-trigger
                        aria-labelledby="auditLogDateFromLabel"
                        aria-expanded="false"
                        aria-haspopup="dialog"
                    >
                        <span data-admin-dp-label><?= e($displayFrom) ?></span>
                        <i class="fa-regular fa-calendar admin-dp-icon" aria-hidden="true"></i>
                    </button>
                    <div class="admin-dp-popover" data-admin-dp-popover role="dialog" aria-label="Pilih tanggal mulai" hidden></div>
                </div>
            </div>

            <div class="doc-filter-group">
                <span id="auditLogDateToLabel" class="doc-filter-label">Sampai Tanggal</span>
                <div class="admin-dp" data-admin-datepicker data-placeholder="dd/mm/yyyy">
                    <input type="hidden" name="date_to" id="auditLogDateTo" value="<?= e($rawTo) ?>" data-admin-dp-value>
                    <button
                        type="button"
                        class="admin-dp-trigger<?= $rawTo !== '' ? ' has-value' : '' ?>"
                        data-admin-dp-trigger
                        aria-labelledby="auditLogDateToLabel"
                        aria-expanded="false"
                        aria-haspopup="dialog"
                    >
                        <span data-admin-dp-label><?= e($displayTo) ?></span>
                        <i class="fa-regular fa-calendar admin-dp-icon" aria-hidden="true"></i>
                    </button>
                    <div class="admin-dp-popover" data-admin-dp-popover role="dialog" aria-label="Pilih tanggal akhir" hidden></div>
                </div>
            </div>

            <div class="doc-filter-actions">
                <?php partial('filter-result-badge', [
                    'hasFilter' => !empty($preservedParams),
                    'total'     => (int) ($pag['total'] ?? count($auditLogs ?? [])),
                    'unit'      => 'log',
                ]); ?>
                <?php if ($hasAnyFilter): ?>
                    <a href="<?= e($resetUrl) ?>" class="btn-doc-filter-reset">Atur Ulang</a>
                <?php endif; ?>
            </div>
        </form>

        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table document-table audit-hash-table mb-0 align-middle">
                    <thead>
                        <tr>
                            <th scope="col" style="width: 16%;">ID LOG</th>
                            <th scope="col" style="width: 22%;">PENGGUNA</th>
                            <th scope="col" style="width: 30%;">AKTIVITAS</th>
                            <th scope="col" style="width: 21%;">RANTAI HASH SHA-256</th>
                            <th scope="col" class="text-center" style="width: 11%;">STATUS</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($auditLogs)): ?>
                            <tr>
                                <td colspan="5" class="document-empty-cell">
                                    <?php partial('empty-state', [
                                        'title'      => 'Belum Ada Catatan Audit',
                                        'subtitle'   => $hasAnyFilter
                                            ? 'Tidak ada catatan audit yang sesuai dengan pencarian atau filter yang dipilih.'
                                            : 'Belum ada riwayat catatan audit tercatat di sistem.',
                                        'resetUrl'   => $hasAnyFilter ? $resetUrl : '',
                                        'resetLabel' => 'Atur Ulang Filter',
                                    ]); ?>
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($auditLogs as $log):
                                $statusType = (string) ($log['status_type'] ?? 'success');
                                $statusIcon = match ($statusType) {
                                    'warning'    => 'fa-solid fa-triangle-exclamation',
                                    'processing' => 'fa-solid fa-arrows-rotate',
                                    'danger'     => 'fa-solid fa-circle-xmark',
                                    default      => 'fa-solid fa-circle-check',
                                };
                            ?>
                                <tr>
                                    <td>
                                        <div class="log-id-code font-mono fw-bold"><?= e($log['log_id']) ?></div>
                                        <div class="log-timestamp font-mono"><?= e($log['timestamp']) ?></div>
                                    </td>

                                    <td>
                                        <div class="log-user-name fw-semibold"><?= e($log['user_name']) ?></div>
                                        <div class="log-user-role"><?= e($log['user_role']) ?></div>
                                    </td>

                                    <td>
                                        <span class="log-activity-text"><?= e($log['activity']) ?></span>
                                    </td>

                                    <td>
                                        <span class="chain-hash-pill font-mono">
                                            <?= e($log['chain_hash']) ?>
                                        </span>
                                    </td>

                                    <td class="text-center">
                                        <span class="audit-status-pill is-<?= e($statusType) ?>">
                                            <i class="<?= e($statusIcon) ?>" aria-hidden="true"></i>
                                            <span><?= e($log['status']) ?></span>
                                        </span>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <?php partial('table-pagination', [
            'pagination'  => $pag,
            'basePath'    => $basePath,
            'queryParams' => $preservedParams,
            'selectId'    => 'auditLogsListPerPage',
            'ariaLabel'   => 'Navigasi halaman riwayat rantai hash SHA-256',
        ]); ?>
    </section>
</div>
