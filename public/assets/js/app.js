// Tandaku frontend script
document.addEventListener('DOMContentLoaded', () => {
  // Pindahkan seluruh modal Bootstrap ke direct child <body> agar tidak pernah
  // terperangkap stacking context / overflow-x: clip (.app-main) pada viewport mobile
  document.querySelectorAll('.app-content-container .modal').forEach((modalEl) => {
    if (modalEl.parentElement !== document.body) {
      document.body.appendChild(modalEl);
    }
  });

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

  // Toggle sidebar mobile + backdrop + scroll lock
  const sidebarToggle = document.getElementById('sidebarToggle');
  const sidebarClose = document.getElementById('sidebarClose');
  const sidebarBackdrop = document.getElementById('sidebarBackdrop');
  const appSidebar = document.querySelector('.app-sidebar');

  if (sidebarToggle && appSidebar) {
    const drawerViewport = window.matchMedia('(max-width: 991.98px)');
    const appMain = sidebarToggle.closest('.app-main');

    const setSidebarOpen = (open) => {
      const wasOpen = appSidebar.classList.contains('show');
      appSidebar.classList.toggle('show', open);
      appSidebar.inert = drawerViewport.matches && !open;
      if (appMain) {
        appMain.inert = open;
      }
      if (sidebarBackdrop) {
        sidebarBackdrop.classList.toggle('show', open);
      }
      document.body.classList.toggle('sidebar-open', open);
      sidebarToggle.setAttribute('aria-expanded', open ? 'true' : 'false');

      if (open) {
        sidebarClose?.focus();
      } else if (wasOpen && drawerViewport.matches) {
        sidebarToggle.focus();
      }
    };

    setSidebarOpen(false);
    drawerViewport.addEventListener('change', () => setSidebarOpen(false));

    sidebarToggle.addEventListener('click', (e) => {
      e.stopPropagation();
      setSidebarOpen(!appSidebar.classList.contains('show'));
    });

    if (sidebarClose) {
      sidebarClose.addEventListener('click', () => setSidebarOpen(false));
    }

    if (sidebarBackdrop) {
      sidebarBackdrop.addEventListener('click', () => setSidebarOpen(false));
    }

    // Tutup sidebar saat klik di luar
    document.addEventListener('click', (e) => {
      if (!appSidebar.contains(e.target) && !sidebarToggle.contains(e.target) && appSidebar.classList.contains('show')) {
        setSidebarOpen(false);
      }
    });

    document.addEventListener('keydown', (e) => {
      if (e.key === 'Escape' && appSidebar.classList.contains('show')) {
        setSidebarOpen(false);
      }
    });
  }

  // Dropup menu akun di footer sidebar
  const profileMenu = document.getElementById('sidebarProfileMenu');
  const profileTrigger = document.getElementById('sidebarProfileTrigger');
  const profilePopover = document.getElementById('sidebarProfilePopover');

  if (profileMenu && profileTrigger && profilePopover) {
    const setProfileMenuOpen = (open) => {
      profilePopover.hidden = !open;
      profileTrigger.setAttribute('aria-expanded', open ? 'true' : 'false');
    };

    profileTrigger.addEventListener('click', (e) => {
      e.stopPropagation();
      const isCurrentlyOpen = profileTrigger.getAttribute('aria-expanded') === 'true';
      setProfileMenuOpen(!isCurrentlyOpen);
    });

    document.addEventListener('click', (e) => {
      if (!profileMenu.contains(e.target) && !profilePopover.hidden) {
        setProfileMenuOpen(false);
      }
    });

    document.addEventListener('keydown', (e) => {
      if (e.key === 'Escape' && !profilePopover.hidden) {
        setProfileMenuOpen(false);
        profileTrigger.focus();
      }
    });
  }

  // Expandable search icon -> bar di mobile (<= 767.98px)
  document.querySelectorAll('[data-header-search]').forEach((container) => {
    const toggleBtn = container.querySelector('[data-header-search-toggle]');
    const closeBtn = container.querySelector('[data-header-search-close]');
    const searchInput = container.querySelector('.topbar-search-input');

    const setExpanded = (expanded, focusTarget) => {
      container.classList.toggle('is-expanded', expanded);
      if (toggleBtn) {
        toggleBtn.setAttribute('aria-expanded', expanded ? 'true' : 'false');
      }
      if (focusTarget && typeof focusTarget.focus === 'function') {
        focusTarget.focus();
      }
    };

    if (toggleBtn) {
      toggleBtn.addEventListener('click', (e) => {
        e.stopPropagation();
        setExpanded(true, searchInput);
      });
    }

    if (closeBtn) {
      closeBtn.addEventListener('click', () => {
        setExpanded(false, toggleBtn);
      });
    }

    if (searchInput) {
      searchInput.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') {
          setExpanded(false, toggleBtn);
        }
      });
    }

    document.addEventListener('click', (e) => {
      if (
        container.classList.contains('is-expanded') &&
        !container.contains(e.target) &&
        (!searchInput || searchInput.value.trim() === '')
      ) {
        setExpanded(false, null);
      }
    });
  });

  // Lompat halaman pagination: otomatis clamp ke [1..maxPage] tanpa notifikasi penolakan
  document.querySelectorAll('[data-pagination-jump]').forEach((form) => {
    const input = form.querySelector('.pagination-jump-input');
    const maxPage = Math.max(1, parseInt(form.getAttribute('data-max-page') || '1', 10) || 1);
    if (!input) return;

    const initialValue = input.value;

    const clampValue = () => {
      const parsed = parseInt((input.value || '').replace(/[^\d]/g, ''), 10);
      if (Number.isNaN(parsed) || parsed < 1) {
        input.value = '1';
      } else if (parsed > maxPage) {
        input.value = String(maxPage);
      } else {
        input.value = String(parsed);
      }
      return input.value;
    };

    input.addEventListener('input', () => {
      input.value = input.value.replace(/[^\d]/g, '');
    });

    form.addEventListener('submit', () => {
      clampValue();
    });

    input.addEventListener('change', () => {
      const clamped = clampValue();
      if (clamped !== initialValue) {
        form.submit();
      }
    });
  });
});
