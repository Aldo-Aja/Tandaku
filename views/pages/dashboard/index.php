<?php
$roleLabels = [
    'admin_jurusan'        => 'Admin Jurusan TIK',
    'dosen'                => 'Dosen',
    'mahasiswa_berpangkat' => 'Mahasiswa Berpangkat',
    'mahasiswa'            => 'Mahasiswa',
];
$currentRole = $userRole ?? 'mahasiswa';
$isDosenBranch = !empty($isDosen) || ($currentRole === 'dosen');
$displayRole = $roleLabels[$currentRole] ?? 'Mahasiswa';
$canSignDocs = $hasSigningAuthority ?? in_array($currentRole, ['dosen', 'mahasiswa_berpangkat'], true);

$extraStyles = array_values(array_unique(array_merge(
    is_array($extraStyles ?? null) ? $extraStyles : [],
    ['/assets/css/mahasiswa-dashboard-docs.css']
)));
$extraScripts = array_values(array_unique(array_merge(
    is_array($extraScripts ?? null) ? $extraScripts : [],
    ['/assets/js/mahasiswa-dashboard-docs.js']
)));

$pag = $pagination ?? [
    'total'       => count($documents ?? []),
    'per_page'    => 5,
    'per_options' => [5, 10, 25, 50],
    'page'        => 1,
    'total_pages' => 1,
    'from'        => !empty($documents) ? 1 : 0,
    'to'          => count($documents ?? []),
    'sort'        => 'desc',
];

$buildDashboardUrl = static function (array $overrides) use ($pag): string {
    $params = array_merge([
        'page'     => (int) ($pag['page'] ?? 1),
        'per_page' => (int) ($pag['per_page'] ?? 5),
        'sort'     => (string) ($pag['sort'] ?? 'desc'),
    ], $overrides);
    return '/dashboard?' . http_build_query($params);
};

$nextSort = ($pag['sort'] ?? 'desc') === 'asc' ? 'desc' : 'asc';
$sortUrl = $buildDashboardUrl(['sort' => $nextSort, 'page' => 1]);
$sectionTitle = $tableTitle ?? 'Semua Pengajuan';
$seeAllHref = $seeAllUrl ?? '/dokumen';
$eyebrowLabel = $isDosenBranch ? 'DASBOR DOSEN' : ('DASBOR ' . strtoupper($displayRole));
$emptySubtitle = $isDosenBranch
    ? 'Belum ada pengajuan dokumen aktif.'
    : 'Belum ada pengajuan dokumen aktif. Pilih AJUKAN atau MEMINTA untuk memulai.';
?>
<!-- ======================================================================
     TAMPILAN KHUSUS MOBILE (d-md-none) — Konten 100% Sama Dengan Web,
     Layout & Visual Mengikuti Referensi Modern Mobile
     ====================================================================== -->
<div class="d-md-none mhs-mobile-shell">
    <!-- 1. Hero Greeting & Aksi Cepat (sama persis dengan Web: AJUKAN, MEMINTA, + PENGESAHAN untuk Mhs Berpangkat) -->
    <section class="mob-hero-card">
        <span class="page-eyebrow"><?= e($eyebrowLabel) ?></span>
        <h1 class="mob-hero-greeting">Selamat datang, <?= e($userName ?? 'Pengguna') ?></h1>
        <p class="mob-hero-date mb-0"><?= e($displayRole) ?> | Jurusan Teknik Informatika &amp; Komputer PNJ</p>

        <div class="mob-hero-cta-group">
            <div class="mob-split-cta-bar">
                <a href="/ajukan" class="mob-split-left" title="Ajukan Dokumen Baru dari Template">
                    <img src="/assets/images/icon_ajukan.svg" alt="" width="18" height="18" class="mob-cta-svg-white" aria-hidden="true">
                    <span>AJUKAN</span>
                </a>
                <a href="/minta" class="mob-split-right" title="Unggah Berkas &amp; Minta Tanda Tangan">
                    <img src="/assets/images/icon_meminta.svg" alt="" width="20" height="18" aria-hidden="true">
                    <span>MEMINTA</span>
                </a>
            </div>
            <?php if ($currentRole === 'mahasiswa_berpangkat' && $canSignDocs): ?>
                <a href="/pengesahan" class="mob-btn-soft-pill is-accent w-100" title="Antrean Pengesahan Organisasi">
                    <i class="fa-solid fa-file-signature" aria-hidden="true"></i>
                    <span>PENGESAHAN</span>
                </a>
            <?php endif; ?>
        </div>
    </section>

    <!-- 2. 2x2 KPI Stat Cards (4 metrik identik dengan Web) -->
    <section class="mob-kpi-grid" aria-label="Ringkasan status pengajuan">
        <div class="mob-kpi-card">
            <div class="mob-kpi-head">
                <span class="mob-kpi-label"><?= e($metrics['total']['label'] ?? 'TOTAL PENGAJUAN') ?></span>
                <span class="mob-kpi-icon is-purple"><i class="fa-regular fa-folder-open" aria-hidden="true"></i></span>
            </div>
            <div class="mob-kpi-val-row">
                <span class="mob-kpi-num"><?= e($metrics['total']['count'] ?? '0 Berkas') ?></span>
            </div>
            <span class="mob-kpi-sub"><?= e($metrics['total']['sub'] ?? 'Dokumen terdaftar di sistem') ?></span>
        </div>

        <div class="mob-kpi-card">
            <div class="mob-kpi-head">
                <span class="mob-kpi-label"><?= e($metrics['waiting']['label'] ?? 'MENUNGGU TTD') ?></span>
                <span class="mob-kpi-icon is-amber"><i class="fa-regular fa-clock" aria-hidden="true"></i></span>
            </div>
            <div class="mob-kpi-val-row">
                <span class="mob-kpi-num"><?= e($metrics['waiting']['count'] ?? '0 Berkas') ?></span>
            </div>
            <span class="mob-kpi-sub"><?= e($metrics['waiting']['sub'] ?? 'Dalam antrean verifikasi penandatangan') ?></span>
        </div>

        <div class="mob-kpi-card">
            <div class="mob-kpi-head">
                <span class="mob-kpi-label"><?= e($metrics['revision']['label'] ?? 'PERLU REVISI') ?></span>
                <span class="mob-kpi-icon is-rose"><i class="fa-solid fa-rotate-left" aria-hidden="true"></i></span>
            </div>
            <div class="mob-kpi-val-row">
                <span class="mob-kpi-num"><?= e($metrics['revision']['count'] ?? '0 Berkas') ?></span>
            </div>
            <span class="mob-kpi-sub"><?= e($metrics['revision']['sub'] ?? 'Tidak ada catatan revisi tertunda') ?></span>
        </div>

        <div class="mob-kpi-card">
            <div class="mob-kpi-head">
                <span class="mob-kpi-label"><?= e($metrics['completed']['label'] ?? 'SELESAI DISAHKAN') ?></span>
                <span class="mob-kpi-icon is-emerald"><i class="fa-solid fa-shield-halved" aria-hidden="true"></i></span>
            </div>
            <div class="mob-kpi-val-row">
                <span class="mob-kpi-num"><?= e($metrics['completed']['count'] ?? '0 Berkas') ?></span>
            </div>
            <span class="mob-kpi-sub"><?= e($metrics['completed']['sub'] ?? 'Dokumen sah & terenkripsi') ?></span>
        </div>
    </section>

    <!-- 3. Semua Pengajuan — Mobile Card Feed (isi identik dengan tabel Web) -->
    <section class="mob-feed-card">
        <div class="mob-feed-head">
            <h2 class="mob-section-title mb-0"><?= e($sectionTitle) ?></h2>
            <a href="<?= e($seeAllHref) ?>" class="mob-pill-see-all">Lihat semua</a>
        </div>

        <?php if (empty($documents)): ?>
            <div class="mob-empty-box">
                <img src="/assets/images/icon_dokumenkosong.svg" alt="" width="34" height="42">
                <div class="mob-empty-title">Belum Ada Berkas</div>
                <p class="mob-empty-sub mb-0"><?= e($emptySubtitle) ?></p>
            </div>
        <?php else: ?>
            <div class="mob-doc-list">
                <?php foreach ($documents as $doc):
                    $actLabel = (string) ($doc['action_label'] ?? 'Lihat');
                    $actUrl   = (string) ($doc['action_url'] ?? ('/pelacakan/detail?id=' . rawurlencode((string) $doc['id'])));
                ?>
                    <article class="mob-doc-item">
                        <div class="mob-doc-item-top">
                            <span class="mob-doc-code font-mono"><?= e($doc['id']) ?> | <?= e($doc['version']) ?></span>
                            <?php partial('status-badge', ['status' => $doc['status']]); ?>
                        </div>
                        <a href="/pelacakan/detail?id=<?= e(rawurlencode((string) $doc['id'])) ?>" class="mob-doc-title">
                            <?= e($doc['title']) ?>
                        </a>
                        <div class="mob-doc-meta-row">
                            <span><i class="fa-regular fa-user" aria-hidden="true"></i> <?= e($doc['stage']) ?> | <?= e($doc['signer']) ?></span>
                            <span class="font-mono"><i class="fa-regular fa-calendar" aria-hidden="true"></i> <?= e($doc['submitted_at']) ?></span>
                        </div>
                        <div class="mob-doc-item-foot">
                            <span class="mob-doc-ver"><?= e($doc['stage']) ?></span>
                            <a href="<?= e($actUrl) ?>" class="mob-doc-action-btn <?= $actLabel === 'Bubuhi' ? 'is-primary' : '' ?>">
                                <?= e($actLabel) ?> <i class="fa-solid fa-chevron-right" aria-hidden="true"></i>
                            </a>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <div class="mob-feed-pagination">
            <?php partial('table-pagination', [
                'pagination'  => $pag,
                'basePath'    => '/dashboard',
                'queryParams' => [],
                'selectId'    => 'dashboardPerPageMobile',
                'ariaLabel'   => 'Navigasi halaman pengajuan',
            ]); ?>
        </div>
    </section>
</div>

<!-- ======================================================================
     TAMPILAN WEB / DESKTOP (>= 768px) — 100% ASLI TANPA PERUBAHAN
     ====================================================================== -->
<div class="d-none d-md-block">
<!-- Dasbor Mahasiswa & Dosen (Figma 61:2241 & 61:3713) -->
<div class="dashboard-page mhs-dashboard-page">
    <div class="page-header-strip mb-4">
        <span class="page-eyebrow"><?= e($eyebrowLabel) ?></span>
        <h1 class="page-title mb-1">Selamat datang, <?= e($userName ?? 'Pengguna') ?></h1>
        <p class="page-subtitle mb-0"><?= e($displayRole) ?> | Jurusan Teknik Informatika &amp; Komputer PNJ</p>
    </div>

    <!-- Ringkasan 4 kartu metrik dengan icon badge -->
    <section class="dashboard-metrics-strip" aria-label="Ringkasan status pengajuan">
        <div class="metric-item">
            <div class="metric-item-head">
                <span class="metric-label"><?= e($metrics['total']['label'] ?? 'TOTAL PENGAJUAN') ?></span>
                <span class="metric-icon-badge is-purple"><i class="fa-regular fa-folder-open" aria-hidden="true"></i></span>
            </div>
            <div class="metric-value"><?= e($metrics['total']['count'] ?? '0 Berkas') ?></div>
            <span class="metric-sub"><?= e($metrics['total']['sub'] ?? 'Dokumen terdaftar di sistem') ?></span>
        </div>

        <div class="metric-item">
            <div class="metric-item-head">
                <span class="metric-label"><?= e($metrics['waiting']['label'] ?? 'MENUNGGU TTD') ?></span>
                <span class="metric-icon-badge is-amber"><i class="fa-regular fa-clock" aria-hidden="true"></i></span>
            </div>
            <div class="metric-value"><?= e($metrics['waiting']['count'] ?? '0 Berkas') ?></div>
            <span class="metric-sub"><?= e($metrics['waiting']['sub'] ?? 'Dalam antrean verifikasi penandatangan') ?></span>
        </div>

        <div class="metric-item">
            <div class="metric-item-head">
                <span class="metric-label"><?= e($metrics['revision']['label'] ?? 'PERLU REVISI') ?></span>
                <span class="metric-icon-badge is-rose"><i class="fa-solid fa-rotate-left" aria-hidden="true"></i></span>
            </div>
            <div class="metric-value"><?= e($metrics['revision']['count'] ?? '0 Berkas') ?></div>
            <span class="metric-sub"><?= e($metrics['revision']['sub'] ?? 'Tidak ada catatan revisi tertunda') ?></span>
        </div>

        <div class="metric-item">
            <div class="metric-item-head">
                <span class="metric-label"><?= e($metrics['completed']['label'] ?? 'SELESAI DISAHKAN') ?></span>
                <span class="metric-icon-badge is-emerald"><i class="fa-solid fa-shield-halved" aria-hidden="true"></i></span>
            </div>
            <div class="metric-value"><?= e($metrics['completed']['count'] ?? '0 Berkas') ?></div>
            <span class="metric-sub"><?= e($metrics['completed']['sub'] ?? 'Dokumen sah & terenkripsi') ?></span>
        </div>
    </section>

    <!-- Action Tiles Interaktif (AJUKAN & MEMINTA, plus PENGESAHAN untuk Mahasiswa Berpangkat aktif) -->
    <nav class="dashboard-action-tiles-row" aria-label="Aksi cepat pengajuan">
        <a href="/ajukan" class="action-tile-btn" title="Ajukan Dokumen Baru dari Template">
            <img src="/assets/images/icon_ajukan.svg" alt="" width="56" height="63" class="action-tile-svg-ajukan" aria-hidden="true">
            <span class="action-tile-label">AJUKAN</span>
        </a>

        <a href="/minta" class="action-tile-btn" title="Unggah Berkas &amp; Minta Tanda Tangan">
            <img src="/assets/images/icon_meminta.svg" alt="" width="94" height="63" class="action-tile-svg-meminta" aria-hidden="true">
            <span class="action-tile-label">MEMINTA</span>
        </a>

        <?php if ($currentRole === 'mahasiswa_berpangkat' && $canSignDocs): ?>
            <a href="/pengesahan" class="action-tile-btn" title="Antrean Pengesahan Organisasi">
                <i class="fa-solid fa-file-signature action-tile-icon-fa" aria-hidden="true"></i>
                <span class="action-tile-label">PENGESAHAN</span>
            </a>
        <?php endif; ?>
    </nav>

    <!-- Header Bagian Tabel + CTA Lihat Semua -->
    <div class="mhs-section-top-bar">
        <h2 class="mhs-section-heading"><?= e($sectionTitle) ?></h2>
        <a href="<?= e($seeAllHref) ?>" class="btn-dashboard-see-all">Lihat semua</a>
    </div>

    <!-- Card Tabel Semua Pengajuan -->
    <div class="dashboard-table-card">
        <div class="table-responsive">
            <table class="table document-table mb-0 align-middle">
                <thead>
                    <tr>
                        <th scope="col" style="width: 32%;">DOKUMEN</th>
                        <th scope="col" style="width: 14%;" aria-sort="<?= ($pag['sort'] ?? 'desc') === 'asc' ? 'ascending' : 'descending' ?>">
                            <a href="<?= e($sortUrl) ?>" class="table-sort-trigger" title="Urutkan berdasarkan tanggal pengajuan">
                                <span>DIAJUKAN PADA</span>
                                <i class="fa-solid fa-chevron-down table-sort-icon <?= ($pag['sort'] ?? 'desc') === 'asc' ? 'is-asc' : '' ?>" aria-hidden="true"></i>
                            </a>
                        </th>
                        <th scope="col" style="width: 26%;">TAHAP SAAT INI</th>
                        <th scope="col" class="text-center" style="width: 15%;">STATUS</th>
                        <th scope="col" class="text-center" style="width: 13%;">AKSI</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($documents)): ?>
                        <tr>
                            <td colspan="5" class="document-empty-cell">
                                <?php partial('empty-state', [
                                    'title'    => 'Belum Ada Berkas',
                                    'subtitle' => $emptySubtitle,
                                ]); ?>
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($documents as $doc):
                            $actLabel = (string) ($doc['action_label'] ?? 'Lihat');
                            $actUrl = (string) ($doc['action_url'] ?? ('/pelacakan/detail?id=' . rawurlencode((string) $doc['id'])));
                        ?>
                            <tr>
                                <td>
                                    <a href="/pelacakan/detail?id=<?= e(rawurlencode((string) $doc['id'])) ?>" class="doc-title doc-title-link">
                                        <?= e($doc['title']) ?>
                                    </a>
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

                                <td class="text-center">
                                    <?php partial('status-badge', ['status' => $doc['status']]); ?>
                                </td>

                                <td class="text-center">
                                    <a href="<?= e($actUrl) ?>" class="btn-table-action <?= $actLabel === 'Bubuhi' ? 'btn-bubuhi' : '' ?>">
                                        <?= e($actLabel) ?>
                                    </a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <?php partial('table-pagination', [
            'pagination'  => $pag,
            'basePath'    => '/dashboard',
            'queryParams' => [],
            'selectId'    => 'dashboardPerPage',
            'ariaLabel'   => 'Navigasi halaman pengajuan',
        ]); ?>
    </div>
</div>
</div>
