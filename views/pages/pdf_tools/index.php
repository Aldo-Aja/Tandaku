<?php
$tab = $activeTab ?? 'compress';
$res = is_array($result ?? null) ? $result : null;
?>
<div class="submission-page">
    <div class="submission-page-header page-header-with-search mb-4">
        <div>
            <span class="page-eyebrow submission-eyebrow">Utilitas Pengolahan Berkas Sebelum Pengajuan</span>
            <h1 class="page-title submission-main-title mb-1">Alat PDF (Kompres &amp; Gabung)</h1>
            <p class="page-subtitle mb-0"><?= e($userName ?? 'Pengguna') ?> | Kompres ukuran berkas PDF atau gabungkan beberapa PDF menjadi satu dokumen siap tanda tangan.</p>
        </div>
        <?php partial('header-search', ['searchAction' => $searchAction ?? '/dokumen']); ?>
    </div>

    <?php partial('alert'); ?>

    <div class="card border-0 shadow-sm rounded-4 p-4">
        <ul class="nav nav-pills gap-2 mb-4" role="tablist">
            <li class="nav-item" role="presentation">
                <a href="/alat-pdf?tab=compress" class="nav-link <?= $tab === 'compress' ? 'active' : '' ?>">
                    <i class="fa-solid fa-compress me-2" aria-hidden="true"></i>Kompres PDF
                </a>
            </li>
            <li class="nav-item" role="presentation">
                <a href="/alat-pdf?tab=merge" class="nav-link <?= $tab === 'merge' ? 'active' : '' ?>">
                    <i class="fa-solid fa-object-group me-2" aria-hidden="true"></i>Gabung PDF
                </a>
            </li>
        </ul>

        <?php if ($res !== null): ?>
            <div class="alert alert-light border rounded-3 mb-4">
                <div class="d-flex flex-wrap align-items-center justify-content-between gap-3">
                    <div>
                        <div class="fw-bold mb-1">
                            <i class="fa-solid fa-circle-check text-success me-1" aria-hidden="true"></i>
                            <?= e((string) ($res['filename'] ?? 'hasil.pdf')) ?>
                        </div>
                        <div class="text-muted small">
                            <?php if (($res['mode'] ?? '') === 'compress'): ?>
                                Ukuran awal: <strong><?= e((string) $res['original_label']) ?></strong> &rarr;
                                Ukuran akhir: <strong><?= e((string) $res['final_label']) ?></strong>
                                (Hemat <?= e((string) $res['saved_label']) ?> / <?= e((string) $res['saved_percent']) ?>%, <?= (int) $res['page_count'] ?> halaman)
                            <?php else: ?>
                                <?= (int) ($res['file_count'] ?? 2) ?> berkas digabung &middot;
                                Total <strong><?= (int) ($res['page_count'] ?? 1) ?> halaman</strong> &middot;
                                Ukuran akhir: <strong><?= e((string) $res['final_label']) ?></strong>
                            <?php endif; ?>
                        </div>
                    </div>
                    <div class="d-flex flex-wrap gap-2">
                        <a href="/alat-pdf/unduh?token=<?= urlencode((string) ($res['token'] ?? '')) ?>" class="btn btn-primary btn-sm">
                            <i class="fa-solid fa-download me-1" aria-hidden="true"></i>Unduh Hasil PDF
                        </a>
                        <a href="/ajukan/form" class="btn btn-outline-primary btn-sm">
                            <i class="fa-solid fa-paper-plane me-1" aria-hidden="true"></i>Lanjut Ajukan TTD
                        </a>
                    </div>
                </div>
            </div>
        <?php endif; ?>

        <?php if ($tab === 'compress'): ?>
            <form action="/alat-pdf/compress" method="POST" enctype="multipart/form-data">
                <?= \App\Helpers\Csrf::field() ?>
                <div class="mb-3">
                    <label for="compressPdfInput" class="form-label fw-semibold">Pilih Berkas PDF (Maks. 2 MB)</label>
                    <input type="file" class="form-control" id="compressPdfInput" name="pdf_file" accept=".pdf,application/pdf" required>
                    <div class="form-text">Aliran data PDF akan dikompresi ulang dengan tingkat kompresi maksimal dan tabel objek dibersihkan tanpa mengurangi keterbacaan.</div>
                </div>

                <div class="mb-4">
                    <label for="compressLevel" class="form-label fw-semibold">Tingkat Kompresi</label>
                    <select class="form-select" id="compressLevel" name="level">
                        <option value="low">Ringan (Cepat)</option>
                        <option value="medium" selected>Standar (Direkomendasikan)</option>
                        <option value="high">Maksimal (Kompresi Aliran Data &amp; Pembersihan Spasi Kosong)</option>
                    </select>
                </div>

                <button type="submit" class="btn btn-primary">
                    <i class="fa-solid fa-compress me-2" aria-hidden="true"></i>Kompres PDF Sekarang
                </button>
            </form>
        <?php else: ?>
            <form action="/alat-pdf/merge" method="POST" enctype="multipart/form-data">
                <?= \App\Helpers\Csrf::field() ?>
                <div class="mb-3">
                    <label for="mergePdfInput" class="form-label fw-semibold">Pilih 2 hingga 10 Berkas PDF (Maks. 2 MB per berkas)</label>
                    <input type="file" class="form-control" id="mergePdfInput" name="pdf_files[]" accept=".pdf,application/pdf" multiple required>
                    <div class="form-text">Urutan halaman mengikuti urutan berkas yang dipilih. Mendukung PDF multi-halaman &amp; PDF terkompresi.</div>
                </div>

                <button type="submit" class="btn btn-primary">
                    <i class="fa-solid fa-object-group me-2" aria-hidden="true"></i>Gabungkan PDF Sekarang
                </button>
            </form>
        <?php endif; ?>
    </div>
</div>
