<div class="tracking-main-page">
    <div class="tracking-header-section page-header-with-search mb-3">
        <div>
            <h1 class="page-title mb-1">Semua pengajuan</h1>
            <p class="page-subtitle mb-0"><?= e($userName) ?> | <?= e($userDepartment) ?></p>
        </div>
        <?php partial('header-search', ['searchAction' => $searchAction ?? '/pelacakan']); ?>
    </div>

    <hr class="tracking-divider my-4">

    <!-- Tabel daftar pengajuan dokumen -->
    <div class="card card-custom p-0 overflow-hidden shadow-sm">
        <div class="card-header bg-white border-bottom py-3 px-4">
            <div class="d-flex align-items-center justify-content-between">
                <h2 class="card-title-main mb-0" style="font-size: 15px; font-weight: 700;">Semua pengajuan</h2>
                <span class="text-muted small">Total <?= count($documents) ?> dokumen</span>
            </div>
        </div>

        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table document-table mb-0 align-middle">
                    <thead>
                        <tr>
                            <th scope="col" style="width: 32%;">DOKUMEN</th>
                            <th scope="col" style="width: 14%;">DIAJUKAN PADA</th>
                            <th scope="col" style="width: 26%;">TAHAP SAAT INI</th>
                            <th scope="col" style="width: 16%;">STATUS</th>
                            <th scope="col" class="text-end" style="width: 12%;">AKSI</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($documents)): ?>
                            <tr>
                                <td colspan="5" class="text-center py-5 text-muted">
                                    <i class="fa-solid fa-folder-open fa-2x mb-2 text-muted"></i>
                                    <p class="mb-0">Belum ada berkas yang diajukan.</p>
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($documents as $doc): ?>
                                <tr>
                                    <td>
                                        <div class="doc-title"><?= e($doc['title']) ?></div>
                                        <div class="doc-meta font-mono"><?= e($doc['id']) ?> | <?= e($doc['version']) ?></div>
                                    </td>

                                    <td>
                                        <span class="doc-date font-mono"><?= e($doc['submitted_at']) ?></span>
                                    </td>

                                    <td>
                                        <div class="doc-stage">
                                            <span class="fw-semibold text-body"><?= e($doc['stage']) ?></span>
                                            <span class="text-muted ms-1">| <?= e($doc['signer']) ?></span>
                                        </div>
                                    </td>

                                    <td>
                                        <?php partial('status-badge', ['status' => $doc['status']]); ?>
                                    </td>

                                    <td class="text-end">
                                        <a href="<?= e($doc['action_url']) ?>" class="btn btn-secondary-custom">
                                            <?= e($doc['action_label']) ?>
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
