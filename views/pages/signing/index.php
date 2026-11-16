<?php
declare(strict_types=1);
$isAdmin = $isAdmin ?? (($userRole ?? '') === 'admin_jurusan');
?>
<div class="signing-page">
    <div class="page-header-strip mb-4">
        <?php if ($isAdmin): ?>
            <span class="page-eyebrow">MONITORING ANTREAN &amp; SLA DOKUMEN</span>
            <h1 class="page-title">Pemantauan Berkas Antrean</h1>
            <p class="page-subtitle">Pantau berkas mahasiswa yang sedang menunggu tanda tangan dosen dan kirimkan notifikasi pengingat jika berkas tertahan.</p>
        <?php else: ?>
            <span class="page-eyebrow">VERIFIKASI &amp; PENGESAHAN DOKUMEN</span>
            <h1 class="page-title">Pengesahan Dokumen Digital</h1>
            <p class="page-subtitle">Antrean berkas mahasiswa yang menunggu pengesahan dan pembubuhan tanda tangan berjenjang Anda.</p>
        <?php endif; ?>
    </div>

    <?php partial('alert'); ?>

    <!-- Antrean dokumen pengesahan / monitoring -->
    <div class="card card-custom p-0 overflow-hidden shadow-sm">
        <div class="card-header bg-white border-bottom py-3 px-4">
            <div class="d-flex align-items-center justify-content-between">
                <h2 class="card-title-main mb-0" style="font-size: 15px; font-weight: 700;">
                    <?= $isAdmin ? 'Antrean Berkas Mahasiswa' : 'Antrean Pengesahan Berkas' ?>
                </h2>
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
                            <th scope="col" style="width: 28%;">DOKUMEN</th>
                            <th scope="col" style="width: 18%;">PENGAJU</th>
                            <th scope="col" style="width: 24%;"><?= $isAdmin ? 'TAHAP &amp; DOSEN PENANGGUNG JAWAB' : 'TAHAP' ?></th>
                            <th scope="col" style="width: 16%;">STATUS &amp; SLA</th>
                            <th scope="col" class="text-end" style="width: 14%;">AKSI</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($pendingDocuments)): ?>
                            <tr>
                                <td colspan="5" class="text-center py-5 text-muted">
                                    <i class="fa-solid fa-file-circle-check fa-2x mb-2 text-success"></i>
                                    <p class="mb-0">Tidak ada antrean berkas yang sedang tertahan.</p>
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
                                        <div class="fw-semibold text-body"><?= e($doc['stage']) ?></div>
                                        <?php if (!empty($doc['signer'])): ?>
                                            <div class="font-mono text-muted small">
                                                <i class="fa-solid fa-user-tie me-1"></i><?= e($doc['signer']) ?>
                                            </div>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php partial('status-badge', ['status' => $doc['status']]); ?>
                                        <?php if (!empty($doc['days_waiting'])): ?>
                                            <div class="font-mono small mt-1 <?= !empty($doc['sla_alert']) ? 'text-danger fw-semibold' : 'text-muted' ?>">
                                                <i class="fa-regular fa-clock me-1"></i><?= e($doc['days_waiting']) ?>
                                            </div>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-end">
                                        <?php if ($isAdmin): ?>
                                            <div class="d-inline-flex align-items-center gap-2">
                                                <form action="/pemantauan/ingatkan" method="POST" class="d-inline m-0">
                                                    <?= \App\Helpers\Csrf::field() ?>
                                                    <input type="hidden" name="doc_id" value="<?= e($doc['id']) ?>">
                                                    <input type="hidden" name="doc_title" value="<?= e($doc['title']) ?>">
                                                    <input type="hidden" name="signer_name" value="<?= e($doc['signer'] ?? 'Dosen') ?>">
                                                    <button type="submit" class="btn btn-warning-soft btn-sm d-inline-flex align-items-center gap-1 font-sans" title="Kirim notifikasi pengingat ke <?= e($doc['signer'] ?? 'dosen') ?>">
                                                        <i class="fa-solid fa-bell"></i>
                                                        <span>Ingatkan</span>
                                                    </button>
                                                </form>
                                                <a href="/pelacakan/detail?id=<?= e($doc['id']) ?>" class="btn btn-secondary-custom btn-sm" title="Lihat detail alur berkas">
                                                    <i class="fa-solid fa-eye"></i>
                                                </a>
                                            </div>
                                        <?php else: ?>
                                            <a href="/pelacakan/detail?id=<?= e($doc['id']) ?>" class="btn btn-primary-custom btn-sm">
                                                <i class="fa-solid fa-signature me-1"></i> Sahkan
                                            </a>
                                        <?php endif; ?>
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
