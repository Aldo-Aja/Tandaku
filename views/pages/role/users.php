<?php
use App\Helpers\Csrf;

$cfg = $groupConfig ?? [
    'title'           => 'Manajemen Peran Mahasiswa',
    'subtitle'        => '',
    'cardTitle'       => 'Semua Manajemen Peran Mahasiswa',
    'basePath'        => '/peran/mahasiswa',
    'addUrl'          => '/peran/mahasiswa/tambah',
    'addLabel'        => '+ Tambah Mahasiswa',
    'editPath'        => '/peran/mahasiswa/edit',
    'showKelasFilter' => true,
    'showProdiFilter' => true,
    'showKelasColumn' => true,
    'showRoleColumn'  => true,
    'canAdd'          => true,
    'canEdit'         => true,
    'idLabel'         => 'NIM',
    'modalRoleLabel'  => 'Mahasiswa',
];

$superAdminView = !empty($isSuperAdmin);
$scopedProdi = is_string($prodiScope ?? null) ? trim((string) $prodiScope) : '';
$currentAdminId = (int) ($adminUserId ?? 0);

$pag = $pagination ?? [
    'total'       => 0,
    'per_page'    => 5,
    'per_options' => [5, 10, 25, 50],
    'page'        => 1,
    'total_pages' => 1,
    'from'        => 0,
    'to'          => 0,
    'sort'        => 'desc',
];

$activeFilters = $filters ?? ['prodi' => '', 'kelas' => '', 'q' => ''];
$preservedParams = array_filter([
    'prodi' => !empty($cfg['showProdiFilter']) ? ($activeFilters['prodi'] ?? '') : '',
    'kelas' => $activeFilters['kelas'] ?? '',
    'q'     => $activeFilters['q'] ?? '',
], static fn($v): bool => $v !== '');

$basePath = (string) ($cfg['basePath'] ?? '/peran/mahasiswa');
$resetUrl = ((int) ($pag['per_page'] ?? 5) !== 5)
    ? $basePath . '?' . http_build_query(['per_page' => (int) $pag['per_page']])
    : $basePath;

$clearSearchParams = array_merge($preservedParams, [
    'q'        => '',
    'page'     => 1,
    'per_page' => (int) ($pag['per_page'] ?? 5),
    'sort'     => (string) ($pag['sort'] ?? 'desc'),
]);
$clearSearchClean = array_filter($clearSearchParams, static fn($v): bool => $v !== '' && $v !== null);
$clearSearchUrl = $basePath . (!empty($clearSearchClean) ? ('?' . http_build_query($clearSearchClean)) : '');

$colSpan = 4 + (!empty($cfg['showKelasColumn']) ? 1 : 0) + (!empty($cfg['showRoleColumn']) ? 1 : 0);

$formatDisplayDate = static function (string $iso): string {
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $iso) !== 1) {
        return $iso;
    }
    $dt = \DateTimeImmutable::createFromFormat('!Y-m-d', $iso);
    return $dt ? $dt->format('d-m-Y') : $iso;
};
?>
<div class="role-users-page">
    <!-- Header Halaman (Figma 74:7692 / 74:9322) -->
    <div class="page-header-strip mb-4">
        <div class="d-flex flex-wrap align-items-start justify-content-between gap-3">
            <div>
                <a href="/peran" class="role-back-link mb-2">
                    <img src="/assets/images/icon_back_chevron.svg" alt="" width="7" height="12" aria-hidden="true">
                    <span>Kembali</span>
                </a>
                <h1 class="page-title mb-1"><?= e($cfg['title']) ?></h1>
                <p class="page-subtitle mb-0"><?= e($cfg['subtitle']) ?></p>
            </div>
            <div class="page-header-actions d-flex align-items-center flex-wrap gap-2">
                <?php partial('header-search', ['searchAction' => $searchAction ?? '/peran']); ?>
                <?php if (!$superAdminView && $scopedProdi !== ''): ?>
                    <span class="role-prodi-scope-pill">
                        <i class="fa-solid fa-building-columns" aria-hidden="true"></i>
                        <span>Prodi: <?= e($scopedProdi) ?></span>
                    </span>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Card Tabel Pengguna -->
    <div class="dashboard-table-card role-users-card">
        <div class="role-users-card-top">
            <div class="d-flex align-items-center flex-wrap gap-2">
                <h2 class="section-card-title mb-0"><?= e($cfg['cardTitle']) ?></h2>
                <?php if (($activeFilters['q'] ?? '') !== ''): ?>
                    <a href="<?= e($clearSearchUrl) ?>" class="doc-search-chip" title="Hapus kata kunci pencarian">
                        <span>Pencarian: &ldquo;<?= e($activeFilters['q']) ?>&rdquo;</span>
                        <i class="fa-solid fa-xmark" aria-hidden="true"></i>
                    </a>
                <?php endif; ?>
            </div>

            <div class="role-users-actions">
                <?php if ($superAdminView): ?>
                    <button
                        type="button"
                        class="btn-role-primary"
                        data-bs-toggle="modal"
                        data-bs-target="#modalRolePermissions"
                    >
                        <img src="/assets/images/icon_role_sliders.svg" alt="" width="16.2852" height="14" class="btn-role-icon" aria-hidden="true">
                        <span>Atur Hak Akses</span>
                    </button>
                <?php endif; ?>

                <?php if (!empty($cfg['canAdd'])): ?>
                    <a href="<?= e($cfg['addUrl']) ?>" class="btn-role-primary">
                        <span><?= e($cfg['addLabel']) ?></span>
                    </a>
                <?php endif; ?>
            </div>
        </div>

        <!-- Bar Filter -->
        <?php if (!empty($cfg['showKelasFilter']) || !empty($cfg['showProdiFilter'])): ?>
            <form method="get" action="<?= e($basePath) ?>" class="role-filter-bar" aria-label="Filter daftar pengguna">
                <input type="hidden" name="per_page" value="<?= (int) ($pag['per_page'] ?? 5) ?>">
                <input type="hidden" name="sort" value="<?= e((string) ($pag['sort'] ?? 'desc')) ?>">
                <?php if (($activeFilters['q'] ?? '') !== ''): ?>
                    <input type="hidden" name="q" value="<?= e($activeFilters['q']) ?>">
                <?php endif; ?>

                <?php if (!empty($cfg['showKelasFilter'])): ?>
                    <div class="role-filter-group">
                        <label for="filterKelas" class="role-filter-label">Kelas</label>
                        <select name="kelas" id="filterKelas" class="role-filter-select" onchange="this.form.submit()">
                            <option value="">Semua Kelas</option>
                            <?php foreach ($kelasOptions ?? [] as $kOpt): ?>
                                <option value="<?= e($kOpt) ?>" <?= ($activeFilters['kelas'] ?? '') === $kOpt ? 'selected' : '' ?>>
                                    <?= e($kOpt) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                <?php endif; ?>

                <?php if (!empty($cfg['showProdiFilter'])): ?>
                    <div class="role-filter-group">
                        <label for="filterProdi" class="role-filter-label">Prodi</label>
                        <select name="prodi" id="filterProdi" class="role-filter-select role-filter-select-wide" onchange="this.form.submit()">
                            <option value="">Semua Prodi</option>
                            <?php foreach ($prodiOptions ?? [] as $pOpt): ?>
                                <option value="<?= e($pOpt) ?>" <?= ($activeFilters['prodi'] ?? '') === $pOpt ? 'selected' : '' ?>>
                                    <?= e($pOpt) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                <?php endif; ?>

                <div class="role-filter-actions d-flex align-items-end gap-2 flex-wrap">
                    <?php partial('filter-result-badge', [
                        'hasFilter' => !empty($preservedParams),
                        'total'     => (int) ($pag['total'] ?? count($users ?? [])),
                        'unit'      => 'pengguna',
                    ]); ?>
                    <?php if (!empty($hasFilters)): ?>
                        <a href="<?= e($resetUrl) ?>" class="btn-doc-filter-reset">Atur Ulang</a>
                    <?php endif; ?>
                </div>
            </form>
        <?php endif; ?>

        <!-- Tabel Data Pengguna -->
        <!-- Kartu Pengguna Khusus Mobile (d-md-none) -->
        <div class="d-md-none mob-doc-page-list">
            <?php if (empty($users)): ?>
                <div class="mob-empty-box">
                    <?php
                    partial('empty-state', [
                        'title'      => 'Belum Ada Pengguna',
                        'subtitle'   => !empty($hasFilters) ? 'Tidak ada data pengguna yang cocok dengan filter atau pencarian saat ini.' : 'Belum ada akun terdaftar pada kelompok peran ini.',
                        'resetUrl'   => !empty($hasFilters) ? $resetUrl : '',
                        'resetLabel' => 'Atur Ulang Filter',
                    ]);
                    ?>
                </div>
            <?php else: ?>
                <div class="mob-doc-list">
                    <?php foreach ($users as $u):
                        $targetId = (int) ($u['id'] ?? 0);
                        $isSelf = ($targetId === $currentAdminId);
                        $isActive = (($u['status'] ?? 'active') === 'active');
                        $hasPosition = (($u['position_name'] ?? '') !== '')
                            && ($group === 'dosen' || ($u['role'] ?? '') === 'mahasiswa_berpangkat');
                    ?>
                        <article class="mob-doc-item">
                            <div class="mob-doc-item-top">
                                <span class="mob-doc-code font-mono"><?= e($cfg['idLabel']) ?>: <?= e(($u['nim_nip'] ?? '') !== '' ? $u['nim_nip'] : '-') ?></span>
                                <?php if ($isActive): ?>
                                    <span class="role-status-badge is-active"><i class="fa-solid fa-circle-check" aria-hidden="true"></i> <span>Aktif</span></span>
                                <?php else: ?>
                                    <span class="role-status-badge is-inactive"><i class="fa-solid fa-circle-xmark" aria-hidden="true"></i> <span>Nonaktif</span></span>
                                <?php endif; ?>
                            </div>
                            <div class="mob-doc-title"><?= e($u['name']) ?></div>
                            <div class="mob-doc-meta-row">
                                <span class="font-mono"><?= e($u['email']) ?></span>
                            </div>
                            <div class="mob-doc-meta-row">
                                <span><?= e(($u['prodi'] ?? '') !== '' ? $u['prodi'] : '-') ?><?= (!empty($cfg['showKelasColumn']) && ($u['kelas'] ?? '') !== '') ? ' | ' . e($u['kelas']) : '' ?><?= (!empty($cfg['showKelasColumn']) && ($u['tanggal_masuk'] ?? '') !== '' && preg_match('/^(\d{4})/', (string) $u['tanggal_masuk'], $taMobM) === 1) ? ' (TA ' . e($taMobM[1] . '/' . ((int) $taMobM[1] + 1)) . ')' : '' ?></span>
                                <?php if (!empty($cfg['showRoleColumn'])): ?>
                                    <span><?= e($u['role_label']) ?></span>
                                <?php endif; ?>
                            </div>
                            <?php if ($hasPosition): ?>
                                <div>
                                    <span class="role-position-pill <?= !empty($u['position_is_active']) ? 'is-active' : 'is-expired' ?>">
                                        <?= e($u['position_name']) ?>
                                    </span>
                                </div>
                            <?php endif; ?>
                            <div class="mob-doc-item-foot">
                                <?php if ($isSelf): ?>
                                    <span class="role-protected-tag"><i class="fa-solid fa-user-shield" aria-hidden="true"></i> Akun Anda</span>
                                <?php else: ?>
                                    <span class="mob-doc-ver"><?= e($u['role_label'] ?? '') ?></span>
                                <?php endif; ?>
                                <div class="mob-doc-btn-group">
                                    <?php if (!$isSelf && ($superAdminView || $group !== 'admin')): ?>
                                        <?php if ($isActive): ?>
                                            <button
                                                type="button"
                                                class="mob-doc-action-btn"
                                                data-bs-toggle="modal"
                                                data-bs-target="#modalDeactiveAccount"
                                                data-deactive-user-id="<?= $targetId ?>"
                                                data-deactive-user-name="<?= e((string) $u['name']) ?>"
                                                data-deactive-user-group="<?= e((string) $group) ?>"
                                            >Nonaktifkan</button>
                                        <?php else: ?>
                                            <form action="/peran/status" method="POST" class="d-inline m-0">
                                                <?= Csrf::field() ?>
                                                <input type="hidden" name="target_user_id" value="<?= $targetId ?>">
                                                <input type="hidden" name="status" value="active">
                                                <input type="hidden" name="group" value="<?= e((string) $group) ?>">
                                                <button type="submit" class="mob-doc-action-btn is-primary">Aktifkan</button>
                                            </form>
                                        <?php endif; ?>
                                    <?php endif; ?>
                                    <?php if (!empty($cfg['canEdit'])): ?>
                                        <a href="<?= e($cfg['editPath'] . '?id=' . $targetId) ?>" class="mob-doc-action-btn">Ubah</a>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>

        <!-- Tabel Desktop (100% Asli, d-none d-md-block) -->
        <div class="table-responsive role-users-table-wrap d-none d-md-block">
            <table class="table document-table role-users-table mb-0 align-middle">
                <thead>
                    <tr>
                        <th scope="col" style="width: 31%;">NAMA PENGGUNA</th>
                        <th scope="col" style="width: 20%;">PRODI</th>
                        <?php if (!empty($cfg['showKelasColumn'])): ?>
                            <th scope="col" style="width: 9%;">KELAS</th>
                        <?php endif; ?>
                        <?php if (!empty($cfg['showRoleColumn'])): ?>
                            <th scope="col" style="width: 13%;">PERAN</th>
                        <?php endif; ?>
                        <th scope="col" class="text-center" style="width: 11%;">STATUS</th>
                        <th scope="col" class="text-center" style="width: 16%;">AKSI</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($users)): ?>
                        <tr>
                            <td colspan="<?= (int) $colSpan ?>" class="document-empty-cell">
                                <?php
                                partial('empty-state', [
                                    'title'      => 'Belum Ada Pengguna',
                                    'subtitle'   => !empty($hasFilters) ? 'Tidak ada data pengguna yang cocok dengan filter atau pencarian saat ini.' : 'Belum ada akun terdaftar pada kelompok peran ini.',
                                    'resetUrl'   => !empty($hasFilters) ? $resetUrl : '',
                                    'resetLabel' => 'Atur Ulang Filter',
                                ]);
                                ?>
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($users as $u):
                            $targetId = (int) ($u['id'] ?? 0);
                            $isSelf = ($targetId === $currentAdminId);
                            $isActive = (($u['status'] ?? 'active') === 'active');
                            $hasPosition = (($u['position_name'] ?? '') !== '')
                                && ($group === 'dosen' || ($u['role'] ?? '') === 'mahasiswa_berpangkat');
                        ?>
                            <tr>
                                <td>
                                    <div class="role-user-name"><?= e($u['name']) ?></div>
                                    <div class="role-user-meta font-mono">
                                        <?= e($cfg['idLabel']) ?>: <?= e(($u['nim_nip'] ?? '') !== '' ? $u['nim_nip'] : '-') ?> | <?= e($u['email']) ?>
                                    </div>
                                    <?php if ($hasPosition): ?>
                                        <div class="role-user-position">
                                            <span class="role-position-pill <?= !empty($u['position_is_active']) ? 'is-active' : 'is-expired' ?>">
                                                <?= e($u['position_name']) ?>
                                                <?php if (($u['valid_until'] ?? '') !== ''): ?>
                                                    (s/d <?= e($formatDisplayDate((string) $u['valid_until'])) ?>)
                                                <?php endif; ?>
                                            </span>
                                        </div>
                                    <?php endif; ?>
                                </td>

                                <td class="role-cell-text">
                                    <?= e(($u['prodi'] ?? '') !== '' ? $u['prodi'] : '-') ?>
                                </td>

                                <?php if (!empty($cfg['showKelasColumn'])): ?>
                                    <td class="role-cell-text">
                                        <div class="font-mono fw-semibold"><?= e(($u['kelas'] ?? '') !== '' ? $u['kelas'] : '-') ?></div>
                                        <?php if (($u['tanggal_masuk'] ?? '') !== '' && preg_match('/^(\d{4})/', (string) $u['tanggal_masuk'], $taTblM) === 1): ?>
                                            <div class="small text-muted font-mono">TA <?= e($taTblM[1] . '/' . ((int) $taTblM[1] + 1)) ?></div>
                                        <?php endif; ?>
                                    </td>
                                <?php endif; ?>

                                <?php if (!empty($cfg['showRoleColumn'])): ?>
                                    <td class="role-cell-text">
                                        <?= e($u['role_label']) ?>
                                    </td>
                                <?php endif; ?>

                                <td class="text-center">
                                    <?php if ($isActive): ?>
                                        <span class="role-status-badge is-active">
                                            <i class="fa-solid fa-circle-check" aria-hidden="true"></i>
                                            <span>Aktif</span>
                                        </span>
                                    <?php else: ?>
                                        <span class="role-status-badge is-inactive">
                                            <i class="fa-solid fa-circle-xmark" aria-hidden="true"></i>
                                            <span>Nonaktif</span>
                                        </span>
                                    <?php endif; ?>
                                </td>

                                <td class="text-center">
                                    <div class="role-action-group">
                                        <?php if (!$isSelf && ($superAdminView || $group !== 'admin')): ?>
                                            <?php if ($isActive): ?>
                                                <button
                                                    type="button"
                                                    class="btn-role-deactive"
                                                    data-bs-toggle="modal"
                                                    data-bs-target="#modalDeactiveAccount"
                                                    data-deactive-user-id="<?= $targetId ?>"
                                                    data-deactive-user-name="<?= e((string) $u['name']) ?>"
                                                    data-deactive-user-group="<?= e((string) $group) ?>"
                                                >
                                                    Nonaktifkan
                                                </button>
                                            <?php else: ?>
                                                <form action="/peran/status" method="POST" class="d-inline">
                                                    <?= Csrf::field() ?>
                                                    <input type="hidden" name="target_user_id" value="<?= $targetId ?>">
                                                    <input type="hidden" name="status" value="active">
                                                    <input type="hidden" name="group" value="<?= e((string) $group) ?>">
                                                    <button type="submit" class="btn-role-activate">Aktifkan</button>
                                                </form>
                                            <?php endif; ?>
                                        <?php elseif ($isSelf): ?>
                                            <span class="role-protected-tag" title="Anda tidak dapat menonaktifkan akun sendiri">
                                                <i class="fa-solid fa-user-shield" aria-hidden="true"></i>
                                                <span>Akun Anda</span>
                                            </span>
                                        <?php endif; ?>

                                        <?php if (!empty($cfg['canEdit'])): ?>
                                            <a href="<?= e($cfg['editPath'] . '?id=' . $targetId) ?>" class="btn-role-edit">Ubah</a>
                                        <?php endif; ?>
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
            'basePath'    => $basePath,
            'queryParams' => $preservedParams,
            'selectId'    => 'roleUsersPerPage',
            'ariaLabel'   => 'Navigasi halaman pengguna',
        ]); ?>
    </div>
</div>

<!-- Modal Konfirmasi Deactive Akun (Figma 74:8234) -->
<div class="modal fade" id="modalDeactiveAccount" tabindex="-1" aria-labelledby="modalDeactiveAccountTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered deactive-modal-dialog">
        <div class="modal-content deactive-modal-content">
            <form action="/peran/status" method="POST" id="deactiveAccountForm">
                <?= Csrf::field() ?>
                <input type="hidden" name="target_user_id" id="deactiveTargetUserId" value="">
                <input type="hidden" name="status" value="inactive">
                <input type="hidden" name="group" id="deactiveTargetGroup" value="<?= e((string) $group) ?>">

                <div class="deactive-modal-body">
                    <div class="deactive-modal-top">
                        <div class="deactive-modal-icon" aria-hidden="true">
                            <i class="fa-solid fa-triangle-exclamation"></i>
                        </div>
                        <div class="deactive-modal-copy">
                            <h2 class="deactive-modal-title" id="modalDeactiveAccountTitle">Nonaktifkan Akun?</h2>
                            <p class="deactive-modal-desc mb-0">
                                Akun <strong id="deactiveTargetUserName">ini</strong> akan dinonaktifkan sementara. Semua data, riwayat, dan berkas yang terhubung tetap tersimpan dengan aman dan dapat diakses kembali saat akun diaktifkan ulang.
                            </p>
                        </div>
                    </div>

                    <div class="deactive-modal-actions">
                        <button type="button" class="btn-deactive-cancel" data-bs-dismiss="modal">Batal</button>
                        <button type="submit" class="btn-deactive-confirm">Nonaktifkan</button>
                    </div>
                </div>
            </form>
        </div>
    </div>
</div>

<?php partial('role-permissions-modal', [
    'group'          => $group,
    'modalRoleLabel' => $cfg['modalRoleLabel'],
    'matrix'         => $matrix,
    'isSuperAdmin'   => $superAdminView,
]); ?>
