<?php
// Halaman Catatan Revisi Mahasiswa (Figma Section 34:1340 — Frames 34:1434 & 34:1341)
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

$uploadLimitBytes = isset($maxUploadBytes) && (int) $maxUploadBytes > 0 ? (int) $maxUploadBytes : (10 * 1024 * 1024);
$uploadLimitLabel = isset($maxUploadLabel) && is_string($maxUploadLabel) && $maxUploadLabel !== '' ? $maxUploadLabel : '10 MB';
$activeSearch = isset($searchQuery) && is_string($searchQuery) ? trim($searchQuery) : '';
$isFiltered = !empty($hasFilters) || $activeSearch !== '' || $currentFilter !== 'all';
?>
<div class="revision-page">
    <!-- Header Halaman (Figma 34:1348 / 34:1441 + Pemisah 34:1352 / 34:1445) -->
    <div class="page-header-strip revision-header-strip mb-4">
        <span class="page-eyebrow revision-eyebrow">TINJAUAN CATATAN PERBAIKAN DAN PENGAJUAN ULANG DOKUMEN</span>
        <h1 class="page-title revision-main-title mb-1">Catatan Revisi</h1>
        <p class="page-subtitle mb-0"><?= e($userName ?? 'Pengguna') ?> | Jurusan Teknik Informatika &amp; Komputer PNJ</p>
    </div>

    <!-- Bar Filter Tab (Figma 34:1344 / 34:1437: Semua, Perlu revisi, Selesai) -->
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
                Semua(<?= (int) ($tabCounts['all'] ?? 0) ?>)
            </button>
            <button
                type="button"
                role="tab"
                id="tabFilterPerluRevisi"
                aria-selected="<?= $currentFilter === 'perlu_revisi' ? 'true' : 'false' ?>"
                class="revision-filter-tab filter-tab-btn <?= $currentFilter === 'perlu_revisi' ? 'active-tab' : '' ?>"
                data-filter="perlu_revisi"
            >
                Perlu revisi(<?= (int) ($tabCounts['perlu_revisi'] ?? 0) ?>)
            </button>
            <button
                type="button"
                role="tab"
                id="tabFilterSelesai"
                aria-selected="<?= $currentFilter === 'selesai' ? 'true' : 'false' ?>"
                class="revision-filter-tab filter-tab-btn <?= $currentFilter === 'selesai' ? 'active-tab' : '' ?>"
                data-filter="selesai"
            >
                Selesai(<?= (int) ($tabCounts['selesai'] ?? 0) ?>)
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
                    'title'      => 'Belum Ada File',
                    'subtitle'   => $emptySubtitle,
                    'resetUrl'   => $isFiltered ? '/revisi' : '',
                    'resetLabel' => 'Reset Filter',
                ]);
                ?>
            </div>
        </div>
    <?php else: ?>
        <div class="revision-master-detail-grid revision-split-container">
            <!-- Kolom Kiri: Daftar Kartu Revisi (Figma 34:1353 / 34:1446) -->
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

            <!-- Kolom Kanan: Panel Detail Revisi & Unggah Ulang (Figma 34:1402 / 34:1495) -->
            <div class="revision-detail-col">
                <section class="revision-detail-panel <?= $isSelesai ? 'is-completed-panel' : '' ?> <?= !$hasVisibleInTab ? 'd-none' : '' ?>" id="revisionDetailPanel" aria-labelledby="detailPanelTitle">
                    <form action="/revisi" method="POST" enctype="multipart/form-data" id="revisionForm" novalidate>
                        <?= \App\Helpers\Csrf::field() ?>
                        <input type="hidden" name="rev_id" id="revisionIdInput" value="<?= e($activeRev['id']) ?>">
                        <input type="hidden" name="doc_id" id="revisionDocIdInput" value="<?= e($activeRev['doc_id']) ?>">

                        <!-- Header Detail Revisi (Figma 34:1404 / 34:1497) -->
                        <div class="revision-detail-header">
                            <div class="revision-detail-header-text">
                                <h2 class="revision-detail-heading" id="detailPanelTitle">
                                    Detail revisi: <?= e($activeRev['title']) ?>
                                </h2>
                                <p class="revision-detail-reviewer mb-0" id="detailPanelSubtitle">
                                    Reviewer: <?= e($activeRev['reviewer_text']) ?>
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

                        <!-- Pemisah Panel (Figma 34:1407 / 34:1500) -->
                        <div class="revision-detail-divider" aria-hidden="true"></div>

                        <!-- Dua Kotak Perbandingan Versi (Figma 34:1408 / 34:1501) -->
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

                        <!-- Area Dropzone Berkas Perbaikan PDF (Figma 34:1421 & 34:1514) -->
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
                                <!-- State 1: Kosong / Sudah Direvisi (Figma 34:1514 - 34:1517) -->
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
                                        Klik atau seret berkas PDF perbaikan ke sini · Maksimal <?= e($uploadLimitLabel) ?> (Kebijakan maks. 10 MB)
                                    </span>
                                </div>

                                <!-- State 2: Berkas PDF Terpilih (Figma 34:1421 - 34:1423) -->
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

                        <!-- Input Detail Revisi / Catatan Mahasiswa (Figma 34:1425 / 34:1519) -->
                        <div class="revision-note-group">
                            <label for="studentNotesInput" class="revision-note-label" id="revisionNoteLabel">
                                Detail revisi: <?= e($activeRev['title']) ?>
                            </label>
                            <input
                                type="text"
                                name="student_note"
                                id="studentNotesInput"
                                class="form-control revision-note-input <?= $isSelesai ? 'is-readonly' : '' ?>"
                                maxlength="500"
                                value="<?= e($activeRev['student_note'] ?? '') ?>"
                                placeholder="Tuliskan keterangan perbaikan dokumen yang telah Anda lakukan..."
                                aria-describedby="revisionNoteError"
                                <?= $isSelesai ? 'readonly' : '' ?>
                            >
                            <div id="revisionNoteError" class="submission-field-error d-none" role="alert"></div>
                        </div>

                        <!-- Tombol Kirim Revisi (Figma 34:1428 — Tampil Hanya Saat Status Perlu Revisi) -->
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

        <script>
        document.addEventListener('DOMContentLoaded', () => {
            const revisionsData = <?= json_encode($revisionsList, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;
            const MAX_FILE_BYTES = <?= (int) $uploadLimitBytes ?>;
            const MAX_FILE_LABEL = <?= json_encode($uploadLimitLabel, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
            let currentSelectedIndex = <?= (int) $initialIndex ?>;
            let fileReadToken = 0;

            const cards = Array.from(document.querySelectorAll('.revision-list-item-card'));
            const filterTabs = Array.from(document.querySelectorAll('.filter-tab-btn'));
            const tabEmptyState = document.getElementById('revisionTabEmptyState');
            const detailPanel = document.getElementById('revisionDetailPanel');

            const form = document.getElementById('revisionForm');
            const revIdInput = document.getElementById('revisionIdInput');
            const docIdInput = document.getElementById('revisionDocIdInput');
            const detailTitle = document.getElementById('detailPanelTitle');
            const detailSubtitle = document.getElementById('detailPanelSubtitle');
            const detailTrackLink = document.getElementById('detailTrackLink');

            const prevLabel = document.getElementById('prevBoxLabel');
            const prevTitle = document.getElementById('prevBoxTitle');
            const prevDesc = document.getElementById('prevBoxDesc');
            const nextLabel = document.getElementById('nextBoxLabel');
            const nextTitle = document.getElementById('nextBoxTitle');
            const nextDesc = document.getElementById('nextBoxDesc');

            const fileInput = document.getElementById('revisionPdfInput');
            const dropzone = document.getElementById('dropzoneContainer');
            const emptyState = document.getElementById('dropzoneEmptyState');
            const emptyHint = document.getElementById('dropzoneEmptyHint');
            const selectedState = document.getElementById('dropzoneSelectedState');
            const selectedFileName = document.getElementById('selectedFileName');
            const selectedFileMeta = document.getElementById('selectedFileMeta');
            const fileError = document.getElementById('revisionFileError');

            const noteLabel = document.getElementById('revisionNoteLabel');
            const notesInput = document.getElementById('studentNotesInput');
            const noteError = document.getElementById('revisionNoteError');
            const submitRow = document.getElementById('revisionSubmitRow');
            const btnSubmit = document.getElementById('btnSubmitRevision');

            function showError(errorEl, targetEl, message) {
                if (errorEl) {
                    errorEl.textContent = message;
                    errorEl.classList.remove('d-none');
                }
                if (targetEl) {
                    targetEl.setAttribute('aria-invalid', 'true');
                    targetEl.classList.add('is-invalid-field');
                }
            }

            function clearError(errorEl, targetEl) {
                if (errorEl) {
                    errorEl.textContent = '';
                    errorEl.classList.add('d-none');
                }
                if (targetEl) {
                    targetEl.removeAttribute('aria-invalid');
                    targetEl.classList.remove('is-invalid-field');
                }
            }

            function formatSizeLabel(bytes) {
                if (bytes >= 1048576) {
                    return `${(bytes / 1048576).toFixed(2)} MB`;
                }
                return `${Math.max(1, Math.round(bytes / 1024))} KB`;
            }

            function resetFileSelection() {
                fileReadToken += 1;
                if (fileInput) {
                    fileInput.value = '';
                    if (typeof DataTransfer !== 'undefined') {
                        try {
                            fileInput.files = new DataTransfer().files;
                        } catch (_err) {
                            // Ignore if files property is read-only
                        }
                    }
                }
                if (emptyState) {
                    emptyState.classList.remove('d-none');
                }
                if (selectedState) {
                    selectedState.classList.add('d-none');
                }
                clearError(fileError, dropzone);
            }

            function syncInputFiles(file) {
                if (!fileInput || typeof DataTransfer === 'undefined') {
                    return;
                }
                const dt = new DataTransfer();
                dt.items.add(file);
                fileInput.files = dt.files;
            }

            async function isPdfHeaderValid(file) {
                if (!file || typeof file.slice !== 'function') {
                    return true;
                }
                try {
                    const chunk = file.slice(0, 5);
                    const buffer = await chunk.arrayBuffer();
                    const bytes = new Uint8Array(buffer);
                    return bytes.length === 5 &&
                        bytes[0] === 0x25 &&
                        bytes[1] === 0x50 &&
                        bytes[2] === 0x44 &&
                        bytes[3] === 0x46 &&
                        bytes[4] === 0x2D;
                } catch (_err) {
                    return true;
                }
            }

            async function handleSelectedFile(file, fromDrop = false) {
                const item = revisionsData[currentSelectedIndex];
                if (!file || !item || item.status === 'selesai') {
                    return;
                }
                clearError(fileError, dropzone);

                const lowerName = (file.name || '').toLowerCase();
                const isPdfType = file.type === 'application/pdf' || lowerName.endsWith('.pdf');
                if (!isPdfType) {
                    resetFileSelection();
                    showError(fileError, dropzone, 'Berkas perbaikan wajib berformat PDF yang valid.');
                    return;
                }

                if (file.size <= 0) {
                    resetFileSelection();
                    showError(fileError, dropzone, 'Berkas PDF perbaikan tidak boleh kosong.');
                    return;
                }

                if (file.size > MAX_FILE_BYTES) {
                    resetFileSelection();
                    showError(fileError, dropzone, `Ukuran berkas PDF perbaikan tidak boleh melebihi ${MAX_FILE_LABEL}.`);
                    return;
                }

                const token = ++fileReadToken;
                const validHeader = await isPdfHeaderValid(file);
                if (token !== fileReadToken) {
                    return;
                }
                if (!validHeader) {
                    resetFileSelection();
                    showError(fileError, dropzone, 'Isi berkas bukan PDF yang valid (%PDF- tidak ditemukan).');
                    return;
                }

                if (fromDrop) {
                    syncInputFiles(file);
                }

                if (selectedFileName) {
                    selectedFileName.textContent = file.name;
                    selectedFileName.title = file.name;
                }
                if (selectedFileMeta) {
                    selectedFileMeta.textContent = `${formatSizeLabel(file.size)} · Klik atau seret berkas baru untuk mengganti PDF`;
                }
                if (emptyState) {
                    emptyState.classList.add('d-none');
                }
                if (selectedState) {
                    selectedState.classList.remove('d-none');
                }
            }

            function selectRevision(index) {
                if (!revisionsData[index]) {
                    return;
                }
                const prevItem = revisionsData[currentSelectedIndex];
                if (prevItem && prevItem.status !== 'selesai' && notesInput) {
                    prevItem.student_note = notesInput.value;
                }
                currentSelectedIndex = index;
                const item = revisionsData[index];
                const isCompleted = item.status === 'selesai';

                cards.forEach((card, idx) => {
                    const active = idx === index;
                    card.classList.toggle('active-card', active);
                    card.setAttribute('aria-pressed', active ? 'true' : 'false');
                });

                if (revIdInput) {
                    revIdInput.value = item.id;
                }
                if (docIdInput) {
                    docIdInput.value = item.doc_id;
                }
                if (detailTitle) {
                    detailTitle.textContent = `Detail revisi: ${item.title}`;
                }
                if (detailSubtitle) {
                    detailSubtitle.textContent = `Reviewer: ${item.reviewer_text}`;
                }
                if (detailTrackLink) {
                    detailTrackLink.href = `/pelacakan/detail?id=${encodeURIComponent(item.doc_id)}`;
                }

                if (prevLabel) {
                    prevLabel.textContent = item.prev_version.label;
                }
                if (prevTitle) {
                    prevTitle.textContent = item.prev_version.title;
                    prevTitle.title = item.prev_version.title;
                }
                if (prevDesc) {
                    prevDesc.textContent = item.prev_version.desc;
                }

                if (nextLabel) {
                    nextLabel.textContent = item.next_version.label;
                }
                if (nextTitle) {
                    nextTitle.textContent = item.next_version.title;
                    nextTitle.title = item.next_version.title;
                }
                if (nextDesc) {
                    nextDesc.textContent = item.next_version.desc;
                }

                if (noteLabel) {
                    noteLabel.textContent = `Detail revisi: ${item.title}`;
                }
                if (notesInput) {
                    notesInput.value = item.student_note || '';
                    notesInput.readOnly = isCompleted;
                    if (isCompleted) {
                        notesInput.setAttribute('readonly', 'readonly');
                    } else {
                        notesInput.removeAttribute('readonly');
                    }
                    notesInput.classList.toggle('is-readonly', isCompleted);
                }

                resetFileSelection();
                clearError(noteError, notesInput);

                if (fileInput) {
                    fileInput.disabled = isCompleted;
                }
                if (dropzone) {
                    dropzone.classList.toggle('is-readonly-dropzone', isCompleted);
                    dropzone.setAttribute('tabindex', isCompleted ? '-1' : '0');
                    dropzone.setAttribute('aria-disabled', isCompleted ? 'true' : 'false');
                    dropzone.setAttribute(
                        'aria-label',
                        isCompleted
                            ? 'Dokumen ini sudah selesai direvisi'
                            : `Unggah dokumen PDF perbaikan maksimal ${MAX_FILE_LABEL}`
                    );
                }
                if (emptyHint) {
                    emptyHint.classList.toggle('d-none', isCompleted);
                }
                if (detailPanel) {
                    detailPanel.classList.toggle('is-completed-panel', isCompleted);
                }
                if (submitRow) {
                    submitRow.classList.toggle('d-none', isCompleted);
                }
            }

            cards.forEach((card) => {
                card.addEventListener('click', () => {
                    selectRevision(parseInt(card.getAttribute('data-index') || '0', 10));
                });
                card.addEventListener('keydown', (e) => {
                    if (e.key === 'Enter' || e.key === ' ') {
                        e.preventDefault();
                        selectRevision(parseInt(card.getAttribute('data-index') || '0', 10));
                    }
                });
            });

            filterTabs.forEach((tab) => {
                tab.addEventListener('click', () => {
                    filterTabs.forEach((t) => {
                        t.classList.remove('active-tab');
                        t.setAttribute('aria-selected', 'false');
                    });
                    tab.classList.add('active-tab');
                    tab.setAttribute('aria-selected', 'true');

                    const filter = tab.getAttribute('data-filter') || 'all';
                    let firstVisibleIdx = -1;

                    cards.forEach((card, idx) => {
                        const status = card.getAttribute('data-status') || '';
                        const visible = filter === 'all' || status === filter;
                        card.classList.toggle('d-none', !visible);
                        if (visible && firstVisibleIdx === -1) {
                            firstVisibleIdx = idx;
                        }
                    });

                    const hasVisible = firstVisibleIdx !== -1;
                    if (tabEmptyState) {
                        tabEmptyState.classList.toggle('d-none', hasVisible);
                    }
                    if (detailPanel) {
                        detailPanel.classList.toggle('d-none', !hasVisible);
                    }
                    if (hasVisible) {
                        selectRevision(firstVisibleIdx);
                    }
                });
            });

            if (dropzone && fileInput) {
                dropzone.addEventListener('click', () => {
                    const item = revisionsData[currentSelectedIndex];
                    if (item && item.status !== 'selesai') {
                        fileInput.click();
                    }
                });

                dropzone.addEventListener('keydown', (e) => {
                    const item = revisionsData[currentSelectedIndex];
                    if (!item || item.status === 'selesai') {
                        return;
                    }
                    if (e.key === 'Enter' || e.key === ' ') {
                        e.preventDefault();
                        fileInput.click();
                    }
                });

                dropzone.addEventListener('dragover', (e) => {
                    const item = revisionsData[currentSelectedIndex];
                    if (!item || item.status === 'selesai') {
                        return;
                    }
                    e.preventDefault();
                    dropzone.classList.add('drag-active');
                });

                dropzone.addEventListener('dragleave', (e) => {
                    if (!e.relatedTarget || !dropzone.contains(e.relatedTarget)) {
                        dropzone.classList.remove('drag-active');
                    }
                });

                dropzone.addEventListener('drop', (e) => {
                    const item = revisionsData[currentSelectedIndex];
                    if (!item || item.status === 'selesai') {
                        return;
                    }
                    e.preventDefault();
                    dropzone.classList.remove('drag-active');
                    if (e.dataTransfer && e.dataTransfer.files && e.dataTransfer.files[0]) {
                        handleSelectedFile(e.dataTransfer.files[0], true);
                    }
                });
            }

            if (fileInput) {
                fileInput.addEventListener('change', () => {
                    if (fileInput.files && fileInput.files[0]) {
                        handleSelectedFile(fileInput.files[0], false);
                    }
                });
            }

            if (notesInput) {
                notesInput.addEventListener('input', () => {
                    const item = revisionsData[currentSelectedIndex];
                    if (item && item.status !== 'selesai') {
                        item.student_note = notesInput.value;
                    }
                    if (notesInput.value.length <= 500) {
                        clearError(noteError, notesInput);
                    }
                });
            }

            if (form) {
                form.addEventListener('submit', (e) => {
                    const item = revisionsData[currentSelectedIndex];
                    if (!item || item.status === 'selesai') {
                        e.preventDefault();
                        return;
                    }

                    let hasError = false;
                    let firstFocus = null;

                    const isFileAccepted = !selectedState || !selectedState.classList.contains('d-none');
                    const hasFile = Boolean(fileInput && fileInput.files && fileInput.files.length > 0 && isFileAccepted);
                    if (!hasFile) {
                        showError(fileError, dropzone, 'Berkas PDF perbaikan wajib diunggah sebelum mengirim.');
                        firstFocus = firstFocus || dropzone;
                        hasError = true;
                    } else {
                        clearError(fileError, dropzone);
                    }

                    if (notesInput && notesInput.value.trim().length > 500) {
                        showError(noteError, notesInput, 'Catatan detail revisi maksimal 500 karakter.');
                        firstFocus = firstFocus || notesInput;
                        hasError = true;
                    } else {
                        clearError(noteError, notesInput);
                    }

                    if (hasError) {
                        e.preventDefault();
                        if (firstFocus && typeof firstFocus.focus === 'function') {
                            firstFocus.focus();
                        }
                        return;
                    }

                    if (btnSubmit) {
                        const textEl = btnSubmit.querySelector('.btn-revision-kirim-text');
                        const spinnerEl = btnSubmit.querySelector('.btn-revision-spinner');
                        const iconEl = btnSubmit.querySelector('.revision-kirim-svg');
                        if (textEl) {
                            textEl.textContent = 'Mengirim...';
                        }
                        if (spinnerEl) {
                            spinnerEl.classList.remove('d-none');
                        }
                        if (iconEl) {
                            iconEl.classList.add('d-none');
                        }
                        btnSubmit.disabled = true;
                    }
                });
            }
        });
        </script>
    <?php endif; ?>
</div>
