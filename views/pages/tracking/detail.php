<?php
use App\Helpers\Auth;
use App\Helpers\Session;

$extraStyles = array_values(array_unique(array_merge(
    is_array($extraStyles ?? null) ? $extraStyles : [],
    ['/assets/css/mahasiswa-dashboard-docs.css']
)));
$extraScripts = array_values(array_unique(array_merge(
    is_array($extraScripts ?? null) ? $extraScripts : [],
    ['/assets/js/mahasiswa-dashboard-docs.js']
)));

$currentRole = $userRole ?? Auth::role() ?? Session::get('user_role', 'mahasiswa');
$currentUser = Auth::user() ?? ['role' => $currentRole, 'email' => Session::get('user_email', '')];
$currentEmail = strtolower(trim((string) ($currentUser['email'] ?? '')));
$docOwnerEmail = strtolower(trim((string) ($doc['owner_email'] ?? '')));
$isStudent = in_array($currentRole, ['mahasiswa', 'mahasiswa_berpangkat'], true);
$canSubmitRole = in_array($currentRole, ['mahasiswa', 'mahasiswa_berpangkat', 'dosen'], true);
$isOwner = ($currentEmail !== '' && $docOwnerEmail !== '') ? ($currentEmail === $docOwnerEmail) : $isStudent;
$statusUpper = strtoupper((string) ($doc['status'] ?? ''));
$needsRevision = ($statusUpper === 'PERLU REVISI' || $statusUpper === 'REVISI');
$isFinished = ($statusUpper === 'SELESAI');
$canResubmit = $canSubmitRole && $isOwner && $needsRevision;
$canSignThisDoc = !$isOwner
    && ($currentRole === 'dosen' || ($currentRole === 'mahasiswa_berpangkat' && \App\Models\User::hasActiveSigningAuthority($currentUser)))
    && $statusUpper === 'MENUNGGU TTD'
    && !empty($doc['is_active_signer']);
$isAdminViewer = \App\Models\Document::isAdminRole((string) $currentRole);
$canDownload = !$isAdminViewer && $isOwner;
$canPreviewFile = !$isAdminViewer;

$fromParam = is_string($_GET['from'] ?? null) ? trim($_GET['from']) : '';
$defaultBackUrl = ($isAdminViewer && $fromParam === 'pemantauan') ? '/pemantauan' : '/dokumen';
$backUrl = isset($backUrl) && is_string($backUrl) && str_starts_with($backUrl, '/') && !str_starts_with($backUrl, '//')
    ? $backUrl
    : $defaultBackUrl;
$backText = ($backUrl === '/pemantauan') ? 'Kembali ke Pemantauan Berkas' : 'Semua pengajuan';

// Hitung lebar pengisian progress bar kapsul secara dinamis sesuai jumlah tahap (Figma 241:1035 & 259:5609)
$steps = is_array($doc['steps'] ?? null) ? array_values($doc['steps']) : [];
$hasFinalEndStep = false;
if (!empty($steps)) {
    $lastStepName = trim((string) ($steps[count($steps) - 1]['name'] ?? ''));
    if (strcasecmp($lastStepName, 'Selesai') !== 0) {
        $allPriorDone = true;
        foreach ($steps as $priorStep) {
            if (($priorStep['status'] ?? 'pending') !== 'completed') {
                $allPriorDone = false;
                break;
            }
        }
        $isTimelineDone = $isFinished || $allPriorDone;
        $steps[] = [
            'number'         => count($steps) + 1,
            'name'           => 'Selesai',
            'actor'          => '',
            'note'           => $isTimelineDone ? 'Disahkan' : 'Menunggu',
            'status'         => $isTimelineDone ? 'completed' : 'pending',
            'duration_label' => '',
            'estimate_basis' => '',
            'is_final'       => true,
        ];
        $hasFinalEndStep = true;
    } else {
        $steps[count($steps) - 1]['is_final'] = true;
        $hasFinalEndStep = true;
    }
}
$stepCount = max(1, count($steps));
$allCompleted = !empty($steps);
$lastReachedIdx = -1;

foreach ($steps as $idx => $stepItem) {
    $stepStatus = $stepItem['status'] ?? 'pending';
    if ($stepStatus !== 'completed') {
        $allCompleted = false;
    }
    if (in_array($stepStatus, ['completed', 'active', 'revision'], true)) {
        $lastReachedIdx = $idx;
    }
}

if ($allCompleted) {
    $fillWidthStyle = '100%';
} elseif ($lastReachedIdx >= 0) {
    if ($hasFinalEndStep && $stepCount > 1) {
        $mainColCount = $stepCount - 1;
        $totalGapPx = ($stepCount - 1) * 16;
        $fillWidthStyle = sprintf(
            'min(100%%, calc(%d * ((100%% - %dpx - 84px) / %d + 16px) + 28px))',
            $lastReachedIdx,
            $totalGapPx,
            $mainColCount
        );
    } else {
        $totalGapPx = max(0, $stepCount - 1) * 16;
        $fillWidthStyle = sprintf(
            'min(100%%, calc(%d * ((100%% - %dpx) / %d + 16px) + 40px))',
            $lastReachedIdx,
            $totalGapPx,
            $stepCount
        );
    }
} else {
    $fillWidthStyle = '0%';
}
?>
<div class="tracking-page">
    <div class="tracking-header-section mb-4">
        <div class="d-flex flex-wrap justify-content-between align-items-start gap-3">
            <div>
                <div class="mb-3">
                    <a href="<?= e($backUrl) ?>" class="back-link d-inline-flex align-items-center">
                        <i class="fa-solid fa-chevron-left me-2" aria-hidden="true"></i>
                        <span><?= e($backText) ?></span>
                    </a>
                </div>

                <div class="d-flex align-items-center gap-2 mb-2">
                    <span class="doc-id-text font-mono"><?= e($doc['id']) ?></span>
                    <?php partial('status-badge', ['status' => $doc['display_status'] ?? $doc['status']]); ?>
                </div>

                <h1 class="page-title mb-1"><?= e($doc['title']) ?></h1>
                <p class="page-subtitle mb-0"><?= e($doc['author'] ?? $doc['owner'] ?? 'Pengguna') ?> | <?= e($doc['department']) ?></p>
            </div>

            <div class="page-header-actions d-flex align-items-center flex-wrap gap-2">
                <?php if ($canResubmit): ?>
                    <a href="/revisi?id=<?= e(rawurlencode($doc['id'])) ?>" class="btn btn-action-topright">
                        <i class="fa-solid fa-arrow-up-from-bracket" aria-hidden="true"></i>
                        <span>Ajukan Ulang</span>
                    </a>
                <?php elseif ($canSignThisDoc): ?>
                    <a href="/pengesahan?id=<?= e(rawurlencode($doc['id'])) ?>" class="btn btn-action-topright">
                        <i class="fa-solid fa-signature" aria-hidden="true"></i>
                        <span>Bubuhi Tanda Tangan</span>
                    </a>
                <?php elseif ($isAdminViewer && ($statusUpper === 'MENUNGGU TTD' || $statusUpper === 'DIPROSES')): ?>
                    <form action="/pemantauan/ingatkan" method="POST" class="d-inline m-0">
                        <?= \App\Helpers\Csrf::field() ?>
                        <input type="hidden" name="doc_id" value="<?= e($doc['id']) ?>">
                        <input type="hidden" name="doc_title" value="<?= e($doc['title']) ?>">
                        <input type="hidden" name="signer_name" value="<?= e($doc['signer'] ?? 'Dosen Penanggung Jawab') ?>">
                        <button type="submit" class="btn btn-warning-soft px-3 py-2 d-inline-flex align-items-center gap-2" title="Kirim pengingat agar berkas segera disahkan">
                            <i class="fa-solid fa-bell" aria-hidden="true"></i>
                            <span>Ingatkan Dosen Penanggung Jawab</span>
                        </button>
                    </form>
                <?php elseif ($isFinished && $canDownload): ?>
                    <a href="/dokumen/pratinjau?id=<?= e(rawurlencode($doc['id'])) ?>" target="_blank" rel="noopener noreferrer" class="btn-doc-header-action">
                        <i class="fa-regular fa-eye" aria-hidden="true"></i>
                        <span>Pratinjau PDF</span>
                    </a>
                    <a href="/dokumen/unduh?id=<?= e(rawurlencode($doc['id'])) ?>" class="btn btn-action-topright">
                        <i class="fa-solid fa-download" aria-hidden="true"></i>
                        <span>Unduh Dokumen Final</span>
                    </a>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Metrik status dokumen -->
    <div class="tracking-metrics-strip mb-4">
        <div class="row g-0">
            <div class="col-4 tracking-metric-col">
                <span class="metric-label">DIAJUKAN PADA</span>
                <div class="metric-value font-mono"><?= e($doc['submitted_at']) ?></div>
            </div>
            <div class="col-4 tracking-metric-col">
                <span class="metric-label">DURASI DI TAHAP INI</span>
                <div class="metric-value"><?= e($doc['duration']) ?></div>
                <?php
                $remainingEstLabel = (string) ($doc['estimated_remaining_label'] ?? '');
                if (!$isFinished && $remainingEstLabel !== '' && $remainingEstLabel !== 'Selesai'):
                ?>
                    <div class="metric-estimate-note">
                        <i class="fa-regular fa-clock" aria-hidden="true"></i>
                        <span>Estimasi sisa: <?= e($remainingEstLabel) ?></span>
                    </div>
                <?php endif; ?>
            </div>
            <div class="col-4 tracking-metric-col">
                <span class="metric-label">STANDAR SLA PRODI</span>
                <div class="metric-value"><?= e($doc['sla']) ?></div>
            </div>
        </div>
    </div>

    <!-- Status timeline berjenjang (dinamis untuk 3, 4, atau N tahap) -->
    <div class="tracking-timeline-card mb-4">
        <div class="timeline-header mb-4">
            <h2 class="card-title-main mb-1">Linimasa Status</h2>
            <p class="card-subtitle-main mb-0">Alur pengesahan berjenjang tanda tangan digital civitas akademika Jurusan TIK PNJ.</p>
        </div>

        <div class="timeline-stepper-wrapper <?= $hasFinalEndStep ? 'has-final-end-step' : '' ?>" style="--step-count: <?= (int) $stepCount ?>; --main-step-count: <?= (int) max(1, $stepCount - 1) ?>;">
            <div class="timeline-capsule-track d-none d-md-flex" aria-hidden="true">
                <div class="timeline-capsule-fill" style="width: <?= e($fillWidthStyle) ?>;"></div>

                <div class="timeline-markers-grid">
                    <?php foreach ($steps as $step):
                        $stepState = $step['status'] ?? 'pending';
                        $isFinalSlot = !empty($step['is_final']);
                    ?>
                        <div class="timeline-marker-slot <?= $isFinalSlot ? 'is-final-step' : '' ?>">
                            <div class="timeline-marker <?= e($stepState) ?>">
                                <div class="marker-circle">
                                    <?php if ($stepState === 'completed'): ?>
                                        <i class="fa-solid fa-check"></i>
                                    <?php elseif ($stepState === 'revision'): ?>
                                        <i class="fa-solid fa-triangle-exclamation"></i>
                                    <?php else: ?>
                                        <i class="fa-solid fa-hourglass-half"></i>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>

            <div class="timeline-labels-grid mt-md-3">
                <?php foreach ($steps as $step):
                    $stepState = $step['status'] ?? 'pending';
                    $isFinalCol = !empty($step['is_final']);
                ?>
                    <div class="timeline-label-col <?= $isFinalCol ? 'is-final-step' : '' ?>">
                        <div class="timeline-mobile-indicator d-md-none <?= e($stepState) ?>" aria-hidden="true">
                            <?php if ($stepState === 'completed'): ?>
                                <i class="fa-solid fa-check"></i>
                            <?php elseif ($stepState === 'revision'): ?>
                                <i class="fa-solid fa-triangle-exclamation"></i>
                            <?php else: ?>
                                <i class="fa-solid fa-hourglass-half"></i>
                            <?php endif; ?>
                        </div>
                        <?php
                        $stepDurationLabel = (string) ($step['duration_label'] ?? '');
                        $stepEstimateBasis = (string) ($step['estimate_basis'] ?? '');
                        $stepDurationIcon = match ($stepState) {
                            'completed' => 'fa-regular fa-circle-check',
                            'revision'  => 'fa-solid fa-triangle-exclamation',
                            default     => 'fa-solid fa-hourglass-half',
                        };
                        ?>
                        <div class="timeline-label-text">
                            <h3 class="step-title mb-1"><?= e($step['name']) ?></h3>
                            <?php $stepActor = trim((string) ($step['actor'] ?? '')); ?>
                            <p class="step-detail mb-0"><?= e($step['note']) ?><?= $stepActor !== '' ? ' | ' . e($stepActor) : '' ?></p>
                            <?php if ($stepDurationLabel !== ''): ?>
                                <p class="step-duration-est is-<?= e($stepState) ?> mb-0"<?= $stepEstimateBasis !== '' ? ' title="' . e($stepEstimateBasis) . '"' : '' ?>>
                                    <i class="<?= e($stepDurationIcon) ?>" aria-hidden="true"></i>
                                    <span><?= e($stepDurationLabel) ?></span>
                                </p>
                            <?php endif; ?>
                        </div>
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
                    <h3 class="panel-card-title mb-0">Catatan tinjauan &amp; riwayat revisi</h3>
                </div>

                <div class="panel-card-body p-4">
                    <?php if (empty($doc['revisions'])): ?>
                        <div class="text-center py-4 text-muted">
                            <i class="fa-regular fa-comment-dots fs-3 d-block mb-2 text-faint" aria-hidden="true"></i>
                            <p class="mb-0 small">Belum ada catatan tinjauan atau riwayat revisi untuk dokumen ini.</p>
                        </div>
                    <?php else: ?>
                        <div class="review-vertical-timeline">
                            <?php foreach ($doc['revisions'] as $idx => $rev):
                                $badgeClassVariant = ($idx % 2 === 0) ? 'badge-color-1' : 'badge-color-2';
                            ?>
                                <div class="review-timeline-item">
                                    <div class="review-timeline-line"></div>
                                    <div class="review-index-badge <?= e($badgeClassVariant) ?>">
                                        <?= (int) ($idx + 1) ?>
                                    </div>

                                    <div class="review-content-box">
                                        <div class="review-box-header d-flex flex-wrap align-items-center gap-2 mb-2">
                                            <span class="rev-id-pill font-mono"><?= e($rev['rev_code']) ?></span>
                                            <?php partial('status-badge', ['status' => $rev['badge_label']]); ?>
                                            <span class="review-actor-text"><?= e($rev['reviewer']) ?> <?= e($rev['action']) ?></span>
                                        </div>

                                        <h4 class="review-topic-heading mb-1"><?= e($rev['title']) ?></h4>
                                        <p class="review-topic-body mb-0"><?= e($rev['comment']) ?></p>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <div class="col-12 col-lg-5" id="berkas-dokumen">
            <div class="tracking-panel-card">
                <div class="panel-card-header">
                    <h3 class="panel-card-title mb-0">Dokumen</h3>
                </div>

                <div class="panel-card-body p-0">
                    <?php if (empty($doc['files'])): ?>
                        <div class="text-center py-4 text-muted">
                            <p class="mb-0 small">Belum ada berkas versi terlampir.</p>
                        </div>
                    <?php else: ?>
                        <div class="document-files-list">
                            <?php foreach ($doc['files'] as $file):
                                $downloadUrl = $canDownload
                                    ? ('/dokumen/unduh?' . http_build_query([
                                        'id'   => $doc['id'],
                                        'file' => $file['name'],
                                    ]))
                                    : '';
                            ?>
                                <div class="document-file-item d-flex align-items-center justify-content-between p-3 border-bottom">
                                    <div class="d-flex align-items-center gap-3 min-w-0">
                                        <div class="doc-icon-box" aria-hidden="true">
                                            <i class="fa-regular fa-file-lines"></i>
                                        </div>
                                        <div class="doc-file-info min-w-0">
                                            <h4 class="doc-file-name mb-1 text-truncate" title="<?= e($file['name']) ?>">
                                                <?= e($file['name']) ?>
                                            </h4>
                                            <p class="doc-file-meta mb-0 font-mono">
                                                <?= e($file['version']) ?> | <?= e($file['size']) ?> | <?= e($file['date']) ?>
                                            </p>
                                        </div>
                                    </div>
                                    <?php
                                    $filePreviewUrl = $canPreviewFile
                                        ? ('/dokumen/pratinjau?' . http_build_query([
                                            'id'   => $doc['id'],
                                            'file' => $file['name'],
                                        ]))
                                        : '';
                                    $fileTrackingUrl = '/pelacakan/detail?id=' . rawurlencode((string) ($doc['id'] ?? ''));
                                    ?>
                                    <?php if ($canPreviewFile): ?>
                                        <div class="d-inline-flex align-items-center gap-2 flex-shrink-0">
                                            <button
                                                type="button"
                                                class="btn-table-action-preview btn-doc-preview-completed"
                                                data-doc-id="<?= e((string) ($doc['id'] ?? '')) ?>"
                                                data-doc-title="<?= e((string) ($doc['title'] ?? $file['name'])) ?>"
                                                data-doc-version="<?= e((string) ($file['version'] ?? 'v1')) ?>"
                                                data-preview-url="<?= e($filePreviewUrl) ?>"
                                                data-download-url="<?= e($downloadUrl) ?>"
                                                data-tracking-url="<?= e($fileTrackingUrl) ?>"
                                                data-can-download="<?= $canDownload ? '1' : '0' ?>"
                                                title="Pratinjau <?= e($file['name']) ?>"
                                            >
                                                <i class="fa-regular fa-eye" aria-hidden="true"></i>
                                                <span>Pratinjau</span>
                                            </button>
                                            <?php if ($canDownload): ?>
                                                <a href="<?= e($downloadUrl) ?>" class="btn-doc-download" title="Unduh <?= e($file['name']) ?>" aria-label="Unduh <?= e($file['name']) ?>">
                                                    <i class="fa-solid fa-download" aria-hidden="true"></i>
                                                </a>
                                            <?php endif; ?>
                                        </div>
                                    <?php else: ?>
                                        <span class="btn-doc-download text-muted" title="Administrator hanya dapat melihat metadata dokumen" aria-label="Pratinjau dan unduhan dinonaktifkan untuk Administrator">
                                            <i class="fa-solid fa-lock" aria-hidden="true"></i>
                                        </span>
                                    <?php endif; ?>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>

<?php partial('document-preview-modal'); ?>
<script src="/assets/vendor/pdfjs/pdf.min.js"></script>
