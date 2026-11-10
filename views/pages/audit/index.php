<div class="audit-trail-page">
    <div class="audit-header-section mb-4">
        <span class="audit-category-label">ADMIN JURUSAN TIK</span>
        <h1 class="page-title mb-1">Dashboard (Audit Trail Hash)</h1>
        <p class="page-subtitle mb-0">Pelacakan integritas rantai kriptografi berkas digital dan metrik waktu proses Jurusan TIK.</p>
    </div>

    <!-- Ringkasan metrik audit -->
    <div class="row g-4 mb-4">
        <div class="col-12 col-md-4">
            <div class="audit-summary-card">
                <div class="d-flex align-items-center justify-content-between">
                    <div>
                        <span class="summary-card-label font-mono">TOTAL DOKUMEN</span>
                        <div class="summary-card-val"><?= e($summary['total_documents']) ?></div>
                    </div>
                    <div class="summary-card-icon-box" aria-hidden="true">
                        <i class="fa-regular fa-copy"></i>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-12 col-md-4">
            <div class="audit-summary-card">
                <div class="d-flex align-items-center justify-content-between">
                    <div>
                        <span class="summary-card-label">RATA-RATA DURASI</span>
                        <div class="summary-card-val"><?= e($summary['average_duration']) ?></div>
                    </div>
                    <div class="summary-card-icon-box" aria-hidden="true">
                        <i class="fa-regular fa-clock"></i>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-12 col-md-4">
            <div class="audit-summary-card">
                <div class="d-flex align-items-center justify-content-between">
                    <div>
                        <span class="summary-card-label">NYANGKUT</span>
                        <div class="summary-card-val text-danger-soft"><?= e($summary['stuck_documents']) ?></div>
                    </div>
                    <div class="summary-card-icon-box icon-warning" aria-hidden="true">
                        <i class="fa-regular fa-file-lines"></i>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Durasi tunggu per tahap -->
    <div class="audit-panel-card mb-4 p-4">
        <div class="panel-header mb-4">
            <h2 class="panel-title mb-1" style="font-size: 15px; font-weight: 700;">Durasi tunggu per tahap</h2>
            <p class="panel-subtitle mb-0">Analisis waktu tunggu rata-rata dokumen pada setiap jenjang verifikasi civitas akademika.</p>
        </div>

        <div class="stage-duration-list">
            <?php foreach ($stageDurations as $stage): ?>
                <div class="stage-duration-item d-flex align-items-center gap-3 mb-3">
                    <div class="stage-name-col">
                        <span class="stage-name-text"><?= e($stage['stage']) ?></span>
                    </div>

                    <div class="stage-meter-track flex-grow-1">
                        <div class="stage-meter-fill" style="width: <?= (int)$stage['percentage'] ?>%; background-color: <?= e($stage['color']) ?>;"></div>
                    </div>

                    <div class="stage-val-col text-end">
                        <span class="stage-val-text font-bold" style="color: <?= e($stage['text_color']) ?>;">
                            <?= e($stage['duration']) ?>
                        </span>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>

    <!-- Riwayat audit log rantai hash -->
    <div class="card card-custom p-0 overflow-hidden shadow-sm">
        <div class="card-header bg-white border-bottom py-3 px-4">
            <div class="d-flex align-items-center justify-content-between">
                <h2 class="card-title-main mb-0" style="font-size: 15px; font-weight: 700;">Riwayat rantai hash SHA-256</h2>
                <span class="text-muted small">Log Audit Imutabel &amp; At-rest</span>
            </div>
        </div>

        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table document-table mb-0 align-middle">
                    <thead>
                        <tr>
                            <th scope="col" style="width: 18%;">ID LOG</th>
                            <th scope="col" style="width: 22%;">PENGGUNA</th>
                            <th scope="col" style="width: 28%;">AKTIVITAS</th>
                            <th scope="col" style="width: 22%;">CHAIN HASH SHA-256</th>
                            <th scope="col" class="text-center" style="width: 10%;">STATUS</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($auditLogs)): ?>
                            <tr>
                                <td colspan="5" class="text-center py-5 text-muted">
                                    <i class="fa-solid fa-link-slash fa-2x mb-2 text-muted"></i>
                                    <p class="mb-0">Belum ada riwayat audit log tercatat.</p>
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($auditLogs as $log): ?>
                                <tr>
                                    <td>
                                        <div class="log-id-code font-mono fw-bold"><?= e($log['log_id']) ?></div>
                                        <div class="log-timestamp font-mono text-muted small"><?= e($log['timestamp']) ?></div>
                                    </td>

                                    <td>
                                        <div class="log-user-name fw-bold text-body"><?= e($log['user_name']) ?></div>
                                        <div class="log-user-role text-muted small"><?= e($log['user_role']) ?></div>
                                    </td>

                                    <td>
                                        <span class="log-activity-text text-body"><?= e($log['activity']) ?></span>
                                    </td>

                                    <td>
                                        <div class="chain-hash-pill font-mono">
                                            <?= e($log['chain_hash']) ?>
                                        </div>
                                    </td>

                                    <td class="text-center">
                                        <?php if ($log['status_type'] === 'success'): ?>
                                            <span class="status-badge bg-status-success text-status-success">
                                                <?= e($log['status']) ?>
                                            </span>
                                        <?php elseif ($log['status_type'] === 'processing'): ?>
                                            <span class="status-badge bg-status-processing text-status-processing">
                                                <?= e($log['status']) ?>
                                            </span>
                                        <?php else: ?>
                                            <span class="status-badge bg-status-warning text-status-warning">
                                                <?= e($log['status']) ?>
                                            </span>
                                        <?php endif; ?>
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
