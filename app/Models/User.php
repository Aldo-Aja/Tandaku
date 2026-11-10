<?php

namespace App\Models;

use App\Core\Database;
use PDO;

class User
{
    public static function findByEmail(string $email): ?array
    {
        $db = Database::getConnection();
        if (!$db) {
            return null;
        }

        $stmt = $db->prepare("SELECT * FROM users WHERE email = :email LIMIT 1");
        $stmt->execute([':email' => $email]);
        $user = $stmt->fetch();

        return $user ?: null;
    }

    public static function findById(int|string $id): ?array
    {
        $db = Database::getConnection();
        if (!$db) {
            return null;
        }

        $stmt = $db->prepare("SELECT * FROM users WHERE id = :id LIMIT 1");
        $stmt->execute([':id' => $id]);
        $user = $stmt->fetch();

        return $user ?: null;
    }

    // Ambil jabatan aktif pengguna
    public static function getActivePosition(int|string $userId): ?array
    {
        $db = Database::getConnection();
        if (!$db) {
            return null;
        }

        $stmt = $db->prepare("
            SELECT * FROM user_positions 
            WHERE user_id = :user_id 
              AND valid_from <= CURRENT_DATE 
              AND valid_until >= CURRENT_DATE 
            ORDER BY valid_until DESC 
            LIMIT 1
        ");
        $stmt->execute([':user_id' => $userId]);
        $position = $stmt->fetch();

        return $position ?: null;
    }
}
