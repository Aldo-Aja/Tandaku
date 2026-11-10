// Tandaku frontend script
document.addEventListener('DOMContentLoaded', () => {
  // Toggle visibilitas kata sandi
  const toggleBtn = document.getElementById('togglePassword');
  const passwordInput = document.getElementById('password');

  if (toggleBtn && passwordInput) {
    toggleBtn.addEventListener('click', () => {
      const isPassword = passwordInput.getAttribute('type') === 'password';
      passwordInput.setAttribute('type', isPassword ? 'text' : 'password');

      const eyeIcon = toggleBtn.querySelector('.icon-eye');
      const eyeOffIcon = toggleBtn.querySelector('.icon-eye-off');

      if (eyeIcon && eyeOffIcon) {
        if (isPassword) {
          eyeIcon.classList.add('d-none');
          eyeOffIcon.classList.remove('d-none');
          toggleBtn.setAttribute('aria-label', 'Sembunyikan kata sandi');
        } else {
          eyeIcon.classList.remove('d-none');
          eyeOffIcon.classList.add('d-none');
          toggleBtn.setAttribute('aria-label', 'Tampilkan kata sandi');
        }
      }
    });
  }

  // Loading state tombol submit
  const loginForm = document.getElementById('loginForm');
  const submitBtn = document.getElementById('submitBtn');

  if (loginForm && submitBtn) {
    loginForm.addEventListener('submit', () => {
      const btnText = submitBtn.querySelector('.btn-text');
      const btnSpinner = submitBtn.querySelector('.btn-spinner');

      if (btnSpinner && btnText) {
        btnText.textContent = 'Memproses...';
        btnSpinner.classList.remove('d-none');
        submitBtn.setAttribute('disabled', 'disabled');
      }
    });
  }

  // Toggle sidebar mobile
  const sidebarToggle = document.getElementById('sidebarToggle');
  const appSidebar = document.querySelector('.app-sidebar');

  if (sidebarToggle && appSidebar) {
    sidebarToggle.addEventListener('click', () => {
      appSidebar.classList.toggle('show');
    });

    // Tutup sidebar saat klik di luar
    document.addEventListener('click', (e) => {
      if (!appSidebar.contains(e.target) && !sidebarToggle.contains(e.target) && appSidebar.classList.contains('show')) {
        appSidebar.classList.remove('show');
      }
    });
  }
});
