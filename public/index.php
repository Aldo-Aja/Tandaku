<?php

declare(strict_types=1);

// Seragamkan zona waktu aplikasi ke WIB (Asia/Jakarta)
date_default_timezone_set('Asia/Jakarta');

// Security Headers Global (CSP, X-Content-Type-Options, X-Frame-Options, Referrer-Policy; HSTS hanya saat HTTPS)
if (!headers_sent()) {
    $isHttps = (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off')
        || ((int) ($_SERVER['SERVER_PORT'] ?? 0) === 443)
        || (strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https');
    if ($isHttps) {
        header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
    }
    header(
        "Content-Security-Policy: default-src 'self'; "
        . "script-src 'self' 'unsafe-inline' https://cdn.jsdelivr.net https://cdnjs.cloudflare.com https://www.google.com https://www.gstatic.com https://service.mtcaptcha.com https://service2.mtcaptcha.com; "
        . "style-src 'self' 'unsafe-inline' https://cdn.jsdelivr.net https://cdnjs.cloudflare.com https://fonts.googleapis.com https://service.mtcaptcha.com https://service2.mtcaptcha.com; "
        . "font-src 'self' data: https://cdnjs.cloudflare.com https://fonts.gstatic.com; "
        . "img-src 'self' data: blob: https://service.mtcaptcha.com https://service2.mtcaptcha.com; "
        . "connect-src 'self' blob: https://service.mtcaptcha.com https://service2.mtcaptcha.com; "
        . "frame-src 'self' blob: https://www.google.com https://service.mtcaptcha.com https://service2.mtcaptcha.com; "
        . "worker-src 'self' blob:; "
        . "object-src 'self' blob:; "
        . "base-uri 'self'; "
        . "form-action 'self'; "
        . "frame-ancestors 'self'"
    );
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: SAMEORIGIN');
    header('Referrer-Policy: strict-origin-when-cross-origin');
}

// Handle file statis built-in server
if (php_sapi_name() === 'cli-server') {
    $path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
    $file = __DIR__ . $path;
    if (is_file($file)) {
        return false;
    }
}

// Autoloader & helpers
require_once dirname(__DIR__) . '/app/Helpers/functions.php';

$composerAutoload = dirname(__DIR__) . '/vendor/autoload.php';
if (file_exists($composerAutoload)) {
    require_once $composerAutoload;
} else {
    // Fallback PSR-4 autoloader
    spl_autoload_register(function ($class) {
        $prefix = 'App\\';
        $baseDir = dirname(__DIR__) . '/app/';
        $len = strlen($prefix);
        if (strncmp($prefix, $class, $len) !== 0) {
            return;
        }
        $relativeClass = substr($class, $len);
        $file = $baseDir . str_replace('\\', '/', $relativeClass) . '.php';
        if (file_exists($file)) {
            require $file;
        }
    });
}

// Konfigurasi environment
\App\Core\Env::load(dirname(__DIR__) . '/.env');

// Inisialisasi sesi
\App\Helpers\Session::start();

// Error reporting & penanganan eksepsi global (AGENTS.md §6: tanpa stack trace di produksi)
$debug = \App\Core\Env::get('APP_DEBUG', 'false') === 'true';
if ($debug) {
    ini_set('display_errors', '1');
    ini_set('display_startup_errors', '1');
    error_reporting(E_ALL);
} else {
    ini_set('display_errors', '0');
    ini_set('display_startup_errors', '0');
    ini_set('log_errors', '1');
    error_reporting(E_ALL & ~E_DEPRECATED & ~E_STRICT);
}

set_exception_handler(static function (\Throwable $e) use ($debug): void {
    error_log(sprintf('[Tandaku Unhandled Exception] %s in %s:%d', $e->getMessage(), $e->getFile(), $e->getLine()));
    if (!headers_sent()) {
        http_response_code(500);
        header('Content-Type: text/html; charset=UTF-8');
    }
    if ($debug) {
        echo '<pre style="font-family:monospace;padding:24px;">'
            . htmlspecialchars((string) $e, ENT_QUOTES, 'UTF-8')
            . '</pre>';
        return;
    }
    echo '<!DOCTYPE html><html lang="id"><head><meta charset="UTF-8"><title>500 - Gangguan Sistem</title></head>'
        . '<body style="font-family:sans-serif;text-align:center;margin-top:64px;color:#1f2937;">'
        . '<h2>500 - Terjadi Gangguan pada Server</h2>'
        . '<p style="color:#6b7280;">Permintaan Anda belum dapat diproses saat ini. Silakan coba beberapa saat lagi atau hubungi administrator.</p>'
        . '</body></html>';
});

// Router aplikasi
$uri = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$method = $_SERVER['REQUEST_METHOD'];

// Normalisasi URL
if ($uri !== '/' && str_ends_with($uri, '/')) {
    $uri = rtrim($uri, '/');
}

switch ($uri) {
    case '':
    case '/':
        header('Location: /login');
        exit;

    case '/login':
        $authController = new \App\Controllers\AuthController();
        if ($method === 'POST') {
            $authController->login();
        } else {
            $authController->showLogin();
        }
        break;

    case '/logout':
        $authController = new \App\Controllers\AuthController();
        if ($method === 'POST') {
            $authController->logout();
        } else {
            header('Location: ' . (\App\Helpers\Auth::check() ? '/dashboard' : '/login'));
            exit;
        }
        break;

    case '/dashboard':
        $dashboardController = new \App\Controllers\DashboardController();
        $dashboardController->index();
        break;

    case '/pelacakan':
        $trackingController = new \App\Controllers\TrackingController();
        $trackingController->index();
        break;

    case '/pelacakan/detail':
        $trackingController = new \App\Controllers\TrackingController();
        $trackingController->detail();
        break;

    case '/audit-trail':
        $auditController = new \App\Controllers\AuditController();
        $auditController->index();
        break;

    case '/audit-trail/durasi-dosen':
        $auditController = new \App\Controllers\AuditController();
        $auditController->signerDurations();
        break;

    case '/audit-trail/riwayat':
        $auditController = new \App\Controllers\AuditController();
        $auditController->logs();
        break;

    case '/template-admin':
        $tplAdminController = new \App\Controllers\TemplateAdminController();
        $tplAdminController->index();
        break;

    case '/template-admin/store':
        $tplAdminController = new \App\Controllers\TemplateAdminController();
        if ($method === 'POST') {
            $tplAdminController->store();
        } else {
            header('Location: /template-admin');
            exit;
        }
        break;

    case '/template-admin/editor':
        $tplAdminController = new \App\Controllers\TemplateAdminController();
        $tplAdminController->editor();
        break;

    case '/template-admin/raw-pdf':
        $tplAdminController = new \App\Controllers\TemplateAdminController();
        $tplAdminController->rawPdf();
        break;

    case '/template-admin/preview-filled':
        $tplAdminController = new \App\Controllers\TemplateAdminController();
        $tplAdminController->previewFilled();
        break;

    case '/template-admin/save-fields':
        $tplAdminController = new \App\Controllers\TemplateAdminController();
        if ($method === 'POST') {
            $tplAdminController->saveFields();
        } else {
            header('Location: /template-admin');
            exit;
        }
        break;

    case '/template-admin/publish':
        $tplAdminController = new \App\Controllers\TemplateAdminController();
        if ($method === 'POST') {
            $tplAdminController->togglePublish();
        } else {
            header('Location: /template-admin');
            exit;
        }
        break;

    case '/template-admin/delete':
        $tplAdminController = new \App\Controllers\TemplateAdminController();
        if ($method === 'POST') {
            $tplAdminController->delete();
        } else {
            header('Location: /template-admin');
            exit;
        }
        break;

    case '/revisi':
    case '/catatan-revisi':
        $revisionController = new \App\Controllers\RevisionController();
        if ($method === 'POST') {
            $revisionController->submit();
        } else {
            $revisionController->index();
        }
        break;

    case '/pengesahan':
    case '/antrean':
        $signingController = new \App\Controllers\SigningController();
        if ($method === 'POST') {
            $signingController->sign();
        } else {
            $signingController->index();
        }
        break;

    case '/pemantauan':
    case '/monitoring':
        $signingController = new \App\Controllers\SigningController();
        $signingController->monitoring();
        break;

    case '/pengesahan/detail':
        $signingController = new \App\Controllers\SigningController();
        $signingController->detail();
        break;

    case '/pengesahan/preview':
        $signingController = new \App\Controllers\SigningController();
        $signingController->previewPdf();
        break;

    case '/pengesahan/qr-preview':
        $signingController = new \App\Controllers\SigningController();
        $signingController->qrPreview();
        break;

    case '/pengesahan/sign':
        $signingController = new \App\Controllers\SigningController();
        if ($method === 'POST') {
            $signingController->sign();
        } else {
            $signingController->index();
        }
        break;

    case '/pengesahan/bulk':
        $signingController = new \App\Controllers\SigningController();
        if ($method === 'POST') {
            $signingController->bulkSign();
        } else {
            $signingController->index();
        }
        break;

    case '/pengesahan/revisi':
    case '/pengesahan/tolak':
        $signingController = new \App\Controllers\SigningController();
        if ($method === 'POST') {
            $signingController->reject();
        } else {
            $signingController->index();
        }
        break;

    case '/pemantauan/ingatkan':
    case '/pengesahan/ingatkan':
        $signingController = new \App\Controllers\SigningController();
        if ($method === 'POST') {
            $signingController->sendReminder();
        } else {
            $signingController->index();
        }
        break;

    case '/dokumen':
        $documentController = new \App\Controllers\DocumentController();
        $documentController->index();
        break;

    case '/dokumen/terima':
        $documentController = new \App\Controllers\DocumentController();
        if ($method === 'POST') {
            $documentController->acceptIncoming();
        } else {
            header('Location: /dokumen');
            exit;
        }
        break;

    case '/dokumen/unduh':
        $documentController = new \App\Controllers\DocumentController();
        $documentController->download();
        break;

    case '/dokumen/unduh-kustom':
        $documentController = new \App\Controllers\DocumentController();
        if ($method === 'POST') {
            $documentController->downloadCustom();
        } else {
            header('Location: /dokumen');
            exit;
        }
        break;

    case '/dokumen/pratinjau':
        $documentController = new \App\Controllers\DocumentController();
        if (method_exists($documentController, 'preview')) {
            $documentController->preview();
        } else {
            $documentController->download();
        }
        break;

    case '/profil':
    case '/pengaturan-profil':
        $profileController = new \App\Controllers\ProfileController();
        $profileController->index();
        break;

    case '/profil/update':
        $profileController = new \App\Controllers\ProfileController();
        if ($method === 'POST') {
            $profileController->updateProfile();
        } else {
            header('Location: /profil');
            exit;
        }
        break;

    case '/profil/password':
        $profileController = new \App\Controllers\ProfileController();
        if ($method === 'POST') {
            $profileController->updatePassword();
        } else {
            header('Location: /profil');
            exit;
        }
        break;

    case '/notifikasi':
    case '/pesan-notifikasi':
        $notificationController = new \App\Controllers\NotificationController();
        $notificationController->index();
        break;

    case '/notifikasi/baca':
        $notificationController = new \App\Controllers\NotificationController();
        if ($method === 'POST') {
            $notificationController->markRead();
        } else {
            header('Location: /notifikasi');
            exit;
        }
        break;

    case '/notifikasi/buka':
        $notificationController = new \App\Controllers\NotificationController();
        if ($method === 'POST') {
            $notificationController->open();
        } else {
            header('Location: /notifikasi');
            exit;
        }
        break;

    case '/notifikasi/baca-semua':
        $notificationController = new \App\Controllers\NotificationController();
        if ($method === 'POST') {
            $notificationController->markAllRead();
        } else {
            header('Location: /notifikasi');
            exit;
        }
        break;

    case '/peran':
    case '/roles':
    case '/role-management':
    case '/manajemen-user':
        $roleController = new \App\Controllers\RoleController();
        $roleController->index();
        break;

    case '/peran/mahasiswa':
        $roleController = new \App\Controllers\RoleController();
        $roleController->mahasiswa();
        break;

    case '/peran/mahasiswa/tambah':
        $roleController = new \App\Controllers\RoleController();
        if ($method === 'POST') {
            $roleController->storeMahasiswa();
        } else {
            $roleController->createMahasiswa();
        }
        break;

    case '/peran/mahasiswa/edit':
        $roleController = new \App\Controllers\RoleController();
        if ($method === 'POST') {
            $roleController->updateMahasiswa();
        } else {
            $roleController->editMahasiswa();
        }
        break;

    case '/peran/dosen':
        $roleController = new \App\Controllers\RoleController();
        $roleController->dosen();
        break;

    case '/peran/dosen/tambah':
        $roleController = new \App\Controllers\RoleController();
        if ($method === 'POST') {
            $roleController->storeDosen();
        } else {
            $roleController->createDosen();
        }
        break;

    case '/peran/dosen/edit':
        $roleController = new \App\Controllers\RoleController();
        if ($method === 'POST') {
            $roleController->updateDosen();
        } else {
            $roleController->editDosen();
        }
        break;

    case '/peran/admin':
        $roleController = new \App\Controllers\RoleController();
        $roleController->admins();
        break;

    case '/peran/admin/tambah':
        $roleController = new \App\Controllers\RoleController();
        if ($method === 'POST') {
            $roleController->storeAdmin();
        } else {
            $roleController->createAdmin();
        }
        break;

    case '/peran/admin/edit':
        $roleController = new \App\Controllers\RoleController();
        if ($method === 'POST') {
            $roleController->updateAdmin();
        } else {
            $roleController->editAdmin();
        }
        break;

    case '/peran/status':
        $roleController = new \App\Controllers\RoleController();
        if ($method === 'POST') {
            $roleController->updateStatus();
        } else {
            header('Location: /peran');
            exit;
        }
        break;

    case '/peran/hak-akses':
        $roleController = new \App\Controllers\RoleController();
        if ($method === 'POST') {
            $roleController->updatePermissions();
        } else {
            header('Location: /peran');
            exit;
        }
        break;

    case '/master-ttd':
    case '/master-ttd-pin':
        $masterTtdController = new \App\Controllers\MasterTtdController();
        $masterTtdController->index();
        break;

    case '/master-ttd/ttd':
        $masterTtdController = new \App\Controllers\MasterTtdController();
        if ($method === 'POST') {
            $masterTtdController->updateSignature();
        } else {
            $masterTtdController->index();
        }
        break;

    case '/master-ttd/pin':
        $masterTtdController = new \App\Controllers\MasterTtdController();
        if ($method === 'POST') {
            $masterTtdController->updatePin();
        } else {
            $masterTtdController->index();
        }
        break;

    case '/master-ttd/pin/reset':
        $masterTtdController = new \App\Controllers\MasterTtdController();
        if ($method === 'POST') {
            $masterTtdController->resetPin();
        } else {
            $masterTtdController->index();
        }
        break;

    case '/ajukan/instant':
        $documentController = new \App\Controllers\DocumentController();
        if ($method === 'POST') {
            $documentController->submitInstant();
        } else {
            $documentController->templates();
        }
        break;

    case '/ajukan/unduh':
        $documentController = new \App\Controllers\DocumentController();
        $documentController->downloadTemplate();
        break;

    case '/ajukan':
    case '/ajukan-ttd':
    case '/templates':
        $documentController = new \App\Controllers\DocumentController();
        if ($method === 'POST') {
            $documentController->store();
        } else {
            $documentController->templates();
        }
        break;

    case '/minta':
    case '/meminta':
    case '/ajukan/form':
        $documentController = new \App\Controllers\DocumentController();
        if ($method === 'POST') {
            $documentController->store();
        } else {
            $documentController->create();
        }
        break;

    case '/verifikasi':
    case '/verifikasi-publik':
        $verificationController = new \App\Controllers\VerificationController();
        if ($method === 'POST') {
            $verificationController->verify();
        } else {
            $verificationController->index();
        }
        break;

    default:
        http_response_code(404);
        echo "<h2 style='font-family: sans-serif; text-align: center; margin-top: 50px;'>404 - Halaman Tidak Ditemukan</h2>";
        break;
}
