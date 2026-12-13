<?php
use App\Helpers\Csrf;

$currentGroup = (string) ($group ?? 'mahasiswa');
$isDosen = ($currentGroup === 'dosen');
$isAdminGroup = ($currentGroup === 'admin');
$isEditMode = !empty($isEdit) && is_array($targetUser ?? null);
$superAdminView = !empty($isSuperAdmin);
$scopedProdi = is_string($prodiScope ?? null) ? trim((string) $prodiScope) : '';
$isProdiLocked = (!$superAdminView && $scopedProdi !== '');

$values = is_array($formValues ?? null) ? $formValues : [];
$errors = is_array($formErrors ?? null) ? $formErrors : [];

$val = static fn(string $key, string $default = ''): string => (string) ($values[$key] ?? $default);
$err = static fn(string $key): string => (string) ($errors[$key] ?? '');

$idLabel = ($isDosen || $isAdminGroup) ? 'NIP' : 'NIM';
$idPlaceholder = ($isDosen || $isAdminGroup) ? 'Contoh: 197805122003121002' : 'Contoh: 2207411028';
$idExactLength = ($isDosen || $isAdminGroup) ? 18 : 10;

if ($isAdminGroup) {
    $subtitleText = 'Kelola identitas administrator, tingkat akses (Super Admin atau Admin Prodi), program studi cakupan, dan kata sandi akun.';
    $backLabel = 'Kembali ke Manajemen Peran Admin';
} elseif ($isDosen) {
    $subtitleText = 'Kelola identitas akademik, program studi, jabatan penandatangan, dan status akun dosen Jurusan TIK.';
    $backLabel = 'Kembali ke Manajemen Peran Dosen';
} else {
    $subtitleText = 'Kelola identitas akademik, program studi, kelas, peran kemahasiswaan, dan status akun mahasiswa Jurusan TIK.';
    $backLabel = 'Kembali ke Manajemen Peran Mahasiswa';
}

$defaultRoleVal = match ($currentGroup) {
    'dosen' => 'dosen',
    'admin' => 'admin_prodi',
    default => 'mahasiswa',
};
$currentRole = $val('role', $defaultRoleVal);
$showPositionFields = ($isDosen || (!$isAdminGroup && $currentRole === 'mahasiswa_berpangkat'));
?>
<div class="role-form-page">
    <!-- Header Halaman (Figma 74:7849 / 74:9633) -->
    <div class="page-header-strip mb-4">
        <div class="d-flex flex-wrap align-items-start justify-content-between gap-3">
            <div>
                <a href="<?= e($listUrl) ?>" class="role-back-link mb-2">
                    <img src="/assets/images/icon_back_chevron.svg" alt="" width="7" height="12" aria-hidden="true">
                    <span><?= e($backLabel) ?></span>
                </a>
                <h1 class="page-title mb-1"><?= e($pageHeading) ?></h1>
                <p class="page-subtitle mb-0"><?= e($subtitleText) ?></p>
            </div>
            <?php if ($isProdiLocked): ?>
                <span class="role-prodi-scope-pill">
                    <i class="fa-solid fa-lock" aria-hidden="true"></i>
                    <span>Prodi Terkunci: <?= e($scopedProdi) ?></span>
                </span>
            <?php endif; ?>
        </div>
    </div>

    <div class="role-form-card">
        <form action="<?= e($formAction) ?>" method="POST" id="managedUserForm" data-user-group="<?= e($currentGroup) ?>" data-is-edit="<?= $isEditMode ? '1' : '0' ?>" novalidate>
            <?= Csrf::field() ?>
            <?php if ($isEditMode): ?>
                <input type="hidden" name="id" value="<?= (int) $targetUser['id'] ?>">
            <?php endif; ?>

            <!-- Bagian 1: Informasi Akun -->
            <div class="role-form-section <?= ($isAdminGroup || !$showPositionFields) ? 'role-form-section-last' : '' ?>" id="accountInfoSection">
                <h2 class="role-form-section-title">1. Informasi Akun</h2>
                <p class="role-form-section-desc">Data ini digunakan pada proses autentikasi, pelacakan dokumen, dan jejak audit sistem.</p>

                <div class="role-form-grid">
                    <div class="role-form-field">
                        <label for="userNimNip" class="role-field-label">
                            <?= e($idLabel) ?> <span class="text-danger" aria-hidden="true">*</span>
                        </label>
                        <input
                            type="text"
                            name="nim_nip"
                            id="userNimNip"
                            class="form-control role-field-control font-mono <?= $err('nim_nip') !== '' ? 'is-invalid' : '' ?>"
                            value="<?= e($val('nim_nip')) ?>"
                            placeholder="<?= e($idPlaceholder) ?>"
                            inputmode="numeric"
                            pattern="\d{<?= $idExactLength ?>}"
                            minlength="<?= $idExactLength ?>"
                            maxlength="<?= $idExactLength ?>"
                            required
                            <?= $err('nim_nip') !== '' ? 'aria-invalid="true" aria-describedby="err_nim_nip"' : '' ?>
                        >
                        <?php if ($err('nim_nip') !== ''): ?>
                            <div id="err_nim_nip" class="role-field-error" role="alert"><?= e($err('nim_nip')) ?></div>
                        <?php endif; ?>
                    </div>

                    <div class="role-form-field">
                        <label for="userEmail" class="role-field-label">
                            Email Kampus <span class="text-danger" aria-hidden="true">*</span>
                        </label>
                        <input
                            type="email"
                            name="email"
                            id="userEmail"
                            class="form-control role-field-control <?= $err('email') !== '' ? 'is-invalid' : '' ?>"
                            value="<?= e($val('email')) ?>"
                            placeholder="nama@stu.pnj.ac.id"
                            pattern="[^\s@]+@stu\.pnj\.ac\.id"
                            maxlength="255"
                            required
                            <?= $err('email') !== '' ? 'aria-invalid="true" aria-describedby="err_email"' : '' ?>
                        >
                        <?php if ($err('email') !== ''): ?>
                            <div id="err_email" class="role-field-error" role="alert"><?= e($err('email')) ?></div>
                        <?php endif; ?>
                        <div class="role-field-hint <?= $err('email') !== '' ? 'd-none' : '' ?>">
                            Wajib menggunakan domain <code class="font-mono">@stu.pnj.ac.id</code> (contoh: nama@stu.pnj.ac.id).
                        </div>
                    </div>

                    <div class="role-form-field <?= $currentGroup === 'mahasiswa' ? 'role-form-field-full' : '' ?>">
                        <label for="userName" class="role-field-label">
                            Nama Lengkap <span class="text-danger" aria-hidden="true">*</span>
                        </label>
                        <input
                            type="text"
                            name="name"
                            id="userName"
                            class="form-control role-field-control <?= $err('name') !== '' ? 'is-invalid' : '' ?>"
                            value="<?= e($val('name')) ?>"
                            placeholder="<?= e($isAdminGroup ? 'Contoh: Admin Prodi Teknik Informatika' : ($isDosen ? 'Contoh: Dr. Bambang Sutrisno, M.T.' : 'Contoh: Dewi Lestari')) ?>"
                            minlength="2"
                            maxlength="150"
                            required
                            <?= $err('name') !== '' ? 'aria-invalid="true" aria-describedby="err_name"' : '' ?>
                        >
                        <?php if ($err('name') !== ''): ?>
                            <div id="err_name" class="role-field-error" role="alert"><?= e($err('name')) ?></div>
                        <?php endif; ?>
                    </div>

                    <?php if ($isProdiLocked): ?>
                        <div class="role-form-field">
                            <span class="role-field-label">Program Studi</span>
                            <div class="role-readonly-pill">
                                <i class="fa-solid fa-lock" aria-hidden="true"></i>
                                <span><?= e($scopedProdi) ?> (Ditetapkan Otomatis)</span>
                            </div>
                        </div>
                    <?php else: ?>
                        <?php
                        $prodiOptions = \App\Models\User::ALLOWED_PRODI_LIST;
                        $selectedProdi = \App\Models\User::normalizeAllowedProdi($val('prodi'));
                        $includeJurusanTikOption = ($isAdminGroup && (
                            in_array($currentRole, ['super_admin', 'admin_jurusan'], true)
                            || $selectedProdi === 'Jurusan TIK'
                        ));
                        ?>
                        <div class="role-form-field">
                            <label for="userProdi" class="role-field-label">
                                Program Studi <span class="text-danger" aria-hidden="true">*</span>
                            </label>
                            <select
                                name="prodi"
                                id="userProdi"
                                class="form-select role-field-control <?= $err('prodi') !== '' ? 'is-invalid' : '' ?>"
                                required
                                <?= $err('prodi') !== '' ? 'aria-invalid="true" aria-describedby="err_prodi"' : '' ?>
                            >
                                <option value="">-- Pilih Program Studi --</option>
                                <?php foreach ($prodiOptions as $optProdi): ?>
                                    <option value="<?= e($optProdi) ?>" <?= $selectedProdi === $optProdi ? 'selected' : '' ?>>
                                        <?= e($optProdi) ?>
                                    </option>
                                <?php endforeach; ?>
                                <?php if ($includeJurusanTikOption): ?>
                                    <option value="Jurusan TIK" <?= $selectedProdi === 'Jurusan TIK' ? 'selected' : '' ?>>
                                        Jurusan TIK (Super Admin)
                                    </option>
                                <?php endif; ?>
                            </select>
                            <?php if ($err('prodi') !== ''): ?>
                                <div id="err_prodi" class="role-field-error" role="alert"><?= e($err('prodi')) ?></div>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>

                    <?php if ($currentGroup === 'mahasiswa'):
                        $effectiveProdiForKelas = $isProdiLocked ? $scopedProdi : $val('prodi');
                        $kelasPrefixInit = \App\Models\User::classPrefixForProdi($effectiveProdiForKelas);
                        $rawKelasInit = $val('kelas');
                        $parsedKelasInit = \App\Models\User::parseStructuredKelas($rawKelasInit);
                        if ($parsedKelasInit === null && preg_match('/^([A-Z]{2,5})-([1-8])([A-F]|CCIT|MSU|LZPU)$/', strtoupper(trim($rawKelasInit)), $legacyKm) === 1) {
                            $parsedKelasInit = ['prefix' => $legacyKm[1], 'semester' => $legacyKm[2], 'group' => $legacyKm[3]];
                        }
                        $selectedKelasGroup = strtoupper($val('kelas_group'));
                        if ($selectedKelasGroup === '' && $parsedKelasInit !== null) {
                            $selectedKelasGroup = $parsedKelasInit['group'];
                        }
                        if ($kelasPrefixInit === '' && $parsedKelasInit !== null) {
                            $kelasPrefixInit = $parsedKelasInit['prefix'];
                        }
                        $rawTanggalMasuk = \App\Models\User::normalizeDateInputToIso($val('tanggal_masuk'));
                        $rawTahunMasuk = trim($val('tahun_masuk'));
                        if ($rawTahunMasuk === '' && $rawTanggalMasuk !== '') {
                            $rawTahunMasuk = substr($rawTanggalMasuk, 0, 4);
                        }
                        $selectedTahunMasuk = preg_match('/^\d{4}$/', $rawTahunMasuk) === 1 ? $rawTahunMasuk : '';
                        $effectiveEntryIso = $selectedTahunMasuk !== '' ? ($selectedTahunMasuk . '-08-18') : $rawTanggalMasuk;
                        $displayTaMasuk = $selectedTahunMasuk !== ''
                            ? ($selectedTahunMasuk . '/' . ((int) $selectedTahunMasuk + 1))
                            : '';
                        $computedSemInit = $effectiveEntryIso !== ''
                            ? (string) \App\Models\User::calculateSemesterFromEntryDate($effectiveEntryIso)
                            : ($parsedKelasInit['semester'] ?? '');
                        $composedKelasInit = ($kelasPrefixInit !== '' && $computedSemInit !== '' && $selectedKelasGroup !== '')
                            ? "{$kelasPrefixInit}-{$computedSemInit}{$selectedKelasGroup}"
                            : $rawKelasInit;
                        $currentCalYear = (int) date('Y');
                        $entryYearOptions = [];
                        for ($y = $currentCalYear; $y >= $currentCalYear - 7; $y--) {
                            $entryYearOptions[(string) $y] = $y . '/' . ($y + 1);
                        }
                        if ($selectedTahunMasuk !== '' && !isset($entryYearOptions[$selectedTahunMasuk])) {
                            $yrInt = (int) $selectedTahunMasuk;
                            $entryYearOptions[$selectedTahunMasuk] = $yrInt . '/' . ($yrInt + 1);
                            krsort($entryYearOptions, SORT_NUMERIC);
                        }
                    ?>
                        <div class="role-form-field">
                            <label for="userKelasGroup" class="role-field-label">
                                Kelas &amp; Tahun Ajaran Masuk <span class="text-danger" aria-hidden="true">*</span>
                            </label>
                            <input
                                type="hidden"
                                name="kelas"
                                id="userKelas"
                                value="<?= e($composedKelasInit) ?>"
                                data-locked-prodi="<?= e($isProdiLocked ? $scopedProdi : '') ?>"
                                data-legacy-semester="<?= e($effectiveEntryIso === '' ? ($parsedKelasInit['semester'] ?? '') : '') ?>"
                            >
                            <input
                                type="hidden"
                                name="tanggal_masuk"
                                id="userTanggalMasuk"
                                value="<?= e($effectiveEntryIso) ?>"
                            >
                            <div class="role-kelas-row">
                                <span
                                    id="kelasPrefixBadge"
                                    class="role-readonly-pill font-mono flex-shrink-0 px-3"
                                    style="min-width: 64px; justify-content: center;"
                                    title="Kode kelas otomatis mengikuti Program Studi"
                                ><?= e($kelasPrefixInit !== '' ? $kelasPrefixInit : '--') ?></span>
                                <select
                                    name="kelas_group"
                                    id="userKelasGroup"
                                    class="form-select role-field-control role-kelas-group-select <?= $err('kelas') !== '' ? 'is-invalid' : '' ?>"
                                    aria-label="Kode Kelas"
                                    required
                                    <?= $err('kelas') !== '' ? 'aria-invalid="true" aria-describedby="err_kelas"' : '' ?>
                                >
                                    <option value="">Kode Kelas</option>
                                    <?php foreach (\App\Models\User::ALLOWED_CLASS_GROUPS as $grp): ?>
                                        <option value="<?= e($grp) ?>" <?= $selectedKelasGroup === $grp ? 'selected' : '' ?>>
                                            <?= e($grp) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <select
                                    name="tahun_masuk"
                                    id="userTahunMasuk"
                                    class="form-select role-field-control role-kelas-year-select <?= $err('kelas') !== '' ? 'is-invalid' : '' ?>"
                                    aria-label="Tahun Ajaran Masuk"
                                    required
                                    <?= $err('kelas') !== '' ? 'aria-invalid="true" aria-describedby="err_kelas"' : '' ?>
                                >
                                    <option value="">Tahun Ajaran Masuk</option>
                                    <?php foreach ($entryYearOptions as $yrVal => $taLabel): ?>
                                        <option value="<?= e($yrVal) ?>" <?= $selectedTahunMasuk === (string) $yrVal ? 'selected' : '' ?>>
                                            TA <?= e($taLabel) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <?php if ($err('kelas') !== ''): ?>
                                <div id="err_kelas" class="role-field-error" role="alert"><?= e($err('kelas')) ?></div>
                            <?php endif; ?>
                            <div class="role-field-hint <?= $err('kelas') !== '' ? 'd-none' : '' ?>" id="kelasPreviewHint">
                                <?php if ($composedKelasInit !== '' && $kelasPrefixInit !== '' && $computedSemInit !== '' && $selectedKelasGroup !== '' && $displayTaMasuk !== ''): ?>
                                    Kelas otomatis: <code class="font-mono"><?= e($composedKelasInit) ?></code> (Semester <?= e($computedSemInit) ?> &middot; Masuk TA <?= e($displayTaMasuk) ?>, dihitung tiap 6 bulan)
                                <?php elseif ($composedKelasInit !== '' && $kelasPrefixInit !== '' && $computedSemInit !== '' && $selectedKelasGroup !== ''): ?>
                                    Kelas saat ini: <code class="font-mono"><?= e($composedKelasInit) ?></code> &mdash; pilih Tahun Ajaran Masuk agar semester otomatis dihitung tiap 6 bulan.
                                <?php else: ?>
                                    Pilih Kode Kelas (A&ndash;F, CCIT, MSU, LZPU) dan Tahun Ajaran Masuk; semester otomatis dihitung per 6 bulan (mis. TI-3A / TI-3CCIT).
                                <?php endif; ?>
                            </div>
                        </div>

                        <div class="role-form-field">
                            <label for="userRoleSelect" class="role-field-label">
                                Peran Pengguna <span class="text-danger" aria-hidden="true">*</span>
                            </label>
                            <select
                                name="role"
                                id="userRoleSelect"
                                class="form-select role-field-control <?= $err('role') !== '' ? 'is-invalid' : '' ?>"
                                required
                                <?= $err('role') !== '' ? 'aria-invalid="true" aria-describedby="err_role"' : '' ?>
                            >
                                <option value="mahasiswa" <?= $currentRole === 'mahasiswa' ? 'selected' : '' ?>>
                                    Mahasiswa (Pengaju Biasa)
                                </option>
                                <option value="mahasiswa_berpangkat" <?= $currentRole === 'mahasiswa_berpangkat' ? 'selected' : '' ?>>
                                    Mahasiswa Berpangkat (Jabatan Organisasi)
                                </option>
                            </select>
                            <?php if ($err('role') !== ''): ?>
                                <div id="err_role" class="role-field-error" role="alert"><?= e($err('role')) ?></div>
                            <?php endif; ?>
                        </div>
                    <?php elseif ($isAdminGroup): ?>
                        <div class="role-form-field">
                            <label for="userAdminRoleSelect" class="role-field-label">
                                Tingkat Administrator <span class="text-danger" aria-hidden="true">*</span>
                            </label>
                            <select
                                name="role"
                                id="userAdminRoleSelect"
                                class="form-select role-field-control <?= $err('role') !== '' ? 'is-invalid' : '' ?>"
                                required
                                <?= $err('role') !== '' ? 'aria-invalid="true" aria-describedby="err_role"' : '' ?>
                            >
                                <option value="admin_prodi" <?= $currentRole === 'admin_prodi' ? 'selected' : '' ?>>
                                    Admin Prodi (Cakupan 1 Program Studi)
                                </option>
                                <option value="super_admin" <?= in_array($currentRole, ['super_admin', 'admin_jurusan'], true) ? 'selected' : '' ?>>
                                    Super Admin (Seluruh Jurusan TIK)
                                </option>
                            </select>
                            <?php if ($err('role') !== ''): ?>
                                <div id="err_role" class="role-field-error" role="alert"><?= e($err('role')) ?></div>
                            <?php endif; ?>
                        </div>
                    <?php else: ?>
                        <div class="role-form-field">
                            <span class="role-field-label">Peran Sistem</span>
                            <div class="role-readonly-pill">
                                <i class="fa-solid fa-user-tie" aria-hidden="true"></i>
                                <span>Dosen (Peninjau &amp; Penandatangan)</span>
                            </div>
                        </div>
                    <?php endif; ?>

                    <div class="role-form-field">
                        <label for="userStatus" class="role-field-label">
                            Status Akun <span class="text-danger" aria-hidden="true">*</span>
                        </label>
                        <select
                            name="status"
                            id="userStatus"
                            class="form-select role-field-control <?= $err('status') !== '' ? 'is-invalid' : '' ?>"
                            required
                        >
                            <option value="active" <?= $val('status', 'active') === 'active' ? 'selected' : '' ?>>Aktif</option>
                            <option value="inactive" <?= $val('status', 'active') === 'inactive' ? 'selected' : '' ?>>Nonaktif</option>
                        </select>
                        <?php if ($err('status') !== ''): ?>
                            <div id="err_status" class="role-field-error" role="alert"><?= e($err('status')) ?></div>
                        <?php endif; ?>
                    </div>

                    <div class="role-form-field">
                        <label for="userPassword" class="role-field-label">
                            Kata Sandi
                            <?php if (!$isEditMode): ?>
                                <span class="text-danger" aria-hidden="true">*</span>
                            <?php endif; ?>
                        </label>
                        <div class="input-group">
                            <input
                                type="password"
                                name="password"
                                id="userPassword"
                                class="form-control role-field-control <?= $err('password') !== '' ? 'is-invalid' : '' ?>"
                                placeholder="<?= $isEditMode ? 'Kosongkan jika tidak mengubah kata sandi' : 'Minimal 8 karakter' ?>"
                                autocomplete="new-password"
                                minlength="8"
                                maxlength="128"
                                <?= !$isEditMode ? 'required' : '' ?>
                                <?= $err('password') !== '' ? 'aria-invalid="true" aria-describedby="err_password"' : '' ?>
                            >
                            <button
                                type="button"
                                class="btn btn-outline-secondary role-toggle-secret"
                                data-target="userPassword"
                                aria-label="Tampilkan atau sembunyikan kata sandi"
                            >
                                <i class="fa-regular fa-eye" aria-hidden="true"></i>
                            </button>
                        </div>
                        <?php if ($err('password') !== ''): ?>
                            <div id="err_password" class="role-field-error" role="alert"><?= e($err('password')) ?></div>
                        <?php endif; ?>
                        <div class="role-field-hint <?= $err('password') !== '' ? 'd-none' : '' ?>">
                            <?= $isEditMode ? 'Biarkan kosong untuk mempertahankan kata sandi saat ini (minimal 8 karakter jika diisi).' : 'Wajib diisi minimal 8 karakter.' ?>
                        </div>
                    </div>

                    <div class="role-form-field">
                        <label for="userPasswordConfirm" class="role-field-label">
                            Verifikasi Kata Sandi
                            <?php if (!$isEditMode): ?>
                                <span class="text-danger" aria-hidden="true">*</span>
                            <?php endif; ?>
                        </label>
                        <div class="input-group">
                            <input
                                type="password"
                                name="password_confirmation"
                                id="userPasswordConfirm"
                                class="form-control role-field-control <?= $err('password_confirmation') !== '' ? 'is-invalid' : '' ?>"
                                placeholder="<?= $isEditMode ? 'Ulangi kata sandi baru jika mengganti kata sandi' : 'Ulangi kata sandi' ?>"
                                autocomplete="new-password"
                                minlength="8"
                                maxlength="128"
                                <?= !$isEditMode ? 'required' : '' ?>
                                <?= $err('password_confirmation') !== '' ? 'aria-invalid="true" aria-describedby="err_password_confirmation"' : '' ?>
                            >
                            <button
                                type="button"
                                class="btn btn-outline-secondary role-toggle-secret"
                                data-target="userPasswordConfirm"
                                aria-label="Tampilkan atau sembunyikan verifikasi kata sandi"
                            >
                                <i class="fa-regular fa-eye" aria-hidden="true"></i>
                            </button>
                        </div>
                        <?php if ($err('password_confirmation') !== ''): ?>
                            <div id="err_password_confirmation" class="role-field-error" role="alert"><?= e($err('password_confirmation')) ?></div>
                        <?php endif; ?>
                        <div class="role-field-hint <?= $err('password_confirmation') !== '' ? 'd-none' : '' ?>" id="rolePasswordMatchHint">
                            Pastikan verifikasi kata sandi sama persis dengan kata sandi.
                        </div>
                    </div>
                </div>
            </div>

            <?php if (!$isAdminGroup): ?>
                <!-- Bagian 2: Jabatan & Masa Berlaku -->
                <div class="role-form-section <?= $showPositionFields ? '' : 'd-none' ?>" id="positionFieldsSection">
                    <h2 class="role-form-section-title">
                        2. <?= e($isDosen ? 'Jabatan Struktural / Penandatangan' : 'Jabatan Organisasi Kemahasiswaan') ?>
                    </h2>
                    <p class="role-form-section-desc">
                        <?php if ($isDosen): ?>
                            Opsional. Pilih jabatan dosen untuk memetakan tahap tanda tangan berjenjang (Ketua Jurusan, Sekretaris Jurusan, Admin Jurusan, Kepala Program Studi, Admin, atau Dosen Biasa).
                        <?php else: ?>
                            Wajib diisi untuk Mahasiswa Berpangkat. Wewenang tanda tangan kemahasiswaan aktif selama tanggal berlaku masih berjalan.
                        <?php endif; ?>
                    </p>

                    <div class="role-form-grid">
                        <div class="role-form-field role-form-field-full">
                            <label for="positionName" class="role-field-label">
                                Nama Jabatan
                                <?php if (!$isDosen): ?>
                                    <span class="text-danger" id="positionRequiredStar" aria-hidden="true">*</span>
                                <?php endif; ?>
                            </label>
                            <?php if ($isDosen):
                                $rawDosenPos = trim($val('position_name'));
                                $normalizedDosenPos = \App\Models\User::normalizeAllowedDosenPosition($rawDosenPos);
                                $isPresetDosenPos = ($normalizedDosenPos !== '' && in_array($normalizedDosenPos, \App\Models\User::ALLOWED_DOSEN_POSITIONS, true));
                                $isCustomDosenPos = ($rawDosenPos !== '' && !$isPresetDosenPos);
                                $selectDosenVal = $isCustomDosenPos ? '__custom__' : ($isPresetDosenPos ? $normalizedDosenPos : '');
                                $resolvedDosenVal = $isCustomDosenPos ? $rawDosenPos : ($isPresetDosenPos ? $normalizedDosenPos : '');
                            ?>
                                <input
                                    type="hidden"
                                    name="position_name"
                                    id="positionName"
                                    value="<?= e($resolvedDosenVal) ?>"
                                >
                                <select
                                    id="dosenPositionSelect"
                                    class="form-select role-field-control <?= $err('position_name') !== '' ? 'is-invalid' : '' ?>"
                                    <?= $err('position_name') !== '' ? 'aria-invalid="true" aria-describedby="err_position_name"' : '' ?>
                                >
                                    <option value="">-- Pilih Jabatan Dosen --</option>
                                    <?php foreach (\App\Models\User::ALLOWED_DOSEN_POSITIONS as $optPos): ?>
                                        <option value="<?= e($optPos) ?>" <?= $selectDosenVal === $optPos ? 'selected' : '' ?>>
                                            <?= e($optPos) ?>
                                        </option>
                                    <?php endforeach; ?>
                                    <option value="__custom__" <?= $isCustomDosenPos ? 'selected' : '' ?>>
                                        Lainnya (Ketik Sendiri)...
                                    </option>
                                </select>
                                <input
                                    type="text"
                                    name="position_name_custom"
                                    id="dosenPositionCustomInput"
                                    class="form-control role-field-control mt-2 <?= $isCustomDosenPos ? '' : 'd-none' ?> <?= $err('position_name') !== '' ? 'is-invalid' : '' ?>"
                                    value="<?= e($isCustomDosenPos ? $rawDosenPos : '') ?>"
                                    placeholder="Ketik nama jabatan dosen (mis. Kepala Lab Jaringan)"
                                    minlength="2"
                                    maxlength="255"
                                    aria-label="Nama jabatan dosen lainnya"
                                >
                            <?php else: ?>
                                <input
                                    type="text"
                                    name="position_name"
                                    id="positionName"
                                    class="form-control role-field-control <?= $err('position_name') !== '' ? 'is-invalid' : '' ?>"
                                    value="<?= e($val('position_name')) ?>"
                                    placeholder="Contoh: Ketua Himpunan Mahasiswa TIK"
                                    minlength="2"
                                    maxlength="255"
                                    <?= ($currentRole === 'mahasiswa_berpangkat') ? 'required' : '' ?>
                                    <?= $err('position_name') !== '' ? 'aria-invalid="true" aria-describedby="err_position_name"' : '' ?>
                                >
                            <?php endif; ?>
                            <?php if ($err('position_name') !== ''): ?>
                                <div id="err_position_name" class="role-field-error" role="alert"><?= e($err('position_name')) ?></div>
                            <?php endif; ?>
                        </div>

                        <?php
                        $rawValidFrom = $val('valid_from', date('Y-m-d'));
                        $displayValidFrom = preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $rawValidFrom, $vfMatch)
                            ? ($vfMatch[3] . '-' . $vfMatch[2] . '-' . $vfMatch[1])
                            : 'dd/mm/yyyy';
                        $rawValidUntil = $val('valid_until', date('Y-m-d', strtotime('+1 year')));
                        $displayValidUntil = preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $rawValidUntil, $vuMatch)
                            ? ($vuMatch[3] . '-' . $vuMatch[2] . '-' . $vuMatch[1])
                            : 'dd/mm/yyyy';
                        ?>
                        <div class="role-form-field">
                            <span id="validFromLabel" class="role-field-label">Berlaku Dari</span>
                            <div class="admin-dp" data-admin-datepicker data-placeholder="dd/mm/yyyy">
                                <input
                                    type="hidden"
                                    name="valid_from"
                                    id="validFrom"
                                    class="<?= $err('valid_from') !== '' ? 'is-invalid' : '' ?>"
                                    value="<?= e($rawValidFrom) ?>"
                                    data-admin-dp-value
                                >
                                <button
                                    type="button"
                                    class="admin-dp-trigger<?= $rawValidFrom !== '' ? ' has-value' : '' ?>"
                                    data-admin-dp-trigger
                                    aria-labelledby="validFromLabel"
                                    aria-expanded="false"
                                    aria-haspopup="dialog"
                                >
                                    <span data-admin-dp-label><?= e($displayValidFrom) ?></span>
                                    <i class="fa-regular fa-calendar admin-dp-icon" aria-hidden="true"></i>
                                </button>
                                <div class="admin-dp-popover" data-admin-dp-popover role="dialog" aria-label="Pilih tanggal mulai berlaku" hidden></div>
                            </div>
                            <?php if ($err('valid_from') !== ''): ?>
                                <div id="err_valid_from" class="role-field-error" role="alert"><?= e($err('valid_from')) ?></div>
                            <?php endif; ?>
                        </div>

                        <div class="role-form-field">
                            <span id="validUntilLabel" class="role-field-label">Berlaku Sampai</span>
                            <div class="admin-dp" data-admin-datepicker data-placeholder="dd/mm/yyyy">
                                <input
                                    type="hidden"
                                    name="valid_until"
                                    id="validUntil"
                                    class="<?= $err('valid_until') !== '' ? 'is-invalid' : '' ?>"
                                    value="<?= e($rawValidUntil) ?>"
                                    data-admin-dp-value
                                >
                                <button
                                    type="button"
                                    class="admin-dp-trigger<?= $rawValidUntil !== '' ? ' has-value' : '' ?>"
                                    data-admin-dp-trigger
                                    aria-labelledby="validUntilLabel"
                                    aria-expanded="false"
                                    aria-haspopup="dialog"
                                >
                                    <span data-admin-dp-label><?= e($displayValidUntil) ?></span>
                                    <i class="fa-regular fa-calendar admin-dp-icon" aria-hidden="true"></i>
                                </button>
                                <div class="admin-dp-popover" data-admin-dp-popover role="dialog" aria-label="Pilih tanggal berlaku sampai" hidden></div>
                            </div>
                            <?php if ($err('valid_until') !== ''): ?>
                                <div id="err_valid_until" class="role-field-error" role="alert"><?= e($err('valid_until')) ?></div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>

                <?php if (!$isDosen && $isEditMode && ($targetUser['role'] ?? '') === 'mahasiswa_berpangkat'): ?>
                    <div class="role-form-notice <?= $currentRole === 'mahasiswa' ? '' : 'd-none' ?>" id="downgradePositionNotice">
                        <i class="fa-solid fa-circle-info me-2" aria-hidden="true"></i>
                        <span>Mengubah peran kembali ke <strong>Mahasiswa</strong> akan menonaktifkan masa berlaku jabatan organisasi yang sedang aktif.</span>
                    </div>
                <?php endif; ?>

                <!-- Bagian 3: PIN Otorisasi TTD (hanya untuk Dosen & Mahasiswa Berpangkat) -->
                <div class="role-form-section role-form-section-last <?= $showPositionFields ? '' : 'd-none' ?>" id="pinFieldsSection">
                    <h2 class="role-form-section-title"><span id="pinSectionNumber">3</span>. Otorisasi PIN Tanda Tangan</h2>
                    <p class="role-form-section-desc">
                        <?php if ($isDosen): ?>
                            PIN disimpan menggunakan hashing aman dan tidak pernah ditampilkan kembali.
                        <?php else: ?>
                            Khusus Mahasiswa Berpangkat. PIN disimpan menggunakan hashing aman dan tidak pernah ditampilkan kembali.
                        <?php endif; ?>
                    </p>

                    <?php if (!$isDosen): ?>
                        <div class="role-form-notice mb-3" id="berpangkatDefaultPinNotice">
                            <i class="fa-solid fa-circle-info me-2" aria-hidden="true"></i>
                            <div>
                                <span><strong>PIN Default Mahasiswa Berpangkat:</strong> Jika kolom PIN dikosongkan, sistem otomatis menetapkan PIN default dari <strong>6 digit tengah NIM</strong> — contoh: NIM <code class="font-mono">2507411090</code> menjadi PIN <code class="font-mono">741109</code>.</span>
                                <div class="mt-1 d-none" id="nimDefaultPinPreview"></div>
                            </div>
                        </div>
                    <?php endif; ?>

                    <div class="role-form-grid">
                        <div class="role-form-field">
                            <label for="userPin" class="role-field-label">
                                PIN Otorisasi TTD (6-Digit, Opsional)
                            </label>
                            <input
                                type="password"
                                name="pin"
                                id="userPin"
                                class="form-control role-field-control font-mono <?= $err('pin') !== '' ? 'is-invalid' : '' ?>"
                                inputmode="numeric"
                                pattern="\d{6}"
                                maxlength="6"
                                autocomplete="new-password"
                                placeholder="<?= !empty($values['has_pin']) ? 'Kosongkan jika tidak mengubah PIN' : ($isDosen ? '6 digit angka (opsional)' : 'Kosongkan untuk PIN default dari tengah NIM') ?>"
                                <?= $err('pin') !== '' ? 'aria-invalid="true" aria-describedby="err_pin"' : '' ?>
                            >
                            <?php if ($err('pin') !== ''): ?>
                                <div id="err_pin" class="role-field-error" role="alert"><?= e($err('pin')) ?></div>
                            <?php endif; ?>
                            <div class="role-field-hint <?= $err('pin') !== '' ? 'd-none' : '' ?>">
                                <?php if (!empty($values['has_pin'])): ?>
                                    PIN telah terdaftar. Isi 6 digit angka hanya jika ingin mengganti PIN.
                                <?php elseif ($isDosen): ?>
                                    Opsional. Digunakan untuk otorisasi tanda tangan 6-digit.
                                <?php else: ?>
                                    Opsional. Kosongkan untuk otomatis memakai 6 digit tengah NIM (contoh: 2507411090 &rarr; 741109).
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>
            <?php endif; ?>

            <div class="role-form-footer">
                <a href="<?= e($listUrl) ?>" class="btn-role-cancel">Batal</a>
                <button type="submit" class="btn-role-primary">
                    <i class="fa-solid fa-check" aria-hidden="true"></i>
                    <span>Simpan</span>
                </button>
            </div>
        </form>
    </div>
</div>
