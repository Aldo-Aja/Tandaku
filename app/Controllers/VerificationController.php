<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Helpers\Auth;
use App\Helpers\Csrf;
use App\Helpers\Session;
use App\Models\Document;
use finfo;

class VerificationController extends Controller
{
    private const MAX_UPLOAD_BYTES = 10485760; // 10 MB (AGENTS.md §6)
    private const RATE_LIMIT_MAX_ATTEMPTS = 20;
    private const RATE_LIMIT_WINDOW_SECONDS = 300;

    public function index(): void
    {
        $tabParam = is_string($_GET['tab'] ?? null) ? strtolower(trim($_GET['tab'])) : '';
        $activeTab = $tabParam === 'code' ? 'code' : 'upload';

        $result = Session::get('_verif_result');
        Session::remove('_verif_result');

        $lastCode = (string) (Session::get('_verif_last_code') ?? '');
        Session::remove('_verif_last_code');
        if ($lastCode === '' && is_string($_GET['code'] ?? null)) {
            $lastCode = trim($_GET['code']);
        }

        $data = [
            'pageTitle' => 'Portal Verifikasi Dokumen - Tandaku',
            'csrfToken' => Csrf::getToken(),
            'activeTab' => $activeTab,
            'result'    => is_array($result) ? $result : null,
            'lastCode'  => $lastCode,
        ];

        $user = Auth::check() ? Auth::user() : null;
        if ($user !== null) {
            $userRole = (string) ($user['role'] ?? 'mahasiswa');
            $data['userName'] = (string) ($user['name'] ?? 'Pengguna');
            $data['userRole'] = $userRole;
            $data['activeMenu'] = 'verifikasi';
            $data['searchAction'] = $userRole === 'admin_jurusan' ? '/dashboard' : '/dokumen';
            $this->render('verification/index', $data, 'main');
            return;
        }

        $this->render('verification/index', $data, 'public');
    }

    public function verify(): void
    {
        $mode = is_string($_POST['mode'] ?? null) ? strtolower(trim($_POST['mode'])) : 'upload';
        $tab = $mode === 'code' ? 'code' : 'upload';

        $csrfToken = is_string($_POST['_csrf_token'] ?? null) ? $_POST['_csrf_token'] : '';
        if (!Csrf::validate($csrfToken)) {
            Session::setFlash('danger', 'Sesi formulir kedaluwarsa atau tidak valid. Silakan coba kembali.');
            $this->redirect('/verifikasi?tab=' . $tab);
            return;
        }

        if (!$this->consumeRateLimitSlot()) {
            Session::setFlash('warning', 'Terlalu banyak percobaan verifikasi. Silakan tunggu beberapa menit sebelum mencoba lagi.');
            $this->redirect('/verifikasi?tab=' . $tab);
            return;
        }

        if ($mode === 'code') {
            $rawCode = is_string($_POST['verification_code'] ?? null) ? trim($_POST['verification_code']) : '';
            Session::set('_verif_last_code', $rawCode);

            if ($rawCode === '') {
                Session::setFlash('danger', 'Masukkan kode verifikasi atau kode dokumen terlebih dahulu.');
                $this->redirect('/verifikasi?tab=code');
                return;
            }

            $result = Document::verifyPublicByCode($rawCode);
            Session::set('_verif_result', $result);
            $this->redirect('/verifikasi?tab=code');
            return;
        }

        $file = $_FILES['document_pdf'] ?? null;
        if (!is_array($file)) {
            Session::setFlash('danger', 'Silakan pilih berkas PDF terlebih dahulu.');
            $this->redirect('/verifikasi?tab=upload');
            return;
        }

        $uploadError = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);
        if ($uploadError === UPLOAD_ERR_NO_FILE) {
            Session::setFlash('danger', 'Silakan pilih berkas PDF terlebih dahulu.');
            $this->redirect('/verifikasi?tab=upload');
            return;
        }

        if ($uploadError === UPLOAD_ERR_INI_SIZE || $uploadError === UPLOAD_ERR_FORM_SIZE) {
            Session::setFlash('danger', 'Ukuran berkas PDF melebihi batas maksimal 10 MB.');
            $this->redirect('/verifikasi?tab=upload');
            return;
        }

        if ($uploadError !== UPLOAD_ERR_OK) {
            Session::setFlash('danger', 'Gagal mengunggah berkas PDF. Silakan coba lagi.');
            $this->redirect('/verifikasi?tab=upload');
            return;
        }

        $size = (int) ($file['size'] ?? 0);
        if ($size <= 0 || $size > self::MAX_UPLOAD_BYTES) {
            Session::setFlash('danger', 'Ukuran berkas PDF harus antara 1 byte hingga 10 MB.');
            $this->redirect('/verifikasi?tab=upload');
            return;
        }

        $origName = (string) ($file['name'] ?? '');
        $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
        $tmpPath = (string) ($file['tmp_name'] ?? '');

        if ($ext !== 'pdf' || $tmpPath === '' || !is_file($tmpPath) || !is_readable($tmpPath)) {
            Session::set('_verif_result', ['valid' => false]);
            $this->redirect('/verifikasi?tab=upload');
            return;
        }

        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $mime = (string) $finfo->file($tmpPath);
        if ($mime !== 'application/pdf') {
            Session::set('_verif_result', ['valid' => false]);
            $this->redirect('/verifikasi?tab=upload');
            return;
        }

        $bytes = file_get_contents($tmpPath);
        if (!is_string($bytes) || !str_starts_with($bytes, '%PDF-')) {
            Session::set('_verif_result', ['valid' => false]);
            $this->redirect('/verifikasi?tab=upload');
            return;
        }

        $result = Document::verifyPublicByPdfBytes($bytes);
        Session::set('_verif_result', $result);
        $this->redirect('/verifikasi?tab=upload');
    }

    private function consumeRateLimitSlot(): bool
    {
        $now = time();
        $cutoff = $now - self::RATE_LIMIT_WINDOW_SECONDS;
        $attempts = Session::get('_verif_attempts', []);
        if (!is_array($attempts)) {
            $attempts = [];
        }

        $recent = array_values(array_filter(
            $attempts,
            static fn($ts): bool => is_int($ts) && $ts >= $cutoff
        ));

        if (count($recent) >= self::RATE_LIMIT_MAX_ATTEMPTS) {
            Session::set('_verif_attempts', $recent);
            return false;
        }

        $recent[] = $now;
        Session::set('_verif_attempts', $recent);
        return true;
    }
}
