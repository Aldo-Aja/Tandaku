<?php
declare(strict_types=1);

$extraStyles = array_values(array_unique(array_merge(
    is_array($extraStyles ?? null) ? $extraStyles : [],
    ['/assets/css/admin-monitoring.css']
)));
$extraScripts = array_values(array_unique(array_merge(
    ['/assets/vendor/pdfjs/pdf.min.js'],
    is_array($extraScripts ?? null) ? $extraScripts : ['/assets/js/admin-monitoring.js']
)));

$docsList = isset($documents) && is_array($documents) ? array_values($documents) : [];
$pag = $pagination ?? [
    'total'       => count($docsList),
    'total_all'   => count($docsList),
    'per_page'    => 5,
    'per_options' => [3, 5, 10, 25, 50],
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

$preservedParams = array_filter([
    'status'    => $activeFilters['status'] ?? '',
    'category'  => $activeFilters['category'] ?? '',
    'date_from' => $activeFilters['date_from'] ?? '',
    'date_to'   => $activeFilters['date_to'] ?? '',
    'q'         => $activeFilters['q'] ?? '',
], static fn($val): bool => $val !== '');

$buildIncomingUrl = static function (array $overrides) use ($pag, $preservedParams): string {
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

    return empty($clean) ? '/dokumen' : ('/dokumen?' . http_build_query($clean));
};

$resetUrl = ((int) ($pag['per_page'] ?? 5) !== 5)
    ? '/dokumen?' . http_build_query(['per_page' => (int) $pag['per_page']])
    : '/dokumen';
$clearSearchUrl = $buildIncomingUrl(['q' => '', 'page' => 1]);

$incomingStatusOptions = [
    'MENUNGGU BERKAS' => 'Menunggu Berkas',
    'DITERIMA'        => 'Berkas Diterima',
    'MENUNGGU TTD'    => 'Menunggu TTD',
    'DIPROSES'        => 'Diproses',
    'PERLU REVISI'    => 'Perlu Revisi',
    'SELESAI'         => 'Selesai',
];

$previewPayloads = [];
?>
<div class="document-page admin-monitoring-page">
    <!-- Header Halaman Persetujuan Dokumen Masuk (Figma 54:3903 & 54:4098) -->
    <div class="page-header-strip page-header-with-search mb-4">
        <div>
            <span class="page-eyebrow">PERSETUJUAN DOKUMEN</span>
            <h1 class="page-title mb-1">Persetujuan Dokumen Masuk</h1>
            <p class="page-subtitle mb-0">Verifikasi kelengkapan administrasi pengajuan dokumen mahasiswa Jurusan TIK sebelum dan selama proses pengesahan.</p>
        </div>
        <?php partial('header-search', ['searchAction' => $searchAction ?? '/dokumen']); ?>
    </div>

    <!-- Card Tabel Semua Dokumen Terdaftar -->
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
                <?= (int) ($pendingAcceptCount ?? 0) ?> Menunggu Penerimaan
            </span>
        </div>

        <!-- Bar Filter Status, Kategori, Rentang Tanggal, & Reset (Figma 61:6664) -->
        <form method="get" action="/dokumen" class="document-filter-bar admin-doc-filter-bar" data-admin-filter-form aria-label="Filter persetujuan dokumen masuk">
            <input type="hidden" name="sort" value="<?= e((string) ($pag['sort'] ?? 'desc')) ?>">
            <input type="hidden" name="per_page" value="<?= (int) ($pag['per_page'] ?? 5) ?>">
            <?php if (($activeFilters['q'] ?? '') !== ''): ?>
                <input type="hidden" name="q" value="<?= e($activeFilters['q']) ?>">
            <?php endif; ?>

            <div class="doc-filter-group">
                <label for="incomingFilterStatus" class="doc-filter-label">STATUS</label>
                <select name="status" id="incomingFilterStatus" class="doc-filter-select" data-admin-filter-select>
                    <option value="">Semua Status</option>
                    <?php foreach ($incomingStatusOptions as $val => $label): ?>
                        <option value="<?= e($val) ?>" <?= ($activeFilters['status'] ?? '') === $val ? 'selected' : '' ?>>
                            <?= e($label) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="doc-filter-group">
                <label for="incomingFilterCategory" class="doc-filter-label">Kategori</label>
                <select name="category" id="incomingFilterCategory" class="doc-filter-select doc-filter-select-wide" data-admin-filter-select>
                    <option value="">Semua Kategori</option>
                    <?php foreach ($categories ?? [] as $cat): ?>
                        <option value="<?= e($cat) ?>" <?= ($activeFilters['category'] ?? '') === $cat ? 'selected' : '' ?>>
                            <?= e($cat) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <?php
            $rawDateFrom = (string) ($activeFilters['date_from'] ?? '');
            $displayDateFrom = preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $rawDateFrom, $dfMatch)
                ? ($dfMatch[3] . '-' . $dfMatch[2] . '-' . $dfMatch[1])
                : 'dd/mm/yyyy';
            $rawDateTo = (string) ($activeFilters['date_to'] ?? '');
            $displayDateTo = preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $rawDateTo, $dtMatch)
                ? ($dtMatch[3] . '-' . $dtMatch[2] . '-' . $dtMatch[1])
                : 'dd/mm/yyyy';
            ?>
            <div class="doc-filter-group">
                <span id="incomingFilterDateFromLabel" class="doc-filter-label">Dari Tanggal</span>
                <div class="admin-dp" data-admin-datepicker data-placeholder="dd/mm/yyyy">
                    <input type="hidden" name="date_from" id="incomingFilterDateFrom" value="<?= e($rawDateFrom) ?>" data-admin-dp-value>
                    <button
                        type="button"
                        class="admin-dp-trigger<?= $rawDateFrom !== '' ? ' has-value' : '' ?>"
                        data-admin-dp-trigger
                        aria-labelledby="incomingFilterDateFromLabel"
                        aria-expanded="false"
                        aria-haspopup="dialog"
                    >
                        <span data-admin-dp-label><?= e($displayDateFrom) ?></span>
                        <i class="fa-regular fa-calendar admin-dp-icon" aria-hidden="true"></i>
                    </button>
                    <div class="admin-dp-popover" data-admin-dp-popover role="dialog" aria-label="Pilih tanggal mulai" hidden></div>
                </div>
            </div>

            <div class="doc-filter-group">
                <span id="incomingFilterDateToLabel" class="doc-filter-label">Sampai Tanggal</span>
                <div class="admin-dp" data-admin-datepicker data-placeholder="dd/mm/yyyy">
                    <input type="hidden" name="date_to" id="incomingFilterDateTo" value="<?= e($rawDateTo) ?>" data-admin-dp-value>
                    <button
                        type="button"
                        class="admin-dp-trigger<?= $rawDateTo !== '' ? ' has-value' : '' ?>"
                        data-admin-dp-trigger
                        aria-labelledby="incomingFilterDateToLabel"
                        aria-expanded="false"
                        aria-haspopup="dialog"
                    >
                        <span data-admin-dp-label><?= e($displayDateTo) ?></span>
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
                    <a href="<?= e($resetUrl) ?>" class="btn-doc-filter-reset">Atur Ulang</a>
                <?php endif; ?>
            </div>
        </form>

        <!-- Tampilan Kartu Khusus Mobile (d-md-none) -->
        <div class="d-md-none mob-doc-page-list">
            <?php if (empty($docsList)): ?>
                <div class="mob-empty-box">
                    <?php
                    $emptySubtitleMob = !empty($hasFilters)
                        ? 'Tidak ada dokumen masuk yang sesuai dengan filter atau pencarian saat ini.'
                        : 'Belum ada dokumen masuk yang terdaftar di sistem.';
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
                    <?php foreach ($docsList as $doc):
                        $docCode = (string) ($doc['id'] ?? '');
                        $isVerified = !empty($doc['admin_verified']);
                        $incomingStatus = strtoupper((string) ($doc['incoming_status'] ?? ($isVerified ? 'DITERIMA' : 'MENUNGGU BERKAS')));
                        $canAccept = !empty($doc['can_accept']);
                        $detailUrl = '/pelacakan/detail?id=' . rawurlencode($docCode);
                    ?>
                        <article class="mob-doc-item">
                            <div class="mob-doc-item-top">
                                <span class="mob-doc-code font-mono"><?= e($docCode) ?> | <?= e($doc['version']) ?></span>
                                <?php if ($incomingStatus === 'PERLU REVISI'): ?>
                                    <span class="status-badge bg-status-danger text-status-danger"><span class="status-badge-text">PERLU REVISI</span></span>
                                <?php elseif ($incomingStatus === 'SELESAI'): ?>
                                    <span class="status-badge bg-status-success text-status-success"><span class="status-badge-text">SELESAI</span></span>
                                <?php elseif ($isVerified): ?>
                                    <span class="status-badge bg-status-success text-status-success"><span class="status-badge-text">DITERIMA</span></span>
                                <?php else: ?>
                                    <span class="status-badge bg-status-warning text-status-warning"><span class="status-badge-text">MENUNGGU ACC ADMIN</span></span>
                                <?php endif; ?>
                            </div>
                            <a href="<?= e($detailUrl) ?>" class="mob-doc-title"><?= e($doc['title']) ?></a>
                            <div class="mob-doc-meta-row">
                                <span><i class="fa-regular fa-user" aria-hidden="true"></i> <?= e($doc['submitter']) ?></span>
                                <span class="font-mono"><i class="fa-regular fa-calendar" aria-hidden="true"></i> <?= e($doc['submitted_at']) ?></span>
                            </div>
                            <div class="mob-doc-meta-row">
                                <span><?= e($doc['stage']) ?><?= !empty($doc['signer']) ? ' | ' . e($doc['signer']) : '' ?></span>
                            </div>
                            <div class="mob-doc-item-foot">
                                <span class="mob-doc-ver"><?= e($doc['days_waiting'] ?? '') ?></span>
                                <div class="mob-doc-btn-group">
                                    <?php if ($canAccept): ?>
                                        <form action="/dokumen/terima" method="POST" class="d-inline m-0" data-confirm-accept-form data-doc-code="<?= e($docCode) ?>" data-doc-title="<?= e($doc['title']) ?>">
                                            <?= \App\Helpers\Csrf::field() ?>
                                            <input type="hidden" name="doc_id" value="<?= e($docCode) ?>">
                                            <button type="submit" class="mob-doc-action-btn is-primary">Terima</button>
                                        </form>
                                    <?php endif; ?>
                                    <button
                                        type="button"
                                        class="mob-doc-action-btn btn-admin-preview-doc"
                                        data-doc-code="<?= e($docCode) ?>"
                                        data-bs-toggle="modal"
                                        data-bs-target="#adminIncomingPreviewModal"
                                    >
                                        <i class="fa-regular fa-eye" aria-hidden="true"></i> Detail
                                    </button>
                                </div>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>

        <!-- Tabel Desktop (100% Asli, d-none d-md-block) -->
        <div class="table-responsive document-table-responsive d-none d-md-block">
            <table class="table document-table admin-monitoring-table mb-0 align-middle">
                <thead>
                    <tr>
                        <th scope="col" style="width: 25%;">DOKUMEN</th>
                        <th scope="col" style="width: 20%;">PENGAJU</th>
                        <th scope="col" style="width: 23%;">TAHAP &amp; DOSEN PENANGGUNG JAWAB</th>
                        <th scope="col" style="width: 17%;">STATUS</th>
                        <th scope="col" class="text-center" style="width: 15%;">AKSI</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($docsList)): ?>
                        <tr>
                            <td colspan="5" class="document-empty-cell">
                                <?php
                                $emptySubtitle = !empty($hasFilters)
                                    ? 'Tidak ada dokumen masuk yang sesuai dengan filter atau pencarian saat ini.'
                                    : 'Belum ada dokumen masuk yang terdaftar di sistem.';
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
                        <?php foreach ($docsList as $idx => $doc):
                            $docCode = (string) ($doc['id'] ?? '');
                            $isVerified = !empty($doc['admin_verified']);
                            $incomingStatus = strtoupper((string) ($doc['incoming_status'] ?? ($isVerified ? 'DITERIMA' : 'MENUNGGU BERKAS')));
                            $canAccept = !empty($doc['can_accept']);
                            $detailUrl = '/pelacakan/detail?id=' . rawurlencode($docCode);

                            $signerStages = [];
                            foreach ($doc['steps'] ?? [] as $stepRow) {
                                if ((int) ($stepRow['number'] ?? 1) === 1) {
                                    continue;
                                }
                                $stepStatusText = match ((string) ($stepRow['status'] ?? 'pending')) {
                                    'completed' => 'Selesai',
                                    'active'    => 'Menunggu TTD',
                                    'revision'  => 'Perlu Revisi',
                                    default     => 'Belum dimulai',
                                };
                                $signerStages[] = [
                                    'stage'  => (string) ($stepRow['name'] ?? ''),
                                    'actor'  => (string) ($stepRow['actor'] ?? ''),
                                    'status' => $stepStatusText,
                                ];
                            }

                            $previewPayloads[$docCode] = [
                                'id'                => $docCode,
                                'title'             => (string) ($doc['title'] ?? ''),
                                'category'          => (string) ($doc['category'] ?? 'Administrasi Akademik'),
                                'version'           => (string) ($doc['version'] ?? 'v1'),
                                'owner'             => (string) ($doc['owner'] ?? ''),
                                'owner_role'        => (string) ($doc['submitter_role_label'] ?? 'Mahasiswa'),
                                'owner_nim_nip'     => (string) ($doc['owner_nim_nip'] ?? ''),
                                'owner_prodi'       => (string) ($doc['owner_prodi'] ?? ''),
                                'owner_kelas'       => (string) ($doc['owner_kelas'] ?? ''),
                                'department'        => (string) ($doc['department'] ?? 'Jurusan Teknik Informatika & Komputer PNJ'),
                                'submitted_at'      => (string) ($doc['submitted_at'] ?? ''),
                                'workflow_status'   => (string) ($doc['status'] ?? 'MENUNGGU TTD'),
                                'incoming_status'   => $incomingStatus,
                                'can_accept'        => $canAccept,
                                'admin_verified'    => $isVerified,
                                'admin_verified_at' => (string) ($doc['admin_verified_at'] ?? ''),
                                'stage'             => (string) ($doc['stage'] ?? ''),
                                'signer'            => (string) ($doc['signer'] ?? ''),
                                'steps'             => $signerStages,
                            ];
                        ?>
                            <tr>
                                <td>
                                    <a href="<?= e($detailUrl) ?>" class="doc-title doc-title-link">
                                        <?= e($doc['title']) ?>
                                    </a>
                                    <div class="doc-meta font-mono">
                                        <?= e($docCode) ?> | <?= e($doc['version']) ?>
                                    </div>
                                </td>
                                <td>
                                    <div class="admin-cell-primary"><?= e($doc['submitter']) ?></div>
                                    <div class="admin-cell-secondary font-mono"><?= e($doc['submitted_at']) ?></div>
                                </td>
                                <td>
                                    <div class="admin-cell-primary fw-semibold"><?= e($doc['stage']) ?></div>
                                    <?php if (!empty($doc['signer'])): ?>
                                        <div class="admin-cell-secondary"><?= e($doc['signer']) ?></div>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if ($incomingStatus === 'PERLU REVISI'): ?>
                                        <span class="status-badge bg-status-danger text-status-danger">
                                            <i class="fa-solid fa-circle-exclamation status-badge-icon" aria-hidden="true"></i>
                                            <span class="status-badge-text">PERLU REVISI</span>
                                        </span>
                                        <div class="admin-sla-subtext">
                                            <?= e($doc['days_waiting'] ?? 'Menunggu perbaikan pengaju') ?>
                                        </div>
                                    <?php elseif ($incomingStatus === 'SELESAI'): ?>
                                        <span class="status-badge bg-status-success text-status-success">
                                            <i class="fa-solid fa-circle-check status-badge-icon" aria-hidden="true"></i>
                                            <span class="status-badge-text">SELESAI</span>
                                        </span>
                                        <div class="admin-sla-subtext">
                                            <?= e($doc['days_waiting'] ?? 'Selesai disahkan') ?>
                                        </div>
                                    <?php elseif ($isVerified): ?>
                                        <span class="status-badge bg-status-success text-status-success">
                                            <i class="fa-solid fa-circle-check status-badge-icon" aria-hidden="true"></i>
                                            <span class="status-badge-text">DITERIMA</span>
                                        </span>
                                        <div class="admin-sla-subtext">
                                            <?= e($doc['days_waiting'] ?? 'Berkas diterima') ?>
                                        </div>
                                    <?php else: ?>
                                        <span class="status-badge bg-status-warning text-status-warning">
                                            <i class="fa-solid fa-clock status-badge-icon" aria-hidden="true"></i>
                                            <span class="status-badge-text">MENUNGGU ACC ADMIN</span>
                                        </span>
                                        <?php if (!empty($doc['days_waiting'])): ?>
                                            <div class="admin-sla-subtext <?= !empty($doc['sla_alert']) ? 'is-overdue' : '' ?>">
                                                <?= e($doc['days_waiting']) ?>
                                            </div>
                                        <?php endif; ?>
                                    <?php endif; ?>
                                </td>
                                <td class="text-center">
                                    <div class="d-inline-flex align-items-center justify-content-center gap-2">
                                        <?php if ($canAccept): ?>
                                            <form action="/dokumen/terima" method="POST" class="d-inline m-0" data-confirm-accept-form data-doc-code="<?= e($docCode) ?>" data-doc-title="<?= e($doc['title']) ?>">
                                                <?= \App\Helpers\Csrf::field() ?>
                                                <input type="hidden" name="doc_id" value="<?= e($docCode) ?>">
                                                <button type="submit" class="btn-admin-row-action" title="Terima kelengkapan berkas <?= e($docCode) ?>">
                                                    Terima
                                                </button>
                                            </form>
                                        <?php elseif ($incomingStatus === 'PERLU REVISI'): ?>
                                            <span class="admin-accepted-pill" style="background: #fef2f2; color: #b91c1c; border-color: #fecaca;" title="Menunggu perbaikan dari pengaju">
                                                <i class="fa-solid fa-rotate-left" aria-hidden="true"></i>
                                                <span>Revisi</span>
                                            </span>
                                        <?php elseif ($incomingStatus === 'SELESAI'): ?>
                                            <span class="admin-accepted-pill" title="Dokumen selesai disahkan">
                                                <i class="fa-solid fa-check-double" aria-hidden="true"></i>
                                                <span>Selesai</span>
                                            </span>
                                        <?php else: ?>
                                            <span class="admin-accepted-pill" title="Berkas sudah diterima admin">
                                                <i class="fa-solid fa-check" aria-hidden="true"></i>
                                                <span>Diterima</span>
                                            </span>
                                        <?php endif; ?>
                                        <button
                                            type="button"
                                            class="btn-admin-eye btn-admin-preview-doc"
                                            data-doc-code="<?= e($docCode) ?>"
                                            data-bs-toggle="modal"
                                            data-bs-target="#adminIncomingPreviewModal"
                                            title="Pratinjau metadata dokumen <?= e($docCode) ?>"
                                            aria-label="Pratinjau dokumen <?= e($doc['title']) ?>"
                                        >
                                            <img src="/assets/images/icon_admin_eye.svg" alt="" width="14.3172" height="10.8333" aria-hidden="true">
                                        </button>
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
            'basePath'    => '/dokumen',
            'queryParams' => $preservedParams,
            'selectId'    => 'adminIncomingPerPage',
            'ariaLabel'   => 'Navigasi halaman persetujuan dokumen masuk',
        ]); ?>
    </div>
</div>

<!-- Modal Pratinjau Dokumen Pengajuan (Header Metadata di Atas + PDF Full Width) -->
<div class="modal fade" id="adminIncomingPreviewModal" tabindex="-1" aria-labelledby="adminIncomingPreviewModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable admin-preview-dialog">
        <div class="modal-content admin-preview-modal-content">
            <div class="modal-header admin-preview-modal-header">
                <h2 class="admin-preview-modal-title mb-0" id="adminIncomingPreviewModalLabel">
                    Pratinjau Dokumen Pengajuan
                </h2>
                <button type="button" class="admin-modal-close-btn" data-bs-dismiss="modal" aria-label="Tutup pratinjau">
                    <img src="/assets/images/icon_modal_close.svg" alt="" width="13" height="13" aria-hidden="true">
                </button>
            </div>

            <div class="modal-body admin-preview-modal-body">
                <!-- Ringkasan Metadata & Identitas Pengaju (Full Width di Atas) -->
                <section class="admin-preview-summary-card" aria-label="Informasi Dokumen dan Pengaju">
                    <div class="admin-preview-summary-top">
                        <div class="admin-preview-summary-main">
                            <h3 class="admin-preview-doc-title" id="previewSheetTitle">MEMUAT JUDUL DOKUMEN...</h3>
                            <div class="admin-preview-meta-row">
                                <span class="admin-preview-meta-code font-mono" id="previewSheetMeta">DOC-2026-00000</span>
                                <span class="admin-preview-meta-sep" aria-hidden="true">&middot;</span>
                                <span class="admin-preview-meta-category" id="previewSheetCategory">Kategori: Administrasi Akademik</span>
                            </div>
                        </div>

                        <div class="admin-preview-status-group">
                            <span class="admin-sheet-status-pill" id="previewSheetAdminStatus">
                                <i class="fa-solid fa-clock" id="previewSheetAdminStatusIcon" aria-hidden="true"></i>
                                <span id="previewSheetAdminStatusText">MENUNGGU ACC ADMIN</span>
                            </span>
                            <span class="admin-sheet-status-pill is-secondary" id="previewSheetWorkflowStatus">
                                <i class="fa-solid fa-signature" aria-hidden="true"></i>
                                <span id="previewSheetWorkflowStatusText">Status TTD: MENUNGGU TTD</span>
                            </span>
                        </div>
                    </div>

                    <div class="admin-preview-owner-strip">
                        <div class="admin-preview-owner-primary">
                            <i class="fa-regular fa-user" aria-hidden="true"></i>
                            <span class="admin-preview-owner-label">Pengaju:</span>
                            <strong id="previewSheetOwner">-</strong>
                        </div>
                        <div class="admin-preview-owner-details" id="previewSheetOwnerDetail"></div>
                    </div>

                    <ul class="admin-sheet-signers-list d-none" id="previewSheetSigners"></ul>
                </section>

                <!-- Pratinjau PDF Asli Dokumen Pengajuan (Lebar Penuh) -->
                <section class="admin-preview-pdf-card" aria-label="Pratinjau Isi Dokumen PDF">
                    <div class="admin-preview-pdf-toolbar">
                        <div class="admin-preview-pdf-group">
                            <span class="admin-preview-pdf-label">
                                <i class="fa-regular fa-file-pdf" aria-hidden="true"></i>
                                <span>Pratinjau Berkas</span>
                            </span>
                            <div class="admin-preview-pdf-nav" role="group" aria-label="Navigasi halaman PDF">
                                <button type="button" class="btn-admin-pdf-ctrl" id="btnAdminPdfPrev" aria-label="Halaman sebelumnya" disabled>
                                    <i class="fa-solid fa-chevron-left" aria-hidden="true"></i>
                                </button>
                                <span class="admin-preview-pdf-badge font-mono" id="adminPdfPageBadge">HALAMAN 1 / 1</span>
                                <button type="button" class="btn-admin-pdf-ctrl" id="btnAdminPdfNext" aria-label="Halaman berikutnya" disabled>
                                    <i class="fa-solid fa-chevron-right" aria-hidden="true"></i>
                                </button>
                            </div>
                        </div>

                        <div class="admin-preview-pdf-group" role="group" aria-label="Kontrol perbesaran PDF">
                            <button type="button" class="btn-admin-pdf-ctrl" id="btnAdminPdfZoomOut" aria-label="Perkecil pratinjau" disabled>
                                <i class="fa-solid fa-minus" aria-hidden="true"></i>
                            </button>
                            <span class="admin-preview-pdf-badge font-mono" id="adminPdfZoomBadge">SKALA 100%</span>
                            <button type="button" class="btn-admin-pdf-ctrl" id="btnAdminPdfZoomIn" aria-label="Perbesar pratinjau" disabled>
                                <i class="fa-solid fa-plus" aria-hidden="true"></i>
                            </button>
                            <button type="button" class="btn-admin-pdf-fit" id="btnAdminPdfZoomFit" title="Sesuaikan lebar halaman" disabled>
                                Sesuaikan
                            </button>
                        </div>
                    </div>

                    <div class="admin-preview-pdf-stage" id="adminPreviewPdfStage">
                        <div class="admin-preview-pdf-status" id="adminPreviewPdfStatusBox" role="status" aria-live="polite">
                            <i class="fa-solid fa-spinner fa-spin fs-4 text-primary" id="adminPreviewPdfStatusIcon" aria-hidden="true"></i>
                            <span id="adminPreviewPdfStatusText">Memuat pratinjau dokumen PDF…</span>
                        </div>
                        <canvas id="adminPreviewPdfCanvas" class="admin-preview-pdf-canvas d-none" aria-label="Pratinjau dokumen PDF pengajuan"></canvas>
                        <iframe
                            id="adminPreviewPdfFrame"
                            class="admin-preview-pdf-iframe d-none"
                            title="Pratinjau PDF Dokumen Pengajuan"
                            src="about:blank"
                        ></iframe>
                    </div>
                </section>
            </div>

            <div class="modal-footer admin-preview-modal-footer">
                <button type="button" class="btn-doc-filter-reset" data-bs-dismiss="modal">Tutup</button>
                <span class="admin-accepted-pill d-none" id="modalAlreadyAcceptedBadge">
                    <i class="fa-solid fa-circle-check" aria-hidden="true"></i>
                    <span>Berkas Sudah Diterima</span>
                </span>
                <form action="/dokumen/terima" method="POST" id="modalAcceptForm" class="m-0">
                    <?= \App\Helpers\Csrf::field() ?>
                    <input type="hidden" name="doc_id" id="modalAcceptDocId" value="">
                    <button type="submit" class="btn-admin-modal-accept" id="modalAcceptSubmitBtn">
                        Terima Dokumen
                    </button>
                </form>
            </div>
        </div>
    </div>
</div>

<!-- Modal Konfirmasi Penerimaan Berkas -->
<div class="modal fade" id="adminAcceptConfirmModal" tabindex="-1" aria-labelledby="adminAcceptConfirmModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="modal-title fs-5 fw-bold mb-0" id="adminAcceptConfirmModalLabel">Konfirmasi Penerimaan Berkas</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body">
                <p class="mb-2">Apakah Anda yakin ingin menerima berkas pengajuan berikut?</p>
                <div class="p-3 rounded-3 bg-light border">
                    <div class="fw-semibold" id="confirmAcceptDocTitle">-</div>
                    <div class="small text-muted font-mono" id="confirmAcceptDocCode">-</div>
                </div>
                <p class="small text-muted mt-2 mb-0">Setelah diterima, berkas akan langsung diteruskan ke antrean penandatangan berwenang dan dicatat di log audit.</p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Batal</button>
                <button type="button" class="btn btn-primary" id="btnConfirmAdminAccept">Ya, Terima Berkas</button>
            </div>
        </div>
    </div>
</div>

<script id="adminIncomingPreviewData" type="application/json"><?= json_encode($previewPayloads, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?></script>
