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

    <!-- Custom CSS (Design Tokens & Layout) -->
    <link rel="stylesheet" href="/assets/css/style.css">
    <link rel="stylesheet" href="/assets/css/mahasiswa-prototype.css">
    <link rel="stylesheet" href="/assets/css/admin-monitoring.css">
    <link rel="stylesheet" href="/assets/css/admin-roles.css">
    <link rel="stylesheet" href="/assets/css/public-verification.css">
    <?php if (!empty($extraStyles) && is_array($extraStyles)): ?>
        <?php foreach ($extraStyles as $stylePath): ?>
            <?php if (is_string($stylePath) && $stylePath !== ''): ?>
                <link rel="stylesheet" href="<?= e($stylePath) ?>">
            <?php endif; ?>
        <?php endforeach; ?>
    <?php endif; ?>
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

        <!-- Area Konten Utama -->
        <div class="app-main">
            <!-- Topbar Panel -->
            <header class="app-topbar">
                <!-- Mobile Toggle Button -->
                <button type="button" class="btn-sidebar-toggle d-lg-none" id="sidebarToggle" aria-label="Buka Menu Navigasi">
                    <i class="fa-solid fa-bars"></i>
                </button>

                <?php
                $topbarSearchValue = is_string($_GET['q'] ?? null) ? $_GET['q'] : '';
                $topbarSearchAction = (isset($searchAction) && is_string($searchAction) && $searchAction !== '')
                    ? $searchAction
                    : '/dokumen';
                ?>
                <form action="<?= e($topbarSearchAction) ?>" method="get" class="topbar-search-wrapper ms-auto" role="search">
                    <i class="fa-solid fa-magnifying-glass topbar-search-icon" aria-hidden="true"></i>
                    <input 
                        type="search" 
                        name="q"
                        value="<?= e($topbarSearchValue) ?>"
                        class="topbar-search-input" 
                        placeholder="Cari dokumen, kode, atau hash..." 
                        aria-label="Cari dokumen, kode, atau hash"
                    >
                </form>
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
