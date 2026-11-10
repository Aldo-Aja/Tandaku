<?php

declare(strict_types=1);

namespace App\Helpers;

use App\Models\User;

class Auth
{
    // Cache data user saat request berlangsung
    private static ?array $currentUser = null;

    // Cek apakah user sudah login
    public static function check(): bool
    {
        return Session::has('user_id');
    }

    // Ambil ID user yang sedang login
    public static function id(): ?int
    {
        $id = Session::get('user_id');
        return $id !== null ? (int)$id : null;
    }

    // Ambil data user dari database
    public static function user(): ?array
    {
        if (!self::check()) {
            return null;
        }

        if (self::$currentUser !== null) {
            return self::$currentUser;
        }

        $userId = self::id();
        if (!$userId) {
            return null;
        }

        $user = User::findById($userId);
        if (!$user) {
            self::logout();
            return null;
        }

        self::$currentUser = $user;
        return self::$currentUser;
    }

    // Ambil role pengguna saat ini
    public static function role(): ?string
    {
        $user = self::user();
        return $user['role'] ?? Session::get('user_role');
    }

    // Ambil jabatan aktif pengguna
    public static function position(): ?array
    {
        $userId = self::id();
        if (!$userId) {
            return null;
        }

        return User::getActivePosition($userId);
    }

    // Proses login dengan email dan password
    public static function attempt(string $email, string $password): bool
    {
        $email = trim($email);

        if (empty($email) || empty($password)) {
            return false;
        }

        $user = User::findByEmail($email);
        if (!$user) {
            return false;
        }

        // Verifikasi hash password
        if (!password_verify($password, $user['password_hash'])) {
            return false;
        }

        // Cek status aktif akun
        if (isset($user['status']) && in_array($user['status'], ['inactive', 'suspended'], true)) {
            return false;
        }

        // Regenerasi ID sesi
        Session::regenerate();

        // Simpan data sesi
        Session::set('user_id', (int)$user['id']);
        Session::set('user_name', $user['name']);
        Session::set('user_email', $user['email']);
        Session::set('user_role', $user['role']);
        Session::set('logged_in_at', time());

        // Cek jabatan aktif
        $position = User::getActivePosition($user['id']);
        if ($position) {
            Session::set('user_position', $position['position_name']);
        } else {
            Session::remove('user_position');
        }

        self::$currentUser = $user;

        return true;
    }

    // Logout pengguna dan hapus sesi
    public static function logout(): void
    {
        self::$currentUser = null;
        Session::destroy();
    }

    // Guard otentikasi
    public static function requireAuth(string $redirectUrl = '/login'): void
    {
        if (!self::check() || self::user() === null) {
            Session::setFlash('warning', 'Silakan masuk terlebih dahulu untuk mengakses halaman tersebut.');
            header("Location: {$redirectUrl}");
            exit;
        }
    }

    // Guard otorisasi role
    public static function requireRole(array|string $roles): void
    {
        self::requireAuth();

        $allowedRoles = is_array($roles) ? $roles : [$roles];
        $currentRole = self::role();

        if (!in_array($currentRole, $allowedRoles, true)) {
            http_response_code(403);
            echo "<h2 style='font-family: sans-serif; text-align: center; margin-top: 50px;'>403 - Akses Ditolak: Anda tidak memiliki izin untuk halaman ini.</h2>";
            exit;
        }
    }
}
