<div class="revision-page">
    <div class="mb-4">
        <a href="/dokumen" class="text-decoration-none text-muted small d-inline-flex align-items-center gap-1 mb-2">
            <i class="fa-solid fa-chevron-left" style="font-size: 11px;"></i>
            <span>Kembali ke Dokumen</span>
        </a>

        <div class="d-flex align-items-center gap-2 mb-1">
            <span class="font-mono fw-bold" style="font-size: 13px; color: #334155;">REV-8803</span>
            <span class="revision-badge-revisi">REVISI</span>
        </div>

        <h1 class="page-title mb-1" style="font-size: 24px; font-weight: 700; color: #0F172A;">Catatan Revisi</h1>
        <p class="page-subtitle mb-0" style="font-size: 13px; color: #64748B;">
            Tinjau poin catatan perbaikan dokumen dari dosen dan ajukan kembali berkas revisi Anda.
        </p>
    </div>

    <hr class="my-4" style="border-color: #E2E8F0; opacity: 1;">

    <div class="row g-4 revision-split-container">
        <!-- Kolom kiri: daftar revisi -->
        <div class="col-12 col-lg-5">
            <div class="d-flex align-items-center gap-3 mb-3 pb-1">
                <button type="button" class="btn btn-link text-decoration-none p-0 fw-bold filter-tab-btn active-tab" data-filter="perlu_revisi" style="font-size: 12px; color: #4F39F6;">
                    Perlu Revisi (1)
                </button>
                <button type="button" class="btn btn-link text-decoration-none p-0 fw-bold filter-tab-btn" data-filter="selesai" style="font-size: 12px; color: #64748B;">
                    Selesai (2)
                </button>
                <button type="button" class="btn btn-link text-decoration-none p-0 fw-bold filter-tab-btn" data-filter="all" style="font-size: 12px; color: #64748B;">
                    Semua (3)
                </button>
            </div>

            <div class="revision-list-group d-flex flex-column gap-3">
                <?php foreach ($revisions as $idx => $rev): 
                    $isActive = ($idx === 0);
                    $isRevisi = ($rev['status'] === 'perlu_revisi');
                ?>
                    <div 
                        class="revision-list-item-card <?= $isActive ? 'active-card' : '' ?>" 
                        data-index="<?= $idx ?>"
                        data-status="<?= e($rev['status']) ?>"
                        role="button"
                        tabindex="0"
                    >
                        <div class="d-flex align-items-center justify-content-between mb-2">
                            <span class="font-mono fw-bold" style="font-size: 12px; color: #0F172A;">
                                <?= e($rev['id']) ?>
                            </span>
                            <?php if ($isRevisi): ?>
                                <span class="revision-badge-revisi">REVISI</span>
                            <?php else: ?>
                                <span class="revision-badge-sudah">SUDAH REVISI</span>
                            <?php endif; ?>
                        </div>

                        <h4 class="fw-semibold mb-1" style="font-size: 12px; color: #0F172A; line-height: 1.4;">
                            <?= e($rev['title']) ?>
                        </h4>

                        <p class="text-muted mb-2" style="font-size: 12px; line-height: 1.45; color: #64748B;">
                            <?= e($rev['summary']) ?>
                        </p>

                        <div class="fw-medium" style="font-size: 12px; color: <?= $isRevisi ? '#4F39F6' : '#5A6275' ?>;">
                            <?= e($rev['reviewer_text']) ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>

        <!-- Kolom kanan: detail & aksi unggah -->
        <div class="col-12 col-lg-7">
            <div class="revision-detail-panel">
                <div class="mb-3">
                    <h3 class="fw-bold mb-1" id="detailPanelTitle" style="font-size: 14px; color: #0F172A;">
                        Detail revisi &amp; unggah ulang
                    </h3>
                    <p class="text-muted mb-0" id="detailPanelSubtitle" style="font-size: 12px; color: #64748B;">
                        Tinjau instruksi perbaikan dari dosen pembimbing dan ajukan kembali berkas revisi Anda.
                    </p>
                </div>

                <hr class="my-3" style="border-color: #E2E8F0; opacity: 1;">

                <div class="row g-3 mb-3">
                    <div class="col-12 col-sm-6">
                        <div class="revision-box-prev h-100">
                            <span class="fw-semibold d-block mb-1" id="prevBoxLabel" style="font-size: 11px; color: #991B1B; letter-spacing: 0.02em;">
                                VERSI SEBELUMNYA (V2)
                            </span>
                            <div class="fw-medium mb-1 text-truncate" id="prevBoxTitle" style="font-size: 12px; color: #0F172A;" title="Surat_Pengantar_Magang_v2.pdf">
                                Surat_Pengantar_Magang_v2.pdf
                            </div>
                            <p class="text-muted mb-0 small" id="prevBoxDesc" style="font-size: 11px; line-height: 1.4; color: #64748B;">
                                Template penandatangan masih memakai format lama 2025
                            </p>
                        </div>
                    </div>

                    <div class="col-12 col-sm-6">
                        <div class="revision-box-next h-100">
                            <span class="fw-semibold d-block mb-1" id="nextBoxLabel" style="font-size: 11px; color: #166534; letter-spacing: 0.02em;">
                                CATATAN PERBAIKAN (V3)
                            </span>
                            <div class="fw-medium mb-1 text-truncate" id="nextBoxTitle" style="font-size: 12px; color: #0F172A;">
                                Penyesuaian SK Jurusan No. 12/TIK/2026
                            </div>
                            <p class="text-muted mb-0 small" id="nextBoxDesc" style="font-size: 11px; line-height: 1.4; color: #64748B;">
                                Lampirkan profil industri dan tanda tangan pembimbing lapangan
                            </p>
                        </div>
                    </div>
                </div>

                <div class="mb-3" id="dropzoneContainer">
                    <div class="revision-dropzone-figma" onclick="document.getElementById('revisionPdfInput').click();">
                        <i class="fa-solid fa-cloud-arrow-up fs-3 mb-2" style="color: #5E4AE3;"></i>
                        <div class="fw-bold mb-1" style="font-size: 12px; color: #0F172A;">
                            Unggah berkas perbaikan PDF di sini
                        </div>
                        <span class="text-muted small" style="font-size: 11.5px; color: #64748B;">
                            PDF Maks 10 MB
                        </span>
                        <input type="file" id="revisionPdfInput" accept=".pdf" class="d-none" onchange="handleFileSelect(this)">
                        <div id="selectedFileName" class="mt-2 font-mono small text-success fw-bold d-none"></div>
                    </div>
                </div>

                <div class="mb-3">
                    <label for="studentNotesInput" class="fw-bold mb-1 d-block" style="font-size: 12px; color: #334155;">
                        Catatan mahasiswa
                    </label>
                    <textarea 
                        id="studentNotesInput" 
                        class="form-control" 
                        rows="3" 
                        placeholder="Tuliskan keterangan perbaikan dokumen yang telah Anda lakukan..."
                        style="font-size: 12px; border-color: #E2E8F0; border-radius: 8px; line-height: 1.5;"
                    ></textarea>
                </div>

                <div class="d-flex justify-content-end align-items-center pt-2">
                    <button type="button" class="btn-ajukan-ulang" id="btnSubmitRevision" onclick="submitRevision()">
                        <span>Ajukan Ulang</span>
                        <i class="fa-solid fa-arrow-right" style="font-size: 11px;"></i>
                    </button>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
// Data revisi dari server
const revisionsData = <?= json_encode($revisions, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;
let currentSelectedIndex = 0;

// Sinkronisasi data ke panel detail
function selectRevision(index) {
    if (!revisionsData[index]) return;
    currentSelectedIndex = index;
    const item = revisionsData[index];

    document.querySelectorAll('.revision-list-item-card').forEach((card, idx) => {
        card.classList.toggle('active-card', idx === index);
    });

    document.getElementById('detailPanelTitle').textContent = `Detail revisi: ${item.title}`;
    document.getElementById('detailPanelSubtitle').textContent = `Reviewer: ${item.reviewer_text}`;

    document.getElementById('prevBoxLabel').textContent = item.prev_version.label;
    document.getElementById('prevBoxTitle').textContent = item.prev_version.title;
    document.getElementById('prevBoxTitle').title = item.prev_version.title;
    document.getElementById('prevBoxDesc').textContent = item.prev_version.desc;

    document.getElementById('nextBoxLabel').textContent = item.next_version.label;
    document.getElementById('nextBoxTitle').textContent = item.next_version.title;
    document.getElementById('nextBoxDesc').textContent = item.next_version.desc;

    const notesInput = document.getElementById('studentNotesInput');
    notesInput.value = item.student_note || '';

    const dropzone = document.getElementById('dropzoneContainer');
    const btnSubmit = document.getElementById('btnSubmitRevision');

    if (item.status === 'selesai') {
        dropzone.style.display = 'none';
        notesInput.readOnly = true;
        notesInput.setAttribute('readonly', 'readonly');
        notesInput.classList.add('bg-light', 'text-muted');
        notesInput.style.cursor = 'default';
        btnSubmit.innerHTML = '<span>Lihat Dokumen Final</span> <i class="fa-solid fa-arrow-right" style="font-size: 11px;"></i>';
        btnSubmit.onclick = () => window.location.href = `/pelacakan/detail?id=${item.doc_id}`;
    } else {
        dropzone.style.display = 'block';
        notesInput.readOnly = false;
        notesInput.removeAttribute('readonly');
        notesInput.classList.remove('bg-light', 'text-muted');
        notesInput.style.cursor = 'text';
        btnSubmit.innerHTML = '<span>Ajukan Ulang</span> <i class="fa-solid fa-arrow-right" style="font-size: 11px;"></i>';
        btnSubmit.onclick = submitRevision;
    }
}

function handleFileSelect(input) {
    const fileLabel = document.getElementById('selectedFileName');
    if (input.files && input.files[0]) {
        fileLabel.textContent = `✓ Berkas terpilih: ${input.files[0].name} (${(input.files[0].size / 1024 / 1024).toFixed(2)} MB)`;
        fileLabel.classList.remove('d-none');
    }
}

function submitRevision() {
    const item = revisionsData[currentSelectedIndex];
    alert(`Berkas revisi untuk ${item.id} (${item.title}) berhasil diajukan kembali ke ${item.reviewer}. Dokumen akan masuk antrean verifikasi ulang.`);
}

document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('.revision-list-item-card').forEach(card => {
        card.addEventListener('click', function() {
            selectRevision(parseInt(this.getAttribute('data-index'), 10));
        });
    });

    selectRevision(0);

    const filterTabs = document.querySelectorAll('.filter-tab-btn');
    const cards = document.querySelectorAll('.revision-list-item-card');

    filterTabs.forEach(tab => {
        tab.addEventListener('click', function() {
            filterTabs.forEach(t => {
                t.style.color = '#64748B';
                t.classList.remove('active-tab');
            });
            this.style.color = '#4F39F6';
            this.classList.add('active-tab');

            const filter = this.getAttribute('data-filter');
            let firstIdx = -1;

            cards.forEach((card, idx) => {
                const status = card.getAttribute('data-status');
                const show = (filter === 'all' || status === filter);
                card.classList.toggle('d-none', !show);
                if (show && firstIdx === -1) firstIdx = idx;
            });

            if (firstIdx !== -1) selectRevision(firstIdx);
        });
    });
});
</script>
