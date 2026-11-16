<div class="document-page">
    <!-- Header Halaman Dokumen dengan Aksi Ajukan & Minta -->
    <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3 mb-4">
        <div>
            <span class="page-eyebrow">REPOSITORI DOKUMEN DIGITAL</span>
            <h1 class="page-title mb-1"><?= ($userRole ?? 'mahasiswa') === 'admin_jurusan' ? 'Dokumen Jurusan TIK' : 'Dokumen Saya' ?></h1>
            <p class="page-subtitle mb-0">Pusat arsip dan pemantauan dokumen digital civitas akademika Jurusan TIK.</p>
        </div>
        <?php if (($userRole ?? 'mahasiswa') !== 'admin_jurusan' && ($userRole ?? 'mahasiswa') !== 'dosen'): ?>
        <div class="d-flex align-items-center gap-2">
            <a href="/ajukan" class="btn btn-secondary-custom d-inline-flex align-items-center gap-2 px-3 py-2" title="Katalog Template Surat">
                <img src="/assets/images/icon_ajukan.svg" alt="" style="width: 16px; height: 16px; object-fit: contain;">
                <span>Ajukan TTD</span>
            </a>
            <a href="/minta" class="btn btn-action-topright d-inline-flex align-items-center gap-2 px-3 py-2" title="Upload & Minta Pengesahan Mandiri">
                <img src="/assets/images/icon_meminta.svg" alt="" style="width: 18px; height: 16px; object-fit: contain; filter: brightness(0) invert(1);">
                <span>Minta TTD</span>
            </a>
        </div>
        <?php endif; ?>
    </div>

    <?php partial('alert'); ?>

    <!-- Card Tabel Dokumen -->
    <div class="card card-custom p-0 overflow-hidden shadow-sm">
        <div class="card-header bg-white border-bottom py-3 px-4">
            <div class="d-flex align-items-center justify-content-between">
                <h2 class="card-title-main mb-0" style="font-size: 15px; font-weight: 700;">Semua Berkas Terdaftar</h2>
                <span class="text-muted small">Total <?= count($documents) ?> Dokumen</span>
            </div>
        </div>

        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table document-table mb-0 align-middle">
                    <thead>
                        <tr>
                            <th scope="col" style="width: 32%;">KODE &amp; JUDUL BERKAS</th>
                            <th scope="col" style="width: 18%;">PEMILIK / PENGAJU</th>
                            <th scope="col" style="width: 20%;">KATEGORI</th>
                            <th scope="col" style="width: 16%;">STATUS</th>
                            <th scope="col" class="text-end" style="width: 14%;">DETAIL</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($documents)): ?>
                            <tr>
                                <td colspan="5" class="text-center py-5 text-muted">
                                    <i class="fa-solid fa-folder-open fa-2x mb-2 text-muted"></i>
                                    <p class="mb-0">Belum ada dokumen yang tersimpan dalam arsip.</p>
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($documents as $doc): ?>
                                <tr>
                                    <td>
                                        <div class="doc-title fw-bold"><?= e($doc['title']) ?></div>
                                        <div class="doc-meta font-mono text-muted small"><?= e($doc['id']) ?> | <?= e($doc['file_format']) ?></div>
                                    </td>
                                    <td>
                                        <div class="text-body fw-semibold"><?= e($doc['owner']) ?></div>
                                        <div class="font-mono text-muted small"><?= e($doc['date']) ?></div>
                                    </td>
                                    <td>
                                        <span class="badge bg-light text-secondary border font-mono small"><?= e($doc['category']) ?></span>
                                    </td>
                                    <td>
                                        <?php partial('status-badge', ['status' => $doc['status']]); ?>
                                    </td>
                                    <td class="text-end">
                                        <a href="/pelacakan/detail?id=<?= e($doc['id']) ?>" class="btn btn-secondary-custom btn-sm">
                                            <i class="fa-solid fa-eye me-1"></i> Lihat
                                        </a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
