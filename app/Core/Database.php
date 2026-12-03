<?php

namespace App\Core;

use PDO;
use PDOException;

class Database
{
    private static ?PDO $connection = null;
    private static ?string $lastError = null;

    public static function getConnection(): ?PDO
    {
        if (self::$connection === null) {
            $host = Env::get('DB_HOST', '127.0.0.1');
            $port = Env::get('DB_PORT', '5432');
            $dbName = Env::get('DB_NAME', 'tandaku_db');
            $user = Env::get('DB_USER', 'postgres');
            $pass = Env::get('DB_PASS', 'postgres');
            $sslMode = trim((string) Env::get('DB_SSLMODE', ''));

            $dsn = "pgsql:host={$host};port={$port};dbname={$dbName}";
            if ($sslMode !== '') {
                $dsn .= ";sslmode={$sslMode}";
            }

            try {
                self::$connection = new PDO($dsn, $user, $pass, [
                    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_EMULATE_PREPARES   => false, // Sesuai AGENTS.md Security Baseline
                ]);
                self::$connection->exec("SET TIME ZONE 'Asia/Jakarta'");
            } catch (PDOException $e) {
                self::$lastError = $e->getMessage();
                error_log("Database connection error: " . $e->getMessage());
                return null;
            }
        }

        return self::$connection;
    }

    public static function isConnected(): bool
    {
        return self::getConnection() !== null;
    }

    public static function getLastError(): ?string
    {
        return self::$lastError;
    }
}
