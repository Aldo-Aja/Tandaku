<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($pageTitle ?? 'Portal Verifikasi Dokumen - Tandaku', ENT_QUOTES, 'UTF-8') ?></title>

    <!-- Favicon -->
    <link rel="icon" type="image/svg+xml" href="/assets/images/Logo_Tandaku.svg">

    <!-- Bootstrap 5 CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet" integrity="sha384-QWTKZyjpPEjISv5WaRU9OFeRpok6YctnYmDr5pNlyT2bRjXh0JMhjY6hW+ALEwIH" crossorigin="anonymous">

    <!-- Font Awesome Icons -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css" integrity="sha512-SnH5WK+bZxgPHs44uWIX+LLJAJ9/2PkPKZ5QiAj6Ta86w+fsb2TkcmfRyVX3pBnMFcV7oQPJkl9QevSCWr3W6A==" crossorigin="anonymous" referrerpolicy="no-referrer" />

    <!-- Custom CSS (Design Tokens & Layout) -->
    <link rel="stylesheet" href="/assets/css/style.css">
    <link rel="stylesheet" href="/assets/css/public-verification.css">
</head>
<body class="bg-app public-body">

    <header class="public-topbar">
        <div class="public-topbar-inner">
            <a href="/verifikasi" class="public-brand-link" aria-label="Beranda Portal Verifikasi Tandaku">
                <img src="/assets/images/Logo_Tandaku.svg" alt="Logo Tandaku" class="public-brand-logo">
                <span class="public-brand-name">Tandaku</span>
            </a>

            <a href="/login" class="btn-public-login">
                <i class="fa-solid fa-right-to-bracket" aria-hidden="true"></i>
                <span>Masuk ke Akun</span>
            </a>
        </div>
    </header>

    <main class="public-main-wrapper">
        <div class="public-content-container">
            <?php partial('alert'); ?>
            <?= $content ?? '' ?>
        </div>
    </main>

    <!-- Bootstrap 5 JS Bundle -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js" integrity="sha384-YvpcrYf0tY3lHB60NNkmXc5s9fDVZLESaAA55NDzOxhy9GkcIdslK1eN7N6jIeHz" crossorigin="anonymous"></script>

    <!-- App JS -->
    <script src="/assets/js/app.js"></script>
</body>
</html>
