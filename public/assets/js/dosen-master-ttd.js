/**
 * Tandaku Dosen & Mahasiswa Berpangkat: Master TTD & PIN
 * Interactive Calendar Datepickers, 6-Digit PIN Boxes, HTML5 Canvas Pad & Modals
 */
document.addEventListener('DOMContentLoaded', function () {
  /* ========================================================================
     0. Interactive Calendar Datepickers (Filter Bar + Berlaku Sampai Tanggal)
     ======================================================================== */
  var MONTHS_ID = [
    'JANUARI', 'FEBRUARI', 'MARET', 'APRIL', 'MEI', 'JUNI',
    'JULI', 'AGUSTUS', 'SEPTEMBER', 'OKTOBER', 'NOVEMBER', 'DESEMBER'
  ];
  var MONTHS_SHORT_ID = [
    'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun',
    'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'
  ];
  var WEEKDAYS_ID = ['MIN', 'SEN', 'SEL', 'RAB', 'KAM', 'JUM', 'SAB'];

  function pad2(n) {
    return n < 10 ? '0' + String(n) : String(n);
  }

  function formatIsoToDisplay(iso) {
    if (!/^\d{4}-\d{2}-\d{2}$/.test(iso || '')) {
      return '';
    }
    var parts = iso.split('-');
    return parts[2] + '-' + parts[1] + '-' + parts[0];
  }

  function parseIsoDate(iso) {
    if (!/^\d{4}-\d{2}-\d{2}$/.test(iso || '')) {
      return null;
    }
    var parts = iso.split('-');
    var y = parseInt(parts[0], 10);
    var m = parseInt(parts[1], 10);
    var d = parseInt(parts[2], 10);
    var dt = new Date(y, m - 1, d);
    if (dt.getFullYear() !== y || dt.getMonth() !== m - 1 || dt.getDate() !== d) {
      return null;
    }
    return dt;
  }

  var datepickers = Array.prototype.slice.call(document.querySelectorAll('[data-dosen-datepicker]'));

  function closeAllDatepickers(exceptWrap) {
    datepickers.forEach(function (wrap) {
      if (wrap === exceptWrap) {
        return;
      }
      var trigger = wrap.querySelector('[data-dp-trigger]');
      var popover = wrap.querySelector('[data-dp-popover]');
      if (popover) {
        popover.classList.add('d-none');
      }
      if (trigger) {
        trigger.setAttribute('aria-expanded', 'false');
      }
    });
  }

  datepickers.forEach(function (wrap) {
    var hiddenInput = wrap.querySelector('[data-dp-input]');
    var trigger = wrap.querySelector('[data-dp-trigger]');
    var valueLabel = wrap.querySelector('[data-dp-value]');
    var popover = wrap.querySelector('[data-dp-popover]');
    if (!hiddenInput || !trigger || !popover) {
      return;
    }

    var autoSubmit = wrap.getAttribute('data-dp-autosubmit') === '1';
    var minIso = wrap.getAttribute('data-dp-min') || '';
    var maxIso = wrap.getAttribute('data-dp-max') || '';
    var allowClear = wrap.getAttribute('data-dp-allow-clear') !== '0';
    var form = wrap.closest('form');

    var selectedIso = hiddenInput.value || '';
    var initialDate = parseIsoDate(selectedIso) || new Date();
    var viewYear = initialDate.getFullYear();
    var viewMonth = initialDate.getMonth();
    var viewMode = 'days';

    function applySelectedIso(nextIso) {
      hiddenInput.value = nextIso;
      var disp = formatIsoToDisplay(nextIso);
      if (valueLabel) {
        valueLabel.textContent = disp !== '' ? disp : 'dd/mm/yyyy';
        valueLabel.classList.toggle('is-placeholder', disp === '');
      }
      popover.classList.add('d-none');
      trigger.setAttribute('aria-expanded', 'false');
      if (autoSubmit && form) {
        form.submit();
      }
    }

    function buildPopover() {
      popover.replaceChildren();

      var header = document.createElement('div');
      header.className = 'dosen-dp-header';

      var pairedFrom = form && (hiddenInput.name === 'date_to' || hiddenInput.name === 'valid_until')
        ? form.querySelector(hiddenInput.name === 'date_to' ? 'input[name="date_from"]' : 'input[name="valid_from"]')
        : null;
      var pairedTo = form && (hiddenInput.name === 'date_from' || hiddenInput.name === 'valid_from')
        ? form.querySelector(hiddenInput.name === 'date_from' ? 'input[name="date_to"]' : 'input[name="valid_until"]')
        : null;
      var pairedMinIso = pairedFrom && /^\d{4}-\d{2}-\d{2}$/.test(pairedFrom.value) ? pairedFrom.value : '';
      var pairedMaxIso = pairedTo && /^\d{4}-\d{2}-\d{2}$/.test(pairedTo.value) ? pairedTo.value : '';
      var effectiveMinIso = minIso !== '' && pairedMinIso !== '' ? (minIso > pairedMinIso ? minIso : pairedMinIso) : (minIso || pairedMinIso);
      var effectiveMaxIso = maxIso !== '' && pairedMaxIso !== '' ? (maxIso < pairedMaxIso ? maxIso : pairedMaxIso) : (maxIso || pairedMaxIso);

      var minYearBound = effectiveMinIso !== '' ? parseInt(effectiveMinIso.slice(0, 4), 10) : null;
      var maxYearBound = effectiveMaxIso !== '' ? parseInt(effectiveMaxIso.slice(0, 4), 10) : null;
      var yearStart = Math.floor(viewYear / 12) * 12;

      var prevDisabled = false;
      var nextDisabled = false;
      var prevLabel = 'Bulan sebelumnya';
      var nextLabel = 'Bulan berikutnya';
      if (viewMode === 'days') {
        var prevMonthLastD = new Date(viewYear, viewMonth, 0);
        var prevMonthLastIso = prevMonthLastD.getFullYear() + '-' + pad2(prevMonthLastD.getMonth() + 1) + '-' + pad2(prevMonthLastD.getDate());
        var nextMonthFirstD = new Date(viewYear, viewMonth + 1, 1);
        var nextMonthFirstIso = nextMonthFirstD.getFullYear() + '-' + pad2(nextMonthFirstD.getMonth() + 1) + '-' + pad2(nextMonthFirstD.getDate());
        prevDisabled = effectiveMinIso !== '' && prevMonthLastIso < effectiveMinIso;
        nextDisabled = effectiveMaxIso !== '' && nextMonthFirstIso > effectiveMaxIso;
      } else if (viewMode === 'months') {
        prevLabel = 'Tahun sebelumnya';
        nextLabel = 'Tahun berikutnya';
        prevDisabled = minYearBound !== null && (viewYear - 1) < minYearBound;
        nextDisabled = maxYearBound !== null && (viewYear + 1) > maxYearBound;
      } else {
        prevLabel = 'Rentang tahun sebelumnya';
        nextLabel = 'Rentang tahun berikutnya';
        prevDisabled = minYearBound !== null && (yearStart - 1) < minYearBound;
        nextDisabled = maxYearBound !== null && (yearStart + 12) > maxYearBound;
      }

      var prevBtn = document.createElement('button');
      prevBtn.type = 'button';
      prevBtn.className = 'dosen-dp-nav-btn';
      prevBtn.setAttribute('aria-label', prevLabel);
      prevBtn.innerHTML = '<svg width="12" height="12" viewBox="0 0 16 16" fill="none" aria-hidden="true" style="display:block"><path d="M10 3.5L5.5 8L10 12.5" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/></svg>';
      if (prevDisabled) {
        prevBtn.disabled = true;
        prevBtn.style.opacity = '0.35';
        prevBtn.style.cursor = 'not-allowed';
      }
      prevBtn.addEventListener('click', function (e) {
        e.stopPropagation();
        if (prevDisabled) return;
        if (viewMode === 'days') {
          viewMonth -= 1;
          if (viewMonth < 0) {
            viewMonth = 11;
            viewYear -= 1;
          }
        } else if (viewMode === 'months') {
          viewYear -= 1;
        } else {
          viewYear -= 12;
        }
        buildPopover();
      });

      var titleBtn = document.createElement('button');
      titleBtn.type = 'button';
      titleBtn.className = 'dosen-dp-title-btn';
      if (viewMode === 'days') {
        titleBtn.textContent = MONTHS_ID[viewMonth] + ' ' + String(viewYear);
        titleBtn.addEventListener('click', function (e) {
          e.stopPropagation();
          viewMode = 'months';
          buildPopover();
        });
      } else if (viewMode === 'months') {
        titleBtn.textContent = String(viewYear);
        titleBtn.addEventListener('click', function (e) {
          e.stopPropagation();
          viewMode = 'years';
          buildPopover();
        });
      } else {
        titleBtn.textContent = yearStart + ' - ' + (yearStart + 11);
        titleBtn.disabled = true;
      }

      var nextBtn = document.createElement('button');
      nextBtn.type = 'button';
      nextBtn.className = 'dosen-dp-nav-btn';
      nextBtn.setAttribute('aria-label', nextLabel);
      nextBtn.innerHTML = '<svg width="12" height="12" viewBox="0 0 16 16" fill="none" aria-hidden="true" style="display:block"><path d="M6 3.5L10.5 8L6 12.5" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/></svg>';
      if (nextDisabled) {
        nextBtn.disabled = true;
        nextBtn.style.opacity = '0.35';
        nextBtn.style.cursor = 'not-allowed';
      }
      nextBtn.addEventListener('click', function (e) {
        e.stopPropagation();
        if (nextDisabled) return;
        if (viewMode === 'days') {
          viewMonth += 1;
          if (viewMonth > 11) {
            viewMonth = 0;
            viewYear += 1;
          }
        } else if (viewMode === 'months') {
          viewYear += 1;
        } else {
          viewYear += 12;
        }
        buildPopover();
      });

      header.appendChild(prevBtn);
      header.appendChild(titleBtn);
      header.appendChild(nextBtn);
      popover.appendChild(header);

      var today = new Date();
      var todayIso = today.getFullYear() + '-' + pad2(today.getMonth() + 1) + '-' + pad2(today.getDate());
      var currentSelected = hiddenInput.value || '';

      if (viewMode === 'months') {
        var monthGrid = document.createElement('div');
        monthGrid.className = 'dosen-dp-subgrid';
        MONTHS_SHORT_ID.forEach(function (shortName, mIdx) {
          var mBtn = document.createElement('button');
          mBtn.type = 'button';
          mBtn.className = 'dosen-dp-subcell';
          mBtn.textContent = shortName;

          var mStartIso = viewYear + '-' + pad2(mIdx + 1) + '-01';
          var mEndD = new Date(viewYear, mIdx + 1, 0);
          var mEndIso = mEndD.getFullYear() + '-' + pad2(mEndD.getMonth() + 1) + '-' + pad2(mEndD.getDate());
          var monthDisabled = (effectiveMinIso !== '' && mEndIso < effectiveMinIso) || (effectiveMaxIso !== '' && mStartIso > effectiveMaxIso);
          if (monthDisabled) mBtn.disabled = true;
          if (mIdx === viewMonth) mBtn.classList.add('is-selected');
          mBtn.addEventListener('click', function (e) {
            e.stopPropagation();
            if (monthDisabled) return;
            viewMonth = mIdx;
            viewMode = 'days';
            buildPopover();
          });
          monthGrid.appendChild(mBtn);
        });
        popover.appendChild(monthGrid);
      } else if (viewMode === 'years') {
        var yearGrid = document.createElement('div');
        yearGrid.className = 'dosen-dp-subgrid';
        for (var yr = yearStart; yr < yearStart + 12; yr++) {
          (function (targetYear) {
            var yBtn = document.createElement('button');
            yBtn.type = 'button';
            yBtn.className = 'dosen-dp-subcell';
            yBtn.textContent = String(targetYear);
            var yDisabled = (minYearBound !== null && targetYear < minYearBound) || (maxYearBound !== null && targetYear > maxYearBound);
            if (yDisabled) yBtn.disabled = true;
            if (targetYear === viewYear) yBtn.classList.add('is-selected');
            yBtn.addEventListener('click', function (e) {
              e.stopPropagation();
              if (yDisabled) return;
              viewYear = targetYear;
              viewMode = 'months';
              buildPopover();
            });
            yearGrid.appendChild(yBtn);
          })(yr);
        }
        popover.appendChild(yearGrid);
      } else {
        var weekdaysRow = document.createElement('div');
        weekdaysRow.className = 'dosen-dp-weekdays';
        WEEKDAYS_ID.forEach(function (wd) {
          var wdEl = document.createElement('span');
          wdEl.className = 'dosen-dp-weekday';
          wdEl.textContent = wd;
          weekdaysRow.appendChild(wdEl);
        });
        popover.appendChild(weekdaysRow);

        var grid = document.createElement('div');
        grid.className = 'dosen-dp-grid';

        var firstDayOfMonth = new Date(viewYear, viewMonth, 1).getDay();
        var daysInMonth = new Date(viewYear, viewMonth + 1, 0).getDate();
        var prevMonthDays = new Date(viewYear, viewMonth, 0).getDate();

        var appendDayCell = function (cellDate, isOutside) {
          var iso = cellDate.getFullYear() + '-' + pad2(cellDate.getMonth() + 1) + '-' + pad2(cellDate.getDate());
          var btn = document.createElement('button');
          btn.type = 'button';
          btn.className = 'dosen-dp-day' + (isOutside ? ' is-outside' : '');
          btn.textContent = String(cellDate.getDate());
          var outOfRange = (effectiveMinIso !== '' && iso < effectiveMinIso) || (effectiveMaxIso !== '' && iso > effectiveMaxIso);
          if (outOfRange) {
            btn.disabled = true;
          }
          if (iso === todayIso) {
            btn.classList.add('is-today');
          }
          if (iso === currentSelected) {
            btn.classList.add('is-selected');
          }
          btn.addEventListener('click', function (e) {
            e.stopPropagation();
            if (!outOfRange) {
              viewYear = cellDate.getFullYear();
              viewMonth = cellDate.getMonth();
              applySelectedIso(iso);
            }
          });
          grid.appendChild(btn);
        };

        for (var i = firstDayOfMonth - 1; i >= 0; i--) {
          appendDayCell(new Date(viewYear, viewMonth - 1, prevMonthDays - i), true);
        }
        for (var day = 1; day <= daysInMonth; day++) {
          appendDayCell(new Date(viewYear, viewMonth, day), false);
        }
        var totalCells = firstDayOfMonth + daysInMonth;
        var trailing = (7 - (totalCells % 7)) % 7;
        for (var j = 1; j <= trailing; j++) {
          appendDayCell(new Date(viewYear, viewMonth + 1, j), true);
        }

        popover.appendChild(grid);
      }

      var footer = document.createElement('div');
      footer.className = 'dosen-dp-footer';

      if (allowClear) {
        var clearBtn = document.createElement('button');
        clearBtn.type = 'button';
        clearBtn.className = 'dosen-dp-footer-btn';
        clearBtn.textContent = 'Kosongkan';
        clearBtn.addEventListener('click', function (e) {
          e.stopPropagation();
          applySelectedIso('');
        });
        footer.appendChild(clearBtn);
      } else {
        var spacer = document.createElement('span');
        footer.appendChild(spacer);
      }

      var todayAllowed = (effectiveMinIso === '' || todayIso >= effectiveMinIso) && (effectiveMaxIso === '' || todayIso <= effectiveMaxIso);
      if (todayAllowed) {
        var todayBtn = document.createElement('button');
        todayBtn.type = 'button';
        todayBtn.className = 'dosen-dp-footer-btn';
        todayBtn.textContent = 'Hari Ini';
        todayBtn.addEventListener('click', function (e) {
          e.stopPropagation();
          applySelectedIso(todayIso);
        });
        footer.appendChild(todayBtn);
      }

      popover.appendChild(footer);
    }

    trigger.addEventListener('click', function (e) {
      e.preventDefault();
      e.stopPropagation();
      var isHidden = popover.classList.contains('d-none');
      closeAllDatepickers(wrap);
      if (isHidden) {
        var parsed = parseIsoDate(hiddenInput.value || '') || new Date();
        viewYear = parsed.getFullYear();
        viewMonth = parsed.getMonth();
        viewMode = 'days';
        buildPopover();
        popover.classList.remove('d-none');
        trigger.setAttribute('aria-expanded', 'true');
      } else {
        popover.classList.add('d-none');
        trigger.setAttribute('aria-expanded', 'false');
      }
    });

    popover.addEventListener('click', function (e) {
      e.stopPropagation();
    });
  });

  document.addEventListener('click', function () {
    closeAllDatepickers(null);
  });

  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape') {
      closeAllDatepickers(null);
    }
  });

  /* ========================================================================
     1. PIN Lockout & 6-Digit PIN Boxes
     ======================================================================== */
  var pageRoot = document.querySelector('.master-ttd-page');
  var isPinLockedState = pageRoot ? pageRoot.getAttribute('data-pin-locked') === '1' : false;
  var remainingLockSeconds = pageRoot ? (parseInt(pageRoot.getAttribute('data-pin-lockout-seconds') || '0', 10) || 0) : 0;
  var btnSaveTtd = document.getElementById('btnSaveTtd');
  var btnSavePin = document.getElementById('btnSavePin');

  function formatLockCountdown(secs) {
    var safe = Math.max(0, secs);
    var mins = Math.floor(safe / 60);
    var rem = safe % 60;
    return (mins < 10 ? '0' : '') + String(mins) + ':' + (rem < 10 ? '0' : '') + String(rem);
  }

  function isPinGroupLocked(groupEl) {
    if (!groupEl) {
      return isPinLockedState;
    }
    if (groupEl.closest && groupEl.closest('#resetPinModal')) {
      return false;
    }
    return isPinLockedState;
  }

  function applyPinLockState(locked) {
    isPinLockedState = Boolean(locked);
    if (pageRoot) {
      pageRoot.setAttribute('data-pin-locked', isPinLockedState ? '1' : '0');
    }
    document.querySelectorAll('[data-pin-group]').forEach(function (groupEl) {
      if (groupEl.closest && groupEl.closest('#resetPinModal')) {
        return;
      }
      groupEl.classList.toggle('is-pin-locked', isPinLockedState);
      groupEl.setAttribute('data-pin-locked', isPinLockedState ? '1' : '0');
      groupEl.querySelectorAll('.pin-digit-box').forEach(function (inp) {
        inp.disabled = isPinLockedState;
        if (isPinLockedState) {
          inp.value = '';
          inp.removeAttribute('required');
          inp.classList.remove('is-active-box', 'is-filled', 'is-pin-complete');
          inp.setAttribute('aria-disabled', 'true');
        } else {
          inp.setAttribute('required', 'required');
          inp.removeAttribute('aria-disabled');
        }
      });
    });
    [btnSaveTtd, btnSavePin].forEach(function (btn) {
      if (!btn) {
        return;
      }
      btn.disabled = isPinLockedState;
      if (isPinLockedState) {
        btn.setAttribute('aria-disabled', 'true');
      } else {
        btn.removeAttribute('aria-disabled');
      }
    });
    document.querySelectorAll('[data-pin-lock-banner]').forEach(function (bannerEl) {
      bannerEl.classList.toggle('d-none', !isPinLockedState);
    });
  }

  if (isPinLockedState && remainingLockSeconds > 0 && typeof setInterval === 'function') {
    var countdownTimer = setInterval(function () {
      remainingLockSeconds--;
      if (remainingLockSeconds <= 0) {
        if (typeof clearInterval === 'function') {
          clearInterval(countdownTimer);
        }
        applyPinLockState(false);
        hideTtdError();
        hidePinModalError();
        return;
      }
      var formatted = formatLockCountdown(remainingLockSeconds);
      document.querySelectorAll('[data-pin-countdown]').forEach(function (el) {
        el.textContent = formatted;
      });
    }, 1000);
  }

  function initPinGroup(groupEl) {
    var inputs = Array.prototype.slice.call(groupEl.querySelectorAll('.pin-digit-box'));
    var hiddenId = groupEl.getAttribute('data-hidden-target');
    var hiddenInput = hiddenId ? document.getElementById(hiddenId) : groupEl.querySelector('input[type="hidden"]');

    function sync(activeIdx) {
      if (isPinGroupLocked(groupEl)) {
        if (hiddenInput) {
          hiddenInput.value = '';
        }
        groupEl.classList.remove('is-pin-complete');
        inputs.forEach(function (inp) {
          inp.classList.remove('is-filled', 'is-pin-complete', 'is-active-box');
        });
        return '';
      }
      var combined = '';
      var firstEmpty = -1;
      inputs.forEach(function (inp, idx) {
        var clean = String(inp.value || '').replace(/\D+/g, '').slice(0, 1);
        inp.value = clean;
        combined += clean;
        if (clean === '' && firstEmpty === -1) {
          firstEmpty = idx;
        }
      });

      var complete = (combined.length === 6 && inputs.length === 6);
      var focusIdx = (typeof activeIdx === 'number' && activeIdx >= 0)
        ? activeIdx
        : (firstEmpty !== -1 ? firstEmpty : inputs.length - 1);

      if (hiddenInput) {
        hiddenInput.value = combined;
      }
      groupEl.classList.toggle('is-pin-complete', complete);

      inputs.forEach(function (inp, idx) {
        var hasVal = inp.value !== '';
        inp.classList.toggle('is-filled', hasVal);
        inp.classList.toggle('is-pin-complete', complete);
        inp.classList.toggle('is-active-box', !complete && idx === focusIdx);
      });

      return combined;
    }

    inputs.forEach(function (inp, idx) {
      inp.addEventListener('focus', function () {
        if (isPinGroupLocked(groupEl) || inp.disabled) {
          return;
        }
        sync(idx);
      });

      inp.addEventListener('input', function () {
        if (isPinGroupLocked(groupEl) || inp.disabled) {
          inp.value = '';
          return;
        }
        var raw = String(inp.value || '').replace(/\D+/g, '');
        if (raw.length > 1) {
          for (var k = 0; k < raw.length && (idx + k) < inputs.length; k++) {
            inputs[idx + k].value = raw.charAt(k);
          }
          var nextIdx = Math.min(inputs.length - 1, idx + raw.length);
          inputs[nextIdx].focus();
          sync(nextIdx);
          return;
        }

        inp.value = raw;
        if (raw !== '' && idx < inputs.length - 1) {
          inputs[idx + 1].focus();
          sync(idx + 1);
        } else {
          sync(idx);
        }
      });

      inp.addEventListener('keydown', function (e) {
        if (e.key === 'Backspace') {
          if (inp.value === '' && idx > 0) {
            e.preventDefault();
            inputs[idx - 1].value = '';
            inputs[idx - 1].focus();
            sync(idx - 1);
          } else {
            inp.value = '';
            sync(idx);
          }
        } else if (e.key === 'ArrowLeft' && idx > 0) {
          e.preventDefault();
          inputs[idx - 1].focus();
          sync(idx - 1);
        } else if (e.key === 'ArrowRight' && idx < inputs.length - 1) {
          e.preventDefault();
          inputs[idx + 1].focus();
          sync(idx + 1);
        }
      });

      inp.addEventListener('paste', function (e) {
        var pasted = (e.clipboardData && typeof e.clipboardData.getData === 'function')
          ? e.clipboardData.getData('text')
          : '';
        var digits = String(pasted || '').replace(/\D+/g, '').slice(0, 6);
        if (digits !== '') {
          e.preventDefault();
          for (var i = 0; i < inputs.length; i++) {
            inputs[i].value = digits.charAt(i) || '';
          }
          var targetIdx = Math.min(inputs.length - 1, digits.length);
          inputs[targetIdx].focus();
          sync(targetIdx);
        }
      });
    });

    return {
      sync: sync,
      focusFirstEmpty: function () {
        if (isPinGroupLocked(groupEl)) {
          return;
        }
        var empty = inputs.find(function (inp) { return !inp.disabled && inp.value === ''; }) || inputs[0];
        if (empty && !empty.disabled) {
          empty.focus();
        }
      },
      clear: function () {
        inputs.forEach(function (inp) { inp.value = ''; });
        sync(0);
      }
    };
  }

  var pinControllers = {};
  document.querySelectorAll('[data-pin-group]').forEach(function (groupEl) {
    var key = groupEl.getAttribute('data-pin-group') || '';
    if (key !== '') {
      pinControllers[key] = initPinGroup(groupEl);
    }
  });

  /* ========================================================================
     2. HTML5 Canvas Signature Pad & Modal Update TTD
     ======================================================================== */
  var canvas = document.getElementById('ttdSignatureCanvas');
  var canvasPlaceholder = document.getElementById('ttdCanvasPlaceholder');
  var signatureDataInput = document.getElementById('ttdSignatureData');
  var btnClearCanvas = document.getElementById('btnClearTtdCanvas');
  var updateTtdModalEl = document.getElementById('updateTtdModal');
  var updateTtdForm = document.getElementById('updateTtdForm');
  var ttdValidUntil = document.getElementById('ttdValidUntil');
  var ttdValidUntilTrigger = document.getElementById('ttdValidUntilTrigger');
  var ttdModalError = document.getElementById('ttdModalError');

  var hasDrawnSignature = false;
  var isDrawing = false;
  var ctx = null;
  var pendingRestoreImg = null;
  var canvasRenderedFromRestore = false;

  function configureCanvasContext(allowResize) {
    if (!canvas || typeof canvas.getContext !== 'function') {
      return;
    }
    var rect = canvas.getBoundingClientRect();
    var logicalWidth = rect.width > 0 ? Math.round(rect.width) : 598;
    var logicalHeight = rect.height > 0 ? Math.round(rect.height) : 241;
    var dpr = Math.min((typeof window !== 'undefined' && window.devicePixelRatio) ? window.devicePixelRatio : 1, 2);
    var targetWidth = Math.round(logicalWidth * dpr);
    var targetHeight = Math.round(logicalHeight * dpr);

    if (allowResize && (canvas.width !== targetWidth || canvas.height !== targetHeight)) {
      canvas.width = targetWidth;
      canvas.height = targetHeight;
    }
    ctx = canvas.getContext('2d');
    if (ctx) {
      var scaleX = logicalWidth > 0 ? (canvas.width / logicalWidth) : dpr;
      var scaleY = logicalHeight > 0 ? (canvas.height / logicalHeight) : dpr;
      ctx.setTransform(scaleX, 0, 0, scaleY, 0, 0);
      ctx.strokeStyle = '#0F172A';
      ctx.lineWidth = 2.6;
      ctx.lineCap = 'round';
      ctx.lineJoin = 'round';
    }
  }

  function drawRestoredSignatureOnCanvas() {
    if (!canvas || !pendingRestoreImg || !pendingRestoreImg.complete || !(pendingRestoreImg.naturalWidth > 0)) {
      return false;
    }
    var rect = canvas.getBoundingClientRect();
    if (rect.width <= 0 || rect.height <= 0) {
      return false;
    }
    configureCanvasContext(true);
    if (!ctx || typeof ctx.drawImage !== 'function') {
      return false;
    }
    var logicalW = Math.round(rect.width);
    var logicalH = Math.round(rect.height);
    var dpr = Math.min((typeof window !== 'undefined' && window.devicePixelRatio) ? window.devicePixelRatio : 1, 2);
    var targetW = pendingRestoreImg.naturalWidth / dpr;
    var targetH = pendingRestoreImg.naturalHeight / dpr;
    var fitScale = Math.min(1, (logicalW * 0.88) / targetW, (logicalH * 0.82) / targetH);
    var drawW = targetW * fitScale;
    var drawH = targetH * fitScale;
    var drawX = (logicalW - drawW) / 2;
    var drawY = (logicalH - drawH) / 2;
    ctx.clearRect(0, 0, logicalW, logicalH);
    ctx.drawImage(pendingRestoreImg, drawX, drawY, drawW, drawH);
    hasDrawnSignature = true;
    canvasRenderedFromRestore = true;
    pendingRestoreImg = null;
    if (canvasPlaceholder) {
      canvasPlaceholder.classList.add('d-none');
    }
    return true;
  }

  function clearCanvas() {
    if (!canvas) {
      return;
    }
    hasDrawnSignature = false;
    canvasRenderedFromRestore = false;
    pendingRestoreImg = null;
    configureCanvasContext(true);
    if (ctx) {
      var rect = canvas.getBoundingClientRect();
      var w = rect.width > 0 ? rect.width : canvas.width;
      var h = rect.height > 0 ? rect.height : canvas.height;
      ctx.clearRect(0, 0, w, h);
    }
    if (signatureDataInput) {
      signatureDataInput.value = '';
    }
    if (canvasPlaceholder) {
      canvasPlaceholder.classList.remove('d-none');
    }
  }

  var cachedCanvasRect = null;
  var lastPoint = null;
  var lastMidPoint = null;
  var activeCanvasPointerId = null;

  function getCanvasPoint(e, rectOverride) {
    var rect = rectOverride || cachedCanvasRect || canvas.getBoundingClientRect();
    var clientX = typeof e.clientX === 'number' ? e.clientX : 0;
    var clientY = typeof e.clientY === 'number' ? e.clientY : 0;
    return {
      x: clientX - rect.left,
      y: clientY - rect.top
    };
  }

  function showTtdError(msg) {
    if (ttdModalError) {
      ttdModalError.textContent = msg;
      ttdModalError.classList.remove('d-none');
    }
  }

  function hideTtdError() {
    if (ttdModalError) {
      ttdModalError.textContent = '';
      ttdModalError.classList.add('d-none');
    }
  }

  function exportTrimmedCanvasDataUrl() {
    if (!canvas || typeof canvas.toDataURL !== 'function') {
      return '';
    }
    if (
      ctx
      && typeof ctx.getImageData === 'function'
      && typeof document !== 'undefined'
      && typeof document.createElement === 'function'
      && canvas.width > 0
      && canvas.height > 0
    ) {
      try {
        var w = canvas.width;
        var h = canvas.height;
        var imgData = ctx.getImageData(0, 0, w, h);
        var data = imgData && imgData.data ? imgData.data : null;
        if (data && data.length >= w * h * 4) {
          var minX = w;
          var minY = h;
          var maxX = -1;
          var maxY = -1;
          for (var y = 0; y < h; y++) {
            var rowBase = y * w * 4;
            for (var x = 0; x < w; x++) {
              if (data[rowBase + (x * 4) + 3] > 8) {
                if (x < minX) minX = x;
                if (x > maxX) maxX = x;
                if (y < minY) minY = y;
                if (y > maxY) maxY = y;
              }
            }
          }
          if (maxX >= minX && maxY >= minY) {
            var inkW = maxX - minX + 1;
            var inkH = maxY - minY + 1;
            var dpr = Math.min((typeof window !== 'undefined' && window.devicePixelRatio) ? window.devicePixelRatio : 1, 2);
            var pad = Math.max(4, Math.round(6 * dpr));
            var trimCanvas = document.createElement('canvas');
            if (trimCanvas && typeof trimCanvas.getContext === 'function') {
              trimCanvas.width = inkW + (pad * 2);
              trimCanvas.height = inkH + (pad * 2);
              var trimCtx = trimCanvas.getContext('2d');
              if (trimCtx && typeof trimCtx.drawImage === 'function' && typeof trimCanvas.toDataURL === 'function') {
                trimCtx.drawImage(canvas, minX, minY, inkW, inkH, pad, pad, inkW, inkH);
                return trimCanvas.toDataURL('image/png');
              }
            }
          }
        }
      } catch (_err) {
        // Fallback ke ekspor kanvas penuh bila pembacaan piksel gagal
      }
    }
    return canvas.toDataURL('image/png');
  }

  if (canvas) {
    configureCanvasContext(true);

    function drawSmoothSegment(pt) {
      if (!lastPoint || !lastMidPoint) {
        lastPoint = pt;
        lastMidPoint = pt;
        return;
      }
      var mid = {
        x: (lastPoint.x + pt.x) * 0.5,
        y: (lastPoint.y + pt.y) * 0.5
      };
      ctx.beginPath();
      ctx.moveTo(lastMidPoint.x, lastMidPoint.y);
      ctx.quadraticCurveTo(lastPoint.x, lastPoint.y, mid.x, mid.y);
      ctx.stroke();
      lastPoint = pt;
      lastMidPoint = mid;
    }

    canvas.addEventListener('pointerdown', function (e) {
      if (e.button !== undefined && e.button !== 0 && e.pointerType === 'mouse') {
        return;
      }
      if (typeof e.preventDefault === 'function') {
        e.preventDefault();
      }
      configureCanvasContext(!hasDrawnSignature);
      if (!ctx) {
        return;
      }
      isDrawing = true;
      hasDrawnSignature = true;
      activeCanvasPointerId = e.pointerId !== undefined ? e.pointerId : null;
      cachedCanvasRect = canvas.getBoundingClientRect();
      hideTtdError();
      if (canvasPlaceholder) {
        canvasPlaceholder.classList.add('d-none');
      }
      var pt = getCanvasPoint(e, cachedCanvasRect);
      lastPoint = pt;
      lastMidPoint = pt;
      ctx.beginPath();
      ctx.moveTo(pt.x, pt.y);
      ctx.lineTo(pt.x + 0.01, pt.y + 0.01);
      ctx.stroke();
      if (typeof canvas.setPointerCapture === 'function' && e.pointerId !== undefined) {
        try {
          canvas.setPointerCapture(e.pointerId);
        } catch (_err) {
          // Abaikan bila tidak didukung
        }
      }
    }, { passive: false });

    canvas.addEventListener('pointermove', function (e) {
      if (!isDrawing || !ctx) {
        return;
      }
      if (activeCanvasPointerId !== null && e.pointerId !== undefined && e.pointerId !== activeCanvasPointerId) {
        return;
      }
      if (typeof e.preventDefault === 'function') {
        e.preventDefault();
      }
      var events = (typeof e.getCoalescedEvents === 'function') ? e.getCoalescedEvents() : null;
      if (events && events.length > 0) {
        for (var i = 0; i < events.length; i++) {
          drawSmoothSegment(getCanvasPoint(events[i], cachedCanvasRect));
        }
      } else {
        drawSmoothSegment(getCanvasPoint(e, cachedCanvasRect));
      }
    }, { passive: false });

    function stopDrawing(e) {
      if (activeCanvasPointerId !== null && e && e.pointerId !== undefined && e.pointerId !== activeCanvasPointerId) {
        return;
      }
      if (isDrawing) {
        if (ctx && lastPoint && lastMidPoint) {
          ctx.beginPath();
          ctx.moveTo(lastMidPoint.x, lastMidPoint.y);
          ctx.lineTo(lastPoint.x, lastPoint.y);
          ctx.stroke();
        }
        isDrawing = false;
        lastPoint = null;
        lastMidPoint = null;
        cachedCanvasRect = null;
        activeCanvasPointerId = null;
      }
    }

    canvas.addEventListener('pointerup', stopDrawing);
    canvas.addEventListener('pointercancel', stopDrawing);
  }

  if (btnClearCanvas) {
    btnClearCanvas.addEventListener('click', function () {
      clearCanvas();
      hideTtdError();
    });
  }

  var autoOpenModal = pageRoot ? pageRoot.getAttribute('data-open-modal') : '';

  if (updateTtdModalEl) {
    updateTtdModalEl.addEventListener('shown.bs.modal', function () {
      if (pendingRestoreImg) {
        drawRestoredSignatureOnCanvas();
      } else if (!hasDrawnSignature) {
        configureCanvasContext(true);
      }
      if (autoOpenModal === 'ttd') {
        var pinCtrl = pinControllers['ttdPinDigit'];
        if (pinCtrl) {
          pinCtrl.focusFirstEmpty();
        }
      }
    });
    updateTtdModalEl.addEventListener('hidden.bs.modal', function () {
      closeAllDatepickers(null);
      var pinCtrl = pinControllers['ttdPinDigit'];
      if (pinCtrl) {
        pinCtrl.clear();
      }
      if (!isPinLockedState) {
        hideTtdError();
      }
    });
  }

  if (updateTtdForm) {
    updateTtdForm.addEventListener('submit', function (e) {
      if (isPinLockedState) {
        e.preventDefault();
        showTtdError('Terlalu banyak percobaan PIN yang gagal. Kolom PIN dikunci sementara selama 15 menit demi keamanan.');
        return;
      }
      var pinCtrl = pinControllers['ttdPinDigit'];
      var pinVal = pinCtrl ? pinCtrl.sync() : '';

      if (!hasDrawnSignature || !canvas) {
        e.preventDefault();
        showTtdError('Silakan goreskan tanda tangan pada kanvas terlebih dahulu.');
        return;
      }

      var dateVal = ttdValidUntil ? String(ttdValidUntil.value || '').trim() : '';
      if (!/^\d{4}-\d{2}-\d{2}$/.test(dateVal)) {
        e.preventDefault();
        showTtdError('Tanggal berlaku sampai wajib diisi.');
        if (ttdValidUntilTrigger) {
          ttdValidUntilTrigger.focus();
        }
        return;
      }

      var dpWrap = ttdValidUntil ? ttdValidUntil.closest('[data-dosen-datepicker]') : null;
      var minDate = dpWrap ? String(dpWrap.getAttribute('data-dp-min') || '') : '';
      var maxDate = dpWrap ? String(dpWrap.getAttribute('data-dp-max') || '') : '';
      if (minDate !== '' && dateVal < minDate) {
        e.preventDefault();
        showTtdError('Tanggal berlaku sampai tidak boleh berada di masa lalu.');
        if (ttdValidUntilTrigger) {
          ttdValidUntilTrigger.focus();
        }
        return;
      }
      if (maxDate !== '' && dateVal > maxDate) {
        e.preventDefault();
        showTtdError('Masa berlaku tanda tangan maksimal 5 tahun dari hari ini.');
        if (ttdValidUntilTrigger) {
          ttdValidUntilTrigger.focus();
        }
        return;
      }

      if (!/^\d{6}$/.test(pinVal)) {
        e.preventDefault();
        showTtdError('PIN otorisasi wajib terdiri dari tepat 6 digit angka.');
        if (pinCtrl) {
          pinCtrl.focusFirstEmpty();
        }
        return;
      }

      if (signatureDataInput && (!pendingRestoreImg || canvasRenderedFromRestore)) {
        signatureDataInput.value = exportTrimmedCanvasDataUrl();
      }
      hideTtdError();
    });
  }

  /* ========================================================================
     3. Modal Update PIN
     ======================================================================== */
  var updatePinModalEl = document.getElementById('updatePinModal');
  var updatePinForm = document.getElementById('updatePinForm');
  var pinModalError = document.getElementById('pinModalError');

  function showPinModalError(msg) {
    if (pinModalError) {
      pinModalError.textContent = msg;
      pinModalError.classList.remove('d-none');
    }
  }

  function hidePinModalError() {
    if (pinModalError) {
      pinModalError.textContent = '';
      pinModalError.classList.add('d-none');
    }
  }

  if (updatePinModalEl) {
    updatePinModalEl.addEventListener('shown.bs.modal', function () {
      if (isPinLockedState) {
        return;
      }
      var oldCtrl = pinControllers['oldPinDigit'];
      if (oldCtrl) {
        oldCtrl.focusFirstEmpty();
      }
    });
    updatePinModalEl.addEventListener('hidden.bs.modal', function () {
      ['oldPinDigit', 'newPinDigit', 'confirmPinDigit'].forEach(function (key) {
        if (pinControllers[key]) {
          pinControllers[key].clear();
        }
      });
      if (!isPinLockedState) {
        hidePinModalError();
      }
    });
  }

  if (updatePinForm) {
    updatePinForm.addEventListener('submit', function (e) {
      if (isPinLockedState) {
        e.preventDefault();
        showPinModalError('Terlalu banyak percobaan PIN yang gagal. Kolom PIN dikunci sementara selama 15 menit demi keamanan.');
        return;
      }
      var oldCtrl = pinControllers['oldPinDigit'];
      var newCtrl = pinControllers['newPinDigit'];
      var confirmCtrl = pinControllers['confirmPinDigit'];

      var oldVal = oldCtrl ? oldCtrl.sync() : '';
      var newVal = newCtrl ? newCtrl.sync() : '';
      var confirmVal = confirmCtrl ? confirmCtrl.sync() : '';

      if (!/^\d{6}$/.test(oldVal)) {
        e.preventDefault();
        showPinModalError('PIN sebelumnya wajib terdiri dari tepat 6 digit angka.');
        if (oldCtrl) { oldCtrl.focusFirstEmpty(); }
        return;
      }

      if (!/^\d{6}$/.test(newVal)) {
        e.preventDefault();
        showPinModalError('PIN terbaru wajib terdiri dari tepat 6 digit angka.');
        if (newCtrl) { newCtrl.focusFirstEmpty(); }
        return;
      }

      if (!/^\d{6}$/.test(confirmVal)) {
        e.preventDefault();
        showPinModalError('Verifikasi PIN terbaru wajib terdiri dari tepat 6 digit angka.');
        if (confirmCtrl) { confirmCtrl.focusFirstEmpty(); }
        return;
      }

      if (newVal !== confirmVal) {
        e.preventDefault();
        showPinModalError('Verifikasi PIN terbaru tidak cocok dengan PIN terbaru.');
        if (confirmCtrl) { confirmCtrl.focusFirstEmpty(); }
        return;
      }

      if (newVal === oldVal) {
        e.preventDefault();
        showPinModalError('PIN terbaru tidak boleh sama dengan PIN sebelumnya.');
        if (newCtrl) { newCtrl.focusFirstEmpty(); }
        return;
      }

      hidePinModalError();
    });
  }

  /* ========================================================================
     3b. Modal Reset PIN (Verifikasi Password + PIN Baru 6-Digit)
     ======================================================================== */
  var resetPinModalEl = document.getElementById('resetPinModal');
  var resetPinForm = document.getElementById('resetPinForm');
  var resetPinPasswordInput = document.getElementById('resetPinPassword');
  var btnToggleResetPinPassword = document.getElementById('btnToggleResetPinPassword');
  var resetPinModalError = document.getElementById('resetPinModalError');

  function showResetPinModalError(msg) {
    if (resetPinModalError) {
      resetPinModalError.textContent = msg;
      resetPinModalError.classList.remove('d-none');
    }
  }

  function hideResetPinModalError() {
    if (resetPinModalError) {
      resetPinModalError.textContent = '';
      resetPinModalError.classList.add('d-none');
    }
  }

  if (btnToggleResetPinPassword && resetPinPasswordInput) {
    btnToggleResetPinPassword.addEventListener('click', function () {
      var isHidden = resetPinPasswordInput.type === 'password';
      resetPinPasswordInput.type = isHidden ? 'text' : 'password';
      btnToggleResetPinPassword.setAttribute('aria-pressed', isHidden ? 'true' : 'false');
      btnToggleResetPinPassword.setAttribute('aria-label', isHidden ? 'Sembunyikan kata sandi' : 'Tampilkan kata sandi');
      var icon = btnToggleResetPinPassword.querySelector('i');
      if (icon) {
        icon.classList.toggle('fa-eye', !isHidden);
        icon.classList.toggle('fa-eye-slash', isHidden);
      }
    });
  }

  if (resetPinModalEl) {
    resetPinModalEl.addEventListener('shown.bs.modal', function () {
      if (resetPinPasswordInput) {
        resetPinPasswordInput.focus();
      }
    });
    resetPinModalEl.addEventListener('hidden.bs.modal', function () {
      if (resetPinPasswordInput) {
        resetPinPasswordInput.value = '';
        resetPinPasswordInput.type = 'password';
      }
      if (btnToggleResetPinPassword) {
        btnToggleResetPinPassword.setAttribute('aria-pressed', 'false');
        btnToggleResetPinPassword.setAttribute('aria-label', 'Tampilkan kata sandi');
        var icon = btnToggleResetPinPassword.querySelector('i');
        if (icon) {
          icon.classList.add('fa-eye');
          icon.classList.remove('fa-eye-slash');
        }
      }
      ['resetNewPinDigit', 'resetConfirmPinDigit'].forEach(function (key) {
        if (pinControllers[key]) {
          pinControllers[key].clear();
        }
      });
      hideResetPinModalError();
    });
  }

  if (resetPinForm) {
    resetPinForm.addEventListener('submit', function (e) {
      var pwdVal = resetPinPasswordInput ? String(resetPinPasswordInput.value || '') : '';
      var newCtrl = pinControllers['resetNewPinDigit'];
      var confirmCtrl = pinControllers['resetConfirmPinDigit'];

      var newVal = newCtrl ? newCtrl.sync() : '';
      var confirmVal = confirmCtrl ? confirmCtrl.sync() : '';

      if (pwdVal === '') {
        e.preventDefault();
        showResetPinModalError('Kata sandi akun wajib diisi untuk mengatur ulang PIN.');
        if (resetPinPasswordInput) { resetPinPasswordInput.focus(); }
        return;
      }

      if (!/^\d{6}$/.test(newVal)) {
        e.preventDefault();
        showResetPinModalError('PIN terbaru wajib terdiri dari tepat 6 digit angka.');
        if (newCtrl) { newCtrl.focusFirstEmpty(); }
        return;
      }

      if (!/^\d{6}$/.test(confirmVal)) {
        e.preventDefault();
        showResetPinModalError('Verifikasi PIN terbaru wajib terdiri dari tepat 6 digit angka.');
        if (confirmCtrl) { confirmCtrl.focusFirstEmpty(); }
        return;
      }

      if (newVal !== confirmVal) {
        e.preventDefault();
        showResetPinModalError('Verifikasi PIN terbaru tidak cocok dengan PIN terbaru.');
        if (confirmCtrl) { confirmCtrl.focusFirstEmpty(); }
        return;
      }

      hideResetPinModalError();
    });
  }

  /* ========================================================================
     4. Restore Signature Stroke & Auto-Open Modal on Server Validation Error
     ======================================================================== */
  var restoredSigUri = (autoOpenModal === 'ttd' && signatureDataInput)
    ? String(signatureDataInput.value || '').trim()
    : '';
  if (restoredSigUri.indexOf('data:image/png;base64,') === 0) {
    hasDrawnSignature = true;
    if (canvasPlaceholder) {
      canvasPlaceholder.classList.add('d-none');
    }
    if (typeof Image === 'function') {
      var img = new Image();
      pendingRestoreImg = img;
      img.onload = function () {
        if (pendingRestoreImg === img) {
          drawRestoredSignatureOnCanvas();
        }
      };
      img.src = restoredSigUri;
    }
  }

  if (typeof bootstrap !== 'undefined' && bootstrap.Modal) {
    if (autoOpenModal === 'ttd' && updateTtdModalEl) {
      bootstrap.Modal.getOrCreateInstance(updateTtdModalEl).show();
    } else if (autoOpenModal === 'pin' && updatePinModalEl) {
      bootstrap.Modal.getOrCreateInstance(updatePinModalEl).show();
    } else if (autoOpenModal === 'reset_pin' && resetPinModalEl) {
      bootstrap.Modal.getOrCreateInstance(resetPinModalEl).show();
    }
  }
});
