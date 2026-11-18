<?php
declare(strict_types=1);

/**
 * Halaman Antrean Dokumen & Bulk Sign (Dosen / Penandatangan — Figma Section 34:8262 Frames 1, 4, 5)
 * serta Pemantauan Berkas Antrean (Admin Jurusan).
 */
$isAdmin = $isAdmin ?? (($userRole ?? '') === 'admin_jurusan');

if ($isAdmin):
    $adminDocs = $pendingDocuments ?? [];
?>
<div class="signing-page">
    <div class="page-header-strip mb-4">
        <span class="page-eyebrow">MONITORING ANTREAN &amp; SLA DOKUMEN</span>
        <h1 class="page-title">Pemantauan Berkas Antrean</h1>
        <p class="page-subtitle">Pantau berkas mahasiswa yang sedang menunggu tanda tangan dosen dan kirimkan notifikasi pengingat jika berkas tertahan.</p>
    </div>

    <div class="card card-custom p-0 overflow-hidden shadow-sm">
        <div class="card-header bg-white border-bottom py-3 px-4">
            <div class="d-flex align-items-center justify-content-between">
                <h2 class="card-title-main mb-0" style="font-size: 15px; font-weight: 700;">
                    Antrean Berkas Mahasiswa
                </h2>
                <span class="badge bg-warning-soft text-warning border-warning-subtle font-mono">
                    <?= count($adminDocs) ?> Dokumen Menunggu
                </span>
            </div>
        </div>

        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table document-table mb-0 align-middle">
                    <thead>
                        <tr>
                            <th scope="col" style="width: 28%;">DOKUMEN</th>
                            <th scope="col" style="width: 18%;">PENGAJU</th>
                            <th scope="col" style="width: 24%;">TAHAP &amp; DOSEN PENANGGUNG JAWAB</th>
                            <th scope="col" style="width: 16%;">STATUS &amp; SLA</th>
                            <th scope="col" class="text-end" style="width: 14%;">AKSI</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($adminDocs)): ?>
                            <tr>
                                <td colspan="5" class="text-center py-5 text-muted">
                                    <i class="fa-solid fa-file-circle-check fa-2x mb-2 text-success" aria-hidden="true"></i>
                                    <p class="mb-0">Tidak ada antrean berkas yang sedang tertahan.</p>
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($adminDocs as $doc): ?>
                                <tr>
                                    <td>
                                        <div class="doc-title fw-bold"><?= e($doc['title']) ?></div>
                                        <div class="doc-meta font-mono text-muted small"><?= e($doc['id']) ?> | <?= e($doc['file_size']) ?></div>
                                    </td>
                                    <td>
                                        <div class="text-body fw-semibold"><?= e($doc['submitter']) ?></div>
                                        <div class="font-mono text-muted small"><?= e($doc['submitted_at']) ?></div>
                                    </td>
                                    <td>
                                        <div class="fw-semibold text-body"><?= e($doc['stage']) ?></div>
                                        <?php if (!empty($doc['signer'])): ?>
                                            <div class="font-mono text-muted small">
                                                <i class="fa-solid fa-user-tie me-1" aria-hidden="true"></i><?= e($doc['signer']) ?>
                                            </div>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php partial('status-badge', ['status' => $doc['status']]); ?>
                                        <?php if (!empty($doc['days_waiting'])): ?>
                                            <div class="font-mono small mt-1 <?= !empty($doc['sla_alert']) ? 'text-danger fw-semibold' : 'text-muted' ?>">
                                                <i class="fa-regular fa-clock me-1" aria-hidden="true"></i><?= e($doc['days_waiting']) ?>
                                            </div>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-end">
                                        <div class="d-inline-flex align-items-center gap-2">
                                            <form action="/pemantauan/ingatkan" method="POST" class="d-inline m-0">
                                                <?= \App\Helpers\Csrf::field() ?>
                                                <input type="hidden" name="doc_id" value="<?= e($doc['id']) ?>">
                                                <input type="hidden" name="doc_title" value="<?= e($doc['title']) ?>">
                                                <input type="hidden" name="signer_name" value="<?= e($doc['signer'] ?? 'Dosen') ?>">
                                                <button type="submit" class="btn btn-warning-soft btn-sm d-inline-flex align-items-center gap-1 font-sans" title="Kirim notifikasi pengingat ke <?= e($doc['signer'] ?? 'dosen') ?>">
                                                    <i class="fa-solid fa-bell" aria-hidden="true"></i>
                                                    <span>Ingatkan</span>
                                                </button>
                                            </form>
                                            <a href="/pelacakan/detail?id=<?= e(rawurlencode($doc['id'])) ?>" class="btn btn-secondary-custom btn-sm" title="Lihat detail alur berkas">
                                                <i class="fa-solid fa-eye" aria-hidden="true"></i>
                                            </a>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
<?php
    return;
endif;

// Mode Dosen / Mahasiswa Berpangkat: Antrean Dokumen & Bulk Sign (Figma 34:8263, 34:8495, 34:8833)
$docsList = isset($documents) && is_array($documents) ? array_values($documents) : [];
$pag = $pagination ?? [
    'total'       => count($docsList),
    'total_all'   => count($docsList),
    'per_page'    => 10,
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

// Hitung dokumen MENUNGGU TTD yang benar-benar terpilih
$checkedIds = [];
foreach ($docsList as $dItem) {
    $dIdUpper = strtoupper((string) ($dItem['id'] ?? ''));
    if (($dItem['status'] ?? '') === 'MENUNGGU TTD' && isset($selectedMap[$dIdUpper])) {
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
        'per_page' => (int) ($pag['per_page'] ?? 10),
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
if ((int) ($pag['per_page'] ?? 10) !== 10) {
    $resetParams['per_page'] = (int) $pag['per_page'];
}
if ($isBulkMode) {
    $resetParams['mode'] = 'bulk';
}
$resetUrl = empty($resetParams) ? '/pengesahan' : ('/pengesahan?' . http_build_query($resetParams));
$clearSearchUrl = $buildQueueUrl(['q' => '', 'page' => 1]);
$isTableFilled = count($docsList) >= 8;

$statusOptions = [
    'MENUNGGU TTD' => 'Menunggu TTD',
    'PERLU REVISI' => 'Perlu Revisi',
    'DIPROSES'     => 'Diproses',
    'SELESAI'      => 'Selesai',
];
?>
<div class="document-page antrean-dosen-page">
    <!-- Header Halaman Antrean Dokumen (Figma 34:8266 / 34:8682 / 34:9001) -->
    <div class="page-header-strip d-flex flex-column flex-md-row justify-content-between align-items-md-end gap-3 mb-4">
        <div>
            <span class="page-eyebrow">VERIFIKASI &amp; PENGESAHAN DOKUMEN</span>
            <h1 class="page-title mb-1">Antrean Dokumen</h1>
            <p class="page-subtitle mb-0"><?= e($userName ?? 'Pengguna') ?> | Jurusan Teknik Informatika &amp; Komputer PNJ</p>
        </div>

        <div class="d-flex align-items-center flex-wrap gap-2">
            <button
                type="button"
                id="btnBulkSignToggle"
                class="btn-bulk-sign-header <?= e($bulkBtnModeClass) ?>"
                aria-pressed="<?= $isBulkMode ? 'true' : 'false' ?>"
                title="Aktifkan atau konfirmasi penandatanganan massal (Bulk Sign)"
            >
                <img
                    src="/assets/images/icon_bulk_sign.svg"
                    alt=""
                    width="24.6"
                    height="19.1009"
                    class="bulk-sign-btn-icon"
                    aria-hidden="true"
                >
                <span class="bulk-sign-btn-label" id="bulkSignBtnLabel">Bulk Sign</span>
            </button>
        </div>
    </div>

    <!-- Card Tabel Semua Dokumen Terdaftar (Figma 34:8276 / 34:8498 / 34:8836) -->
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

        <!-- Bar Filter Status, Kategori, Rentang Tanggal, & Reset (Figma 34:8451 / 34:8691 / 34:9010) -->
        <form method="get" action="/pengesahan" class="document-filter-bar" id="queueFilterForm" aria-label="Filter antrean dokumen">
            <input type="hidden" name="sort" value="<?= e((string) ($pag['sort'] ?? 'desc')) ?>">
            <input type="hidden" name="per_page" value="<?= (int) ($pag['per_page'] ?? 10) ?>">
            <input type="hidden" name="mode" id="filterModeInput" value="<?= $isBulkMode ? 'bulk' : '' ?>">
            <?php if (($activeFilters['q'] ?? '') !== ''): ?>
                <input type="hidden" name="q" value="<?= e($activeFilters['q']) ?>">
            <?php endif; ?>

            <div class="doc-filter-group">
                <label for="queueFilterStatus" class="doc-filter-label">STATUS</label>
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

            <div class="doc-filter-group">
                <label for="queueFilterDateFrom" class="doc-filter-label">Dari Tanggal</label>
                <input
                    type="date"
                    name="date_from"
                    id="queueFilterDateFrom"
                    class="doc-filter-date"
                    value="<?= e($activeFilters['date_from'] ?? '') ?>"
                    onchange="this.form.submit()"
                >
            </div>

            <div class="doc-filter-group">
                <label for="queueFilterDateTo" class="doc-filter-label">Sampai Tanggal</label>
                <input
                    type="date"
                    name="date_to"
                    id="queueFilterDateTo"
                    class="doc-filter-date"
                    value="<?= e($activeFilters['date_to'] ?? '') ?>"
                    onchange="this.form.submit()"
                >
            </div>

            <div class="doc-filter-actions">
                <a href="<?= e($resetUrl) ?>" class="btn-doc-filter-reset" id="queueResetLink">Reset</a>
            </div>
        </form>

        <!-- Form Penandatanganan Massal (Bulk Sign) -->
        <form action="/pengesahan/bulk" method="POST" id="bulkSignForm" class="d-flex flex-column flex-grow-1" novalidate>
            <?= \App\Helpers\Csrf::field() ?>
            <input type="hidden" name="page" value="<?= (int) ($pag['page'] ?? 1) ?>">
            <input type="hidden" name="per_page" value="<?= (int) ($pag['per_page'] ?? 10) ?>">
            <input type="hidden" name="sort" value="<?= e((string) ($pag['sort'] ?? 'desc')) ?>">

            <?php partial('bulk-action-bar', ['checkedCount' => count($checkedIds)]); ?>

            <div class="table-responsive document-table-responsive">
                <table
                    class="table document-table antrean-table <?= $isTableFilled ? 'is-table-filled' : '' ?> <?= $isBulkMode ? 'is-bulk-mode' : '' ?> <?= $hasCheckedItems ? 'has-bulk-selection' : '' ?> mb-0 align-middle"
                    id="antreanTable"
                >
                    <thead>
                        <tr>
                            <th scope="col" class="bulk-checkbox-col <?= $isBulkMode ? '' : 'd-none' ?>" id="bulkHeaderCol">
                                <span class="visually-hidden">Pilih Dokumen</span>
                            </th>
                            <th scope="col" class="antrean-doc-col">DOKUMEN</th>
                            <th scope="col" class="antrean-date-col" aria-sort="<?= ($pag['sort'] ?? 'desc') === 'asc' ? 'ascending' : 'descending' ?>">
                                <a href="<?= e($sortUrl) ?>" class="table-sort-trigger" title="Urutkan berdasarkan tanggal pengajuan">
                                    <span>DIAJUKAN PADA</span>
                                    <i class="fa-solid fa-chevron-down table-sort-icon <?= ($pag['sort'] ?? 'desc') === 'asc' ? 'is-asc' : '' ?>" aria-hidden="true"></i>
                                </a>
                            </th>
                            <th scope="col" class="antrean-sender-col">PENGIRIM</th>
                            <th scope="col" class="text-center antrean-status-col">STATUS</th>
                            <th scope="col" class="text-center antrean-aksi-col <?= $hasCheckedItems ? 'd-none' : '' ?>" id="antreanAksiHeader">AKSI</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($docsList)): ?>
                            <tr>
                                <td colspan="6" class="document-empty-cell">
                                    <?php
                                    $emptySubtitle = !empty($hasFilters)
                                        ? 'Tidak ada dokumen antrean yang sesuai dengan filter atau pencarian saat ini.'
                                        : 'Tidak ada berkas yang sedang menunggu pengesahan tanda tangan Anda.';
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
                            <?php foreach ($docsList as $doc):
                                $docId = (string) ($doc['id'] ?? '');
                                $docIdUpper = strtoupper($docId);
                                $isSignable = (($doc['status'] ?? '') === 'MENUNGGU TTD');
                                $isRowChecked = ($isSignable && isset($checkedIds[$docIdUpper]));
                                $checkboxId = 'bulkCheck_' . preg_replace('/[^A-Za-z0-9_\-]/', '_', $docId);
                                $actionLabel = (string) ($doc['action_label'] ?? ($isSignable ? 'Bubuhi' : 'Lihat'));
                                $actionUrl = (string) ($doc['action_url'] ?? ($isSignable ? ('/pengesahan?id=' . rawurlencode($docId)) : ('/pelacakan/detail?id=' . rawurlencode($docId))));
                            ?>
                                <tr class="antrean-row <?= $isRowChecked ? 'is-row-selected' : '' ?>" data-doc-id="<?= e($docId) ?>">
                                    <td class="bulk-checkbox-cell <?= $isBulkMode ? '' : 'd-none' ?>">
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
                                                title="Pilih dokumen <?= e($docId) ?> untuk Bulk Sign"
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

                                    <td class="antrean-doc-cell">
                                        <a href="<?= e($actionUrl) ?>" class="doc-title doc-title-link">
                                            <?= e($doc['title']) ?>
                                        </a>
                                        <div class="doc-meta font-mono">
                                            <?= e($docId) ?> | <?= e($doc['version']) ?>
                                        </div>
                                    </td>

                                    <td class="doc-date font-mono antrean-date-cell">
                                        <?= e($doc['submitted_at']) ?>
                                    </td>

                                    <td class="doc-sender antrean-sender-cell">
                                        <?= e($doc['owner']) ?>
                                    </td>

                                    <td class="text-center antrean-status-cell">
                                        <?php partial('status-badge', ['status' => $doc['status']]); ?>
                                    </td>

                                    <td class="text-center antrean-aksi-cell <?= $hasCheckedItems ? 'd-none' : '' ?>">
                                        <a href="<?= e($actionUrl) ?>" class="btn-table-action <?= $actionLabel === 'Bubuhi' ? 'btn-bubuhi' : '' ?>">
                                            <?= e($actionLabel) ?>
                                        </a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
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

<script>
document.addEventListener('DOMContentLoaded', function () {
    const btnBulkSignToggle = document.getElementById('btnBulkSignToggle');
    const antreanTable = document.getElementById('antreanTable');
    const bulkHeaderCol = document.getElementById('bulkHeaderCol');
    const antreanAksiHeader = document.getElementById('antreanAksiHeader');
    const filterModeInput = document.getElementById('filterModeInput');
    const bulkActionBar = document.getElementById('bulkActionBar');
    const bulkSelectedCount = document.getElementById('bulkSelectedCount');
    const bulkPinInput = document.getElementById('bulkPinInput');
    const bulkPinError = document.getElementById('bulkPinError');
    const bulkSignForm = document.getElementById('bulkSignForm');

    const checkboxCells = Array.from(document.querySelectorAll('.bulk-checkbox-cell'));
    const aksiCells = Array.from(document.querySelectorAll('.antrean-aksi-cell'));
    const rowCheckboxes = Array.from(document.querySelectorAll('.bulk-row-checkbox'));

    let isBulkMode = antreanTable ? antreanTable.classList.contains('is-bulk-mode') : false;

    function hideBulkError() {
        if (bulkPinError) {
            bulkPinError.textContent = '';
            bulkPinError.classList.add('d-none');
        }
    }

    function showBulkError(msg) {
        if (bulkPinError) {
            bulkPinError.textContent = msg;
            bulkPinError.classList.remove('d-none');
        }
    }

    function syncRowVisual(checkbox) {
        const cell = checkbox.closest('.bulk-checkbox-cell');
        const row = checkbox.closest('.antrean-row');
        const isChecked = Boolean(checkbox.checked);

        if (row) {
            row.classList.toggle('is-row-selected', isChecked);
        }
        if (cell) {
            const uncheckedSvg = cell.querySelector('.unchecked-svg');
            const checkedWrap = cell.querySelector('.bulk-checkbox-checked-wrap');
            if (uncheckedSvg) {
                uncheckedSvg.classList.toggle('d-none', isChecked);
            }
            if (checkedWrap) {
                checkedWrap.classList.toggle('d-none', !isChecked);
            }
        }
    }

    function syncBulkState() {
        const checkedBoxes = rowCheckboxes.filter(function (cb) {
            return Boolean(cb.checked);
        });
        const checkedCount = checkedBoxes.length;
        const hasSelection = isBulkMode && checkedCount > 0;

        if (antreanTable) {
            antreanTable.classList.toggle('is-bulk-mode', isBulkMode);
            antreanTable.classList.toggle('has-bulk-selection', hasSelection);
        }
        if (bulkHeaderCol) {
            bulkHeaderCol.classList.toggle('d-none', !isBulkMode);
        }
        checkboxCells.forEach(function (cell) {
            cell.classList.toggle('d-none', !isBulkMode);
        });

        // Frame 5 (34:8833): Kolom AKSI disembunyikan saat ada baris yang dicentang untuk Bulk Sign
        if (antreanAksiHeader) {
            antreanAksiHeader.classList.toggle('d-none', hasSelection);
        }
        aksiCells.forEach(function (cell) {
            cell.classList.toggle('d-none', hasSelection);
        });

        if (btnBulkSignToggle) {
            btnBulkSignToggle.setAttribute('aria-pressed', isBulkMode ? 'true' : 'false');
            btnBulkSignToggle.classList.remove('is-mode-standard', 'is-mode-bulk-idle', 'is-mode-bulk-ready');
            if (!isBulkMode) {
                btnBulkSignToggle.classList.add('is-mode-standard');
            } else if (hasSelection) {
                btnBulkSignToggle.classList.add('is-mode-bulk-ready');
            } else {
                btnBulkSignToggle.classList.add('is-mode-bulk-idle');
            }
        }

        if (filterModeInput) {
            filterModeInput.value = isBulkMode ? 'bulk' : '';
        }

        if (bulkSelectedCount) {
            bulkSelectedCount.textContent = String(checkedCount);
        }

        if (bulkActionBar) {
            bulkActionBar.classList.toggle('d-none', !hasSelection);
        }

        if (!hasSelection) {
            hideBulkError();
        }
    }

    rowCheckboxes.forEach(function (cb) {
        cb.addEventListener('change', function () {
            if (!isBulkMode) {
                isBulkMode = true;
            }
            syncRowVisual(cb);
            syncBulkState();
        });
    });

    if (btnBulkSignToggle) {
        btnBulkSignToggle.addEventListener('click', function () {
            const checkedCount = rowCheckboxes.filter(function (cb) {
                return Boolean(cb.checked);
            }).length;

            if (!isBulkMode) {
                // Transisi Frame 1 (34:8263) -> Frame 4 (34:8495)
                isBulkMode = true;
                syncBulkState();
                return;
            }

            if (checkedCount === 0) {
                // Transisi Frame 4 (34:8495) -> Frame 1 (34:8263)
                isBulkMode = false;
                rowCheckboxes.forEach(function (cb) {
                    cb.checked = false;
                    syncRowVisual(cb);
                });
                syncBulkState();
                return;
            }

            // Dalam Frame 5 (34:8833): jika PIN 6-digit sudah diisi, submit; jika belum, fokuskan input PIN dengan pesan panduan
            if (bulkPinInput) {
                const pinVal = String(bulkPinInput.value || '').trim();
                if (/^\d{6}$/.test(pinVal) && bulkSignForm) {
                    hideBulkError();
                    bulkSignForm.submit();
                } else {
                    if (bulkActionBar) {
                        bulkActionBar.classList.remove('d-none');
                        if (typeof bulkActionBar.scrollIntoView === 'function') {
                            bulkActionBar.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
                        }
                    }
                    showBulkError('Masukkan 6 digit PIN otorisasi pada panel konfirmasi di bawah untuk menyelesaikan Bulk Sign.');
                    bulkPinInput.focus();
                }
            }
        });
    }

    if (bulkPinInput) {
        bulkPinInput.addEventListener('input', function () {
            bulkPinInput.value = String(bulkPinInput.value || '').replace(/\D+/g, '').slice(0, 6);
            hideBulkError();
        });
    }

    if (bulkSignForm) {
        bulkSignForm.addEventListener('submit', function (e) {
            const checkedCount = rowCheckboxes.filter(function (cb) {
                return Boolean(cb.checked);
            }).length;

            if (checkedCount === 0) {
                e.preventDefault();
                showBulkError('Pilih minimal satu dokumen berstatus Menunggu TTD untuk melakukan Bulk Sign.');
                return;
            }

            const pinVal = bulkPinInput ? String(bulkPinInput.value || '').trim() : '';
            if (!/^\d{6}$/.test(pinVal)) {
                e.preventDefault();
                showBulkError('Masukkan tepat 6 digit angka PIN otorisasi penandatangan untuk mengesahkan berkas terpilih.');
                if (bulkPinInput) {
                    bulkPinInput.focus();
                }
                return;
            }

            hideBulkError();
        });
    }
});
</script>
