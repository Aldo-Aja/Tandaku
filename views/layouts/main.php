<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($pageTitle ?? 'Tandaku - Tanda Tangan Digital Jurusan TIK PNJ', ENT_QUOTES, 'UTF-8') ?></title>
    
    <!-- Favicon -->
    <link rel="icon" type="image/svg+xml" href="/assets/images/Logo_Tandaku.svg">

    <!-- Bootstrap 5 CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet" integrity="sha384-QWTKZyjpPEjISv5WaRU9OFeRpok6YctnYmDr5pNlyT2bRjXh0JMhjY6hW+ALEwIH" crossorigin="anonymous">

    <!-- Font Awesome Icons -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css" integrity="sha512-SnH5WK+bZxgPHs44uWIX+LLJAJ9/2PkPKZ5QiAj6Ta86w+fsb2TkcmfRyVX3pBnMFcV7oQPJkl9QevSCWr3W6A==" crossorigin="anonymous" referrerpolicy="no-referrer" />

    <!-- Custom CSS (Design Tokens & Layout — dimuat sesuai role/halaman) -->
    <?php
    $loadedStyles = [
        '/assets/css/style.css',
        '/assets/css/mahasiswa-prototype.css',
    ];
    $currentLayoutRole = (string) ($userRole ?? \App\Helpers\Auth::role() ?? '');
    if (in_array($currentLayoutRole, ['super_admin', 'admin_prodi', 'admin_jurusan'], true)) {
        $loadedStyles[] = '/assets/css/admin-monitoring.css';
        $loadedStyles[] = '/assets/css/admin-roles.css';
    }
    if (($activeMenu ?? '') === 'verifikasi') {
        $loadedStyles[] = '/assets/css/public-verification.css';
    }
    if (!empty($extraStyles) && is_array($extraStyles)) {
        foreach ($extraStyles as $stylePath) {
            if (is_string($stylePath) && $stylePath !== '' && !in_array($stylePath, $loadedStyles, true)) {
                $loadedStyles[] = $stylePath;
            }
        }
    }
    $loadedStyles[] = '/assets/css/mobile-ui.css';
    ?>
    <?php foreach ($loadedStyles as $stylePath): ?>
        <link rel="stylesheet" href="<?= e($stylePath) ?>">
    <?php endforeach; ?>
</head>
<body class="bg-app">

    <?php
    if (!isset($unreadNotificationCount)) {
        $unreadNotificationCount = 0;
        $currentAuthUserId = \App\Helpers\Auth::id();
        if (
            $currentAuthUserId !== null
            && class_exists('\\App\\Models\\Notification')
            && method_exists('\\App\\Models\\Notification', 'countUnread')
        ) {
            try {
                $unreadNotificationCount = max(0, (int) \App\Models\Notification::countUnread($currentAuthUserId));
            } catch (\Throwable) {
                $unreadNotificationCount = 0;
            }
        }
    }
    ?>
    <div class="app-layout">
        <!-- Sidebar Kiri 250px -->
        <?php partial('sidebar', [
            'activeMenu'              => $activeMenu ?? 'dashboard',
            'userName'                => $userName ?? \App\Helpers\Session::get('user_name', 'Pengguna'),
            'userRole'                => $userRole ?? \App\Helpers\Auth::role(),
            'unreadNotificationCount' => (int) $unreadNotificationCount,
        ]); ?>
        <div class="sidebar-backdrop d-lg-none" id="sidebarBackdrop" aria-hidden="true"></div>

        <!-- Area Konten Utama -->
        <div class="app-main">
            <!-- Topbar Panel (Mobile/Tablet Toggle Only) -->
            <header class="app-topbar d-lg-none">
                <button type="button" class="btn-sidebar-toggle" id="sidebarToggle" aria-label="Buka Menu Navigasi" aria-expanded="false">
                    <i class="fa-solid fa-bars" aria-hidden="true"></i>
                </button>
                <a href="/dashboard" class="mobile-topbar-brand">
                    <img src="/assets/images/Logo_Tandaku.svg" alt="Logo Tandaku" class="mobile-topbar-logo" width="26" height="26">
                    <span class="mobile-topbar-title">Tandaku</span>
                </a>
                <a href="/notifikasi" class="mobile-topbar-notif" aria-label="Notifikasi">
                    <i class="fa-regular fa-bell" aria-hidden="true"></i>
                    <?php if ((int) $unreadNotificationCount > 0): ?>
                        <span class="mobile-topbar-badge"><?= (int) $unreadNotificationCount > 99 ? '99+' : (int) $unreadNotificationCount ?></span>
                    <?php endif; ?>
                </a>
            </header>

            <!-- Panel Konten Berlatar Putih Radius 12px -->
            <main class="app-content-container">
                <!-- Flash Alert Notifikasi -->
                <?php partial('alert'); ?>

                <!-- Konten Halaman Spesifik -->
                <?= $content ?? '' ?>
            </main>
        </div>
    </div>

    <!-- Bootstrap 5 JS Bundle -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js" integrity="sha384-YvpcrYf0tY3lHB60NNkmXc5s9fDVZLESaAA55NDzOxhy9GkcIdslK1eN7N6jIeHz" crossorigin="anonymous"></script>

    <!-- App JS -->
    <script src="/assets/js/app.js"></script>
    <?php if (!empty($extraScripts) && is_array($extraScripts)): ?>
        <?php foreach ($extraScripts as $scriptPath): ?>
            <?php if (is_string($scriptPath) && $scriptPath !== ''): ?>
                <script src="<?= e($scriptPath) ?>"></script>
            <?php endif; ?>
        <?php endforeach; ?>
    <?php endif; ?>
</body>
</html>
