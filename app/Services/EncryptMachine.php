<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Env;
use RuntimeException;

/**
 * EncryptMachine — Enkripsi Dokumen At-Rest AES-256-GCM & Key Wrapping (AGENTS.md §2, §4, §6.2).
 */
class EncryptMachine
{
    public const CIPHER = 'aes-256-gcm';
    public const IV_BYTES = 12;
    public const TAG_BYTES = 16;
    public const KEY_BYTES = 32;

    /**
     * Enkripsi plaintext PDF menggunakan AES-256-GCM dan simpan sebagai .enc di storage/encrypted/.
     *
     * @return array{
     *   encrypted_file: string,
     *   encrypted_key: string,
     *   iv: string,
     *   auth_tag: string
     * }
     */
    public static function encryptAndStore(string $plaintextPdf, ?string $storageDir = null): array
    {
        $fileKey = random_bytes(self::KEY_BYTES);
        $iv = random_bytes(self::IV_BYTES);
        $authTag = '';

        $ciphertext = openssl_encrypt(
            $plaintextPdf,
            self::CIPHER,
            $fileKey,
            OPENSSL_RAW_DATA,
            $iv,
            $authTag,
            '',
            self::TAG_BYTES
        );

        if ($ciphertext === false || strlen($authTag) !== self::TAG_BYTES) {
            throw new RuntimeException('Gagal mengenkripsi berkas dokumen dengan AES-256-GCM.');
        }

        $wrappedKeyHex = self::wrapKey($fileKey);

        $dir = $storageDir ?? (dirname(__DIR__, 2) . '/storage/encrypted');
        if (!is_dir($dir) && !mkdir($dir, 0750, true) && !is_dir($dir)) {
            throw new RuntimeException('Gagal menyiapkan direktori penyimpanan terenkripsi.');
        }

        $encFileName = bin2hex(random_bytes(16)) . '.enc';
        $destPath = $dir . DIRECTORY_SEPARATOR . $encFileName;

        if (file_put_contents($destPath, $ciphertext, LOCK_EX) === false) {
            throw new RuntimeException('Gagal menyimpan berkas terenkripsi (.enc).');
        }

        return [
            'encrypted_file' => $encFileName,
            'encrypted_key'  => $wrappedKeyHex,
            'iv'             => bin2hex($iv),
            'auth_tag'       => bin2hex($authTag),
        ];
    }

    /**
     * Dekripsi berkas .enc di memori setelah otorisasi lolos. Wajib gagal bila ciphertext atau auth_tag diubah.
     */
    public static function decryptFromStorage(
        string $encryptedFileName,
        string $wrappedKeyHex,
        string $ivHex,
        string $authTagHex,
        ?string $storageDir = null
    ): ?string {
        $safeBase = basename($encryptedFileName);
        if (preg_match('/^[a-f0-9]{32}\.enc$/', $safeBase) !== 1) {
            return null;
        }

        $dir = $storageDir ?? (dirname(__DIR__, 2) . '/storage/encrypted');
        $path = $dir . DIRECTORY_SEPARATOR . $safeBase;
        if (!is_file($path) || !is_readable($path)) {
            return null;
        }

        $ciphertext = file_get_contents($path);
        if (!is_string($ciphertext) || $ciphertext === '') {
            return null;
        }

        $fileKey = self::unwrapKey($wrappedKeyHex);
        if ($fileKey === null) {
            return null;
        }

        $iv = @hex2bin($ivHex);
        $authTag = @hex2bin($authTagHex);
        if (!is_string($iv) || strlen($iv) !== self::IV_BYTES || !is_string($authTag) || strlen($authTag) !== self::TAG_BYTES) {
            return null;
        }

        $plaintext = openssl_decrypt(
            $ciphertext,
            self::CIPHER,
            $fileKey,
            OPENSSL_RAW_DATA,
            $iv,
            $authTag
        );

        return is_string($plaintext) ? $plaintext : null;
    }

    /**
     * Bungkus kunci AES per berkas dengan master key dari environment (di luar database & storage).
     */
    public static function wrapKey(string $fileKey): string
    {
        $masterKey = self::resolveMasterKey();
        $wrapIv = random_bytes(self::IV_BYTES);
        $wrapTag = '';

        $wrapped = openssl_encrypt(
            $fileKey,
            self::CIPHER,
            $masterKey,
            OPENSSL_RAW_DATA,
            $wrapIv,
            $wrapTag,
            '',
            self::TAG_BYTES
        );

        if ($wrapped === false || strlen($wrapTag) !== self::TAG_BYTES) {
            throw new RuntimeException('Gagal membungkus kunci AES dokumen.');
        }

        return bin2hex($wrapIv . $wrapTag . $wrapped);
    }

    /**
     * Buka bungkusan kunci AES per berkas menggunakan master key.
     */
    public static function unwrapKey(string $wrappedKeyHex): ?string
    {
        if (preg_match('/^[a-f0-9]+$/i', $wrappedKeyHex) !== 1 || (strlen($wrappedKeyHex) % 2) !== 0) {
            return null;
        }

        $raw = @hex2bin($wrappedKeyHex);
        $minLen = self::IV_BYTES + self::TAG_BYTES + self::KEY_BYTES;
        if (!is_string($raw) || strlen($raw) < $minLen) {
            return null;
        }

        $wrapIv = substr($raw, 0, self::IV_BYTES);
        $wrapTag = substr($raw, self::IV_BYTES, self::TAG_BYTES);
        $wrappedCipher = substr($raw, self::IV_BYTES + self::TAG_BYTES);

        $masterKey = self::resolveMasterKey();
        $unwrapped = openssl_decrypt(
            $wrappedCipher,
            self::CIPHER,
            $masterKey,
            OPENSSL_RAW_DATA,
            $wrapIv,
            $wrapTag
        );

        return (is_string($unwrapped) && strlen($unwrapped) === self::KEY_BYTES) ? $unwrapped : null;
    }

    private static function resolveMasterKey(): string
    {
        $appEnv = strtolower(trim((string) Env::get('APP_ENV', 'local')));
        $secret = trim((string) Env::get('APP_MASTER_KEY', ''));
        if ($secret === '') {
            $secret = trim((string) Env::get('APP_KEY', ''));
        }

        $devFallback = 'tandaku-pnj-tik-master-key-v1-secret';
        if ($secret === '' || $secret === $devFallback) {
            if (!in_array($appEnv, ['local', 'testing', 'dev', 'development'], true)) {
                throw new RuntimeException(
                    'Konfigurasi kunci enkripsi aplikasi (APP_KEY atau APP_MASTER_KEY) wajib diatur untuk lingkungan produksi.'
                );
            }
            $secret = $devFallback;
        } elseif (!in_array($appEnv, ['local', 'testing', 'dev', 'development'], true) && strlen($secret) < 16) {
            throw new RuntimeException(
                'Panjang APP_KEY / APP_MASTER_KEY tidak memenuhi standar minimum produksi (minimal 16 karakter).'
            );
        }

        return hash('sha256', 'TANDAKU-MASTER-KEY-v1:' . $secret, true);
    }
}
