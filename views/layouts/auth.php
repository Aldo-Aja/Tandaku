<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($pageTitle ?? 'Masuk - Tandaku', ENT_QUOTES, 'UTF-8') ?></title>
    
    <!-- Favicon -->
    <link rel="icon" type="image/svg+xml" href="/assets/images/Logo_Tandaku.svg">

    <!-- Bootstrap 5 CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet" integrity="sha384-QWTKZyjpPEjISv5WaRU9OFeRpok6YctnYmDr5pNlyT2bRjXh0JMhjY6hW+ALEwIH" crossorigin="anonymous">

    <!-- Font Awesome Icons (FA Icons) -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css" integrity="sha512-SnH5WK+bZxgPHs44uWIX+LLJAJ9/2PkPKZ5QiAj6Ta86w+fsb2TkcmfRyVX3pBnMFcV7oQPJkl9QevSCWr3W6A==" crossorigin="anonymous" referrerpolicy="no-referrer" />

    <!-- Custom CSS (Design Tokens & Styles) -->
    <link rel="stylesheet" href="/assets/css/style.css">
    <link rel="stylesheet" href="/assets/css/mahasiswa-prototype.css">
</head>
<body class="bg-app">

    <main class="auth-wrapper">
        <?= $content ?? '' ?>
    </main>

    <!-- Bootstrap 5 JS Bundle -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js" integrity="sha384-YvpcrYf0tY3lHB60NNkmXc5s9fDVZLESaAA55NDzOxhy9GkcIdslK1eN7N6jIeHz" crossorigin="anonymous"></script>

    <!-- App JS -->
    <script src="/assets/js/app.js"></script>
    <script>
      document.addEventListener('DOMContentLoaded', () => {
        const ssoBtn = document.getElementById('btnSsoLogin');
        const ssoFeedback = document.getElementById('ssoFeedback');
        if (ssoBtn && ssoFeedback) {
          ssoBtn.addEventListener('click', () => {
            const isHidden = ssoFeedback.classList.contains('d-none');
            ssoFeedback.classList.toggle('d-none', !isHidden);
            ssoBtn.setAttribute('aria-expanded', isHidden ? 'true' : 'false');
          });
        }

        const toggleBtn = document.getElementById('togglePassword');
        const pwdInput = document.getElementById('password');
        if (toggleBtn && pwdInput) {
          toggleBtn.addEventListener('click', () => {
            const willShow = pwdInput.getAttribute('type') === 'text';
            toggleBtn.setAttribute('aria-pressed', willShow ? 'true' : 'false');
          });
        }
      });
    </script>
</body>
</html>
