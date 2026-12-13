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

                var prevMonthLastIso = toIsoDate(new Date(viewYear, viewMonth, 0));
                var nextMonthFirstIso = toIsoDate(new Date(viewYear, viewMonth + 1, 1));
                var prevDisabled = effectiveMinIso !== '' && prevMonthLastIso < effectiveMinIso;
                var nextDisabled = effectiveMaxIso !== '' && nextMonthFirstIso > effectiveMaxIso;

                var prevBtn = document.createElement('button');
                prevBtn.type = 'button';
                prevBtn.className = 'admin-dp-nav-btn';
                prevBtn.setAttribute('aria-label', 'Bulan sebelumnya');
                prevBtn.textContent = '\u2039';
                if (prevDisabled) {
                    prevBtn.disabled = true;
                    prevBtn.style.opacity = '0.35';
                    prevBtn.style.cursor = 'not-allowed';
                }
                prevBtn.addEventListener('click', function (e) {
                    e.stopPropagation();
                    if (prevDisabled) return;
                    viewMonth -= 1;
                    if (viewMonth < 0) {
                        viewMonth = 11;
                        viewYear -= 1;
                    }
                    renderCalendar();
                });

                var title = document.createElement('span');
                title.className = 'admin-dp-month-label';
                title.textContent = MONTH_NAMES_ID[viewMonth] + ' ' + viewYear;

                var nextBtn = document.createElement('button');
                nextBtn.type = 'button';
                nextBtn.className = 'admin-dp-nav-btn';
                nextBtn.setAttribute('aria-label', 'Bulan berikutnya');
                nextBtn.textContent = '\u203A';
                if (nextDisabled) {
                    nextBtn.disabled = true;
                    nextBtn.style.opacity = '0.35';
                    nextBtn.style.cursor = 'not-allowed';
                }
                nextBtn.addEventListener('click', function (e) {
                    e.stopPropagation();
                    if (nextDisabled) return;
                    viewMonth += 1;
                    if (viewMonth > 11) {
                        viewMonth = 0;
                        viewYear += 1;
                    }
                    renderCalendar();
                });

                header.appendChild(prevBtn);
                header.appendChild(title);
                header.appendChild(nextBtn);
                popover.appendChild(header);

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

                // Days Grid
                var grid = document.createElement('div');
                grid.className = 'admin-dp-grid';

                var firstDayOfMonth = new Date(viewYear, viewMonth, 1).getDay();
                var daysInMonth = new Date(viewYear, viewMonth + 1, 0).getDate();
                var prevMonthDays = new Date(viewYear, viewMonth, 0).getDate();

                var todayIso = toIsoDate(new Date());
                var selectedIso = selectedDate ? toIsoDate(selectedDate) : '';

                // Leading days from previous month
                for (var i = firstDayOfMonth - 1; i >= 0; i--) {
                    var prevCell = document.createElement('span');
                    prevCell.className = 'admin-dp-day is-outside';
                    prevCell.textContent = String(prevMonthDays - i);
                    grid.appendChild(prevCell);
                }

                // Current month days
                for (var day = 1; day <= daysInMonth; day++) {
                    (function (d) {
                        var cellDate = new Date(viewYear, viewMonth, d);
                        var cellIso = toIsoDate(cellDate);

                        var dayBtn = document.createElement('button');
                        dayBtn.type = 'button';
                        dayBtn.className = 'admin-dp-day';
                        dayBtn.textContent = String(d);
                        dayBtn.setAttribute('aria-label', toDisplayDate(cellDate));

                        var outOfRange =
                            (effectiveMinIso !== '' && cellIso < effectiveMinIso) ||
                            (effectiveMaxIso !== '' && cellIso > effectiveMaxIso);
                        if (outOfRange) {
                            dayBtn.disabled = true;
                            dayBtn.classList.add('is-outside');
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
                                setDate(cellIso, true);
                            }
                        });

                        grid.appendChild(dayBtn);
                    })(day);
                }

                // Trailing days to complete row
                var totalCells = firstDayOfMonth + daysInMonth;
                var remainder = totalCells % 7;
                if (remainder !== 0) {
                    for (var t = 1; t <= 7 - remainder; t++) {
                        var nextCell = document.createElement('span');
                        nextCell.className = 'admin-dp-day is-outside';
                        nextCell.textContent = String(t);
                        grid.appendChild(nextCell);
                    }
                }

                popover.appendChild(grid);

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
        var workflowStatusEl = document.getElementById('previewSheetWorkflowStatus');
        var acceptDocInput = document.getElementById('modalAcceptDocId');
        var acceptForm = document.getElementById('modalAcceptForm');
        var acceptedBadge = document.getElementById('modalAlreadyAcceptedBadge');

        function populatePreview(docCode) {
            var item = previewMap[docCode];
            if (!item) {
                return;
            }

            if (titleEl) {
                titleEl.textContent = String(item.title || docCode).toUpperCase();
            }
            if (metaEl) {
                metaEl.textContent = [item.id, item.version, item.submitted_at]
                    .filter(Boolean)
                    .join(' | ');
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
            if (ownerDetailEl) {
                var detailParts = [];
                if (item.owner_nim_nip) {
                    detailParts.push('NIM/NIP: ' + item.owner_nim_nip);
                }
                if (item.owner_prodi) {
                    detailParts.push(item.owner_prodi);
                }
                if (item.owner_kelas) {
                    detailParts.push('Kelas ' + item.owner_kelas);
                }
                ownerDetailEl.textContent =
                    detailParts.length > 0
                        ? detailParts.join(' | ')
                        : String(
                              item.department ||
                                  'Jurusan Teknik Informatika & Komputer PNJ'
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
                if (incomingStatus === 'PERLU REVISI') {
                    adminStatusEl.textContent = 'PERLU REVISI';
                } else if (incomingStatus === 'SELESAI') {
                    adminStatusEl.textContent = 'SELESAI DISAHKAN';
                } else if (isVerified) {
                    adminStatusEl.textContent =
                        'BERKAS DITERIMA' +
                        (item.admin_verified_at ? ' (' + item.admin_verified_at + ')' : '');
                } else {
                    adminStatusEl.textContent = 'MENUNGGU ACC ADMIN';
                }
                adminStatusEl.classList.toggle('is-verified', isVerified || incomingStatus === 'SELESAI');
            }
            if (workflowStatusEl) {
                workflowStatusEl.textContent =
                    'Status TTD: ' + String(item.workflow_status || 'MENUNGGU TTD');
            }

            var pdfFrame = document.getElementById('adminPreviewPdfFrame');
            if (pdfFrame) {
                pdfFrame.src = '/dokumen/pratinjau?id=' + encodeURIComponent(docCode) + '#view=FitH';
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
        }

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

        modalEl.addEventListener('hidden.bs.modal', function () {
            var pdfFrame = document.getElementById('adminPreviewPdfFrame');
            if (pdfFrame) {
                pdfFrame.src = 'about:blank';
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
