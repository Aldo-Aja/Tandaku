<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Helpers\Auth;
use App\Helpers\Csrf;
use App\Helpers\Session;
use App\Models\Document;
use App\Models\User;

class MasterTtdController extends Controller
{
    private const ALLOWED_ROLES = ['dosen', 'mahasiswa_berpangkat', 'mahasiswa'];

    // Halaman utama Master TTD & PIN (Figma Section 34:11024)
    public function index(): void
    {
        Auth::requireAuth();

        $user = Auth::user();
        $userName = $user['name'] ?? 'Pengguna';
        $userRole = $user['role'] ?? 'mahasiswa';

        if (!in_array($userRole, self::ALLOWED_ROLES, true)) {
            Session::setFlash('danger', 'Akses ditolak: Admin Jurusan tidak memiliki fitur Tanda Tangan & PIN penandatangan.');
            $this->redirect('/dashboard');
            return;
        }

        $signatureState = User::getSignatureState($user);
        $historySource = Document::signedHistoryForUser($user);

        $result = Document::filterAndPaginate($historySource, $_GET, false, 'signed_iso');

        $openModal = Session::get('_master_ttd_open_modal', '');
        $modalError = Session::get('_master_ttd_modal_error', '');
        $oldValidUntil = Session::get('_master_ttd_old_valid_until', '');
        $oldSignatureData = Session::get('_master_ttd_old_signature', '');
        Session::remove('_master_ttd_open_modal');
        Session::remove('_master_ttd_modal_error');
        Session::remove('_master_ttd_old_valid_until');
        Session::remove('_master_ttd_old_signature');

        if (!is_string($openModal) || !in_array($openModal, ['ttd', 'pin', 'reset_pin'], true)) {
            $openModal = '';
        }
        if (!is_string($modalError)) {
            $modalError = '';
        }
        if (!is_string($oldValidUntil) || preg_match('/^\d{4}-\d{2}-\d{2}$/', $oldValidUntil) !== 1) {
            $oldValidUntil = (string) ($signatureState['active_cert']['valid_until'] ?? date('Y-m-d', strtotime('+180 days')));
        }
        if (!is_string($oldSignatureData) || !str_starts_with($oldSignatureData, 'data:image/png;base64,')) {
            $oldSignatureData = '';
        }

        $this->render('master_ttd/index', [
            'pageTitle'        => 'Kelola TTD & PIN - Tandaku',
            'activeMenu'       => 'master_ttd',
            'searchAction'     => '/master-ttd',
            'userName'         => $userName,
            'userRole'         => $userRole,
            'signatureState'   => $signatureState,
            'pinLock'          => User::getPinLockStatus($user),
            'documents'        => $result['items'],
            'categories'       => $result['categories'],
            'filters'          => $result['filters'],
            'hasFilters'       => $result['has_filters'],
            'pagination'       => $result['pagination'],
            'openModal'        => $openModal,
            'modalError'       => $modalError,
            'oldValidUntil'    => $oldValidUntil,
            'oldSignatureData' => $oldSignatureData,
            'extraStyles'      => ['/assets/css/dosen-master-ttd.css'],
            'extraScripts'     => ['/assets/js/dosen-master-ttd.js'],
        ], 'main');
    }

    // Proses pembaruan gambar tanda tangan HTML5 Canvas & masa berlaku (POST /master-ttd/ttd)
    public function updateSignature(): void
    {
        Auth::requireAuth();

        $user = Auth::user();
        $userRole = $user['role'] ?? 'mahasiswa';

        if (!in_array($userRole, self::ALLOWED_ROLES, true)) {
            Session::setFlash('danger', 'Akses ditolak: peran Anda tidak diizinkan memperbarui tanda tangan digital.');
            $this->redirect('/dashboard');
            return;
        }

        $csrfToken = $this->scalarInput($_POST, '_csrf_token');
        if (!Csrf::validate($csrfToken)) {
            Session::setFlash('danger', 'Sesi formulir kedaluwarsa. Silakan ulangi kembali.');
            $this->redirect('/master-ttd');
            return;
        }

        $signatureData = $this->scalarInput($_POST, 'signature_data');
        $validUntil = $this->scalarInput($_POST, 'valid_until');
        $pin = $this->extractPinFromPost($_POST, 'pin', 'pin_digits');

        $result = User::updateSignature($user, $signatureData, $validUntil, $pin);
        if (!$result['ok']) {
            Session::setFlash('danger', $result['error']);
            Session::set('_master_ttd_open_modal', 'ttd');
            Session::set('_master_ttd_modal_error', $result['error']);
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $validUntil) === 1) {
                Session::set('_master_ttd_old_valid_until', $validUntil);
            }
            $preservedSig = $this->validatedSignatureDataUri($signatureData);
            if ($preservedSig !== '') {
                Session::set('_master_ttd_old_signature', $preservedSig);
            }
            $this->redirect('/master-ttd');
            return;
        }

        Session::setFlash('success', 'Tanda tangan digital dan masa berlaku sertifikat berhasil diperbarui.');
        $this->redirect('/master-ttd');
    }

    // Proses pembaruan PIN 6-digit penandatangan (POST /master-ttd/pin)
    public function updatePin(): void
    {
        Auth::requireAuth();

        $user = Auth::user();
        $userRole = $user['role'] ?? 'mahasiswa';

        if (!in_array($userRole, self::ALLOWED_ROLES, true)) {
            Session::setFlash('danger', 'Akses ditolak: peran Anda tidak diizinkan memperbarui PIN penandatangan.');
            $this->redirect('/dashboard');
            return;
        }

        $csrfToken = $this->scalarInput($_POST, '_csrf_token');
        if (!Csrf::validate($csrfToken)) {
            Session::setFlash('danger', 'Sesi formulir kedaluwarsa. Silakan ulangi kembali.');
            $this->redirect('/master-ttd');
            return;
        }

        $oldPin = $this->extractPinFromPost($_POST, 'old_pin', 'old_pin_digits');
        $newPin = $this->extractPinFromPost($_POST, 'new_pin', 'new_pin_digits');
        $confirmPin = $this->extractPinFromPost($_POST, 'confirm_pin', 'confirm_pin_digits');

        $result = User::updatePin($user, $oldPin, $newPin, $confirmPin);
        if (!$result['ok']) {
            Session::setFlash('danger', $result['error']);
            Session::set('_master_ttd_open_modal', 'pin');
            Session::set('_master_ttd_modal_error', $result['error']);
            $this->redirect('/master-ttd');
            return;
        }

        Session::setFlash('success', 'PIN 6-digit keamanan penandatangan berhasil diperbarui.');
        $this->redirect('/master-ttd');
    }

    // Proses reset PIN 6-digit penandatangan melalui verifikasi password akun (POST /master-ttd/pin/reset)
    public function resetPin(): void
    {
        Auth::requireAuth();

        $user = Auth::user();
        $userRole = $user['role'] ?? 'mahasiswa';

        if (!in_array($userRole, self::ALLOWED_ROLES, true)) {
            Session::setFlash('danger', 'Akses ditolak: peran Anda tidak diizinkan mengatur ulang PIN penandatangan.');
            $this->redirect('/dashboard');
            return;
        }

        $csrfToken = $this->scalarInput($_POST, '_csrf_token');
        if (!Csrf::validate($csrfToken)) {
            Session::setFlash('danger', 'Sesi formulir kedaluwarsa. Silakan ulangi kembali.');
            $this->redirect('/master-ttd');
            return;
        }

        $password = isset($_POST['password']) && is_string($_POST['password']) ? $_POST['password'] : '';
        $newPin = $this->extractPinFromPost($_POST, 'new_pin', 'reset_new_pin_digits');
        $confirmPin = $this->extractPinFromPost($_POST, 'confirm_pin', 'reset_confirm_pin_digits');

        $result = User::resetPin($user, $password, $newPin, $confirmPin);
        if (!$result['ok']) {
            Session::setFlash('danger', $result['error']);
            Session::set('_master_ttd_open_modal', 'reset_pin');
            Session::set('_master_ttd_modal_error', $result['error']);
            $this->redirect('/master-ttd');
            return;
        }

        Session::setFlash('success', 'PIN 6-digit keamanan penandatangan berhasil diatur ulang.');
        $this->redirect('/master-ttd');
    }

    private function scalarInput(array $source, string $key): string
    {
        $val = $source[$key] ?? '';
        if (is_string($val)) {
            return trim($val);
        }
        if (is_int($val) || is_float($val)) {
            return trim((string) $val);
        }
        return '';
    }

    private function extractPinFromPost(array $post, string $hiddenKey, string $digitsKey): string
    {
        $direct = $this->scalarInput($post, $hiddenKey);
        if ($direct !== '') {
            return $direct;
        }

        $digitsRaw = $post[$digitsKey] ?? null;
        if (is_array($digitsRaw)) {
            $combined = '';
            foreach ($digitsRaw as $d) {
                if (is_scalar($d)) {
                    $combined .= trim((string) $d);
                }
            }
            return $combined;
        }

        return '';
    }

    /**
     * Validasi ringan data URI PNG agar hanya citra tanda tangan PNG yang sah yang disimpan kembali ke sesi saat PIN/input gagal.
     */
    private function validatedSignatureDataUri(string $signatureData): string
    {
        $prefix = 'data:image/png;base64,';
        $clean = trim($signatureData);
        if (!str_starts_with($clean, $prefix) || strlen($clean) > 750000) {
            return '';
        }
        $rawPng = base64_decode(substr($clean, strlen($prefix)), true);
        if ($rawPng === false || strlen($rawPng) < 64 || strlen($rawPng) > 524288 || !str_starts_with($rawPng, "\x89PNG\r\n\x1a\n")) {
            return '';
        }
        $imgInfo = @getimagesizefromstring($rawPng);
        if (
            !is_array($imgInfo)
            || ($imgInfo['mime'] ?? '') !== 'image/png'
            || (int) ($imgInfo[0] ?? 0) <= 0
            || (int) ($imgInfo[1] ?? 0) <= 0
            || ((int) ($imgInfo[0] ?? 0) * (int) ($imgInfo[1] ?? 0)) > 2500000
        ) {
            return '';
        }
        return $prefix . base64_encode($rawPng);
    }
}
