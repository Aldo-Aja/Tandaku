<?php
$superAdminView = !empty($isSuperAdmin);
$scopedProdi = is_string($prodiScope ?? null) ? trim((string) $prodiScope) : '';
$roleCountLabel = $superAdminView ? '3 Peran Sistem' : '2 Peran Sistem';
?>
<div class="role-management-page">
    <!-- Header Halaman Role Management -->
    <div class="page-header-strip mb-4">
        <div class="d-flex flex-wrap align-items-start justify-content-between gap-3">
            <div>
                <span class="page-eyebrow">ADMINISTRASI &amp; SISTEM JURUSAN TIK</span>
                <h1 class="page-title mb-1">Manajemen Peran</h1>
                <p class="page-subtitle mb-0">
                    <?= $superAdminView
                        ? 'Konfigurasi hak akses pengguna, pemetaan jabatan, dan matriks wewenang tanda tangan digital Jurusan TIK.'
                        : 'Kelola akun mahasiswa dan dosen pembimbing pada Program Studi ' . e($scopedProdi !== '' ? $scopedProdi : 'Anda') . '.' ?>
                </p>
            </div>
            <?php if (!$superAdminView && $scopedProdi !== ''): ?>
                <span class="role-prodi-scope-pill">
                    <i class="fa-solid fa-building-columns" aria-hidden="true"></i>
                    <span>Cakupan Prodi: <?= e($scopedProdi) ?></span>
                </span>
            <?php endif; ?>
        </div>
    </div>

    <!-- Ringkasan Statistik Peran (Mobile: KPI Pill Baru, Desktop: Asli) -->
    <div class="d-md-none d-grid gap-2 mb-3" aria-label="Ringkasan statistik peran">
        <?php partial('metric-card', [
            'label'   => 'TOTAL PERAN',
            'value'   => (string) ($summary['total_roles'] ?? '0 Peran'),
            'sub'     => 'Peran terdaftar di sistem',
            'icon'    => 'fa-solid fa-layer-group',
            'tone'    => 'purple',
            'variant' => 'mobile',
        ]); ?>
        <?php partial('metric-card', [
            'label'   => 'TOTAL PENGGUNA',
            'value'   => (string) ($summary['total_users'] ?? '0 Akun'),
            'sub'     => 'Akun civitas akademika',
            'icon'    => 'fa-regular fa-user',
            'tone'    => 'amber',
            'variant' => 'mobile',
        ]); ?>
        <?php partial('metric-card', [
            'label'   => 'PERAN AKTIF',
            'value'   => (string) ($summary['active_roles'] ?? '0 Aktif'),
            'sub'     => 'Peran aktif beroperasi',
            'icon'    => 'fa-solid fa-shield-halved',
            'tone'    => 'emerald',
            'variant' => 'mobile',
        ]); ?>
    </div>

    <div class="role-summary-strip d-none d-md-grid" aria-label="Ringkasan statistik peran">
        <div class="role-summary-card">
            <div class="metric-item-head">
                <span class="role-summary-label">TOTAL PERAN</span>
                <span class="metric-icon-badge is-purple"><i class="fa-solid fa-layer-group" aria-hidden="true"></i></span>
            </div>
            <div class="role-summary-val"><?= e($summary['total_roles']) ?></div>
            <span class="summary-card-sub">Peran terdaftar di sistem</span>
        </div>
        <div class="role-summary-card">
            <div class="metric-item-head">
                <span class="role-summary-label">TOTAL PENGGUNA</span>
                <span class="metric-icon-badge is-amber"><i class="fa-regular fa-user" aria-hidden="true"></i></span>
            </div>
            <div class="role-summary-val font-mono"><?= e($summary['total_users']) ?></div>
            <span class="summary-card-sub">Akun civitas akademika</span>
        </div>
        <div class="role-summary-card">
            <div class="metric-item-head">
                <span class="role-summary-label">PERAN AKTIF</span>
                <span class="metric-icon-badge is-emerald"><i class="fa-solid fa-shield-halved" aria-hidden="true"></i></span>
            </div>
            <div class="role-summary-val is-active-metric"><?= e($summary['active_roles']) ?></div>
            <span class="summary-card-sub">Peran aktif beroperasi</span>
        </div>
    </div>

    <!-- Tabel 1: Daftar Peran Terdaftar -->
    <div class="card card-custom p-0 overflow-hidden mb-5 role-table-card">
        <div class="card-header py-3 px-4">
            <div class="d-flex align-items-center justify-content-between flex-wrap gap-2">
                <div>
                    <h2 class="card-title-main mb-0 role-section-title">Daftar Peran Terdaftar</h2>
                    <p class="mb-0 role-section-desc">Struktur hak akses akun civitas akademika dalam sistem Tandaku</p>
                </div>
                <span class="font-mono role-count-badge">
                    <?= e($roleCountLabel) ?>
                </span>
            </div>
        </div>

        <div class="card-body p-0">
            <!-- Kartu Peran Khusus Mobile (d-md-none) -->
            <div class="d-md-none mob-doc-page-list">
                <div class="mob-doc-list">
                    <?php foreach ($roles as $role): ?>
                        <article class="mob-doc-item">
                            <div class="mob-doc-item-top">
                                <span class="tier-badge <?= e($role['tier_class']) ?>"><?= e($role['tier']) ?></span>
                                <span class="badge-status-active">
                                    <i class="fa-solid fa-circle-check" aria-hidden="true"></i>
                                    <span><?= e($role['status']) ?></span>
                                </span>
                            </div>
                            <a href="<?= e($role['url']) ?>" class="mob-doc-title"><?= e($role['name']) ?></a>
                            <div class="mob-doc-meta-row">
                                <span><?= e($role['description']) ?></span>
                            </div>
                            <div class="mob-doc-item-foot">
                                <span class="mob-doc-ver font-mono"><?= e((string) $role['users_count']) ?> Pengguna</span>
                                <a href="<?= e($role['url']) ?>" class="mob-doc-action-btn is-primary">
                                    Buka <i class="fa-solid fa-chevron-right" aria-hidden="true"></i>
                                </a>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>
            </div>

            <!-- Tabel Desktop (100% Asli, d-none d-md-block) -->
            <div class="table-responsive d-none d-md-block">
                <table class="table document-table role-list-table mb-0 align-middle">
                    <thead>
                        <tr>
                            <th scope="col" style="width: 25%;">PERAN</th>
                            <th scope="col" class="text-center" style="width: 11%;">PENGGUNA</th>
                            <th scope="col" style="width: 15%;">TINGKAT AKSES</th>
                            <th scope="col" style="width: 30%;">TUGAS UTAMA</th>
                            <th scope="col" class="text-center" style="width: 10%;">STATUS</th>
                            <th scope="col" class="text-center" style="width: 9%;">AKSI</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($roles as $role): ?>
                            <tr>
                                <td>
                                    <div class="fw-bold text-body role-name-text"><?= e($role['name']) ?></div>
                                    <div class="text-muted role-desc-text"><?= e($role['description']) ?></div>
                                </td>
                                <td class="text-center font-mono fw-semibold text-secondary">
                                    <?= e((string) $role['users_count']) ?>
                                </td>
                                <td>
                                    <span class="tier-badge <?= e($role['tier_class']) ?>">
                                        <?= e($role['tier']) ?>
                                    </span>
                                </td>
                                <td>
                                    <span class="text-body role-tasks-text"><?= e($role['main_tasks']) ?></span>
                                </td>
                                <td class="text-center">
                                    <span class="badge-status-active">
                                        <i class="fa-solid fa-circle-check" aria-hidden="true"></i>
                                        <span><?= e($role['status']) ?></span>
                                    </span>
                                </td>
                                <td class="text-center">
                                    <a href="<?= e($role['url']) ?>" class="btn btn-outline-role">Buka</a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- Bagian 2: Matriks Hak Akses Tugas -->
    <div class="d-flex align-items-center justify-content-between mb-3">
        <div>
            <h2 class="section-card-title mb-1 role-matrix-heading">Hak Akses Tugas</h2>
            <p class="text-muted mb-0 role-section-desc">Matriks wewenang dan pembagian tugas antar peran pengguna di lingkungan Tandaku.</p>
        </div>
    </div>

    <!-- Tabel 2: Matriks Wewenang & Tugas -->
    <div class="card card-custom p-0 overflow-hidden mb-4 role-table-card">
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table matrix-table mb-0 align-middle">
                    <thead>
                        <tr>
                            <th scope="col" style="width: <?= $superAdminView ? '36%' : '44%' ?>;">TUGAS / HAK AKSES</th>
                            <th scope="col" class="text-center" style="width: 16%;">MAHASISWA</th>
                            <th scope="col" class="text-center" style="width: 18%;">DOSEN PEMBIMBING</th>
                            <th scope="col" class="text-center" style="width: 15%;">ADMIN PRODI</th>
                            <?php if ($superAdminView): ?>
                                <th scope="col" class="text-center" style="width: 15%;">SUPER ADMIN</th>
                            <?php endif; ?>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($matrix as $row): ?>
                            <tr>
                                <td class="fw-semibold text-body"><?= e($row['task']) ?></td>
                                <td class="text-center font-mono"><?php if (!empty($row['mahasiswa'])): ?><span class="matrix-check" title="Diizinkan">✓</span><?php else: ?><span class="matrix-dash" title="Tidak Diizinkan">-</span><?php endif; ?></td>
                                <td class="text-center font-mono"><?php if (!empty($row['dosen'])): ?><span class="matrix-check" title="Diizinkan">✓</span><?php else: ?><span class="matrix-dash" title="Tidak Diizinkan">-</span><?php endif; ?></td>
                                <td class="text-center font-mono"><?php if (!empty($row['admin_prodi'])): ?><span class="matrix-check" title="Diizinkan">✓</span><?php else: ?><span class="matrix-dash" title="Tidak Diizinkan">-</span><?php endif; ?></td>
                                <?php if ($superAdminView): ?>
                                    <td class="text-center font-mono"><?php if (!empty($row['admin'])): ?><span class="matrix-check" title="Diizinkan">✓</span><?php else: ?><span class="matrix-dash" title="Tidak Diizinkan">-</span><?php endif; ?></td>
                                <?php endif; ?>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
