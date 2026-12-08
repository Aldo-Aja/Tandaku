<?php
$extraStyles = $extraStyles ?? ['/assets/css/admin-monitoring.css'];
$extraScripts = $extraScripts ?? ['/assets/js/admin-monitoring.js'];
$activeSearchQuery = isset($searchQuery) && is_string($searchQuery) ? trim($searchQuery) : '';
if (!isset($signerDurations) || !is_array($signerDurations)) {
    $signerDurations = \App\Services\SigningDurationEstimator::signerAverages(
        \App\Models\Document::resolveAdminProdiScope(\App\Helpers\Auth::user() ?? []),
        null
    );
}

$baseUrl = $auditBasePath ?? '/dashboard';
$signerPag = $signerPagination ?? [
    'total'       => count($signerDurations),
    'per_page'    => 5,
    'per_options' => [5, 10, 25, 50],
    'page'        => 1,
    'total_pages' => 1,
    'from'        => !empty($signerDurations) ? 1 : 0,
    'to'          => count($signerDurations),
    'sort'        => 'asc',
];
$auditPag = $auditPagination ?? [
    'total'       => count($auditLogs ?? []),
    'per_page'    => 5,
    'per_options' => [5, 10, 25, 50],
    'page'        => 1,
    'total_pages' => 1,
    'from'        => !empty($auditLogs) ? 1 : 0,
    'to'          => count($auditLogs ?? []),
    'sort'        => 'desc',
];

$signerPreservedParams = array_filter([
    'q'        => $activeSearchQuery !== '' ? $activeSearchQuery : null,
    'page'     => (int) ($auditPag['page'] ?? 1),
    'per_page' => (int) ($auditPag['per_page'] ?? 5),
], static fn($v): bool => $v !== null && $v !== '');

$auditPreservedParams = array_filter([
    'q'               => $activeSearchQuery !== '' ? $activeSearchQuery : null,
    'signer_page'     => (int) ($signerPag['page'] ?? 1),
    'signer_per_page' => (int) ($signerPag['per_page'] ?? 5),
], static fn($v): bool => $v !== null && $v !== '');
?>
<?php
$auditAuthUser = \App\Helpers\Auth::user() ?? [];
$auditProdiScope = \App\Models\Document::resolveAdminProdiScope($auditAuthUser);
$auditEyebrow = ($auditProdiScope !== null && $auditProdiScope !== '')
    ? 'ADMIN PRODI · ' . strtoupper($auditProdiScope)
    : 'SUPER ADMIN JURUSAN TIK';
$auditSubtitle = ($auditProdiScope !== null && $auditProdiScope !== '')
    ? 'Pelacakan integritas rantai kriptografi berkas digital dan metrik waktu proses Program Studi ' . $auditProdiScope
    : 'Pelacakan integritas rantai kriptografi berkas digital dan metrik waktu proses Jurusan TIK';
?>
<div class="audit-trail-page">
    <div class="audit-header-section mb-4">
        <span class="audit-category-label"><?= e($auditEyebrow) ?></span>
        <h1 class="page-title mb-1">Dasbor (Jejak Audit Hash)</h1>
        <p class="page-subtitle mb-0"><?= e($auditSubtitle) ?></p>
    </div>

    <!-- Ringkasan metrik audit (Mobile: KPI Pill Baru, Desktop: Asli) -->
    <div class="d-md-none d-grid gap-2 mb-3">
        <?php partial('metric-card', [
            'label'   => 'TOTAL DOKUMEN',
            'value'   => (string) ($summary['total_documents'] ?? '0'),
            'sub'     => 'Dokumen terdaftar di sistem',
            'icon'    => 'fa-regular fa-folder-open',
            'tone'    => 'purple',
            'variant' => 'mobile',
        ]); ?>
        <?php partial('metric-card', [
            'label'   => 'RATA-RATA DURASI',
            'value'   => (string) ($summary['average_duration'] ?? '-'),
            'sub'     => 'Rata-rata waktu proses berkas',
            'icon'    => 'fa-regular fa-clock',
            'tone'    => 'amber',
            'variant' => 'mobile',
        ]); ?>
        <?php partial('metric-card', [
            'label'   => 'TERTAHAN SLA',
            'value'   => (string) ($summary['stuck_documents'] ?? '0'),
            'sub'     => 'Melewati batas SLA prodi',
            'icon'    => 'fa-solid fa-triangle-exclamation',
            'tone'    => 'rose',
            'variant' => 'mobile',
        ]); ?>
    </div>

    <div class="row g-2 g-md-4 mb-3 mb-md-4 audit-summary-strip d-none d-md-flex">
        <div class="col-4">
            <div class="audit-summary-card audit-metric-clean">
                <div class="metric-item-head">
                    <span class="summary-card-label">TOTAL DOKUMEN</span>
                    <span class="metric-icon-badge is-purple"><i class="fa-regular fa-folder-open" aria-hidden="true"></i></span>
                </div>
                <div class="summary-card-val"><?= e($summary['total_documents']) ?></div>
                <span class="summary-card-sub">Dokumen terdaftar di sistem</span>
            </div>
        </div>

        <div class="col-4">
            <div class="audit-summary-card audit-metric-clean">
                <div class="metric-item-head">
                    <span class="summary-card-label">RATA-RATA DURASI</span>
                    <span class="metric-icon-badge is-amber"><i class="fa-regular fa-clock" aria-hidden="true"></i></span>
                </div>
                <div class="summary-card-val"><?= e($summary['average_duration']) ?></div>
                <span class="summary-card-sub">Rata-rata waktu proses berkas</span>
            </div>
        </div>

        <div class="col-4">
            <div class="audit-summary-card audit-metric-clean">
                <div class="metric-item-head">
                    <span class="summary-card-label">TERTAHAN SLA</span>
                    <span class="metric-icon-badge is-rose"><i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i></span>
                </div>
                <div class="summary-card-val audit-metric-stuck"><?= e($summary['stuck_documents']) ?></div>
                <span class="summary-card-sub">Melewati batas SLA prodi</span>
            </div>
        </div>
    </div>

    <!-- Durasi tunggu per tahap (Figma 54:3820) -->
    <section class="audit-panel-card audit-stage-card mb-4" aria-labelledby="stageDurationTitle">
        <div class="panel-header mb-3">
            <h2 class="panel-title mb-1" id="stageDurationTitle">Durasi tunggu per tahap</h2>
            <p class="panel-subtitle mb-0">Analisis waktu tunggu rata-rata dokumen pada setiap jenjang verifikasi civitas akademika.</p>
        </div>

        <div class="stage-duration-list">
            <?php foreach ($stageDurations as $stage): ?>
                <div class="stage-duration-item">
                    <div class="stage-name-col">
                        <span class="stage-name-text"><?= e($stage['stage']) ?></span>
                    </div>

                    <div class="stage-meter-track flex-grow-1" role="progressbar" aria-label="<?= e($stage['stage']) ?>" aria-valuenow="<?= (int) $stage['percentage'] ?>" aria-valuemin="0" aria-valuemax="100">
                        <div class="stage-meter-fill" style="width: <?= (int) $stage['percentage'] ?>%; background-color: <?= e($stage['color']) ?>;"></div>
                    </div>

                    <div class="stage-val-col text-end">
                        <span class="stage-val-text"><?= e($stage['duration']) ?></span>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </section>

    <!-- Rata-rata durasi tanda tangan per dosen (Fase 2) -->
    <section class="card card-custom audit-panel-card audit-signer-card p-0 overflow-hidden mb-4" id="signerDurationSection" aria-labelledby="signerDurationTitle">
        <div class="card-header bg-white border-0 py-3 px-4">
            <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
                <div>
                    <h2 class="card-title-main mb-1" id="signerDurationTitle">Rata-Rata Durasi TTD per Dosen</h2>
                    <p class="panel-subtitle mb-0">Kecepatan penyelesaian tanda tangan berjenjang berdasarkan riwayat berkas yang telah disahkan.</p>
                </div>
                <div class="audit-header-actions">
                    <a href="/audit-trail/durasi-dosen" class="btn-dashboard-see-all">Lihat Semua</a>
                </div>
            </div>
        </div>

        <div class="card-body p-0">
            <?php if (empty($signerDurations)): ?>
                <div class="audit-signer-empty text-center">
                    <i class="fa-regular fa-clock fa-2x mb-2 text-muted d-block" aria-hidden="true"></i>
                    <p class="mb-0">Belum ada riwayat pengesahan selesai untuk menghitung rata-rata durasi TTD per dosen.</p>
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
                                $prodiPosLabel = !empty($prodiPosParts) ? implode(' · ', $prodiPosParts) : 'Dosen Penandatangan';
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
            'pagination'   => $signerPag,
            'basePath'     => $baseUrl,
            'queryParams'  => $signerPreservedParams,
            'pageParam'    => 'signer_page',
            'perPageParam' => 'signer_per_page',
            'fragment'     => 'signerDurationSection',
            'selectId'     => 'signerDurationPerPage',
            'ariaLabel'    => 'Navigasi halaman rata-rata durasi TTD per dosen',
        ]); ?>
    </section>

    <!-- Riwayat audit log rantai hash (Figma 54:3839) -->
    <section class="card card-custom audit-log-card p-0 overflow-hidden" id="auditLogSection" aria-labelledby="auditLogTableTitle">
        <div class="card-header bg-white border-0 py-3 px-4">
            <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
                <div>
                    <div class="d-flex align-items-center flex-wrap gap-2">
                        <h2 class="card-title-main mb-1" id="auditLogTableTitle">Riwayat rantai hash SHA-256</h2>
                        <?php if ($activeSearchQuery !== ''): ?>
                            <a href="/dashboard" class="doc-search-chip mb-1" title="Hapus kata kunci pencarian">
                                <span>Pencarian: &ldquo;<?= e($activeSearchQuery) ?>&rdquo;</span>
                                <i class="fa-solid fa-xmark" aria-hidden="true"></i>
                            </a>
                        <?php endif; ?>
                    </div>
                    <p class="panel-subtitle mb-0">Catatan Audit Permanen &amp; Terenkripsi</p>
                </div>
                <div class="audit-header-actions">
                    <a href="/audit-trail/riwayat" class="btn-dashboard-see-all">Lihat Semua</a>
                </div>
            </div>
        </div>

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
                                <td colspan="5" class="text-center py-5 text-muted">
                                    <i class="fa-solid fa-link-slash fa-2x mb-2 text-muted" aria-hidden="true"></i>
                                    <p class="mb-2">
                                        <?= $activeSearchQuery !== ''
                                            ? 'Tidak ada catatan audit yang sesuai dengan kata kunci pencarian.'
                                            : 'Belum ada riwayat catatan audit tercatat.' ?>
                                    </p>
                                    <?php if ($activeSearchQuery !== ''): ?>
                                        <a href="/dashboard" class="btn-doc-filter-reset">Atur Ulang Pencarian</a>
                                    <?php endif; ?>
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
            'pagination'  => $auditPag,
            'basePath'    => $baseUrl,
            'queryParams' => $auditPreservedParams,
            'fragment'    => 'auditLogSection',
            'selectId'    => 'auditLogPerPage',
            'ariaLabel'   => 'Navigasi halaman riwayat rantai hash SHA-256',
        ]); ?>
    </section>
</div>
