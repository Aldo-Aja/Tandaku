<?php
$emptyTitle = $title ?? 'Belum Ada Berkas';
$emptySubtitle = $subtitle ?? '';
$emptyResetUrl = $resetUrl ?? '';
$emptyResetLabel = $resetLabel ?? 'Atur Ulang Filter';
?>
<div class="empty-state-wrapper">
    <img src="/assets/images/icon_dokumenkosong.svg" alt="" class="empty-state-doc-icon" width="35" height="43">
    <p class="empty-state-title mb-0"><?= e($emptyTitle) ?></p>
    <?php if ($emptySubtitle !== ''): ?>
        <p class="empty-state-subtitle mb-0"><?= e($emptySubtitle) ?></p>
    <?php endif; ?>
    <?php if ($emptyResetUrl !== ''): ?>
        <a href="<?= e($emptyResetUrl) ?>" class="btn-doc-filter-reset mt-3">
            <?= e($emptyResetLabel) ?>
        </a>
    <?php endif; ?>
</div>
