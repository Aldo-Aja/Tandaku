<?php
// Halaman ajukan tanda tangan - katalog template dokumen otomatis mahasiswa
?>
<div class="template-catalog-page">
    <!-- Header Halaman -->
    <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3 mb-4">
        <div>
            <h1 class="page-title submission-main-title mb-1">Ajukan Tanda Tangan</h1>
            <p class="text-muted small mb-0">Pilih template surat resmi Jurusan TIK. Identitas Anda terisi otomatis tanpa perlu edit manual.</p>
        </div>
        <div>
            <a href="/minta" class="btn btn-action-topright">
                <i class="fa-solid fa-cloud-arrow-up me-1"></i> Unggah Dokumen Mandiri
            </a>
        </div>
    </div>

    <!-- Grid 6 Kartu Template Surat -->
    <div class="row row-cols-1 row-cols-md-2 row-cols-xl-3 g-4">
        <?php foreach ($templates as $index => $item): ?>
            <div class="col">
                <div class="template-card">
                    <!-- Bagian Atas: Ikon Dokumen & Badge Kategori -->
                    <div>
                        <div class="d-flex justify-content-between align-items-center mb-3">
                            <div class="template-icon-box">
                                <i class="fa-solid fa-file-lines"></i>
                            </div>
                            <div class="d-flex align-items-center gap-2">
                                <span class="template-tag-category"><?= e($item['category']) ?></span>
                                <?php if (!empty($item['badge'])): ?>
                                    <span class="template-tag-new"><?= e($item['badge']) ?></span>
                                <?php endif; ?>
                            </div>
                        </div>

                        <!-- Judul & Deskripsi -->
                        <h2 class="template-card-title"><?= e($item['title']) ?></h2>
                        <p class="template-card-desc"><?= e($item['description']) ?></p>

                        <!-- Alur Pengesahan -->
                        <div class="mb-3">
                            <div class="template-flow-eyebrow">Alur Pengesahan</div>
                            <div class="d-flex align-items-center flex-wrap gap-2">
                                <?php foreach ($item['flow'] as $fIdx => $step): ?>
                                    <?php if ($fIdx > 0): ?>
                                        <i class="fa-solid fa-arrow-right text-muted small" style="font-size: 10px;"></i>
                                    <?php endif; ?>
                                    <span class="template-stage-pill"><?= e($step) ?></span>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    </div>

                    <!-- Bagian Bawah: Meta Pemeriksa, Versi & Tombol Aksi -->
                    <div>
                        <div class="template-meta-divider"></div>
                        <div class="template-meta-item">
                            <i class="fa-solid fa-user-check text-muted" style="width: 14px;"></i>
                            <span>Diperiksa: <?= e($item['reviewer']) ?></span>
                        </div>
                        <div class="template-meta-item mb-3">
                            <i class="fa-regular fa-clock text-muted" style="width: 14px;"></i>
                            <span><?= e($item['version']) ?></span>
                        </div>

                        <!-- Tombol Preview & Langsung Ajukan -->
                        <div class="d-flex align-items-center gap-2">
                            <button 
                                type="button" 
                                class="template-btn-download btn-trigger-preview" 
                                data-index="<?= $index ?>"
                                title="Lihat pratinjau dokumen dengan identitas Anda"
                            >
                                <i class="fa-solid fa-eye"></i>
                                <span>Preview</span>
                            </button>
                            <button 
                                type="button" 
                                class="template-btn-detail btn-trigger-submit" 
                                data-index="<?= $index ?>"
                                title="Ajukan dokumen ini secara langsung"
                            >
                                <span>Ajukan</span>
                                <i class="fa-solid fa-paper-plane"></i>
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
</div>

<!-- Modal Pratinjau Dokumen Otomatis -->
<div class="modal fade" id="templatePreviewModal" tabindex="-1" aria-labelledby="templatePreviewModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content border-0 shadow-lg" style="border-radius: 12px; overflow: hidden;">
            <div class="modal-header bg-white border-bottom py-3 px-4">
                <div>
                    <h5 class="modal-title fw-bold text-dark mb-0" id="templatePreviewModalLabel">
                        Pratinjau Dokumen Pengajuan
                    </h5>
                    <span class="badge bg-success-soft text-success border-success-subtle small mt-1 font-mono">
                        <i class="fa-solid fa-circle-check me-1"></i> Data Terisi Otomatis
                    </span>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>

            <div class="modal-body p-4" style="background-color: #F8FAFC;">
                <!-- Lembar Surat A4 Resmi PNJ -->
                <div class="document-sheet-a4">
                    <!-- Kop Surat Resmi -->
                    <div class="kop-surat-header">
                        <p class="kop-instansi-1">KEMENTERIAN PENDIDIKAN TINGGI, SAINS, DAN TEKNOLOGI</p>
                        <h4 class="kop-instansi-2">POLITEKNIK NEGERI JAKARTA</h4>
                        <h5 class="kop-jurusan">JURUSAN TEKNIK INFORMATIKA DAN KOMPUTER</h5>
                        <p class="kop-alamat">Jalan Prof. Dr. G.A. Siwabessy, Kampus UI Depok 16425 - Laman: www.pnj.ac.id</p>
                    </div>

                    <!-- Nomor & Perihal Surat -->
                    <div class="d-flex justify-content-between align-items-start mb-3">
                        <div>
                            <div><strong>Nomor:</strong> <span class="font-mono" id="docNumberText">0842/PL3.18/TIK/AK/2026</span></div>
                            <div><strong>Lampiran:</strong> -</div>
                            <div><strong>Perihal:</strong> <span id="docSubjectText">Permohonan Surat</span></div>
                        </div>
                        <div class="text-end">
                            <span>Depok, <?= e($studentData['date']) ?></span>
                        </div>
                    </div>

                    <!-- Judul Dokumen -->
                    <div class="text-center my-3 py-2 border-top border-bottom">
                        <h5 class="fw-bold mb-0 text-uppercase" id="docTitleHeading">SURAT PENGANTAR MAGANG</h5>
                    </div>

                    <!-- Pembuka Surat -->
                    <p class="mb-2">Yang bertanda tangan di bawah ini, Pimpinan Jurusan Teknik Informatika dan Komputer Politeknik Negeri Jakarta menerangkan dengan sebenarnya bahwa:</p>

                    <!-- Tabel Identitas Mahasiswa Auto-filled -->
                    <table class="doc-preview-meta-table">
                        <tr>
                            <td class="col-label">Nama Mahasiswa</td>
                            <td class="col-colon">:</td>
                            <td class="col-val text-primary" id="docStudentName"><?= e($studentData['name']) ?></td>
                        </tr>
                        <tr>
                            <td class="col-label">Nomor Induk Mahasiswa (NIM)</td>
                            <td class="col-colon">:</td>
                            <td class="col-val font-mono" id="docStudentNim"><?= e($studentData['nim']) ?></td>
                        </tr>
                        <tr>
                            <td class="col-label">Program Studi</td>
                            <td class="col-colon">:</td>
                            <td class="col-val"><?= e($studentData['prodi']) ?></td>
                        </tr>
                        <tr>
                            <td class="col-label">Jurusan</td>
                            <td class="col-colon">:</td>
                            <td class="col-val"><?= e($studentData['jurusan']) ?></td>
                        </tr>
                        <tr>
                            <td class="col-label">Semester / Tahun Akademik</td>
                            <td class="col-colon">:</td>
                            <td class="col-val"><?= e($studentData['semester']) ?> / TA 2026/2027</td>
                        </tr>
                    </table>

                    <!-- Isi Surat Dinamis -->
                    <p class="mb-3" id="docBodyParagraph">
                        Adalah benar mahasiswa aktif pada Jurusan Teknik Informatika dan Komputer Politeknik Negeri Jakarta. Surat ini diterbitkan sebagai pengantar resmi untuk pelaksanaan Praktik Kerja Lapangan (PKL) / Magang Industri pada instansi / perusahaan mitra.
                    </p>

                    <p class="mb-4">Demikian surat keterangan ini dibuat dengan sebenarnya untuk dapat dipergunakan sebagaimana mestinya.</p>

                    <!-- Kolom Tanda Tangan Alur Pengesahan -->
                    <div class="doc-preview-signers-row" id="docSignersRow">
                        <!-- Diisi otomatis oleh JavaScript sesuai flow template -->
                    </div>
                </div>
            </div>

            <!-- Footer Modal & Tombol Ajukan -->
            <div class="modal-footer bg-white border-top py-3 px-4 d-flex justify-content-between align-items-center">
                <button type="button" class="btn btn-secondary-custom px-3 py-2" data-bs-dismiss="modal">
                    Tutup Pratinjau
                </button>
                <form action="/ajukan/instant" method="POST" id="instantSubmitForm" class="d-inline">
                    <?= \App\Helpers\Csrf::field() ?>
                    <input type="hidden" name="template_title" id="formTemplateTitle" value="">
                    <button type="submit" class="btn btn-action-topright px-4 py-2" id="btnSubmitInstant">
                        <i class="fa-solid fa-paper-plane me-2"></i> Langsung Ajukan Dokumen
                    </button>
                </form>
            </div>
        </div>
    </div>
</div>

<script>
// Logika pratinjau dokumen otomatis dengan data diri mahasiswa & submit langsung
document.addEventListener('DOMContentLoaded', () => {
    const templatesData = <?= json_encode($templates) ?>;
    const studentData = <?= json_encode($studentData) ?>;

    const modalElement = document.getElementById('templatePreviewModal');
    const previewModal = new bootstrap.Modal(modalElement);

    const docTitleHeading = document.getElementById('docTitleHeading');
    const docSubjectText = document.getElementById('docSubjectText');
    const docBodyParagraph = document.getElementById('docBodyParagraph');
    const docSignersRow = document.getElementById('docSignersRow');
    const formTemplateTitle = document.getElementById('formTemplateTitle');

    // Konten narasi per template
    const templateParagraphs = {
        'Surat Pengantar Magang': 'Adalah benar mahasiswa aktif pada Jurusan Teknik Informatika dan Komputer Politeknik Negeri Jakarta. Surat ini diterbitkan sebagai pengantar resmi untuk permohonan pelaksanaan Magang Industri / Praktik Kerja Lapangan (PKL) pada perusahaan mitra.',
        'Surat Rekomendasi Magang': 'Menerangkan bahwa mahasiswa tersebut memiliki rekam jejak akademik yang baik, berintegritas tinggi, dan direkomendasikan secara resmi oleh Program Studi untuk mengikuti seleksi program magang pada instansi yang dituju.',
        'Surat Keterangan Mahasiswa Aktif': 'Menerangkan dengan sesungguhnya bahwa mahasiswa yang bersangkutan berstatus aktif mengikuti perkuliahan pada Semester Ganjil Tahun Akademik 2026/2027 dan tidak sedang menerima sanksi akademik.',
        'Surat Keterangan Lulus (SKL)': 'Menerangkan bahwa mahasiswa yang bersangkutan telah dinyatakan LULUS dalam Sidang Tugas Akhir pada Program Studi D4 Teknik Informatika dan telah memenuhi seluruh syarat yudisium kelulusan.',
        'Surat Persetujuan MBKM': 'Pimpinan jurusan menyetujui mahasiswa tersebut untuk mengikuti kegiatan Magang dan Studi Independen Bersertifikat (MSIB) Kampus Merdeka di luar kampus dengan pengakuan konversi 20 SKS.',
        'Surat Rekomendasi Lomba': 'Pimpinan jurusan memberikan rekomendasi dan izin resmi kepada mahasiswa tersebut sebagai delegasi resmi Jurusan TIK Politeknik Negeri Jakarta dalam mengikuti perlombaan tingkat nasional.'
    };

    function populatePreview(template) {
        if (!template) return;

        docTitleHeading.textContent = template.title;
        docSubjectText.textContent = template.title;
        formTemplateTitle.value = template.title;

        docBodyParagraph.textContent = templateParagraphs[template.title] || 
            `Menerangkan dengan sebenarnya pengajuan dokumen ${template.title} mahasiswa bersangkutan telah memenuhi standar persyaratan akademik Jurusan TIK Politeknik Negeri Jakarta.`;

        // Render kolom penandatangan
        docSignersRow.innerHTML = '';
        (template.flow || ['Kaprodi', 'Kajur']).forEach(signer => {
            const col = document.createElement('div');
            col.className = 'doc-preview-signer-col';
            col.innerHTML = `
                <div class="small fw-semibold text-muted">${escapeHtml(signer)}</div>
                <div class="doc-preview-signer-stamp">
                    <span class="small font-mono"><i class="fa-solid fa-stamp me-1"></i> Tanda Tangan Digital</span>
                </div>
                <div class="fw-bold small border-top pt-1 text-dark">${signer === 'Kajur' ? 'Dr. Eng. Rusmadi, S.T., M.T.' : 'Dr. Bambang Sutrisno, M.T.'}</div>
                <div class="text-muted font-mono" style="font-size: 10px;">NIP. 197805122003121002</div>
            `;
            docSignersRow.appendChild(col);
        });
    }

    function escapeHtml(text) {
        const div = document.createElement('div');
        div.textContent = text;
        return div.innerHTML;
    }

    // Tombol Preview
    document.querySelectorAll('.btn-trigger-preview').forEach(btn => {
        btn.addEventListener('click', () => {
            const index = btn.dataset.index;
            const template = templatesData[index];
            populatePreview(template);
            previewModal.show();
        });
    });

    // Tombol Langsung Ajukan
    document.querySelectorAll('.btn-trigger-submit').forEach(btn => {
        btn.addEventListener('click', () => {
            const index = btn.dataset.index;
            const template = templatesData[index];
            populatePreview(template);
            previewModal.show();
        });
    });
});
</script>
