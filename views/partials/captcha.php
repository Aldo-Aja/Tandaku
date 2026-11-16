<?php

declare(strict_types=1);

$siteKey = \App\Helpers\Captcha::getSiteKey();
?>
<div class="recaptcha-container">
    <div class="g-recaptcha" data-sitekey="<?= e($siteKey) ?>"></div>
</div>
<script src="https://www.google.com/recaptcha/api.js" async defer></script>
