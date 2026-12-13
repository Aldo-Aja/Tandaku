/**
 * Tandaku Mahasiswa: Interactive Datepicker (61:8304) & Modal Pratinjau PDF Selesai (61:3598)
 */
document.addEventListener('DOMContentLoaded', () => {
  /* ========================================================================
     1. Interactive Calendar Datepicker (Dokumen Saya - Figma 61:8304)
     ======================================================================== */
  const MONTHS_ID = [
    'JANUARI', 'FEBRUARI', 'MARET', 'APRIL', 'MEI', 'JUNI',
    'JULI', 'AGUSTUS', 'SEPTEMBER', 'OKTOBER', 'NOVEMBER', 'DESEMBER',
  ];
  const MONTHS_SHORT_ID = [
    'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun',
    'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des',
  ];
  const WEEKDAYS_ID = ['MIN', 'SEN', 'SEL', 'RAB', 'KAM', 'JUM', 'SAB'];

  const pad2 = (n) => (n < 10 ? `0${n}` : String(n));

  const formatIsoToDisplay = (iso) => {
    if (!/^\d{4}-\d{2}-\d{2}$/.test(iso || '')) {
      return '';
    }
    const [y, m, d] = iso.split('-');
    return `${d}-${m}-${y}`;
  };

  const parseIsoDate = (iso) => {
    if (!/^\d{4}-\d{2}-\d{2}$/.test(iso || '')) {
      return null;
    }
    const [y, m, d] = iso.split('-').map(Number);
    const dt = new Date(y, m - 1, d);
    if (dt.getFullYear() !== y || dt.getMonth() !== m - 1 || dt.getDate() !== d) {
      return null;
    }
    return dt;
  };

  const datepickers = Array.from(document.querySelectorAll('[data-mhs-datepicker]'));

  const closeAllDatepickers = (exceptWrap = null) => {
    datepickers.forEach((wrap) => {
      if (wrap === exceptWrap) {
        return;
      }
      const trigger = wrap.querySelector('[data-dp-trigger]');
      const popover = wrap.querySelector('[data-dp-popover]');
      if (popover) {
        popover.classList.add('d-none');
      }
      if (trigger) {
        trigger.setAttribute('aria-expanded', 'false');
      }
    });
  };

  datepickers.forEach((wrap) => {
    const hiddenInput = wrap.querySelector('[data-dp-input]');
    const trigger = wrap.querySelector('[data-dp-trigger]');
    const valueLabel = wrap.querySelector('[data-dp-value]');
    const popover = wrap.querySelector('[data-dp-popover]');
    if (!hiddenInput || !trigger || !popover) {
      return;
    }

    const form = wrap.closest('form');
    const selectedIso = hiddenInput.value || '';
    const initialDate = parseIsoDate(selectedIso) || new Date();
    let viewYear = initialDate.getFullYear();
    let viewMonth = initialDate.getMonth();
    let viewMode = 'days';

    const buildPopover = () => {
      popover.replaceChildren();

      // Header (#5E4AE3 + BULAN TAHUN)
      const header = document.createElement('div');
      header.className = 'mhs-dp-header';

      const prevBtn = document.createElement('button');
      prevBtn.type = 'button';
      prevBtn.className = 'mhs-dp-nav-btn';
      prevBtn.setAttribute('aria-label', 'Bulan sebelumnya');
      const attrMinIso = String(wrap.getAttribute('data-dp-min') || '').trim();
      const attrMaxIso = String(wrap.getAttribute('data-dp-max') || '').trim();
      const pairedFromInput = form && (hiddenInput.name === 'date_to' || hiddenInput.name === 'valid_until')
        ? form.querySelector(hiddenInput.name === 'date_to' ? 'input[name="date_from"]' : 'input[name="valid_from"]')
        : null;
      const pairedToInput = form && (hiddenInput.name === 'date_from' || hiddenInput.name === 'valid_from')
        ? form.querySelector(hiddenInput.name === 'date_from' ? 'input[name="date_to"]' : 'input[name="valid_until"]')
        : null;
      const pairedMinIso = pairedFromInput && /^\d{4}-\d{2}-\d{2}$/.test(pairedFromInput.value) ? pairedFromInput.value : '';
      const pairedMaxIso = pairedToInput && /^\d{4}-\d{2}-\d{2}$/.test(pairedToInput.value) ? pairedToInput.value : '';
      const effectiveMinIso = attrMinIso !== '' && pairedMinIso !== '' ? (attrMinIso > pairedMinIso ? attrMinIso : pairedMinIso) : (attrMinIso || pairedMinIso);
      const effectiveMaxIso = attrMaxIso !== '' && pairedMaxIso !== '' ? (attrMaxIso < pairedMaxIso ? attrMaxIso : pairedMaxIso) : (attrMaxIso || pairedMaxIso);

      const minYearBound = effectiveMinIso !== '' ? parseInt(effectiveMinIso.slice(0, 4), 10) : null;
      const maxYearBound = effectiveMaxIso !== '' ? parseInt(effectiveMaxIso.slice(0, 4), 10) : null;
      const yearStart = Math.floor(viewYear / 12) * 12;

      let prevDisabled = false;
      let nextDisabled = false;
      let prevLabel = 'Bulan sebelumnya';
      let nextLabel = 'Bulan berikutnya';
      if (viewMode === 'days') {
        const prevMonthLastDate = new Date(viewYear, viewMonth, 0);
        const prevMonthLastIso = `${prevMonthLastDate.getFullYear()}-${pad2(prevMonthLastDate.getMonth() + 1)}-${pad2(prevMonthLastDate.getDate())}`;
        const nextMonthFirstDate = new Date(viewYear, viewMonth + 1, 1);
        const nextMonthFirstIso = `${nextMonthFirstDate.getFullYear()}-${pad2(nextMonthFirstDate.getMonth() + 1)}-${pad2(nextMonthFirstDate.getDate())}`;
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

      prevBtn.setAttribute('aria-label', prevLabel);
      prevBtn.innerHTML = '<svg width="12" height="12" viewBox="0 0 16 16" fill="none" aria-hidden="true" style="display:block"><path d="M10 3.5L5.5 8L10 12.5" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/></svg>';
      if (prevDisabled) {
        prevBtn.disabled = true;
        prevBtn.style.opacity = '0.35';
        prevBtn.style.cursor = 'not-allowed';
      }
      prevBtn.addEventListener('click', (e) => {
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

      const titleBtn = document.createElement('button');
      titleBtn.type = 'button';
      titleBtn.className = 'mhs-dp-title-btn';
      if (viewMode === 'days') {
        titleBtn.textContent = `${MONTHS_ID[viewMonth]} ${viewYear}`;
        titleBtn.addEventListener('click', (e) => {
          e.stopPropagation();
          viewMode = 'months';
          buildPopover();
        });
      } else if (viewMode === 'months') {
        titleBtn.textContent = String(viewYear);
        titleBtn.addEventListener('click', (e) => {
          e.stopPropagation();
          viewMode = 'years';
          buildPopover();
        });
      } else {
        titleBtn.textContent = `${yearStart} - ${yearStart + 11}`;
        titleBtn.disabled = true;
      }

      const nextBtn = document.createElement('button');
      nextBtn.type = 'button';
      nextBtn.className = 'mhs-dp-nav-btn';
      nextBtn.setAttribute('aria-label', nextLabel);
      nextBtn.innerHTML = '<svg width="12" height="12" viewBox="0 0 16 16" fill="none" aria-hidden="true" style="display:block"><path d="M6 3.5L10.5 8L6 12.5" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/></svg>';
      if (nextDisabled) {
        nextBtn.disabled = true;
        nextBtn.style.opacity = '0.35';
        nextBtn.style.cursor = 'not-allowed';
      }
      nextBtn.addEventListener('click', (e) => {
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

      const today = new Date();
      const todayIso = `${today.getFullYear()}-${pad2(today.getMonth() + 1)}-${pad2(today.getDate())}`;
      const currentSelected = hiddenInput.value || '';

      if (viewMode === 'months') {
        const monthGrid = document.createElement('div');
        monthGrid.className = 'mhs-dp-subgrid';
        MONTHS_SHORT_ID.forEach((shortName, mIdx) => {
          const mBtn = document.createElement('button');
          mBtn.type = 'button';
          mBtn.className = 'mhs-dp-subcell';
          mBtn.textContent = shortName;

          const mStartIso = `${viewYear}-${pad2(mIdx + 1)}-01`;
          const mEndD = new Date(viewYear, mIdx + 1, 0);
          const mEndIso = `${mEndD.getFullYear()}-${pad2(mEndD.getMonth() + 1)}-${pad2(mEndD.getDate())}`;
          const monthDisabled = (effectiveMinIso !== '' && mEndIso < effectiveMinIso) || (effectiveMaxIso !== '' && mStartIso > effectiveMaxIso);
          if (monthDisabled) mBtn.disabled = true;
          if (mIdx === viewMonth) mBtn.classList.add('is-selected');
          mBtn.addEventListener('click', (e) => {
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
        const yearGrid = document.createElement('div');
        yearGrid.className = 'mhs-dp-subgrid';
        for (let yr = yearStart; yr < yearStart + 12; yr++) {
          const yBtn = document.createElement('button');
          yBtn.type = 'button';
          yBtn.className = 'mhs-dp-subcell';
          yBtn.textContent = String(yr);
          const yDisabled = (minYearBound !== null && yr < minYearBound) || (maxYearBound !== null && yr > maxYearBound);
          if (yDisabled) yBtn.disabled = true;
          if (yr === viewYear) yBtn.classList.add('is-selected');
          yBtn.addEventListener('click', (e) => {
            e.stopPropagation();
            if (yDisabled) return;
            viewYear = yr;
            viewMode = 'months';
            buildPopover();
          });
          yearGrid.appendChild(yBtn);
        }
        popover.appendChild(yearGrid);
      } else {
        // Weekday row
        const weekdaysRow = document.createElement('div');
        weekdaysRow.className = 'mhs-dp-weekdays';
        WEEKDAYS_ID.forEach((wd) => {
          const wdEl = document.createElement('span');
          wdEl.className = 'mhs-dp-weekday';
          wdEl.textContent = wd;
          weekdaysRow.appendChild(wdEl);
        });
        popover.appendChild(weekdaysRow);

        // Day grid
        const grid = document.createElement('div');
        grid.className = 'mhs-dp-grid';

        const firstDayOfMonth = new Date(viewYear, viewMonth, 1).getDay();
        const daysInMonth = new Date(viewYear, viewMonth + 1, 0).getDate();
        const prevMonthDays = new Date(viewYear, viewMonth, 0).getDate();

        const appendDayCell = (cellDate, isOutside) => {
          const cy = cellDate.getFullYear();
          const cm = cellDate.getMonth() + 1;
          const cd = cellDate.getDate();
          const iso = `${cy}-${pad2(cm)}-${pad2(cd)}`;
          const btn = document.createElement('button');
          btn.type = 'button';
          btn.className = 'mhs-dp-day' + (isOutside ? ' is-outside' : '');
          const outOfRange = (effectiveMinIso !== '' && iso < effectiveMinIso) || (effectiveMaxIso !== '' && iso > effectiveMaxIso);
          if (outOfRange) {
            btn.disabled = true;
          }
          if (iso === todayIso) {
            btn.classList.add('is-today');
          }
          if (iso === currentSelected) {
            btn.classList.add('is-selected');
            btn.setAttribute('aria-pressed', 'true');
          }
          btn.textContent = String(cd);
          btn.setAttribute('aria-label', `Pilih tanggal ${pad2(cd)}-${pad2(cm)}-${cy}`);
          btn.addEventListener('click', (e) => {
            e.stopPropagation();
            if (!outOfRange) {
              viewYear = cy;
              viewMonth = cm - 1;
              applyDateValue(iso);
            }
          });
          grid.appendChild(btn);
        };

        for (let i = firstDayOfMonth - 1; i >= 0; i--) {
          appendDayCell(new Date(viewYear, viewMonth - 1, prevMonthDays - i), true);
        }
        for (let day = 1; day <= daysInMonth; day++) {
          appendDayCell(new Date(viewYear, viewMonth, day), false);
        }
        const totalCells = firstDayOfMonth + daysInMonth;
        const remainder = totalCells % 7;
        if (remainder !== 0) {
          for (let t = 1; t <= 7 - remainder; t++) {
            appendDayCell(new Date(viewYear, viewMonth + 1, t), true);
          }
        }

        popover.appendChild(grid);
      }

      // Footer quick actions
      const footer = document.createElement('div');
      footer.className = 'mhs-dp-footer';

      const clearBtn = document.createElement('button');
      clearBtn.type = 'button';
      clearBtn.className = 'mhs-dp-footer-btn';
      clearBtn.textContent = 'Hapus';
      clearBtn.addEventListener('click', (e) => {
        e.stopPropagation();
        applyDateValue('');
      });

      const todayBtn = document.createElement('button');
      todayBtn.type = 'button';
      todayBtn.className = 'mhs-dp-footer-btn is-today-btn';
      todayBtn.textContent = 'Hari Ini';
      const todayOutOfRange = (effectiveMinIso !== '' && todayIso < effectiveMinIso) || (effectiveMaxIso !== '' && todayIso > effectiveMaxIso);
      if (todayOutOfRange) {
        todayBtn.disabled = true;
        todayBtn.style.opacity = '0.45';
        todayBtn.style.cursor = 'not-allowed';
      }
      todayBtn.addEventListener('click', (e) => {
        e.stopPropagation();
        if (!todayOutOfRange) {
          applyDateValue(todayIso);
        }
      });

      footer.appendChild(clearBtn);
      footer.appendChild(todayBtn);
      popover.appendChild(footer);
    };

    const applyDateValue = (iso) => {
      hiddenInput.value = iso;
      if (valueLabel) {
        if (iso) {
          valueLabel.textContent = formatIsoToDisplay(iso);
          valueLabel.classList.remove('is-placeholder');
        } else {
          valueLabel.textContent = 'dd/mm/yyyy';
          valueLabel.classList.add('is-placeholder');
        }
      }
      popover.classList.add('d-none');
      trigger.setAttribute('aria-expanded', 'false');
      if (form) {
        form.submit();
      }
    };

    trigger.addEventListener('click', (e) => {
      e.preventDefault();
      e.stopPropagation();
      const willOpen = popover.classList.contains('d-none');
      closeAllDatepickers(wrap);
      if (willOpen) {
        const currentParsed = parseIsoDate(hiddenInput.value || '');
        if (currentParsed) {
          viewYear = currentParsed.getFullYear();
          viewMonth = currentParsed.getMonth();
        }
        viewMode = 'days';
        buildPopover();
        popover.classList.remove('d-none');
        trigger.setAttribute('aria-expanded', 'true');
      } else {
        popover.classList.add('d-none');
        trigger.setAttribute('aria-expanded', 'false');
      }
    });

    popover.addEventListener('click', (e) => {
      e.stopPropagation();
    });
  });

  if (datepickers.length > 0) {
    document.addEventListener('click', (e) => {
      const target = e.target;
      if (!(target instanceof Element) || !target.closest('[data-mhs-datepicker]')) {
        closeAllDatepickers();
      }
    });

    document.addEventListener('keydown', (e) => {
      if (e.key === 'Escape') {
        closeAllDatepickers();
      }
    });
  }

  /* ========================================================================
     2. Modal Pratinjau Dokumen Pengajuan Selesai (Figma 61:3598)
     ======================================================================== */
  const modalEl = document.getElementById('completedDocPreviewModal');
  if (!modalEl) {
    return;
  }

  const previewModal = typeof bootstrap !== 'undefined' ? new bootstrap.Modal(modalEl) : null;
  const docTitleEl = document.getElementById('completedPreviewDocTitle');
  const docMetaEl = document.getElementById('completedPreviewDocMeta');
  const downloadLinkEl = document.getElementById('completedPreviewDownloadLink');
  const trackingLinkEl = document.getElementById('completedPreviewTrackingLink');
  const customDownloadDocIdEl = document.getElementById('customDownloadDocId');
  const downloadPopoverWrap = document.getElementById('completedDownloadPopoverWrap');
  const btnToggleDownloadOptions = document.getElementById('btnToggleDownloadOptions');
  const completedDownloadPopover = document.getElementById('completedDownloadPopover');
  const customDownloadSizeRange = document.getElementById('customDownloadSizeRange');
  const customDownloadSizeNumber = document.getElementById('customDownloadSizeNumber');
  const customDownloadSizeLabel = document.getElementById('customDownloadSizeLabel');
  const customDownloadSizeUnit = document.getElementById('customDownloadSizeUnit');
  const btnToggleSizeUnit = document.getElementById('btnToggleSizeUnit');
  const sizeUnitThumb = document.getElementById('sizeUnitThumb');
  const toggleMergeDoc = document.getElementById('toggleMergeDoc');
  const mergeFileInputWrap = document.getElementById('mergeFileInputWrap');
  const mergeExtraFilesInput = document.getElementById('mergeExtraFilesInput');
  const canvasEl = document.getElementById('completedPreviewPdfCanvas');
  const statusBoxEl = document.getElementById('completedPreviewStatusBox');
  const statusTextEl = document.getElementById('completedPreviewStatusText');
  const statusIconEl = document.getElementById('completedPreviewStatusIcon');
  const pageBadgeEl = document.getElementById('completedPreviewPageBadge');
  const zoomBadgeEl = document.getElementById('completedPreviewZoomBadge');
  const btnPrev = document.getElementById('btnCompletedPrevPage');
  const btnNext = document.getElementById('btnCompletedNextPage');
  const btnZoomOut = document.getElementById('btnCompletedZoomOut');
  const btnZoomIn = document.getElementById('btnCompletedZoomIn');

  let activePdfDoc = null;
  let currentPage = 1;
  let totalPages = 1;
  let zoomScale = 1.0;
  let renderSeq = 0;

  const setStatus = (mode, message) => {
    if (!statusBoxEl || !canvasEl) {
      return;
    }
    if (mode === 'ready') {
      statusBoxEl.classList.add('d-none');
      canvasEl.classList.remove('d-none');
      return;
    }
    canvasEl.classList.add('d-none');
    statusBoxEl.classList.remove('d-none');
    if (statusTextEl) {
      statusTextEl.textContent = message;
    }
    if (statusIconEl) {
      statusIconEl.className = mode === 'error'
        ? 'fa-solid fa-circle-exclamation fs-3 text-danger'
        : 'fa-solid fa-spinner fa-spin fs-3 text-primary';
    }
  };

  const updateToolbar = () => {
    if (pageBadgeEl) {
      pageBadgeEl.textContent = `HALAMAN ${currentPage} / ${totalPages}`;
    }
    if (zoomBadgeEl) {
      zoomBadgeEl.textContent = `SKALA ${Math.round(zoomScale * 100)}%`;
    }
    if (btnPrev) {
      btnPrev.disabled = !activePdfDoc || currentPage <= 1;
    }
    if (btnNext) {
      btnNext.disabled = !activePdfDoc || currentPage >= totalPages;
    }
    if (btnZoomOut) {
      btnZoomOut.disabled = !activePdfDoc || zoomScale <= 0.5;
    }
    if (btnZoomIn) {
      btnZoomIn.disabled = !activePdfDoc || zoomScale >= 2.5;
    }
  };

  const renderPage = async () => {
    if (!activePdfDoc || !canvasEl) {
      return;
    }
    const seq = ++renderSeq;
    try {
      const page = await activePdfDoc.getPage(currentPage);
      if (seq !== renderSeq) {
        return;
      }
      const viewport = page.getViewport({ scale: 1.25 * zoomScale });
      const dpr = Math.min(window.devicePixelRatio || 1, 2);
      canvasEl.width = Math.floor(viewport.width * dpr);
      canvasEl.height = Math.floor(viewport.height * dpr);
      canvasEl.style.width = `${Math.floor(viewport.width)}px`;
      canvasEl.style.height = `${Math.floor(viewport.height)}px`;

      const ctx = canvasEl.getContext('2d');
      if (!ctx) {
        setStatus('error', 'Kanvas peramban tidak tersedia untuk pratinjau PDF.');
        return;
      }
      ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
      await page.render({ canvasContext: ctx, viewport }).promise;
      if (seq !== renderSeq) {
        return;
      }
      setStatus('ready', '');
      updateToolbar();
    } catch {
      setStatus('error', 'Gagal menampilkan halaman PDF. Silakan gunakan tombol Unduh PDF.');
    }
  };

  const loadCompletedPreview = async (triggerBtn) => {
    const docId = triggerBtn.getAttribute('data-doc-id') || '';
    const docTitle = triggerBtn.getAttribute('data-doc-title') || 'Pratinjau Dokumen Pengajuan';
    const docVersion = triggerBtn.getAttribute('data-doc-version') || '';
    const previewUrl = triggerBtn.getAttribute('data-preview-url') || '';
    const downloadUrl = triggerBtn.getAttribute('data-download-url') || '#';
    const trackingUrl = triggerBtn.getAttribute('data-tracking-url') || '#';
    const canDownload = triggerBtn.getAttribute('data-can-download') !== '0';

    if (docTitleEl) {
      docTitleEl.textContent = docTitle;
    }
    if (docMetaEl) {
      docMetaEl.textContent = docVersion ? `${docId} | ${docVersion}` : docId;
    }
    if (downloadLinkEl) {
      downloadLinkEl.setAttribute('href', downloadUrl);
    }
    if (customDownloadDocIdEl) {
      customDownloadDocIdEl.value = docId;
    }
    if (downloadPopoverWrap) {
      downloadPopoverWrap.classList.toggle('d-none', !canDownload);
    }
    if (completedDownloadPopover && btnToggleDownloadOptions) {
      completedDownloadPopover.classList.add('d-none');
      btnToggleDownloadOptions.setAttribute('aria-expanded', 'false');
    }
    if (trackingLinkEl) {
      trackingLinkEl.setAttribute('href', trackingUrl);
    }

    activePdfDoc = null;
    currentPage = 1;
    totalPages = 1;
    zoomScale = 1.0;
    updateToolbar();
    setStatus('loading', 'Memuat pratinjau dokumen PDF…');

    if (previewModal) {
      previewModal.show();
    }

    if (typeof pdfjsLib === 'undefined' || !previewUrl) {
      setStatus('error', canDownload
        ? 'Penampil PDF lokal tidak tersedia. Silakan unduh berkas melalui tombol Atur Unduh.'
        : 'Penampil PDF lokal tidak tersedia. Silakan muat ulang halaman.');
      return;
    }

    try {
      pdfjsLib.GlobalWorkerOptions.workerSrc = '/assets/vendor/pdfjs/pdf.worker.min.js';
      const task = pdfjsLib.getDocument({
        url: previewUrl,
        withCredentials: true,
        isEvalSupported: false,
      });
      activePdfDoc = await task.promise;
      totalPages = Math.max(1, activePdfDoc.numPages || 1);
      currentPage = 1;
      updateToolbar();
      await renderPage();
    } catch {
      activePdfDoc = null;
      updateToolbar();
      setStatus('error', canDownload
        ? 'Pratinjau PDF tidak dapat dimuat. Anda tetap dapat mengunduh dokumen final atau membuka Pelacakan Berkas.'
        : 'Pratinjau PDF tidak dapat dimuat. Silakan buka Pelacakan Berkas untuk melihat informasi dokumen.');
    }
  };

  document.querySelectorAll('.btn-doc-preview-completed').forEach((btn) => {
    btn.addEventListener('click', () => {
      loadCompletedPreview(btn);
    });
  });

  if (btnPrev) {
    btnPrev.addEventListener('click', () => {
      if (activePdfDoc && currentPage > 1) {
        currentPage -= 1;
        renderPage();
      }
    });
  }

  if (btnNext) {
    btnNext.addEventListener('click', () => {
      if (activePdfDoc && currentPage < totalPages) {
        currentPage += 1;
        renderPage();
      }
    });
  }

  if (btnZoomOut) {
    btnZoomOut.addEventListener('click', () => {
      if (activePdfDoc && zoomScale > 0.5) {
        zoomScale = Math.max(0.5, Math.round((zoomScale - 0.25) * 100) / 100);
        renderPage();
      }
    });
  }

  if (btnZoomIn) {
    btnZoomIn.addEventListener('click', () => {
      if (activePdfDoc && zoomScale < 2.5) {
        zoomScale = Math.min(2.5, Math.round((zoomScale + 0.25) * 100) / 100);
        renderPage();
      }
    });
  }

  if (btnToggleDownloadOptions && completedDownloadPopover) {
    btnToggleDownloadOptions.addEventListener('click', (event) => {
      event.stopPropagation();
      const willShow = completedDownloadPopover.classList.contains('d-none');
      completedDownloadPopover.classList.toggle('d-none', !willShow);
      btnToggleDownloadOptions.setAttribute('aria-expanded', willShow ? 'true' : 'false');
    });

    completedDownloadPopover.addEventListener('click', (event) => {
      event.stopPropagation();
    });

    document.addEventListener('click', () => {
      if (!completedDownloadPopover.classList.contains('d-none')) {
        completedDownloadPopover.classList.add('d-none');
        btnToggleDownloadOptions.setAttribute('aria-expanded', 'false');
      }
    });
  }

  if (customDownloadSizeRange && customDownloadSizeNumber) {
    const applyUnitMode = (unit) => {
      const isKb = unit === 'kb';
      if (customDownloadSizeUnit) customDownloadSizeUnit.value = isKb ? 'kb' : 'mb';
      if (btnToggleSizeUnit) btnToggleSizeUnit.setAttribute('data-unit', isKb ? 'kb' : 'mb');
      if (sizeUnitThumb) sizeUnitThumb.textContent = isKb ? 'KB' : 'MB';
      if (customDownloadSizeLabel) {
        customDownloadSizeLabel.textContent = isKb ? 'Ukuran (dalam KB)' : 'Ukuran (dalam MB)';
      }

      if (isKb) {
        customDownloadSizeRange.min = '50';
        customDownloadSizeRange.max = '1024';
        customDownloadSizeRange.step = '50';
        customDownloadSizeRange.value = '500';
        customDownloadSizeNumber.min = '50';
        customDownloadSizeNumber.max = '1024';
        customDownloadSizeNumber.step = '50';
        customDownloadSizeNumber.value = '500';
      } else {
        customDownloadSizeRange.min = '0.5';
        customDownloadSizeRange.max = '10';
        customDownloadSizeRange.step = '0.5';
        customDownloadSizeRange.value = '1';
        customDownloadSizeNumber.min = '0.5';
        customDownloadSizeNumber.max = '10';
        customDownloadSizeNumber.step = '0.5';
        customDownloadSizeNumber.value = '1';
      }
    };

    if (btnToggleSizeUnit) {
      btnToggleSizeUnit.addEventListener('click', () => {
        const current = btnToggleSizeUnit.getAttribute('data-unit') === 'kb' ? 'kb' : 'mb';
        applyUnitMode(current === 'mb' ? 'kb' : 'mb');
      });
    }

    customDownloadSizeRange.addEventListener('input', () => {
      customDownloadSizeNumber.value = customDownloadSizeRange.value;
    });
    customDownloadSizeNumber.addEventListener('input', () => {
      const isKb = customDownloadSizeUnit && customDownloadSizeUnit.value === 'kb';
      const minVal = isKb ? 50 : 0.5;
      const maxVal = isKb ? 1024 : 10;
      const val = parseFloat(customDownloadSizeNumber.value || String(minVal));
      if (!Number.isNaN(val)) {
        const clamped = Math.max(minVal, Math.min(maxVal, val));
        customDownloadSizeRange.value = String(clamped);
      }
    });
  }

  if (toggleMergeDoc && mergeFileInputWrap) {
    const syncMergeFilesVisibility = () => {
      const enabled = toggleMergeDoc.checked;
      mergeFileInputWrap.classList.toggle('d-none', !enabled);
      if (mergeExtraFilesInput) {
        mergeExtraFilesInput.required = enabled;
        if (!enabled) {
          mergeExtraFilesInput.value = '';
          mergeExtraFilesInput.setCustomValidity('');
        }
      }
    };
    if (mergeExtraFilesInput) {
      const MAX_MERGE_FILE_BYTES = 2 * 1024 * 1024;
      mergeExtraFilesInput.addEventListener('change', () => {
        const files = Array.from(mergeExtraFilesInput.files || []);
        const oversized = files.find((file) => file && file.size > MAX_MERGE_FILE_BYTES);
        if (oversized) {
          mergeExtraFilesInput.setCustomValidity('Ukuran setiap berkas PDF tambahan maksimal 2 MB.');
          mergeExtraFilesInput.reportValidity();
        } else {
          mergeExtraFilesInput.setCustomValidity('');
        }
      });
    }
    toggleMergeDoc.addEventListener('change', syncMergeFilesVisibility);
    syncMergeFilesVisibility();
  }

  modalEl.addEventListener('hidden.bs.modal', () => {
    renderSeq++;
    if (activePdfDoc && typeof activePdfDoc.destroy === 'function') {
      activePdfDoc.destroy().catch(() => {});
    }
    activePdfDoc = null;
  });
});
