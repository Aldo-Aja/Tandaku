<?php

declare(strict_types=1);

// Seragamkan zona waktu aplikasi ke WIB (Asia/Jakarta)
date_default_timezone_set('Asia/Jakarta');

// Security Headers Global (HSTS, CSP, X-Content-Type-Options, X-Frame-Options, Referrer-Policy)
if (!headers_sent()) {
    header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
    header(
        "Content-Security-Policy: default-src 'self'; "
        . "script-src 'self' 'unsafe-inline' https://cdn.jsdelivr.net https://cdnjs.cloudflare.com https://www.google.com https://www.gstatic.com; "
        . "style-src 'self' 'unsafe-inline' https://cdn.jsdelivr.net https://cdnjs.cloudflare.com https://fonts.googleapis.com; "
        . "font-src 'self' data: https://cdnjs.cloudflare.com https://fonts.gstatic.com; "
        . "img-src 'self' data: blob:; "
        . "connect-src 'self' blob:; "
        . "frame-src 'self' blob: https://www.google.com; "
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

// Error reporting
$debug = \App\Core\Env::get('APP_DEBUG', 'false') === 'true';
if ($debug) {
    ini_set('display_errors', '1');
    ini_set('display_startup_errors', '1');
    error_reporting(E_ALL);
} else {
    ini_set('display_errors', '0');
    error_reporting(0);
}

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
        $authController->logout();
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

    case '/alat-pdf':
        $pdfToolController = new \App\Controllers\PdfToolController();
        $pdfToolController->index();
        break;

    case '/alat-pdf/compress':
        $pdfToolController = new \App\Controllers\PdfToolController();
        if ($method === 'POST') {
            $pdfToolController->compress();
        } else {
            header('Location: /alat-pdf?tab=compress');
            exit;
        }
        break;

    case '/alat-pdf/merge':
        $pdfToolController = new \App\Controllers\PdfToolController();
        if ($method === 'POST') {
            $pdfToolController->merge();
        } else {
            header('Location: /alat-pdf?tab=merge');
            exit;
        }
        break;

    case '/alat-pdf/unduh':
        $pdfToolController = new \App\Controllers\PdfToolController();
        $pdfToolController->download();
        break;

    default:
        http_response_code(404);
        echo "<h2 style='font-family: sans-serif; text-align: center; margin-top: 50px;'>404 - Halaman Tidak Ditemukan</h2>";
        break;
}
