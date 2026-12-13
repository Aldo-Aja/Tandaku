/**
 * Tandaku — Interaksi Antrean Dokumen, Bulk Sign Modal PIN, & Pengesahan PDF (pdf.js + Smart Auto-Anchor + Drag/Resize TTD).
 */
(function () {
    'use strict';

    /* =========================================================================
       Shared 6-Digit PIN Box Helper
       ========================================================================= */
    function initPinGroup(options) {
        const container = options.container || document;
        const pinInputs = Array.from(container.querySelectorAll('.pin-digit-box'));
        if (pinInputs.length === 0) {
            return null;
        }
        const pinBoxesRow = container.querySelector('.pin-boxes-row');
        const combinedPinInput = document.getElementById(options.hiddenId);
        const validationError = document.getElementById(options.errorId);
        let isLocked = Boolean(options.isLocked);

        function hideError() {
            if (isLocked || !validationError) {
                return;
            }
            validationError.textContent = '';
            validationError.classList.add('d-none');
        }

        function showError(msg) {
            if (validationError) {
                validationError.textContent = msg;
                validationError.classList.remove('d-none');
            }
        }

        function syncState(activeIndex) {
            let combined = '';
            let firstEmptyIdx = -1;

            pinInputs.forEach((inp, idx) => {
                const cleanDigit = String(inp.value || '').replace(/\D+/g, '').slice(0, 1);
                inp.value = cleanDigit;
                combined += cleanDigit;
                if (cleanDigit === '' && firstEmptyIdx === -1) {
                    firstEmptyIdx = idx;
                }
            });

            const isComplete = combined.length === 6 && pinInputs.length === 6;
            const focusTargetIdx =
                typeof activeIndex === 'number' && activeIndex >= 0
                    ? activeIndex
                    : firstEmptyIdx !== -1
                    ? firstEmptyIdx
                    : pinInputs.length - 1;

            if (combinedPinInput) {
                combinedPinInput.value = combined;
            }
            if (pinBoxesRow) {
                pinBoxesRow.classList.toggle('is-pin-complete', isComplete);
            }

            pinInputs.forEach((inp, idx) => {
                const hasVal = inp.value !== '';
                inp.classList.toggle('is-filled', hasVal);
                inp.classList.toggle('is-pin-complete', isComplete);
                inp.classList.toggle('is-active-box', !isComplete && idx === focusTargetIdx);
            });

            if (typeof options.onStateChange === 'function') {
                options.onStateChange(isComplete, combined);
            }

            if (isComplete) {
                hideError();
            }
            return combined;
        }

        pinInputs.forEach((inp, idx) => {
            inp.addEventListener('focus', () => syncState(idx));

            inp.addEventListener('input', () => {
                const raw = String(inp.value || '').replace(/\D+/g, '');
                if (raw.length > 1) {
                    for (let k = 0; k < raw.length && idx + k < pinInputs.length; k++) {
                        pinInputs[idx + k].value = raw.charAt(k);
                    }
                    const nextIdx = Math.min(pinInputs.length - 1, idx + raw.length);
                    pinInputs[nextIdx].focus();
                    syncState(nextIdx);
                    return;
                }

                inp.value = raw;
                hideError();

                if (raw !== '' && idx < pinInputs.length - 1) {
                    pinInputs[idx + 1].focus();
                    syncState(idx + 1);
                } else {
                    syncState(idx);
                }
            });

            inp.addEventListener('keydown', (e) => {
                if (e.key === 'Backspace') {
                    if (inp.value === '' && idx > 0) {
                        e.preventDefault();
                        pinInputs[idx - 1].value = '';
                        pinInputs[idx - 1].focus();
                        syncState(idx - 1);
                    } else {
                        inp.value = '';
                        syncState(idx);
                    }
                } else if (e.key === 'ArrowLeft' && idx > 0) {
                    e.preventDefault();
                    pinInputs[idx - 1].focus();
                    syncState(idx - 1);
                } else if (e.key === 'ArrowRight' && idx < pinInputs.length - 1) {
                    e.preventDefault();
                    pinInputs[idx + 1].focus();
                    syncState(idx + 1);
                }
            });

            inp.addEventListener('paste', (e) => {
                const pasted =
                    e.clipboardData && typeof e.clipboardData.getData === 'function'
                        ? e.clipboardData.getData('text')
                        : '';
                const digits = String(pasted || '').replace(/\D+/g, '').slice(0, 6);
                if (digits !== '') {
                    e.preventDefault();
                    for (let i = 0; i < pinInputs.length; i++) {
                        pinInputs[i].value = digits.charAt(i) || '';
                    }
                    const targetIdx = Math.min(pinInputs.length - 1, digits.length);
                    pinInputs[targetIdx].focus();
                    syncState(targetIdx);
                }
            });
        });

        return {
            inputs: pinInputs,
            sync: syncState,
            showError,
            hideError,
            setLocked(locked) {
                isLocked = Boolean(locked);
                if (pinBoxesRow) {
                    pinBoxesRow.classList.toggle('is-pin-locked', isLocked);
                    pinBoxesRow.setAttribute('data-pin-locked', isLocked ? '1' : '0');
                }
                pinInputs.forEach((inp) => {
                    inp.disabled = isLocked;
                    if (isLocked) {
                        inp.value = '';
                        inp.removeAttribute('required');
                        inp.classList.remove('is-active-box', 'is-filled', 'is-pin-complete');
                        inp.setAttribute('aria-disabled', 'true');
                    } else {
                        inp.setAttribute('required', 'required');
                        inp.removeAttribute('aria-disabled');
                    }
                });
            },
            focusFirstEmpty() {
                const emptyBox = pinInputs.find((inp) => inp.value === '') || pinInputs[0];
                if (emptyBox) {
                    emptyBox.focus();
                }
            },
        };
    }

    function formatPinCountdown(secs) {
        const safe = Math.max(0, secs);
        const mins = Math.floor(safe / 60);
        const rem = safe % 60;
        return `${mins < 10 ? '0' : ''}${mins}:${rem < 10 ? '0' : ''}${rem}`;
    }

    /* =========================================================================
       1. Halaman Antrean Dokumen & Bulk Sign (/pengesahan)
       ========================================================================= */
    function initAntreanPage() {
        const antreanTable = document.getElementById('antreanTable');
        const bulkSignForm = document.getElementById('bulkSignForm');
        if (!antreanTable || !bulkSignForm || bulkSignForm.dataset.bound === '1') {
            return;
        }
        bulkSignForm.dataset.bound = '1';

        const btnBulkSignToggle = document.getElementById('btnBulkSignToggle');
        const bulkHeaderCol = document.getElementById('bulkHeaderCol');
        const antreanAksiHeader = document.getElementById('antreanAksiHeader');
        const filterModeInput = document.getElementById('filterModeInput');
        const bulkActionBar = document.getElementById('bulkActionBar');
        const bulkSelectedCount = document.getElementById('bulkSelectedCount');
        const bulkHeaderCount = document.getElementById('bulkHeaderCount');
        const bulkModalCountText = document.getElementById('bulkModalCountText');
        const btnOpenBulkPinModal = document.getElementById('btnOpenBulkPinModal');
        const bulkPinModalEl = document.getElementById('bulkPinModal');
        const bulkPinInput = document.getElementById('bulkPinInput');
        const btnConfirmBulkSign = document.getElementById('btnConfirmBulkSign');
        const bulkPinLockBanner = document.getElementById('bulkPinLockBanner');
        const bulkPinCountdown = document.getElementById('bulkPinCountdown');

        const bulkPinModal =
            bulkPinModalEl && typeof bootstrap !== 'undefined' && bootstrap.Modal
                ? new bootstrap.Modal(bulkPinModalEl)
                : null;

        const checkboxCells = Array.from(document.querySelectorAll('.bulk-checkbox-cell'));
        const aksiCells = Array.from(document.querySelectorAll('.antrean-aksi-cell'));
        const rowCheckboxes = Array.from(document.querySelectorAll('.bulk-row-checkbox'));

        let isBulkMode = antreanTable.classList.contains('is-bulk-mode');
        let isBulkPinLocked = bulkActionBar ? bulkActionBar.getAttribute('data-pin-locked') === '1' : false;
        let bulkLockSeconds = bulkActionBar
            ? parseInt(bulkActionBar.getAttribute('data-pin-lockout-seconds') || '0', 10) || 0
            : 0;

        const bulkPinController = initPinGroup({
            container: bulkPinModalEl || bulkSignForm,
            hiddenId: 'bulkPinInput',
            errorId: 'bulkPinError',
            isLocked: isBulkPinLocked,
        });

        function syncRowVisual(checkbox) {
            const cell = checkbox.closest('.bulk-checkbox-cell');
            const row = checkbox.closest('.antrean-row');
            const isChecked = Boolean(checkbox.checked);

            if (row) {
                row.classList.toggle('is-row-selected', isChecked);
            }
            if (cell) {
                const uncheckedSvg = cell.querySelector('.unchecked-svg');
                const checkedWrap = cell.querySelector('.bulk-checkbox-checked-wrap');
                if (uncheckedSvg) {
                    uncheckedSvg.classList.toggle('d-none', isChecked);
                }
                if (checkedWrap) {
                    checkedWrap.classList.toggle('d-none', !isChecked);
                }
            }
        }

        const BULK_STORAGE_KEY = 'tandaku_bulk_selected_ids_v1';
        const BULK_MODE_KEY = 'tandaku_bulk_mode_active_v1';
        const antreanListCard = antreanTable.closest('.antrean-list-card') || document;
        const queueResetLink = document.getElementById('queueResetLink');

        function loadStoredBulkIds() {
            try {
                const raw = sessionStorage.getItem(BULK_STORAGE_KEY);
                const arr = raw ? JSON.parse(raw) : [];
                return new Set(Array.isArray(arr) ? arr.map(String).filter(Boolean) : []);
            } catch (_e) {
                return new Set();
            }
        }
        function saveStoredBulkIds(idSet) {
            try {
                sessionStorage.setItem(BULK_STORAGE_KEY, JSON.stringify(Array.from(idSet)));
            } catch (_e) {}
        }
        function setStoredBulkMode(active) {
            try {
                if (active) {
                    sessionStorage.setItem(BULK_MODE_KEY, '1');
                } else {
                    sessionStorage.removeItem(BULK_MODE_KEY);
                }
            } catch (_e) {}
        }
        function isStoredBulkMode() {
            try {
                return sessionStorage.getItem(BULK_MODE_KEY) === '1';
            } catch (_e) {
                return false;
            }
        }
        function clearStoredBulkIds() {
            try {
                sessionStorage.removeItem(BULK_STORAGE_KEY);
                sessionStorage.removeItem(BULK_MODE_KEY);
            } catch (_e) {}
        }

        function syncBulkNavigationLinks(active) {
            // Pastikan semua link pagination & sort ikut membawa ?mode=bulk saat mode TTD Massal aktif
            const navLinks = antreanListCard.querySelectorAll(
                '.pagination-btn[href], .pagination-nav a[href], .table-sort-trigger[href]'
            );
            navLinks.forEach((link) => {
                const rawHref = link.getAttribute('href');
                if (!rawHref || rawHref.startsWith('#') || rawHref.startsWith('javascript:')) {
                    return;
                }
                try {
                    const u = new URL(rawHref, window.location.origin);
                    if (active) {
                        u.searchParams.set('mode', 'bulk');
                    } else {
                        u.searchParams.delete('mode');
                    }
                    link.setAttribute('href', u.pathname + u.search + u.hash);
                } catch (_e) {}
            });

            // Pastikan form ubah jumlah data per halaman (per_page) ikut membawa mode=bulk
            const paginationForms = antreanListCard.querySelectorAll('.pagination-per-page-form, .pagination-card-footer form');
            paginationForms.forEach((frm) => {
                let modeField = frm.querySelector('input[name="mode"]');
                if (active) {
                    if (!modeField) {
                        modeField = document.createElement('input');
                        modeField.type = 'hidden';
                        modeField.name = 'mode';
                        modeField.className = 'bulk-nav-mode-input';
                        frm.appendChild(modeField);
                    }
                    modeField.value = 'bulk';
                } else if (modeField) {
                    modeField.remove();
                }
            });

            // Sinkronkan URL browser tanpa reload agar F5 / Back / Forward tetap konsisten
            if (window.history && typeof window.history.replaceState === 'function') {
                try {
                    const cur = new URL(window.location.href);
                    if (active) {
                        cur.searchParams.set('mode', 'bulk');
                    } else {
                        cur.searchParams.delete('mode');
                    }
                    window.history.replaceState(null, '', cur.pathname + cur.search + cur.hash);
                } catch (_e) {}
            }
        }

        const selectedBulkIds = loadStoredBulkIds();
        // Pulihkan mode TTD Massal & centang lintas halaman bila masih dalam sesi TTD Massal
        if (!isBulkMode && isStoredBulkMode()) {
            isBulkMode = true;
        }
        if (isBulkMode) {
            setStoredBulkMode(true);
            rowCheckboxes.forEach((cb) => {
                if (selectedBulkIds.has(String(cb.value || ''))) {
                    cb.checked = true;
                } else if (cb.checked) {
                    selectedBulkIds.add(String(cb.value || ''));
                }
                syncRowVisual(cb);
            });
            saveStoredBulkIds(selectedBulkIds);
        } else {
            clearStoredBulkIds();
            selectedBulkIds.clear();
        }

        if (queueResetLink) {
            queueResetLink.addEventListener('click', () => {
                clearStoredBulkIds();
                selectedBulkIds.clear();
            });
        }

        function getSelectedBulkCount() {
            return selectedBulkIds.size;
        }

        function syncBulkState() {
            const checkedCount = getSelectedBulkCount();
            const hasSelection = isBulkMode && checkedCount > 0;

            antreanTable.classList.toggle('is-bulk-mode', isBulkMode);
            antreanTable.classList.toggle('has-bulk-selection', hasSelection);

            if (bulkHeaderCol) {
                bulkHeaderCol.classList.toggle('d-none', !isBulkMode);
            }
            checkboxCells.forEach((cell) => cell.classList.toggle('d-none', !isBulkMode));

            if (antreanAksiHeader) {
                antreanAksiHeader.classList.toggle('d-none', isBulkMode);
            }
            aksiCells.forEach((cell) => cell.classList.toggle('d-none', isBulkMode));

            if (btnBulkSignToggle) {
                btnBulkSignToggle.setAttribute('aria-pressed', isBulkMode ? 'true' : 'false');
                btnBulkSignToggle.classList.remove('is-mode-standard', 'is-mode-bulk-idle', 'is-mode-bulk-ready');
                if (!isBulkMode) {
                    btnBulkSignToggle.classList.add('is-mode-standard');
                } else if (hasSelection) {
                    btnBulkSignToggle.classList.add('is-mode-bulk-ready');
                } else {
                    btnBulkSignToggle.classList.add('is-mode-bulk-idle');
                }
            }

            if (bulkHeaderCount) {
                bulkHeaderCount.textContent = String(checkedCount);
                bulkHeaderCount.classList.toggle('d-none', !hasSelection);
            }
            if (bulkSelectedCount) {
                bulkSelectedCount.textContent = String(checkedCount);
            }
            if (bulkModalCountText) {
                bulkModalCountText.textContent = String(checkedCount);
            }
            if (filterModeInput) {
                filterModeInput.value = isBulkMode ? 'bulk' : '';
            }
            setStoredBulkMode(isBulkMode);
            syncBulkNavigationLinks(isBulkMode);
            if (bulkActionBar) {
                bulkActionBar.classList.toggle('d-none', !isBulkMode);
            }
            if (btnOpenBulkPinModal) {
                const disableConfirm = isBulkPinLocked || checkedCount === 0;
                btnOpenBulkPinModal.disabled = disableConfirm;
                if (disableConfirm) {
                    btnOpenBulkPinModal.setAttribute('aria-disabled', 'true');
                } else {
                    btnOpenBulkPinModal.removeAttribute('aria-disabled');
                }
            }
            if (!hasSelection && bulkPinController) {
                bulkPinController.hideError();
            }
        }

        function openBulkPinModal() {
            const checkedCount = getSelectedBulkCount();
            if (checkedCount === 0) {
                return;
            }
            if (bulkModalCountText) {
                bulkModalCountText.textContent = String(checkedCount);
            }
            if (bulkPinModal) {
                bulkPinModal.show();
            }
        }

        if (bulkPinModalEl) {
            bulkPinModalEl.addEventListener('shown.bs.modal', () => {
                if (bulkPinController && !isBulkPinLocked) {
                    bulkPinController.focusFirstEmpty();
                }
            });
        }

        rowCheckboxes.forEach((cb) => {
            cb.addEventListener('change', () => {
                if (!isBulkMode) {
                    isBulkMode = true;
                }
                const docVal = String(cb.value || '');
                if (docVal !== '') {
                    if (cb.checked) {
                        selectedBulkIds.add(docVal);
                    } else {
                        selectedBulkIds.delete(docVal);
                    }
                    saveStoredBulkIds(selectedBulkIds);
                }
                syncRowVisual(cb);
                syncBulkState();
            });
        });

        if (btnBulkSignToggle) {
            btnBulkSignToggle.addEventListener('click', () => {
                if (!isBulkMode) {
                    isBulkMode = true;
                    syncBulkState();
                    return;
                }

                // Klik ulang TTD Massal di kanan atas selalu kembali ke mode normal (konfirmasi lewat Konfirmasi TTD Massal)
                isBulkMode = false;
                clearStoredBulkIds();
                selectedBulkIds.clear();
                rowCheckboxes.forEach((cb) => {
                    cb.checked = false;
                    syncRowVisual(cb);
                });
                syncBulkState();
            });
        }

        if (btnOpenBulkPinModal) {
            btnOpenBulkPinModal.addEventListener('click', openBulkPinModal);
        }

        if (isBulkPinLocked && bulkLockSeconds > 0 && typeof setInterval === 'function') {
            const bulkTimer = setInterval(() => {
                bulkLockSeconds--;
                if (bulkLockSeconds <= 0) {
                    clearInterval(bulkTimer);
                    isBulkPinLocked = false;
                    if (bulkActionBar) {
                        bulkActionBar.setAttribute('data-pin-locked', '0');
                    }
                    if (bulkPinController) {
                        bulkPinController.setLocked(false);
                        bulkPinController.hideError();
                    }
                    if (btnOpenBulkPinModal) {
                        btnOpenBulkPinModal.disabled = false;
                        btnOpenBulkPinModal.removeAttribute('aria-disabled');
                    }
                    if (btnConfirmBulkSign) {
                        btnConfirmBulkSign.disabled = false;
                        btnConfirmBulkSign.removeAttribute('aria-disabled');
                    }
                    if (bulkPinLockBanner) {
                        bulkPinLockBanner.classList.add('d-none');
                    }
                    return;
                }
                if (bulkPinCountdown) {
                    bulkPinCountdown.textContent = formatPinCountdown(bulkLockSeconds);
                }
            }, 1000);
        }

        const bulkAnchorContext = (function () {
            try {
                const raw = bulkSignForm.getAttribute('data-anchor-context') || '';
                const parsed = raw ? JSON.parse(raw) : {};
                return parsed && typeof parsed === 'object' ? parsed : {};
            } catch (_e) {
                return {};
            }
        })();

        function normalizeAnchorText(str) {
            return String(str || '')
                .toLowerCase()
                .replace(/[^a-z0-9\s]+/g, ' ')
                .replace(/\s+/g, ' ')
                .trim();
        }

        function extractCoreSignerName(fullName) {
            const cleaned = String(fullName || '')
                .replace(/\b(prof|dr|drs|dra|ir|eng|h|hj|s\.?t|s\.?kom|s\.?si|s\.?pd|m\.?t|m\.?kom|m\.?sc|m\.?eng|ph\.?d|s\.?tr\.?kom|m\.?tr\.?kom)\b\.?/gi, ' ')
                .replace(/\(.*?\)/g, ' ');
            const norm = normalizeAnchorText(cleaned);
            const tokens = norm.split(' ').filter((w) => w.length >= 2);
            return { norm, tokens };
        }

        async function detectBulkAnchorForDoc(docId) {
            if (typeof pdfjsLib === 'undefined' || !docId) {
                return null;
            }
            const cleanNip = String(bulkAnchorContext.signer_nip || '').replace(/\D+/g, '');
            const nameInfo = extractCoreSignerName(bulkAnchorContext.signer_name || '');
            const posNorm = normalizeAnchorText(bulkAnchorContext.position || '');
            if (cleanNip.length < 8 && nameInfo.tokens.length === 0 && posNorm.length < 4) {
                return null;
            }

            let pdfDoc = null;
            try {
                pdfjsLib.GlobalWorkerOptions.workerSrc = '/assets/vendor/pdfjs/pdf.worker.min.js';
                const task = pdfjsLib.getDocument({
                    url: '/pengesahan/preview?id=' + encodeURIComponent(docId),
                    withCredentials: true,
                    isEvalSupported: false,
                });
                const timeoutPromise = new Promise((_, reject) => setTimeout(() => reject(new Error('timeout')), 4500));
                pdfDoc = await Promise.race([task.promise, timeoutPromise]);
                const numPages = Math.max(1, pdfDoc.numPages || 1);
                const minPage = Math.max(1, numPages - 9);

                let best = null;
                for (let pNo = numPages; pNo >= minPage; pNo--) {
                    const page = await pdfDoc.getPage(pNo);
                    const vp = page.getViewport({ scale: 1.0 });
                    const tc = await page.getTextContent();
                    const items = Array.isArray(tc.items) ? tc.items : [];

                    // Kelompokkan teks per segmen kolom pada baris yang sama (toleransi Y <= 5pt, jarak X <= 18pt)
                    // agar kolom TTD bersebelahan (2-3 kolom) tidak tergabung menjadi satu baris panjang.
                    const rawItems = [];
                    items.forEach((it) => {
                        const str = String(it.str || '').trim();
                        if (!str || !Array.isArray(it.transform)) return;
                        const x = Number(it.transform[4] || 0);
                        const yPdf = Number(it.transform[5] || 0);
                        const w = Math.max(4, Number(it.width || 0));
                        const top = vp.height - yPdf;
                        rawItems.push({ str, left: x, right: x + w, top });
                    });
                    rawItems.sort((a, b) => (Math.abs(a.top - b.top) <= 5 ? a.left - b.left : a.top - b.top));

                    const rows = [];
                    rawItems.forEach((it) => {
                        let row = null;
                        for (let i = rows.length - 1; i >= 0; i--) {
                            const cand = rows[i];
                            if (Math.abs(cand.top - it.top) <= 5 && (it.left - cand.right) >= -4 && (it.left - cand.right) <= 18) {
                                row = cand;
                                break;
                            }
                        }
                        if (!row) {
                            rows.push({ top: it.top, left: it.left, right: it.right, parts: [it.str] });
                        } else {
                            row.left = Math.min(row.left, it.left);
                            row.right = Math.max(row.right, it.right);
                            row.parts.push(it.str);
                        }
                    });

                    for (let rIdx = 0; rIdx < rows.length; rIdx++) {
                        const r = rows[rIdx];
                        const text = r.parts.join(' ').trim();
                        const topFrac = r.top / Math.max(1, vp.height);

                        // Abaikan kop surat paling atas (< 22%) dan footer nomor halaman (> 96%)
                        if (topFrac < 0.22 || topFrac > 0.96) {
                            continue;
                        }

                        // Abaikan baris metadata / kalimat isi surat (mis. "Disahkan oleh: ...", "Kepada Yth: ...", "Nama: ...")
                        if (/^(disahkan\s+oleh|kepada|yth\.?|tembusan|pengaju|dari|hal|perihal|status|pembimbing|nama)\b/i.test(text)) {
                            continue;
                        }
                        if (text.includes(':') && !/^\s*(nip|nidn|nim)\s*[:.]/i.test(text)) {
                            continue;
                        }

                        const norm = normalizeAnchorText(text);
                        const digits = text.replace(/\D+/g, '');
                        let score = 0;
                        let isNipMatch = false;

                        if (cleanNip.length >= 8 && digits.includes(cleanNip) && text.length <= 48) {
                            score = 110;
                            isNipMatch = true;
                        } else if (nameInfo.norm.length >= 4 && norm.includes(nameInfo.norm) && text.length <= 68) {
                            score = 100;
                        } else if (nameInfo.tokens.length >= 2 && nameInfo.tokens.every((tk) => norm.includes(tk)) && text.length <= 68) {
                            score = 92;
                        } else if (posNorm.length >= 5 && norm.includes(posNorm) && text.length <= 60) {
                            score = 75;
                        }

                        // Bonus kecil untuk posisi yang berada di paruh bawah halaman (umumnya zona TTD)
                        if (score > 0 && topFrac >= 0.35) {
                            score += 5;
                        }

                        if (score > 0 && (!best || score > best.score || (score === best.score && topFrac > best.topFrac))) {
                            const leftFrac = r.left / Math.max(1, vp.width);
                            const centerXFrac = ((r.left + r.right) / 2) / Math.max(1, vp.width);
                            // Tempatkan stempel tepat di atas baris nama/NIP tanpa keluar ke kiri dari tepi teks kolom
                            const estW = 0.20;
                            const yOffset = isNipMatch ? 0.082 : 0.068;
                            const rawX = Math.max(leftFrac + 0.006, centerXFrac - (estW / 2));
                            const placeX = Math.max(0.04, Math.min(0.96 - estW, rawX));
                            const placeY = Math.max(0.06, Math.min(0.84, topFrac - yOffset));
                            best = {
                                score,
                                topFrac,
                                page: pNo,
                                x: Math.round(placeX * 1000000) / 1000000,
                                y: Math.round(placeY * 1000000) / 1000000,
                            };
                        }
                    }

                    if (best && best.score >= 92) {
                        break;
                    }
                }
                return best ? { page: best.page, x: best.x, y: best.y } : null;
            } catch (_err) {
                return null;
            } finally {
                if (pdfDoc && typeof pdfDoc.destroy === 'function') {
                    try { await pdfDoc.destroy(); } catch (_e) {}
                }
            }
        }

        let isBulkSubmitting = false;

        bulkSignForm.addEventListener('submit', async (e) => {
            if (isBulkSubmitting) {
                return;
            }

            if (isBulkPinLocked) {
                e.preventDefault();
                if (bulkPinController) {
                    bulkPinController.showError('Terlalu banyak percobaan PIN yang gagal. Kolom PIN dikunci sementara selama 15 menit demi keamanan.');
                }
                return;
            }

            const checkedCount = getSelectedBulkCount();
            if (checkedCount === 0) {
                e.preventDefault();
                if (bulkPinController) {
                    bulkPinController.showError('Pilih minimal satu dokumen berstatus Menunggu TTD untuk melakukan TTD Massal.');
                }
                return;
            }

            if (bulkPinController) {
                bulkPinController.sync();
            }
            const pinVal = bulkPinInput ? String(bulkPinInput.value || '').trim() : '';
            if (!/^\d{6}$/.test(pinVal)) {
                e.preventDefault();
                if (bulkPinController) {
                    bulkPinController.showError('Masukkan tepat 6 digit angka PIN otorisasi penandatangan untuk mengesahkan berkas terpilih.');
                    bulkPinController.focusFirstEmpty();
                }
                return;
            }

            e.preventDefault();
            isBulkSubmitting = true;
            if (btnConfirmBulkSign) {
                btnConfirmBulkSign.disabled = true;
                btnConfirmBulkSign.textContent = 'Mendeteksi posisi TTD & mengesahkan...';
            }
            if (bulkPinController) {
                bulkPinController.hideError();
            }

            // Sisipkan doc_ids[] dari halaman lain yang tersimpan di sessionStorage
            bulkSignForm.querySelectorAll('input.bulk-cross-page-id, input.bulk-placements-hidden').forEach((el) => el.remove());
            const onPageChecked = new Set(rowCheckboxes.filter((cb) => cb.checked).map((cb) => String(cb.value || '')));
            const allSelectedList = Array.from(selectedBulkIds);
            allSelectedList.forEach((id) => {
                if (!onPageChecked.has(id)) {
                    const hidden = document.createElement('input');
                    hidden.type = 'hidden';
                    hidden.name = 'doc_ids[]';
                    hidden.value = id;
                    hidden.className = 'bulk-cross-page-id';
                    bulkSignForm.appendChild(hidden);
                }
            });

            // Deteksi otomatis posisi nama/NIP/jabatan penandatangan pada setiap PDF terpilih (fallback zona aman anti-tumpuk di server)
            const placementsMap = {};
            if (typeof pdfjsLib !== 'undefined' && allSelectedList.length > 0) {
                const results = await Promise.all(
                    allSelectedList.map(async (docId) => [docId, await detectBulkAnchorForDoc(docId)])
                );
                results.forEach(([docId, found]) => {
                    if (found) {
                        placementsMap[docId] = found;
                    }
                });
            }

            const plInput = document.createElement('input');
            plInput.type = 'hidden';
            plInput.name = 'bulk_placements_json';
            plInput.className = 'bulk-placements-hidden';
            plInput.value = JSON.stringify(placementsMap);
            bulkSignForm.appendChild(plInput);

            clearStoredBulkIds();
            bulkSignForm.submit();
        });

        syncBulkState();
    }

    /* =========================================================================
       2. Halaman Pengesahan PDF (/pengesahan/detail)
       ========================================================================= */
    function initSigningDetailPage() {
        const signingDetailRoot = document.querySelector('.signing-detail-page');
        if (!signingDetailRoot || signingDetailRoot.dataset.bound === '1') {
            return;
        }
        signingDetailRoot.dataset.bound = '1';

        let isPinLockedState = signingDetailRoot.getAttribute('data-pin-locked') === '1';
        let remainingLockSeconds = parseInt(signingDetailRoot.getAttribute('data-pin-lockout-seconds') || '0', 10) || 0;

        const combinedPinInput = document.getElementById('combinedPinInput');
        const btnConfirmTtd = document.getElementById('btnConfirmTtd');
        const pinSignForm = document.getElementById('pinSignForm');
        const pinLockoutBanner = document.getElementById('pinLockoutBanner');
        const pinLockoutCountdown = document.getElementById('pinLockoutCountdown');
        const detailVisualModeSelect = document.getElementById('detailVisualMode');
        const hasActiveMasterTtd = detailVisualModeSelect
            ? detailVisualModeSelect.getAttribute('data-has-active-signature') !== '0'
            : true;

        function isMissingRequiredMasterTtd() {
            if (hasActiveMasterTtd) return false;
            const mode = detailVisualModeSelect ? (detailVisualModeSelect.value || 'qr_and_signature') : 'qr_and_signature';
            return mode !== 'qr_only';
        }

        function syncConfirmTtdButtonState() {
            if (!btnConfirmTtd) return;
            const shouldDisable = isPinLockedState || isMissingRequiredMasterTtd();
            btnConfirmTtd.disabled = shouldDisable;
            if (shouldDisable) {
                btnConfirmTtd.setAttribute('aria-disabled', 'true');
            } else {
                btnConfirmTtd.removeAttribute('aria-disabled');
            }
        }

        if (detailVisualModeSelect) {
            detailVisualModeSelect.addEventListener('change', syncConfirmTtdButtonState);
        }
        syncConfirmTtdButtonState();

        const rejectRevisionForm = document.getElementById('rejectRevisionForm');
        const revisionReasonInput = document.getElementById('revisionReasonInput');
        const revisionNoteTextarea = document.getElementById('revisionNoteTextarea');
        const rejectValidationError = document.getElementById('rejectValidationError');

        const pinController = initPinGroup({
            container: pinSignForm || signingDetailRoot,
            hiddenId: 'combinedPinInput',
            errorId: 'pinValidationError',
            isLocked: isPinLockedState,
        });

        function applySigningPinLock(locked) {
            isPinLockedState = Boolean(locked);
            signingDetailRoot.setAttribute('data-pin-locked', isPinLockedState ? '1' : '0');
            if (pinController) {
                pinController.setLocked(isPinLockedState);
            }
            syncConfirmTtdButtonState();
            if (pinLockoutBanner) {
                pinLockoutBanner.classList.toggle('d-none', !isPinLockedState);
            }
        }

        if (isPinLockedState && remainingLockSeconds > 0 && typeof setInterval === 'function') {
            const lockInterval = setInterval(() => {
                remainingLockSeconds--;
                if (remainingLockSeconds <= 0) {
                    clearInterval(lockInterval);
                    applySigningPinLock(false);
                    if (pinController) {
                        pinController.hideError();
                    }
                    return;
                }
                if (pinLockoutCountdown) {
                    pinLockoutCountdown.textContent = formatPinCountdown(remainingLockSeconds);
                }
            }, 1000);
        }

        if (pinSignForm) {
            pinSignForm.addEventListener('submit', (e) => {
                if (isPinLockedState) {
                    e.preventDefault();
                    if (pinController) {
                        pinController.showError('Terlalu banyak percobaan PIN yang gagal. Akun pengesahan dikunci sementara selama 15 menit demi keamanan.');
                    }
                    return;
                }
                if (pinController) {
                    pinController.sync();
                }
                const pinVal = combinedPinInput ? String(combinedPinInput.value || '') : '';
                if (!/^\d{6}$/.test(pinVal)) {
                    e.preventDefault();
                    if (pinController) {
                        pinController.showError('PIN otorisasi wajib terdiri dari tepat 6 digit angka.');
                        pinController.focusFirstEmpty();
                    }
                    return;
                }
                if (pinController) {
                    pinController.hideError();
                }
            });
        }

        function hideRejectError() {
            if (rejectValidationError) {
                rejectValidationError.textContent = '';
                rejectValidationError.classList.add('d-none');
            }
        }

        function showRejectError(msg) {
            if (rejectValidationError) {
                rejectValidationError.textContent = msg;
                rejectValidationError.classList.remove('d-none');
            }
        }

        if (revisionReasonInput) {
            revisionReasonInput.addEventListener('input', hideRejectError);
        }
        if (revisionNoteTextarea) {
            revisionNoteTextarea.addEventListener('input', hideRejectError);
        }

        if (rejectRevisionForm) {
            rejectRevisionForm.addEventListener('submit', (e) => {
                const titleVal = revisionReasonInput ? String(revisionReasonInput.value || '').trim() : '';
                const commentVal = revisionNoteTextarea ? String(revisionNoteTextarea.value || '').trim() : '';

                if (titleVal === '') {
                    e.preventDefault();
                    showRejectError('Pokok catatan revisi wajib diisi.');
                    if (revisionReasonInput) {
                        revisionReasonInput.focus();
                    }
                    return;
                }

                if (commentVal === '') {
                    e.preventDefault();
                    showRejectError('Detail instruksi perbaikan revisi wajib diisi.');
                    if (revisionNoteTextarea) {
                        revisionNoteTextarea.focus();
                    }
                    return;
                }

                hideRejectError();
            });
        }

        /* ---------------------------------------------------------------------
           PDF.js Rendering, Smart Auto-Anchor & Drag/Resize TTD Placement
           --------------------------------------------------------------------- */
        const btnPdfPrevPage = document.getElementById('btnPdfPrevPage');
        const btnPdfNextPage = document.getElementById('btnPdfNextPage');
        const pdfCurrentPageNum = document.getElementById('pdfCurrentPageNum');
        const pdfTotalPageNum = document.getElementById('pdfTotalPageNum');
        const btnPdfZoomOut = document.getElementById('btnPdfZoomOut');
        const btnPdfZoomIn = document.getElementById('btnPdfZoomIn');
        const pdfViewerZoomLabel = document.getElementById('pdfViewerZoomLabel');
        const pdfSheetFrame = document.getElementById('pdfSheetFrame');
        const pdfCanvasViewport = document.getElementById('pdfCanvasViewport');
        const pdfPageStage = document.getElementById('pdfPageStage');
        const signingPdfCanvas = document.getElementById('signingPdfCanvas');
        const pdfRenderStatus = document.getElementById('pdfRenderStatus');
        const existingStampsLayer = document.getElementById('existingStampsLayer');
        const draggableSigBox = document.getElementById('draggableSigBox');
        const draggableSigImg = document.getElementById('draggableSigImg');
        const sigResizeHandle = document.getElementById('sigResizeHandle');
        const sigPlacementPageBadge = document.getElementById('sigPlacementPageBadge');
        const sigAutoDetectStatus = document.getElementById('sigAutoDetectStatus');
        const sigAutoDetectIcon = document.getElementById('sigAutoDetectIcon');
        const sigAutoDetectText = document.getElementById('sigAutoDetectText');
        const btnAutoDetectSig = document.getElementById('btnAutoDetectSig');
        const btnAutoDetectSigLabel = document.getElementById('btnAutoDetectSigLabel');
        const btnPlaceSigHere = document.getElementById('btnPlaceSigHere');
        const btnPlaceSigHereNum = document.getElementById('btnPlaceSigHereNum');
        const btnResetSigPos = document.getElementById('btnResetSigPos');
        const sigPageInput = document.getElementById('sigPageInput');
        const sigXInput = document.getElementById('sigXInput');
        const sigYInput = document.getElementById('sigYInput');
        const sigWInput = document.getElementById('sigWInput');

        let totalPages = pdfTotalPageNum ? Math.max(1, parseInt(pdfTotalPageNum.textContent || '1', 10) || 1) : 1;
        let currentPage = pdfCurrentPageNum ? Math.max(1, parseInt(pdfCurrentPageNum.textContent || '1', 10) || 1) : 1;
        const zoomLevels = [75, 100, 125, 150, 175, 200, 225, 250];
        let zoomIndex = 1;

        let pdfDoc = null;
        let renderTask = null;

        let sigPlacement = { page: 1, x: 0.62, y: 0.72, w: 0.24 };

        const canPlaceSignature = pdfSheetFrame
            ? pdfSheetFrame.getAttribute('data-can-place') === '1'
            : Boolean(draggableSigBox);

        const existingStamps = (function () {
            if (!pdfSheetFrame) return [];
            try {
                const parsed = JSON.parse(pdfSheetFrame.getAttribute('data-existing-stamps') || '[]');
                return Array.isArray(parsed) ? parsed : [];
            } catch (_err) {
                return [];
            }
        })();

        const anchorContext = (function () {
            if (!pdfSheetFrame) return { signer_name: '', signer_nip: '', stage: '', position: '' };
            try {
                const parsed = JSON.parse(pdfSheetFrame.getAttribute('data-anchor-context') || '{}');
                return parsed && typeof parsed === 'object' ? parsed : {};
            } catch (_err) {
                return {};
            }
        })();

        let anchorCandidates = [];
        let activeCandidateIndex = -1;
        let hasManualInteraction = false;
        let isScanningAnchors = false;
        let fallbackReason = 'no_match';
        let preferredFallbackPage = totalPages;
        let snapHighlightTimer = null;

        const initialSigAspect = (function () {
            if (!pdfSheetFrame) return 0;
            const raw = Number(pdfSheetFrame.getAttribute('data-sig-aspect') || 0);
            return raw > 0.05 && raw < 5 ? raw : 0;
        })();

        function getImageAspectRatio() {
            if (draggableSigImg && draggableSigImg.naturalWidth > 0 && draggableSigImg.naturalHeight > 0) {
                return draggableSigImg.naturalHeight / draggableSigImg.naturalWidth;
            }
            return initialSigAspect > 0 ? initialSigAspect : 0.50;
        }

        const STANDARD_SIG_WIDTH = 0.20;
        const lockedExistingWidth = (function () {
            for (let i = 0; i < existingStamps.length; i++) {
                const w = Number(existingStamps[i] && existingStamps[i].w);
                if (Number.isFinite(w) && w >= 0.06 && w <= 0.65) {
                    return w;
                }
            }
            return 0;
        })();

        if (lockedExistingWidth > 0 && sigResizeHandle) {
            sigResizeHandle.classList.add('d-none');
        }

        function getNaturalSignatureWidthFrac() {
            return lockedExistingWidth > 0 ? lockedExistingWidth : STANDARD_SIG_WIDTH;
        }

        sigPlacement.w = getNaturalSignatureWidthFrac();

        function getSignatureHeightFraction() {
            if (!pdfPageStage || pdfPageStage.clientWidth <= 0 || pdfPageStage.clientHeight <= 0) {
                return Math.min(0.85, sigPlacement.w * (595 / 842) * getImageAspectRatio());
            }
            const boxWpx = sigPlacement.w * pdfPageStage.clientWidth;
            const boxHpx = boxWpx * getImageAspectRatio();
            return Math.min(0.85, boxHpx / pdfPageStage.clientHeight);
        }

        function overlapsExistingStamp(pageNo, x, y, w, hFrac, pageRatioOpt) {
            const ratio =
                typeof pageRatioOpt === 'number' && pageRatioOpt > 0
                    ? pageRatioOpt
                    : pdfPageStage && pdfPageStage.clientWidth > 0 && pdfPageStage.clientHeight > 0
                    ? pdfPageStage.clientWidth / pdfPageStage.clientHeight
                    : 595 / 842;
            const defaultAspect = getImageAspectRatio();
            for (let i = 0; i < existingStamps.length; i++) {
                const st = existingStamps[i];
                if (!st || Number(st.page) !== pageNo) continue;
                const sx = Number(st.x || 0);
                const sy = Number(st.y || 0);
                const sw = Number(st.w || 0.24);
                const stAspect = Number(st.aspect) > 0.05 && Number(st.aspect) < 5 ? Number(st.aspect) : defaultAspect;
                const sh = Math.max(0.04, sw * ratio * stAspect);
                const overlapX = Math.min(x + w, sx + sw) - Math.max(x, sx);
                const overlapY = Math.min(y + hFrac, sy + sh) - Math.max(y, sy);
                if (overlapX > 0.015 && overlapY > 0.012) {
                    return true;
                }
            }
            return false;
        }

        function computeSafeFallbackPlacement(targetPage) {
            const w = getNaturalSignatureWidthFrac(595 / 842);
            const hFrac = Math.min(0.35, w * (595 / 842) * getImageAspectRatio());
            const slots = [
                { x: 0.62, y: 0.72 },
                { x: 0.12, y: 0.72 },
                { x: 0.37, y: 0.72 },
                { x: 0.62, y: 0.56 },
                { x: 0.12, y: 0.56 },
                { x: 0.37, y: 0.56 },
                { x: 0.62, y: 0.40 },
                { x: 0.12, y: 0.40 },
            ];
            for (let i = 0; i < slots.length; i++) {
                if (!overlapsExistingStamp(targetPage, slots[i].x, slots[i].y, w, hFrac)) {
                    return { page: targetPage, x: slots[i].x, y: slots[i].y, w };
                }
            }
            return { page: targetPage, x: 0.62, y: 0.72, w };
        }

        function syncAutoDetectButtonLabel() {
            if (!btnAutoDetectSig) return;
            btnAutoDetectSig.disabled = isScanningAnchors;
            if (!btnAutoDetectSigLabel) return;
            if (isScanningAnchors) {
                btnAutoDetectSigLabel.textContent = 'Mendeteksi…';
                return;
            }
            const count = anchorCandidates.length;
            if (count > 1) {
                btnAutoDetectSigLabel.textContent =
                    activeCandidateIndex >= 0 && activeCandidateIndex < count
                        ? `Deteksi Otomatis (Lokasi ${activeCandidateIndex + 1}/${count})`
                        : `Deteksi Otomatis (${count} Lokasi)`;
            } else {
                btnAutoDetectSigLabel.textContent = 'Deteksi Otomatis';
            }
        }

        function updateAutoDetectStatusUI(state, message) {
            if (sigAutoDetectStatus) {
                sigAutoDetectStatus.classList.toggle('is-matched', state === 'matched');
                sigAutoDetectStatus.classList.toggle('is-fallback', state === 'fallback');
                sigAutoDetectStatus.classList.toggle('is-manual', state === 'manual');
            }
            if (sigAutoDetectIcon) {
                if (state === 'scanning') {
                    sigAutoDetectIcon.className = 'fa-solid fa-spinner fa-spin';
                } else if (state === 'matched') {
                    sigAutoDetectIcon.className = 'fa-solid fa-wand-magic-sparkles';
                } else if (state === 'fallback') {
                    sigAutoDetectIcon.className = 'fa-solid fa-circle-info';
                } else {
                    sigAutoDetectIcon.className = 'fa-solid fa-arrows-up-down-left-right';
                }
            }
            if (sigAutoDetectText) {
                sigAutoDetectText.textContent = message;
            }
            syncAutoDetectButtonLabel();
        }

        function markManualAdjustment(customMessage) {
            hasManualInteraction = true;
            activeCandidateIndex = -1;
            updateAutoDetectStatusUI('manual', customMessage || `Posisi disesuaikan manual pada Halaman ${sigPlacement.page}`);
        }

        function flashAutoSnapHighlight() {
            if (!draggableSigBox) return;
            draggableSigBox.classList.add('is-auto-snapped');
            if (snapHighlightTimer) {
                clearTimeout(snapHighlightTimer);
            }
            snapHighlightTimer = setTimeout(() => {
                if (draggableSigBox) {
                    draggableSigBox.classList.remove('is-auto-snapped');
                }
            }, 900);
        }

        function normalizeForMatch(raw) {
            return String(raw || '')
                .toLowerCase()
                .replace(/[^a-z0-9]+/g, ' ')
                .trim();
        }

        function escapeRegExp(str) {
            return String(str || '').replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
        }

        function containsPhraseBounded(haystackNorm, phraseNorm) {
            if (!haystackNorm || !phraseNorm) return false;
            return new RegExp(`(?:^|\\s)${escapeRegExp(phraseNorm)}(?:$|\\s)`).test(haystackNorm);
        }

        function extractSignerIdentity(rawName, rawNip) {
            const noParen = String(rawName || '')
                .replace(/\([^)]*\)/g, ' ')
                .replace(/\[[^\]]*\]/g, ' ')
                .replace(/\s+/g, ' ')
                .trim();
            const beforeComma = noParen.split(',')[0].trim();

            const prefixTitles = new Set([
                'prof', 'dr', 'ir', 'drs', 'dra', 'eng', 'ing', 'rer', 'nat', 'phil', 'hc',
                'h', 'hj', 'kh', 'ny', 'tn', 'bpk', 'ibu', 'sdr', 'sdri',
            ]);
            const suffixDegrees = new Set([
                'st', 'mt', 'skom', 'mkom', 'msc', 'phd', 'msi', 'mpd', 'spd',
                'se', 'mm', 'ak', 'ca', 'str', 'strkom', 'amd', 'amdkom', 'sh', 'mh',
                'ipu', 'asean', 'mba', 'med', 'mhum', 'ssi', 'ssos', 'msos',
            ]);
            const roleOnlyWords = new Set([
                'dosen', 'pembimbing', 'pengampu', 'penguji', 'koordinator', 'program', 'studi',
                'prodi', 'ketua', 'kepala', 'jurusan', 'kajur', 'kaprodi', 'himpunan', 'kahim',
                'ksm', 'mahasiswa', 'penandatangan', 'admin', 'tik', 'pnj', 'pengesahan', 'utama',
                'akademik', 'peninjau', 'umum', 'wakil', 'sekretaris', 'i', 'ii', '1', '2',
            ]);

            const rawWords = normalizeForMatch(beforeComma).split(/\s+/).filter(Boolean);
            let start = 0;
            while (start < rawWords.length && prefixTitles.has(rawWords[start])) {
                start++;
            }
            let end = rawWords.length;
            while (end > start + 1) {
                if (end - start >= 4 && suffixDegrees.has(rawWords.slice(end - 3, end).join(''))) {
                    end -= 3;
                } else if (end - start >= 3 && suffixDegrees.has(rawWords.slice(end - 2, end).join(''))) {
                    end -= 2;
                } else if (suffixDegrees.has(rawWords[end - 1])) {
                    end -= 1;
                } else {
                    break;
                }
            }

            let coreWords = rawWords.slice(start, end);
            if (coreWords.length > 0 && coreWords.every((w) => roleOnlyWords.has(w) || /^\d+$/.test(w))) {
                coreWords = [];
            }

            const cleanDigitsNip = String(rawNip || '').replace(/\D+/g, '');
            return {
                displayLabel: noParen || String(rawName || 'Penandatangan').trim(),
                corePhrase: coreWords.join(' '),
                coreWords,
                significantTokens: coreWords.filter((w) => w.length >= 3),
                cleanNip: cleanDigitsNip.length >= 8 ? cleanDigitsNip : '',
            };
        }

        function buildStageSearchPatterns(rawStage, rawPosition) {
            const expandRoleSource = (sourceText) => {
                const normSrc = normalizeForMatch(sourceText || '');
                const list = [];
                const add = (p) => {
                    const norm = normalizeForMatch(p);
                    if (norm.length >= 4 && !list.includes(norm)) {
                        list.push(norm);
                    }
                };
                if (!normSrc) return list;

                if (normSrc.includes('pembimbing')) {
                    ['dosen pembimbing', 'pembimbing akademik', 'pembimbing tugas akhir', 'pembimbing utama', 'pembimbing 1', 'pembimbing i', 'pembimbing'].forEach(add);
                }
                if (normSrc.includes('pengampu')) {
                    ['dosen pengampu', 'pengampu mata kuliah', 'pengampu'].forEach(add);
                }
                if (normSrc.includes('penguji')) {
                    ['dosen penguji', 'ketua penguji', 'penguji'].forEach(add);
                }
                if (normSrc.includes('koordinator') || normSrc.includes('kaprodi') || normSrc.includes('prodi')) {
                    ['koordinator program studi', 'koordinator prodi', 'ketua program studi', 'ketua prodi', 'kaprodi'].forEach(add);
                }
                if (normSrc.includes('kajur') || normSrc.includes('ketua jurusan') || normSrc.includes('kepala jurusan')) {
                    ['ketua jurusan', 'kepala jurusan', 'kajur', 'pengesahan kajur'].forEach(add);
                }
                if (normSrc.includes('himpunan') || normSrc.includes('kahim')) {
                    ['ketua himpunan mahasiswa', 'ketua umum himpunan', 'ketua himpunan', 'kahim'].forEach(add);
                }
                if (normSrc.includes('ksm')) {
                    ['ketua ksm'].forEach(add);
                }

                const stripped = normalizeForMatch(String(sourceText || '').replace(/^pengesahan\s+/i, ''));
                if (stripped !== '' && stripped !== 'pengesahan' && stripped !== 'penandatangan') {
                    add(stripped);
                    add(sourceText || '');
                }
                return list;
            };

            let patterns = expandRoleSource(rawStage);
            if (patterns.length === 0) {
                patterns = expandRoleSource(rawPosition);
            }
            patterns.sort((a, b) => b.length - a.length);
            return patterns;
        }

        function computeCandidateBox(cand) {
            const aspect = Math.max(0.15, getImageAspectRatio());
            const pageRatio = cand.vpWidth > 0 && cand.vpHeight > 0 ? cand.vpWidth / cand.vpHeight : 595 / 842;
            let w = getNaturalSignatureWidthFrac(pageRatio);
            let hFrac = w * pageRatio * aspect;
            let y = 0.72;

            if (cand.mode === 'above') {
                if (cand.upperLimitFrac !== null) {
                    const gapFrac = Math.max(0.025, cand.refTopFrac - cand.upperLimitFrac);
                    if (hFrac > gapFrac * 0.80) {
                        w = Math.max(0.06, (gapFrac * 0.80) / Math.max(0.05, pageRatio * aspect));
                        hFrac = w * pageRatio * aspect;
                    }
                    y = cand.upperLimitFrac + Math.max(0.002, (gapFrac - hFrac) * 0.58);
                } else {
                    y = cand.refTopFrac - hFrac - 0.005;
                }
            } else if (cand.mode === 'below') {
                if (cand.lowerLimitFrac !== null && cand.lowerLimitFrac - cand.refBottomFrac <= 0.20) {
                    const gapFrac = Math.max(0.025, cand.lowerLimitFrac - cand.refBottomFrac);
                    if (hFrac > gapFrac * 0.80) {
                        w = Math.max(0.06, (gapFrac * 0.80) / Math.max(0.05, pageRatio * aspect));
                        hFrac = w * pageRatio * aspect;
                    }
                    y = cand.refBottomFrac + Math.max(0.002, (gapFrac - hFrac) * 0.58);
                } else {
                    y = cand.refBottomFrac + 0.008;
                }
            } else {
                y = (cand.refTopFrac + cand.refBottomFrac) / 2 - hFrac / 2;
            }

            const x = Math.max(0.02, Math.min(0.98 - w, cand.centerXFrac - w / 2));
            y = Math.max(0.01, Math.min(Math.max(0.01, 0.96 - hFrac), y));
            return { page: cand.page, x, y, w, hFrac };
        }

        async function extractSegmentsFromPage(page, pageNo) {
            const vp = page.getViewport({ scale: 1 });
            const tc = await page.getTextContent();
            const items = Array.isArray(tc && tc.items) ? tc.items : [];

            const rawRuns = [];
            let pageCharCount = 0;

            for (let i = 0; i < items.length; i++) {
                const it = items[i];
                if (!it || typeof it.str !== 'string') continue;
                const trimmed = it.str.trim();
                if (trimmed === '') continue;

                pageCharCount += trimmed.length;
                const tr = Array.isArray(it.transform) && it.transform.length >= 6 ? it.transform : [11, 0, 0, 11, 50, 700];
                const [ta, tb, tcMat, td, tx, ty] = tr.map(Number);

                const bLen = Math.hypot(ta, tb);
                const aLen = Math.hypot(tcMat, td);
                const fontH = Number(it.height) > 0 ? Number(it.height) : aLen > 0 ? aLen : bLen > 0 ? bLen : 11;
                const ux = bLen > 1e-6 ? ta / bLen : 1;
                const uy = bLen > 1e-6 ? tb / bLen : 0;
                const ax = aLen > 1e-6 ? (tcMat / aLen) * fontH : 0;
                const ay = aLen > 1e-6 ? (td / aLen) * fontH : fontH;
                const advW = Math.max(2, Number(it.width) || trimmed.length * fontH * 0.5);

                const conv =
                    typeof vp.convertToViewportPoint === 'function'
                        ? (px, py) => vp.convertToViewportPoint(px, py)
                        : (px, py) => [px, vp.height - py];

                const p0 = conv(tx, ty);
                const p1 = conv(tx + ux * advW, ty + uy * advW);
                const p2 = conv(tx + ax, ty + ay);
                const p3 = conv(tx + ux * advW + ax, ty + uy * advW + ay);

                const left = Math.min(p0[0], p1[0], p2[0], p3[0]);
                const right = Math.max(p0[0], p1[0], p2[0], p3[0]);
                const top = Math.min(p0[1], p1[1], p2[1], p3[1]);
                const bottom = Math.max(p0[1], p1[1], p2[1], p3[1]);

                if (top / Math.max(1, vp.height) > 0.94 && (/\bkode\s*:/i.test(trimmed) || /\bDOC-\d{4}-\d+/i.test(trimmed))) {
                    continue;
                }

                rawRuns.push({
                    str: it.str,
                    left,
                    right,
                    top,
                    bottom,
                    height: Math.max(4, bottom - top),
                    cy: (top + bottom) / 2,
                });
            }

            rawRuns.sort((a, b) => a.cy - b.cy || a.left - b.left);

            const rows = [];
            for (let i = 0; i < rawRuns.length; i++) {
                const r = rawRuns[i];
                let matchedRow = null;
                for (let j = rows.length - 1; j >= 0; j--) {
                    const candRow = rows[j];
                    const tol = Math.max(4, Math.min(r.height, candRow.avgH) * 0.58);
                    if (Math.abs(r.cy - candRow.cy) <= tol) {
                        matchedRow = candRow;
                        break;
                    }
                    if (r.cy - candRow.cy > 20) break;
                }
                if (matchedRow) {
                    const n = matchedRow.runs.length;
                    matchedRow.cy = (matchedRow.cy * n + r.cy) / (n + 1);
                    matchedRow.avgH = (matchedRow.avgH * n + r.height) / (n + 1);
                    matchedRow.runs.push(r);
                } else {
                    rows.push({ cy: r.cy, avgH: r.height, runs: [r] });
                }
            }

            const segments = [];
            for (let rIdx = 0; rIdx < rows.length; rIdx++) {
                const row = rows[rIdx];
                row.runs.sort((a, b) => a.left - b.left);

                const rowSegs = [];
                let cur = null;

                for (let k = 0; k < row.runs.length; k++) {
                    const run = row.runs[k];
                    if (!cur) {
                        cur = { text: run.str, left: run.left, right: run.right, top: run.top, bottom: run.bottom, avgH: run.height, count: 1 };
                        continue;
                    }

                    const gapX = run.left - cur.right;
                    const colSplitGap = Math.max(11, Math.min(cur.avgH * 1.55, vp.width * 0.028));
                    const curTrim = cur.text.trim();
                    const runTrim = run.str.trim();
                    const isOpenParenPair =
                        curTrim.charAt(0) === '(' &&
                        !curTrim.includes(')') &&
                        (/^[._\-…\s]+$/.test(run.str) || runTrim.charAt(0) === ')') &&
                        run.right - cur.left <= vp.width * 0.48;

                    if (gapX > colSplitGap && !isOpenParenPair) {
                        rowSegs.push(cur);
                        cur = { text: run.str, left: run.left, right: run.right, top: run.top, bottom: run.bottom, avgH: run.height, count: 1 };
                    } else {
                        const needsSpace = gapX > cur.avgH * 0.18 && !/\s$/.test(cur.text) && !/^\s/.test(run.str);
                        cur.text += (needsSpace ? ' ' : '') + run.str;
                        cur.left = Math.min(cur.left, run.left);
                        cur.right = Math.max(cur.right, run.right);
                        cur.top = Math.min(cur.top, run.top);
                        cur.bottom = Math.max(cur.bottom, run.bottom);
                        cur.avgH = (cur.avgH * cur.count + run.height) / (cur.count + 1);
                        cur.count++;
                    }
                }
                if (cur) rowSegs.push(cur);

                const rowCharCount = rowSegs.reduce((sum, s) => sum + s.text.trim().length, 0);
                const metaFieldLabelRegex = /^(nama|nip|nim|nidn|nrp|nik|dosen\s+pembimbing|pembimbing\b|penguji\b|koordinator\b|program\s+studi|prodi\b|jurusan\b|judul\b|semester\b|status\b|jabatan\b|instansi\b|perihal\b)/i;

                for (let s = 0; s < rowSegs.length; s++) {
                    const seg = rowSegs[s];
                    const cleanText = seg.text.replace(/\s+/g, ' ').trim();
                    if (cleanText === '') continue;
                    const prevInRow = s > 0 ? rowSegs[s - 1].text.replace(/\s+/g, ' ').trim() : '';
                    const hasLeftLabelColon = s > 0 && (cleanText.charAt(0) === ':' || /:$/.test(prevInRow));
                    const hasLeftMetaFieldLabel =
                        rowSegs.length === 2 && s === 1 && rowSegs[0].left < vp.width * 0.24 && metaFieldLabelRegex.test(prevInRow);

                    segments.push({
                        page: pageNo,
                        text: cleanText,
                        norm: normalizeForMatch(cleanText),
                        digits: cleanText.replace(/\D+/g, ''),
                        left: seg.left,
                        right: seg.right,
                        top: seg.top,
                        bottom: seg.bottom,
                        width: Math.max(1, seg.right - seg.left),
                        height: Math.max(4, seg.bottom - seg.top),
                        centerXFrac: ((seg.left + seg.right) / 2) / Math.max(1, vp.width),
                        topFrac: seg.top / Math.max(1, vp.height),
                        bottomFrac: seg.bottom / Math.max(1, vp.height),
                        widthFrac: Math.max(1, seg.right - seg.left) / Math.max(1, vp.width),
                        colCount: rowSegs.length,
                        rowCharCount,
                        hasLeftLabelColon,
                        hasLeftMetaFieldLabel,
                        vpWidth: vp.width,
                        vpHeight: vp.height,
                    });
                }
            }

            const approvalStageRegex = /\b(mengetahui|menyetujui|mengesahkan|hormat\s+kami|pembimbing|koordinator|kaprodi|ketua|kepala\s+jurusan|kajur|dekan|direktur|pengampu|penguji|penanggung\s+jawab|tertanda)\b/i;
            const nipLineRegex = /\b(nip|nim|nidn|nrp|nik)\b/i;
            const isPlaceholderText = (segObj) =>
                Boolean(segObj) &&
                ((/^\(\s*[._\-…\s]{3,}\s*\)$/.test(segObj.text) && segObj.widthFrac <= 0.58) ||
                    (/^\(\s*\)$/.test(segObj.text) && segObj.widthFrac >= 0.08 && segObj.widthFrac <= 0.58));

            let bodyCharCount = 0;
            for (let i = 0; i < segments.length; i++) {
                const seg = segments[i];
                if (seg.topFrac >= 0.22 && seg.bottomFrac <= 0.94) {
                    bodyCharCount += seg.text.replace(/\s+/g, '').length;
                }
                let nearestAbove = null;
                let nearestBelow = null;
                let hasNipBelow = false;
                let hasStageAbove = false;
                let hasNipOrPlaceholderInBlockBelow = false;

                const segCenterX = (seg.left + seg.right) / 2;
                for (let j = 0; j < segments.length; j++) {
                    if (i === j) continue;
                    const other = segments[j];
                    const rawHorizOverlap = Math.min(seg.right, other.right) - Math.max(seg.left, other.left);
                    const minSegW = Math.max(1, Math.min(seg.width, other.width));
                    const maxSegW = Math.max(1, Math.max(seg.width, other.width));
                    const centerDist = Math.abs(segCenterX - (other.left + other.right) / 2);
                    const sameCol =
                        rawHorizOverlap >= Math.min(12, minSegW * 0.35) || (rawHorizOverlap >= -4 && centerDist <= maxSegW * 0.32);
                    if (!sameCol) continue;

                    if (other.bottom <= seg.top + 3) {
                        if (!nearestAbove || other.bottom > nearestAbove.bottom) {
                            nearestAbove = other;
                        }
                        const distUp = seg.top - other.bottom;
                        if (distUp >= 16 && distUp <= 155 && approvalStageRegex.test(other.text)) {
                            hasStageAbove = true;
                        }
                    } else if (other.top >= seg.bottom - 3) {
                        if (!nearestBelow || other.top < nearestBelow.top) {
                            nearestBelow = other;
                        }
                        const distDown = other.top - seg.bottom;
                        if (distDown >= -2 && distDown <= 30 && (nipLineRegex.test(other.text) || other.digits.length >= 10)) {
                            hasNipBelow = true;
                        }
                        if (distDown >= 18 && distDown <= 150 && (nipLineRegex.test(other.text) || other.digits.length >= 10 || isPlaceholderText(other))) {
                            hasNipOrPlaceholderInBlockBelow = true;
                        }
                    }
                }

                seg.nearestAbove = nearestAbove;
                seg.nearestBelow = nearestBelow;
                seg.emptyGapAbovePt = nearestAbove ? Math.max(0, seg.top - nearestAbove.bottom) : seg.top;
                seg.emptyGapBelowPt = nearestBelow ? Math.max(0, nearestBelow.top - seg.bottom) : vp.height - seg.bottom;
                seg.hasNipBelow = hasNipBelow;
                seg.hasStageAbove = hasStageAbove;
                seg.hasNipOrPlaceholderInBlockBelow = hasNipOrPlaceholderInBlockBelow;
            }

            return { vpWidth: vp.width, vpHeight: vp.height, pageCharCount, bodyCharCount, segments };
        }

        async function scanPdfForSignatureAnchors() {
            if (!pdfDoc) return { candidates: [], totalChars: 0, preferredFallbackPage: totalPages };

            const identity = extractSignerIdentity(anchorContext.signer_name || '', anchorContext.signer_nip || '');
            const stagePatterns = buildStageSearchPatterns(anchorContext.stage || '', anchorContext.position || '');

            const pageOrder = [];
            const seenPages = new Set();
            const pushPage = (p) => {
                if (p >= 1 && p <= totalPages && !seenPages.has(p)) {
                    seenPages.add(p);
                    pageOrder.push(p);
                }
            };

            if (totalPages <= 30) {
                for (let p = totalPages; p >= 1; p--) pushPage(p);
            } else {
                for (let p = totalPages; p >= Math.max(1, totalPages - 14); p--) pushPage(p);
                for (let p = 15; p >= 1; p--) pushPage(p);
            }

            const tier1 = [];
            const tier2 = [];
            const tier3 = [];
            const tier4 = [];
            let totalChars = 0;
            let highestBodyContentPage = 0;
            let highestAnyContentPage = 0;

            for (let idx = 0; idx < pageOrder.length; idx++) {
                const pNo = pageOrder[idx];
                const pageRecencyBonus = Math.max(0, 12 - idx * 2);
                let pageData = null;

                try {
                    const page = await pdfDoc.getPage(pNo);
                    pageData = await extractSegmentsFromPage(page, pNo);
                } catch (_err) {
                    continue;
                }

                totalChars += pageData.pageCharCount;
                if (pageData.bodyCharCount >= 20 && pNo > highestBodyContentPage) {
                    highestBodyContentPage = pNo;
                }
                if (pageData.pageCharCount >= 10 && pNo > highestAnyContentPage) {
                    highestAnyContentPage = pNo;
                }
                const segs = pageData.segments;

                for (let s = 0; s < segs.length; s++) {
                    const seg = segs[s];
                    let nameScore = 0;
                    let matchedKind = '';
                    let matchedLabel = '';
                    let targetSeg = seg;

                    if (identity.cleanNip !== '' && seg.digits.includes(identity.cleanNip) && seg.text.length <= 48) {
                        nameScore = 108;
                        matchedKind = 'nip';
                        matchedLabel = seg.text;
                        if (seg.nearestAbove && seg.top - seg.nearestAbove.bottom <= 28 && seg.nearestAbove.text.length <= 64 && !/^\s*:/.test(seg.nearestAbove.text)) {
                            targetSeg = seg.nearestAbove;
                            matchedKind = 'name';
                            matchedLabel = targetSeg.text;
                        }
                    } else if (seg.text.length <= 68 && seg.widthFrac <= 0.68 && (seg.colCount > 1 || seg.rowCharCount <= 90)) {
                        if (identity.corePhrase.length >= 3 && containsPhraseBounded(seg.norm, identity.corePhrase)) {
                            nameScore = 100;
                            matchedKind = 'name';
                            matchedLabel = seg.text;
                        } else if (identity.significantTokens.length >= 2) {
                            if (identity.significantTokens.every((tk) => containsPhraseBounded(seg.norm, tk))) {
                                nameScore = 92;
                                matchedKind = 'name';
                                matchedLabel = seg.text;
                            } else {
                                const firstInit = identity.coreWords[0] ? identity.coreWords[0].charAt(0) : '';
                                const lastWord = identity.coreWords[identity.coreWords.length - 1] || '';
                                if (firstInit && lastWord.length >= 3 && containsPhraseBounded(seg.norm, `${firstInit} ${lastWord}`)) {
                                    nameScore = 86;
                                    matchedKind = 'name';
                                    matchedLabel = seg.text;
                                }
                            }
                        } else if (identity.coreWords.length >= 2 && identity.coreWords[0].length === 1) {
                            const initChar = identity.coreWords[0];
                            const lastWord = identity.coreWords[identity.coreWords.length - 1] || '';
                            if (lastWord.length >= 3 && new RegExp(`(?:^|\\s)${escapeRegExp(initChar)}[a-z]{2,}\\s+${escapeRegExp(lastWord)}(?:$|\\s)`).test(seg.norm)) {
                                nameScore = 88;
                                matchedKind = 'name';
                                matchedLabel = seg.text;
                            }
                        }
                    }

                    if (nameScore > 0) {
                        let topAnchorSeg = targetSeg;
                        if (topAnchorSeg.nearestAbove && topAnchorSeg.top - topAnchorSeg.nearestAbove.bottom <= 10 && topAnchorSeg.nearestAbove.text.length <= 36 && /^(prof|dr|ir|drs|dra|eng|h|hj)\b/i.test(topAnchorSeg.nearestAbove.text)) {
                            topAnchorSeg = topAnchorSeg.nearestAbove;
                        }

                        const bottomBlockSeg = targetSeg.hasNipBelow && targetSeg.nearestBelow && targetSeg.nearestBelow.top - targetSeg.bottom <= 28 ? targetSeg.nearestBelow : targetSeg;
                        const isTableMetaValue = targetSeg.hasLeftLabelColon || /^\s*:/.test(targetSeg.text) || (targetSeg.hasLeftMetaFieldLabel && topAnchorSeg.emptyGapAbovePt < 22);
                        const hasSignatureSpace = topAnchorSeg.emptyGapAbovePt >= 16 || targetSeg.emptyGapBelowPt >= 28 || (!isTableMetaValue && bottomBlockSeg.emptyGapBelowPt >= 36 && !targetSeg.nearestBelow);

                        if (hasSignatureSpace && (!isTableMetaValue || (targetSeg.emptyGapBelowPt >= 45 && !targetSeg.nearestBelow))) {
                            let score = nameScore + pageRecencyBonus;
                            if (targetSeg.hasNipBelow || seg.digits.length >= 10) score += 45;
                            if (topAnchorSeg.hasStageAbove || targetSeg.hasStageAbove) score += 35;
                            if (topAnchorSeg.emptyGapAbovePt >= 30) score += 32;
                            else if (topAnchorSeg.emptyGapAbovePt < 18 && targetSeg.emptyGapBelowPt < 36) score -= 70;
                            if (topAnchorSeg.topFrac >= 0.35) score += 15;
                            if (isTableMetaValue) score -= 35;

                            if (score >= 65) {
                                const useBelowMode = topAnchorSeg.emptyGapAbovePt < 22 && targetSeg.emptyGapBelowPt >= 28;
                                const upperNeighbor = topAnchorSeg.nearestAbove;
                                const lowerNeighbor = targetSeg.nearestBelow;
                                tier1.push({
                                    page: pNo,
                                    priority: 1,
                                    score,
                                    kind: matchedKind,
                                    label: matchedLabel.replace(/^disahkan\s+oleh\s*:\s*/i, '').trim() || identity.displayLabel,
                                    centerXFrac: targetSeg.centerXFrac,
                                    mode: useBelowMode ? 'below' : 'above',
                                    refTopFrac: topAnchorSeg.topFrac,
                                    refBottomFrac: targetSeg.bottomFrac,
                                    upperLimitFrac: !useBelowMode && upperNeighbor && topAnchorSeg.top - upperNeighbor.bottom <= 160 ? upperNeighbor.bottomFrac : null,
                                    lowerLimitFrac: useBelowMode && lowerNeighbor && lowerNeighbor.top - targetSeg.bottom <= 160 ? lowerNeighbor.topFrac : null,
                                    vpWidth: pageData.vpWidth,
                                    vpHeight: pageData.vpHeight,
                                });
                                continue;
                            }
                        }
                    }

                    if (
                        stagePatterns.length > 0 &&
                        seg.text.length <= 64 &&
                        seg.widthFrac <= 0.65 &&
                        (seg.colCount > 1 || seg.rowCharCount <= 85) &&
                        !seg.hasLeftLabelColon &&
                        !/^\s*:/.test(seg.text) &&
                        !/^\s*(nip|nim|nidn|nrp|nik|nama)\b/i.test(seg.text) &&
                        !(seg.topFrac < 0.18 && /^(jurusan|politeknik|kementerian)\b/i.test(seg.text))
                    ) {
                        const matchedStagePhrase = stagePatterns.find((sp) => containsPhraseBounded(seg.norm, sp)) || '';
                        if (matchedStagePhrase !== '') {
                            let bottomStageSeg = seg;
                            for (let stepDown = 0; stepDown < 2; stepDown++) {
                                const nb = bottomStageSeg.nearestBelow;
                                if (nb && nb.top - bottomStageSeg.bottom <= 10 && nb.text.length <= 48 && nb.digits.length < 8 && !/\b(nip|nim|nidn|nrp|nik)\b/i.test(nb.text) && !/^\(\s*[._\-…\s]*\)$/.test(nb.text) && !/(\[\s*(ttd|tanda\s*tangan)\s*\])/i.test(nb.text)) {
                                    bottomStageSeg = nb;
                                } else {
                                    break;
                                }
                            }
                            if (bottomStageSeg.emptyGapBelowPt >= 18) {
                                let score = 80 + pageRecencyBonus + Math.min(10, Math.floor(matchedStagePhrase.length / 2));
                                if (bottomStageSeg.emptyGapBelowPt >= 26) score += 35;
                                if (bottomStageSeg.hasNipOrPlaceholderInBlockBelow || seg.hasNipOrPlaceholderInBlockBelow) score += 30;
                                if (seg.nearestAbove && seg.top - seg.nearestAbove.bottom <= 28 && /\b(mengetahui|menyetujui|mengesahkan|hormat)\b/i.test(seg.nearestAbove.text)) score += 25;
                                if (seg.topFrac >= 0.30) score += 12;

                                if (score >= 60) {
                                    const afterStage = bottomStageSeg.nearestBelow;
                                    const lowerBound = afterStage && afterStage.top - bottomStageSeg.bottom >= 24 && afterStage.top - bottomStageSeg.bottom <= 160 ? afterStage.topFrac : null;
                                    tier2.push({
                                        page: pNo,
                                        priority: 2,
                                        score,
                                        kind: 'stage',
                                        label: seg.text,
                                        centerXFrac: seg.centerXFrac,
                                        mode: 'below',
                                        refTopFrac: seg.topFrac,
                                        refBottomFrac: bottomStageSeg.bottomFrac,
                                        upperLimitFrac: null,
                                        lowerLimitFrac: lowerBound,
                                        vpWidth: pageData.vpWidth,
                                        vpHeight: pageData.vpHeight,
                                    });
                                    continue;
                                }
                            }
                        }
                    }

                    const isExplicitTag = /(\[\s*(ttd|tanda\s*tangan|sign(?:ature)?)\s*\]|\{\s*ttd\s*\}|<\s*ttd\s*>)/i.test(seg.text);
                    const isParenPlaceholder = !isExplicitTag && seg.widthFrac <= 0.58 && seg.topFrac >= 0.22 && (/^\(\s*[._\-…]{3,}[\s._\-…]*\)$/.test(seg.text) || (/^\(\s*\)$/.test(seg.text) && seg.widthFrac >= 0.08));
                    const compactNoSpace = seg.text.replace(/\s+/g, '');
                    const isLinePlaceholder = !isExplicitTag && !isParenPlaceholder && seg.widthFrac >= 0.08 && seg.widthFrac <= 0.55 && seg.topFrac >= 0.24 && seg.emptyGapAbovePt >= 20 && (/^[.…]{6,}$/.test(compactNoSpace) || /^_{5,}$/.test(compactNoSpace));

                    if (isExplicitTag || isParenPlaceholder || isLinePlaceholder) {
                        let score = (isExplicitTag ? 76 : isParenPlaceholder ? 68 : 62) + pageRecencyBonus;
                        if (seg.emptyGapAbovePt >= 24) score += 18;
                        if (seg.hasNipBelow) score += 20;
                        if (seg.hasStageAbove) score += 20;

                        tier3.push({
                            page: pNo,
                            priority: 3,
                            score,
                            kind: 'placeholder',
                            label: isExplicitTag ? '[TTD]' : 'Garis TTD',
                            centerXFrac: seg.centerXFrac,
                            mode: isExplicitTag ? 'center' : 'above',
                            refTopFrac: seg.topFrac,
                            refBottomFrac: seg.bottomFrac,
                            upperLimitFrac: !isExplicitTag && seg.nearestAbove && seg.top - seg.nearestAbove.bottom <= 160 ? seg.nearestAbove.bottomFrac : null,
                            lowerLimitFrac: null,
                            vpWidth: pageData.vpWidth,
                            vpHeight: pageData.vpHeight,
                        });
                        continue;
                    }

                    // Tier 4: Blok tanda tangan generik (mis. PIHAK PERTAMA/KEDUA, MENGETAHUI, KETUA, dsb.) dengan ruang kosong di bawahnya
                    if (
                        seg.text.length <= 56 &&
                        seg.widthFrac <= 0.55 &&
                        seg.topFrac >= 0.30 &&
                        seg.emptyGapBelowPt >= 24 &&
                        !seg.hasLeftLabelColon &&
                        /\b(pihak\s+(?:pertama|kedua|ketiga|i{1,3})|mengetahui|menyetujui|mengesahkan|hormat\s+kami|penanggung\s*jawab|yang\s+membuat|ketua(?:\s+himpunan|\s+jurusan|\s+panitia)?|koordinator|pembimbing|dekan|direktur|sekretaris|bendahara)\b/i.test(seg.text)
                    ) {
                        const afterLabel = seg.nearestBelow;
                        const lowerBound = afterLabel && afterLabel.top - seg.bottom >= 24 && afterLabel.top - seg.bottom <= 180 ? afterLabel.topFrac : null;
                        let score = 58 + pageRecencyBonus;
                        if (seg.emptyGapBelowPt >= 36) score += 20;
                        if (seg.colCount >= 2) score += 12;
                        if (lowerBound !== null) score += 14;
                        tier4.push({
                            page: pNo,
                            priority: 4,
                            score,
                            kind: 'stage',
                            label: seg.text,
                            centerXFrac: seg.centerXFrac,
                            mode: 'below',
                            refTopFrac: seg.topFrac,
                            refBottomFrac: seg.bottomFrac,
                            upperLimitFrac: null,
                            lowerLimitFrac: lowerBound,
                            vpWidth: pageData.vpWidth,
                            vpHeight: pageData.vpHeight,
                        });
                    }
                }
            }

            const finalizeTierCandidates = (pool) => {
                if (!pool || pool.length === 0) return [];
                for (let i = 0; i < pool.length; i++) {
                    const c = pool[i];
                    const box = computeCandidateBox(c);
                    const candRatio = c.vpWidth > 0 && c.vpHeight > 0 ? c.vpWidth / c.vpHeight : 595 / 842;
                    c.x = box.x;
                    c.y = box.y;
                    c.w = box.w;
                    c.overlapsExisting = overlapsExistingStamp(c.page, box.x, box.y, box.w, box.hFrac, candRatio);
                    if (c.overlapsExisting) c.score -= 120;
                }
                pool.sort((a, b) => {
                    if (a.overlapsExisting !== b.overlapsExisting) return a.overlapsExisting ? 1 : -1;
                    if (b.score !== a.score) return b.score - a.score;
                    return b.page - a.page;
                });
                const deduped = [];
                for (let i = 0; i < pool.length; i++) {
                    const cand = pool[i];
                    if (cand.overlapsExisting) continue;
                    const isDup = deduped.some((existing) => existing.page === cand.page && Math.abs(existing.x - cand.x) < 0.12 && Math.abs(existing.y - cand.y) < 0.10);
                    if (!isDup) deduped.push(cand);
                }
                return deduped;
            };

            let resolved = finalizeTierCandidates(tier1);
            if (resolved.length === 0) resolved = finalizeTierCandidates(tier2);
            if (resolved.length === 0) resolved = finalizeTierCandidates(tier3);
            if (resolved.length === 0) resolved = finalizeTierCandidates(tier4);
            const smartFallbackPage = highestBodyContentPage > 0
                ? highestBodyContentPage
                : (highestAnyContentPage > 0 ? highestAnyContentPage : totalPages);
            return { candidates: resolved, totalChars, preferredFallbackPage: smartFallbackPage };
        }

        function applyCandidateByIndex(idx, animateSnap) {
            if (idx < 0 || idx >= anchorCandidates.length) return;
            const cand = anchorCandidates[idx];
            const box = computeCandidateBox(cand);

            activeCandidateIndex = idx;
            sigPlacement.page = box.page;
            sigPlacement.x = box.x;
            sigPlacement.y = box.y;
            sigPlacement.w = box.w;

            const shortLabel = cand.label.length > 34 ? `${cand.label.slice(0, 32)}…` : cand.label;
            let desc = '';
            if (cand.kind === 'name') {
                desc = `${cand.mode === 'below' ? 'Otomatis di area nama "' : 'Otomatis di atas nama "'}${shortLabel}" (Hal. ${box.page})`;
            } else if (cand.kind === 'nip') {
                desc = `Otomatis terdeteksi dari "${shortLabel}" (Hal. ${box.page})`;
            } else if (cand.kind === 'stage') {
                desc = `Otomatis di bawah jabatan "${shortLabel}" (Hal. ${box.page})`;
            } else {
                desc = `Otomatis pada kolom ${shortLabel} (Hal. ${box.page})`;
            }
            if (anchorCandidates.length > 1) {
                desc += ` | Lokasi ${idx + 1}/${anchorCandidates.length}`;
            }

            updateAutoDetectStatusUI('matched', desc);

            if (currentPage !== box.page) {
                currentPage = box.page;
                updatePdfControls(true);
            } else {
                syncPlacementInputsAndOverlay();
            }

            if (animateSnap) flashAutoSnapHighlight();
        }

        function applyFallbackPlacement() {
            activeCandidateIndex = -1;
            const targetFallbackPage = Math.max(1, Math.min(totalPages, preferredFallbackPage || totalPages));
            const fb = computeSafeFallbackPlacement(targetFallbackPage);
            sigPlacement.page = fb.page;
            sigPlacement.x = fb.x;
            sigPlacement.y = fb.y;
            sigPlacement.w = fb.w;

            const msg =
                fallbackReason === 'scanned_pdf'
                    ? `PDF hasil pindai (tanpa lapisan teks), diletakkan di Hal. ${fb.page}, silakan geser manual`
                    : `Nama/jabatan tidak terdeteksi, diletakkan di kanan bawah Hal. ${fb.page}, silakan sesuaikan`;
            updateAutoDetectStatusUI('fallback', msg);

            if (currentPage !== fb.page) {
                currentPage = fb.page;
                updatePdfControls(true);
            } else {
                syncPlacementInputsAndOverlay();
            }
        }

        function clampPlacement() {
            sigPlacement.page = Math.max(1, Math.min(totalPages, sigPlacement.page));
            if (lockedExistingWidth > 0) {
                sigPlacement.w = lockedExistingWidth;
            } else {
                sigPlacement.w = Math.max(0.06, Math.min(0.65, sigPlacement.w));
            }
            const hFrac = getSignatureHeightFraction();
            sigPlacement.x = Math.max(0, Math.min(Math.max(0, 1 - sigPlacement.w), sigPlacement.x));
            sigPlacement.y = Math.max(0, Math.min(Math.max(0, 1 - hFrac), sigPlacement.y));
        }

        function renderExistingStampsForCurrentPage() {
            if (!existingStampsLayer) return;
            existingStampsLayer.innerHTML = '';
            existingStamps.forEach((st) => {
                if (!st || Number(st.page) !== currentPage || !st.data_uri) return;
                const wrap = document.createElement('div');
                wrap.className = 'signing-sig-readonly-box';
                wrap.style.left = `${(Number(st.x || 0) * 100).toFixed(4)}%`;
                wrap.style.top = `${(Number(st.y || 0) * 100).toFixed(4)}%`;
                wrap.style.width = `${(Number(st.w || 0.24) * 100).toFixed(4)}%`;

                const img = document.createElement('img');
                img.src = String(st.data_uri);
                img.alt = 'TTD Penandatangan Sebelumnya';
                img.className = 'signing-sig-box-img';
                img.draggable = false;
                wrap.appendChild(img);
                existingStampsLayer.appendChild(wrap);
            });
        }

        function syncPlacementInputsAndOverlay() {
            clampPlacement();
            if (sigPageInput) sigPageInput.value = String(sigPlacement.page);
            if (sigXInput) sigXInput.value = sigPlacement.x.toFixed(6);
            if (sigYInput) sigYInput.value = sigPlacement.y.toFixed(6);
            if (sigWInput) sigWInput.value = sigPlacement.w.toFixed(6);

            if (sigPlacementPageBadge) {
                sigPlacementPageBadge.textContent = `Posisi: Halaman ${sigPlacement.page}`;
            }
            if (btnPlaceSigHere && btnPlaceSigHereNum) {
                btnPlaceSigHereNum.textContent = String(currentPage);
                btnPlaceSigHere.classList.toggle('d-none', sigPlacement.page === currentPage);
            }

            if (draggableSigBox) {
                const onCurrentPage = sigPlacement.page === currentPage;
                draggableSigBox.classList.toggle('d-none', !onCurrentPage);
                if (onCurrentPage) {
                    draggableSigBox.style.left = `${(sigPlacement.x * 100).toFixed(4)}%`;
                    draggableSigBox.style.top = `${(sigPlacement.y * 100).toFixed(4)}%`;
                    draggableSigBox.style.width = `${(sigPlacement.w * 100).toFixed(4)}%`;
                }
            }

            renderExistingStampsForCurrentPage();
        }

        async function renderPdfPage(pageNumber) {
            if (!pdfDoc || !signingPdfCanvas) return;
            const ctx = typeof signingPdfCanvas.getContext === 'function' ? signingPdfCanvas.getContext('2d') : null;
            if (!ctx) return;

            if (renderTask && typeof renderTask.cancel === 'function') {
                try { renderTask.cancel(); } catch (_err) {}
            }

            try {
                const page = await pdfDoc.getPage(pageNumber);
                const zoomPct = zoomLevels[zoomIndex] || 100;
                const desiredWidthPx = Math.round(531 * (zoomPct / 100));
                const viewportCapPx =
                    zoomPct <= 100 && pdfCanvasViewport && pdfCanvasViewport.clientWidth > 80
                        ? Math.max(80, pdfCanvasViewport.clientWidth - 8)
                        : desiredWidthPx;
                const frameWidthPx = Math.min(desiredWidthPx, viewportCapPx);
                const baseVp = page.getViewport({ scale: 1 });
                const cssScale = frameWidthPx / Math.max(1, baseVp.width);
                const dpr = Math.min(2.5, Math.max(1, window.devicePixelRatio || 1));

                const cssVp = page.getViewport({ scale: cssScale });
                const renderVp = page.getViewport({ scale: cssScale * dpr });

                signingPdfCanvas.width = Math.ceil(renderVp.width);
                signingPdfCanvas.height = Math.ceil(renderVp.height);
                signingPdfCanvas.style.width = `${Math.round(cssVp.width)}px`;
                signingPdfCanvas.style.height = `${Math.round(cssVp.height)}px`;

                if (pdfPageStage) {
                    pdfPageStage.style.minHeight = '0px';
                    pdfPageStage.style.width = `${Math.round(cssVp.width)}px`;
                    pdfPageStage.style.height = `${Math.round(cssVp.height)}px`;
                }

                ctx.fillStyle = '#FFFFFF';
                ctx.fillRect(0, 0, signingPdfCanvas.width, signingPdfCanvas.height);

                renderTask = page.render({ canvasContext: ctx, viewport: renderVp });
                await renderTask.promise;
                renderTask = null;

                if (pdfRenderStatus) {
                    pdfRenderStatus.classList.add('d-none');
                }
                syncPlacementInputsAndOverlay();
            } catch (err) {
                if (err && err.name === 'RenderingCancelledException') return;
                if (pdfRenderStatus) {
                    pdfRenderStatus.classList.remove('d-none');
                    pdfRenderStatus.innerHTML = '<i class="fa-solid fa-circle-exclamation" aria-hidden="true"></i><span>Gagal menampilkan halaman PDF.</span>';
                }
            }
        }

        function updatePdfControls(rerenderPdf = true) {
            if (pdfCurrentPageNum) pdfCurrentPageNum.textContent = String(currentPage);
            if (pdfTotalPageNum) pdfTotalPageNum.textContent = String(totalPages);
            if (btnPdfPrevPage) btnPdfPrevPage.disabled = currentPage <= 1;
            if (btnPdfNextPage) btnPdfNextPage.disabled = currentPage >= totalPages;

            const zoomPct = zoomLevels[zoomIndex] || 100;
            if (pdfViewerZoomLabel) pdfViewerZoomLabel.textContent = `SKALA ${zoomPct}%`;
            if (btnPdfZoomOut) btnPdfZoomOut.disabled = zoomIndex <= 0;
            if (btnPdfZoomIn) btnPdfZoomIn.disabled = zoomIndex >= zoomLevels.length - 1;
            if (pdfSheetFrame) {
                pdfSheetFrame.style.width = `${Math.round(531 * (zoomPct / 100))}px`;
                pdfSheetFrame.style.maxWidth = zoomPct > 100 ? 'none' : '100%';
            }
            syncPlacementInputsAndOverlay();
            if (rerenderPdf && pdfDoc) renderPdfPage(currentPage);
        }

        (async function initPdfViewer() {
            syncPlacementInputsAndOverlay();
            const pdfUrl = pdfSheetFrame ? pdfSheetFrame.getAttribute('data-pdf-url') || '' : '';
            if (typeof pdfjsLib === 'undefined' || !pdfUrl) {
                if (pdfRenderStatus) pdfRenderStatus.classList.add('d-none');
                if (canPlaceSignature) updateAutoDetectStatusUI('manual', 'Geser kotak TTD secara bebas ke posisi tanda tangan');
                return;
            }

            try {
                pdfjsLib.GlobalWorkerOptions.workerSrc = '/assets/vendor/pdfjs/pdf.worker.min.js';
                const loadingTask = pdfjsLib.getDocument({ url: pdfUrl, withCredentials: true, isEvalSupported: false });
                pdfDoc = await loadingTask.promise;
                totalPages = Math.max(1, pdfDoc.numPages || 1);

                if (!canPlaceSignature) {
                    currentPage = totalPages;
                    sigPlacement.page = totalPages;
                    updatePdfControls(true);
                    return;
                }

                isScanningAnchors = true;
                updateAutoDetectStatusUI('scanning', 'Mendeteksi posisi tanda tangan otomatis…');

                const scanResult = await scanPdfForSignatureAnchors();
                isScanningAnchors = false;
                anchorCandidates = scanResult.candidates;
                preferredFallbackPage = scanResult.preferredFallbackPage || totalPages;
                fallbackReason = scanResult.totalChars < 10 ? 'scanned_pdf' : 'no_match';

                if (!hasManualInteraction) {
                    if (anchorCandidates.length > 0) {
                        currentPage = anchorCandidates[0].page;
                        applyCandidateByIndex(0, true);
                    } else {
                        currentPage = preferredFallbackPage;
                        applyFallbackPlacement();
                    }
                } else {
                    syncAutoDetectButtonLabel();
                }

                updatePdfControls(true);
            } catch (_err) {
                isScanningAnchors = false;
                if (canPlaceSignature) updateAutoDetectStatusUI('fallback', 'Pratinjau PDF gagal dimuat, posisi bawaan aktif');
                if (pdfRenderStatus) {
                    pdfRenderStatus.classList.remove('d-none');
                    pdfRenderStatus.innerHTML = '<i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i><span>Pratinjau PDF asli tidak dapat dimuat.</span>';
                }
            }
        })();

        if (draggableSigImg) {
            const detailVisualMode = document.getElementById('detailVisualMode');
            const viewerDocId = pdfSheetFrame ? (pdfSheetFrame.getAttribute('data-doc-id') || '') : '';
            const initialSigSrc = draggableSigImg.getAttribute('src') || '';

            const syncVisualModePreview = () => {
                if (!detailVisualMode || !viewerDocId) return;
                const mode = detailVisualMode.value || 'qr_and_signature';
                if (mode === 'signature_only') {
                    if (initialSigSrc) draggableSigImg.src = initialSigSrc;
                } else {
                    draggableSigImg.src = `/pengesahan/qr-preview?id=${encodeURIComponent(viewerDocId)}&mode=${encodeURIComponent(mode)}`;
                }
            };

            if (detailVisualMode && viewerDocId) {
                detailVisualMode.addEventListener('change', syncVisualModePreview);
                syncVisualModePreview();
            }

            draggableSigImg.addEventListener('load', () => {
                if (!hasManualInteraction) {
                    if (activeCandidateIndex >= 0 && activeCandidateIndex < anchorCandidates.length) {
                        const refined = computeCandidateBox(anchorCandidates[activeCandidateIndex]);
                        sigPlacement.x = refined.x;
                        sigPlacement.y = refined.y;
                        sigPlacement.w = refined.w;
                    } else if (!isScanningAnchors) {
                        sigPlacement.w = getNaturalSignatureWidthFrac();
                    }
                }
                syncPlacementInputsAndOverlay();
            });
        }

        if (draggableSigBox && pdfPageStage) {
            let activeAction = null;
            let startPointerX = 0;
            let startPointerY = 0;
            let startSigX = 0;
            let startSigY = 0;
            let startSigW = 0;

            draggableSigBox.addEventListener('pointerdown', (e) => {
                if (e.button !== 0 && e.pointerType === 'mouse') return;
                e.preventDefault();
                e.stopPropagation();

                const isResize = lockedExistingWidth <= 0 && sigResizeHandle && (e.target === sigResizeHandle || sigResizeHandle.contains(e.target));
                activeAction = isResize ? 'resize' : 'drag';
                startPointerX = e.clientX;
                startPointerY = e.clientY;
                startSigX = sigPlacement.x;
                startSigY = sigPlacement.y;
                startSigW = sigPlacement.w;
                sigPlacement.page = currentPage;
                hasManualInteraction = true;

                draggableSigBox.classList.remove('is-auto-snapped');
                draggableSigBox.classList.add('is-dragging');
                if (typeof draggableSigBox.setPointerCapture === 'function') {
                    try { draggableSigBox.setPointerCapture(e.pointerId); } catch (_err) {}
                }
            });

            draggableSigBox.addEventListener('pointermove', (e) => {
                if (!activeAction) return;
                const stageRect = pdfPageStage.getBoundingClientRect();
                const stageW = Math.max(1, stageRect.width || pdfPageStage.clientWidth);
                const stageH = Math.max(1, stageRect.height || pdfPageStage.clientHeight);
                const dxFrac = (e.clientX - startPointerX) / stageW;
                const dyFrac = (e.clientY - startPointerY) / stageH;

                if (activeAction === 'drag') {
                    sigPlacement.x = startSigX + dxFrac;
                    sigPlacement.y = startSigY + dyFrac;
                } else if (activeAction === 'resize') {
                    sigPlacement.w = startSigW + dxFrac;
                }
                markManualAdjustment();
                syncPlacementInputsAndOverlay();
            });

            const endPointerAction = (e) => {
                if (!activeAction) return;
                activeAction = null;
                draggableSigBox.classList.remove('is-dragging');
                if (typeof draggableSigBox.releasePointerCapture === 'function') {
                    try { draggableSigBox.releasePointerCapture(e.pointerId); } catch (_err) {}
                }
            };

            draggableSigBox.addEventListener('pointerup', endPointerAction);
            draggableSigBox.addEventListener('pointercancel', endPointerAction);

            draggableSigBox.addEventListener('keydown', (e) => {
                const step = e.shiftKey ? 0.05 : 0.015;
                if (e.key === 'ArrowLeft') { e.preventDefault(); sigPlacement.x -= step; markManualAdjustment(); syncPlacementInputsAndOverlay(); }
                else if (e.key === 'ArrowRight') { e.preventDefault(); sigPlacement.x += step; markManualAdjustment(); syncPlacementInputsAndOverlay(); }
                else if (e.key === 'ArrowUp') { e.preventDefault(); sigPlacement.y -= step; markManualAdjustment(); syncPlacementInputsAndOverlay(); }
                else if (e.key === 'ArrowDown') { e.preventDefault(); sigPlacement.y += step; markManualAdjustment(); syncPlacementInputsAndOverlay(); }
                else if (lockedExistingWidth <= 0 && (e.key === ']' || e.key === '+')) { e.preventDefault(); sigPlacement.w += 0.03; markManualAdjustment(); syncPlacementInputsAndOverlay(); }
                else if (lockedExistingWidth <= 0 && (e.key === '[' || e.key === '-')) { e.preventDefault(); sigPlacement.w -= 0.03; markManualAdjustment(); syncPlacementInputsAndOverlay(); }
            });
        }

        if (btnAutoDetectSig) {
            btnAutoDetectSig.addEventListener('click', () => {
                if (isScanningAnchors) return;
                hasManualInteraction = false;
                if (anchorCandidates.length > 0) {
                    const nextIdx = activeCandidateIndex >= 0 ? (activeCandidateIndex + 1) % anchorCandidates.length : 0;
                    applyCandidateByIndex(nextIdx, true);
                } else {
                    applyFallbackPlacement();
                    flashAutoSnapHighlight();
                }
            });
        }

        if (btnPlaceSigHere) {
            btnPlaceSigHere.addEventListener('click', () => {
                sigPlacement.page = currentPage;
                markManualAdjustment(`TTD dipindahkan ke Halaman ${currentPage}`);
                syncPlacementInputsAndOverlay();
            });
        }

        if (btnResetSigPos) {
            btnResetSigPos.addEventListener('click', () => {
                const resetSlot = computeSafeFallbackPlacement(currentPage);
                sigPlacement.page = currentPage;
                sigPlacement.x = resetSlot.x;
                sigPlacement.y = resetSlot.y;
                sigPlacement.w = resetSlot.w;
                markManualAdjustment(`Posisi diatur ulang ke kanan bawah Halaman ${currentPage}`);
                syncPlacementInputsAndOverlay();
            });
        }

        if (btnPdfPrevPage) {
            btnPdfPrevPage.addEventListener('click', () => {
                if (currentPage > 1) { currentPage--; updatePdfControls(true); }
            });
        }
        if (btnPdfNextPage) {
            btnPdfNextPage.addEventListener('click', () => {
                if (currentPage < totalPages) { currentPage++; updatePdfControls(true); }
            });
        }
        if (btnPdfZoomOut) {
            btnPdfZoomOut.addEventListener('click', () => {
                if (zoomIndex > 0) { zoomIndex--; updatePdfControls(true); }
            });
        }
        if (btnPdfZoomIn) {
            btnPdfZoomIn.addEventListener('click', () => {
                if (zoomIndex < zoomLevels.length - 1) { zoomIndex++; updatePdfControls(true); }
            });
        }

        if (pdfCanvasViewport) {
            pdfCanvasViewport.addEventListener('keydown', (e) => {
                if (e.target === draggableSigBox) return;
                if (e.key === 'ArrowRight' || e.key === 'PageDown') {
                    if (currentPage < totalPages) { e.preventDefault(); currentPage++; updatePdfControls(true); }
                } else if (e.key === 'ArrowLeft' || e.key === 'PageUp') {
                    if (currentPage > 1) { e.preventDefault(); currentPage--; updatePdfControls(true); }
                } else if (e.key === '+' || e.key === '=') {
                    if (zoomIndex < zoomLevels.length - 1) { e.preventDefault(); zoomIndex++; updatePdfControls(true); }
                } else if (e.key === '-') {
                    if (zoomIndex > 0) { e.preventDefault(); zoomIndex--; updatePdfControls(true); }
                }
            });
        }
    }

    document.addEventListener('DOMContentLoaded', () => {
        initAntreanPage();
        initSigningDetailPage();
    });
})();
