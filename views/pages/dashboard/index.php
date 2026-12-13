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
if (isset($canAccessSigning)) {
    $canSignDocs = (bool) $canAccessSigning;
} else {
    $authorityFlag = $hasSigningAuthority ?? in_array($currentRole, ['dosen', 'mahasiswa_berpangkat'], true);
    $hasSigningPerm = false;
    foreach (['ttd_dokumen', 'catatan_revisi', 'pengesahan_final', 'bulk_sign'] as $signingTaskKey) {
        if (\App\Models\User::hasRolePermission(['role' => $currentRole], $signingTaskKey)) {
            $hasSigningPerm = true;
            break;
        }
    }
    $canSignDocs = $authorityFlag && $hasSigningPerm;
}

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
            <?php if ($canSignDocs): ?>
                <a href="/pengesahan" class="mob-btn-soft-pill is-accent w-100" title="Antrean Pengesahan Dokumen">
                    <img src="/assets/images/icon_pengesahan.svg" alt="" width="18" height="18" aria-hidden="true">
                    <span>PENGESAHAN</span>
                </a>
            <?php endif; ?>
        </div>
    </section>

    <!-- 2. 2x2 KPI Stat Cards (4 metrik identik dengan Web) -->
    <section class="mob-kpi-grid" aria-label="Ringkasan status pengajuan">
        <?php partial('metric-card', [
            'label'   => $metrics['total']['label'] ?? 'TOTAL PENGAJUAN',
            'value'   => $metrics['total']['count'] ?? '0 Berkas',
            'sub'     => $metrics['total']['sub'] ?? 'Dokumen terdaftar di sistem',
            'icon'    => 'fa-regular fa-folder-open',
            'tone'    => 'purple',
            'variant' => 'mobile',
        ]); ?>
        <?php partial('metric-card', [
            'label'   => $metrics['waiting']['label'] ?? 'MENUNGGU TTD',
            'value'   => $metrics['waiting']['count'] ?? '0 Berkas',
            'sub'     => $metrics['waiting']['sub'] ?? 'Dalam antrean verifikasi penandatangan',
            'icon'    => 'fa-regular fa-clock',
            'tone'    => 'amber',
            'variant' => 'mobile',
        ]); ?>
        <?php partial('metric-card', [
            'label'   => $metrics['revision']['label'] ?? 'PERLU REVISI',
            'value'   => $metrics['revision']['count'] ?? '0 Berkas',
            'sub'     => $metrics['revision']['sub'] ?? 'Tidak ada catatan revisi tertunda',
            'icon'    => 'fa-solid fa-rotate-left',
            'tone'    => 'rose',
            'variant' => 'mobile',
        ]); ?>
        <?php partial('metric-card', [
            'label'   => $metrics['completed']['label'] ?? 'SELESAI DISAHKAN',
            'value'   => $metrics['completed']['count'] ?? '0 Berkas',
            'sub'     => $metrics['completed']['sub'] ?? 'Dokumen sah & terenkripsi',
            'icon'    => 'fa-solid fa-shield-halved',
            'tone'    => 'emerald',
            'variant' => 'mobile',
        ]); ?>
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
                            <?php partial('status-badge', ['status' => $doc['display_status'] ?? $doc['status']]); ?>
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
                            <?php
                            $mobDocId = (string) ($doc['id'] ?? '');
                            $mobIsCompleted = (strtoupper((string) ($doc['status'] ?? '')) === 'SELESAI');
                            $mobIsOwner = \App\Models\Document::isOwnerUser($doc, \App\Helpers\Auth::user());
                            $mobPreviewHref = '/dokumen/pratinjau?id=' . rawurlencode($mobDocId);
                            $mobDownloadHref = '/dokumen/unduh?id=' . rawurlencode($mobDocId);
                            $mobTrackingHref = '/pelacakan/detail?id=' . rawurlencode($mobDocId);
                            ?>
                            <?php if ($mobIsCompleted): ?>
                                <div class="mob-doc-btn-group">
                                    <button
                                        type="button"
                                        class="mob-doc-action-btn is-primary btn-doc-preview-completed"
                                        data-doc-id="<?= e($mobDocId) ?>"
                                        data-doc-title="<?= e($doc['title']) ?>"
                                        data-doc-version="<?= e($doc['version'] ?? 'v1') ?>"
                                        data-preview-url="<?= e($mobPreviewHref) ?>"
                                        data-download-url="<?= e($mobDownloadHref) ?>"
                                        data-tracking-url="<?= e($mobTrackingHref) ?>"
                                        data-can-download="<?= $mobIsOwner ? '1' : '0' ?>"
                                    >
                                        <i class="fa-regular fa-eye" aria-hidden="true"></i> Pratinjau
                                    </button>
                                    <?php if ($mobIsOwner): ?>
                                        <a href="<?= e($mobDownloadHref) ?>" class="mob-doc-action-btn">
                                            <i class="fa-solid fa-download" aria-hidden="true"></i> Unduh
                                        </a>
                                    <?php endif; ?>
                                </div>
                            <?php else: ?>
                                <a href="<?= e($actUrl) ?>" class="mob-doc-action-btn <?= $actLabel === 'Bubuhi' ? 'is-primary' : '' ?>">
                                    <?= e($actLabel) ?> <i class="fa-solid fa-chevron-right" aria-hidden="true"></i>
                                </a>
                            <?php endif; ?>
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

    <!-- Action Tiles Interaktif (AJUKAN, MEMINTA, plus PENGESAHAN sesuai hak akses penandatangan) -->
    <nav class="dashboard-action-tiles-row" aria-label="Aksi cepat pengajuan">
        <a href="/ajukan" class="action-tile-btn" title="Ajukan Dokumen Baru dari Template">
            <img src="/assets/images/icon_ajukan.svg" alt="" width="56" height="63" class="action-tile-svg-ajukan" aria-hidden="true">
            <span class="action-tile-label">AJUKAN</span>
        </a>

        <a href="/minta" class="action-tile-btn" title="Unggah Berkas &amp; Minta Tanda Tangan">
            <img src="/assets/images/icon_meminta.svg" alt="" width="94" height="63" class="action-tile-svg-meminta" aria-hidden="true">
            <span class="action-tile-label">MEMINTA</span>
        </a>

        <?php if ($canSignDocs): ?>
            <a href="/pengesahan" class="action-tile-btn" title="Antrean Pengesahan Dokumen">
                <img src="/assets/images/icon_pengesahan.svg" alt="" width="60" height="63" class="action-tile-svg-pengesahan" aria-hidden="true">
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
                                    <?php partial('status-badge', ['status' => $doc['display_status'] ?? $doc['status']]); ?>
                                </td>

                                <td class="text-center">
                                    <?php
                                    $dashDocId = (string) ($doc['id'] ?? '');
                                    $dashIsCompleted = (strtoupper((string) ($doc['status'] ?? '')) === 'SELESAI');
                                    $dashIsOwner = \App\Models\Document::isOwnerUser($doc, \App\Helpers\Auth::user());
                                    $dashPreviewHref = '/dokumen/pratinjau?id=' . rawurlencode($dashDocId);
                                    $dashDownloadHref = '/dokumen/unduh?id=' . rawurlencode($dashDocId);
                                    $dashTrackingHref = '/pelacakan/detail?id=' . rawurlencode($dashDocId);
                                    ?>
                                    <?php if ($dashIsCompleted): ?>
                                        <div class="doc-action-group">
                                            <button
                                                type="button"
                                                class="btn-table-action-preview btn-doc-preview-completed"
                                                data-doc-id="<?= e($dashDocId) ?>"
                                                data-doc-title="<?= e($doc['title']) ?>"
                                                data-doc-version="<?= e($doc['version'] ?? 'v1') ?>"
                                                data-preview-url="<?= e($dashPreviewHref) ?>"
                                                data-download-url="<?= e($dashDownloadHref) ?>"
                                                data-tracking-url="<?= e($dashTrackingHref) ?>"
                                                data-can-download="<?= $dashIsOwner ? '1' : '0' ?>"
                                                title="Pratinjau dokumen PDF selesai <?= e($doc['title']) ?>"
                                            >
                                                <i class="fa-regular fa-eye" aria-hidden="true"></i>
                                                <span>Pratinjau</span>
                                            </button>
                                            <?php if ($dashIsOwner): ?>
                                                <a href="<?= e($dashDownloadHref) ?>" class="btn-table-action" title="Unduh dokumen final <?= e($doc['title']) ?>">
                                                    Unduh
                                                </a>
                                            <?php endif; ?>
                                        </div>
                                    <?php else: ?>
                                        <a href="<?= e($actUrl) ?>" class="btn-table-action <?= $actLabel === 'Bubuhi' ? 'btn-bubuhi' : '' ?>">
                                            <?= e($actLabel) ?>
                                        </a>
                                    <?php endif; ?>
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

<?php partial('document-preview-modal'); ?>
<script src="/assets/vendor/pdfjs/pdf.min.js"></script>
