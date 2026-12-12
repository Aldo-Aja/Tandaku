<?php
// Halaman Catatan Revisi Mahasiswa
$extraStyles = $extraStyles ?? ['/assets/css/mahasiswa-submission-revision.css'];
$extraScripts = $extraScripts ?? ['/assets/js/mahasiswa-submission-revision.js'];

$revisionsList = isset($revisions) && is_array($revisions) ? array_values($revisions) : [];
$tabCounts = isset($counts) && is_array($counts) ? $counts : [
    'all'          => count($revisionsList),
    'perlu_revisi' => count(array_filter($revisionsList, static fn(array $r): bool => ($r['status'] ?? '') === 'perlu_revisi')),
    'selesai'      => count(array_filter($revisionsList, static fn(array $r): bool => ($r['status'] ?? '') === 'selesai')),
];
$currentFilter = isset($activeFilter) && is_string($activeFilter) && in_array($activeFilter, ['all', 'perlu_revisi', 'selesai'], true)
    ? $activeFilter
    : 'all';
$hasVisibleInTab = false;
foreach ($revisionsList as $revCheck) {
    if ($currentFilter === 'all' || ($revCheck['status'] ?? '') === $currentFilter) {
        $hasVisibleInTab = true;
        break;
    }
}
$initialIndex = isset($selectedIndex) ? max(0, min(max(0, count($revisionsList) - 1), (int) $selectedIndex)) : 0;
$activeRev = $revisionsList[$initialIndex] ?? null;
$isSelesai = ($activeRev['status'] ?? '') === 'selesai';

$uploadLimitBytes = isset($maxUploadBytes) && (int) $maxUploadBytes > 0 ? (int) $maxUploadBytes : (2 * 1024 * 1024);
$uploadLimitLabel = isset($maxUploadLabel) && is_string($maxUploadLabel) && $maxUploadLabel !== '' ? $maxUploadLabel : '2 MB';
$activeSearch = isset($searchQuery) && is_string($searchQuery) ? trim($searchQuery) : '';
$isFiltered = !empty($hasFilters) || $activeSearch !== '' || $currentFilter !== 'all';
$initialNoteValue = (string) ($activeRev['student_note'] ?? '');
?>
<div class="revision-page">
    <!-- Header Halaman -->
    <div class="page-header-strip revision-header-strip page-header-with-search mb-4">
        <div>
            <span class="page-eyebrow revision-eyebrow">TINJAUAN CATATAN PERBAIKAN DAN PENGAJUAN ULANG DOKUMEN</span>
            <h1 class="page-title revision-main-title mb-1">Catatan Revisi</h1>
            <p class="page-subtitle mb-0"><?= e($userName ?? 'Pengguna') ?> | Jurusan Teknik Informatika &amp; Komputer PNJ</p>
        </div>
        <?php partial('header-search', ['searchAction' => $searchAction ?? '/revisi']); ?>
    </div>

    <!-- Bar Filter Tab (Semua, Perlu revisi, Selesai) -->
    <div class="revision-tabs-toolbar mb-4">
        <div class="revision-filter-tabs" role="tablist" aria-label="Filter status catatan revisi">
            <button
                type="button"
                role="tab"
                id="tabFilterAll"
                aria-selected="<?= $currentFilter === 'all' ? 'true' : 'false' ?>"
                class="revision-filter-tab filter-tab-btn <?= $currentFilter === 'all' ? 'active-tab' : '' ?>"
                data-filter="all"
            >
                Semua (<?= (int) ($tabCounts['all'] ?? 0) ?>)
            </button>
            <button
                type="button"
                role="tab"
                id="tabFilterPerluRevisi"
                aria-selected="<?= $currentFilter === 'perlu_revisi' ? 'true' : 'false' ?>"
                class="revision-filter-tab filter-tab-btn <?= $currentFilter === 'perlu_revisi' ? 'active-tab' : '' ?>"
                data-filter="perlu_revisi"
            >
                Perlu Revisi (<?= (int) ($tabCounts['perlu_revisi'] ?? 0) ?>)
            </button>
            <button
                type="button"
                role="tab"
                id="tabFilterSelesai"
                aria-selected="<?= $currentFilter === 'selesai' ? 'true' : 'false' ?>"
                class="revision-filter-tab filter-tab-btn <?= $currentFilter === 'selesai' ? 'active-tab' : '' ?>"
                data-filter="selesai"
            >
                Selesai (<?= (int) ($tabCounts['selesai'] ?? 0) ?>)
            </button>
        </div>

        <?php if ($activeSearch !== ''):
            $clearSearchUrl = $currentFilter !== 'all'
                ? ('/revisi?status=' . rawurlencode($currentFilter))
                : '/revisi';
        ?>
            <a href="<?= e($clearSearchUrl) ?>" class="doc-search-chip" title="Hapus kata kunci pencarian">
                <span>Pencarian: &ldquo;<?= e($activeSearch) ?>&rdquo;</span>
                <i class="fa-solid fa-xmark" aria-hidden="true"></i>
            </a>
        <?php endif; ?>
    </div>

    <?php if (empty($revisionsList)): ?>
        <div class="dashboard-table-card revision-empty-card">
            <div class="template-empty-wrap">
                <?php
                $emptySubtitle = $isFiltered
                    ? 'Tidak ada catatan revisi yang sesuai dengan kata kunci pencarian atau filter saat ini.'
                    : 'Belum ada catatan revisi dari peninjau untuk dokumen pengajuan Anda.';
                partial('empty-state', [
                    'title'      => 'Belum Ada Berkas',
                    'subtitle'   => $emptySubtitle,
                    'resetUrl'   => $isFiltered ? '/revisi' : '',
                    'resetLabel' => 'Atur Ulang Filter',
                ]);
                ?>
            </div>
        </div>
    <?php else: ?>
        <div class="revision-master-detail-grid revision-split-container">
            <!-- Kolom Kiri: Daftar Kartu Revisi -->
            <div class="revision-master-col">
                <div class="revision-list-group" id="revisionCardsContainer">
                    <?php foreach ($revisionsList as $idx => $rev):
                        $isActive = ($hasVisibleInTab && $idx === $initialIndex);
                        $isRevisi = (($rev['status'] ?? '') === 'perlu_revisi');
                        $isHiddenByTab = ($currentFilter !== 'all' && ($rev['status'] ?? '') !== $currentFilter);
                    ?>
                        <div
                            class="revision-list-item-card <?= $isActive ? 'active-card' : '' ?> <?= $isHiddenByTab ? 'd-none' : '' ?>"
                            data-index="<?= (int) $idx ?>"
                            data-status="<?= e($rev['status']) ?>"
                            data-rev-id="<?= e($rev['id']) ?>"
                            role="button"
                            tabindex="0"
                            aria-pressed="<?= $isActive ? 'true' : 'false' ?>"
                            aria-label="Pilih catatan revisi <?= e($rev['id']) ?> - <?= e($rev['title']) ?>"
                        >
                            <div class="revision-card-top">
                                <span class="revision-card-id font-mono">
                                    <?= e($rev['id']) ?>
                                </span>
                                <?php partial('status-badge', ['status' => $isRevisi ? 'REVISI' : 'SUDAH REVISI']); ?>
                            </div>

                            <div class="revision-card-body">
                                <h2 class="revision-card-title">
                                    <?= e($rev['title']) ?>
                                </h2>
                                <p class="revision-card-summary">
                                    <?= e($rev['summary']) ?>
                                </p>
                            </div>

                            <div class="revision-card-reviewer">
                                <?= e($rev['reviewer_text']) ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>

                <div class="revision-tab-empty-box <?= $hasVisibleInTab ? 'd-none' : '' ?>" id="revisionTabEmptyState">
                    <i class="fa-regular fa-folder-open mb-2" aria-hidden="true"></i>
                    <p class="mb-0">Tidak ada catatan revisi pada kategori tab ini.</p>
                </div>
            </div>

            <!-- Backdrop & Kolom Kanan: Panel Detail Revisi & Unggah Ulang (Modal di Mobile) -->
            <div class="revision-mobile-backdrop d-md-none" id="revisionMobileBackdrop" aria-hidden="true"></div>
            <div class="revision-detail-col" id="revisionDetailCol">
                <section class="revision-detail-panel <?= $isSelesai ? 'is-completed-panel' : '' ?> <?= !$hasVisibleInTab ? 'd-none' : '' ?>" id="revisionDetailPanel" aria-labelledby="detailPanelTitle">
                    <button type="button" class="revision-mobile-close-btn d-md-none" id="revisionMobileCloseBtn" aria-label="Tutup detail revisi">
                        <i class="fa-solid fa-xmark" aria-hidden="true"></i>
                    </button>
                    <form action="/revisi" method="POST" enctype="multipart/form-data" id="revisionForm" novalidate>
                        <?= \App\Helpers\Csrf::field() ?>
                        <input type="hidden" name="rev_id" id="revisionIdInput" value="<?= e($activeRev['id']) ?>">
                        <input type="hidden" name="doc_id" id="revisionDocIdInput" value="<?= e($activeRev['doc_id']) ?>">

                        <!-- Header Detail Revisi -->
                        <div class="revision-detail-header">
                            <div class="revision-detail-header-text">
                                <h2 class="revision-detail-heading" id="detailPanelTitle">
                                    Detail revisi: <?= e($activeRev['title']) ?>
                                </h2>
                                <p class="revision-detail-reviewer mb-0" id="detailPanelSubtitle">
                                    Peninjau: <?= e($activeRev['reviewer_text']) ?>
                                </p>
                            </div>
                            <a
                                href="/pelacakan/detail?id=<?= e(rawurlencode($activeRev['doc_id'])) ?>"
                                class="revision-track-link"
                                id="detailTrackLink"
                                title="Lihat detail pelacakan berkas"
                            >
                                <span>Lihat Pelacakan</span>
                                <i class="fa-solid fa-arrow-up-right-from-square" aria-hidden="true"></i>
                            </a>
                        </div>

                        <!-- Pemisah Panel -->
                        <div class="revision-detail-divider" aria-hidden="true"></div>

                        <!-- Dua Kotak Perbandingan Versi -->
                        <div class="revision-version-grid">
                            <div class="revision-box-prev">
                                <span class="revision-version-eyebrow prev-eyebrow" id="prevBoxLabel">
                                    <?= e($activeRev['prev_version']['label']) ?>
                                </span>
                                <div
                                    class="revision-version-filename text-truncate"
                                    id="prevBoxTitle"
                                    title="<?= e($activeRev['prev_version']['title']) ?>"
                                >
                                    <?= e($activeRev['prev_version']['title']) ?>
                                </div>
                                <p class="revision-version-desc mb-0" id="prevBoxDesc">
                                    <?= e($activeRev['prev_version']['desc']) ?>
                                </p>
                            </div>

                            <div class="revision-box-next">
                                <span class="revision-version-eyebrow next-eyebrow" id="nextBoxLabel">
                                    <?= e($activeRev['next_version']['label']) ?>
                                </span>
                                <div
                                    class="revision-version-filename text-truncate"
                                    id="nextBoxTitle"
                                    title="<?= e($activeRev['next_version']['title']) ?>"
                                >
                                    <?= e($activeRev['next_version']['title']) ?>
                                </div>
                                <p class="revision-version-desc mb-0" id="nextBoxDesc">
                                    <?= e($activeRev['next_version']['desc']) ?>
                                </p>
                            </div>
                        </div>

                        <!-- Area Dropzone Berkas Perbaikan PDF -->
                        <div class="revision-upload-group">
                            <label for="revisionPdfInput" class="visually-hidden">
                                Unggah berkas PDF perbaikan untuk <?= e($activeRev['title']) ?>
                            </label>
                            <input
                                type="file"
                                name="revision_file"
                                id="revisionPdfInput"
                                accept=".pdf,application/pdf"
                                class="visually-hidden"
                                tabindex="-1"
                                aria-describedby="revisionFileError"
                                <?= $isSelesai ? 'disabled' : '' ?>
                            >

                            <div
                                class="revision-dropzone-figma <?= $isSelesai ? 'is-readonly-dropzone' : '' ?>"
                                id="dropzoneContainer"
                                role="button"
                                tabindex="<?= $isSelesai ? '-1' : '0' ?>"
                                aria-disabled="<?= $isSelesai ? 'true' : 'false' ?>"
                                aria-label="<?= $isSelesai
                                    ? 'Dokumen ini sudah selesai direvisi'
                                    : ('Unggah dokumen PDF perbaikan maksimal ' . e($uploadLimitLabel)) ?>"
                            >
                                <!-- State 1: Kosong / Sudah Direvisi -->
                                <div class="revision-dropzone-state" id="dropzoneEmptyState">
                                    <img
                                        src="/assets/images/icon_revisi_upload.svg"
                                        alt=""
                                        width="58.5085"
                                        height="65.197"
                                        class="revision-upload-svg"
                                        aria-hidden="true"
                                    >
                                    <span class="revision-upload-title" id="dropzoneEmptyTitle">Unggah Dokumen</span>
                                    <span class="revision-upload-hint <?= $isSelesai ? 'd-none' : '' ?>" id="dropzoneEmptyHint">
                                        Klik atau seret berkas PDF perbaikan ke sini | Maksimal <?= e($uploadLimitLabel) ?>
                                    </span>
                                </div>

                                <!-- State 2: Berkas PDF Terpilih -->
                                <div class="revision-dropzone-state d-none" id="dropzoneSelectedState">
                                    <img
                                        src="/assets/images/icon_revisi_selected_doc.svg"
                                        alt=""
                                        width="60.5085"
                                        height="75.6356"
                                        class="revision-selected-doc-svg"
                                        aria-hidden="true"
                                    >
                                    <span class="revision-selected-filename" id="selectedFileName">
                                        <?= e(!empty($activeRev['uploaded_file']) ? $activeRev['uploaded_file'] : ($activeRev['id'] . '_Perbaikan.pdf')) ?>
                                    </span>
                                    <span class="revision-selected-meta" id="selectedFileMeta">
                                        Klik atau seret berkas baru untuk mengganti PDF
                                    </span>
                                </div>
                            </div>

                            <div id="revisionFileError" class="submission-field-error d-none" role="alert"></div>
                        </div>

                        <!-- Input Detail Revisi / Catatan Mahasiswa -->
                        <div class="revision-note-group">
                            <div class="revision-note-meta">
                                <label for="studentNotesInput" class="revision-note-label" id="revisionNoteLabel">
                                    Detail revisi: <?= e($activeRev['title']) ?>
                                </label>
                                <span class="revision-note-counter" id="revisionNoteCounter">
                                    <?= mb_strlen($initialNoteValue, 'UTF-8') ?>/500
                                </span>
                            </div>
                            <textarea
                                name="student_note"
                                id="studentNotesInput"
                                rows="2"
                                class="form-control revision-note-input revision-note-textarea <?= $isSelesai ? 'is-readonly' : '' ?>"
                                maxlength="500"
                                placeholder="Tuliskan keterangan perbaikan dokumen yang telah Anda lakukan..."
                                aria-describedby="revisionNoteError"
                                <?= $isSelesai ? 'readonly' : '' ?>
                            ><?= e($initialNoteValue) ?></textarea>
                            <div id="revisionNoteError" class="submission-field-error d-none" role="alert"></div>
                        </div>

                        <!-- Tombol Kirim Revisi (Tampil Hanya Saat Status Perlu Revisi) -->
                        <div class="revision-submit-row <?= $isSelesai ? 'd-none' : '' ?>" id="revisionSubmitRow">
                            <button type="submit" class="btn-revision-kirim btn-ajukan-ulang" id="btnSubmitRevision">
                                <span class="btn-revision-kirim-text">Kirim</span>
                                <span class="spinner-border spinner-border-sm btn-revision-spinner d-none" role="status" aria-hidden="true"></span>
                                <img
                                    src="/assets/images/icon_revisi_kirim.svg"
                                    alt=""
                                    width="24"
                                    height="21"
                                    class="revision-kirim-svg"
                                    aria-hidden="true"
                                >
                            </button>
                        </div>
                    </form>
                </section>
            </div>
        </div>

        <script type="application/json" id="revisionPageConfigJson"><?= json_encode([
            'revisions'      => $revisionsList,
            'maxUploadBytes' => (int) $uploadLimitBytes,
            'maxUploadLabel' => $uploadLimitLabel,
            'initialIndex'   => (int) $initialIndex,
        ], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?></script>
    <?php endif; ?>
</div>
