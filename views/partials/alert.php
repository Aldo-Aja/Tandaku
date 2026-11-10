<?php

use App\Helpers\Session;

$alerts = [
    'success' => Session::getFlash('success'),
    'danger'  => Session::getFlash('danger'),
    'warning' => Session::getFlash('warning'),
    'info'    => Session::getFlash('info'),
];

foreach ($alerts as $type => $message):
    if (!$message) continue;

    $bgClass = match ($type) {
        'success' => 'bg-success-soft text-success border-success-subtle',
        'danger'  => 'bg-danger-soft text-danger border-danger-subtle',
        'warning' => 'bg-warning-soft text-warning border-warning-subtle',
        default   => 'bg-primary-soft text-primary border-primary-subtle',
    };

    $icon = match ($type) {
        'success' => '<i class="fa-solid fa-circle-check fs-5 me-2 flex-shrink-0"></i>',
        'danger'  => '<i class="fa-solid fa-circle-xmark fs-5 me-2 flex-shrink-0"></i>',
        'warning' => '<i class="fa-solid fa-triangle-exclamation fs-5 me-2 flex-shrink-0"></i>',
        default   => '<i class="fa-solid fa-circle-info fs-5 me-2 flex-shrink-0"></i>',
    };
?>
<div class="alert custom-alert d-flex align-items-center mb-4 <?= $bgClass ?>" role="alert">
    <div class="alert-icon-wrapper"><?= $icon ?></div>
    <div class="alert-content flex-grow-1">
        <?= htmlspecialchars($message, ENT_QUOTES, 'UTF-8') ?>
    </div>
    <button type="button" class="btn-close ms-2" data-bs-dismiss="alert" aria-label="Tutup"></button>
</div>
<?php endforeach; ?>
