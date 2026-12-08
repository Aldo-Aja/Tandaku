<?php

declare(strict_types=1);

namespace App\Helpers;

use App\Core\Env;

class Captcha
{
    // Kunci uji coba resmi dari Google reCAPTCHA v2 ("I'm not a robot" Checkbox)
    // Sumber resmi Google: https://developers.google.com/recaptcha/docs/faq
    public const GOOGLE_TEST_SITE_KEY   = '6LeIxAcTAAAAAJcZVRqyHh71UMIEGNQ_MXjiZKhI';
    public const GOOGLE_TEST_SECRET_KEY = '6LeIxAcTAAAAAGG-vFI1TnRWxMZNFuojJ4WifJWe';

    /**
     * Ambil provider captcha aktif ('recaptcha' atau 'mtcaptcha'). Default 'recaptcha'.
     */
    public static function getProvider(): string
    {
        $provider = strtolower(trim((string) Env::get('CAPTCHA_PROVIDER', 'recaptcha')));
        return $provider === 'mtcaptcha' ? 'mtcaptcha' : 'recaptcha';
    }

    /**
     * Ambil versi reCAPTCHA ('v2' atau 'v3'). Default 'v2'.
     */
    public static function getVersion(): string
    {
        $ver = strtolower(trim((string) Env::get('RECAPTCHA_VERSION', 'v2')));
        return $ver === 'v3' ? 'v3' : 'v2';
    }

    /**
     * Ambil skor minimum untuk reCAPTCHA v3 (0.0 - 1.0). Default 0.5.
     */
    public static function getMinScore(): float
    {
        $raw = (float) Env::get('RECAPTCHA_MIN_SCORE', '0.5');
        return ($raw >= 0.0 && $raw <= 1.0) ? $raw : 0.5;
    }

    /**
     * Ambil Site Key publik untuk komponen frontend (MED-06: tanpa fallback test key di produksi).
     */
    public static function getSiteKey(): string
    {
        if (self::getProvider() === 'mtcaptcha') {
            return trim((string) Env::get('MTCAPTCHA_SITE_KEY', ''));
        }
        $envKey = trim((string) Env::get('RECAPTCHA_SITE_KEY', ''));
        if ($envKey !== '') {
            return $envKey;
        }
        return strtolower(trim((string) Env::get('APP_ENV', 'local'))) === 'local'
            ? self::GOOGLE_TEST_SITE_KEY
            : '';
    }

    /**
     * Ambil Secret/Private Key untuk verifikasi sisi server (MED-06: fail-closed di luar APP_ENV=local).
     */
    public static function getSecretKey(): string
    {
        if (self::getProvider() === 'mtcaptcha') {
            return trim((string) Env::get('MTCAPTCHA_PRIVATE_KEY', ''));
        }
        $envSecret = trim((string) Env::get('RECAPTCHA_SECRET_KEY', ''));
        if ($envSecret !== '') {
            return $envSecret;
        }
        return strtolower(trim((string) Env::get('APP_ENV', 'local'))) === 'local'
            ? self::GOOGLE_TEST_SECRET_KEY
            : '';
    }

    /**
     * Verifikasi token respons CAPTCHA (Google reCAPTCHA v2/v3 atau MTCaptcha) ke server penyedia.
     */
    public static function verify(?string $response, ?string $expectedAction = null): bool
    {
        if (empty($response)) {
            return false;
        }

        if (self::getProvider() === 'mtcaptcha') {
            return self::verifyMtCaptcha($response);
        }

        $secret = self::getSecretKey();
        if (empty($secret)) {
            return false;
        }

        $url = 'https://www.google.com/recaptcha/api/siteverify';
        $postData = http_build_query([
            'secret'   => $secret,
            'response' => $response,
            'remoteip' => $_SERVER['REMOTE_ADDR'] ?? '',
        ]);

        $isLocal = Env::get('APP_ENV', 'local') === 'local';

        if (function_exists('curl_init')) {
            $ch = curl_init();
            curl_setopt_array($ch, [
                CURLOPT_URL            => $url,
                CURLOPT_POST           => true,
                CURLOPT_POSTFIELDS     => $postData,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT        => 8,
                // Hindari error SSL issuer pada lingkungan lokal Windows tanpa cacert
                CURLOPT_SSL_VERIFYPEER => !$isLocal,
            ]);
            $result = curl_exec($ch);
            curl_close($ch);
        } else {
            $options = [
                'http' => [
                    'header'  => "Content-type: application/x-www-form-urlencoded\r\n",
                    'method'  => 'POST',
                    'content' => $postData,
                    'timeout' => 8,
                ],
                'ssl' => [
                    'verify_peer' => !$isLocal,
                ],
            ];
            $context = stream_context_create($options);
            $result = @file_get_contents($url, false, $context);
        }

        if (!$result || !is_string($result)) {
            return false;
        }

        $data = json_decode($result, true);
        if (!is_array($data) || empty($data['success'])) {
            return false;
        }

        if (self::getVersion() === 'v3') {
            $score = isset($data['score']) ? (float) $data['score'] : 0.0;
            if ($score < self::getMinScore()) {
                return false;
            }
            if ($expectedAction !== null && $expectedAction !== '') {
                $action = (string) ($data['action'] ?? '');
                if ($action !== $expectedAction) {
                    return false;
                }
            }
        }

        return true;
    }

    /**
     * Verifikasi verifiedToken MTCaptcha melalui CheckToken API.
     */
    private static function verifyMtCaptcha(string $token): bool
    {
        $privateKey = self::getSecretKey();
        if ($privateKey === '') {
            return false;
        }

        $isLocal = Env::get('APP_ENV', 'local') === 'local';
        $query = http_build_query([
            'privatekey' => $privateKey,
            'token'      => $token,
        ]);

        $endpoints = [
            'https://service.mtcaptcha.com/mtcv1/api/checktoken?' . $query,
            'https://service2.mtcaptcha.com/mtcv1/api/checktoken?' . $query,
        ];

        foreach ($endpoints as $url) {
            $result = self::httpGet($url, !$isLocal);
            if (!is_string($result) || $result === '') {
                continue;
            }
            $data = json_decode($result, true);
            if (is_array($data)) {
                return !empty($data['success']);
            }
        }

        return false;
    }

    private static function httpGet(string $url, bool $verifySsl): ?string
    {
        if (function_exists('curl_init')) {
            $ch = curl_init();
            curl_setopt_array($ch, [
                CURLOPT_URL            => $url,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT        => 8,
                CURLOPT_SSL_VERIFYPEER => $verifySsl,
            ]);
            $result = curl_exec($ch);
            curl_close($ch);
            return is_string($result) ? $result : null;
        }

        $context = stream_context_create([
            'http' => ['method' => 'GET', 'timeout' => 8],
            'ssl'  => ['verify_peer' => $verifySsl],
        ]);
        $result = @file_get_contents($url, false, $context);
        return is_string($result) ? $result : null;
    }
}
