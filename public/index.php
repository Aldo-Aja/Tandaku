<?php

declare(strict_types=1);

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
    case '/pemantauan':
    case '/monitoring':
        $signingController = new \App\Controllers\SigningController();
        if ($method === 'POST') {
            $signingController->sign();
        } else {
            $signingController->index();
        }
        break;

    case '/pengesahan/detail':
        $signingController = new \App\Controllers\SigningController();
        $signingController->detail();
        break;

    case '/pengesahan/preview':
        $signingController = new \App\Controllers\SigningController();
        $signingController->previewPdf();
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

    case '/dokumen/unduh':
        $documentController = new \App\Controllers\DocumentController();
        $documentController->download();
        break;

    case '/peran':
    case '/roles':
    case '/role-management':
        $roleController = new \App\Controllers\RoleController();
        $roleController->index();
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

    default:
        http_response_code(404);
        echo "<h2 style='font-family: sans-serif; text-align: center; margin-top: 50px;'>404 - Halaman Tidak Ditemukan</h2>";
        break;
}
