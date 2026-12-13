/**
 * Tandaku — Admin Monitoring, Audit Trail & Incoming Documents Interactions
 * - Interactive Indonesian calendar datepicker (DD-MM-YYYY display -> YYYY-MM-DD value)
 * - Auto-submit filter controls
 * - Metadata-only Preview Modal population for Persetujuan Dokumen Masuk
 */
(function () {
    'use strict';

    var MONTH_NAMES_ID = [
        'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
        'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'
    ];
    var MONTH_SHORT_ID = [
        'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun',
        'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'
    ];
    var WEEKDAY_NAMES_ID = ['MIN', 'SEN', 'SEL', 'RAB', 'KAM', 'JUM', 'SAB'];

    function pad2(n) {
        return n < 10 ? '0' + String(n) : String(n);
    }

    function parseIsoDate(iso) {
        if (typeof iso !== 'string') {
            return null;
        }
        var match = /^(\d{4})-(\d{2})-(\d{2})$/.exec(iso.trim());
        if (!match) {
            return null;
        }
        var year = parseInt(match[1], 10);
        var month = parseInt(match[2], 10) - 1;
        var day = parseInt(match[3], 10);
        var date = new Date(year, month, day);
        if (
            date.getFullYear() !== year ||
            date.getMonth() !== month ||
            date.getDate() !== day
        ) {
            return null;
        }
        return date;
    }

    function toIsoDate(date) {
        return (
            date.getFullYear() +
            '-' +
            pad2(date.getMonth() + 1) +
            '-' +
            pad2(date.getDate())
        );
    }

    function toDisplayDate(date) {
        return (
            pad2(date.getDate()) +
            '-' +
            pad2(date.getMonth() + 1) +
            '-' +
            date.getFullYear()
        );
    }

    function initAdminDatepickers() {
        var containers = document.querySelectorAll('[data-admin-datepicker]');
        if (!containers.length) {
            return;
        }

        var instances = [];

        function closeAll(exceptContainer) {
            instances.forEach(function (inst) {
                if (inst.container !== exceptContainer) {
                    inst.close();
                }
            });
        }

        containers.forEach(function (container) {
            var hiddenInput = container.querySelector('[data-admin-dp-value]');
            var trigger = container.querySelector('[data-admin-dp-trigger]');
            var labelEl = container.querySelector('[data-admin-dp-label]');
            var popover = container.querySelector('[data-admin-dp-popover]');
            if (!hiddenInput || !trigger || !labelEl || !popover) {
                return;
            }

            var placeholderText =
                container.getAttribute('data-placeholder') || 'dd/mm/yyyy';
            var selectedDate = parseIsoDate(hiddenInput.value);
            var today = new Date();
            var viewYear = selectedDate ? selectedDate.getFullYear() : today.getFullYear();
            var viewMonth = selectedDate ? selectedDate.getMonth() : today.getMonth();
            var viewMode = 'days';

            function updateDisplay() {
                selectedDate = parseIsoDate(hiddenInput.value);
                if (selectedDate) {
                    labelEl.textContent = toDisplayDate(selectedDate);
                    trigger.classList.add('has-value');
                } else {
                    labelEl.textContent = placeholderText;
                    trigger.classList.remove('has-value');
                }
            }

            function submitParentForm() {
                var form = container.closest('[data-admin-filter-form]');
                if (form) {
                    if (typeof form.requestSubmit === 'function') {
                        form.requestSubmit();
                    } else {
                        form.submit();
                    }
                }
            }

            function setDate(isoValue, shouldSubmit) {
                hiddenInput.value = isoValue;
                hiddenInput.dispatchEvent(new Event('change', { bubbles: true }));
                updateDisplay();
                close();
                if (shouldSubmit) {
                    submitParentForm();
                }
            }

            function renderCalendar() {
                while (popover.firstChild) {
                    popover.removeChild(popover.firstChild);
                }

                // Header
                var header = document.createElement('div');
                header.className = 'admin-dp-header';

                var parentForm = container.closest('form');
                var attrMinIso = String(container.getAttribute('data-dp-min') || '').trim();
                var attrMaxIso = String(container.getAttribute('data-dp-max') || '').trim();
                var pairedMinIso = '';
                var pairedMaxIso = '';
                if (parentForm) {
                    var pairFrom = null;
                    var pairTo = null;
                    if (hiddenInput.name === 'date_to') {
                        pairFrom = parentForm.querySelector('input[name="date_from"]');
                    } else if (hiddenInput.name === 'date_from') {
                        pairTo = parentForm.querySelector('input[name="date_to"]');
                    } else if (hiddenInput.name === 'valid_until') {
                        pairFrom = parentForm.querySelector('input[name="valid_from"]');
                    } else if (hiddenInput.name === 'valid_from') {
                        pairTo = parentForm.querySelector('input[name="valid_until"]');
                    }
                    if (pairFrom && /^\d{4}-\d{2}-\d{2}$/.test(pairFrom.value)) {
                        pairedMinIso = pairFrom.value;
                    }
                    if (pairTo && /^\d{4}-\d{2}-\d{2}$/.test(pairTo.value)) {
                        pairedMaxIso = pairTo.value;
                    }
                }
                var effectiveMinIso = attrMinIso !== '' && pairedMinIso !== ''
                    ? (attrMinIso > pairedMinIso ? attrMinIso : pairedMinIso)
                    : (attrMinIso || pairedMinIso);
                var effectiveMaxIso = attrMaxIso !== '' && pairedMaxIso !== ''
                    ? (attrMaxIso < pairedMaxIso ? attrMaxIso : pairedMaxIso)
                    : (attrMaxIso || pairedMaxIso);

                var minYearBound = effectiveMinIso ? parseInt(effectiveMinIso.slice(0, 4), 10) : null;
                var maxYearBound = effectiveMaxIso ? parseInt(effectiveMaxIso.slice(0, 4), 10) : null;
                var yearStart = Math.floor(viewYear / 12) * 12;

                var prevDisabled = false;
                var nextDisabled = false;
                var prevLabel = 'Bulan sebelumnya';
                var nextLabel = 'Bulan berikutnya';
                if (viewMode === 'days') {
                    var prevMonthLastIso = toIsoDate(new Date(viewYear, viewMonth, 0));
                    var nextMonthFirstIso = toIsoDate(new Date(viewYear, viewMonth + 1, 1));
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
                prevBtn.className = 'admin-dp-nav-btn';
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
                    renderCalendar();
                });

                var titleBtn = document.createElement('button');
                titleBtn.type = 'button';
                titleBtn.className = 'admin-dp-title-btn';
                if (viewMode === 'days') {
                    titleBtn.textContent = MONTH_NAMES_ID[viewMonth] + ' ' + viewYear;
                    titleBtn.setAttribute('aria-label', 'Pilih bulan pada ' + titleBtn.textContent);
                    titleBtn.addEventListener('click', function (e) {
                        e.stopPropagation();
                        viewMode = 'months';
                        renderCalendar();
                    });
                } else if (viewMode === 'months') {
                    titleBtn.textContent = String(viewYear);
                    titleBtn.setAttribute('aria-label', 'Pilih rentang tahun sekitar ' + viewYear);
                    titleBtn.addEventListener('click', function (e) {
                        e.stopPropagation();
                        viewMode = 'years';
                        renderCalendar();
                    });
                } else {
                    titleBtn.textContent = yearStart + ' \u2013 ' + (yearStart + 11);
                    titleBtn.disabled = true;
                    titleBtn.setAttribute('aria-label', 'Rentang tahun ' + titleBtn.textContent);
                }

                var nextBtn = document.createElement('button');
                nextBtn.type = 'button';
                nextBtn.className = 'admin-dp-nav-btn';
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
                    renderCalendar();
                });

                header.appendChild(prevBtn);
                header.appendChild(titleBtn);
                header.appendChild(nextBtn);
                popover.appendChild(header);

                var todayIso = toIsoDate(new Date());
                var selectedIso = selectedDate ? toIsoDate(selectedDate) : '';

                if (viewMode === 'months') {
                    var monthGrid = document.createElement('div');
                    monthGrid.className = 'admin-dp-subgrid';
                    MONTH_SHORT_ID.forEach(function (shortName, mIdx) {
                        var mBtn = document.createElement('button');
                        mBtn.type = 'button';
                        mBtn.className = 'admin-dp-subcell';
                        mBtn.textContent = shortName;
                        mBtn.setAttribute('aria-label', MONTH_NAMES_ID[mIdx] + ' ' + viewYear);

                        var mStartIso = viewYear + '-' + pad2(mIdx + 1) + '-01';
                        var mEndIso = toIsoDate(new Date(viewYear, mIdx + 1, 0));
                        var monthDisabled =
                            (effectiveMinIso !== '' && mEndIso < effectiveMinIso) ||
                            (effectiveMaxIso !== '' && mStartIso > effectiveMaxIso);
                        if (monthDisabled) {
                            mBtn.disabled = true;
                        }
                        if (mIdx === viewMonth) {
                            mBtn.classList.add('is-selected');
                            mBtn.setAttribute('aria-pressed', 'true');
                        }
                        mBtn.addEventListener('click', function (e) {
                            e.stopPropagation();
                            if (monthDisabled) return;
                            viewMonth = mIdx;
                            viewMode = 'days';
                            renderCalendar();
                        });
                        monthGrid.appendChild(mBtn);
                    });
                    popover.appendChild(monthGrid);
                } else if (viewMode === 'years') {
                    var yearGrid = document.createElement('div');
                    yearGrid.className = 'admin-dp-subgrid';
                    for (var yr = yearStart; yr < yearStart + 12; yr++) {
                        (function (targetYear) {
                            var yBtn = document.createElement('button');
                            yBtn.type = 'button';
                            yBtn.className = 'admin-dp-subcell';
                            yBtn.textContent = String(targetYear);
                            var yDisabled =
                                (minYearBound !== null && targetYear < minYearBound) ||
                                (maxYearBound !== null && targetYear > maxYearBound);
                            if (yDisabled) {
                                yBtn.disabled = true;
                            }
                            if (targetYear === viewYear) {
                                yBtn.classList.add('is-selected');
                                yBtn.setAttribute('aria-pressed', 'true');
                            }
                            yBtn.addEventListener('click', function (e) {
                                e.stopPropagation();
                                if (yDisabled) return;
                                viewYear = targetYear;
                                viewMode = 'months';
                                renderCalendar();
                            });
                            yearGrid.appendChild(yBtn);
                        })(yr);
                    }
                    popover.appendChild(yearGrid);
                } else {
                    // Weekdays
                    var weekdaysRow = document.createElement('div');
                    weekdaysRow.className = 'admin-dp-weekdays';
                    WEEKDAY_NAMES_ID.forEach(function (dayName) {
                        var wd = document.createElement('span');
                        wd.className = 'admin-dp-weekday';
                        wd.textContent = dayName;
                        weekdaysRow.appendChild(wd);
                    });
                    popover.appendChild(weekdaysRow);

                    // Days Grid (termasuk tanggal bulan sebelumnya & berikutnya yang dapat diklik)
                    var grid = document.createElement('div');
                    grid.className = 'admin-dp-grid';

                    var firstDayOfMonth = new Date(viewYear, viewMonth, 1).getDay();
                    var daysInMonth = new Date(viewYear, viewMonth + 1, 0).getDate();
                    var prevMonthDays = new Date(viewYear, viewMonth, 0).getDate();

                    var appendDayCell = function (cellDate, isOutside) {
                        var cellIso = toIsoDate(cellDate);
                        var dayBtn = document.createElement('button');
                        dayBtn.type = 'button';
                        dayBtn.className = 'admin-dp-day' + (isOutside ? ' is-outside' : '');
                        dayBtn.textContent = String(cellDate.getDate());
                        dayBtn.setAttribute('aria-label', toDisplayDate(cellDate));

                        var outOfRange =
                            (effectiveMinIso !== '' && cellIso < effectiveMinIso) ||
                            (effectiveMaxIso !== '' && cellIso > effectiveMaxIso);
                        if (outOfRange) {
                            dayBtn.disabled = true;
                        }
                        if (cellIso === todayIso) {
                            dayBtn.classList.add('is-today');
                        }
                        if (cellIso === selectedIso) {
                            dayBtn.classList.add('is-selected');
                            dayBtn.setAttribute('aria-pressed', 'true');
                        }
                        dayBtn.addEventListener('click', function (e) {
                            e.stopPropagation();
                            if (!outOfRange) {
                                viewYear = cellDate.getFullYear();
                                viewMonth = cellDate.getMonth();
                                setDate(cellIso, true);
                            }
                        });
                        grid.appendChild(dayBtn);
                    };

                    for (var i = firstDayOfMonth - 1; i >= 0; i--) {
                        appendDayCell(new Date(viewYear, viewMonth - 1, prevMonthDays - i), true);
                    }
                    for (var day = 1; day <= daysInMonth; day++) {
                        appendDayCell(new Date(viewYear, viewMonth, day), false);
                    }
                    var totalCells = firstDayOfMonth + daysInMonth;
                    var remainder = totalCells % 7;
                    if (remainder !== 0) {
                        for (var t = 1; t <= 7 - remainder; t++) {
                            appendDayCell(new Date(viewYear, viewMonth + 1, t), true);
                        }
                    }

                    popover.appendChild(grid);
                }

                // Footer actions
                var footer = document.createElement('div');
                footer.className = 'admin-dp-footer';

                var clearBtn = document.createElement('button');
                clearBtn.type = 'button';
                clearBtn.className = 'admin-dp-action-btn is-muted';
                clearBtn.textContent = 'Hapus';
                clearBtn.addEventListener('click', function (e) {
                    e.stopPropagation();
                    setDate('', true);
                });

                var todayBtn = document.createElement('button');
                todayBtn.type = 'button';
                todayBtn.className = 'admin-dp-action-btn is-primary';
                todayBtn.textContent = 'Hari Ini';
                var todayOutOfRange =
                    (effectiveMinIso !== '' && todayIso < effectiveMinIso) ||
                    (effectiveMaxIso !== '' && todayIso > effectiveMaxIso);
                if (todayOutOfRange) {
                    todayBtn.disabled = true;
                    todayBtn.style.opacity = '0.45';
                    todayBtn.style.cursor = 'not-allowed';
                }
                todayBtn.addEventListener('click', function (e) {
                    e.stopPropagation();
                    if (todayOutOfRange) {
                        return;
                    }
                    var now = new Date();
                    viewYear = now.getFullYear();
                    viewMonth = now.getMonth();
                    setDate(toIsoDate(now), true);
                });

                footer.appendChild(clearBtn);
                footer.appendChild(todayBtn);
                popover.appendChild(footer);
            }

            function open() {
                closeAll(container);
                selectedDate = parseIsoDate(hiddenInput.value);
                var ref = selectedDate || new Date();
                viewYear = ref.getFullYear();
                viewMonth = ref.getMonth();
                viewMode = 'days';
                renderCalendar();
                popover.hidden = false;
                container.classList.add('is-open');
                trigger.setAttribute('aria-expanded', 'true');
            }

            function close() {
                popover.hidden = true;
                container.classList.remove('is-open');
                trigger.setAttribute('aria-expanded', 'false');
            }

            trigger.addEventListener('click', function (e) {
                e.preventDefault();
                e.stopPropagation();
                if (popover.hidden) {
                    open();
                } else {
                    close();
                }
            });

            popover.addEventListener('click', function (e) {
                e.stopPropagation();
            });

            updateDisplay();
            instances.push({ container: container, close: close });
        });

        document.addEventListener('click', function () {
            closeAll(null);
        });

        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape') {
                closeAll(null);
            }
        });
    }

    function initAutoSubmitFilters() {
        var filterForms = document.querySelectorAll('[data-admin-filter-form]');
        filterForms.forEach(function (form) {
            var selects = form.querySelectorAll('[data-admin-filter-select]');
            selects.forEach(function (sel) {
                sel.addEventListener('change', function () {
                    if (typeof form.requestSubmit === 'function') {
                        form.requestSubmit();
                    } else {
                        form.submit();
                    }
                });
            });
        });
    }

    function initIncomingPreviewModal() {
        var dataEl = document.getElementById('adminIncomingPreviewData');
        var modalEl = document.getElementById('adminIncomingPreviewModal');
        if (!dataEl || !modalEl) {
            return;
        }

        var previewMap = {};
        try {
            previewMap = JSON.parse(dataEl.textContent || '{}') || {};
        } catch (err) {
            previewMap = {};
        }

        var titleEl = document.getElementById('previewSheetTitle');
        var metaEl = document.getElementById('previewSheetMeta');
        var categoryEl = document.getElementById('previewSheetCategory');
        var ownerEl = document.getElementById('previewSheetOwner');
        var ownerDetailEl = document.getElementById('previewSheetOwnerDetail');
        var signersListEl = document.getElementById('previewSheetSigners');
        var adminStatusEl = document.getElementById('previewSheetAdminStatus');
        var adminStatusTextEl = document.getElementById('previewSheetAdminStatusText');
        var adminStatusIconEl = document.getElementById('previewSheetAdminStatusIcon');
        var workflowStatusEl = document.getElementById('previewSheetWorkflowStatus');
        var workflowStatusTextEl = document.getElementById('previewSheetWorkflowStatusText');
        var acceptDocInput = document.getElementById('modalAcceptDocId');
        var acceptForm = document.getElementById('modalAcceptForm');
        var acceptedBadge = document.getElementById('modalAlreadyAcceptedBadge');

        var pdfStageEl = document.getElementById('adminPreviewPdfStage');
        var pdfStatusBox = document.getElementById('adminPreviewPdfStatusBox');
        var pdfStatusIcon = document.getElementById('adminPreviewPdfStatusIcon');
        var pdfStatusText = document.getElementById('adminPreviewPdfStatusText');
        var pdfCanvas = document.getElementById('adminPreviewPdfCanvas');
        var pdfFrame = document.getElementById('adminPreviewPdfFrame');
        var btnPrev = document.getElementById('btnAdminPdfPrev');
        var btnNext = document.getElementById('btnAdminPdfNext');
        var pageBadge = document.getElementById('adminPdfPageBadge');
        var btnZoomOut = document.getElementById('btnAdminPdfZoomOut');
        var btnZoomIn = document.getElementById('btnAdminPdfZoomIn');
        var zoomBadge = document.getElementById('adminPdfZoomBadge');
        var btnZoomFit = document.getElementById('btnAdminPdfZoomFit');

        var activeDocCode = '';
        var activePdfDoc = null;
        var activeRenderTask = null;
        var currentPage = 1;
        var totalPages = 1;
        var zoomScale = 1.0;
        var pdfLoadToken = 0;
        var renderSeq = 0;
        var renderedWithFallbackWidth = false;

        function setPdfViewState(mode, message) {
            if (pdfCanvas) {
                pdfCanvas.classList.toggle('d-none', mode !== 'canvas');
            }
            if (pdfFrame) {
                pdfFrame.classList.toggle('d-none', mode !== 'iframe');
            }
            if (pdfStatusBox) {
                pdfStatusBox.classList.toggle('d-none', mode === 'canvas' || mode === 'iframe');
            }
            if (pdfStatusText && message) {
                pdfStatusText.textContent = message;
            }
            if (pdfStatusIcon) {
                pdfStatusIcon.className = mode === 'error'
                    ? 'fa-solid fa-circle-exclamation fs-4 text-danger'
                    : 'fa-solid fa-spinner fa-spin fs-4 text-primary';
            }
        }

        function updatePdfToolbar() {
            if (pageBadge) {
                pageBadge.textContent = 'HALAMAN ' + currentPage + ' / ' + totalPages;
            }
            if (zoomBadge) {
                zoomBadge.textContent = 'SKALA ' + Math.round(zoomScale * 100) + '%';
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
                btnZoomIn.disabled = !activePdfDoc || zoomScale >= 2.0;
            }
            if (btnZoomFit) {
                btnZoomFit.disabled = !activePdfDoc || Math.abs(zoomScale - 1.0) < 0.01;
            }
        }

        function clearOwnerDetails() {
            if (!ownerDetailEl) {
                return;
            }
            while (ownerDetailEl.firstChild) {
                ownerDetailEl.removeChild(ownerDetailEl.firstChild);
            }
        }

        function appendOwnerDetailChip(text) {
            if (!ownerDetailEl || !text) {
                return;
            }
            var chip = document.createElement('span');
            chip.className = 'admin-preview-detail-item';
            chip.textContent = text;
            ownerDetailEl.appendChild(chip);
        }

        function renderPdfPage() {
            if (!activePdfDoc || !pdfCanvas) {
                return;
            }
            updatePdfToolbar();
            var seq = ++renderSeq;
            var token = pdfLoadToken;

            if (activeRenderTask && typeof activeRenderTask.cancel === 'function') {
                try {
                    activeRenderTask.cancel();
                } catch (err) {
                    // Abaikan pembatalan render sebelumnya
                }
                activeRenderTask = null;
            }

            activePdfDoc.getPage(currentPage).then(function (page) {
                if (seq !== renderSeq || token !== pdfLoadToken) {
                    return null;
                }
                var measuredWidth = pdfStageEl ? pdfStageEl.clientWidth : 0;
                renderedWithFallbackWidth = measuredWidth < 120;
                var stageW = renderedWithFallbackWidth
                    ? Math.min(860, Math.max(280, window.innerWidth - 80))
                    : measuredWidth;
                var availW = Math.max(260, stageW - 36);
                var baseVp = page.getViewport({ scale: 1 });
                var fitScale = baseVp.width > 0 ? (availW / baseVp.width) : 1.0;
                fitScale = Math.max(0.5, Math.min(2.2, fitScale));

                var viewport = page.getViewport({ scale: fitScale * zoomScale });
                var dpr = Math.min(window.devicePixelRatio || 1, 2);
                pdfCanvas.width = Math.floor(viewport.width * dpr);
                pdfCanvas.height = Math.floor(viewport.height * dpr);
                pdfCanvas.style.width = Math.floor(viewport.width) + 'px';
                pdfCanvas.style.height = Math.floor(viewport.height) + 'px';

                var ctx = pdfCanvas.getContext('2d');
                if (!ctx) {
                    throw new Error('Canvas 2D context unavailable');
                }
                ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
                var task = page.render({ canvasContext: ctx, viewport: viewport });
                activeRenderTask = task;
                return task.promise;
            }).then(function () {
                if (seq !== renderSeq || token !== pdfLoadToken) {
                    return;
                }
                activeRenderTask = null;
                setPdfViewState('canvas', '');
                updatePdfToolbar();
            }).catch(function (err) {
                if (err && err.name === 'RenderingCancelledException') {
                    return;
                }
                if (seq !== renderSeq || token !== pdfLoadToken) {
                    return;
                }
                activeRenderTask = null;
                if (pdfFrame && activeDocCode) {
                    pdfFrame.src = '/dokumen/pratinjau?id=' + encodeURIComponent(activeDocCode) + '#view=FitH';
                    setPdfViewState('iframe', '');
                } else {
                    setPdfViewState('error', 'Pratinjau PDF gagal ditampilkan.');
                }
            });
        }

        function loadPdfPreview(docCode) {
            var token = ++pdfLoadToken;
            renderSeq++;
            if (activeRenderTask && typeof activeRenderTask.cancel === 'function') {
                try {
                    activeRenderTask.cancel();
                } catch (err) {
                    // Abaikan
                }
                activeRenderTask = null;
            }
            if (activePdfDoc && typeof activePdfDoc.destroy === 'function') {
                activePdfDoc.destroy().catch(function () {});
            }
            activePdfDoc = null;
            currentPage = 1;
            totalPages = 1;
            zoomScale = 1.0;
            renderedWithFallbackWidth = false;
            updatePdfToolbar();

            var previewUrl = '/dokumen/pratinjau?id=' + encodeURIComponent(docCode);
            if (pdfFrame) {
                pdfFrame.src = 'about:blank';
            }

            if (typeof window.pdfjsLib === 'undefined') {
                if (pdfFrame) {
                    pdfFrame.src = previewUrl + '#view=FitH';
                    setPdfViewState('iframe', '');
                } else {
                    setPdfViewState('error', 'Penampil PDF lokal tidak tersedia.');
                }
                return;
            }

            setPdfViewState('loading', 'Memuat pratinjau dokumen PDF…');

            try {
                window.pdfjsLib.GlobalWorkerOptions.workerSrc = '/assets/vendor/pdfjs/pdf.worker.min.js';
                var loadingTask = window.pdfjsLib.getDocument({
                    url: previewUrl,
                    withCredentials: true,
                    isEvalSupported: false
                });
                loadingTask.promise.then(function (pdfDoc) {
                    if (token !== pdfLoadToken) {
                        if (pdfDoc && typeof pdfDoc.destroy === 'function') {
                            pdfDoc.destroy().catch(function () {});
                        }
                        return;
                    }
                    activePdfDoc = pdfDoc;
                    totalPages = Math.max(1, pdfDoc.numPages || 1);
                    currentPage = 1;
                    updatePdfToolbar();
                    renderPdfPage();
                }).catch(function () {
                    if (token !== pdfLoadToken) {
                        return;
                    }
                    activePdfDoc = null;
                    updatePdfToolbar();
                    if (pdfFrame) {
                        pdfFrame.src = previewUrl + '#view=FitH';
                        setPdfViewState('iframe', '');
                    } else {
                        setPdfViewState('error', 'Pratinjau PDF tidak dapat dimuat.');
                    }
                });
            } catch (err) {
                if (pdfFrame) {
                    pdfFrame.src = previewUrl + '#view=FitH';
                    setPdfViewState('iframe', '');
                } else {
                    setPdfViewState('error', 'Pratinjau PDF tidak dapat dimuat.');
                }
            }
        }

        function populatePreview(docCode) {
            var item = previewMap[docCode];
            if (!item) {
                return;
            }

            var isAlreadyLoadedForSameDoc = (activeDocCode === docCode && pdfLoadToken > 0);
            activeDocCode = docCode;

            if (titleEl) {
                titleEl.textContent = String(item.title || docCode);
            }
            if (metaEl) {
                var cleanVersion = String(item.version || '').replace(/\s*\|\s*/g, ' \u00b7 ');
                metaEl.textContent = [item.id, cleanVersion, item.submitted_at]
                    .filter(Boolean)
                    .join(' \u00b7 ');
            }
            if (categoryEl) {
                categoryEl.textContent =
                    'Kategori: ' + String(item.category || 'Administrasi Akademik');
            }
            if (ownerEl) {
                ownerEl.textContent =
                    String(item.owner || '-') +
                    ' (' +
                    String(item.owner_role || 'Mahasiswa') +
                    ')';
            }

            clearOwnerDetails();
            var hasStructuredOwnerDetail = false;
            if (item.owner_nim_nip) {
                appendOwnerDetailChip('NIM/NIP: ' + item.owner_nim_nip);
                hasStructuredOwnerDetail = true;
            }
            if (item.owner_prodi) {
                appendOwnerDetailChip('Prodi: ' + item.owner_prodi);
                hasStructuredOwnerDetail = true;
            }
            if (item.owner_kelas) {
                appendOwnerDetailChip('Kelas: ' + item.owner_kelas);
                hasStructuredOwnerDetail = true;
            }
            if (!hasStructuredOwnerDetail) {
                appendOwnerDetailChip(
                    String(item.department || 'Jurusan Teknik Informatika & Komputer PNJ')
                );
            }

            if (signersListEl) {
                while (signersListEl.firstChild) {
                    signersListEl.removeChild(signersListEl.firstChild);
                }
                var steps = Array.isArray(item.steps) ? item.steps : [];
                if (steps.length === 0) {
                    var emptyLi = document.createElement('li');
                    emptyLi.textContent =
                        (item.stage || 'Pengesahan') + ', ' + (item.signer || '-');
                    signersListEl.appendChild(emptyLi);
                } else {
                    steps.forEach(function (st) {
                        var li = document.createElement('li');
                        var stageSpan = document.createElement('strong');
                        stageSpan.textContent = String(st.stage || 'Tahap') + ': ';
                        var actorSpan = document.createElement('span');
                        actorSpan.textContent =
                            String(st.actor || '-') +
                            ' (' +
                            String(st.status || '-') +
                            ')';
                        li.appendChild(stageSpan);
                        li.appendChild(actorSpan);
                        signersListEl.appendChild(li);
                    });
                }
            }

            var isVerified = Boolean(item.admin_verified);
            var canAccept = typeof item.can_accept === 'boolean' ? item.can_accept : !isVerified;
            var incomingStatus = String(item.incoming_status || (isVerified ? 'DITERIMA' : 'MENUNGGU ACC ADMIN'));
            if (adminStatusEl) {
                var statusLabel = 'MENUNGGU ACC ADMIN';
                var statusIconClass = 'fa-solid fa-clock';
                var verifiedStyle = false;
                var dangerStyle = false;

                if (incomingStatus === 'PERLU REVISI') {
                    statusLabel = 'PERLU REVISI';
                    statusIconClass = 'fa-solid fa-circle-exclamation';
                    dangerStyle = true;
                } else if (incomingStatus === 'SELESAI') {
                    statusLabel = 'SELESAI DISAHKAN';
                    statusIconClass = 'fa-solid fa-circle-check';
                    verifiedStyle = true;
                } else if (isVerified) {
                    statusLabel =
                        'BERKAS DITERIMA' +
                        (item.admin_verified_at ? ' (' + item.admin_verified_at + ')' : '');
                    statusIconClass = 'fa-solid fa-circle-check';
                    verifiedStyle = true;
                }

                if (adminStatusTextEl) {
                    adminStatusTextEl.textContent = statusLabel;
                } else {
                    adminStatusEl.textContent = statusLabel;
                }
                if (adminStatusIconEl) {
                    adminStatusIconEl.className = statusIconClass;
                }
                adminStatusEl.classList.toggle('is-verified', verifiedStyle);
                adminStatusEl.classList.toggle('is-danger', dangerStyle);
            }
            if (workflowStatusEl) {
                var wfText = 'Status TTD: ' + String(item.workflow_status || 'MENUNGGU TTD');
                if (workflowStatusTextEl) {
                    workflowStatusTextEl.textContent = wfText;
                } else {
                    workflowStatusEl.textContent = wfText;
                }
            }

            if (acceptDocInput) {
                acceptDocInput.value = docCode;
            }
            if (acceptForm) {
                acceptForm.classList.toggle('d-none', !canAccept);
            }
            if (acceptedBadge) {
                acceptedBadge.classList.toggle('d-none', !isVerified);
            }

            if (!isAlreadyLoadedForSameDoc) {
                loadPdfPreview(docCode);
            }
        }

        if (btnPrev) {
            btnPrev.addEventListener('click', function () {
                if (activePdfDoc && currentPage > 1) {
                    currentPage -= 1;
                    renderPdfPage();
                }
            });
        }

        if (btnNext) {
            btnNext.addEventListener('click', function () {
                if (activePdfDoc && currentPage < totalPages) {
                    currentPage += 1;
                    renderPdfPage();
                }
            });
        }

        if (btnZoomOut) {
            btnZoomOut.addEventListener('click', function () {
                if (activePdfDoc && zoomScale > 0.5) {
                    zoomScale = Math.max(0.5, Math.round((zoomScale - 0.25) * 100) / 100);
                    renderPdfPage();
                }
            });
        }

        if (btnZoomIn) {
            btnZoomIn.addEventListener('click', function () {
                if (activePdfDoc && zoomScale < 2.0) {
                    zoomScale = Math.min(2.0, Math.round((zoomScale + 0.25) * 100) / 100);
                    renderPdfPage();
                }
            });
        }

        if (btnZoomFit) {
            btnZoomFit.addEventListener('click', function () {
                if (activePdfDoc && Math.abs(zoomScale - 1.0) >= 0.01) {
                    zoomScale = 1.0;
                    renderPdfPage();
                }
            });
        }

        document.addEventListener('keydown', function (event) {
            if (!modalEl.classList.contains('show') || !activePdfDoc) {
                return;
            }
            var tag = event.target && event.target.tagName ? event.target.tagName.toLowerCase() : '';
            if (tag === 'input' || tag === 'textarea' || tag === 'select') {
                return;
            }
            if (event.key === 'ArrowLeft' && currentPage > 1) {
                event.preventDefault();
                currentPage -= 1;
                renderPdfPage();
            } else if (event.key === 'ArrowRight' && currentPage < totalPages) {
                event.preventDefault();
                currentPage += 1;
                renderPdfPage();
            }
        });

        document.addEventListener('click', function (event) {
            var trigger = event.target.closest('.btn-admin-preview-doc[data-doc-code]');
            if (!trigger) {
                return;
            }
            var docCode = trigger.getAttribute('data-doc-code') || '';
            if (docCode) {
                populatePreview(docCode);
            }
        });

        modalEl.addEventListener('show.bs.modal', function (event) {
            var related = event.relatedTarget;
            if (!related) {
                return;
            }
            var docCode = related.getAttribute('data-doc-code') || '';
            if (docCode) {
                populatePreview(docCode);
            }
        });

        modalEl.addEventListener('shown.bs.modal', function () {
            if (activePdfDoc && renderedWithFallbackWidth && Math.abs(zoomScale - 1.0) < 0.01) {
                renderPdfPage();
            }
        });

        modalEl.addEventListener('hidden.bs.modal', function () {
            activeDocCode = '';
            pdfLoadToken++;
            renderSeq++;
            renderedWithFallbackWidth = false;
            if (activeRenderTask && typeof activeRenderTask.cancel === 'function') {
                try {
                    activeRenderTask.cancel();
                } catch (err) {
                    // Abaikan
                }
                activeRenderTask = null;
            }
            if (activePdfDoc && typeof activePdfDoc.destroy === 'function') {
                activePdfDoc.destroy().catch(function () {});
            }
            activePdfDoc = null;
            currentPage = 1;
            totalPages = 1;
            zoomScale = 1.0;
            updatePdfToolbar();
            if (pdfCanvas) {
                pdfCanvas.width = 0;
                pdfCanvas.height = 0;
                pdfCanvas.classList.add('d-none');
            }
            if (pdfFrame) {
                pdfFrame.classList.add('d-none');
                pdfFrame.src = 'about:blank';
            }
            if (pdfStatusBox) {
                pdfStatusBox.classList.remove('d-none');
            }
        });
    }

    function initAcceptConfirmModal() {
        var modalEl = document.getElementById('adminAcceptConfirmModal');
        var confirmBtn = document.getElementById('btnConfirmAdminAccept');
        var titleEl = document.getElementById('confirmAcceptDocTitle');
        var codeEl = document.getElementById('confirmAcceptDocCode');
        if (!modalEl || !confirmBtn || typeof bootstrap === 'undefined') {
            return;
        }

        var pendingForm = null;
        var bsModal = bootstrap.Modal.getOrCreateInstance(modalEl);

        document.addEventListener('submit', function (event) {
            var form = event.target.closest('form[data-confirm-accept-form]');
            if (!form || form.dataset.confirmed === '1') {
                return;
            }
            event.preventDefault();
            pendingForm = form;
            if (titleEl) {
                titleEl.textContent = form.getAttribute('data-doc-title') || 'Dokumen Pengajuan';
            }
            if (codeEl) {
                codeEl.textContent = form.getAttribute('data-doc-code') || '';
            }
            bsModal.show();
        });

        confirmBtn.addEventListener('click', function () {
            if (!pendingForm) {
                bsModal.hide();
                return;
            }
            var formToSubmit = pendingForm;
            pendingForm = null;
            formToSubmit.dataset.confirmed = '1';
            confirmBtn.disabled = true;
            confirmBtn.textContent = 'Memproses...';
            formToSubmit.submit();
        });

        modalEl.addEventListener('hidden.bs.modal', function () {
            confirmBtn.disabled = false;
            confirmBtn.textContent = 'Ya, Terima Berkas';
        });
    }

    document.addEventListener('DOMContentLoaded', function () {
        initAdminDatepickers();
        initAutoSubmitFilters();
        initIncomingPreviewModal();
        initAcceptConfirmModal();
    });
})();
