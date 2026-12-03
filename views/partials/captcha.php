<?php

declare(strict_types=1);

$siteKey = \App\Helpers\Captcha::getSiteKey();
$version = \App\Helpers\Captcha::getVersion();
$action  = isset($captchaAction) && is_string($captchaAction) && $captchaAction !== '' ? $captchaAction : 'login';
?>
<?php if ($version === 'v3'): ?>
    <input type="hidden" name="g-recaptcha-response" id="g-recaptcha-response" value="">
    <script src="https://www.google.com/recaptcha/api.js?render=<?= e($siteKey) ?>" async defer></script>
    <script>
        (function () {
            var tokenInput = document.getElementById('g-recaptcha-response');
            if (!tokenInput || !tokenInput.form) return;
            var form = tokenInput.form;
            var isSubmitting = false;

            form.addEventListener('submit', function (e) {
                if (isSubmitting) return;
                if (typeof grecaptcha === 'undefined' || !grecaptcha.ready) {
                    return;
                }
                e.preventDefault();
                isSubmitting = true;
                grecaptcha.ready(function () {
                    grecaptcha.execute(<?= json_encode($siteKey) ?>, { action: <?= json_encode($action) ?> })
                        .then(function (token) {
                            tokenInput.value = token;
                            HTMLFormElement.prototype.submit.call(form);
                        })
                        .catch(function () {
                            isSubmitting = false;
                            HTMLFormElement.prototype.submit.call(form);
                        });
                });
            });
        })();
    </script>
<?php else: ?>
    <div class="recaptcha-container">
        <div class="g-recaptcha" data-sitekey="<?= e($siteKey) ?>"></div>
    </div>
    <script src="https://www.google.com/recaptcha/api.js" async defer></script>
<?php endif; ?>
