/**
 * Tandaku Admin: Role Management, Tambah/Edit Akun, & Modal Deactive Akun
 */
document.addEventListener('DOMContentLoaded', function () {
  /* 1. Modal Deactive Akun? (#modalDeactiveAccount) */
  var deactiveModal = document.getElementById('modalDeactiveAccount');
  var deactiveUserIdInput = document.getElementById('deactiveTargetUserId');
  var deactiveUserGroupInput = document.getElementById('deactiveTargetGroup');
  var deactiveUserNameEl = document.getElementById('deactiveTargetUserName');

  document.querySelectorAll('[data-deactive-user-id]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var uid = btn.getAttribute('data-deactive-user-id') || '';
      var uname = btn.getAttribute('data-deactive-user-name') || 'pengguna ini';
      var ugroup = btn.getAttribute('data-deactive-user-group') || 'mahasiswa';

      if (deactiveUserIdInput) {
        deactiveUserIdInput.value = uid;
      }
      if (deactiveUserGroupInput) {
        deactiveUserGroupInput.value = ugroup;
      }
      if (deactiveUserNameEl) {
        deactiveUserNameEl.textContent = uname;
      }
    });
  });

  if (deactiveModal) {
    deactiveModal.addEventListener('show.bs.modal', function (event) {
      var trigger = event && event.relatedTarget ? event.relatedTarget : null;
      if (!trigger) {
        return;
      }
      var uid = trigger.getAttribute('data-deactive-user-id') || '';
      var uname = trigger.getAttribute('data-deactive-user-name') || 'pengguna ini';
      var ugroup = trigger.getAttribute('data-deactive-user-group') || 'mahasiswa';

      if (deactiveUserIdInput) {
        deactiveUserIdInput.value = uid;
      }
      if (deactiveUserGroupInput) {
        deactiveUserGroupInput.value = ugroup;
      }
      if (deactiveUserNameEl) {
        deactiveUserNameEl.textContent = uname;
      }
    });
  }

  /* 2. Toggle Jabatan & PIN Mahasiswa Berpangkat vs Mahasiswa Biasa */
  var accountInfoSection = document.getElementById('accountInfoSection');
  var roleSelect = document.getElementById('userRoleSelect');
  var positionSection = document.getElementById('positionFieldsSection');
  var pinFieldsSection = document.getElementById('pinFieldsSection');
  var positionName = document.getElementById('positionName');
  var validFrom = document.getElementById('validFrom');
  var validUntil = document.getElementById('validUntil');
  var downgradeNotice = document.getElementById('downgradePositionNotice');
  var pinSectionNumber = document.getElementById('pinSectionNumber');
  var nimDefaultPinPreview = document.getElementById('nimDefaultPinPreview');

  var deriveMiddleNimPin = function (rawNim) {
    var digits = String(rawNim || '').replace(/\D+/g, '');
    if (digits.length < 6) {
      return '';
    }
    if (digits.length === 10) {
      return digits.slice(3, 9);
    }
    var start = Math.floor((digits.length - 6) / 2);
    return digits.slice(start, start + 6);
  };

  var updateNimDefaultPinPreview = function () {
    if (!nimDefaultPinPreview || !roleSelect) {
      return;
    }
    var nimEl = document.getElementById('userNimNip');
    var isBerpangkat = roleSelect.value === 'mahasiswa_berpangkat';
    var digits = String(nimEl ? nimEl.value : '').replace(/\D+/g, '');
    if (!isBerpangkat || digits.length !== 10) {
      nimDefaultPinPreview.classList.add('d-none');
      nimDefaultPinPreview.textContent = '';
      return;
    }
    var derived = deriveMiddleNimPin(digits);
    nimDefaultPinPreview.textContent = '';
    var labelSpan = document.createElement('span');
    labelSpan.textContent = 'Pratinjau PIN default dari NIM ' + digits + ': ';
    var codeEl = document.createElement('code');
    codeEl.className = 'font-mono fw-semibold';
    codeEl.textContent = derived;
    nimDefaultPinPreview.appendChild(labelSpan);
    nimDefaultPinPreview.appendChild(codeEl);
    nimDefaultPinPreview.classList.remove('d-none');
  };

  if (roleSelect && positionSection) {
    var syncRolePositionUI = function () {
      var isBerpangkat = roleSelect.value === 'mahasiswa_berpangkat';
      positionSection.classList.toggle('d-none', !isBerpangkat);
      if (pinFieldsSection) {
        pinFieldsSection.classList.toggle('d-none', !isBerpangkat);
      }
      if (accountInfoSection) {
        accountInfoSection.classList.toggle('role-form-section-last', !isBerpangkat);
      }
      if (positionName) positionName.required = isBerpangkat;
      if (validFrom) validFrom.required = isBerpangkat;
      if (validUntil) validUntil.required = isBerpangkat;
      if (!isBerpangkat) {
        var pinEl = document.getElementById('userPin');
        if (pinEl) {
          pinEl.value = '';
          pinEl.classList.remove('is-invalid');
          pinEl.removeAttribute('aria-invalid');
        }
      }
      if (downgradeNotice) {
        downgradeNotice.classList.toggle('d-none', isBerpangkat);
      }
      if (pinSectionNumber) {
        pinSectionNumber.textContent = '3';
      }
      updateNimDefaultPinPreview();
    };
    roleSelect.addEventListener('change', syncRolePositionUI);
    var nimPreviewInput = document.getElementById('userNimNip');
    if (nimPreviewInput) {
      nimPreviewInput.addEventListener('input', updateNimDefaultPinPreview);
    }
    syncRolePositionUI();
  }

  /* 2b. Dropdown Jabatan Dosen + Opsi Ketik Sendiri */
  var dosenPosSelect = document.getElementById('dosenPositionSelect');
  var dosenPosCustom = document.getElementById('dosenPositionCustomInput');
  if (dosenPosSelect && positionName) {
    var syncDosenPositionValue = function (shouldFocusCustom) {
      var isCustom = dosenPosSelect.value === '__custom__';
      if (dosenPosCustom) {
        dosenPosCustom.classList.toggle('d-none', !isCustom);
        if (isCustom) {
          positionName.value = (dosenPosCustom.value || '').trim();
          if (shouldFocusCustom) {
            dosenPosCustom.focus();
          }
        } else {
          dosenPosCustom.value = '';
          positionName.value = (dosenPosSelect.value || '').trim();
        }
      } else {
        positionName.value = isCustom ? '' : (dosenPosSelect.value || '').trim();
      }
    };
    dosenPosSelect.addEventListener('change', function () {
      syncDosenPositionValue(true);
    });
    if (dosenPosCustom) {
      dosenPosCustom.addEventListener('input', function () {
        syncDosenPositionValue(false);
      });
    }
    syncDosenPositionValue(false);
  }

  /* 3. Toggle Visibilitas Password & Verifikasi Password */
  document.querySelectorAll('.role-toggle-secret').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var targetId = btn.getAttribute('data-target');
      var input = targetId ? document.getElementById(targetId) : null;
      if (!input) {
        return;
      }
      var isHidden = input.type === 'password';
      input.type = isHidden ? 'text' : 'password';
      var icon = btn.querySelector('i');
      if (icon) {
        icon.className = isHidden ? 'fa-regular fa-eye-slash' : 'fa-regular fa-eye';
      }
    });
  });

  /* 4. Validasi Formulir Tambah / Ubah Pengguna (#managedUserForm) */
  var managedForm = document.getElementById('managedUserForm');
  var nimNipInput = document.getElementById('userNimNip');
  var emailInput = document.getElementById('userEmail');
  var nameInput = document.getElementById('userName');
  var prodiFieldWrapper = document.getElementById('prodiFieldWrapper');
  var statusFieldWrapper = document.getElementById('statusFieldWrapper');
  var prodiInput = document.getElementById('userProdi');
  var kelasInput = document.getElementById('userKelas');
  var kelasPrefixBadge = document.getElementById('kelasPrefixBadge');
  var kelasGroupSelect = document.getElementById('userKelasGroup');
  var tahunMasukSelect = document.getElementById('userTahunMasuk');
  var tanggalMasukInput = document.getElementById('userTanggalMasuk');
  var kelasPreviewHint = document.getElementById('kelasPreviewHint');
  var adminRoleSelect = document.getElementById('userAdminRoleSelect');
  var statusSelect = document.getElementById('userStatus');
  var pwdInput = document.getElementById('userPassword');
  var confirmInput = document.getElementById('userPasswordConfirm');
  var matchHint = document.getElementById('rolePasswordMatchHint');
  var pinInput = document.getElementById('userPin');

  if (managedForm) {
    var userGroup = managedForm.getAttribute('data-user-group') || 'mahasiswa';
    var isEdit = managedForm.getAttribute('data-is-edit') === '1';

    var getFieldWrapper = function (el) {
      return el ? el.closest('.role-form-field') : null;
    };

    var setFieldError = function (el, message) {
      if (!el) {
        return;
      }
      el.classList.add('is-invalid');
      el.setAttribute('aria-invalid', 'true');

      var wrapper = getFieldWrapper(el);
      if (!wrapper) {
        return;
      }

      var hintEl = wrapper.querySelector('.role-field-hint');
      if (hintEl) {
        hintEl.classList.add('d-none');
      }

      var errEl = wrapper.querySelector('.role-field-error');
      if (!errEl) {
        errEl = document.createElement('div');
        errEl.className = 'role-field-error';
        errEl.setAttribute('role', 'alert');
        if (el.id) {
          errEl.id = 'err_js_' + el.id;
        }
        wrapper.appendChild(errEl);
      }
      errEl.textContent = message;
      errEl.classList.remove('d-none');
      if (errEl.id) {
        el.setAttribute('aria-describedby', errEl.id);
      }
    };

    var clearFieldError = function (el) {
      if (!el) {
        return;
      }
      el.classList.remove('is-invalid');
      el.removeAttribute('aria-invalid');
      el.removeAttribute('aria-describedby');

      var wrapper = getFieldWrapper(el);
      if (!wrapper) {
        return;
      }

      wrapper.querySelectorAll('.role-field-error').forEach(function (errEl) {
        errEl.textContent = '';
        errEl.classList.add('d-none');
      });

      var hintEl = wrapper.querySelector('.role-field-hint');
      if (hintEl) {
        hintEl.classList.remove('d-none');
      }
    };

    var isIsoDate = function (str) {
      if (!/^\d{4}-\d{2}-\d{2}$/.test(str)) {
        return false;
      }
      var parts = str.split('-');
      var y = parseInt(parts[0], 10);
      var m = parseInt(parts[1], 10);
      var d = parseInt(parts[2], 10);
      var dt = new Date(Date.UTC(y, m - 1, d));
      return dt.getUTCFullYear() === y && dt.getUTCMonth() === m - 1 && dt.getUTCDate() === d;
    };

    var validateNimNip = function () {
      if (!nimNipInput) {
        return true;
      }
      var val = (nimNipInput.value || '').trim();
      var isMahasiswa = userGroup === 'mahasiswa';
      var expectedLen = isMahasiswa ? 10 : 18;
      var regex = isMahasiswa ? /^\d{10}$/ : /^\d{18}$/;
      var label = isMahasiswa ? 'NIM' : 'NIP';
      if (val.length !== expectedLen || !regex.test(val)) {
        setFieldError(nimNipInput, label + ' wajib terdiri dari tepat ' + expectedLen + ' digit angka.');
        return false;
      }
      clearFieldError(nimNipInput);
      return true;
    };

    var requiredEmailDomain = (userGroup === 'dosen' || userGroup === 'admin') ? 'tik.pnj.ac.id' : 'stu.pnj.ac.id';
    var emailDomainRegex = new RegExp('^[^\\s@]+@' + requiredEmailDomain.replace(/\./g, '\\.') + '$', 'i');

    var validateEmail = function () {
      if (!emailInput) {
        return true;
      }
      var val = (emailInput.value || '').trim();
      if (val === '' || val.length > 255 || !/^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(val)) {
        setFieldError(emailInput, 'Alamat email kampus wajib diisi dengan format yang valid.');
        return false;
      }
      if (!emailDomainRegex.test(val)) {
        setFieldError(emailInput, 'Email kampus wajib menggunakan domain @' + requiredEmailDomain + ' (contoh: nama@' + requiredEmailDomain + ').');
        return false;
      }
      clearFieldError(emailInput);
      return true;
    };

    var validateName = function () {
      if (!nameInput) {
        return true;
      }
      var val = (nameInput.value || '').trim();
      if (val.length < 2 || val.length > 150) {
        setFieldError(nameInput, 'Nama lengkap wajib diisi (2 hingga 150 karakter).');
        return false;
      }
      clearFieldError(nameInput);
      return true;
    };

    var isAdminAllScope = function () {
      return userGroup === 'admin'
        && adminRoleSelect
        && (adminRoleSelect.value === 'super_admin' || adminRoleSelect.value === 'admin_jurusan');
    };

    var syncAdminScopeUI = function () {
      if (userGroup !== 'admin' || !adminRoleSelect) {
        return;
      }
      var scopeAll = isAdminAllScope();
      if (prodiFieldWrapper) {
        prodiFieldWrapper.classList.toggle('d-none', scopeAll);
      }
      if (statusFieldWrapper) {
        statusFieldWrapper.classList.toggle('role-form-field-full', scopeAll);
      }
      if (prodiInput) {
        prodiInput.disabled = scopeAll;
        prodiInput.required = !scopeAll;
        if (scopeAll) {
          prodiInput.value = '';
          clearFieldError(prodiInput);
        }
      }
    };

    var validateProdi = function () {
      if (!prodiInput || isAdminAllScope()) {
        if (prodiInput) {
          clearFieldError(prodiInput);
        }
        return true;
      }
      var val = (prodiInput.value || '').trim();
      if (val === '') {
        setFieldError(prodiInput, 'Program studi wajib dipilih dari daftar yang tersedia.');
        return false;
      }
      var allowed = [
        'Teknik Informatika',
        'Teknik Multimedia Jaringan',
        'Teknik Multimedia Digital',
        'Rekayasa Keamanan Siber'
      ];
      if (allowed.indexOf(val) === -1) {
        setFieldError(prodiInput, 'Program studi wajib dipilih dari daftar yang tersedia.');
        return false;
      }
      clearFieldError(prodiInput);
      return true;
    };

    var PRODI_PREFIX_MAP = {
      'Teknik Informatika': 'TI',
      'Teknik Multimedia Jaringan': 'TMJ',
      'Teknik Multimedia dan Jaringan': 'TMJ',
      'Teknik Multimedia Digital': 'TMD',
      'Rekayasa Keamanan Siber': 'RKS'
    };

    var resolveKelasPrefix = function () {
      var prodiVal = prodiInput
        ? (prodiInput.value || '').trim()
        : (kelasInput ? (kelasInput.getAttribute('data-locked-prodi') || '').trim() : '');
      return PRODI_PREFIX_MAP[prodiVal] || '';
    };

    var calculateSemesterFromEntryDate = function (isoDate) {
      var match = /^(\d{4})-(\d{2})-(\d{2})$/.exec(String(isoDate || '').trim());
      if (!match) {
        return null;
      }
      var ey = parseInt(match[1], 10);
      var em = parseInt(match[2], 10);
      var ed = parseInt(match[3], 10);
      var checkEntry = new Date(ey, em - 1, ed);
      if (checkEntry.getFullYear() !== ey || checkEntry.getMonth() !== (em - 1) || checkEntry.getDate() !== ed) {
        return null;
      }
      var now = new Date();
      var ty = now.getFullYear();
      var tm = now.getMonth() + 1;
      var td = now.getDate();

      var months = (ty - ey) * 12 + (tm - em);
      if (td < ed) {
        months -= 1;
      }
      if (months < 0) {
        months = 0;
      }
      return Math.min(8, Math.max(1, Math.floor(months / 6) + 1));
    };

    var resolveSelectedEntryIso = function () {
      var yearVal = tahunMasukSelect ? (tahunMasukSelect.value || '').trim() : '';
      if (/^\d{4}$/.test(yearVal)) {
        return yearVal + '-08-18';
      }
      return tanggalMasukInput ? (tanggalMasukInput.value || '').trim() : '';
    };

    var formatTaLabel = function (isoDate) {
      var match = /^(\d{4})-(\d{2})-(\d{2})$/.exec(String(isoDate || '').trim());
      if (!match) {
        return '';
      }
      var y = parseInt(match[1], 10);
      return 'TA ' + y + '/' + (y + 1);
    };

    var syncStructuredKelas = function () {
      if (!kelasInput || userGroup !== 'mahasiswa') {
        return;
      }
      var prefix = resolveKelasPrefix();
      var grp = kelasGroupSelect ? (kelasGroupSelect.value || '').trim().toUpperCase() : '';
      var entryIso = resolveSelectedEntryIso();
      if (tanggalMasukInput && tahunMasukSelect) {
        tanggalMasukInput.value = entryIso;
      }
      var legacySem = (kelasInput.getAttribute('data-legacy-semester') || '').trim();
      var computedSem = entryIso ? calculateSemesterFromEntryDate(entryIso) : null;
      var activeSem = computedSem !== null ? String(computedSem) : (isEdit && /^[1-8]$/.test(legacySem) ? legacySem : '');

      if (kelasPrefixBadge) {
        kelasPrefixBadge.textContent = prefix || '--';
      }

      var combined = (prefix && activeSem && grp) ? (prefix + '-' + activeSem + grp) : '';
      kelasInput.value = combined;

      if (kelasPreviewHint) {
        kelasPreviewHint.textContent = '';
        if (combined && computedSem !== null && entryIso) {
          var lbl = document.createElement('span');
          lbl.textContent = 'Kelas otomatis: ';
          var code = document.createElement('code');
          code.className = 'font-mono';
          code.textContent = combined;
          var info = document.createElement('span');
          info.textContent = ' (Semester ' + computedSem + ' \u00b7 Masuk ' + formatTaLabel(entryIso) + ', dihitung tiap 6 bulan)';
          kelasPreviewHint.appendChild(lbl);
          kelasPreviewHint.appendChild(code);
          kelasPreviewHint.appendChild(info);
        } else if (combined && isEdit && /^[1-8]$/.test(legacySem)) {
          var lblLeg = document.createElement('span');
          lblLeg.textContent = 'Kelas saat ini: ';
          var codeLeg = document.createElement('code');
          codeLeg.className = 'font-mono';
          codeLeg.textContent = combined;
          var infoLeg = document.createElement('span');
          infoLeg.textContent = ' \u2014 pilih Tahun Ajaran Masuk agar semester otomatis dihitung tiap 6 bulan.';
          kelasPreviewHint.appendChild(lblLeg);
          kelasPreviewHint.appendChild(codeLeg);
          kelasPreviewHint.appendChild(infoLeg);
        } else {
          kelasPreviewHint.textContent = 'Pilih Kode Kelas (A\u2013F, CCIT, MSU, LZPU) dan Tahun Ajaran Masuk; semester otomatis dihitung per 6 bulan (mis. TI-3A).';
        }
      }
    };

    if (userGroup === 'mahasiswa' && kelasInput) {
      if (prodiInput) {
        prodiInput.addEventListener('change', function () {
          syncStructuredKelas();
          if ((kelasGroupSelect && kelasGroupSelect.classList.contains('is-invalid')) || (tahunMasukSelect && tahunMasukSelect.classList.contains('is-invalid'))) {
            validateKelas();
          }
        });
      }
      if (kelasGroupSelect) {
        kelasGroupSelect.addEventListener('change', function () {
          syncStructuredKelas();
          if (kelasGroupSelect.classList.contains('is-invalid') || (tahunMasukSelect && tahunMasukSelect.classList.contains('is-invalid'))) {
            validateKelas();
          }
        });
      }
      if (tahunMasukSelect) {
        tahunMasukSelect.addEventListener('change', function () {
          syncStructuredKelas();
          if (tahunMasukSelect.classList.contains('is-invalid') || (kelasGroupSelect && kelasGroupSelect.classList.contains('is-invalid'))) {
            validateKelas();
          }
        });
      }
      syncStructuredKelas();
    }

    var validateKelas = function () {
      if (!kelasInput || userGroup !== 'mahasiswa') {
        return true;
      }
      syncStructuredKelas();
      var prefix = resolveKelasPrefix();
      var grp = kelasGroupSelect ? (kelasGroupSelect.value || '').trim().toUpperCase() : '';
      var entryIso = resolveSelectedEntryIso();
      var legacySem = (kelasInput.getAttribute('data-legacy-semester') || '').trim();
      var grpValid = /^([A-F]|CCIT|MSU|LZPU)$/.test(grp);
      var entrySem = entryIso ? calculateSemesterFromEntryDate(entryIso) : null;
      var hasLegacyFallback = isEdit && entryIso === '' && /^[1-8]$/.test(legacySem);
      var anchorEl = (!grpValid && kelasGroupSelect)
        ? kelasGroupSelect
        : (tahunMasukSelect || kelasGroupSelect || kelasInput);

      if (!prefix) {
        setFieldError(anchorEl, 'Pilih Program Studi terlebih dahulu agar kode kelas dapat ditentukan.');
        return false;
      }
      if (!grpValid) {
        if (kelasGroupSelect) kelasGroupSelect.classList.add('is-invalid');
        if (tahunMasukSelect) tahunMasukSelect.classList.toggle('is-invalid', entrySem === null && !hasLegacyFallback);
        setFieldError(kelasGroupSelect || anchorEl, 'Pilih Kode Kelas (A\u2013F, CCIT, MSU, LZPU) dan Tahun Ajaran Masuk mahasiswa.');
        return false;
      }
      if (entrySem === null && !hasLegacyFallback) {
        if (kelasGroupSelect) kelasGroupSelect.classList.remove('is-invalid');
        if (tahunMasukSelect) tahunMasukSelect.classList.add('is-invalid');
        setFieldError(tahunMasukSelect || anchorEl, 'Pilih Tahun Ajaran Masuk mahasiswa (semester dihitung per 6 bulan).');
        return false;
      }
      if (kelasGroupSelect) kelasGroupSelect.classList.remove('is-invalid');
      if (tahunMasukSelect) tahunMasukSelect.classList.remove('is-invalid');
      clearFieldError(anchorEl);
      clearFieldError(kelasGroupSelect);
      clearFieldError(tahunMasukSelect);
      return true;
    };

    var validateRole = function () {
      if (userGroup === 'mahasiswa' && roleSelect) {
        if (roleSelect.value !== 'mahasiswa' && roleSelect.value !== 'mahasiswa_berpangkat') {
          setFieldError(roleSelect, 'Peran tidak valid untuk kelompok Mahasiswa.');
          return false;
        }
        clearFieldError(roleSelect);
      } else if (userGroup === 'admin' && adminRoleSelect) {
        if (adminRoleSelect.value !== 'admin_prodi' && adminRoleSelect.value !== 'super_admin') {
          setFieldError(adminRoleSelect, 'Tingkat peran tidak valid untuk kelompok Administrator.');
          return false;
        }
        clearFieldError(adminRoleSelect);
      }
      return true;
    };

    var validateStatus = function () {
      if (!statusSelect) {
        return true;
      }
      if (statusSelect.value !== 'active' && statusSelect.value !== 'inactive') {
        setFieldError(statusSelect, 'Status akun wajib dipilih antara Aktif atau Nonaktif.');
        return false;
      }
      clearFieldError(statusSelect);
      return true;
    };

    var validatePasswordFields = function (showMissingConfirm) {
      if (!pwdInput || !confirmInput) {
        return true;
      }
      var p1 = pwdInput.value || '';
      var p2 = confirmInput.value || '';
      var ok = true;

      if (!isEdit) {
        if (p1.length < 8) {
          setFieldError(pwdInput, 'Kata sandi wajib diisi minimal 8 karakter.');
          ok = false;
        } else if (p1.length > 128) {
          setFieldError(pwdInput, 'Kata sandi maksimal 128 karakter.');
          ok = false;
        } else {
          clearFieldError(pwdInput);
        }

        if (p2 === '') {
          if (showMissingConfirm) {
            setFieldError(confirmInput, 'Verifikasi kata sandi wajib diisi.');
            ok = false;
          } else {
            clearFieldError(confirmInput);
          }
        } else if (p1 !== p2) {
          setFieldError(confirmInput, 'Verifikasi kata sandi tidak cocok dengan kata sandi.');
          ok = false;
        } else {
          clearFieldError(confirmInput);
        }
        return ok;
      }

      if (p1 === '' && p2 === '') {
        clearFieldError(pwdInput);
        clearFieldError(confirmInput);
        return true;
      }

      if (p1.length < 8 || p1.length > 128) {
        setFieldError(pwdInput, 'Kata sandi baru minimal 8 karakter (atau kosongkan bila tidak diubah).');
        ok = false;
      } else {
        clearFieldError(pwdInput);
      }

      if (p2 === '') {
        if (showMissingConfirm) {
          setFieldError(confirmInput, 'Verifikasi kata sandi tidak cocok dengan kata sandi baru.');
          ok = false;
        } else {
          clearFieldError(confirmInput);
        }
      } else if (p1 !== p2) {
        setFieldError(confirmInput, 'Verifikasi kata sandi tidak cocok dengan kata sandi baru.');
        ok = false;
      } else {
        clearFieldError(confirmInput);
      }

      return ok;
    };

    var syncPasswordMatchHint = function () {
      if (!pwdInput || !confirmInput || !matchHint) {
        return;
      }
      var p1 = pwdInput.value || '';
      var p2 = confirmInput.value || '';
      if (p1 === '' && p2 === '') {
        matchHint.textContent = 'Pastikan verifikasi kata sandi sama persis dengan kata sandi.';
        matchHint.className = 'role-field-hint';
        return;
      }
      if (p2 === '') {
        matchHint.textContent = 'Masukkan ulang kata sandi untuk verifikasi.';
        matchHint.className = 'role-field-hint';
        return;
      }
      if (p1 === p2 && p1.length >= 8 && p1.length <= 128) {
        matchHint.textContent = 'Kata sandi dan verifikasi kata sandi cocok.';
        matchHint.className = 'role-field-hint text-success fw-semibold';
      } else if (p1 !== p2) {
        matchHint.textContent = 'Verifikasi kata sandi belum cocok dengan kata sandi.';
        matchHint.className = 'role-field-error';
      } else if (p1.length > 128) {
        matchHint.textContent = 'Kata sandi maksimal 128 karakter.';
        matchHint.className = 'role-field-error';
      } else {
        matchHint.textContent = 'Kata sandi minimal 8 karakter.';
        matchHint.className = 'role-field-error';
      }
    };

    var syncDateMinBound = function () {
      if (validFrom && validUntil) {
        validUntil.min = isIsoDate(validFrom.value) ? validFrom.value : '';
      }
    };

    var clearPositionErrors = function () {
      clearFieldError(positionName);
      clearFieldError(validFrom);
      clearFieldError(validUntil);
    };

    var validatePositionFields = function () {
      if (userGroup === 'admin') {
        return true;
      }

      var posVal = positionName ? (positionName.value || '').trim() : '';
      var fromVal = validFrom ? (validFrom.value || '').trim() : '';
      var untilVal = validUntil ? (validUntil.value || '').trim() : '';

      if (userGroup === 'mahasiswa') {
        if (!roleSelect || roleSelect.value !== 'mahasiswa_berpangkat') {
          clearPositionErrors();
          return true;
        }
        var okMhs = true;
        if (posVal.length < 2 || posVal.length > 255) {
          setFieldError(positionName, 'Nama jabatan organisasi wajib diisi untuk Mahasiswa Berpangkat (2-255 karakter).');
          okMhs = false;
        } else {
          clearFieldError(positionName);
        }

        var fromValidMhs = isIsoDate(fromVal);
        if (!fromValidMhs) {
          setFieldError(validFrom, 'Tanggal mulai berlaku jabatan wajib diisi.');
          okMhs = false;
        } else {
          clearFieldError(validFrom);
        }

        var untilValidMhs = isIsoDate(untilVal);
        if (!untilValidMhs) {
          setFieldError(validUntil, 'Tanggal berlaku sampai jabatan wajib diisi.');
          okMhs = false;
        } else if (fromValidMhs && fromVal > untilVal) {
          setFieldError(validUntil, 'Tanggal berlaku sampai harus sama atau lebih besar dari tanggal mulai berlaku.');
          okMhs = false;
        } else {
          clearFieldError(validUntil);
        }
        return okMhs;
      }

      // Grup Dosen (jabatan opsional)
      if (posVal === '') {
        clearPositionErrors();
        return true;
      }

      var okDosen = true;
      if (posVal.length > 255) {
        setFieldError(positionName, 'Nama jabatan maksimal 255 karakter.');
        okDosen = false;
      } else {
        clearFieldError(positionName);
      }

      if (fromVal !== '' || untilVal !== '') {
        var fromValidDosen = isIsoDate(fromVal);
        if (!fromValidDosen) {
          setFieldError(validFrom, 'Tanggal mulai berlaku jabatan harus berformat DD-MM-YYYY.');
          okDosen = false;
        } else {
          clearFieldError(validFrom);
        }

        var untilValidDosen = isIsoDate(untilVal);
        if (!untilValidDosen) {
          setFieldError(validUntil, 'Tanggal berlaku sampai jabatan harus berformat DD-MM-YYYY.');
          okDosen = false;
        } else if (fromValidDosen && fromVal > untilVal) {
          setFieldError(validUntil, 'Tanggal berlaku sampai harus sama atau lebih besar dari tanggal mulai berlaku.');
          okDosen = false;
        } else {
          clearFieldError(validUntil);
        }
      } else {
        clearFieldError(validFrom);
        clearFieldError(validUntil);
      }

      return okDosen;
    };

    var validatePin = function () {
      if (!pinInput || userGroup === 'admin') {
        return true;
      }
      if (userGroup === 'mahasiswa' && (!roleSelect || roleSelect.value !== 'mahasiswa_berpangkat')) {
        clearFieldError(pinInput);
        return true;
      }
      var val = (pinInput.value || '').trim();
      if (val !== '' && !/^\d{6}$/.test(val)) {
        setFieldError(pinInput, 'PIN otorisasi opsional wajib terdiri dari tepat 6 digit angka.');
        return false;
      }
      clearFieldError(pinInput);
      return true;
    };

    // Pasang validasi blur & input ulang saat field sudah ditandai invalid
    [
      [nimNipInput, validateNimNip],
      [emailInput, validateEmail],
      [nameInput, validateName],
      [prodiInput, validateProdi],
      [kelasInput, validateKelas],
      [roleSelect, validateRole],
      [adminRoleSelect, validateRole],
      [statusSelect, validateStatus],
      [positionName, validatePositionFields],
      [validFrom, validatePositionFields],
      [validUntil, validatePositionFields],
      [pinInput, validatePin]
    ].forEach(function (pair) {
      var el = pair[0];
      var fn = pair[1];
      if (!el) {
        return;
      }
      el.addEventListener('blur', fn);
      var revalidateIfInvalid = function () {
        if (el.classList.contains('is-invalid')) {
          fn();
        }
      };
      if (el !== nimNipInput && el !== pinInput) {
        el.addEventListener('input', revalidateIfInvalid);
      }
      el.addEventListener('change', revalidateIfInvalid);
    });

    if (adminRoleSelect) {
      syncAdminScopeUI();
      adminRoleSelect.addEventListener('change', function () {
        syncAdminScopeUI();
        if (prodiInput && prodiInput.classList.contains('is-invalid')) {
          validateProdi();
        }
      });
    }

    if (roleSelect) {
      roleSelect.addEventListener('change', function () {
        if (roleSelect.value !== 'mahasiswa_berpangkat') {
          clearPositionErrors();
        }
      });
    }

    if (pwdInput && confirmInput) {
      var onPwdInput = function () {
        if (pwdInput.classList.contains('is-invalid') || confirmInput.classList.contains('is-invalid')) {
          validatePasswordFields(false);
        }
        syncPasswordMatchHint();
      };
      pwdInput.addEventListener('input', onPwdInput);
      confirmInput.addEventListener('input', onPwdInput);
      pwdInput.addEventListener('blur', function () {
        validatePasswordFields(false);
        syncPasswordMatchHint();
      });
      confirmInput.addEventListener('blur', function () {
        validatePasswordFields(confirmInput.value !== '' || !isEdit);
        syncPasswordMatchHint();
      });
    }

    if (validFrom) {
      syncDateMinBound();
      validFrom.addEventListener('change', function () {
        syncDateMinBound();
        validatePositionFields();
      });
    }

    if (validUntil) {
      validUntil.addEventListener('change', validatePositionFields);
    }

    if (nimNipInput) {
      var maxIdLen = userGroup === 'mahasiswa' ? 10 : 18;
      nimNipInput.addEventListener('input', function () {
        var cleaned = (nimNipInput.value || '').replace(/\D+/g, '').slice(0, maxIdLen);
        if (nimNipInput.value !== cleaned) {
          nimNipInput.value = cleaned;
        }
        if (nimNipInput.classList.contains('is-invalid')) {
          validateNimNip();
        }
      });
    }

    if (pinInput) {
      pinInput.addEventListener('input', function () {
        var cleaned = (pinInput.value || '').replace(/\D+/g, '').slice(0, 6);
        if (pinInput.value !== cleaned) {
          pinInput.value = cleaned;
        }
        if (pinInput.classList.contains('is-invalid')) {
          validatePin();
        }
      });
    }

    /* 5. Validasi Lengkap Saat Submit & Cegah Double Submit */
    managedForm.addEventListener('submit', function (e) {
      var checks = [
        [nimNipInput, validateNimNip()],
        [emailInput, validateEmail()],
        [nameInput, validateName()],
        [prodiInput, validateProdi()],
        [kelasGroupSelect && kelasGroupSelect.classList.contains('is-invalid') ? kelasGroupSelect : (tahunMasukSelect || kelasGroupSelect || kelasInput), validateKelas()],
        [roleSelect || adminRoleSelect, validateRole()],
        [statusSelect, validateStatus()]
      ];

      var pwdOk = validatePasswordFields(true);
      syncPasswordMatchHint();
      checks.push([pwdInput && pwdInput.classList.contains('is-invalid') ? pwdInput : confirmInput, pwdOk]);

      var posOk = validatePositionFields();
      var firstInvalidPosEl = [positionName, validFrom, validUntil].find(function (el) {
        return el && el.classList.contains('is-invalid');
      }) || positionName;
      checks.push([firstInvalidPosEl, posOk]);

      checks.push([pinInput, validatePin()]);

      var firstInvalid = null;
      for (var i = 0; i < checks.length; i++) {
        if (!checks[i][1]) {
          firstInvalid = checks[i][0];
          break;
        }
      }

      if (firstInvalid) {
        e.preventDefault();
        if (typeof firstInvalid.focus === 'function') {
          firstInvalid.focus({ preventScroll: true });
        }
        if (typeof firstInvalid.scrollIntoView === 'function') {
          firstInvalid.scrollIntoView({ behavior: 'smooth', block: 'center' });
        }
        return;
      }

      var submitBtn = managedForm.querySelector('button[type="submit"]');
      if (submitBtn && !submitBtn.disabled) {
        var labelSpan = submitBtn.querySelector('span');
        if (labelSpan) {
          labelSpan.textContent = 'Menyimpan...';
        }
        submitBtn.disabled = true;
      }
    });
  }
});
