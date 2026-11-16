<div class="role-management-page">
    <!-- Header Halaman Role Management -->
    <div class="page-header-strip mb-4">
        <span class="page-eyebrow">ADMINISTRASI &amp; SISTEM JURUSAN TIK</span>
        <h1 class="page-title mb-1">Role Management</h1>
        <p class="page-subtitle mb-0">Konfigurasi hak akses pengguna, pemetaan jabatan, dan matriks wewenang tanda tangan digital Jurusan TIK.</p>
    </div>

    <?php partial('alert'); ?>

    <!-- Ringkasan Statistik Peran -->
    <div class="row g-3 mb-4">
        <div class="col-12 col-md-4">
            <div class="role-summary-card">
                <span class="role-summary-label">TOTAL PERAN</span>
                <div class="role-summary-val"><?= e($summary['total_roles']) ?></div>
            </div>
        </div>
        <div class="col-12 col-md-4">
            <div class="role-summary-card">
                <span class="role-summary-label">TOTAL PENGGUNA</span>
                <div class="role-summary-val font-mono"><?= e($summary['total_users']) ?></div>
            </div>
        </div>
        <div class="col-12 col-md-4">
            <div class="role-summary-card">
                <span class="role-summary-label">PERAN AKTIF</span>
                <div class="role-summary-val text-success"><?= e($summary['active_roles']) ?></div>
            </div>
        </div>
    </div>

    <!-- Tabel 1: Daftar Peran & Pengguna -->
    <div class="card card-custom p-0 overflow-hidden shadow-sm mb-5">
        <div class="card-header bg-white border-bottom py-3 px-4">
            <div class="d-flex align-items-center justify-content-between">
                <div>
                    <h2 class="card-title-main mb-0" style="font-size: 15px; font-weight: 700;">Daftar Peran Terdaftar</h2>
                    <p class="text-muted small mb-0">Struktur hak akses akun civitas akademika dalam sistem Tandaku</p>
                </div>
                <span class="badge bg-light text-secondary border font-mono">
                    3 Peran Sistem
                </span>
            </div>
        </div>

        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table document-table mb-0 align-middle">
                    <thead>
                        <tr>
                            <th scope="col" style="width: 25%;">PERAN</th>
                            <th scope="col" class="text-center" style="width: 10%;">PENGGUNA</th>
                            <th scope="col" style="width: 16%;">TINGKAT AKSES</th>
                            <th scope="col" style="width: 31%;">TUGAS UTAMA</th>
                            <th scope="col" class="text-center" style="width: 9%;">STATUS</th>
                            <th scope="col" class="text-center" style="width: 9%;">AKSI</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($roles as $role): ?>
                            <tr>
                                <td>
                                    <div class="fw-bold text-body" style="font-size: 13.5px;"><?= e($role['name']) ?></div>
                                    <div class="text-muted small"><?= e($role['description']) ?></div>
                                </td>
                                <td class="text-center font-mono fw-semibold text-secondary">
                                    <?= e((string)$role['users_count']) ?>
                                </td>
                                <td>
                                    <span class="tier-badge <?= e($role['tier_class']) ?>">
                                        <?= e($role['tier']) ?>
                                    </span>
                                </td>
                                <td>
                                    <span class="text-body small"><?= e($role['main_tasks']) ?></span>
                                </td>
                                <td class="text-center">
                                    <span class="badge-status-active">
                                        <?= e($role['status']) ?>
                                    </span>
                                </td>
                                <td class="text-center">
                                    <button 
                                        type="button" 
                                        class="btn btn-outline-role"
                                        data-bs-toggle="modal" 
                                        data-bs-target="#modalDetailRole"
                                        data-role-name="<?= e($role['name']) ?>"
                                        data-role-desc="<?= e($role['description']) ?>"
                                        data-role-tier="<?= e($role['tier']) ?>"
                                        data-role-users="<?= e((string)$role['users_count']) ?>"
                                        data-role-tasks="<?= e($role['main_tasks']) ?>"
                                        data-role-perms="<?= e(json_encode($role['permissions'])) ?>"
                                    >
                                        Buka
                                    </button>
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
            <h2 class="section-card-title mb-1" style="font-size: 18px; font-weight: 700; color: #0F172A;">Hak Akses Tugas</h2>
            <p class="text-muted small mb-0">Matriks wewenang dan pembagian tugas antar peran pengguna di lingkungan Tandaku.</p>
        </div>
    </div>

    <!-- Tabel 2: Matriks Wewenang & Tugas -->
    <div class="card card-custom p-0 overflow-hidden shadow-sm mb-4">
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table matrix-table mb-0 align-middle">
                    <thead>
                        <tr>
                            <th scope="col" style="width: 40%;">TUGAS / HAK AKSES</th>
                            <th scope="col" class="text-center" style="width: 20%;">MAHASISWA</th>
                            <th scope="col" class="text-center" style="width: 20%;">DOSEN PEMBIMBING</th>
                            <th scope="col" class="text-center" style="width: 20%;">ADMIN</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($matrix as $row): ?>
                            <tr>
                                <td class="fw-semibold text-body">
                                    <?= e($row['task']) ?>
                                </td>
                                <td class="text-center font-mono">
                                    <?php if ($row['mahasiswa']): ?>
                                        <span class="matrix-check" title="Diizinkan">✓</span>
                                    <?php else: ?>
                                        <span class="matrix-dash" title="Tidak Diizinkan">—</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-center font-mono">
                                    <?php if ($row['dosen']): ?>
                                        <span class="matrix-check" title="Diizinkan">✓</span>
                                    <?php else: ?>
                                        <span class="matrix-dash" title="Tidak Diizinkan">—</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-center font-mono">
                                    <?php if ($row['admin']): ?>
                                        <span class="matrix-check" title="Diizinkan">✓</span>
                                    <?php else: ?>
                                        <span class="matrix-dash" title="Tidak Diizinkan">—</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<!-- Modal Detail Peran & Wewenang -->
<div class="modal fade" id="modalDetailRole" tabindex="-1" aria-labelledby="modalDetailRoleLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow">
            <div class="modal-header border-bottom py-3 px-4">
                <div>
                    <span class="badge bg-primary-soft text-primary font-mono small mb-1" id="modalRoleTier">PENGAJU</span>
                    <h5 class="modal-title fw-bold text-dark mb-0" id="modalDetailRoleLabel">Detail Peran</h5>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body p-4">
                <p class="text-muted small mb-3" id="modalRoleDesc">Deskripsi peran pengguna</p>
                
                <div class="p-3 bg-light rounded-3 mb-3 border">
                    <div class="d-flex justify-content-between align-items-center mb-1">
                        <span class="small text-muted font-mono">TOTAL PENGGUNA AKTIF:</span>
                        <span class="fw-bold font-mono text-dark" id="modalRoleUsers">0 Akun</span>
                    </div>
                    <div class="d-flex justify-content-between align-items-center">
                        <span class="small text-muted font-mono">STATUS LISENSI:</span>
                        <span class="badge bg-success-soft text-success border-success-subtle font-mono">AKTIF &amp; BERLAKU</span>
                    </div>
                </div>

                <h6 class="fw-bold text-dark small text-uppercase mb-2" style="letter-spacing: 0.04em;">Daftar Wewenang Spesifik:</h6>
                <ul class="list-unstyled mb-0" id="modalRolePerms">
                    <!-- Diisi lewat JavaScript -->
                </ul>
            </div>
            <div class="modal-footer border-top py-2 px-4">
                <button type="button" class="btn btn-secondary-custom btn-sm px-3" data-bs-dismiss="modal">Tutup</button>
            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', () => {
    const roleModal = document.getElementById('modalDetailRole');
    if (roleModal) {
        roleModal.addEventListener('show.bs.modal', (e) => {
            const btn = e.relatedTarget;
            if (!btn) return;

            const name = btn.getAttribute('data-role-name') || 'Detail Peran';
            const desc = btn.getAttribute('data-role-desc') || '';
            const tier = btn.getAttribute('data-role-tier') || 'ROLE';
            const users = btn.getAttribute('data-role-users') || '0';
            const permsJson = btn.getAttribute('data-role-perms') || '[]';

            document.getElementById('modalDetailRoleLabel').textContent = name;
            document.getElementById('modalRoleDesc').textContent = desc;
            document.getElementById('modalRoleTier').textContent = tier;
            document.getElementById('modalRoleUsers').textContent = users + ' Akun';

            const permsList = document.getElementById('modalRolePerms');
            permsList.innerHTML = '';

            try {
                const perms = JSON.parse(permsJson);
                perms.forEach(perm => {
                    const li = document.createElement('li');
                    li.className = 'd-flex align-items-start gap-2 mb-2 text-secondary small';
                    li.innerHTML = '<i class="fa-solid fa-circle-check text-success mt-1"></i> <span>' + perm + '</span>';
                    permsList.appendChild(li);
                });
            } catch (err) {
                console.error(err);
            }
        });
    }
});
</script>
