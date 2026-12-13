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
$prodiValue = trim((string) ($userRecord['prodi'] ?? ''));
if ($prodiValue === '') {
    $prodiValue = '-';
}
$kelasValue = trim((string) ($userRecord['kelas'] ?? ''));
if ($kelasValue === '') {
    $kelasValue = '-';
}
$entryDateRaw = trim((string) ($userRecord['tanggal_masuk'] ?? ''));
$entryTaFmt = ($entryDateRaw !== '' && preg_match('/^(\d{4})-\d{2}-\d{2}$/', $entryDateRaw, $taPrM) === 1)
    ? ($taPrM[1] . '/' . ((int) $taPrM[1] + 1))
    : '';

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
                        Perbarui nama lengkap akun Anda. Data akademik resmi dikelola oleh Administrator.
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

                <div class="account-form-group">
                    <div class="account-label-row">
                        <label for="profileProdi" class="account-form-label">Program Studi</label>
                        <span class="account-readonly-tag">
                            <i class="fa-solid fa-lock" aria-hidden="true"></i>
                            Terkunci
                        </span>
                    </div>
                    <input
                        type="text"
                        id="profileProdi"
                        class="account-form-control"
                        value="<?= e($prodiValue) ?>"
                        readonly
                        disabled
                        aria-readonly="true"
                    >
                    <div class="account-field-hint">
                        Program Studi hanya dapat diubah oleh Administrator melalui Manajemen Peran.
                    </div>
                </div>

                <?php if (!$isLecturerOrAdmin): ?>
                    <div class="account-form-group">
                        <div class="account-label-row">
                            <label for="profileKelas" class="account-form-label">Kelas</label>
                            <span class="account-readonly-tag">
                                <i class="fa-solid fa-lock" aria-hidden="true"></i>
                                Terkunci
                            </span>
                        </div>
                        <input
                            type="text"
                            id="profileKelas"
                            class="account-form-control font-mono"
                            value="<?= e($kelasValue) ?>"
                            readonly
                            disabled
                            aria-readonly="true"
                        >
                        <div class="account-field-hint">
                            <?php if ($entryTaFmt !== ''): ?>
                                Masuk TA <?= e($entryTaFmt) ?> &middot; semester dihitung otomatis setiap 6 bulan. Perubahan hanya melalui Administrator.
                            <?php else: ?>
                                Kelas hanya dapat diubah oleh Administrator melalui Manajemen Peran.
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endif; ?>

                <?php if (in_array($roleKey, ['dosen', 'mahasiswa_berpangkat'], true)):
                    $estPresets = [
                        ''       => 'Gunakan SLA Standar Prodi (3 Hari)',
                        '1'      => '± 1 Jam',
                        '3'      => '± 3 Jam',
                        '6'      => '± 6 Jam',
                        '12'     => '± 12 Jam',
                        '24'     => '± 1 Hari (24 Jam)',
                        '48'     => '± 2 Hari (48 Jam)',
                        '72'     => '± 3 Hari (72 Jam)',
                        'custom' => 'Pilihan Sendiri (Atur Manual)...',
                    ];

                    $selectedEstOption = '';
                    $customEstValue = '';
                    $customEstUnit = 'hours';

                    if (array_key_exists('signing_estimate_hours', $oldProf)) {
                        $selectedEstOption = (string) $oldProf['signing_estimate_hours'];
                        $customEstValue = (string) ($oldProf['signing_estimate_custom_value'] ?? '');
                        $customEstUnit = in_array((string) ($oldProf['signing_estimate_custom_unit'] ?? 'hours'), ['hours', 'days'], true)
                            ? (string) $oldProf['signing_estimate_custom_unit']
                            : 'hours';
                        $curEstNote = (string) ($oldProf['signing_estimate_note'] ?? '');
                    } else {
                        $curEstHours = $userRecord['signing_estimate_hours'] ?? null;
                        $curEstNote = (string) ($userRecord['signing_estimate_note'] ?? '');
                        if ($curEstHours !== null && is_numeric($curEstHours) && (float) $curEstHours > 0) {
                            $curEstFloat = round((float) $curEstHours, 2);
                            $matchedPreset = null;
                            foreach (['1', '3', '6', '12', '24', '48', '72'] as $pKey) {
                                if (abs((float) $pKey - $curEstFloat) < 0.001) {
                                    $matchedPreset = $pKey;
                                    break;
                                }
                            }
                            if ($matchedPreset !== null) {
                                $selectedEstOption = $matchedPreset;
                            } else {
                                $selectedEstOption = 'custom';
                                if ($curEstFloat >= 24.0 && abs(fmod($curEstFloat, 24.0)) < 0.001) {
                                    $customEstUnit = 'days';
                                    $customEstValue = (string) (int) round($curEstFloat / 24.0);
                                } else {
                                    $customEstUnit = 'hours';
                                    $customEstValue = rtrim(rtrim(number_format($curEstFloat, 2, '.', ''), '0'), '.');
                                }
                            }
                        }
                    }
                    $isCustomEstimate = ($selectedEstOption === 'custom');
                ?>
                    <div class="account-form-group">
                        <div class="account-label-row">
                            <label for="profileSigningEstimate" class="account-form-label">
                                Estimasi Waktu Tanda Tangan Anda
                            </label>
                        </div>
                        <select
                            id="profileSigningEstimate"
                            name="signing_estimate_hours"
                            class="account-form-control <?= !empty($profErrors['signing_estimate']) ? 'is-invalid' : '' ?>"
                            <?= !empty($profErrors['signing_estimate']) ? 'aria-invalid="true" aria-describedby="errProfileSigningEstimate"' : '' ?>
                        >
                            <?php foreach ($estPresets as $hVal => $hLabel):
                                $hValStr = (string) $hVal;
                            ?>
                                <option value="<?= e($hValStr) ?>" <?= $selectedEstOption === $hValStr ? 'selected' : '' ?>><?= e($hLabel) ?></option>
                            <?php endforeach; ?>
                        </select>

                        <div
                            id="customSigningEstimateWrap"
                            class="account-custom-estimate-row mt-2 <?= $isCustomEstimate ? '' : 'd-none' ?>"
                        >
                            <div class="account-custom-estimate-inputs">
                                <input
                                    type="number"
                                    id="profileSigningEstimateCustomValue"
                                    name="signing_estimate_custom_value"
                                    class="account-form-control <?= !empty($profErrors['signing_estimate']) ? 'is-invalid' : '' ?>"
                                    value="<?= e($customEstValue) ?>"
                                    min="<?= $customEstUnit === 'days' ? '1' : '0.5' ?>"
                                    max="<?= $customEstUnit === 'days' ? '30' : '720' ?>"
                                    step="any"
                                    placeholder="<?= $customEstUnit === 'days' ? 'Mis. 4 atau 5' : 'Mis. 2 atau 4' ?>"
                                    aria-label="Nilai estimasi waktu tanda tangan pilihan sendiri"
                                    <?= $isCustomEstimate ? 'required' : '' ?>
                                >
                                <select
                                    id="profileSigningEstimateCustomUnit"
                                    name="signing_estimate_custom_unit"
                                    class="account-form-control account-custom-estimate-unit"
                                    aria-label="Satuan waktu estimasi tanda tangan"
                                >
                                    <option value="hours" <?= $customEstUnit === 'hours' ? 'selected' : '' ?>>Jam</option>
                                    <option value="days" <?= $customEstUnit === 'days' ? 'selected' : '' ?>>Hari</option>
                                </select>
                            </div>
                            <div id="customSigningEstimatePreview" class="account-field-hint">
                                <i class="fa-regular fa-clock" aria-hidden="true"></i>
                                <span>Rentang yang diizinkan: 0,5 jam (30 menit) hingga 30 hari (720 jam).</span>
                            </div>
                        </div>

                        <?php if (!empty($profErrors['signing_estimate'])): ?>
                            <div id="errProfileSigningEstimate" class="account-field-error" role="alert">
                                <i class="fa-solid fa-circle-exclamation" aria-hidden="true"></i>
                                <span><?= e((string) $profErrors['signing_estimate']) ?></span>
                            </div>
                        <?php endif; ?>

                        <input
                            type="text"
                            id="profileSigningEstimateNote"
                            name="signing_estimate_note"
                            class="account-form-control account-estimate-note-input"
                            maxlength="120"
                            placeholder="Catatan ketersediaan (opsional, mis. TTD setiap hari kerja pukul 15.00)"
                            value="<?= e($curEstNote) ?>"
                        >
                        <div class="account-field-hint">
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

    const estSelect = document.getElementById('profileSigningEstimate');
    const customEstWrap = document.getElementById('customSigningEstimateWrap');
    const customEstVal = document.getElementById('profileSigningEstimateCustomValue');
    const customEstUnit = document.getElementById('profileSigningEstimateCustomUnit');
    const customEstPreview = document.getElementById('customSigningEstimatePreview');

    function syncCustomEstimateUI() {
        if (!estSelect || !customEstWrap || !customEstVal || !customEstUnit) {
            return;
        }
        const isCustom = estSelect.value === 'custom';
        customEstWrap.classList.toggle('d-none', !isCustom);
        customEstVal.required = isCustom;

        const isDays = customEstUnit.value === 'days';
        customEstVal.min = isDays ? '0.5' : '0.5';
        customEstVal.max = isDays ? '30' : '720';
        customEstVal.placeholder = isDays ? 'Mis. 4 atau 5' : 'Mis. 2 atau 4';

        if (!isCustom || !customEstPreview) {
            return;
        }
        const previewSpan = customEstPreview.querySelector('span');
        if (!previewSpan) {
            return;
        }
        const raw = parseFloat((customEstVal.value || '').replace(',', '.'));
        if (!Number.isFinite(raw) || raw <= 0) {
            customEstPreview.className = 'account-field-hint';
            previewSpan.textContent = 'Rentang yang diizinkan: 0,5 jam (30 menit) hingga 30 hari (720 jam).';
            return;
        }
        const totalHours = isDays ? raw * 24 : raw;
        if (totalHours < 0.5 || totalHours > 720) {
            customEstPreview.className = 'account-field-hint is-invalid';
            previewSpan.textContent = 'Di luar rentang: harus antara 0,5 jam (30 menit) hingga 30 hari (720 jam).';
            return;
        }
        customEstPreview.className = 'account-field-hint is-valid';
        let label = '';
        if (totalHours < 1) {
            label = '± < 1 Jam';
        } else if (totalHours < 24) {
            label = '± ' + Math.min(23, Math.max(1, Math.round(totalHours))) + ' Jam';
        } else {
            const daysVal = (totalHours / 24).toFixed(1).replace('.', ',');
            label = '± ' + daysVal + ' Hari';
        }
        previewSpan.textContent = 'Pratinjau ke mahasiswa: ' + label;
    }

    if (estSelect) {
        estSelect.addEventListener('change', function () {
            syncCustomEstimateUI();
            if (estSelect.value === 'custom' && customEstVal) {
                customEstVal.focus();
            }
        });
    }
    if (customEstVal) customEstVal.addEventListener('input', syncCustomEstimateUI);
    if (customEstUnit) customEstUnit.addEventListener('change', syncCustomEstimateUI);
    syncCustomEstimateUI();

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
