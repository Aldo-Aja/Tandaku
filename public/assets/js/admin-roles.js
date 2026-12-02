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

  /* 2. Toggle Jabatan Mahasiswa Berpangkat vs Mahasiswa Biasa */
  var roleSelect = document.getElementById('userRoleSelect');
  var positionSection = document.getElementById('positionFieldsSection');
  var positionName = document.getElementById('positionName');
  var validFrom = document.getElementById('validFrom');
  var validUntil = document.getElementById('validUntil');
  var downgradeNotice = document.getElementById('downgradePositionNotice');

  if (roleSelect && positionSection) {
    var syncRolePositionUI = function () {
      var isBerpangkat = roleSelect.value === 'mahasiswa_berpangkat';
      positionSection.classList.toggle('d-none', !isBerpangkat);
      if (positionName) positionName.required = isBerpangkat;
      if (validFrom) validFrom.required = isBerpangkat;
      if (validUntil) validUntil.required = isBerpangkat;
      if (downgradeNotice) {
        downgradeNotice.classList.toggle('d-none', isBerpangkat);
      }
    };
    roleSelect.addEventListener('change', syncRolePositionUI);
    syncRolePositionUI();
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

  /* 4. Petunjuk Kecocokan Password Secara Langsung */
  var pwdInput = document.getElementById('userPassword');
  var confirmInput = document.getElementById('userPasswordConfirm');
  var matchHint = document.getElementById('rolePasswordMatchHint');

  if (pwdInput && confirmInput && matchHint) {
    var syncPasswordMatchHint = function () {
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
      if (p1 === p2 && p1.length >= 8) {
        matchHint.textContent = 'Kata sandi dan verifikasi kata sandi cocok.';
        matchHint.className = 'role-field-hint text-success fw-semibold';
      } else if (p1 !== p2) {
        matchHint.textContent = 'Verifikasi kata sandi belum cocok dengan kata sandi.';
        matchHint.className = 'role-field-error';
      } else {
        matchHint.textContent = 'Kata sandi minimal 8 karakter.';
        matchHint.className = 'role-field-error';
      }
    };

    pwdInput.addEventListener('input', syncPasswordMatchHint);
    confirmInput.addEventListener('input', syncPasswordMatchHint);
  }
});
