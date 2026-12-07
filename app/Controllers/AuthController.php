<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Env;
use App\Helpers\Auth;
use App\Helpers\Captcha;
use App\Helpers\Csrf;
use App\Helpers\Session;

class AuthController extends Controller
{
    // Tampilkan halaman login
    public function showLogin(): void
    {
        if (Auth::check()) {
            $this->redirect('/dashboard');
            return;
        }

        $ssoUrl = trim((string) Env::get('SSO_LOGIN_URL', ''));
        $captchaEnabled = filter_var(Env::get('RECAPTCHA_ENABLED', 'false'), FILTER_VALIDATE_BOOLEAN);

        $this->render('auth/login', [
            'pageTitle'      => 'Masuk - Tandaku',
            'csrfToken'      => Csrf::getToken(),
            'ssoUrl'         => $ssoUrl,
            'captchaEnabled' => $captchaEnabled,
        ], 'auth');
    }

    // Proses login pengguna
    public function login(): void
    {
        // Validasi CSRF
        $csrfToken = $_POST['_csrf_token'] ?? '';
        if (!Csrf::validate($csrfToken)) {
            Session::setFlash('danger', 'Sesi formulir kedaluwarsa atau tidak valid. Silakan coba kembali.');
            $this->redirect('/login');
            return;
        }

        // Validasi Captcha (reCAPTCHA v2/v3 atau MTCaptcha) bila diaktifkan di konfigurasi
        $captchaEnabled = filter_var(Env::get('RECAPTCHA_ENABLED', 'false'), FILTER_VALIDATE_BOOLEAN);
        if ($captchaEnabled) {
            $provider = Captcha::getProvider();
            $captchaResponse = $provider === 'mtcaptcha'
                ? (string) ($_POST['mtcaptcha-verifiedtoken'] ?? '')
                : (string) ($_POST['g-recaptcha-response'] ?? '');
            if (!Captcha::verify($captchaResponse, 'login')) {
                if ($provider === 'mtcaptcha') {
                    $msg = 'Silakan selesaikan verifikasi kode CAPTCHA terlebih dahulu.';
                } elseif (Captcha::getVersion() === 'v3') {
                    $msg = 'Verifikasi keamanan (reCAPTCHA) gagal. Silakan coba masuk kembali.';
                } else {
                    $msg = 'Silakan selesaikan verifikasi "Saya bukan robot" terlebih dahulu.';
                }
                Session::setFlash('danger', $msg);
                $this->redirect('/login');
                return;
            }
        }

        $email = trim($_POST['email'] ?? '');
        $password = (string)($_POST['password'] ?? '');

        Session::setFlash('old_email', $email);

        // Validasi input
        if (empty($email) || empty($password)) {
            Session::setFlash('danger', 'Email dan kata sandi wajib diisi.');
            $this->redirect('/login');
            return;
        }

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            Session::setFlash('danger', 'Format alamat email tidak valid.');
            $this->redirect('/login');
            return;
        }

        // Autentikasi pengguna
        if (!Auth::attempt($email, $password)) {
            Session::setFlash('danger', Auth::lastAttemptError() ?? 'Alamat email atau kata sandi tidak sesuai.');
            $this->redirect('/login');
            return;
        }

        $user = Auth::user();
        $userName = $user['name'] ?? 'Pengguna';

        Session::setFlash('success', "Selamat datang kembali, {$userName}!");
        $this->redirect('/dashboard');
    }

    // Logout pengguna
    public function logout(): void
    {
        Auth::logout();
        Session::setFlash('success', 'Anda telah berhasil keluar dari sistem Tandaku.');
        $this->redirect('/login');
    }
}
