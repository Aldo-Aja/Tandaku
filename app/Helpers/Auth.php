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
            $cachedStatus = strtolower(trim((string) (self::$currentUser['status'] ?? 'active')));
            if (in_array($cachedStatus, ['inactive', 'suspended'], true)) {
                self::logout();
                return null;
            }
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

        $status = strtolower(trim((string) ($user['status'] ?? 'active')));
        if (in_array($status, ['inactive', 'suspended'], true)) {
            self::logout();
            return null;
        }

        // Sinkronkan role & identitas sesi dengan database (AGENTS.md §6.4)
        if (Session::get('user_role') !== ($user['role'] ?? null)) {
            Session::set('user_role', $user['role']);
        }
        if (!empty($user['name']) && Session::get('user_name') !== $user['name']) {
            Session::set('user_name', $user['name']);
        }
        if (!empty($user['email']) && Session::get('user_email') !== $user['email']) {
            Session::set('user_email', $user['email']);
        }

        self::$currentUser = $user;
        return self::$currentUser;
    }

    // Bersihkan cache user dalam satu request
    public static function clearUserCache(): void
    {
        self::$currentUser = null;
    }

    // Ambil role pengguna saat ini
    public static function role(): ?string
    {
        $user = self::user();
        if ($user === null) {
            return null;
        }
        return $user['role'] ?? Session::get('user_role');
    }

    // Cek apakah pengguna adalah Super Admin (termasuk role warisan admin_jurusan)
    public static function isSuperAdmin(): bool
    {
        return in_array(self::role(), ['super_admin', 'admin_jurusan'], true);
    }

    // Cek apakah pengguna adalah Admin Prodi
    public static function isAdminProdi(): bool
    {
        return self::role() === 'admin_prodi';
    }

    // Cek apakah pengguna memiliki peran Admin (Super Admin atau Admin Prodi)
    public static function isAdmin(): bool
    {
        return self::isSuperAdmin() || self::isAdminProdi();
    }

    // Ambil cakupan prodi admin: null untuk Super Admin, string prodi untuk Admin Prodi (fail-closed '' jika kosong)
    public static function adminProdiScope(): ?string
    {
        if (self::isSuperAdmin()) {
            return null;
        }

        if (self::isAdminProdi()) {
            $user = self::user();
            return trim((string) ($user['prodi'] ?? ''));
        }

        return '';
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

        // Tolak login bila akun berstatus nonaktif atau ditangguhkan
        $status = strtolower(trim((string) ($user['status'] ?? 'active')));
        if (in_array($status, ['inactive', 'suspended'], true)) {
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

    // Cek izin dinamis dari matriks role_permissions
    public static function can(string $taskKey): bool
    {
        return User::hasRolePermission(self::user(), $taskKey);
    }
}
