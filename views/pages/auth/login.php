<div class="auth-card">
    <div class="auth-card-body">
        <div class="auth-brand">
            <img src="/assets/images/Logo_Tandaku.svg" alt="Logo Tandaku" class="auth-brand-logo">
            <h1 class="auth-brand-name">Tandaku</h1>
        </div>

        <h2 class="auth-title">Masuk Ke Tandaku</h2>
        <p class="auth-subtitle">Sistem Pengesahan &amp; Tanda Tangan Digital Jurusan TIK Politeknik Negeri Jakarta</p>

        <?php partial('alert'); ?>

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
                        placeholder="nama@stu.pnj.ac.id" 
                        value="<?= e(\App\Helpers\Session::getFlash('old_email') ?? '') ?>"
                        required 
                        autocomplete="email"
                        autofocus
                    >
                </div>
            </div>

            <!-- Input password -->
            <div class="form-group-custom">
                <label for="password" class="form-label-custom">Kata sandi</label>
                <div class="input-field-wrapper">
                    <div class="input-icon-box" aria-hidden="true">
                        <i class="fa-solid fa-lock"></i>
                    </div>
                    <input 
                        type="password" 
                        class="input-field-custom" 
                        id="password" 
                        name="password" 
                        placeholder="Masukkan kata sandi Anda" 
                        required 
                        autocomplete="current-password"
                    >
                    <button type="button" class="btn-toggle-password" id="togglePassword" aria-label="Tampilkan kata sandi">
                        <i class="fa-solid fa-eye icon-eye"></i>
                        <i class="fa-solid fa-eye-slash icon-eye-off d-none"></i>
                    </button>
                </div>
            </div>

            <!-- Dummy reCAPTCHA Verifikasi -->
            <?php partial('captcha'); ?>

            <!-- Tombol submit -->
            <button type="submit" class="btn-submit-custom" id="submitBtn">
                <span class="spinner-border spinner-border-sm btn-spinner d-none" role="status" aria-hidden="true"></span>
                <span class="btn-text">Masuk Sekarang</span>
                <i class="fa-solid fa-arrow-right ms-1"></i>
            </button>
        </form>

        <div class="auth-footer-note">
            <span>Ingin memeriksa keabsahan berkas?</span>
            <a href="/verifikasi" class="auth-footer-link ms-1">Verifikasi Dokumen Publik</a>
        </div>
    </div>

    <!-- Ilustrasi login -->
    <div class="auth-illustration-container" aria-hidden="true">
        <img 
            src="/assets/images/LoginImage.png" 
            alt="Ilustrasi Tandaku" 
            class="auth-illustration-image"
        >
    </div>
</div>
