<?php
$extraStyles = $extraStyles ?? ['/assets/css/admin-monitoring.css'];
$extraScripts = $extraScripts ?? ['/assets/js/admin-monitoring.js'];
$activeSearchQuery = isset($searchQuery) && is_string($searchQuery) ? trim($searchQuery) : '';
?>
<div class="audit-trail-page">
    <div class="audit-header-section mb-4">
        <span class="audit-category-label">ADMIN JURUSAN TIK</span>
        <h1 class="page-title mb-1">Dashboard (Audit Trail Hash)</h1>
        <p class="page-subtitle mb-0">Pelacakan integritas rantai kriptografi berkas digital dan metrik waktu proses Jurusan TIK</p>
    </div>

    <!-- Ringkasan metrik audit (Figma 54:3807) -->
    <div class="row g-4 mb-4">
        <div class="col-12 col-md-4">
            <div class="audit-summary-card audit-metric-clean">
                <span class="summary-card-label">TOTAL DOKUMEN</span>
                <div class="summary-card-val"><?= e($summary['total_documents']) ?></div>
            </div>
        </div>

        <div class="col-12 col-md-4">
            <div class="audit-summary-card audit-metric-clean">
                <span class="summary-card-label">RATA-RATA DURASI</span>
                <div class="summary-card-val"><?= e($summary['average_duration']) ?></div>
            </div>
        </div>

        <div class="col-12 col-md-4">
            <div class="audit-summary-card audit-metric-clean">
                <span class="summary-card-label">NYANGKUT</span>
                <div class="summary-card-val audit-metric-stuck"><?= e($summary['stuck_documents']) ?></div>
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

    <!-- Riwayat audit log rantai hash (Figma 54:3839) -->
    <section class="card card-custom audit-log-card p-0 overflow-hidden" aria-labelledby="auditLogTableTitle">
        <div class="card-header bg-white border-0 py-3 px-4">
            <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
                <div class="d-flex align-items-center flex-wrap gap-2">
                    <h2 class="card-title-main mb-0" id="auditLogTableTitle">Riwayat rantai hash SHA-256</h2>
                    <?php if ($activeSearchQuery !== ''): ?>
                        <a href="/dashboard" class="doc-search-chip" title="Hapus kata kunci pencarian">
                            <span>Pencarian: &ldquo;<?= e($activeSearchQuery) ?>&rdquo;</span>
                            <i class="fa-solid fa-xmark" aria-hidden="true"></i>
                        </a>
                    <?php endif; ?>
                </div>
                <span class="audit-log-caption">Log Audit Imutabel &amp; At-rest</span>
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
                            <th scope="col" style="width: 21%;">CHAIN HASH SHA-256</th>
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
                                            ? 'Tidak ada catatan audit log yang sesuai dengan kata kunci pencarian.'
                                            : 'Belum ada riwayat audit log tercatat.' ?>
                                    </p>
                                    <?php if ($activeSearchQuery !== ''): ?>
                                        <a href="/dashboard" class="btn-doc-filter-reset">Reset Pencarian</a>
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
    </section>
</div>
