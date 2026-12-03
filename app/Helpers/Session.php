<?php

namespace App\Helpers;

use App\Core\Env;

class Session
{
    private static bool $started = false;

    public static function isHttpsRequest(): bool
    {
        if (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off') {
            return true;
        }
        if (($_SERVER['SERVER_PORT'] ?? '') == 443) {
            return true;
        }
        $forwardedProto = strtolower(trim((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')));
        if ($forwardedProto === 'https' || str_starts_with($forwardedProto, 'https,')) {
            return true;
        }
        if (!empty($_SERVER['HTTP_X_FORWARDED_SSL']) && strtolower((string) $_SERVER['HTTP_X_FORWARDED_SSL']) === 'on') {
            return true;
        }
        $appUrl = strtolower(trim((string) Env::get('APP_URL', '')));
        $appEnv = strtolower(trim((string) Env::get('APP_ENV', 'local')));
        if ($appEnv === 'production' && str_starts_with($appUrl, 'https://')) {
            return true;
        }
        return false;
    }

    public static function start(): void
    {
        if (self::$started || session_status() === PHP_SESSION_ACTIVE) {
            self::$started = true;
            return;
        }

        if (!headers_sent()) {
            $isSecure = self::isHttpsRequest();

            session_set_cookie_params([
                'lifetime' => 0, // session cookie
                'path'     => '/',
                'domain'   => '',
                'secure'   => $isSecure,
                'httponly' => true,
                'samesite' => 'Lax',
            ]);
        }

        if (session_status() !== PHP_SESSION_ACTIVE && !headers_sent()) {
            session_start();
        }
        self::$started = true;

        // Idle session timeout (default 120 menit, dapat diatur via SESSION_LIFETIME)
        $timeoutMinutes = (int) Env::get('SESSION_LIFETIME', '120');
        if ($timeoutMinutes > 0 && isset($_SESSION['user_id'])) {
            $now = time();
            $lastActivity = isset($_SESSION['_last_activity']) ? (int) $_SESSION['_last_activity'] : null;
            if ($lastActivity !== null && ($now - $lastActivity) > ($timeoutMinutes * 60)) {
                self::destroy();
                if (!headers_sent()) {
                    session_start();
                }
                self::$started = true;
                $_SESSION['_flash']['error'] = 'Sesi Anda telah berakhir karena tidak ada aktivitas. Silakan masuk kembali.';
                return;
            }
            $_SESSION['_last_activity'] = $now;
        }
    }

    public static function set(string $key, mixed $value): void
    {
        self::start();
        $_SESSION[$key] = $value;
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        self::start();
        return $_SESSION[$key] ?? $default;
    }

    public static function has(string $key): bool
    {
        self::start();
        return isset($_SESSION[$key]);
    }

    public static function remove(string $key): void
    {
        self::start();
        unset($_SESSION[$key]);
    }

    public static function regenerate(): void
    {
        self::start();
        if (!headers_sent()) {
            session_regenerate_id(true);
        }
    }

    public static function destroy(): void
    {
        self::start();
        $_SESSION = [];
        if (!headers_sent() && ini_get("session.use_cookies")) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', [
                'expires'  => time() - 42000,
                'path'     => $params['path'] ?: '/',
                'domain'   => $params['domain'] ?: '',
                'secure'   => (bool) $params['secure'],
                'httponly' => (bool) $params['httponly'],
                'samesite' => $params['samesite'] ?: 'Lax',
            ]);
        }
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_destroy();
        }
        self::$started = false;
    }

    public static function setFlash(string $type, string $message): void
    {
        self::start();
        $_SESSION['_flash'][$type] = $message;
    }

    public static function getFlash(string $type): ?string
    {
        self::start();
        if (isset($_SESSION['_flash'][$type])) {
            $msg = $_SESSION['_flash'][$type];
            unset($_SESSION['_flash'][$type]);
            return $msg;
        }
        return null;
    }

    public static function hasFlash(string $type): bool
    {
        self::start();
        return isset($_SESSION['_flash'][$type]);
    }
}
