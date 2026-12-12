<?php
/**
 * Reusable badge jumlah hasil saat filter / pencarian aktif.
 *
 * Parameter:
 * - hasFilter (bool)   : tampil hanya jika filter/pencarian sedang aktif
 * - total     (int)    : total item yang cocok dengan filter
 * - unit      (string) : satuan item, default 'berkas'
 */
if (empty($hasFilter)) {
    return;
}
$totalCount = max(0, (int) ($total ?? 0));
$unitLabel = is_string($unit ?? null) && trim($unit) !== '' ? trim($unit) : 'berkas';
?>
<span class="doc-filter-result-badge" role="status" aria-live="polite">
    <i class="fa-solid fa-filter" aria-hidden="true"></i>
    <span><strong><?= $totalCount ?></strong> <?= e($unitLabel) ?> ditemukan</span>
</span>
