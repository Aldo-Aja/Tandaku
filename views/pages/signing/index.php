<div class="signing-page">
    <div class="page-header-strip mb-4">
        <span class="page-eyebrow">VERIFIKASI &amp; PENGESAHAN DOKUMEN</span>
        <h1 class="page-title">Pengesahan Dokumen Digital</h1>
        <p class="page-subtitle">Antrean berkas mahasiswa yang menunggu pengesahan dan pembubuhan tanda tangan berjenjang.</p>
    </div>

    <!-- Antrean dokumen pengesahan -->
    <div class="card card-custom p-0 overflow-hidden shadow-sm">
        <div class="card-header bg-white border-bottom py-3 px-4">
            <div class="d-flex align-items-center justify-content-between">
                <h2 class="card-title-main mb-0" style="font-size: 15px; font-weight: 700;">Antrean Pengesahan Berkas</h2>
                <span class="badge bg-warning-soft text-warning border-warning-subtle font-mono">
                    <?= count($pendingDocuments) ?> Dokumen Menunggu
                </span>
            </div>
        </div>

        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table document-table mb-0 align-middle">
                    <thead>
                        <tr>
                            <th scope="col" style="width: 32%;">DOKUMEN</th>
                            <th scope="col" style="width: 20%;">PENGAJU</th>
                            <th scope="col" style="width: 22%;">TAHAP</th>
                            <th scope="col" style="width: 14%;">STATUS</th>
                            <th scope="col" class="text-end" style="width: 12%;">AKSI</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($pendingDocuments)): ?>
                            <tr>
                                <td colspan="5" class="text-center py-5 text-muted">
                                    <i class="fa-solid fa-file-circle-check fa-2x mb-2 text-success"></i>
                                    <p class="mb-0">Tidak ada antrean dokumen yang memerlukan tindakan.</p>
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($pendingDocuments as $doc): ?>
                                <tr>
                                    <td>
                                        <div class="doc-title fw-bold"><?= e($doc['title']) ?></div>
                                        <div class="doc-meta font-mono text-muted small"><?= e($doc['id']) ?> | <?= e($doc['file_size']) ?></div>
                                    </td>
                                    <td>
                                        <div class="text-body fw-semibold"><?= e($doc['submitter']) ?></div>
                                        <div class="font-mono text-muted small"><?= e($doc['submitted_at']) ?></div>
                                    </td>
                                    <td>
                                        <span class="text-body"><?= e($doc['stage']) ?></span>
                                    </td>
                                    <td>
                                        <?php partial('status-badge', ['status' => $doc['status']]); ?>
                                    </td>
                                    <td class="text-end">
                                        <a href="/pelacakan/detail?id=<?= e($doc['id']) ?>" class="btn btn-primary-custom btn-sm">
                                            <i class="fa-solid fa-signature me-1"></i> Sahkan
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
