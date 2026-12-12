<?php
// Komponen status badge dokumen

$statusText = strtoupper(trim((string) ($status ?? 'MENUNGGU TTD')));

$badgeConfig = match ($statusText) {
    'SELESAI', 'VALID', 'SAH', 'TERVERIFIKASI' => [
        'bg'    => 'bg-status-success',
        'color' => 'text-status-success',
        'icon'  => 'fa-solid fa-circle-check',
        'label' => 'SELESAI',
    ],
    'SUDAH DITANDATANGANI' => [
        'bg'    => 'bg-status-success',
        'color' => 'text-status-success',
        'icon'  => 'fa-solid fa-circle-check',
        'label' => 'SUDAH DITANDATANGANI',
    ],
    'MENUNGGU ACC ADMIN' => [
        'bg'    => 'bg-status-warning',
        'color' => 'text-status-warning',
        'icon'  => 'fa-solid fa-user-clock',
        'label' => 'MENUNGGU ACC ADMIN',
    ],
    'PERLU REVISI' => [
        'bg'    => 'bg-status-warning',
        'color' => 'text-status-warning',
        'icon'  => 'fa-solid fa-triangle-exclamation',
        'label' => 'PERLU REVISI',
    ],
    'REVISI' => [
        'bg'    => 'bg-status-warning revision-badge-revisi',
        'color' => 'text-status-warning',
        'icon'  => 'fa-solid fa-circle-exclamation',
        'label' => 'REVISI',
    ],
    'SUDAH REVISI' => [
        'bg'    => 'bg-status-processing revision-badge-sudah',
        'color' => 'text-status-processing',
        'icon'  => 'fa-solid fa-circle-check',
        'label' => 'SUDAH REVISI',
    ],
    'DIPROSES' => [
        'bg'    => 'bg-status-processing',
        'color' => 'text-status-processing',
        'icon'  => 'fa-solid fa-arrows-rotate fa-spin-pulse',
        'label' => 'DIPROSES',
    ],
    'DISETUJUI' => [
        'bg'    => 'bg-status-processing',
        'color' => 'text-status-processing',
        'icon'  => 'fa-solid fa-circle-check',
        'label' => 'DISETUJUI',
    ],
    'TIDAK SAH', 'DITOLAK' => [
        'bg'    => 'bg-status-danger',
        'color' => 'text-status-danger',
        'icon'  => 'fa-solid fa-circle-xmark',
        'label' => 'TIDAK SAH',
    ],
    default => [ // MENUNGGU TTD
        'bg'    => 'bg-status-warning',
        'color' => 'text-status-warning',
        'icon'  => 'fa-solid fa-clock',
        'label' => 'MENUNGGU TTD',
    ],
};
?>
<span class="status-badge <?= $badgeConfig['bg'] ?> <?= $badgeConfig['color'] ?>">
    <i class="<?= $badgeConfig['icon'] ?> status-badge-icon" aria-hidden="true"></i>
    <span class="status-badge-text"><?= e($badgeConfig['label']) ?></span>
</span>
