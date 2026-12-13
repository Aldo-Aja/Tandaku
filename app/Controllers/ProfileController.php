<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Helpers\Auth;
use App\Helpers\Csrf;
use App\Helpers\Session;
use App\Models\User;

class ProfileController extends Controller
{
    private const SESSION_PROFILE_ERRORS = '_profile_form_errors';
    private const SESSION_PROFILE_OLD = '_profile_old_input';
    private const SESSION_PASSWORD_ERRORS = '_password_form_errors';

    /**
     * Halaman Pengaturan Profil (Informasi Akun & Ganti Password).
     */
    public function index(): void
    {
        Auth::requireAuth();

        $user = Auth::user();
        if ($user === null) {
            $this->redirect('/login');
            return;
        }

        $userId = (int) ($user['id'] ?? 0);
        $userName = (string) ($user['name'] ?? 'Pengguna');
        $userRole = (string) ($user['role'] ?? 'mahasiswa');
        $activePosition = $userId > 0 ? User::getActivePosition($userId) : null;

        $profileErrors = Session::get(self::SESSION_PROFILE_ERRORS, []);
        $oldProfile = Session::get(self::SESSION_PROFILE_OLD, []);
        $passwordErrors = Session::get(self::SESSION_PASSWORD_ERRORS, []);

        Session::remove(self::SESSION_PROFILE_ERRORS);
        Session::remove(self::SESSION_PROFILE_OLD);
        Session::remove(self::SESSION_PASSWORD_ERRORS);

        if (!is_array($profileErrors)) {
            $profileErrors = [];
        }
        if (!is_array($oldProfile)) {
            $oldProfile = [];
        }
        if (!is_array($passwordErrors)) {
            $passwordErrors = [];
        }

        $this->render('profile/index', [
            'pageTitle'      => 'Pengaturan Profil - Tandaku',
            'activeMenu'     => 'profil',
            'searchAction'   => '/dokumen',
            'userName'       => $userName,
            'userRole'       => $userRole,
            'profileUser'    => $user,
            'activePosition' => $activePosition,
            'profileErrors'  => $profileErrors,
            'oldProfile'     => $oldProfile,
            'passwordErrors' => $passwordErrors,
            'extraStyles'    => ['/assets/css/mahasiswa-account.css'],
        ], 'main');
    }

    /**
     * Proses pembaruan Informasi Akun (POST /profil/update).
     * Hanya mengizinkan pembaruan name dan prodi; role, nim_nip, email, dan jabatan diabaikan.
     */
    public function updateProfile(): void
    {
        Auth::requireAuth();

        $user = Auth::user();
        if ($user === null) {
            $this->redirect('/login');
            return;
        }

        $csrfToken = $this->scalarInput($_POST, '_csrf_token');
        if (!Csrf::validate($csrfToken)) {
            Session::setFlash('danger', 'Sesi formulir kedaluwarsa. Silakan muat ulang halaman dan coba lagi.');
            $this->redirect('/profil');
            return;
        }

        $name = $this->scalarInput($_POST, 'name');
        // Program Studi selalu terkunci di halaman /profil (hanya diubah Administrator via /peran)
        $prodi = (string) ($user['prodi'] ?? '');

        $roleLower = strtolower(trim((string) ($user['role'] ?? '')));
        $canSetEstimate = in_array($roleLower, ['dosen', 'mahasiswa_berpangkat'], true)
            && array_key_exists('signing_estimate_hours', $_POST);

        $rawEstSelect = $canSetEstimate ? $this->scalarInput($_POST, 'signing_estimate_hours') : '';
        $rawCustomVal = $canSetEstimate ? $this->scalarInput($_POST, 'signing_estimate_custom_value') : '';
        $rawCustomUnit = $canSetEstimate ? $this->scalarInput($_POST, 'signing_estimate_custom_unit') : 'hours';
        if (!in_array($rawCustomUnit, ['hours', 'days'], true)) {
            $rawCustomUnit = 'hours';
        }
        $estNote = $canSetEstimate ? $this->scalarInput($_POST, 'signing_estimate_note') : '';

        $estHours = null;
        $estimateError = '';

        if ($canSetEstimate) {
            if ($rawEstSelect === '') {
                $estHours = null;
            } elseif ($rawEstSelect === 'custom') {
                $normalizedCustom = str_replace(',', '.', $rawCustomVal);
                if ($normalizedCustom === '' || !is_numeric($normalizedCustom)) {
                    $estimateError = 'Masukkan angka estimasi waktu tanda tangan pilihan sendiri yang valid.';
                } else {
                    $numVal = (float) $normalizedCustom;
                    $computedHours = $rawCustomUnit === 'days' ? ($numVal * 24.0) : $numVal;
                    if (!is_finite($computedHours) || $computedHours < 0.5 || $computedHours > 720.0) {
                        $estimateError = 'Estimasi waktu tanda tangan pilihan sendiri harus antara 0,5 jam (30 menit) hingga 720 jam (30 hari).';
                    } else {
                        $estHours = round($computedHours, 2);
                    }
                }
            } elseif (is_numeric($rawEstSelect)) {
                $presetHours = (float) $rawEstSelect;
                if (!is_finite($presetHours) || $presetHours < 0.5 || $presetHours > 720.0) {
                    $estimateError = 'Pilihan estimasi waktu tanda tangan tidak valid.';
                } else {
                    $estHours = round($presetHours, 2);
                }
            } else {
                $estimateError = 'Pilihan estimasi waktu tanda tangan tidak valid.';
            }

            if ($estimateError === '' && mb_strlen($estNote, 'UTF-8') > 120) {
                $estimateError = 'Catatan ketersediaan maksimal 120 karakter.';
            }
        }

        $oldInputPayload = ['name' => $name];
        if ($canSetEstimate) {
            $oldInputPayload['signing_estimate_hours'] = $rawEstSelect;
            $oldInputPayload['signing_estimate_custom_value'] = $rawCustomVal;
            $oldInputPayload['signing_estimate_custom_unit'] = $rawCustomUnit;
            $oldInputPayload['signing_estimate_note'] = $estNote;
        }

        if ($estimateError !== '') {
            Session::set(self::SESSION_PROFILE_ERRORS, ['signing_estimate' => $estimateError]);
            Session::set(self::SESSION_PROFILE_OLD, $oldInputPayload);
            Session::setFlash('danger', $estimateError);
            $this->redirect('/profil');
            return;
        }

        $result = User::updateProfile((int) ($user['id'] ?? 0), $name, $prodi);
        if (!$result['ok']) {
            $errors = $result['errors'] ?? ['general' => 'Gagal memperbarui profil akun.'];
            Session::set(self::SESSION_PROFILE_ERRORS, $errors);
            Session::set(self::SESSION_PROFILE_OLD, $oldInputPayload);
            Session::setFlash('danger', (string) reset($errors));
            $this->redirect('/profil');
            return;
        }

        // Simpan estimasi waktu TTD langsung dari Dosen / Mahasiswa Berpangkat
        if ($canSetEstimate) {
            $savedEst = User::updateSigningEstimate((int) ($user['id'] ?? 0), $estHours, $estNote);
            if (!$savedEst) {
                Session::set(self::SESSION_PROFILE_ERRORS, [
                    'signing_estimate' => 'Gagal menyimpan estimasi waktu tanda tangan. Silakan coba lagi.',
                ]);
                Session::set(self::SESSION_PROFILE_OLD, $oldInputPayload);
                Session::setFlash('danger', 'Gagal menyimpan estimasi waktu tanda tangan. Silakan coba lagi.');
                $this->redirect('/profil');
                return;
            }
        }

        Auth::clearUserCache();
        $updatedName = (string) ($result['user']['name'] ?? $name);
        Session::set('user_name', $updatedName);

        Session::setFlash('success', 'Informasi akun Anda berhasil diperbarui.');
        $this->redirect('/profil');
    }

    /**
     * Proses pembaruan password akun (POST /profil/password).
     */
    public function updatePassword(): void
    {
        Auth::requireAuth();

        $user = Auth::user();
        if ($user === null) {
            $this->redirect('/login');
            return;
        }

        $csrfToken = $this->scalarInput($_POST, '_csrf_token');
        if (!Csrf::validate($csrfToken)) {
            Session::setFlash('danger', 'Sesi formulir kedaluwarsa. Silakan muat ulang halaman dan coba lagi.');
            $this->redirect('/profil');
            return;
        }

        $currentPassword = $this->rawPasswordInput($_POST, 'current_password');
        $newPassword = $this->rawPasswordInput($_POST, 'new_password');
        $confirmPassword = $this->rawPasswordInput($_POST, 'confirm_password');

        $result = User::updatePassword(
            (int) ($user['id'] ?? 0),
            $currentPassword,
            $newPassword,
            $confirmPassword
        );

        if (!$result['ok']) {
            $errors = $result['errors'] ?? ['general' => 'Gagal memperbarui kata sandi akun.'];
            Session::set(self::SESSION_PASSWORD_ERRORS, $errors);
            Session::setFlash('danger', (string) reset($errors));
            $this->redirect('/profil');
            return;
        }

        Session::regenerate();
        Session::setFlash('success', 'Kata sandi akun Anda berhasil diperbarui.');
        $this->redirect('/profil');
    }

    private function scalarInput(array $source, string $key): string
    {
        $val = $source[$key] ?? null;
        if (is_string($val)) {
            return trim($val);
        }
        if (is_int($val) || is_float($val)) {
            return trim((string) $val);
        }
        return '';
    }

    private function rawPasswordInput(array $source, string $key): string
    {
        $val = $source[$key] ?? null;
        return is_string($val) ? $val : '';
    }
}
