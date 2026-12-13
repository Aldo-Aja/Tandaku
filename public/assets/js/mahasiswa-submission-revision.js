/**
 * Tandaku — Interaksi Meminta Dokumen, Template Dokumen (+ Modal Auto-fill), dan Catatan Revisi.
 */
(function () {
    'use strict';

    function showFieldError(errorEl, targetEl, message) {
        if (errorEl) {
            errorEl.textContent = message;
            errorEl.classList.remove('d-none');
        }
        if (targetEl) {
            targetEl.setAttribute('aria-invalid', 'true');
            targetEl.classList.add('is-invalid-field');
        }
    }

    function clearFieldError(errorEl, targetEl) {
        if (errorEl) {
            errorEl.textContent = '';
            errorEl.classList.add('d-none');
        }
        if (targetEl) {
            targetEl.removeAttribute('aria-invalid');
            targetEl.classList.remove('is-invalid-field');
        }
    }

    function formatSizeLabel(bytes) {
        if (bytes >= 1048576) {
            return `${(bytes / 1048576).toFixed(2)} MB`;
        }
        return `${Math.max(1, Math.round(bytes / 1024))} KB`;
    }

    function syncInputFiles(fileInput, file) {
        if (!fileInput || typeof DataTransfer === 'undefined') {
            return;
        }
        const dt = new DataTransfer();
        dt.items.add(file);
        fileInput.files = dt.files;
    }

    async function isPdfHeaderValid(file) {
        if (!file || typeof file.slice !== 'function') {
            return true;
        }
        try {
            const chunk = file.slice(0, 5);
            const buffer = await chunk.arrayBuffer();
            const bytes = new Uint8Array(buffer);
            // Magic bytes %PDF-
            return (
                bytes.length === 5 &&
                bytes[0] === 0x25 &&
                bytes[1] === 0x50 &&
                bytes[2] === 0x44 &&
                bytes[3] === 0x46 &&
                bytes[4] === 0x2d
            );
        } catch (_err) {
            return true;
        }
    }

    function formatEstimateDuration(hours) {
        const safeHours = Math.max(0, Number(hours) || 0);
        if (safeHours < 1) {
            return '± < 1 Jam';
        }
        if (safeHours < 24) {
            const rounded = Math.min(23, Math.max(1, Math.round(safeHours)));
            return `± ${rounded} Jam`;
        }
        const days = safeHours / 24;
        return `± ${days.toFixed(1).replace('.', ',')} Hari`;
    }

    function setButtonLoading(btn, loadingText, defaultText) {
        if (!btn) {
            return;
        }
        const textEl = btn.querySelector('.btn-submit-text, .btn-revision-kirim-text');
        const spinnerEl = btn.querySelector('.btn-submit-spinner, .btn-revision-spinner');
        const iconEl = btn.querySelector('.btn-submit-icon, .revision-kirim-svg');
        const isLoading = Boolean(loadingText);

        if (textEl) {
            textEl.textContent = isLoading ? loadingText : defaultText;
        }
        if (spinnerEl) {
            spinnerEl.classList.toggle('d-none', !isLoading);
        }
        if (iconEl) {
            iconEl.classList.toggle('d-none', isLoading);
        }
        btn.disabled = isLoading;
    }

    /* =========================================================================
       1. Halaman Meminta Dokumen (/minta)
       ========================================================================= */
    function initSubmissionPage() {
        const form = document.getElementById('submissionForm');
        if (!form || form.dataset.bound === '1') {
            return;
        }
        form.dataset.bound = '1';

        const MAX_FILE_BYTES = Number(form.dataset.maxBytes || 2097152);
        const MAX_FILE_LABEL = form.dataset.maxLabel || '2 MB';
        const MAX_SIGNERS = Math.max(1, Math.min(4, Number(form.dataset.maxSigners || 4)));
        const stepLabels = ['Urutan Pertama', 'Urutan Kedua', 'Urutan Ketiga', 'Urutan Keempat'];

        const titleInput = document.getElementById('docTitle');
        const titleError = document.getElementById('docTitleError');
        const titleCounter = document.getElementById('docTitleCounter');

        function syncTitleCounter() {
            if (!titleInput) return;
            const len = titleInput.value.trim().length;
            if (titleCounter) {
                titleCounter.textContent = `${len}/200 karakter`;
                titleCounter.classList.toggle('text-danger', len > 200);
                titleCounter.classList.toggle('text-muted', len <= 200);
            }
            if (len > 200) {
                showFieldError(titleError, titleInput, `Judul dokumen maksimal 200 karakter (saat ini ${len} karakter).`);
            } else if (len > 0) {
                clearFieldError(titleError, titleInput);
            }
        }

        if (titleInput) {
            titleInput.addEventListener('input', syncTitleCounter);
            syncTitleCounter();
        }
        const fileInput = document.getElementById('documentFileInput');
        const emptyDropzone = document.getElementById('emptyDropzoneContainer');
        const reviewContainer = document.getElementById('reviewContainer');
        const btnChangeFile = document.getElementById('btnChangeFile');
        const btnRemoveFile = document.getElementById('btnRemoveFile');
        const btnOpenNewTab = document.getElementById('btnOpenNewTab');
        const reviewFileName = document.getElementById('reviewFileName');
        const reviewFileSize = document.getElementById('reviewFileSize');
        const pdfReviewIframe = document.getElementById('pdfReviewIframe');
        const fileUploadError = document.getElementById('fileUploadError');

        const signerStepsContainer = document.getElementById('signerStepsContainer');
        const signerStepTemplate = document.getElementById('signerStepTemplate');
        const signerError = document.getElementById('signerError');
        const btnAddSigner = document.getElementById('btnAddSigner');
        const maxSignerNotice = document.getElementById('maxSignerNotice');
        const flowModeSelect = document.getElementById('docFlowMode');
        const totalEstimateValue = document.getElementById('signerTotalEstimateValue');
        const totalEstimateModePill = document.getElementById('signerTotalEstimateModePill');
        const totalEstimateNote = document.getElementById('signerTotalEstimateNote');
        const btnSubmitForm = document.getElementById('btnSubmitForm');

        let currentBlobUrl = null;
        let fileReadToken = 0;

        function resetUploadState(focusDropzone = false) {
            fileReadToken += 1;
            if (currentBlobUrl) {
                URL.revokeObjectURL(currentBlobUrl);
                currentBlobUrl = null;
            }
            if (fileInput) {
                fileInput.value = '';
            }
            if (pdfReviewIframe) {
                pdfReviewIframe.src = 'about:blank';
            }
            if (reviewContainer) {
                reviewContainer.classList.add('d-none');
            }
            if (emptyDropzone) {
                emptyDropzone.classList.remove('d-none');
                if (focusDropzone) {
                    emptyDropzone.focus();
                }
            }
        }

        async function handleSelectedFile(file, fromDrop = false) {
            if (!file) {
                return;
            }
            clearFieldError(fileUploadError, emptyDropzone);

            const lowerName = (file.name || '').toLowerCase();
            const isPdfType = file.type === 'application/pdf' || lowerName.endsWith('.pdf');
            if (!isPdfType) {
                resetUploadState();
                showFieldError(fileUploadError, emptyDropzone, 'Harap unggah berkas berformat PDF yang valid.');
                return;
            }

            if (file.size <= 0) {
                resetUploadState();
                showFieldError(fileUploadError, emptyDropzone, 'Berkas PDF tidak boleh kosong.');
                return;
            }

            if (file.size > MAX_FILE_BYTES) {
                resetUploadState();
                showFieldError(fileUploadError, emptyDropzone, `Ukuran berkas melebihi batas maksimum ${MAX_FILE_LABEL}.`);
                return;
            }

            const token = ++fileReadToken;
            const validMagic = await isPdfHeaderValid(file);
            if (token !== fileReadToken) {
                return;
            }
            if (!validMagic) {
                resetUploadState();
                showFieldError(fileUploadError, emptyDropzone, 'Isi berkas bukan PDF yang valid (%PDF- tidak ditemukan).');
                return;
            }

            if (fromDrop) {
                syncInputFiles(fileInput, file);
            }

            if (currentBlobUrl) {
                URL.revokeObjectURL(currentBlobUrl);
            }

            currentBlobUrl = URL.createObjectURL(file);
            if (pdfReviewIframe) {
                pdfReviewIframe.src = `${currentBlobUrl}#toolbar=1&navpanes=0&scrollbar=1`;
            }
            if (reviewFileName) {
                reviewFileName.textContent = file.name;
            }
            if (reviewFileSize) {
                reviewFileSize.textContent = `(${formatSizeLabel(file.size)})`;
            }

            if (emptyDropzone) {
                emptyDropzone.classList.add('d-none');
            }
            if (reviewContainer) {
                reviewContainer.classList.remove('d-none');
            }
        }

        if (emptyDropzone && fileInput) {
            emptyDropzone.addEventListener('click', () => fileInput.click());
            emptyDropzone.addEventListener('keydown', (e) => {
                if (e.key === 'Enter' || e.key === ' ') {
                    e.preventDefault();
                    fileInput.click();
                }
            });
            emptyDropzone.addEventListener('dragover', (e) => {
                e.preventDefault();
                emptyDropzone.classList.add('drag-active');
            });
            emptyDropzone.addEventListener('dragleave', (e) => {
                if (!e.relatedTarget || !emptyDropzone.contains(e.relatedTarget)) {
                    emptyDropzone.classList.remove('drag-active');
                }
            });
            emptyDropzone.addEventListener('drop', (e) => {
                e.preventDefault();
                emptyDropzone.classList.remove('drag-active');
                if (e.dataTransfer && e.dataTransfer.files && e.dataTransfer.files[0]) {
                    handleSelectedFile(e.dataTransfer.files[0], true);
                }
            });
        }

        if (btnChangeFile && fileInput) {
            btnChangeFile.addEventListener('click', () => fileInput.click());
        }

        if (btnRemoveFile) {
            btnRemoveFile.addEventListener('click', () => {
                clearFieldError(fileUploadError, emptyDropzone);
                resetUploadState(true);
            });
        }

        if (btnOpenNewTab) {
            btnOpenNewTab.addEventListener('click', () => {
                if (currentBlobUrl) {
                    window.open(currentBlobUrl, '_blank', 'noopener,noreferrer');
                }
            });
        }

        if (fileInput) {
            fileInput.addEventListener('change', () => {
                if (fileInput.files && fileInput.files[0]) {
                    handleSelectedFile(fileInput.files[0], false);
                }
            });
        }

        if (titleInput) {
            titleInput.addEventListener('input', () => {
                if (titleInput.value.trim() !== '' && titleInput.value.trim().length <= 200) {
                    clearFieldError(titleError, titleInput);
                }
            });
        }

        const signerComboboxControllers = new WeakMap();

        function scoreSignerQueryMatch(optEl, rawQuery) {
            const q = String(rawQuery || '').trim().toLowerCase();
            if (q === '') {
                return 0;
            }
            const fullText = (optEl.textContent || '').trim().toLowerCase();
            const rawName = (optEl.dataset.signerName || fullText.split(' (')[0] || '').trim().toLowerCase();
            const rawRole = (optEl.dataset.signerRole || '').trim().toLowerCase();

            const nameIdx = rawName.indexOf(q);
            if (nameIdx !== -1) {
                if (nameIdx === 0) {
                    return 0;
                }
                const prevCh = rawName.charAt(nameIdx - 1);
                if (/[\s.,-]/.test(prevCh)) {
                    return 100 + nameIdx;
                }
                return 500 + nameIdx;
            }
            const roleIdx = rawRole.indexOf(q);
            if (roleIdx !== -1) {
                return 1000 + roleIdx;
            }
            const fullIdx = fullText.indexOf(q);
            return fullIdx !== -1 ? 1500 + fullIdx : -1;
        }

        function ensureSignerCombobox(stepEl) {
            const wrapper = stepEl.querySelector('.signer-select-wrapper');
            const selectEl = stepEl.querySelector('.signer-dropdown-select');
            if (!wrapper || !selectEl) {
                return null;
            }
            const existing = signerComboboxControllers.get(stepEl);
            if (existing) {
                return existing;
            }

            wrapper.classList.add('is-combobox-ready');
            selectEl.tabIndex = -1;
            selectEl.setAttribute('aria-hidden', 'true');

            const triggerBtn = document.createElement('button');
            triggerBtn.type = 'button';
            triggerBtn.className = 'signer-combobox-trigger';
            triggerBtn.setAttribute('aria-haspopup', 'listbox');
            triggerBtn.setAttribute('aria-expanded', 'false');
            const triggerTextSpan = document.createElement('span');
            triggerTextSpan.className = 'signer-combobox-trigger-text';
            triggerBtn.appendChild(triggerTextSpan);

            const searchInput = document.createElement('input');
            searchInput.type = 'text';
            searchInput.className = 'signer-combobox-input d-none';
            searchInput.placeholder = 'Ketik nama dosen...';
            searchInput.autocomplete = 'off';
            searchInput.setAttribute('aria-label', 'Cari nama dosen penandatangan');

            const menuEl = document.createElement('div');
            menuEl.className = 'signer-combobox-menu d-none';
            menuEl.setAttribute('role', 'listbox');

            const chevronEl = wrapper.querySelector('.signer-select-chevron');
            if (chevronEl) {
                wrapper.insertBefore(triggerBtn, chevronEl);
                wrapper.insertBefore(searchInput, chevronEl);
            } else {
                wrapper.appendChild(triggerBtn);
                wrapper.appendChild(searchInput);
            }
            wrapper.appendChild(menuEl);

            let isOpen = false;
            let highlightIdx = -1;

            function getChosenByOtherSteps() {
                const map = new Map();
                if (!signerStepsContainer) {
                    return map;
                }
                const allSteps = Array.from(signerStepsContainer.querySelectorAll('.signer-step-item'));
                allSteps.forEach((otherStep, otherIdx) => {
                    if (otherStep === stepEl) {
                        return;
                    }
                    const otherSel = otherStep.querySelector('.signer-dropdown-select');
                    if (otherSel && otherSel.value !== '') {
                        map.set(otherSel.value, otherIdx + 1);
                    }
                });
                return map;
            }

            function syncDisplay() {
                const selectedOpt = selectEl.selectedIndex >= 0 ? selectEl.options[selectEl.selectedIndex] : null;
                const hasVal = selectEl.value !== '' && selectedOpt;
                triggerTextSpan.textContent = hasVal
                    ? selectedOpt.textContent.trim()
                    : 'Pilih dosen untuk ditanda tangani';
                triggerBtn.classList.toggle('is-placeholder', !hasVal);
                triggerBtn.classList.toggle('is-invalid-field', selectEl.classList.contains('is-invalid-field'));
                if (isOpen) {
                    renderMenu(searchInput.value);
                }
            }

            function renderMenu(query) {
                menuEl.textContent = '';
                const chosenMap = getChosenByOtherSteps();
                const ownVal = selectEl.value;
                const realOptions = Array.from(selectEl.options)
                    .map((opt, idx) => ({ opt, idx }))
                    .filter((item) => item.opt.value !== '');

                const matched = [];
                realOptions.forEach((item) => {
                    const score = scoreSignerQueryMatch(item.opt, query);
                    if (score >= 0) {
                        matched.push({ opt: item.opt, idx: item.idx, score });
                    }
                });

                if (String(query || '').trim() !== '') {
                    matched.sort((a, b) => (a.score - b.score) || (a.idx - b.idx));
                }

                if (matched.length === 0) {
                    const emptyEl = document.createElement('div');
                    emptyEl.className = 'signer-combobox-empty';
                    emptyEl.textContent = 'Dosen tidak ditemukan.';
                    menuEl.appendChild(emptyEl);
                    highlightIdx = -1;
                    return;
                }

                const optionBtns = [];
                matched.forEach((entry) => {
                    const optVal = entry.opt.value;
                    const isCurrent = optVal === ownVal;
                    const takenStepNum = chosenMap.get(optVal);
                    const isTaken = Boolean(takenStepNum) && !isCurrent;

                    const btn = document.createElement('button');
                    btn.type = 'button';
                    btn.className = 'signer-combobox-option';
                    btn.setAttribute('role', 'option');
                    btn.setAttribute('aria-selected', isCurrent ? 'true' : 'false');
                    btn.dataset.value = optVal;
                    if (isCurrent) {
                        btn.classList.add('is-current');
                    }
                    if (isTaken) {
                        btn.classList.add('is-taken');
                        btn.disabled = true;
                        btn.setAttribute('aria-disabled', 'true');
                    }

                    const mainSpan = document.createElement('span');
                    mainSpan.className = 'signer-option-main';
                    mainSpan.textContent = entry.opt.textContent.trim();
                    btn.appendChild(mainSpan);

                    if (isCurrent) {
                        const stSpan = document.createElement('span');
                        stSpan.className = 'signer-option-status';
                        stSpan.textContent = 'Dipilih';
                        btn.appendChild(stSpan);
                    } else if (isTaken) {
                        const stSpan = document.createElement('span');
                        stSpan.className = 'signer-option-status';
                        stSpan.textContent = `Urutan ${takenStepNum}`;
                        btn.appendChild(stSpan);
                    }

                    btn.addEventListener('mousedown', (ev) => {
                        ev.preventDefault();
                    });
                    btn.addEventListener('click', () => {
                        if (isTaken) {
                            return;
                        }
                        selectEl.value = optVal;
                        closeSearch(true);
                        selectEl.dispatchEvent(new Event('change', { bubbles: true }));
                    });

                    menuEl.appendChild(btn);
                    if (!isTaken) {
                        optionBtns.push(btn);
                    }
                });

                highlightIdx = optionBtns.length > 0 ? 0 : -1;
                if (highlightIdx === 0 && optionBtns[0]) {
                    optionBtns[0].classList.add('is-highlighted');
                }
            }

            function openSearch(initialText) {
                if (signerStepsContainer) {
                    signerStepsContainer.querySelectorAll('.signer-step-item').forEach((otherStep) => {
                        if (otherStep !== stepEl) {
                            const ctrl = signerComboboxControllers.get(otherStep);
                            if (ctrl) {
                                ctrl.close(false);
                            }
                        }
                    });
                }
                isOpen = true;
                stepEl.classList.add('is-combobox-open');
                triggerBtn.classList.add('d-none');
                triggerBtn.setAttribute('aria-expanded', 'true');
                searchInput.classList.remove('d-none');
                searchInput.value = typeof initialText === 'string' ? initialText : '';
                menuEl.classList.remove('d-none');
                renderMenu(searchInput.value);
                searchInput.focus();
            }

            function closeSearch(restoreFocusToTrigger) {
                if (!isOpen) {
                    return;
                }
                isOpen = false;
                stepEl.classList.remove('is-combobox-open');
                searchInput.classList.add('d-none');
                searchInput.value = '';
                menuEl.classList.add('d-none');
                triggerBtn.classList.remove('d-none');
                triggerBtn.setAttribute('aria-expanded', 'false');
                syncDisplay();
                if (restoreFocusToTrigger) {
                    triggerBtn.focus();
                }
            }

            triggerBtn.addEventListener('click', () => {
                openSearch('');
            });

            triggerBtn.addEventListener('keydown', (e) => {
                if (e.key === 'ArrowDown' || e.key === 'Enter' || e.key === ' ') {
                    e.preventDefault();
                    openSearch('');
                } else if (e.key.length === 1 && !e.ctrlKey && !e.metaKey && !e.altKey) {
                    e.preventDefault();
                    openSearch(e.key);
                }
            });

            searchInput.addEventListener('input', () => {
                renderMenu(searchInput.value);
            });

            searchInput.addEventListener('keydown', (e) => {
                const enabledOpts = Array.from(menuEl.querySelectorAll('.signer-combobox-option:not(:disabled)'));
                if (e.key === 'Escape') {
                    e.preventDefault();
                    closeSearch(true);
                } else if (e.key === 'ArrowDown') {
                    e.preventDefault();
                    if (enabledOpts.length > 0) {
                        highlightIdx = (highlightIdx + 1) % enabledOpts.length;
                        enabledOpts.forEach((b, i) => b.classList.toggle('is-highlighted', i === highlightIdx));
                        enabledOpts[highlightIdx].scrollIntoView({ block: 'nearest' });
                    }
                } else if (e.key === 'ArrowUp') {
                    e.preventDefault();
                    if (enabledOpts.length > 0) {
                        highlightIdx = highlightIdx <= 0 ? enabledOpts.length - 1 : highlightIdx - 1;
                        enabledOpts.forEach((b, i) => b.classList.toggle('is-highlighted', i === highlightIdx));
                        enabledOpts[highlightIdx].scrollIntoView({ block: 'nearest' });
                    }
                } else if (e.key === 'Enter') {
                    if (enabledOpts.length > 0) {
                        e.preventDefault();
                        const targetBtn = enabledOpts[highlightIdx >= 0 ? highlightIdx : 0] || enabledOpts[0];
                        if (targetBtn) {
                            targetBtn.click();
                        }
                    }
                }
            });

            searchInput.addEventListener('blur', () => {
                setTimeout(() => {
                    if (isOpen && document.activeElement !== searchInput && !menuEl.contains(document.activeElement)) {
                        closeSearch(false);
                    }
                }, 120);
            });

            document.addEventListener('click', (e) => {
                if (isOpen && !stepEl.contains(e.target)) {
                    closeSearch(false);
                }
            });

            const controller = {
                triggerBtn,
                searchInput,
                menuEl,
                syncDisplay,
                open: openSearch,
                close: closeSearch,
            };
            signerComboboxControllers.set(stepEl, controller);
            syncDisplay();
            return controller;
        }

        function syncSignerControls() {
            if (!signerStepsContainer) {
                return;
            }
            const steps = Array.from(signerStepsContainer.querySelectorAll('.signer-step-item'));
            const selects = steps.map((step) => step.querySelector('.signer-dropdown-select')).filter(Boolean);
            const chosenValues = selects.map((sel) => sel.value).filter((val) => val !== '');

            steps.forEach((stepEl, idx) => {
                const stepNumber = idx + 1;
                const stepLabel = stepLabels[idx] || `Urutan Ke-${stepNumber}`;
                stepEl.dataset.step = String(stepNumber);
                stepEl.classList.toggle('is-single-step', steps.length <= 1);

                const dragHandle = stepEl.querySelector('.signer-drag-handle');
                if (dragHandle) {
                    dragHandle.setAttribute('aria-label', `Seret untuk mengubah urutan ${stepLabel}`);
                    dragHandle.setAttribute('aria-disabled', steps.length <= 1 ? 'true' : 'false');
                }

                const pill = stepEl.querySelector('.signer-order-pill');
                if (pill) {
                    pill.textContent = stepLabel;
                }

                const labelEl = stepEl.querySelector('label');
                const selectEl = stepEl.querySelector('.signer-dropdown-select');
                const selectId = `signerSelect${stepNumber}`;
                if (labelEl) {
                    labelEl.setAttribute('for', selectId);
                    labelEl.textContent = `Pilih penandatangan ${stepLabel}`;
                }
                if (selectEl) {
                    selectEl.id = selectId;
                    selectEl.classList.toggle('is-placeholder', selectEl.value === '');

                    const ownValue = selectEl.value;
                    Array.from(selectEl.options).forEach((opt) => {
                        if (opt.value === '') {
                            return;
                        }
                        opt.disabled = opt.value !== ownValue && chosenValues.includes(opt.value);
                    });
                }

                const comboCtrl = ensureSignerCombobox(stepEl);
                if (comboCtrl) {
                    comboCtrl.syncDisplay();
                }

                const removeBtn = stepEl.querySelector('.btn-remove-step');
                if (removeBtn) {
                    removeBtn.classList.toggle('d-none', idx === 0);
                    removeBtn.setAttribute('aria-label', `Hapus ${stepLabel}`);
                }

                const badgeEl = stepEl.querySelector('.signer-estimate-badge');
                const badgeTextEl = stepEl.querySelector('.signer-estimate-badge-text');
                if (badgeEl && selectEl) {
                    const selectedOpt = selectEl.options[selectEl.selectedIndex];
                    if (selectEl.value !== '' && selectedOpt) {
                        const badgeText = selectedOpt.dataset.badgeText || `Estimasi ${selectedOpt.dataset.estimateLabel || '± 3,0 Hari'} | SLA Prodi`;
                        if (badgeTextEl) {
                            badgeTextEl.textContent = badgeText;
                        }
                        badgeEl.classList.remove('d-none');
                    } else {
                        if (badgeTextEl) {
                            badgeTextEl.textContent = '';
                        }
                        badgeEl.classList.add('d-none');
                    }
                }
            });

            if (totalEstimateValue && totalEstimateNote) {
                const isParallel = Boolean(flowModeSelect && flowModeSelect.value === 'paralel');
                if (totalEstimateModePill) {
                    totalEstimateModePill.textContent = isParallel ? 'Paralel' : 'Berjenjang (Sekuensial)';
                }

                const chosenHours = [];
                selects.forEach((sel) => {
                    if (sel.value !== '') {
                        const opt = sel.options[sel.selectedIndex];
                        const hrs = opt ? parseFloat(opt.dataset.estimateHours || '72') : 72;
                        chosenHours.push(Number.isFinite(hrs) && hrs >= 0 ? hrs : 72);
                    }
                });

                if (chosenHours.length === 0) {
                    totalEstimateValue.textContent = 'Belum ada penandatangan dipilih';
                    totalEstimateNote.textContent = 'Pilih dosen penandatangan untuk melihat perkiraan waktu selesai.';
                } else {
                    const totalHours = isParallel
                        ? Math.max(...chosenHours)
                        : chosenHours.reduce((acc, val) => acc + val, 0);
                    totalEstimateValue.textContent = formatEstimateDuration(totalHours);
                    totalEstimateNote.textContent = isParallel
                        ? `Berdasarkan waktu tunggu terlama dari ${chosenHours.length} penandatangan (alur paralel).`
                        : `Akumulasi ${chosenHours.length} tahap penandatangan secara berjenjang.`;
                }
            }

            const atLimit = steps.length >= MAX_SIGNERS;
            if (btnAddSigner) {
                btnAddSigner.classList.toggle('d-none', atLimit);
            }
            if (maxSignerNotice) {
                maxSignerNotice.classList.toggle('d-none', !atLimit);
            }
        }

        function moveStepByOffset(stepEl, offset) {
            if (!signerStepsContainer || offset === 0) {
                return false;
            }
            const steps = Array.from(signerStepsContainer.querySelectorAll('.signer-step-item'));
            const currentIdx = steps.indexOf(stepEl);
            const targetIdx = currentIdx + offset;
            if (currentIdx === -1 || targetIdx < 0 || targetIdx >= steps.length) {
                return false;
            }
            const refNode = offset < 0 ? steps[targetIdx] : steps[targetIdx].nextElementSibling;
            signerStepsContainer.insertBefore(stepEl, refNode);
            clearFieldError(signerError, null);
            syncSignerControls();
            return true;
        }

        function bindStepDragHandle(stepEl, handleEl) {
            if (!handleEl || !signerStepsContainer) {
                return;
            }

            handleEl.addEventListener('pointerdown', (e) => {
                if (e.button !== undefined && e.button !== 0 && e.pointerType === 'mouse') {
                    return;
                }
                const initialSteps = signerStepsContainer.querySelectorAll('.signer-step-item');
                if (initialSteps.length <= 1) {
                    return;
                }

                e.preventDefault();
                stepEl.classList.add('is-dragging');
                document.body.style.userSelect = 'none';

                const onPointerMove = (moveEvent) => {
                    const y = moveEvent.clientY;
                    const siblings = Array.from(signerStepsContainer.querySelectorAll('.signer-step-item'));
                    for (const sibling of siblings) {
                        if (sibling === stepEl) {
                            continue;
                        }
                        const rect = sibling.getBoundingClientRect();
                        const midpoint = rect.top + rect.height / 2;
                        const stepIdx = siblings.indexOf(stepEl);
                        const sibIdx = siblings.indexOf(sibling);
                        if (sibIdx < stepIdx && y < midpoint) {
                            signerStepsContainer.insertBefore(stepEl, sibling);
                            syncSignerControls();
                            break;
                        }
                        if (sibIdx > stepIdx && y > midpoint) {
                            signerStepsContainer.insertBefore(stepEl, sibling.nextElementSibling);
                            syncSignerControls();
                            break;
                        }
                    }
                };

                const stopDragging = () => {
                    stepEl.classList.remove('is-dragging');
                    document.body.style.userSelect = '';
                    document.removeEventListener('pointermove', onPointerMove);
                    document.removeEventListener('pointerup', stopDragging);
                    document.removeEventListener('pointercancel', stopDragging);
                    clearFieldError(signerError, null);
                    syncSignerControls();
                };

                document.addEventListener('pointermove', onPointerMove);
                document.addEventListener('pointerup', stopDragging);
                document.addEventListener('pointercancel', stopDragging);
            });

            handleEl.addEventListener('keydown', (e) => {
                if (e.key === 'ArrowUp') {
                    e.preventDefault();
                    if (moveStepByOffset(stepEl, -1)) {
                        handleEl.focus();
                    }
                } else if (e.key === 'ArrowDown') {
                    e.preventDefault();
                    if (moveStepByOffset(stepEl, 1)) {
                        handleEl.focus();
                    }
                }
            });
        }

        function bindStepEvents(stepEl) {
            ensureSignerCombobox(stepEl);
            const selectEl = stepEl.querySelector('.signer-dropdown-select');
            if (selectEl) {
                selectEl.addEventListener('change', () => {
                    clearFieldError(signerError, selectEl);
                    const ctrl = signerComboboxControllers.get(stepEl);
                    if (ctrl && ctrl.triggerBtn) {
                        ctrl.triggerBtn.classList.remove('is-invalid-field');
                    }
                    syncSignerControls();
                });
            }

            const removeBtn = stepEl.querySelector('.btn-remove-step');
            if (removeBtn) {
                removeBtn.addEventListener('click', () => {
                    if (signerStepsContainer && signerStepsContainer.querySelectorAll('.signer-step-item').length <= 1) {
                        return;
                    }
                    stepEl.remove();
                    clearFieldError(signerError, null);
                    syncSignerControls();
                });
            }

            const dragHandle = stepEl.querySelector('.signer-drag-handle');
            bindStepDragHandle(stepEl, dragHandle);
        }

        if (signerStepsContainer) {
            signerStepsContainer.querySelectorAll('.signer-step-item').forEach(bindStepEvents);
            syncSignerControls();
        }

        if (flowModeSelect) {
            flowModeSelect.addEventListener('change', syncSignerControls);
        }

        if (btnAddSigner && signerStepsContainer && signerStepTemplate) {
            btnAddSigner.addEventListener('click', () => {
                const currentCount = signerStepsContainer.querySelectorAll('.signer-step-item').length;
                if (currentCount >= MAX_SIGNERS) {
                    return;
                }

                const fragment = signerStepTemplate.content.cloneNode(true);
                const newStep = fragment.querySelector('.signer-step-item');
                if (!newStep) {
                    return;
                }

                signerStepsContainer.appendChild(newStep);
                bindStepEvents(newStep);
                syncSignerControls();

                const newCombo = signerComboboxControllers.get(newStep);
                const newSelect = newStep.querySelector('.signer-dropdown-select');
                if (newCombo && newCombo.triggerBtn) {
                    newCombo.triggerBtn.focus();
                } else if (newSelect) {
                    newSelect.focus();
                }
            });
        }

        form.addEventListener('submit', (e) => {
            let firstInvalidFocus = null;
            let hasError = false;

            const titleVal = titleInput ? titleInput.value.trim() : '';
            if (titleVal === '') {
                showFieldError(titleError, titleInput, 'Judul dokumen wajib diisi.');
                firstInvalidFocus = firstInvalidFocus || titleInput;
                hasError = true;
            } else if (titleVal.length > 200) {
                showFieldError(titleError, titleInput, `Judul dokumen maksimal 200 karakter (saat ini ${titleVal.length} karakter).`);
                firstInvalidFocus = firstInvalidFocus || titleInput;
                hasError = true;
            } else {
                clearFieldError(titleError, titleInput);
            }

            const hasFile = Boolean(fileInput && fileInput.files && fileInput.files.length > 0);
            if (!hasFile) {
                showFieldError(fileUploadError, emptyDropzone, 'Berkas PDF wajib diunggah sebelum mengirim.');
                firstInvalidFocus = firstInvalidFocus || emptyDropzone;
                hasError = true;
            } else {
                clearFieldError(fileUploadError, emptyDropzone);
            }

            const selects = signerStepsContainer
                ? Array.from(signerStepsContainer.querySelectorAll('.signer-dropdown-select'))
                : [];
            let emptySelect = null;
            const seenSigners = new Set();
            let duplicateSelect = null;

            selects.forEach((sel) => {
                sel.removeAttribute('aria-invalid');
                sel.classList.remove('is-invalid-field');
                if (sel.value === '') {
                    if (!emptySelect) {
                        emptySelect = sel;
                    }
                    sel.setAttribute('aria-invalid', 'true');
                    sel.classList.add('is-invalid-field');
                } else if (seenSigners.has(sel.value)) {
                    if (!duplicateSelect) {
                        duplicateSelect = sel;
                    }
                    sel.setAttribute('aria-invalid', 'true');
                    sel.classList.add('is-invalid-field');
                } else {
                    seenSigners.add(sel.value);
                }
            });

            if (emptySelect || duplicateSelect) {
                syncSignerControls();
            }

            if (emptySelect) {
                showFieldError(signerError, null, 'Harap pilih penandatangan untuk setiap urutan yang ditambahkan.');
                const emptyStep = emptySelect.closest('.signer-step-item');
                const emptyCtrl = emptyStep ? signerComboboxControllers.get(emptyStep) : null;
                firstInvalidFocus = firstInvalidFocus || (emptyCtrl ? emptyCtrl.triggerBtn : emptySelect);
                hasError = true;
            } else if (duplicateSelect) {
                showFieldError(signerError, null, 'Setiap urutan penandatangan harus dipilih untuk orang yang berbeda.');
                const dupStep = duplicateSelect.closest('.signer-step-item');
                const dupCtrl = dupStep ? signerComboboxControllers.get(dupStep) : null;
                firstInvalidFocus = firstInvalidFocus || (dupCtrl ? dupCtrl.triggerBtn : duplicateSelect);
                hasError = true;
            } else {
                clearFieldError(signerError, null);
            }

            if (hasError) {
                e.preventDefault();
                if (firstInvalidFocus && typeof firstInvalidFocus.focus === 'function') {
                    firstInvalidFocus.focus();
                }
                return;
            }

            setButtonLoading(btnSubmitForm, 'Mengirim...', 'Kirim');
        });

        window.addEventListener('pageshow', () => {
            syncSignerControls();
            setButtonLoading(btnSubmitForm, '', 'Kirim');
        });

        window.addEventListener('beforeunload', () => {
            if (currentBlobUrl) {
                URL.revokeObjectURL(currentBlobUrl);
            }
        });
    }

    /* =========================================================================
       2. Halaman Template Dokumen (/ajukan) + Modal Pratinjau Auto-fill
       ========================================================================= */
    function initTemplateCatalogPage() {
        const dataScript = document.getElementById('templateCatalogData');
        const modalElement = document.getElementById('templatePreviewModal');
        if (!dataScript || !modalElement || modalElement.dataset.bound === '1') {
            return;
        }
        modalElement.dataset.bound = '1';

        let templatesData = [];
        try {
            templatesData = JSON.parse(dataScript.textContent || '[]');
        } catch (_err) {
            templatesData = [];
        }

        const previewModal =
            typeof bootstrap !== 'undefined' && bootstrap.Modal
                ? new bootstrap.Modal(modalElement)
                : null;

        const docNumberText = document.getElementById('docNumberText');
        const docTitleHeading = document.getElementById('docTitleHeading');
        const docSubjectText = document.getElementById('docSubjectText');
        const docBodyParagraph = document.getElementById('docBodyParagraph');
        const docSignersRow = document.getElementById('docSignersRow');
        const modalEstimateTotalBox = document.getElementById('modalEstimateTotalBox');
        const formTemplateSlug = document.getElementById('formTemplateSlug');
        const formTemplateTitle = document.getElementById('formTemplateTitle');
        const modalEstimateTotalValue = document.getElementById('modalEstimateTotalValue');
        const instantSubmitForm = document.getElementById('instantSubmitForm');
        const btnSubmitInstant = document.getElementById('btnSubmitInstant');

        function createSignerColumn(signer) {
            const col = document.createElement('div');
            col.className = 'doc-preview-signer-col';

            const stageEl = document.createElement('div');
            stageEl.className = 'doc-preview-signer-stage';
            stageEl.textContent = signer.stage || 'Penandatangan';

            const stampEl = document.createElement('div');
            stampEl.className = 'doc-preview-signer-stamp';
            const stampText = document.createElement('span');
            stampText.className = 'font-mono';
            const stampIcon = document.createElement('i');
            stampIcon.className = 'fa-solid fa-stamp me-1';
            stampIcon.setAttribute('aria-hidden', 'true');
            stampText.appendChild(stampIcon);
            stampText.appendChild(document.createTextNode('Tanda Tangan Digital'));
            stampEl.appendChild(stampText);

            const nameEl = document.createElement('div');
            nameEl.className = 'doc-preview-signer-name border-top pt-1';
            nameEl.textContent = signer.name || '-';

            const nipEl = document.createElement('div');
            nipEl.className = 'doc-preview-signer-nip font-mono';
            const idLabel = signer.id_label || 'NIP';
            nipEl.textContent = `${idLabel}. ${signer.nip || '-'}`;

            const estEl = document.createElement('div');
            estEl.className = 'doc-preview-signer-est';
            estEl.title = signer.estimate_basis || 'Standar SLA prodi (3 Hari)';
            estEl.textContent = `Estimasi ${signer.estimate_label || '± 3,0 Hari'}`;

            col.appendChild(stageEl);
            col.appendChild(stampEl);
            col.appendChild(nameEl);
            col.appendChild(nipEl);
            col.appendChild(estEl);
            return col;
        }

        function populatePreview(template) {
            if (!template) {
                return;
            }
            if (docNumberText) {
                docNumberText.textContent = template.letter_number || '0842/PL3.18/TIK/AK/2026';
            }
            if (docTitleHeading) {
                docTitleHeading.textContent = template.title || '';
            }
            if (docSubjectText) {
                docSubjectText.textContent = template.title || '';
            }
            if (formTemplateSlug) {
                formTemplateSlug.value = template.slug || '';
            }
            const pdfFrame = document.getElementById('templatePdfPreviewFrame');
            if (pdfFrame && template.slug) {
                pdfFrame.src = '/ajukan/unduh?template=' + encodeURIComponent(template.slug) + '&inline=1#view=FitH';
            }
            if (formTemplateTitle) {
                formTemplateTitle.value = template.title || '';
            }
            if (modalEstimateTotalBox) {
                modalEstimateTotalBox.title = template.estimate_source_summary || 'Standar SLA prodi (3 Hari per tahap)';
            }
            if (modalEstimateTotalValue) {
                modalEstimateTotalValue.textContent = template.estimate_total_label || '± 3,0 Hari';
            }
            if (docBodyParagraph) {
                docBodyParagraph.textContent =
                    template.body_paragraph ||
                    `Menerangkan dengan sebenarnya pengajuan dokumen ${template.title || ''} mahasiswa bersangkutan telah memenuhi standar persyaratan akademik Jurusan TIK Politeknik Negeri Jakarta.`;
            }

            if (docSignersRow) {
                docSignersRow.replaceChildren();
                const signersList =
                    Array.isArray(template.signers_detail) && template.signers_detail.length > 0
                        ? template.signers_detail
                        : [
                              { stage: 'Koordinator Prodi', name: 'Budi Santoso, S.T., M.Kom.', nip: '198309142008121003', id_label: 'NIP' },
                              { stage: 'Pengesahan Kajur', name: 'Dr. Eng. Rusmadi, S.T., M.T.', nip: '197511082001121001', id_label: 'NIP' },
                          ];
                signersList.forEach((signer) => {
                    docSignersRow.appendChild(createSignerColumn(signer));
                });
            }
        }

        document.querySelectorAll('.btn-trigger-detail').forEach((btn) => {
            btn.addEventListener('click', () => {
                const index = Number(btn.dataset.index);
                const template = templatesData[index];
                populatePreview(template);
                if (previewModal) {
                    previewModal.show();
                }
            });
        });

        if (instantSubmitForm && btnSubmitInstant) {
            instantSubmitForm.addEventListener('submit', () => {
                setButtonLoading(btnSubmitInstant, 'Mengajukan...', 'Langsung Ajukan Dokumen');
            });
        }

        const cardAjukanForms = Array.from(document.querySelectorAll('.template-ajukan-form'));
        const confirmModalEl = document.getElementById('templateAjukanConfirmModal');
        const confirmTitleEl = document.getElementById('confirmAjukanTemplateTitle');
        const confirmBtnEl = document.getElementById('btnConfirmAjukanTemplate');
        let pendingAjukanForm = null;
        const confirmModal = (confirmModalEl && typeof bootstrap !== 'undefined')
            ? bootstrap.Modal.getOrCreateInstance(confirmModalEl)
            : null;

        cardAjukanForms.forEach((cardForm) => {
            cardForm.addEventListener('submit', (e) => {
                if (confirmModal && cardForm.dataset.confirmed !== '1') {
                    e.preventDefault();
                    pendingAjukanForm = cardForm;
                    const titleInput = cardForm.querySelector('input[name="template_title"]');
                    if (confirmTitleEl) {
                        confirmTitleEl.textContent = (titleInput && titleInput.value) ? titleInput.value : 'Dokumen Template';
                    }
                    confirmModal.show();
                    return;
                }
                const submitBtn = cardForm.querySelector('.btn-card-ajukan');
                setButtonLoading(submitBtn, 'Mengajukan...', 'Ajukan');
            });
        });

        if (confirmBtnEl && confirmModal) {
            confirmBtnEl.addEventListener('click', () => {
                if (!pendingAjukanForm) {
                    confirmModal.hide();
                    return;
                }
                const formToSubmit = pendingAjukanForm;
                pendingAjukanForm = null;
                formToSubmit.dataset.confirmed = '1';
                confirmBtnEl.disabled = true;
                confirmBtnEl.textContent = 'Mengajukan...';
                const submitBtn = formToSubmit.querySelector('.btn-card-ajukan');
                setButtonLoading(submitBtn, 'Mengajukan...', 'Ajukan');
                formToSubmit.submit();
            });
            confirmModalEl.addEventListener('hidden.bs.modal', () => {
                confirmBtnEl.disabled = false;
                confirmBtnEl.textContent = 'Ya, Ajukan Dokumen';
            });
        }

        window.addEventListener('pageshow', () => {
            setButtonLoading(btnSubmitInstant, '', 'Langsung Ajukan Dokumen');
            cardAjukanForms.forEach((cardForm) => {
                const submitBtn = cardForm.querySelector('.btn-card-ajukan');
                setButtonLoading(submitBtn, '', 'Ajukan');
            });
        });
    }

    /* =========================================================================
       3. Halaman Catatan Revisi (/revisi)
       ========================================================================= */
    function initRevisionPage() {
        const configEl = document.getElementById('revisionPageConfigJson');
        const form = document.getElementById('revisionForm');
        if (!configEl || !form || form.dataset.bound === '1') {
            return;
        }
        form.dataset.bound = '1';

        let config = {};
        try {
            config = JSON.parse(configEl.textContent || '{}');
        } catch (_err) {
            config = {};
        }

        const revisionsData = Array.isArray(config.revisions) ? config.revisions : [];
        const MAX_FILE_BYTES = Number(config.maxUploadBytes || 2097152);
        const MAX_FILE_LABEL = config.maxUploadLabel || '2 MB';
        let currentSelectedIndex = Number(config.initialIndex || 0);
        let fileReadToken = 0;

        const cards = Array.from(document.querySelectorAll('.revision-list-item-card'));
        const filterTabs = Array.from(document.querySelectorAll('.filter-tab-btn'));
        const tabEmptyState = document.getElementById('revisionTabEmptyState');
        const detailPanel = document.getElementById('revisionDetailPanel');

        const revIdInput = document.getElementById('revisionIdInput');
        const docIdInput = document.getElementById('revisionDocIdInput');
        const detailTitle = document.getElementById('detailPanelTitle');
        const detailSubtitle = document.getElementById('detailPanelSubtitle');
        const detailTrackLink = document.getElementById('detailTrackLink');

        const prevLabel = document.getElementById('prevBoxLabel');
        const prevTitle = document.getElementById('prevBoxTitle');
        const prevDesc = document.getElementById('prevBoxDesc');
        const nextLabel = document.getElementById('nextBoxLabel');
        const nextTitle = document.getElementById('nextBoxTitle');
        const nextDesc = document.getElementById('nextBoxDesc');

        const fileInput = document.getElementById('revisionPdfInput');
        const dropzone = document.getElementById('dropzoneContainer');
        const emptyState = document.getElementById('dropzoneEmptyState');
        const emptyHint = document.getElementById('dropzoneEmptyHint');
        const selectedState = document.getElementById('dropzoneSelectedState');
        const selectedFileName = document.getElementById('selectedFileName');
        const selectedFileMeta = document.getElementById('selectedFileMeta');
        const fileError = document.getElementById('revisionFileError');

        const noteLabel = document.getElementById('revisionNoteLabel');
        const notesInput = document.getElementById('studentNotesInput');
        const noteCounter = document.getElementById('revisionNoteCounter');
        const noteError = document.getElementById('revisionNoteError');
        const submitRow = document.getElementById('revisionSubmitRow');
        const btnSubmit = document.getElementById('btnSubmitRevision');

        function updateNoteCounter() {
            if (noteCounter && notesInput) {
                noteCounter.textContent = `${notesInput.value.length}/500`;
            }
        }

        function resetFileSelection() {
            fileReadToken += 1;
            if (fileInput) {
                fileInput.value = '';
                if (typeof DataTransfer !== 'undefined') {
                    try {
                        fileInput.files = new DataTransfer().files;
                    } catch (_err) {
                        // Ignore read-only files property
                    }
                }
            }
            if (emptyState) {
                emptyState.classList.remove('d-none');
            }
            if (selectedState) {
                selectedState.classList.add('d-none');
            }
            clearFieldError(fileError, dropzone);
        }

        async function handleSelectedFile(file, fromDrop = false) {
            const item = revisionsData[currentSelectedIndex];
            if (!file || !item || item.status === 'selesai') {
                return;
            }
            clearFieldError(fileError, dropzone);

            const lowerName = (file.name || '').toLowerCase();
            const isPdfType = file.type === 'application/pdf' || lowerName.endsWith('.pdf');
            if (!isPdfType) {
                resetFileSelection();
                showFieldError(fileError, dropzone, 'Berkas perbaikan wajib berformat PDF yang valid.');
                return;
            }

            if (file.size <= 0) {
                resetFileSelection();
                showFieldError(fileError, dropzone, 'Berkas PDF perbaikan tidak boleh kosong.');
                return;
            }

            if (file.size > MAX_FILE_BYTES) {
                resetFileSelection();
                showFieldError(fileError, dropzone, `Ukuran berkas PDF perbaikan tidak boleh melebihi ${MAX_FILE_LABEL}.`);
                return;
            }

            const token = ++fileReadToken;
            const validHeader = await isPdfHeaderValid(file);
            if (token !== fileReadToken) {
                return;
            }
            if (!validHeader) {
                resetFileSelection();
                showFieldError(fileError, dropzone, 'Isi berkas bukan PDF yang valid (%PDF- tidak ditemukan).');
                return;
            }

            if (fromDrop) {
                syncInputFiles(fileInput, file);
            }

            if (selectedFileName) {
                selectedFileName.textContent = file.name;
                selectedFileName.title = file.name;
            }
            if (selectedFileMeta) {
                selectedFileMeta.textContent = `${formatSizeLabel(file.size)} | Klik atau seret berkas baru untuk mengganti PDF`;
            }
            if (emptyState) {
                emptyState.classList.add('d-none');
            }
            if (selectedState) {
                selectedState.classList.remove('d-none');
            }
        }

        function selectRevision(index) {
            if (!revisionsData[index]) {
                return;
            }
            const prevItem = revisionsData[currentSelectedIndex];
            if (prevItem && prevItem.status !== 'selesai' && notesInput) {
                prevItem.student_note = notesInput.value;
            }
            currentSelectedIndex = index;
            const item = revisionsData[index];
            const isCompleted = item.status === 'selesai';

            cards.forEach((card, idx) => {
                const active = idx === index;
                card.classList.toggle('active-card', active);
                card.setAttribute('aria-pressed', active ? 'true' : 'false');
            });

            if (revIdInput) {
                revIdInput.value = item.id;
            }
            if (docIdInput) {
                docIdInput.value = item.doc_id;
            }
            if (detailTitle) {
                detailTitle.textContent = `Detail revisi: ${item.title}`;
            }
            if (detailSubtitle) {
                detailSubtitle.textContent = `Peninjau: ${item.reviewer_text}`;
            }
            if (detailTrackLink) {
                detailTrackLink.href = `/pelacakan/detail?id=${encodeURIComponent(item.doc_id)}`;
            }

            if (prevLabel) {
                prevLabel.textContent = item.prev_version.label;
            }
            if (prevTitle) {
                prevTitle.textContent = item.prev_version.title;
                prevTitle.title = item.prev_version.title;
            }
            if (prevDesc) {
                prevDesc.textContent = item.prev_version.desc;
            }

            if (nextLabel) {
                nextLabel.textContent = item.next_version.label;
            }
            if (nextTitle) {
                nextTitle.textContent = item.next_version.title;
                nextTitle.title = item.next_version.title;
            }
            if (nextDesc) {
                nextDesc.textContent = item.next_version.desc;
            }

            if (noteLabel) {
                noteLabel.textContent = `Detail revisi: ${item.title}`;
            }
            if (notesInput) {
                notesInput.value = item.student_note || '';
                notesInput.readOnly = isCompleted;
                if (isCompleted) {
                    notesInput.setAttribute('readonly', 'readonly');
                } else {
                    notesInput.removeAttribute('readonly');
                }
                notesInput.classList.toggle('is-readonly', isCompleted);
                updateNoteCounter();
            }

            resetFileSelection();
            clearFieldError(noteError, notesInput);

            if (fileInput) {
                fileInput.disabled = isCompleted;
            }
            if (dropzone) {
                dropzone.classList.toggle('is-readonly-dropzone', isCompleted);
                dropzone.setAttribute('tabindex', isCompleted ? '-1' : '0');
                dropzone.setAttribute('aria-disabled', isCompleted ? 'true' : 'false');
                dropzone.setAttribute(
                    'aria-label',
                    isCompleted
                        ? 'Dokumen ini sudah selesai direvisi'
                        : `Unggah dokumen PDF perbaikan maksimal ${MAX_FILE_LABEL}`
                );
            }
            if (emptyHint) {
                emptyHint.classList.toggle('d-none', isCompleted);
            }
            if (detailPanel) {
                detailPanel.classList.toggle('is-completed-panel', isCompleted);
            }
            if (submitRow) {
                submitRow.classList.toggle('d-none', isCompleted);
            }
        }

        const detailCol = document.getElementById('revisionDetailCol');
        const mobileBackdrop = document.getElementById('revisionMobileBackdrop');
        const mobileCloseBtn = document.getElementById('revisionMobileCloseBtn');
        let savedMobileScrollY = 0;
        let isMobileDetailOpen = false;

        function isMobileViewport() {
            return window.innerWidth < 768;
        }

        function openMobileDetailModal() {
            if (!isMobileViewport() || !detailCol || isMobileDetailOpen) {
                return;
            }
            savedMobileScrollY = window.scrollY || window.pageYOffset || 0;
            isMobileDetailOpen = true;
            if (mobileBackdrop) {
                mobileBackdrop.classList.add('is-open');
            }
            detailCol.classList.add('is-mobile-open');
            if (detailPanel) {
                detailPanel.scrollTop = 0;
            }
            document.documentElement.style.overflow = 'hidden';
            document.body.style.overflow = 'hidden';
        }

        function closeMobileDetailModal() {
            if (!detailCol || !isMobileDetailOpen) {
                return;
            }
            isMobileDetailOpen = false;
            detailCol.classList.remove('is-mobile-open');
            if (mobileBackdrop) {
                mobileBackdrop.classList.remove('is-open');
            }
            document.documentElement.style.overflow = '';
            document.body.style.overflow = '';
            window.scrollTo(0, savedMobileScrollY);
        }

        if (mobileCloseBtn) {
            mobileCloseBtn.addEventListener('click', closeMobileDetailModal);
        }
        if (mobileBackdrop) {
            mobileBackdrop.addEventListener('click', closeMobileDetailModal);
        }
        document.addEventListener('keydown', (e) => {
            if (e.key === 'Escape' && isMobileDetailOpen) {
                closeMobileDetailModal();
            }
        });
        window.addEventListener('resize', () => {
            if (!isMobileViewport() && isMobileDetailOpen) {
                closeMobileDetailModal();
            }
        });

        cards.forEach((card) => {
            card.addEventListener('click', () => {
                selectRevision(parseInt(card.getAttribute('data-index') || '0', 10));
                openMobileDetailModal();
            });
            card.addEventListener('keydown', (e) => {
                if (e.key === 'Enter' || e.key === ' ') {
                    e.preventDefault();
                    selectRevision(parseInt(card.getAttribute('data-index') || '0', 10));
                    openMobileDetailModal();
                }
            });
        });

        filterTabs.forEach((tab) => {
            tab.addEventListener('click', () => {
                filterTabs.forEach((t) => {
                    t.classList.remove('active-tab');
                    t.setAttribute('aria-selected', 'false');
                });
                tab.classList.add('active-tab');
                tab.setAttribute('aria-selected', 'true');

                const filter = tab.getAttribute('data-filter') || 'all';
                let firstVisibleIdx = -1;

                cards.forEach((card, idx) => {
                    const status = card.getAttribute('data-status') || '';
                    const visible = filter === 'all' || status === filter;
                    card.classList.toggle('d-none', !visible);
                    if (visible && firstVisibleIdx === -1) {
                        firstVisibleIdx = idx;
                    }
                });

                const hasVisible = firstVisibleIdx !== -1;
                if (tabEmptyState) {
                    tabEmptyState.classList.toggle('d-none', hasVisible);
                }
                if (detailPanel) {
                    detailPanel.classList.toggle('d-none', !hasVisible);
                }
                if (hasVisible) {
                    selectRevision(firstVisibleIdx);
                }
            });
        });

        if (dropzone && fileInput) {
            dropzone.addEventListener('click', () => {
                const item = revisionsData[currentSelectedIndex];
                if (item && item.status !== 'selesai') {
                    fileInput.click();
                }
            });
            dropzone.addEventListener('keydown', (e) => {
                const item = revisionsData[currentSelectedIndex];
                if (!item || item.status === 'selesai') {
                    return;
                }
                if (e.key === 'Enter' || e.key === ' ') {
                    e.preventDefault();
                    fileInput.click();
                }
            });
            dropzone.addEventListener('dragover', (e) => {
                const item = revisionsData[currentSelectedIndex];
                if (!item || item.status === 'selesai') {
                    return;
                }
                e.preventDefault();
                dropzone.classList.add('drag-active');
            });
            dropzone.addEventListener('dragleave', (e) => {
                if (!e.relatedTarget || !dropzone.contains(e.relatedTarget)) {
                    dropzone.classList.remove('drag-active');
                }
            });
            dropzone.addEventListener('drop', (e) => {
                const item = revisionsData[currentSelectedIndex];
                if (!item || item.status === 'selesai') {
                    return;
                }
                e.preventDefault();
                dropzone.classList.remove('drag-active');
                if (e.dataTransfer && e.dataTransfer.files && e.dataTransfer.files[0]) {
                    handleSelectedFile(e.dataTransfer.files[0], true);
                }
            });
        }

        if (fileInput) {
            fileInput.addEventListener('change', () => {
                if (fileInput.files && fileInput.files[0]) {
                    handleSelectedFile(fileInput.files[0], false);
                }
            });
        }

        if (notesInput) {
            updateNoteCounter();
            notesInput.addEventListener('input', () => {
                const item = revisionsData[currentSelectedIndex];
                if (item && item.status !== 'selesai') {
                    item.student_note = notesInput.value;
                }
                updateNoteCounter();
                if (notesInput.value.length <= 500) {
                    clearFieldError(noteError, notesInput);
                }
            });
        }

        form.addEventListener('submit', (e) => {
            const item = revisionsData[currentSelectedIndex];
            if (!item || item.status === 'selesai') {
                e.preventDefault();
                return;
            }

            let hasError = false;
            let firstFocus = null;

            const isFileAccepted = !selectedState || !selectedState.classList.contains('d-none');
            const hasFile = Boolean(fileInput && fileInput.files && fileInput.files.length > 0 && isFileAccepted);
            if (!hasFile) {
                showFieldError(fileError, dropzone, 'Berkas PDF perbaikan wajib diunggah sebelum mengirim.');
                firstFocus = firstFocus || dropzone;
                hasError = true;
            } else {
                clearFieldError(fileError, dropzone);
            }

            if (notesInput && notesInput.value.trim().length > 500) {
                showFieldError(noteError, notesInput, 'Catatan detail revisi maksimal 500 karakter.');
                firstFocus = firstFocus || notesInput;
                hasError = true;
            } else {
                clearFieldError(noteError, notesInput);
            }

            if (hasError) {
                e.preventDefault();
                if (firstFocus && typeof firstFocus.focus === 'function') {
                    firstFocus.focus();
                }
                return;
            }

            setButtonLoading(btnSubmit, 'Mengirim...', 'Kirim');
        });

        window.addEventListener('pageshow', () => {
            setButtonLoading(btnSubmit, '', 'Kirim');
        });
    }

    document.addEventListener('DOMContentLoaded', () => {
        initSubmissionPage();
        initTemplateCatalogPage();
        initRevisionPage();
    });
})();
