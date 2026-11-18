<?php
$roleLabels = [
    'admin_jurusan'        => 'Admin Jurusan TIK',
    'dosen'                => 'Dosen',
    'mahasiswa_berpangkat' => 'Mahasiswa Berpangkat',
    'mahasiswa'            => 'Mahasiswa',
];
$currentRole = $userRole ?? 'mahasiswa';
$displayRole = $roleLabels[$currentRole] ?? 'Mahasiswa';
$canSignDocs = $hasSigningAuthority ?? in_array($currentRole, ['dosen', 'mahasiswa_berpangkat'], true);

$pag = $pagination ?? [
    'total'       => count($documents ?? []),
    'per_page'    => 10,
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
        'per_page' => (int) ($pag['per_page'] ?? 10),
        'sort'     => (string) ($pag['sort'] ?? 'desc'),
    ], $overrides);
    return '/dashboard?' . http_build_query($params);
};

$nextSort = ($pag['sort'] ?? 'desc') === 'asc' ? 'desc' : 'asc';
$sortUrl = $buildDashboardUrl(['sort' => $nextSort, 'page' => 1]);
$sectionTitle = $tableTitle ?? 'Semua Pengajuan';
$seeAllHref = $seeAllUrl ?? '/dokumen';
?>
<div class="dashboard-page">
    <div class="page-header-strip mb-4">
        <span class="page-eyebrow">DASBOR <?= strtoupper(e($displayRole)) ?></span>
        <h1 class="page-title">Selamat datang, <?= e($userName ?? 'Pengguna') ?></h1>
        <p class="page-subtitle"><?= e($displayRole) ?> | Jurusan Teknik Informatika &amp; Komputer PNJ</p>
    </div>

    <!-- Ringkasan metrik -->
    <div class="dashboard-metrics-strip">
        <div class="metric-item">
            <span class="metric-label"><?= e($metrics['total']['label'] ?? 'TOTAL PENGAJUAN') ?></span>
            <div class="metric-value"><?= e($metrics['total']['count'] ?? '0 Berkas') ?></div>
            <span class="metric-sub"><?= e($metrics['total']['sub'] ?? 'Dokumen terdaftar di sistem') ?></span>
        </div>

        <div class="metric-item">
            <span class="metric-label"><?= e($metrics['waiting']['label'] ?? 'MENUNGGU TTD') ?></span>
            <div class="metric-value"><?= e($metrics['waiting']['count'] ?? '0 Berkas') ?></div>
            <span class="metric-sub"><?= e($metrics['waiting']['sub'] ?? 'Dalam antrean verifikasi dosen') ?></span>
        </div>

        <div class="metric-item">
            <span class="metric-label"><?= e($metrics['revision']['label'] ?? 'PERLU REVISI') ?></span>
            <div class="metric-value"><?= e($metrics['revision']['count'] ?? '0 Berkas') ?></div>
            <span class="metric-sub"><?= e($metrics['revision']['sub'] ?? 'Perlu perbaikan berkas') ?></span>
        </div>

        <div class="metric-item">
            <span class="metric-label"><?= e($metrics['completed']['label'] ?? 'SELESAI DISAHKAN') ?></span>
            <div class="metric-value"><?= e($metrics['completed']['count'] ?? '0 Berkas') ?></div>
            <span class="metric-sub"><?= e($metrics['completed']['sub'] ?? 'Dokumen sah & terenkripsi') ?></span>
        </div>
    </div>

    <!-- Tombol aksi cepat sesuai role -->
    <div class="dashboard-action-tiles-row">
        <a href="/ajukan" class="action-tile-btn" title="Ajukan Dokumen Baru">
            <img src="/assets/images/icon_ajukan.svg" alt="" width="56" height="63" class="action-tile-svg-ajukan" aria-hidden="true">
            <span class="action-tile-label">AJUKAN</span>
        </a>

        <a href="/minta" class="action-tile-btn" title="Minta Pengesahan">
            <img src="/assets/images/icon_meminta.svg" alt="" width="94" height="63" class="action-tile-svg-meminta" aria-hidden="true">
            <span class="action-tile-label">MEMINTA</span>
        </a>

        <?php if ($currentRole === 'mahasiswa_berpangkat' && $canSignDocs): ?>
            <a href="/pengesahan" class="action-tile-btn" title="Antrean Pengesahan Organisasi">
                <i class="fa-solid fa-file-signature action-tile-icon-fa" aria-hidden="true"></i>
                <span class="action-tile-label">PENGESAHAN</span>
            </a>
        <?php endif; ?>
    </div>

    <!-- Card Tabel Pengajuan / Antrean -->
    <div class="dashboard-table-card">
        <div class="dashboard-table-header">
            <h2 class="section-card-title mb-0"><?= e($sectionTitle) ?></h2>
            <a href="<?= e($seeAllHref) ?>" class="btn-dashboard-see-all">Lihat semua</a>
        </div>

        <div class="table-responsive">
            <table class="table document-table mb-0 align-middle">
                <thead>
                    <tr>
                        <th scope="col" style="width: 32%;">DOKUMEN</th>
                        <th scope="col" style="width: 14%;">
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
                                    'title'    => 'Belum Ada File',
                                    'subtitle' => 'Belum ada pengajuan dokumen aktif.',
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
