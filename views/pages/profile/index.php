<?php
declare(strict_types=1);

use App\Helpers\Csrf;

$extraStyles = ['/assets/css/mahasiswa-account.css'];

$userRecord = is_array($profileUser ?? null) ? $profileUser : [];
$posRecord = is_array($activePosition ?? null) ? $activePosition : null;
$profErrors = is_array($profileErrors ?? null) ? $profileErrors : [];
$passErrors = is_array($passwordErrors ?? null) ? $passwordErrors : [];
$oldProf = is_array($oldProfile ?? null) ? $oldProfile : [];

$roleKey = (string) ($userRecord['role'] ?? $userRole ?? 'mahasiswa');
$roleLabels = [
    'super_admin'          => 'Super Admin',
    'admin_prodi'          => 'Admin Prodi',
    'admin_jurusan'        => 'Admin Jurusan TIK',
    'dosen'                => 'Dosen',
    'mahasiswa_berpangkat' => 'Mahasiswa Berpangkat',
    'mahasiswa'            => 'Mahasiswa',
];
$roleLabel = $roleLabels[$roleKey] ?? 'Mahasiswa';
$isLecturerOrAdmin = in_array($roleKey, ['dosen', 'super_admin', 'admin_prodi', 'admin_jurusan'], true);

$nimNipLabel = $isLecturerOrAdmin ? 'NIP' : 'NIM';
$nimNipValue = trim((string) ($userRecord['nim_nip'] ?? ''));
if ($nimNipValue === '') {
    $nimNipValue = '-';
}

$emailValue = trim((string) ($userRecord['email'] ?? '-'));
$nameValue = array_key_exists('name', $oldProf)
    ? (string) $oldProf['name']
    : (string) ($userRecord['name'] ?? ($userName ?? ''));
$prodiValue = array_key_exists('prodi', $oldProf)
    ? (string) $oldProf['prodi']
    : (string) ($userRecord['prodi'] ?? '');

$positionText = '';
if ($posRecord !== null && !empty($posRecord['position_name'])) {
    $validUntilRaw = (string) ($posRecord['valid_until'] ?? '');
    $validUntilFmt = $validUntilRaw !== '' ? date('d-m-Y', strtotime($validUntilRaw)) : '-';
    $positionText = (string) $posRecord['position_name'] . ' (berlaku s/d ' . $validUntilFmt . ')';
}
?>
<div class="account-page">
    <header class="page-header-strip mb-4">
        <div class="account-header-row">
            <div>
                <span class="page-eyebrow">Pengaturan Profil</span>
                <h1 class="page-title mb-1">Pengaturan Profil</h1>
                <p class="page-subtitle mb-0">
                    <?= e((string) ($userRecord['name'] ?? $userName ?? 'Pengguna')) ?> | Jurusan Teknik Informatika &amp; Komputer PNJ
                </p>
            </div>

            <div class="account-role-pill" aria-label="Peran akun saat ini">
                <i class="fa-solid fa-id-badge" aria-hidden="true"></i>
                <span><?= e($roleLabel) ?></span>
                <?php if ($positionText !== ''): ?>
                    <span class="font-mono">| <?= e($positionText) ?></span>
                <?php endif; ?>
            </div>
        </div>
    </header>

    <div class="account-profile-grid">
        <!-- Kolom 1: Informasi Akun (Figma 61:3409) -->
        <section class="account-card" aria-labelledby="headingInfoAkun">
            <div class="account-card-header">
                <div class="account-card-icon" aria-hidden="true">
                    <i class="fa-solid fa-user-pen"></i>
                </div>
                <div>
                    <h2 id="headingInfoAkun" class="account-card-title">Informasi Akun</h2>
                    <p class="account-card-subtitle">
                        Perbarui nama lengkap dan program studi akun Anda.
                    </p>
                </div>
            </div>

            <form action="/profil/update" method="POST" id="profileInfoForm" novalidate>
                <?= Csrf::field() ?>

                <div class="account-form-group">
                    <div class="account-label-row">
                        <label for="profileNimNip" class="account-form-label"><?= e($nimNipLabel) ?></label>
                        <span class="account-readonly-tag">
                            <i class="fa-solid fa-lock" aria-hidden="true"></i>
                            Terkunci
                        </span>
                    </div>
                    <input
                        type="text"
                        id="profileNimNip"
                        class="account-form-control font-mono"
                        value="<?= e($nimNipValue) ?>"
                        readonly
                        disabled
                        aria-readonly="true"
                    >
                </div>

                <div class="account-form-group">
                    <div class="account-label-row">
                        <label for="profileEmail" class="account-form-label">Email Kampus</label>
                        <span class="account-readonly-tag">
                            <i class="fa-solid fa-lock" aria-hidden="true"></i>
                            Terkunci
                        </span>
                    </div>
                    <input
                        type="email"
                        id="profileEmail"
                        class="account-form-control"
                        value="<?= e($emailValue) ?>"
                        readonly
                        disabled
                        aria-readonly="true"
                    >
                </div>

                <div class="account-form-group">
                    <div class="account-label-row">
                        <label for="profileName" class="account-form-label">
                            Nama Lengkap <span class="text-danger" aria-hidden="true">*</span>
                        </label>
                    </div>
                    <input
                        type="text"
                        id="profileName"
                        name="name"
                        class="account-form-control <?= !empty($profErrors['name']) ? 'is-invalid' : '' ?>"
                        value="<?= e($nameValue) ?>"
                        placeholder="Masukkan nama lengkap sesuai data akademik"
                        maxlength="150"
                        required
                        <?= !empty($profErrors['name']) ? 'aria-invalid="true" aria-describedby="errProfileName"' : '' ?>
                    >
                    <?php if (!empty($profErrors['name'])): ?>
                        <div id="errProfileName" class="account-field-error" role="alert">
                            <i class="fa-solid fa-circle-exclamation" aria-hidden="true"></i>
                            <span><?= e((string) $profErrors['name']) ?></span>
                        </div>
                    <?php endif; ?>
                </div>

                <?php $isProdiLocked = ($roleKey === 'admin_prodi'); ?>
                <div class="account-form-group">
                    <div class="account-label-row">
                        <label for="profileProdi" class="account-form-label">
                            Program Studi<?php if (!$isProdiLocked): ?> <span class="text-danger" aria-hidden="true">*</span><?php endif; ?>
                        </label>
                        <?php if ($isProdiLocked): ?>
                            <span class="account-readonly-tag">
                                <i class="fa-solid fa-lock" aria-hidden="true"></i>
                                Terkunci
                            </span>
                        <?php endif; ?>
                    </div>
                    <?php if ($isProdiLocked): ?>
                        <input
                            type="text"
                            id="profileProdi"
                            class="account-form-control"
                            value="<?= e((string) ($userRecord['prodi'] ?? $prodiValue)) ?>"
                            readonly
                            disabled
                            aria-readonly="true"
                        >
                        <div class="form-text text-muted small mt-1">
                            Cakupan Program Studi Admin Prodi hanya dapat diubah oleh Super Admin.
                        </div>
                    <?php else: ?>
                        <input
                            type="text"
                            id="profileProdi"
                            name="prodi"
                            list="prodiSuggestions"
                            class="account-form-control <?= !empty($profErrors['prodi']) ? 'is-invalid' : '' ?>"
                            value="<?= e($prodiValue) ?>"
                            placeholder="Contoh: Teknik Informatika"
                            maxlength="120"
                            required
                            <?= !empty($profErrors['prodi']) ? 'aria-invalid="true" aria-describedby="errProfileProdi"' : '' ?>
                        >
                        <datalist id="prodiSuggestions">
                            <option value="Teknik Informatika"></option>
                            <option value="Teknik Multimedia dan Jaringan"></option>
                            <option value="Teknik Multimedia Digital"></option>
                            <option value="Teknik Komputer dan Jaringan"></option>
                            <option value="Jurusan TIK"></option>
                        </datalist>
                    <?php endif; ?>
                    <?php if (!empty($profErrors['prodi'])): ?>
                        <div id="errProfileProdi" class="account-field-error" role="alert">
                            <i class="fa-solid fa-circle-exclamation" aria-hidden="true"></i>
                            <span><?= e((string) $profErrors['prodi']) ?></span>
                        </div>
                    <?php endif; ?>
                </div>

                <?php if (in_array($roleKey, ['dosen', 'mahasiswa_berpangkat'], true)):
                    $curEstHours = $userRecord['signing_estimate_hours'] ?? null;
                    $curEstVal = ($curEstHours !== null && is_numeric($curEstHours) && (float) $curEstHours > 0)
                        ? (string) (float) $curEstHours
                        : '';
                    $curEstNote = (string) ($userRecord['signing_estimate_note'] ?? '');
                    $estPresets = [
                        ''   => 'Gunakan SLA Standar Prodi (3 Hari)',
                        '1'  => '± 1 Jam',
                        '3'  => '± 3 Jam',
                        '6'  => '± 6 Jam',
                        '12' => '± 12 Jam',
                        '24' => '± 1 Hari (24 Jam)',
                        '48' => '± 2 Hari (48 Jam)',
                        '72' => '± 3 Hari (72 Jam)',
                    ];
                ?>
                    <div class="account-form-group">
                        <label for="profileSigningEstimate" class="account-form-label">
                            Estimasi Waktu Tanda Tangan Anda
                        </label>
                        <select id="profileSigningEstimate" name="signing_estimate_hours" class="account-form-control">
                            <?php foreach ($estPresets as $hVal => $hLabel):
                                $hValStr = (string) $hVal;
                            ?>
                                <option value="<?= e($hValStr) ?>" <?= $curEstVal === $hValStr ? 'selected' : '' ?>><?= e($hLabel) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <input
                            type="text"
                            id="profileSigningEstimateNote"
                            name="signing_estimate_note"
                            class="account-form-control mt-2"
                            maxlength="120"
                            placeholder="Catatan ketersediaan (opsional, mis. TTD setiap hari kerja pukul 15.00)"
                            value="<?= e($curEstNote) ?>"
                        >
                        <div class="form-text text-muted small mt-1">
                            Estimasi ini ditampilkan langsung kepada mahasiswa saat memilih Anda sebagai penandatangan &amp; di halaman pelacakan.
                        </div>
                    </div>
                <?php endif; ?>

                <div class="account-form-footer">
                    <button type="submit" class="btn-account-primary" data-submit-loading="Menyimpan...">
                        <i class="fa-solid fa-floppy-disk" aria-hidden="true"></i>
                        <span>Simpan</span>
                    </button>
                </div>
            </form>
        </section>

        <!-- Kolom 2: Ganti Password (Figma 61:3409) -->
        <section class="account-card" aria-labelledby="headingGantiPassword">
            <div class="account-card-header">
                <div class="account-card-icon" aria-hidden="true">
                    <i class="fa-solid fa-shield-halved"></i>
                </div>
                <div>
                    <h2 id="headingGantiPassword" class="account-card-title">Ganti Kata Sandi</h2>
                    <p class="account-card-subtitle">
                        Lindungi akun Anda dengan mengganti kata sandi secara berkala (minimal 8 karakter).
                    </p>
                </div>
            </div>

            <form action="/profil/password" method="POST" id="profilePasswordForm" novalidate>
                <?= Csrf::field() ?>

                <div class="account-form-group">
                    <div class="account-label-row">
                        <label for="currentPassword" class="account-form-label">
                            Kata Sandi Lama <span class="text-danger" aria-hidden="true">*</span>
                        </label>
                    </div>
                    <div class="account-input-wrap">
                        <input
                            type="password"
                            id="currentPassword"
                            name="current_password"
                            class="account-form-control has-toggle <?= !empty($passErrors['current_password']) ? 'is-invalid' : '' ?>"
                            placeholder="Masukkan kata sandi saat ini"
                            autocomplete="current-password"
                            required
                            <?= !empty($passErrors['current_password']) ? 'aria-invalid="true" aria-describedby="errCurrentPassword"' : '' ?>
                        >
                        <button
                            type="button"
                            class="account-password-toggle"
                            data-toggle-target="currentPassword"
                            aria-label="Tampilkan Kata Sandi Lama"
                            aria-pressed="false"
                        >
                            <i class="fa-regular fa-eye" aria-hidden="true"></i>
                        </button>
                    </div>
                    <?php if (!empty($passErrors['current_password'])): ?>
                        <div id="errCurrentPassword" class="account-field-error" role="alert">
                            <i class="fa-solid fa-circle-exclamation" aria-hidden="true"></i>
                            <span><?= e((string) $passErrors['current_password']) ?></span>
                        </div>
                    <?php endif; ?>
                </div>

                <div class="account-form-group">
                    <div class="account-label-row">
                        <label for="newPassword" class="account-form-label">
                            Kata Sandi Baru <span class="text-danger" aria-hidden="true">*</span>
                        </label>
                    </div>
                    <div class="account-input-wrap">
                        <input
                            type="password"
                            id="newPassword"
                            name="new_password"
                            class="account-form-control has-toggle <?= !empty($passErrors['new_password']) ? 'is-invalid' : '' ?>"
                            placeholder="Minimal 8 karakter"
                            minlength="8"
                            maxlength="128"
                            autocomplete="new-password"
                            required
                            <?= !empty($passErrors['new_password']) ? 'aria-invalid="true" aria-describedby="errNewPassword"' : 'aria-describedby="hintNewPassword"' ?>
                        >
                        <button
                            type="button"
                            class="account-password-toggle"
                            data-toggle-target="newPassword"
                            aria-label="Tampilkan Kata Sandi Baru"
                            aria-pressed="false"
                        >
                            <i class="fa-regular fa-eye" aria-hidden="true"></i>
                        </button>
                    </div>
                    <div id="hintNewPassword" class="account-field-hint">
                        <i class="fa-solid fa-circle-info" aria-hidden="true"></i>
                        <span>Kata sandi baru wajib minimal 8 karakter.</span>
                    </div>
                    <?php if (!empty($passErrors['new_password'])): ?>
                        <div id="errNewPassword" class="account-field-error" role="alert">
                            <i class="fa-solid fa-circle-exclamation" aria-hidden="true"></i>
                            <span><?= e((string) $passErrors['new_password']) ?></span>
                        </div>
                    <?php endif; ?>
                </div>

                <div class="account-form-group">
                    <div class="account-label-row">
                        <label for="confirmPassword" class="account-form-label">
                            Verifikasi Kata Sandi Baru <span class="text-danger" aria-hidden="true">*</span>
                        </label>
                    </div>
                    <div class="account-input-wrap">
                        <input
                            type="password"
                            id="confirmPassword"
                            name="confirm_password"
                            class="account-form-control has-toggle <?= !empty($passErrors['confirm_password']) ? 'is-invalid' : '' ?>"
                            placeholder="Ulangi kata sandi baru"
                            minlength="8"
                            maxlength="128"
                            autocomplete="new-password"
                            required
                            <?= !empty($passErrors['confirm_password']) ? 'aria-invalid="true" aria-describedby="errConfirmPassword"' : 'aria-describedby="hintConfirmPassword"' ?>
                        >
                        <button
                            type="button"
                            class="account-password-toggle"
                            data-toggle-target="confirmPassword"
                            aria-label="Tampilkan Verifikasi Kata Sandi Baru"
                            aria-pressed="false"
                        >
                            <i class="fa-regular fa-eye" aria-hidden="true"></i>
                        </button>
                    </div>
                    <div id="hintConfirmPassword" class="account-field-hint">
                        <i class="fa-solid fa-check-double" aria-hidden="true"></i>
                        <span>Pastikan sama persis dengan kata sandi baru.</span>
                    </div>
                    <?php if (!empty($passErrors['confirm_password'])): ?>
                        <div id="errConfirmPassword" class="account-field-error" role="alert">
                            <i class="fa-solid fa-circle-exclamation" aria-hidden="true"></i>
                            <span><?= e((string) $passErrors['confirm_password']) ?></span>
                        </div>
                    <?php endif; ?>
                </div>

                <div class="account-form-footer">
                    <button type="submit" class="btn-account-primary" data-submit-loading="Menyimpan...">
                        <i class="fa-solid fa-key" aria-hidden="true"></i>
                        <span>Simpan</span>
                    </button>
                </div>
            </form>
        </section>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const toggleButtons = document.querySelectorAll('.account-password-toggle[data-toggle-target]');
    toggleButtons.forEach(function (btn) {
        btn.addEventListener('click', function () {
            const targetId = btn.getAttribute('data-toggle-target');
            const input = targetId ? document.getElementById(targetId) : null;
            if (!input) {
                return;
            }
            const show = input.getAttribute('type') === 'password';
            input.setAttribute('type', show ? 'text' : 'password');
            btn.setAttribute('aria-pressed', show ? 'true' : 'false');
            const icon = btn.querySelector('i');
            if (icon) {
                icon.className = show ? 'fa-regular fa-eye-slash' : 'fa-regular fa-eye';
            }
        });
    });

    const newPwd = document.getElementById('newPassword');
    const confirmPwd = document.getElementById('confirmPassword');
    const hintNew = document.getElementById('hintNewPassword');
    const hintConfirm = document.getElementById('hintConfirmPassword');

    function updatePasswordHints() {
        if (newPwd && hintNew) {
            const val = newPwd.value;
            const span = hintNew.querySelector('span');
            if (val.length === 0) {
                hintNew.className = 'account-field-hint';
                if (span) span.textContent = 'Kata sandi baru wajib minimal 8 karakter.';
            } else if (val.length >= 8) {
                hintNew.className = 'account-field-hint is-valid';
                if (span) span.textContent = 'Panjang kata sandi baru memenuhi syarat (' + val.length + ' karakter).';
            } else {
                hintNew.className = 'account-field-hint is-invalid';
                if (span) span.textContent = 'Minimal 8 karakter (' + val.length + '/8 karakter).';
            }
        }

        if (newPwd && confirmPwd && hintConfirm) {
            const cVal = confirmPwd.value;
            const span = hintConfirm.querySelector('span');
            if (cVal.length === 0) {
                hintConfirm.className = 'account-field-hint';
                if (span) span.textContent = 'Pastikan sama persis dengan kata sandi baru.';
            } else if (cVal === newPwd.value) {
                hintConfirm.className = 'account-field-hint is-valid';
                if (span) span.textContent = 'Verifikasi kata sandi baru cocok.';
            } else {
                hintConfirm.className = 'account-field-hint is-invalid';
                if (span) span.textContent = 'Verifikasi kata sandi belum cocok dengan kata sandi baru.';
            }
        }
    }

    if (newPwd) newPwd.addEventListener('input', updatePasswordHints);
    if (confirmPwd) confirmPwd.addEventListener('input', updatePasswordHints);

    document.querySelectorAll('#profileInfoForm, #profilePasswordForm').forEach(function (form) {
        form.addEventListener('submit', function () {
            const submitBtn = form.querySelector('button[type="submit"][data-submit-loading]');
            if (submitBtn && !submitBtn.disabled) {
                const label = submitBtn.querySelector('span');
                if (label) {
                    label.textContent = submitBtn.getAttribute('data-submit-loading') || 'Menyimpan...';
                }
                submitBtn.disabled = true;
            }
        });
    });
});
</script>
