<?php
// Halaman ajukan tanda tangan - katalog template dokumen otomatis mahasiswa (Figma Section 34:1916)
$templatesList = isset($templates) && is_array($templates) ? array_values($templates) : [];
$totalCatalogCount = isset($allTemplatesCount) ? (int) $allTemplatesCount : count($templatesList);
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
    'nim'         => '2307411082',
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
        ['stage' => 'Koordinator Prodi', 'name' => 'Budi Santoso, S.T., M.Kom.', 'nip' => '198309142008121003'],
        ['stage' => 'Pengesahan Kajur', 'name' => 'Dr. Eng. Rusmadi, S.T., M.T.', 'nip' => '197511082001121001'],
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
    <!-- Header Halaman (Figma 34:2402 + DESIGN.md §8) -->
    <div class="page-header-strip d-flex flex-column flex-md-row justify-content-between align-items-md-end gap-3 mb-4">
        <div>
            <span class="page-eyebrow">KATALOG TEMPLATE DOKUMEN DIGITAL</span>
            <h1 class="page-title submission-main-title mb-1">Ajukan Tanda Tangan</h1>
            <p class="page-subtitle mb-0"><?= e($userName ?? 'Pengguna') ?> | Jurusan Teknik Informatika &amp; Komputer PNJ</p>
        </div>

        <div class="d-flex align-items-center flex-wrap gap-2">
            <a href="/ajukan" class="btn-doc-header-action is-active" aria-current="page" title="Katalog Template Surat Otomatis">
                <img src="/assets/images/icon_ajukan.svg" alt="" width="16" height="18" class="btn-doc-header-icon" aria-hidden="true">
                <span>Ajukan TTD</span>
            </a>
            <a href="/minta" class="btn-doc-header-action" title="Unggah dan Minta Tanda Tangan Mandiri">
                <img src="/assets/images/icon_meminta.svg" alt="" width="22" height="16" class="btn-doc-header-icon" aria-hidden="true">
                <span>Minta TTD</span>
            </a>
        </div>
    </div>

    <!-- Card Utama Katalog Template (Figma 34:2430) -->
    <section class="dashboard-table-card document-list-card template-catalog-card" aria-labelledby="catalogSectionTitle">
        <div class="dashboard-table-header document-table-header">
            <div class="d-flex align-items-center flex-wrap gap-2">
                <h2 class="section-card-title mb-0" id="catalogSectionTitle">Semua Dokumen Terdaftar</h2>
                <?php if (($activeFilters['q'] ?? '') !== ''): ?>
                    <a href="<?= e($clearSearchUrl) ?>" class="doc-search-chip" title="Hapus kata kunci pencarian">
                        <span>Pencarian: &ldquo;<?= e($activeFilters['q']) ?>&rdquo;</span>
                        <i class="fa-solid fa-xmark" aria-hidden="true"></i>
                    </a>
                <?php endif; ?>
            </div>
            <span class="template-count-pill font-mono">
                <?= count($templatesList) ?> dari <?= $totalCatalogCount ?> template
            </span>
        </div>

        <!-- Bar Filter Status, Kategori, Rentang Tanggal, & Reset (Figma 34:2433) -->
        <form method="get" action="/ajukan" class="document-filter-bar template-filter-bar" aria-label="Filter katalog template dokumen">
            <?php if (($activeFilters['q'] ?? '') !== ''): ?>
                <input type="hidden" name="q" value="<?= e($activeFilters['q']) ?>">
            <?php endif; ?>

            <div class="doc-filter-group">
                <label for="templateFilterStatus" class="doc-filter-label">STATUS</label>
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

            <div class="doc-filter-group">
                <label for="templateFilterDateFrom" class="doc-filter-label">Dari Tanggal</label>
                <input
                    type="date"
                    name="date_from"
                    id="templateFilterDateFrom"
                    class="doc-filter-date"
                    value="<?= e($activeFilters['date_from'] ?? '') ?>"
                    onchange="this.form.submit()"
                >
            </div>

            <div class="doc-filter-group">
                <label for="templateFilterDateTo" class="doc-filter-label">Sampai Tanggal</label>
                <input
                    type="date"
                    name="date_to"
                    id="templateFilterDateTo"
                    class="doc-filter-date"
                    value="<?= e($activeFilters['date_to'] ?? '') ?>"
                    onchange="this.form.submit()"
                >
            </div>

            <div class="doc-filter-actions">
                <a href="/ajukan" class="btn-doc-filter-reset">Reset</a>
            </div>
        </form>

        <div class="template-catalog-divider" aria-hidden="true"></div>

        <!-- Grid 3 Kolom Kartu Template Surat (Figma 34:2488) -->
        <?php if (empty($templatesList)): ?>
            <div class="template-empty-wrap">
                <?php partial('empty-state', [
                    'title'      => 'Belum Ada File',
                    'subtitle'   => $hasActiveFilters ? 'Tidak ada template dokumen yang sesuai dengan filter saat ini.' : 'Belum ada template surat resmi yang tersedia.',
                    'resetUrl'   => $hasActiveFilters ? '/ajukan' : '',
                    'resetLabel' => 'Reset Filter',
                ]); ?>
            </div>
        <?php else: ?>
            <div class="template-cards-grid">
                <?php foreach ($templatesList as $index => $item):
                    $itemStatus = $item['status'] ?? ($item['badge'] ?? 'Aktif');
                    $isNewlyUpdated = strcasecmp($itemStatus, 'Baru Diperbarui') === 0;
                    $itemSlug = $item['slug'] ?? strtolower(trim((string) preg_replace('/[^a-zA-Z0-9]+/', '-', (string) $item['title']), '-'));
                    $downloadHref = '/ajukan/unduh?template=' . rawurlencode($itemSlug);
                ?>
                    <article class="template-card">
                        <div class="template-card-top">
                            <!-- Bagian Atas: Ikon Dokumen & Badge Kategori/Status -->
                            <div class="d-flex justify-content-between align-items-center mb-3 gap-2">
                                <div class="template-icon-box" aria-hidden="true">
                                    <img
                                        src="/assets/images/icon_template_doc.svg"
                                        alt=""
                                        width="18.973"
                                        height="23.7162"
                                        class="template-doc-svg"
                                    >
                                </div>
                                <div class="d-flex align-items-center flex-wrap justify-content-end gap-2">
                                    <span class="template-tag-category"><?= e($item['category']) ?></span>
                                    <span class="template-tag-new <?= $isNewlyUpdated ? 'is-updated' : '' ?>">
                                        <?= e($itemStatus) ?>
                                    </span>
                                </div>
                            </div>

                            <!-- Judul & Deskripsi -->
                            <h3 class="template-card-title"><?= e($item['title']) ?></h3>
                            <p class="template-card-desc"><?= e($item['description']) ?></p>

                            <!-- Alur Pengesahan -->
                            <div class="template-flow-block">
                                <div class="template-flow-eyebrow">ALUR PENGESAHAN</div>
                                <div class="d-flex align-items-center flex-wrap gap-2">
                                    <?php foreach ($item['flow'] ?? [] as $fIdx => $step): ?>
                                        <?php if ($fIdx > 0): ?>
                                            <img
                                                src="/assets/images/icon_flow_arrow.svg"
                                                alt="dilanjutkan ke"
                                                width="10.6667"
                                                height="10.6667"
                                                class="template-flow-arrow"
                                            >
                                        <?php endif; ?>
                                        <span class="template-stage-pill"><?= e($step) ?></span>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        </div>

                        <!-- Bagian Bawah: Meta Pemeriksa, Versi & Tombol Unduh / Lihat Detail -->
                        <div class="template-card-bottom">
                            <div class="template-meta-divider" aria-hidden="true"></div>
                            <div class="template-meta-list">
                                <div class="template-meta-item">
                                    <img
                                        src="/assets/images/icon_template_reviewer.svg"
                                        alt=""
                                        width="11.3838"
                                        height="11.3838"
                                        class="template-meta-svg"
                                        aria-hidden="true"
                                    >
                                    <span>Diperiksa: <?= e($item['reviewer']) ?></span>
                                </div>
                                <div class="template-meta-item">
                                    <img
                                        src="/assets/images/icon_template_clock.svg"
                                        alt=""
                                        width="11.3838"
                                        height="11.3838"
                                        class="template-meta-svg"
                                        aria-hidden="true"
                                    >
                                    <span><?= e($item['version']) ?></span>
                                </div>
                            </div>

                            <div class="template-card-actions">
                                <a
                                    href="<?= e($downloadHref) ?>"
                                    class="template-btn-download"
                                    title="Unduh template <?= e($item['title']) ?> dalam format PDF"
                                >
                                    <img
                                        src="/assets/images/icon_template_download.svg"
                                        alt=""
                                        width="15.1784"
                                        height="15.1784"
                                        class="template-btn-icon"
                                        aria-hidden="true"
                                    >
                                    <span>Unduh</span>
                                </a>
                                <button
                                    type="button"
                                    class="template-btn-detail btn-trigger-detail"
                                    data-index="<?= (int) $index ?>"
                                    title="Lihat detail dan pratinjau dokumen <?= e($item['title']) ?>"
                                >
                                    <span>Lihat Detail</span>
                                    <img
                                        src="/assets/images/icon_arrow_right_primary.svg"
                                        alt=""
                                        width="11.3838"
                                        height="11.3838"
                                        class="template-detail-arrow"
                                        aria-hidden="true"
                                    >
                                </button>
                            </div>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>
</div>

<!-- Modal Pratinjau Dokumen Pengajuan (Figma 34:2378) -->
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
                <!-- Lembar Surat A4 Resmi PNJ -->
                <div class="document-sheet-a4">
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
                                <div class="doc-preview-signer-nip font-mono">NIP. <?= e($signerInfo['nip']) ?></div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>

            <!-- Footer Modal & Tombol Langsung Ajukan Dokumen (Figma 34:2396) -->
            <div class="modal-footer template-preview-modal-footer">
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

<script>
document.addEventListener('DOMContentLoaded', () => {
    const templatesData = <?= json_encode($templatesList, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
    const modalElement = document.getElementById('templatePreviewModal');
    const previewModal = (modalElement && typeof bootstrap !== 'undefined')
        ? new bootstrap.Modal(modalElement)
        : null;

    const docNumberText = document.getElementById('docNumberText');
    const docTitleHeading = document.getElementById('docTitleHeading');
    const docSubjectText = document.getElementById('docSubjectText');
    const docBodyParagraph = document.getElementById('docBodyParagraph');
    const docSignersRow = document.getElementById('docSignersRow');
    const formTemplateSlug = document.getElementById('formTemplateSlug');
    const formTemplateTitle = document.getElementById('formTemplateTitle');
    const instantSubmitForm = document.getElementById('instantSubmitForm');
    const btnSubmitInstant = document.getElementById('btnSubmitInstant');

    function createSignerColumn(signer) {
        const col = document.createElement('div');
        col.className = 'doc-preview-signer-col';

        const stageEl = document.createElement('div');
        stageEl.className = 'doc-preview-signer-stage';
        stageEl.textContent = signer.stage || 'Penandatangan';

        const stampEl = document.createElement('div');
        stampEl.className = 'doc-preview-signer-stamp';
        const stampText = document.createElement('span');
        stampText.className = 'font-mono';
        const stampIcon = document.createElement('i');
        stampIcon.className = 'fa-solid fa-stamp me-1';
        stampIcon.setAttribute('aria-hidden', 'true');
        stampText.appendChild(stampIcon);
        stampText.appendChild(document.createTextNode('Tanda Tangan Digital'));
        stampEl.appendChild(stampText);

        const nameEl = document.createElement('div');
        nameEl.className = 'doc-preview-signer-name border-top pt-1';
        nameEl.textContent = signer.name || '-';

        const nipEl = document.createElement('div');
        nipEl.className = 'doc-preview-signer-nip font-mono';
        nipEl.textContent = `NIP. ${signer.nip || '-'}`;

        col.appendChild(stageEl);
        col.appendChild(stampEl);
        col.appendChild(nameEl);
        col.appendChild(nipEl);
        return col;
    }

    function populatePreview(template) {
        if (!template) {
            return;
        }

        if (docNumberText) {
            docNumberText.textContent = template.letter_number || '0842/PL3.18/TIK/AK/2026';
        }
        if (docTitleHeading) {
            docTitleHeading.textContent = template.title || '';
        }
        if (docSubjectText) {
            docSubjectText.textContent = template.title || '';
        }
        if (formTemplateSlug) {
            formTemplateSlug.value = template.slug || '';
        }
        if (formTemplateTitle) {
            formTemplateTitle.value = template.title || '';
        }
        if (docBodyParagraph) {
            docBodyParagraph.textContent = template.body_paragraph ||
                `Menerangkan dengan sebenarnya pengajuan dokumen ${template.title || ''} mahasiswa bersangkutan telah memenuhi standar persyaratan akademik Jurusan TIK Politeknik Negeri Jakarta.`;
        }

        if (docSignersRow) {
            docSignersRow.replaceChildren();
            const signersList = Array.isArray(template.signers_detail) && template.signers_detail.length > 0
                ? template.signers_detail
                : [
                    { stage: 'Koordinator Prodi', name: 'Budi Santoso, S.T., M.Kom.', nip: '198309142008121003' },
                    { stage: 'Pengesahan Kajur', name: 'Dr. Eng. Rusmadi, S.T., M.T.', nip: '197511082001121001' }
                ];
            signersList.forEach((signer) => {
                docSignersRow.appendChild(createSignerColumn(signer));
            });
        }
    }

    document.querySelectorAll('.btn-trigger-detail').forEach((btn) => {
        btn.addEventListener('click', () => {
            const index = Number(btn.dataset.index);
            const template = templatesData[index];
            populatePreview(template);
            if (previewModal) {
                previewModal.show();
            }
        });
    });

    if (instantSubmitForm && btnSubmitInstant) {
        instantSubmitForm.addEventListener('submit', () => {
            const submitText = btnSubmitInstant.querySelector('.btn-submit-text');
            const submitSpinner = btnSubmitInstant.querySelector('.btn-submit-spinner');
            const submitIcon = btnSubmitInstant.querySelector('.btn-submit-icon');
            if (submitText) {
                submitText.textContent = 'Mengajukan...';
            }
            if (submitSpinner) {
                submitSpinner.classList.remove('d-none');
            }
            if (submitIcon) {
                submitIcon.classList.add('d-none');
            }
            btnSubmitInstant.disabled = true;
        });
    }

    window.addEventListener('pageshow', () => {
        if (btnSubmitInstant) {
            const submitText = btnSubmitInstant.querySelector('.btn-submit-text');
            const submitSpinner = btnSubmitInstant.querySelector('.btn-submit-spinner');
            const submitIcon = btnSubmitInstant.querySelector('.btn-submit-icon');
            if (submitText) {
                submitText.textContent = 'Langsung Ajukan Dokumen';
            }
            if (submitSpinner) {
                submitSpinner.classList.add('d-none');
            }
            if (submitIcon) {
                submitIcon.classList.remove('d-none');
            }
            btnSubmitInstant.disabled = false;
        }
    });
});
</script>
