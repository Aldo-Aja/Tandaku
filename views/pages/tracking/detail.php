<?php
use App\Helpers\Auth;
use App\Helpers\Session;

$currentRole = $userRole ?? Auth::role() ?? Session::get('user_role', 'mahasiswa');
$isStudent = in_array($currentRole, ['mahasiswa', 'mahasiswa_berpangkat'], true);
$statusUpper = strtoupper((string)($doc['status'] ?? ''));
$needsRevision = ($statusUpper === 'PERLU REVISI' || $statusUpper === 'REVISI');
$canResubmit = $isStudent && $needsRevision;

$backUrl = '/dokumen';
$backText = 'Semua Dokumen';
?>
<div class="tracking-page">
    <div class="tracking-header-section mb-4">
        <div class="mb-3">
            <a href="<?= e($backUrl) ?>" class="back-link d-inline-flex align-items-center">
                <i class="fa-solid fa-chevron-left me-2"></i>
                <span><?= e($backText) ?></span>
            </a>
        </div>

        <div class="d-flex flex-wrap justify-content-between align-items-start gap-3">
            <div>
                <div class="d-flex align-items-center gap-2 mb-2">
                    <span class="doc-id-text font-mono"><?= e($doc['id']) ?></span>
                    <?php partial('status-badge', ['status' => $doc['status']]); ?>
                </div>

                <h1 class="page-title mb-1"><?= e($doc['title']) ?></h1>
                <p class="page-subtitle mb-0"><?= e($doc['author']) ?> | <?= e($doc['department']) ?></p>
            </div>

            <?php if ($canResubmit): ?>
            <div>
                <a href="/revisi?id=<?= e($doc['id']) ?>" class="btn btn-action-topright">
                    <i class="fa-solid fa-arrow-up-from-bracket me-2"></i>
                    <span>Ajukan Ulang</span>
                </a>
            </div>
            <?php elseif ($currentRole === 'admin_jurusan' && ($statusUpper === 'MENUNGGU TTD' || $statusUpper === 'DIPROSES')): ?>
            <div>
                <form action="/pemantauan/ingatkan" method="POST" class="d-inline m-0">
                    <?= \App\Helpers\Csrf::field() ?>
                    <input type="hidden" name="doc_id" value="<?= e($doc['id']) ?>">
                    <input type="hidden" name="doc_title" value="<?= e($doc['title']) ?>">
                    <input type="hidden" name="signer_name" value="Pejabat / Dosen Penanggung Jawab">
                    <button type="submit" class="btn btn-warning-soft px-3 py-2 d-inline-flex align-items-center gap-2" title="Kirim pengingat agar berkas segera disahkan">
                        <i class="fa-solid fa-bell"></i>
                        <span>Ingatkan Dosen Penanggung Jawab</span>
                    </button>
                </form>
            </div>
            <?php endif; ?>
        </div>
    </div>

    <?php partial('alert'); ?>

    <!-- Metrik status dokumen -->
    <div class="tracking-metrics-strip mb-4">
        <div class="row g-0">
            <div class="col-12 col-md-4 tracking-metric-col">
                <span class="metric-label">DIAJUKAN PADA</span>
                <div class="metric-value font-mono"><?= e($doc['submitted_at']) ?></div>
            </div>
            <div class="col-12 col-md-4 tracking-metric-col">
                <span class="metric-label">DURASI DI TAHAP INI</span>
                <div class="metric-value"><?= e($doc['duration']) ?></div>
            </div>
            <div class="col-12 col-md-4 tracking-metric-col">
                <span class="metric-label">STANDAR SLA PRODI</span>
                <div class="metric-value"><?= e($doc['sla']) ?></div>
            </div>
        </div>
    </div>

    <!-- Status timeline berjenjang -->
    <div class="tracking-timeline-card mb-4">
        <div class="timeline-header mb-4">
            <h2 class="card-title-main mb-1">Status timeline</h2>
            <p class="card-subtitle-main mb-0">Alur pengesahan berjenjang tanda tangan digital civitas akademika Jurusan TIK PNJ.</p>
        </div>

        <div class="timeline-stepper-wrapper">
            <div class="timeline-capsule-track">
                <div class="timeline-capsule-fill" style="width: 78%;"></div>

                <div class="timeline-markers-row">
                    <?php foreach ($doc['steps'] as $step): 
                        $isCompleted = ($step['status'] === 'completed');
                        $isActive = ($step['status'] === 'active');
                    ?>
                        <div class="timeline-marker <?= $step['status'] ?>">
                            <div class="marker-circle">
                                <?php if ($isCompleted): ?>
                                    <i class="fa-solid fa-check"></i>
                                <?php elseif ($isActive): ?>
                                    <i class="fa-solid fa-hourglass-half"></i>
                                <?php else: ?>
                                    <span class="marker-dot"></span>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>

            <div class="timeline-labels-row mt-3">
                <?php foreach ($doc['steps'] as $step): ?>
                    <div class="timeline-label-col">
                        <h4 class="step-title mb-1"><?= e($step['name']) ?></h4>
                        <p class="step-detail mb-0"><?= e($step['note']) ?> | <?= e($step['actor']) ?></p>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>

    <!-- Catatan review dan berkas versi -->
    <div class="row g-4 tracking-bottom-row">
        <div class="col-12 col-lg-7">
            <div class="tracking-panel-card">
                <div class="panel-card-header">
                    <h3 class="panel-card-title mb-0">Catatan review &amp; riwayat revisi</h3>
                </div>

                <div class="panel-card-body p-4">
                    <div class="review-vertical-timeline">
                        <?php foreach ($doc['revisions'] as $idx => $rev): ?>
                            <div class="review-timeline-item">
                                <div class="review-timeline-line"></div>
                                <div class="review-index-badge badge-color-<?= $idx + 1 ?>">
                                    <?= $idx + 1 ?>
                                </div>

                                <div class="review-content-box">
                                    <div class="review-box-header d-flex flex-wrap align-items-center gap-2 mb-2">
                                        <span class="rev-id-pill font-mono"><?= e($rev['rev_code']) ?></span>
                                        <span class="status-badge <?= $rev['badge_class'] ?>">
                                            <?= e($rev['badge_label']) ?>
                                        </span>
                                        <span class="review-actor-text"><?= e($rev['reviewer']) ?> <?= e($rev['action']) ?></span>
                                    </div>

                                    <h4 class="review-topic-heading mb-1"><?= e($rev['title']) ?></h4>
                                    <p class="review-topic-body mb-0"><?= e($rev['comment']) ?></p>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-12 col-lg-5">
            <div class="tracking-panel-card">
                <div class="panel-card-header">
                    <h3 class="panel-card-title mb-0">Dokumen</h3>
                </div>

                <div class="panel-card-body p-0">
                    <div class="document-files-list">
                        <?php foreach ($doc['files'] as $file): ?>
                            <div class="document-file-item d-flex align-items-center justify-content-between p-3 border-bottom">
                                <div class="d-flex align-items-center gap-3">
                                    <div class="doc-icon-box" aria-hidden="true">
                                        <i class="fa-regular fa-file-lines"></i>
                                    </div>
                                    <div class="doc-file-info">
                                        <h5 class="doc-file-name mb-1" title="<?= e($file['name']) ?>">
                                             <?= e($file['name']) ?>
                                        </h5>
                                        <p class="doc-file-meta mb-0 font-mono">
                                            <?= e($file['version']) ?> | <?= e($file['size']) ?> | <?= e($file['date']) ?>
                                        </p>
                                    </div>
                                </div>
                                <a href="<?= e($file['download']) ?>" class="btn-doc-download" title="Unduh Berkas" aria-label="Unduh Berkas">
                                    <i class="fa-solid fa-arrow-down-to-line"></i>
                                </a>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
