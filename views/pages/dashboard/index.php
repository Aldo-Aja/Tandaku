<?php
$roleLabels = [
    'admin_jurusan'        => 'Admin Jurusan TIK',
    'dosen'                => 'Dosen / Penandatangan',
    'mahasiswa_berpangkat' => 'Mahasiswa Berpangkat',
    'mahasiswa'            => 'Mahasiswa',
];
$displayRole = $roleLabels[$userRole ?? 'mahasiswa'] ?? 'Mahasiswa';
?>
<div class="dashboard-page">
    <div class="page-header-strip mb-4">
        <span class="page-eyebrow">DASBOR <?= strtoupper(e($displayRole)) ?></span>
        <h1 class="page-title">Selamat datang, <?= e($userName ?? 'Pengguna') ?></h1>
        <p class="page-subtitle"><?= e($displayRole) ?> | Jurusan Teknik Informatika & Komputer PNJ</p>
    </div>

    <!-- Ringkasan metrik -->
    <div class="dashboard-metrics-strip mb-4">
        <div class="metric-item">
            <span class="metric-label"><?= e($metrics['total']['label'] ?? 'TOTAL PENGAJUAN') ?></span>
            <div class="metric-value"><?= e($metrics['total']['count'] ?? '8 Berkas') ?></div>
            <span class="metric-sub"><?= e($metrics['total']['sub'] ?? 'Dokumen terdaftar di sistem') ?></span>
        </div>

        <div class="metric-item">
            <span class="metric-label"><?= e($metrics['waiting']['label'] ?? 'MENUNGGU TTD') ?></span>
            <div class="metric-value"><?= e($metrics['waiting']['count'] ?? '2 Berkas') ?></div>
            <span class="metric-sub"><?= e($metrics['waiting']['sub'] ?? 'Dalam antrean verifikasi dosen') ?></span>
        </div>

        <div class="metric-item">
            <span class="metric-label"><?= e($metrics['revision']['label'] ?? 'PERLU REVISI') ?></span>
            <div class="metric-value"><?= e($metrics['revision']['count'] ?? '1 Berkas') ?></div>
            <span class="metric-sub"><?= e($metrics['revision']['sub'] ?? 'REV-8801 | Perlu perbaikan berkas') ?></span>
        </div>

        <div class="metric-item">
            <span class="metric-label"><?= e($metrics['completed']['label'] ?? 'SELESAI DISAHKAN') ?></span>
            <div class="metric-value"><?= e($metrics['completed']['count'] ?? '5 Berkas') ?></div>
            <span class="metric-sub"><?= e($metrics['completed']['sub'] ?? 'Dokumen sah & terenkripsi') ?></span>
        </div>
    </div>

    <!-- Tombol aksi cepat -->
    <div class="dashboard-action-tiles-row mb-5">
        <a href="/ajukan" class="action-tile-btn" title="Ajukan Dokumen Baru">
            <img src="/assets/images/icon_ajukan.svg" alt="Ikon Ajukan" class="action-tile-svg-ajukan">
            <span class="action-tile-label">AJUKAN</span>
        </a>

        <a href="/minta" class="action-tile-btn" title="Minta Pengesahan">
            <img src="/assets/images/icon_meminta.svg" alt="Ikon Meminta" class="action-tile-svg-meminta">
            <span class="action-tile-label">MEMINTA</span>
        </a>
    </div>

    <!-- Tabel pengajuan aktif -->
    <div class="dashboard-section-card">
        <div class="section-card-header d-flex justify-content-between align-items-center mb-3">
            <h2 class="section-card-title mb-0">Semua pengajuan</h2>
            <div class="d-flex align-items-center gap-2">
                <span class="text-muted small">Total 8 dokumen</span>
            </div>
        </div>

        <div class="table-responsive">
            <table class="table document-table mb-0 align-middle">
                <thead>
                    <tr>
                        <th scope="col" style="width: 32%;">DOKUMEN</th>
                        <th scope="col" style="width: 14%;">DIAJUKAN PADA</th>
                        <th scope="col" style="width: 26%;">TAHAP SAAT INI</th>
                        <th scope="col" style="width: 16%;">STATUS</th>
                        <th scope="col" class="text-end" style="width: 12%;">AKSI</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($documents)): ?>
                        <tr>
                            <td colspan="5" class="text-center py-5 text-muted">
                                <i class="fa-solid fa-folder-open fs-3 d-block mb-2 text-faint"></i>
                                Belum ada pengajuan dokumen aktif.
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($documents as $doc): ?>
                            <tr>
                                <td>
                                    <div class="doc-title"><?= e($doc['title']) ?></div>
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

                                <td>
                                    <?php partial('status-badge', ['status' => $doc['status']]); ?>
                                </td>

                                <td class="text-end">
                                    <a href="<?= e($doc['action_url']) ?>" class="btn btn-secondary-custom">
                                        <?= e($doc['action_label']) ?>
                                    </a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
