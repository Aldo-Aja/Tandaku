<div class="auth-split-stage">
    <!-- Decorative Indigo & Lime Ellipses (Figma 61:2187) -->
    <div class="auth-bg-ellipse-top" aria-hidden="true"></div>
    <div class="auth-bg-ellipse-bottom" aria-hidden="true"></div>

    <div class="auth-split-inner">
        <!-- Left Indigo Hero Column -->
        <aside class="auth-hero-column" aria-label="Sorotan Keamanan Tandaku">
            <div class="auth-hero-brand">
                <img src="/assets/images/Logo_Tandaku.svg" alt="Logo Tandaku" class="auth-hero-logo">
                <span class="auth-hero-brand-name">Tandaku</span>
            </div>

            <div class="auth-hero-headline-wrap">
                <p class="auth-hero-headline mb-0">Tanda Tangan Digital</p>
                <div class="auth-hero-lime-badge">
                    <span>Tanpa ribet</span>
                </div>
                <p class="auth-hero-subcopy">
                    Pengesahan berjenjang dengan rantai hash SHA-256 dan enkripsi AES-256-GCM untuk dokumen resmi Jurusan TIK PNJ.
                </p>
            </div>

            <div class="auth-hero-card-stage">
                <!-- Tilted Document Preview Card ("Surat") -->
                <div class="auth-preview-doc-card" aria-hidden="true">
                    <div class="auth-preview-doc-header">
                        <span class="auth-preview-doc-label">Surat</span>
                        <span class="auth-preview-doc-code font-mono">DOC-2026</span>
                    </div>
                    <div class="auth-preview-doc-line is-full"></div>
                    <div class="auth-preview-doc-line is-short"></div>
                    <div class="auth-preview-doc-signbox">
                        <svg
                            class="auth-signature-svg"
                            viewBox="0 0 320 96"
                            fill="none"
                            xmlns="http://www.w3.org/2000/svg"
                            aria-hidden="true"
                        >
                            <path
                                class="auth-signature-path"
                                pathLength="100"
                                d="M36 62 C44 26, 62 18, 66 36 C70 54, 48 68, 56 64 C66 59, 82 34, 90 48 C96 58, 88 66, 98 60 C110 53, 122 24, 130 38 C136 48, 122 65, 136 58 C148 52, 160 40, 168 48 C174 54, 168 62, 180 56 C194 49, 208 26, 218 36 C226 44, 210 62, 224 56 C238 50, 254 38, 276 46"
                            />
                            <path
                                class="auth-signature-flourish"
                                pathLength="100"
                                d="M48 76 C118 68, 198 66, 278 72"
                            />
                        </svg>
                    </div>
                </div>

                <!-- Floating Card 1: Terverifikasi -->
                <div class="auth-float-card auth-float-verified">
                    <span class="auth-float-verified-icon" aria-hidden="true">
                        <i class="fa-solid fa-circle-check"></i>
                    </span>
                    <span class="auth-float-verified-text">Terverifikasi</span>
                </div>

                <!-- Floating Card 2: Aman Terenkripsi -->
                <div class="auth-float-card auth-float-encrypted">
                    <span class="auth-float-encrypted-icon" aria-hidden="true">
                        <i class="fa-solid fa-lock"></i>
                    </span>
                    <span class="auth-float-encrypted-text">Aman Terenkripsi</span>
                </div>
            </div>
        </aside>

        <!-- Right White Login Card -->
        <section class="auth-login-card" aria-label="Formulir Masuk Tandaku">
            <div class="auth-login-card-head">
                <h1 class="auth-title">Masuk ke Tandaku</h1>
                <p class="auth-subtitle">Selamat Datang di Tandaku | Jurusan TIK PNJ</p>
            </div>

            <?php partial('alert'); ?>

            <?php $hasSsoUrl = !empty($ssoUrl) && is_string($ssoUrl); ?>
            <div class="auth-sso-block">
                <?php if ($hasSsoUrl): ?>
                    <a href="<?= e($ssoUrl) ?>" class="btn-sso-auth" id="btnSsoLogin">
                        <i class="fa-solid fa-building-columns" aria-hidden="true"></i>
                        <span>Masuk Dengan SSO</span>
                    </a>
                <?php else: ?>
                    <button
                        type="button"
                        class="btn-sso-auth"
                        id="btnSsoLogin"
                        aria-controls="ssoFeedback"
                        aria-expanded="false"
                    >
                        <i class="fa-solid fa-building-columns" aria-hidden="true"></i>
                        <span>Masuk Dengan SSO</span>
                    </button>
                    <div id="ssoFeedback" class="sso-inline-feedback d-none" role="status" aria-live="polite">
                        <i class="fa-solid fa-circle-info" aria-hidden="true"></i>
                        <span>Layanan SSO Kampus PNJ belum dikonfigurasi pada lingkungan ini. Silakan masuk menggunakan Email Kampus dan Kata Sandi Anda.</span>
                    </div>
                <?php endif; ?>
            </div>

            <div class="auth-divider" role="separator" aria-label="atau">
                <span class="auth-divider-line" aria-hidden="true"></span>
                <span class="auth-divider-label">ATAU</span>
                <span class="auth-divider-line" aria-hidden="true"></span>
            </div>

            <form action="/login" method="POST" id="loginForm" novalidate>
                <?= \App\Helpers\Csrf::field() ?>

                <!-- Input email -->
                <div class="form-group-custom">
                    <label for="email" class="form-label-custom">Alamat Email Kampus</label>
                    <div class="input-field-wrapper">
                        <div class="input-icon-box" aria-hidden="true">
                            <i class="fa-solid fa-envelope"></i>
                        </div>
                        <input
                            type="email"
                            class="input-field-custom"
                            id="email"
                            name="email"
                            placeholder="Alamat Email Kampus (nama@stu.pnj.ac.id / @tik.pnj.ac.id)"
                            value="<?= e(\App\Helpers\Session::getFlash('old_email') ?? '') ?>"
                            required
                            autocomplete="email"
                            autofocus
                        >
                    </div>
                </div>

                <!-- Input password -->
                <div class="form-group-custom">
                    <label for="password" class="form-label-custom">Kata Sandi</label>
                    <div class="input-field-wrapper">
                        <div class="input-icon-box" aria-hidden="true">
                            <i class="fa-solid fa-lock"></i>
                        </div>
                        <input
                            type="password"
                            class="input-field-custom"
                            id="password"
                            name="password"
                            placeholder="Kata Sandi"
                            required
                            autocomplete="current-password"
                        >
                        <button
                            type="button"
                            class="btn-toggle-password"
                            id="togglePassword"
                            aria-label="Tampilkan kata sandi"
                            aria-pressed="false"
                        >
                            <i class="fa-solid fa-eye icon-eye" aria-hidden="true"></i>
                            <i class="fa-solid fa-eye-slash icon-eye-off d-none" aria-hidden="true"></i>
                        </button>
                    </div>
                </div>

                <?php if (!empty($captchaEnabled)): ?>
                    <div class="form-group-custom">
                        <?php partial('captcha'); ?>
                    </div>
                <?php endif; ?>

                <!-- Tombol submit -->
                <button type="submit" class="btn-submit-custom" id="submitBtn">
                    <span class="spinner-border spinner-border-sm btn-spinner d-none" role="status" aria-hidden="true"></span>
                    <span class="btn-text">Masuk Sekarang</span>
                </button>
            </form>

            <?php if (\App\Core\Env::get('APP_ENV', 'local') === 'local'):
                $quickLoginAccounts = [
                    [
                        'role'  => 'Dosen',
                        'email' => 'dosen@stu.pnj.ac.id',
                        'icon'  => 'fa-chalkboard-user',
                    ],
                    [
                        'role'  => 'Mahasiswa Berpangkat',
                        'email' => 'kahim@stu.pnj.ac.id',
                        'icon'  => 'fa-award',
                    ],
                    [
                        'role'  => 'Mahasiswa',
                        'email' => 'mahasiswa@stu.pnj.ac.id',
                        'icon'  => 'fa-user-graduate',
                    ],
                    [
                        'role'  => 'Admin',
                        'email' => 'admin@stu.pnj.ac.id',
                        'icon'  => 'fa-user-shield',
                    ],
                    [
                        'role'  => 'Admin Prodi',
                        'email' => 'admin.prodi@stu.pnj.ac.id',
                        'icon'  => 'fa-user-tie',
                    ],
                ];
            ?>
                <section class="auth-quick-login" aria-label="Masuk Cepat Akun Demo Lokal">
                    <div class="auth-quick-login-header">
                        <span class="auth-quick-login-title">Masuk Cepat (Demo Lokal)</span>
                    </div>
                    <div class="auth-quick-login-grid">
                        <?php foreach ($quickLoginAccounts as $acc): ?>
                            <button
                                type="button"
                                class="btn-quick-login"
                                data-quick-email="<?= e($acc['email']) ?>"
                                data-quick-role="<?= e($acc['role']) ?>"
                            >
                                <i class="fa-solid <?= e($acc['icon']) ?>" aria-hidden="true"></i>
                                <span><?= e($acc['role']) ?></span>
                            </button>
                        <?php endforeach; ?>
                    </div>
                    <p id="quickLoginHint" class="auth-quick-login-hint d-none" role="status" aria-live="polite"></p>
                </section>
                <script>
                document.addEventListener('DOMContentLoaded', function () {
                    const quickBtns = document.querySelectorAll('.btn-quick-login');
                    const emailEl = document.getElementById('email');
                    const passEl = document.getElementById('password');
                    const formEl = document.getElementById('loginForm');
                    const hintEl = document.getElementById('quickLoginHint');
                    const captchaBox = document.querySelector('.recaptcha-container');
                    const isMtCaptcha = <?= json_encode(\App\Helpers\Captcha::getProvider() === 'mtcaptcha') ?>;
                    const captchaEnabled = <?= json_encode(!empty($captchaEnabled)) ?>;
                    if (!quickBtns.length || !emailEl || !passEl || !formEl) return;

                    quickBtns.forEach(function (btn) {
                        btn.addEventListener('click', function () {
                            const quickEmail = btn.getAttribute('data-quick-email') || '';
                            const quickRole = btn.getAttribute('data-quick-role') || 'Pengguna';
                            emailEl.value = quickEmail;
                            passEl.value = 'password123';

                            quickBtns.forEach(function (other) { other.classList.remove('is-selected'); });
                            btn.classList.add('is-selected');

                            if (!captchaEnabled) {
                                if (typeof formEl.requestSubmit === 'function') formEl.requestSubmit();
                                else formEl.submit();
                                return;
                            }

                            const recaptchaReady = !isMtCaptcha &&
                                typeof grecaptcha !== 'undefined' &&
                                typeof grecaptcha.getResponse === 'function' &&
                                grecaptcha.getResponse() !== '';

                            if (recaptchaReady) {
                                if (hintEl) hintEl.classList.add('d-none');
                                if (captchaBox) captchaBox.classList.remove('needs-captcha');
                                if (typeof formEl.requestSubmit === 'function') formEl.requestSubmit();
                                else formEl.submit();
                                return;
                            }

                            if (hintEl) {
                                const instruction = isMtCaptcha
                                    ? 'Ketik kode verifikasi pada gambar CAPTCHA lalu klik Masuk Sekarang.'
                                    : 'Selesaikan verifikasi CAPTCHA lalu klik Masuk Sekarang.';
                                hintEl.textContent = 'Akun ' + quickRole + ' (' + quickEmail + ') telah diisi. ' + instruction;
                                hintEl.classList.remove('d-none');
                            }
                            if (captchaBox) {
                                captchaBox.classList.add('needs-captcha');
                                if (typeof captchaBox.scrollIntoView === 'function') {
                                    captchaBox.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
                                }
                            }
                        });
                    });
                });
                </script>
            <?php endif; ?>

            <script>
            document.addEventListener('DOMContentLoaded', function () {
                var loginForm = document.getElementById('loginForm');
                if (!loginForm) return;
                loginForm.addEventListener('submit', function (e) {
                    var mtInput = loginForm.querySelector('input[name="mtcaptcha-verifiedtoken"]');
                    var recaptchaBox = loginForm.querySelector('.g-recaptcha');
                    var captchaMissing = false;
                    var msg = '';
                    if (mtInput && mtInput.value.trim() === '') {
                        captchaMissing = true;
                        msg = 'Silakan selesaikan verifikasi kode CAPTCHA terlebih dahulu.';
                    } else if (recaptchaBox && typeof grecaptcha !== 'undefined' && typeof grecaptcha.getResponse === 'function' && grecaptcha.getResponse() === '') {
                        captchaMissing = true;
                        msg = 'Silakan selesaikan verifikasi "Saya bukan robot" terlebih dahulu.';
                    }
                    if (captchaMissing) {
                        e.preventDefault();
                        var errEl = document.getElementById('loginCaptchaClientErr');
                        if (!errEl) {
                            errEl = document.createElement('div');
                            errEl.id = 'loginCaptchaClientErr';
                            errEl.className = 'alert alert-danger py-2 px-3 small mt-2 mb-2';
                            errEl.setAttribute('role', 'alert');
                            var captchaAnchor = loginForm.querySelector('.captcha-wrapper, .mtcaptcha, .g-recaptcha');
                            if (captchaAnchor && captchaAnchor.parentNode) {
                                captchaAnchor.parentNode.insertBefore(errEl, captchaAnchor.nextSibling);
                            } else {
                                loginForm.prepend(errEl);
                            }
                        }
                        errEl.textContent = msg;
                        errEl.classList.remove('d-none');
                    }
                });
            });
            </script>

            <div class="auth-footer-note">
                <span>Ingin memeriksa keabsahan berkas?</span>
                <a href="/verifikasi" class="auth-footer-link ms-1">Verifikasi Dokumen Publik</a>
            </div>
        </section>
    </div>
</div>
