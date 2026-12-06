<?php
/**
 * Komponen Reusable Kartu Metrik (KPI Pill)
 *
 * Parameter:
 * - label: string (judul metrik uppercase, mis. 'TOTAL PENGAJUAN')
 * - value: string (nilai + satuan, mis. '2 Berkas', '5 Peran', '1.5 Hari')
 * - sub: string (deskripsi bawah, mis. 'Dokumen terdaftar di sistem')
 * - icon: string (kelas Font Awesome, mis. 'fa-regular fa-folder-open')
 * - tone: string ('purple' | 'amber' | 'rose' | 'emerald')
 * - variant: string ('desktop' | 'mobile', default 'desktop')
 * - extraClass: string (opsional, kelas tambahan pada kartu)
 */

$cardLabel = (string) ($label ?? '');
$rawValue  = trim((string) ($value ?? '0'));
$cardSub   = (string) ($sub ?? '');
$cardIcon  = (string) ($icon ?? 'fa-regular fa-folder-open');
$cardTone  = (string) ($tone ?? 'purple');
$variant   = (string) ($variant ?? 'desktop');
$extraCls  = trim((string) ($extraClass ?? ''));

$toneClass = match ($cardTone) {
    'amber'   => 'is-amber',
    'rose'    => 'is-rose',
    'emerald' => 'is-emerald',
    default   => 'is-purple',
};

// Pisahkan angka utama dan satuan (mis. "2 Berkas" -> "2" & "Berkas")
$numPart = $rawValue;
$unitPart = '';
if (preg_match('/^([^\s]+)\s+(.+)$/u', $rawValue, $matches)) {
    $numPart = $matches[1];
    $unitPart = $matches[2];
}

$baseClass = ($variant === 'mobile') ? 'mob-kpi-card kpi-pill-card is-mobile' : 'kpi-pill-card';
if ($extraCls !== '') {
    $baseClass .= ' ' . $extraCls;
}
?>
<div class="<?= e($baseClass) ?> <?= e($toneClass) ?>">
    <div class="kpi-pill-top">
        <div class="kpi-pill-left">
            <span class="metric-icon-badge <?= e($toneClass) ?>"><i class="<?= e($cardIcon) ?>" aria-hidden="true"></i></span>
            <span class="kpi-pill-label"><?= e($cardLabel) ?></span>
        </div>
        <div class="kpi-pill-right">
            <span class="kpi-pill-num <?= e($toneClass) ?>"><?= e($numPart) ?></span>
            <?php if ($unitPart !== ''): ?>
                <span class="kpi-pill-unit"><?= e($unitPart) ?></span>
            <?php endif; ?>
        </div>
    </div>
    <?php if ($cardSub !== ''): ?>
        <span class="kpi-pill-sub"><?= e($cardSub) ?></span>
    <?php endif; ?>
</div>
