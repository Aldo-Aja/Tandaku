<?php

use App\Helpers\Session;

$alerts = [
    'success' => Session::getFlash('success'),
    'danger'  => Session::getFlash('danger'),
    'warning' => Session::getFlash('warning'),
    'info'    => Session::getFlash('info'),
];

$hasAnyAlert = false;
foreach ($alerts as $type => $message):
    if (!$message) continue;
    $hasAnyAlert = true;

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
<div class="alert custom-alert custom-alert-timed d-flex align-items-center mb-4 <?= $bgClass ?>" role="alert" data-auto-dismiss="10">
    <div class="alert-icon-wrapper"><?= $icon ?></div>
    <div class="alert-content flex-grow-1">
        <?= htmlspecialchars($message, ENT_QUOTES, 'UTF-8') ?>
    </div>
    <span class="alert-countdown-badge ms-2" data-alert-countdown aria-label="Menutup otomatis dalam 10 detik">10d</span>
    <button type="button" class="btn-close ms-2" data-bs-dismiss="alert" aria-label="Tutup"></button>
    <div class="alert-countdown-track" aria-hidden="true">
        <div class="alert-countdown-bar" data-alert-progress></div>
    </div>
</div>
<?php endforeach; ?>
<?php if ($hasAnyAlert): ?>
<script>
(function () {
    document.querySelectorAll('.custom-alert-timed[data-auto-dismiss]').forEach(function (alertEl) {
        if (alertEl.dataset.countdownBound === '1') return;
        alertEl.dataset.countdownBound = '1';

        var totalSeconds = Math.max(1, parseInt(alertEl.getAttribute('data-auto-dismiss') || '10', 10) || 10);
        var remaining = totalSeconds;
        var badge = alertEl.querySelector('[data-alert-countdown]');
        var bar = alertEl.querySelector('[data-alert-progress]');

        if (bar) {
            bar.style.transition = 'none';
            bar.style.width = '100%';
            requestAnimationFrame(function () {
                requestAnimationFrame(function () {
                    bar.style.transition = 'width ' + totalSeconds + 's linear';
                    bar.style.width = '0%';
                });
            });
        }

        var dismissAlert = function () {
            if (!alertEl.isConnected) return;
            alertEl.classList.add('is-dismissing');
            setTimeout(function () {
                if (alertEl.isConnected) {
                    alertEl.remove();
                }
            }, 260);
        };

        var timer = setInterval(function () {
            remaining -= 1;
            if (remaining <= 0) {
                clearInterval(timer);
                if (badge) badge.textContent = '0d';
                dismissAlert();
                return;
            }
            if (badge) {
                badge.textContent = remaining + 'd';
                badge.setAttribute('aria-label', 'Menutup otomatis dalam ' + remaining + ' detik');
            }
        }, 1000);

        var closeBtn = alertEl.querySelector('.btn-close');
        if (closeBtn) {
            closeBtn.addEventListener('click', function () {
                clearInterval(timer);
            });
        }
    });
})();
</script>
<?php endif; ?>
