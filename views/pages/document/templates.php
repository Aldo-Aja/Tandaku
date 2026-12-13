<?php
// Halaman katalog template dokumen otomatis mahasiswa (Figma 61:2869 + Modal Auto-fill 61:2165)
$extraStyles = $extraStyles ?? ['/assets/css/mahasiswa-submission-revision.css', '/assets/css/admin-monitoring.css'];
$extraScripts = $extraScripts ?? ['/assets/js/mahasiswa-submission-revision.js', '/assets/js/admin-monitoring.js'];

$templatesList = isset($templates) && is_array($templates) ? array_values($templates) : [];
$statusOptions = isset($statuses) && is_array($statuses) ? $statuses : ['Baru Diperbarui', 'Aktif'];
$categoryOptions = isset($categories) && is_array($categories) ? $categories : [];
$activeFilters = isset($filters) && is_array($filters) ? $filters : [
    'status'    => '',
    'category'  => '',
    'date_from' => '',
    'date_to'   => '',
    'q'         => '',
];
$hasActiveFilters = !empty($hasFilters);

$studentProfile = isset($studentData) && is_array($studentData) ? $studentData : [
    'name'        => $userName ?? 'Pengguna',
    'nim'         => '2207411028',
    'prodi'       => 'D4 Teknik Informatika',
    'jurusan'     => 'Jurusan Teknik Informatika & Komputer (TIK)',
    'institution' => 'Politeknik Negeri Jakarta',
    'semester'    => 'Semester VII (Tujuh)',
    'date'        => date('d-m-Y'),
];

$defaultPreviewTemplate = $templatesList[0] ?? [
    'slug'           => 'surat-pengantar-magang',
    'title'          => 'Surat Pengantar Magang',
    'letter_number'  => '0842/PL3.18/TIK/AK/2026',
    'body_paragraph' => 'Adalah benar mahasiswa aktif pada Jurusan Teknik Informatika dan Komputer Politeknik Negeri Jakarta. Surat ini diterbitkan sebagai pengantar resmi untuk permohonan pelaksanaan Magang Industri / Praktik Kerja Lapangan (PKL) pada perusahaan mitra.',
    'signers_detail' => [
        ['stage' => 'Koordinator Prodi', 'name' => 'Budi Santoso, S.T., M.Kom.', 'nip' => '198309142008121003', 'id_label' => 'NIP'],
        ['stage' => 'Pengesahan Kajur', 'name' => 'Dr. Eng. Rusmadi, S.T., M.T.', 'nip' => '197511082001121001', 'id_label' => 'NIP'],
    ],
];

$clearSearchUrl = '/ajukan';
$searchCarryParams = array_filter([
    'status'    => $activeFilters['status'] ?? '',
    'category'  => $activeFilters['category'] ?? '',
    'date_from' => $activeFilters['date_from'] ?? '',
    'date_to'   => $activeFilters['date_to'] ?? '',
], static fn($val): bool => $val !== '');
if (!empty($searchCarryParams)) {
    $clearSearchUrl .= '?' . http_build_query($searchCarryParams);
}
?>
<div class="template-catalog-page">
    <!-- Header Halaman (Figma 61:2872) -->
    <div class="page-header-strip template-page-header page-header-with-search mb-3">
        <div>
            <span class="page-eyebrow template-eyebrow">Template dokumen</span>
            <h1 class="page-title submission-main-title mb-1">Template Dokumen</h1>
            <p class="page-subtitle mb-0"><?= e($userName ?? 'Pengguna') ?> | Jurusan Teknik Informatika &amp; Komputer PNJ</p>
        </div>
        <?php partial('header-search', ['searchAction' => $searchAction ?? '/ajukan']); ?>
    </div>

    <?php if (($activeFilters['q'] ?? '') !== ''): ?>
        <div class="mb-3">
            <a href="<?= e($clearSearchUrl) ?>" class="doc-search-chip" title="Hapus kata kunci pencarian">
                <span>Pencarian: &ldquo;<?= e($activeFilters['q']) ?>&rdquo;</span>
                <i class="fa-solid fa-xmark" aria-hidden="true"></i>
            </a>
        </div>
    <?php endif; ?>

    <!-- Bar Filter 1 Baris Langsung di Bawah Garis Pemisah Header (Figma 61:2869) -->
    <form method="get" action="/ajukan" class="template-filter-bar-row mb-4" data-admin-filter-form aria-label="Filter katalog template dokumen">
        <?php if (($activeFilters['q'] ?? '') !== ''): ?>
            <input type="hidden" name="q" value="<?= e($activeFilters['q']) ?>">
        <?php endif; ?>

        <div class="doc-filter-group">
            <label for="templateFilterStatus" class="doc-filter-label">Status</label>
            <select name="status" id="templateFilterStatus" class="doc-filter-select" onchange="this.form.submit()">
                <option value="">Semua Status</option>
                <?php foreach ($statusOptions as $statusOption): ?>
                    <option value="<?= e($statusOption) ?>" <?= ($activeFilters['status'] ?? '') === $statusOption ? 'selected' : '' ?>>
                        <?= e($statusOption) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="doc-filter-group">
            <label for="templateFilterCategory" class="doc-filter-label">Kategori</label>
            <select name="category" id="templateFilterCategory" class="doc-filter-select doc-filter-select-wide" onchange="this.form.submit()">
                <option value="">Semua Kategori</option>
                <?php foreach ($categoryOptions as $cat): ?>
                    <option value="<?= e($cat) ?>" <?= ($activeFilters['category'] ?? '') === $cat ? 'selected' : '' ?>>
                        <?= e($cat) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <?php
        $rawTplFrom = (string) ($activeFilters['date_from'] ?? '');
        $displayTplFrom = preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $rawTplFrom, $tfMatch)
            ? ($tfMatch[3] . '-' . $tfMatch[2] . '-' . $tfMatch[1])
            : 'dd/mm/yyyy';
        $rawTplTo = (string) ($activeFilters['date_to'] ?? '');
        $displayTplTo = preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $rawTplTo, $ttMatch)
            ? ($ttMatch[3] . '-' . $ttMatch[2] . '-' . $ttMatch[1])
            : 'dd/mm/yyyy';
        ?>
        <div class="doc-filter-group">
            <span id="templateFilterDateFromLabel" class="doc-filter-label">Dari Tanggal</span>
            <div class="admin-dp" data-admin-datepicker data-placeholder="dd/mm/yyyy">
                <input type="hidden" name="date_from" id="templateFilterDateFrom" value="<?= e($rawTplFrom) ?>" data-admin-dp-value>
                <button
                    type="button"
                    class="admin-dp-trigger<?= $rawTplFrom !== '' ? ' has-value' : '' ?>"
                    data-admin-dp-trigger
                    aria-labelledby="templateFilterDateFromLabel"
                    aria-expanded="false"
                    aria-haspopup="dialog"
                >
                    <span data-admin-dp-label><?= e($displayTplFrom) ?></span>
                    <i class="fa-regular fa-calendar admin-dp-icon" aria-hidden="true"></i>
                </button>
                <div class="admin-dp-popover" data-admin-dp-popover role="dialog" aria-label="Pilih tanggal mulai" hidden></div>
            </div>
        </div>

        <div class="doc-filter-group">
            <span id="templateFilterDateToLabel" class="doc-filter-label">Sampai Tanggal</span>
            <div class="admin-dp" data-admin-datepicker data-placeholder="dd/mm/yyyy">
                <input type="hidden" name="date_to" id="templateFilterDateTo" value="<?= e($rawTplTo) ?>" data-admin-dp-value>
                <button
                    type="button"
                    class="admin-dp-trigger<?= $rawTplTo !== '' ? ' has-value' : '' ?>"
                    data-admin-dp-trigger
                    aria-labelledby="templateFilterDateToLabel"
                    aria-expanded="false"
                    aria-haspopup="dialog"
                >
                    <span data-admin-dp-label><?= e($displayTplTo) ?></span>
                    <i class="fa-regular fa-calendar admin-dp-icon" aria-hidden="true"></i>
                </button>
                <div class="admin-dp-popover" data-admin-dp-popover role="dialog" aria-label="Pilih tanggal akhir" hidden></div>
            </div>
        </div>

        <div class="doc-filter-actions">
            <?php partial('filter-result-badge', [
                'hasFilter' => !empty($hasActiveFilters),
                'total'     => count($templatesList),
                'unit'      => 'template',
            ]); ?>
            <?php if ($hasActiveFilters): ?>
                <a href="/ajukan" class="btn-doc-filter-reset">Atur Ulang</a>
            <?php endif; ?>
        </div>
    </form>

    <!-- Grid 3 Kolom Kartu Template Surat (Figma 61:2880) -->
    <?php if (empty($templatesList)): ?>
        <div class="dashboard-table-card template-empty-wrap">
            <?php partial('empty-state', [
                'title'      => 'Belum Ada Berkas',
                'subtitle'   => $hasActiveFilters ? 'Tidak ada template dokumen yang sesuai dengan filter saat ini.' : 'Belum ada template surat resmi yang tersedia.',
                'resetUrl'   => $hasActiveFilters ? '/ajukan' : '',
                'resetLabel' => 'Atur Ulang Filter',
            ]); ?>
        </div>
    <?php else: ?>
        <div class="template-cards-grid template-figma-grid">
            <?php foreach ($templatesList as $index => $item):
                $itemStatus = $item['status'] ?? ($item['badge'] ?? 'Aktif');
                $itemSlug = $item['slug'] ?? strtolower(trim((string) preg_replace('/[^a-zA-Z0-9]+/', '-', (string) $item['title']), '-'));
                $flowSteps = is_array($item['flow'] ?? null) ? array_values($item['flow']) : [];
                $flowCount = count($flowSteps);
            ?>
                <article class="template-card template-figma-card">
                    <div class="template-card-split">
                        <!-- Kolom Kiri Ramping: Ikon Dokumen + Garis Vertikal Putus-Putus Ungu -->
                        <div class="template-card-rail" aria-hidden="true">
                            <div class="template-rail-icon-box">
                                <img
                                    src="/assets/images/icon_template_doc.svg"
                                    alt=""
                                    width="20"
                                    height="24"
                                    class="template-doc-svg"
                                >
                            </div>
                            <div class="template-rail-dashed-line"></div>
                        </div>

                        <!-- Kolom Konten Kartu -->
                        <div class="template-card-main">
                            <!-- 2 Badge Ditumpuk Vertikal di Kanan Atas -->
                            <div class="template-card-badges-col">
                                <span class="template-badge-category-soft"><?= e($item['category']) ?></span>
                                <span class="template-badge-status-soft"><?= e($itemStatus) ?></span>
                            </div>

                            <!-- Judul & Deskripsi 2 Baris -->
                            <div class="template-card-copy">
                                <h2 class="template-card-title"><?= e($item['title']) ?></h2>
                                <p class="template-card-desc"><?= e($item['description']) ?></p>
                            </div>

                            <!-- Proses Pengiriman (Sentence Case + Panah Putus-Putus) -->
                            <div class="template-flow-block">
                                <div class="template-flow-heading">Proses Pengiriman</div>
                                <div class="template-flow-track">
                                    <?php
                                    $signersDetail = is_array($item['signers_detail'] ?? null) ? array_values($item['signers_detail']) : [];
                                    foreach ($flowSteps as $fIdx => $step):
                                        $isFirst = ($fIdx === 0);
                                        $isLast = ($fIdx === ($flowCount - 1));
                                        $pillClass = $isLast
                                            ? 'is-stage-final'
                                            : ($isFirst ? 'is-stage-start' : 'is-stage-middle');
                                        $stageDetail = $signersDetail[$fIdx] ?? null;
                                        $stageTooltip = is_array($stageDetail)
                                            ? ((string) ($stageDetail['name'] ?? $step)) . ' | Estimasi ' . ((string) ($stageDetail['estimate_label'] ?? '± 3,0 Hari'))
                                            : '';
                                    ?>
                                        <span class="template-flow-step">
                                            <?php if ($fIdx > 0): ?>
                                                <span class="template-flow-dashed-arrow" aria-hidden="true">
                                                    <span class="template-flow-dash-seg"></span>
                                                    <i class="fa-solid fa-chevron-right template-flow-chevron"></i>
                                                </span>
                                            <?php endif; ?>
                                            <span class="template-stage-pill <?= $pillClass ?>"<?= $stageTooltip !== '' ? ' title="' . e($stageTooltip) . '"' : '' ?>><?= e($step) ?></span>
                                        </span>
                                    <?php endforeach; ?>
                                </div>
                            </div>

                            <!-- Baris Pemeriksa & Ringkasan Estimasi Durasi TTD -->
                            <div class="template-reviewer-line">
                                <i class="fa-solid fa-users template-reviewer-icon" aria-hidden="true"></i>
                                <span>Diperiksa: <?= e($item['reviewer']) ?></span>
                            </div>
                            <div class="template-estimate-line" title="<?= e($item['estimate_source_summary'] ?? 'Standar SLA prodi (3 Hari per tahap)') ?>">
                                <i class="fa-regular fa-clock template-estimate-icon" aria-hidden="true"></i>
                                <span>Estimasi Total TTD: <strong><?= e($item['estimate_total_label'] ?? '± 3,0 Hari') ?></strong></span>
                            </div>
                        </div>
                    </div>

                    <!-- Baris Aksi Bawah: 2 Tombol Outline Ungu Sama Lebar (Preview & Ajukan) -->
                    <div class="template-card-actions template-figma-actions">
                        <button
                            type="button"
                            class="template-btn-outline-primary btn-trigger-detail"
                            data-index="<?= (int) $index ?>"
                            title="Pratinjau dokumen <?= e($item['title']) ?>"
                        >
                            <span>Pratinjau</span>
                        </button>

                        <form action="/ajukan/instant" method="POST" class="template-ajukan-form m-0">
                            <?= \App\Helpers\Csrf::field() ?>
                            <input type="hidden" name="template_slug" value="<?= e($itemSlug) ?>">
                            <input type="hidden" name="template_title" value="<?= e($item['title']) ?>">
                            <button
                                type="submit"
                                class="template-btn-outline-primary btn-card-ajukan"
                                title="Langsung ajukan dokumen <?= e($item['title']) ?>"
                            >
                                <span class="btn-submit-text">Ajukan</span>
                                <span class="spinner-border spinner-border-sm btn-submit-spinner d-none" role="status" aria-hidden="true"></span>
                            </button>
                        </form>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>

<!-- Modal Pratinjau Dokumen Pengajuan (Figma 61:2165) -->
<div class="modal fade" id="templatePreviewModal" tabindex="-1" aria-labelledby="templatePreviewModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable template-preview-dialog">
        <div class="modal-content template-preview-modal-content">
            <div class="modal-header template-preview-modal-header">
                <div class="template-preview-header-left">
                    <h2 class="template-preview-modal-title mb-0" id="templatePreviewModalLabel">
                        Pratinjau Dokumen Pengajuan
                    </h2>
                    <span class="template-autofill-badge">
                        <img
                            src="/assets/images/icon_badge_auto_filled.svg"
                            alt=""
                            width="16.3841"
                            height="15.3285"
                            class="template-autofill-icon"
                            aria-hidden="true"
                        >
                        <span>Data Terisi Otomatis</span>
                    </span>
                </div>
                <button type="button" class="template-modal-close-btn" data-bs-dismiss="modal" aria-label="Tutup pratinjau">
                    <img
                        src="/assets/images/icon_modal_close.svg"
                        alt=""
                        width="15.5"
                        height="15.5"
                        aria-hidden="true"
                    >
                </button>
            </div>

            <div class="template-modal-divider" aria-hidden="true"></div>

            <div class="modal-body template-preview-modal-body">
                <!-- Pratinjau PDF Asli Template Terisi -->
                <div class="w-100 mb-2" style="background: var(--color-surface); border: 1px solid var(--color-primary-border); border-radius: 10px; overflow: hidden;">
                    <iframe
                        id="templatePdfPreviewFrame"
                        title="Pratinjau PDF Template Dokumen"
                        src="<?= !empty($defaultPreviewTemplate['slug']) ? '/ajukan/unduh?template=' . e(rawurlencode((string) $defaultPreviewTemplate['slug'])) . '&inline=1#view=FitH' : 'about:blank' ?>"
                        style="width: 100%; height: 520px; border: 0; display: block;"
                    ></iframe>
                </div>

                <!-- Lembar Surat A4 (Fallback tersembunyi untuk kompatibilitas elemen JS) -->
                <div class="document-sheet-a4 d-none">
                    <!-- Kop Surat Resmi -->
                    <div class="kop-surat-header">
                        <p class="kop-instansi-1">KEMENTERIAN PENDIDIKAN TINGGI, SAINS, DAN TEKNOLOGI</p>
                        <h3 class="kop-instansi-2">POLITEKNIK NEGERI JAKARTA</h3>
                        <h4 class="kop-jurusan">JURUSAN TEKNIK INFORMATIKA DAN KOMPUTER</h4>
                        <p class="kop-alamat">Jalan Prof. Dr. G.A. Siwabessy, Kampus UI Depok 16425 - Laman: www.pnj.ac.id</p>
                    </div>

                    <!-- Nomor & Perihal Surat -->
                    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
                        <div>
                            <div><strong>Nomor:</strong> <span class="font-mono" id="docNumberText"><?= e($defaultPreviewTemplate['letter_number']) ?></span></div>
                            <div><strong>Lampiran:</strong> -</div>
                            <div><strong>Perihal:</strong> <span id="docSubjectText"><?= e($defaultPreviewTemplate['title']) ?></span></div>
                        </div>
                        <div class="text-md-end">
                            <span>Depok, <span class="font-mono"><?= e($studentProfile['date']) ?></span></span>
                        </div>
                    </div>

                    <!-- Judul Dokumen -->
                    <div class="text-center my-3 py-2 border-top border-bottom">
                        <h5 class="fw-bold mb-0 text-uppercase" id="docTitleHeading"><?= e($defaultPreviewTemplate['title']) ?></h5>
                    </div>

                    <!-- Pembuka Surat -->
                    <p class="mb-2">Yang bertanda tangan di bawah ini, Pimpinan Jurusan Teknik Informatika dan Komputer Politeknik Negeri Jakarta menerangkan dengan sebenarnya bahwa:</p>

                    <!-- Tabel Identitas Pengaju Auto-filled -->
                    <?php $isDosenTemplateView = (($userRole ?? '') === 'dosen'); ?>
                    <table class="doc-preview-meta-table">
                        <tr>
                            <td class="col-label"><?= $isDosenTemplateView ? 'Nama Pengaju' : 'Nama Mahasiswa' ?></td>
                            <td class="col-colon">:</td>
                            <td class="col-val doc-preview-student-name" id="docStudentName"><?= e($studentProfile['name']) ?></td>
                        </tr>
                        <tr>
                            <td class="col-label"><?= $isDosenTemplateView ? 'Nomor Induk Pegawai (NIP)' : 'Nomor Induk Mahasiswa (NIM)' ?></td>
                            <td class="col-colon">:</td>
                            <td class="col-val font-mono" id="docStudentNim"><?= e($studentProfile['nim']) ?></td>
                        </tr>
                        <tr>
                            <td class="col-label">Program Studi</td>
                            <td class="col-colon">:</td>
                            <td class="col-val"><?= e($studentProfile['prodi']) ?></td>
                        </tr>
                        <tr>
                            <td class="col-label">Jurusan</td>
                            <td class="col-colon">:</td>
                            <td class="col-val"><?= e($studentProfile['jurusan']) ?></td>
                        </tr>
                        <tr>
                            <td class="col-label">Semester / Tahun Akademik</td>
                            <td class="col-colon">:</td>
                            <td class="col-val"><?= e($studentProfile['semester']) ?> / TA 2026/2027</td>
                        </tr>
                    </table>

                    <!-- Isi Surat Dinamis -->
                    <p class="mb-3" id="docBodyParagraph"><?= e($defaultPreviewTemplate['body_paragraph']) ?></p>

                    <p class="mb-4">Demikian surat keterangan ini dibuat dengan sebenarnya untuk dapat dipergunakan sebagaimana mestinya.</p>

                    <!-- Kolom Tanda Tangan Alur Pengesahan -->
                    <div class="doc-preview-signers-row" id="docSignersRow">
                        <?php foreach ($defaultPreviewTemplate['signers_detail'] ?? [] as $signerInfo): ?>
                            <div class="doc-preview-signer-col">
                                <div class="doc-preview-signer-stage"><?= e($signerInfo['stage']) ?></div>
                                <div class="doc-preview-signer-stamp">
                                    <span class="font-mono"><i class="fa-solid fa-stamp me-1" aria-hidden="true"></i> Tanda Tangan Digital</span>
                                </div>
                                <div class="doc-preview-signer-name border-top pt-1"><?= e($signerInfo['name']) ?></div>
                                <div class="doc-preview-signer-nip font-mono"><?= e($signerInfo['id_label'] ?? 'NIP') ?>. <?= e($signerInfo['nip']) ?></div>
                                <div class="doc-preview-signer-est" title="<?= e($signerInfo['estimate_basis'] ?? 'Standar SLA prodi (3 Hari)') ?>">Estimasi <?= e($signerInfo['estimate_label'] ?? '± 3,0 Hari') ?></div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>

            <!-- Footer Modal & Tombol Langsung Ajukan Dokumen -->
            <div class="modal-footer template-preview-modal-footer">
                <div class="template-modal-estimate-summary" id="modalEstimateTotalBox" title="<?= e($defaultPreviewTemplate['estimate_source_summary'] ?? 'Standar SLA prodi (3 Hari per tahap)') ?>">
                    <i class="fa-regular fa-clock me-1" aria-hidden="true"></i>
                    <span>Estimasi Total TTD: <strong id="modalEstimateTotalValue"><?= e($defaultPreviewTemplate['estimate_total_label'] ?? '± 3,0 Hari') ?></strong></span>
                </div>
                <form action="/ajukan/instant" method="POST" id="instantSubmitForm" class="m-0">
                    <?= \App\Helpers\Csrf::field() ?>
                    <input type="hidden" name="template_slug" id="formTemplateSlug" value="<?= e($defaultPreviewTemplate['slug']) ?>">
                    <input type="hidden" name="template_title" id="formTemplateTitle" value="<?= e($defaultPreviewTemplate['title']) ?>">
                    <button type="submit" class="btn-instant-submit" id="btnSubmitInstant">
                        <span class="btn-submit-text">Langsung Ajukan Dokumen</span>
                        <span class="spinner-border spinner-border-sm btn-submit-spinner d-none" role="status" aria-hidden="true"></span>
                        <img
                            src="/assets/images/icon_send_white.svg"
                            alt=""
                            width="13.9209"
                            height="13.9209"
                            class="btn-submit-icon"
                            aria-hidden="true"
                        >
                    </button>
                </form>
            </div>
        </div>
    </div>
</div>

<!-- Modal Konfirmasi Pengajuan Dokumen -->
<div class="modal fade" id="templateAjukanConfirmModal" tabindex="-1" aria-labelledby="templateAjukanConfirmModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="modal-title fs-5 fw-bold mb-0" id="templateAjukanConfirmModalLabel">Konfirmasi Pengajuan Dokumen</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body">
                <p class="mb-2">Apakah Anda yakin ingin mengajukan dokumen template berikut?</p>
                <div class="p-3 rounded-3 bg-light border">
                    <div class="fw-semibold" id="confirmAjukanTemplateTitle">-</div>
                </div>
                <p class="small text-muted mt-2 mb-0">Dokumen akan dibuat otomatis menggunakan identitas profil Anda dan dikirim ke antrean verifikasi.</p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Batal</button>
                <button type="button" class="btn btn-primary" id="btnConfirmAjukanTemplate">Ya, Ajukan Dokumen</button>
            </div>
        </div>
    </div>
</div>

<script type="application/json" id="templateCatalogData"><?= json_encode($templatesList, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>
