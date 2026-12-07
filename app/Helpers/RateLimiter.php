<?php

declare(strict_types=1);

namespace App\Helpers;

use App\Core\Database;
use PDO;
use Throwable;

/**
 * RateLimiter — Pembatasan percobaan persisten berbasis PostgreSQL (tahan bypass cookie/session).
 * Dipakai oleh /login, /verifikasi publik, dan /master-ttd/pin/reset (AGENTS.md §5, §6).
 */
final class RateLimiter
{
    private static bool $tableEnsured = false;

    public static function clientIp(): string
    {
        $remote = trim((string) ($_SERVER['REMOTE_ADDR'] ?? ''));
        return $remote !== '' ? $remote : '0.0.0.0';
    }

    public static function key(string $scope, string $identifier): string
    {
        $cleanScope = preg_replace('/[^a-z0-9_\-]/i', '', $scope) ?: 'default';
        return $cleanScope . ':' . hash('sha256', strtolower(trim($identifier)));
    }

    /**
     * Periksa apakah bucket saat ini diperbolehkan tanpa menambah hitungan.
     *
     * @return array{allowed: bool, remaining: int, retry_after: int}
     */
    public static function check(string $bucketKey, int $maxAttempts, int $windowSeconds): array
    {
        $db = self::db();
        if ($db === null) {
            return self::checkSessionFallback($bucketKey, $maxAttempts, $windowSeconds);
        }

        try {
            $stmt = $db->prepare("
                SELECT attempts,
                       EXTRACT(EPOCH FROM (CURRENT_TIMESTAMP - window_started_at))::INT AS elapsed_sec,
                       CASE
                           WHEN locked_until IS NOT NULL AND locked_until > CURRENT_TIMESTAMP
                           THEN GREATEST(1, CEIL(EXTRACT(EPOCH FROM (locked_until - CURRENT_TIMESTAMP)))::INT)
                           ELSE 0
                       END AS lock_remaining
                FROM rate_limits
                WHERE bucket_key = :k
                LIMIT 1
            ");
            $stmt->execute([':k' => $bucketKey]);
            $row = $stmt->fetch();
            if (!$row) {
                return ['allowed' => true, 'remaining' => $maxAttempts, 'retry_after' => 0];
            }

            $lockRemaining = (int) ($row['lock_remaining'] ?? 0);
            if ($lockRemaining > 0) {
                return ['allowed' => false, 'remaining' => 0, 'retry_after' => $lockRemaining];
            }

            $elapsed = (int) ($row['elapsed_sec'] ?? 0);
            $attempts = (int) ($row['attempts'] ?? 0);
            if ($elapsed >= $windowSeconds) {
                return ['allowed' => true, 'remaining' => $maxAttempts, 'retry_after' => 0];
            }

            $remaining = max(0, $maxAttempts - $attempts);
            if ($remaining === 0) {
                return ['allowed' => false, 'remaining' => 0, 'retry_after' => max(1, $windowSeconds - $elapsed)];
            }

            return ['allowed' => true, 'remaining' => $remaining, 'retry_after' => 0];
        } catch (Throwable) {
            return self::checkSessionFallback($bucketKey, $maxAttempts, $windowSeconds);
        }
    }

    /**
     * Catat satu percobaan gagal / permintaan ke dalam bucket secara atomik di PostgreSQL.
     *
     * @return array{allowed: bool, remaining: int, retry_after: int, attempts: int}
     */
    public static function hit(string $bucketKey, int $maxAttempts, int $windowSeconds, int $lockoutSeconds = 0): array
    {
        $effectiveLock = $lockoutSeconds > 0 ? $lockoutSeconds : $windowSeconds;
        $db = self::db();
        if ($db === null) {
            return self::hitSessionFallback($bucketKey, $maxAttempts, $windowSeconds, $effectiveLock);
        }

        try {
            $stmt = $db->prepare("
                INSERT INTO rate_limits (bucket_key, attempts, window_started_at, locked_until, updated_at)
                VALUES (
                    :k,
                    1,
                    CURRENT_TIMESTAMP,
                    CASE WHEN 1 >= :max_init THEN CURRENT_TIMESTAMP + (:lock_init * INTERVAL '1 second') ELSE NULL END,
                    CURRENT_TIMESTAMP
                )
                ON CONFLICT (bucket_key) DO UPDATE SET
                    attempts = CASE
                        WHEN rate_limits.locked_until IS NOT NULL AND rate_limits.locked_until > CURRENT_TIMESTAMP
                            THEN rate_limits.attempts + 1
                        WHEN EXTRACT(EPOCH FROM (CURRENT_TIMESTAMP - rate_limits.window_started_at)) >= :win_sec
                            THEN 1
                        ELSE rate_limits.attempts + 1
                    END,
                    window_started_at = CASE
                        WHEN (rate_limits.locked_until IS NULL OR rate_limits.locked_until <= CURRENT_TIMESTAMP)
                             AND EXTRACT(EPOCH FROM (CURRENT_TIMESTAMP - rate_limits.window_started_at)) >= :win_sec2
                            THEN CURRENT_TIMESTAMP
                        ELSE rate_limits.window_started_at
                    END,
                    locked_until = CASE
                        WHEN rate_limits.locked_until IS NOT NULL AND rate_limits.locked_until > CURRENT_TIMESTAMP
                            THEN rate_limits.locked_until
                        WHEN (
                            CASE
                                WHEN EXTRACT(EPOCH FROM (CURRENT_TIMESTAMP - rate_limits.window_started_at)) >= :win_sec3
                                    THEN 1
                                ELSE rate_limits.attempts + 1
                            END
                        ) >= :max_upd
                            THEN CURRENT_TIMESTAMP + (:lock_upd * INTERVAL '1 second')
                        ELSE NULL
                    END,
                    updated_at = CURRENT_TIMESTAMP
                RETURNING attempts,
                          CASE
                              WHEN locked_until IS NOT NULL AND locked_until > CURRENT_TIMESTAMP
                              THEN GREATEST(1, CEIL(EXTRACT(EPOCH FROM (locked_until - CURRENT_TIMESTAMP)))::INT)
                              ELSE 0
                          END AS lock_remaining
            ");
            $stmt->execute([
                ':k'         => $bucketKey,
                ':max_init'  => $maxAttempts,
                ':lock_init' => $effectiveLock,
                ':win_sec'   => $windowSeconds,
                ':win_sec2'  => $windowSeconds,
                ':win_sec3'  => $windowSeconds,
                ':max_upd'   => $maxAttempts,
                ':lock_upd'  => $effectiveLock,
            ]);
            $row = $stmt->fetch() ?: ['attempts' => 1, 'lock_remaining' => 0];
            $attempts = (int) ($row['attempts'] ?? 1);
            $lockRemaining = (int) ($row['lock_remaining'] ?? 0);
            $remaining = max(0, $maxAttempts - $attempts);

            return [
                'allowed'     => $lockRemaining === 0 && $attempts < $maxAttempts,
                'remaining'   => $remaining,
                'retry_after' => $lockRemaining,
                'attempts'    => $attempts,
            ];
        } catch (Throwable) {
            return self::hitSessionFallback($bucketKey, $maxAttempts, $windowSeconds, $effectiveLock);
        }
    }

    /**
     * Periksa sekaligus konsumsi 1 slot (untuk endpoint publik seperti /verifikasi).
     */
    public static function consume(string $bucketKey, int $maxAttempts, int $windowSeconds): bool
    {
        $status = self::check($bucketKey, $maxAttempts, $windowSeconds);
        if (!$status['allowed']) {
            return false;
        }
        self::hit($bucketKey, $maxAttempts, $windowSeconds, $windowSeconds);
        return true;
    }

    /**
     * Hapus catatan rate limit setelah aksi berhasil (mis. login/reset PIN sukses).
     */
    public static function clear(string $bucketKey): void
    {
        Session::remove('_rl_' . md5($bucketKey));
        $db = self::db();
        if ($db === null) {
            return;
        }
        try {
            $stmt = $db->prepare('DELETE FROM rate_limits WHERE bucket_key = :k');
            $stmt->execute([':k' => $bucketKey]);
        } catch (Throwable) {
            // Abaikan error pembersihan non-kritis
        }
    }

    private static function db(): ?PDO
    {
        $db = Database::getConnection();
        if (!$db) {
            return null;
        }
        if (!self::$tableEnsured) {
            try {
                $db->exec("
                    CREATE TABLE IF NOT EXISTS rate_limits (
                        bucket_key VARCHAR(128) PRIMARY KEY,
                        attempts INT NOT NULL DEFAULT 0,
                        window_started_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,
                        locked_until TIMESTAMPTZ NULL,
                        updated_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP
                    )
                ");
                self::$tableEnsured = true;
            } catch (Throwable) {
                return null;
            }
        }
        return $db;
    }

    /**
     * @return array{allowed: bool, remaining: int, retry_after: int}
     */
    private static function checkSessionFallback(string $bucketKey, int $maxAttempts, int $windowSeconds): array
    {
        $sessKey = '_rl_' . md5($bucketKey);
        $now = time();
        $state = Session::get($sessKey, null);
        if (!is_array($state)) {
            return ['allowed' => true, 'remaining' => $maxAttempts, 'retry_after' => 0];
        }
        $lockedUntil = (int) ($state['locked_until'] ?? 0);
        if ($lockedUntil > $now) {
            return ['allowed' => false, 'remaining' => 0, 'retry_after' => $lockedUntil - $now];
        }
        $firstAt = (int) ($state['first_at'] ?? $now);
        if (($now - $firstAt) >= $windowSeconds) {
            Session::remove($sessKey);
            return ['allowed' => true, 'remaining' => $maxAttempts, 'retry_after' => 0];
        }
        $attempts = (int) ($state['attempts'] ?? 0);
        $remaining = max(0, $maxAttempts - $attempts);
        return [
            'allowed'     => $remaining > 0,
            'remaining'   => $remaining,
            'retry_after' => $remaining > 0 ? 0 : max(1, $windowSeconds - ($now - $firstAt)),
        ];
    }

    /**
     * @return array{allowed: bool, remaining: int, retry_after: int, attempts: int}
     */
    private static function hitSessionFallback(string $bucketKey, int $maxAttempts, int $windowSeconds, int $lockoutSeconds): array
    {
        $sessKey = '_rl_' . md5($bucketKey);
        $now = time();
        $state = Session::get($sessKey, ['attempts' => 0, 'first_at' => $now, 'locked_until' => 0]);
        if (!is_array($state)) {
            $state = ['attempts' => 0, 'first_at' => $now, 'locked_until' => 0];
        }
        $firstAt = (int) ($state['first_at'] ?? $now);
        $attempts = (int) ($state['attempts'] ?? 0);
        if (($now - $firstAt) >= $windowSeconds) {
            $attempts = 0;
            $firstAt = $now;
        }
        $attempts++;
        $lockedUntil = $attempts >= $maxAttempts ? ($now + $lockoutSeconds) : 0;
        Session::set($sessKey, [
            'attempts'     => $attempts,
            'first_at'     => $firstAt,
            'locked_until' => $lockedUntil,
        ]);
        $remaining = max(0, $maxAttempts - $attempts);
        return [
            'allowed'     => $lockedUntil === 0 && $remaining > 0,
            'remaining'   => $remaining,
            'retry_after' => $lockedUntil > $now ? ($lockedUntil - $now) : 0,
            'attempts'    => $attempts,
        ];
    }
}
