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
            <div class="page-header-actions d-flex align-items-center flex-wrap gap-2">
                <?php partial('header-search', ['searchAction' => $searchAction ?? '/peran']); ?>
                <?php if (!$superAdminView && $scopedProdi !== ''): ?>
                    <span class="role-prodi-scope-pill">
                        <i class="fa-solid fa-building-columns" aria-hidden="true"></i>
                        <span>Cakupan Prodi: <?= e($scopedProdi) ?></span>
                    </span>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Ringkasan Statistik Peran -->
    <div class="role-summary-strip" aria-label="Ringkasan statistik peran">
        <div class="role-summary-card">
            <span class="role-summary-label">TOTAL PERAN</span>
            <div class="role-summary-val"><?= e($summary['total_roles']) ?></div>
        </div>
        <div class="role-summary-card">
            <span class="role-summary-label">TOTAL PENGGUNA</span>
            <div class="role-summary-val font-mono"><?= e($summary['total_users']) ?></div>
        </div>
        <div class="role-summary-card">
            <span class="role-summary-label">PERAN AKTIF</span>
            <div class="role-summary-val is-active-metric"><?= e($summary['active_roles']) ?></div>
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
            <div class="table-responsive">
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
                                <td class="text-center font-mono"><?php if (!empty($row['mahasiswa'])): ?><span class="matrix-check" title="Diizinkan">✓</span><?php else: ?><span class="matrix-dash" title="Tidak Diizinkan">—</span><?php endif; ?></td>
                                <td class="text-center font-mono"><?php if (!empty($row['dosen'])): ?><span class="matrix-check" title="Diizinkan">✓</span><?php else: ?><span class="matrix-dash" title="Tidak Diizinkan">—</span><?php endif; ?></td>
                                <td class="text-center font-mono"><?php if (!empty($row['admin_prodi'])): ?><span class="matrix-check" title="Diizinkan">✓</span><?php else: ?><span class="matrix-dash" title="Tidak Diizinkan">—</span><?php endif; ?></td>
                                <?php if ($superAdminView): ?>
                                    <td class="text-center font-mono"><?php if (!empty($row['admin'])): ?><span class="matrix-check" title="Diizinkan">✓</span><?php else: ?><span class="matrix-dash" title="Tidak Diizinkan">—</span><?php endif; ?></td>
                                <?php endif; ?>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
