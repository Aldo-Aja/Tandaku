<?php
$tpl = $template ?? [];
$catalog = is_array($fieldCatalog ?? null) ? $fieldCatalog : [];
$showPreview = (($_GET['show_preview'] ?? '') === '1');
$tplId = (int) ($tpl['id'] ?? 0);
$rawPdfUrl = '/template-admin/raw-pdf?id=' . $tplId;
$filledPdfUrl = '/template-admin/preview-filled?id=' . $tplId . '&t=' . time();
$initialFieldsJson = json_encode($tpl['fields'] ?? [], JSON_UNESCAPED_UNICODE) ?: '[]';
$catalogJson = json_encode($catalog, JSON_UNESCAPED_UNICODE) ?: '{}';
?>
<div class="document-page admin-monitoring-page">
    <div class="page-header-strip page-header-with-search mb-4">
        <div>
            <a href="/template-admin" class="signing-back-link mb-2 d-inline-flex align-items-center gap-2 text-decoration-none">
                <img src="/assets/images/icon_back_chevron.svg" alt="" width="7" height="12" aria-hidden="true">
                <span>Kembali ke Template Dokumen</span>
            </a>
            <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
                <h1 class="page-title mb-0"><?= e((string) ($tpl['title'] ?? 'Template Dokumen')) ?></h1>
                <?php if (!empty($tpl['is_published'])): ?>
                    <span class="status-badge status-selesai"><i class="fa-solid fa-circle-check me-1" aria-hidden="true"></i>Publik</span>
                <?php else: ?>
                    <span class="status-badge status-menunggu"><i class="fa-regular fa-clock me-1" aria-hidden="true"></i>Draf</span>
                <?php endif; ?>
            </div>
            <p class="page-subtitle mb-0">
                Letakkan token otomatis seperti <code>{{Nama}}</code>, <code>{{NIM}}</code>, <code>{{Prodi}}</code> di atas PDF, cek hasil pratinjau, lalu terbitkan ke publik.
            </p>
        </div>
        <?php partial('header-search', ['searchAction' => $searchAction ?? '/dokumen']); ?>
    </div>

    <?php partial('alert'); ?>

    <div class="row g-4 align-items-start">
        <div class="col-lg-8">
            <div class="dashboard-table-card admin-monitoring-card p-0 overflow-hidden">
                <div class="tpl-editor-toolbar">
                    <div class="d-flex flex-wrap align-items-center gap-3">
                        <span class="signing-pdf-filename">PENGATUR POSISI TOKEN</span>
                        <div class="signing-pdf-page-nav">
                            <button type="button" class="btn-pdf-control" id="tplPrevPage" aria-label="Halaman sebelumnya"><i class="fa-solid fa-chevron-left"></i></button>
                            <span class="signing-pdf-page-text" id="tplPageInfo">HALAMAN 1 / 1</span>
                            <button type="button" class="btn-pdf-control" id="tplNextPage" aria-label="Halaman berikutnya"><i class="fa-solid fa-chevron-right"></i></button>
                        </div>
                    </div>
                    <button type="button" class="btn-sig-auto-detect" id="btnAutoDetectTplFields">
                        <i class="fa-solid fa-wand-magic-sparkles" aria-hidden="true"></i>
                        <span>Deteksi Otomatis</span>
                    </button>
                </div>
                <div class="tpl-editor-status-bar d-none" id="tplAutoStatusBar" role="status" aria-live="polite">
                    <i class="fa-solid fa-circle-info" aria-hidden="true"></i>
                    <span id="tplAutoStatus"></span>
                </div>

                <div class="signing-pdf-canvas-viewport tpl-editor-viewport">
                    <div class="signing-pdf-sheet-frame" id="tplPdfFrame" style="position: relative; margin: 0 auto;">
                        <canvas id="tplPdfCanvas" class="signing-pdf-canvas"></canvas>
                        <div id="tplFieldsLayer" style="position: absolute; inset: 0; pointer-events: auto;"></div>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-lg-4">
            <div class="dashboard-table-card admin-monitoring-card p-4 mb-4">
                <h2 class="section-card-title mb-3">Tambah Token Otomatis</h2>
                <div class="d-flex flex-wrap gap-2 mb-4">
                    <?php foreach ($catalog as $fKey => $fMeta): ?>
                        <button
                            type="button"
                            class="tpl-token-add-btn btn-add-tpl-field"
                            data-field-key="<?= e((string) $fKey) ?>"
                        >
                            + <?= e((string) $fMeta['sample']) ?>
                        </button>
                    <?php endforeach; ?>
                </div>

                <h3 class="doc-filter-label mb-2">Token Terpasang pada PDF</h3>
                <div id="tplActiveFieldsList" class="d-flex flex-column gap-2 mb-4"></div>

                <form action="/template-admin/save-fields" method="POST" id="tplFieldsForm">
                    <?= \App\Helpers\Csrf::field() ?>
                    <input type="hidden" name="id" value="<?= $tplId ?>">
                    <input type="hidden" name="fields_json" id="tplFieldsJsonInput" value="<?= e($initialFieldsJson) ?>">
                    <input type="hidden" name="after_action" id="tplAfterActionInput" value="preview">

                    <div class="d-grid gap-2">
                        <button type="submit" class="btn-tpl-editor-primary" onclick="document.getElementById('tplAfterActionInput').value='preview';">
                            <i class="fa-solid fa-eye me-2" aria-hidden="true"></i>Simpan &amp; Pratinjau Posisi
                        </button>
                        <button type="submit" class="btn-tpl-editor-publish" onclick="document.getElementById('tplAfterActionInput').value='publish';">
                            <i class="fa-solid fa-globe me-2" aria-hidden="true"></i>Simpan &amp; Terbitkan ke Publik
                        </button>
                    </div>
                </form>
            </div>

            <?php if ($showPreview): ?>
                <div class="dashboard-table-card admin-monitoring-card p-3">
                    <div class="d-flex align-items-center justify-content-between mb-2">
                        <h2 class="section-card-title mb-0" style="font-size: 14px;">
                            <i class="fa-solid fa-file-circle-check text-success me-1" aria-hidden="true"></i>Pratinjau Hasil PDF
                        </h2>
                        <a href="<?= e($filledPdfUrl) ?>" target="_blank" class="small text-decoration-none fw-semibold" style="color: var(--color-primary);">Buka Tab Baru</a>
                    </div>
                    <p class="small text-muted mb-2">Cek apakah posisi <code>{{Nama}}</code> dkk sudah tepat sebelum menerbitkan ke mahasiswa.</p>
                    <iframe src="<?= e($filledPdfUrl) ?>" style="width:100%; height:420px; border:1px solid var(--color-border); border-radius:10px;" title="Pratinjau Template Terisi"></iframe>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<style>
.tpl-editor-toolbar {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    padding: 14px 20px;
    background: var(--color-surface);
    border-bottom: 1px solid var(--color-border);
}
.tpl-editor-status-bar {
    display: flex;
    align-items: center;
    gap: 8px;
    padding: 10px 20px;
    background: var(--color-bg-app);
    border-bottom: 1px solid var(--color-border);
    font-size: 13px;
    color: var(--color-text-body);
}
.tpl-editor-status-bar.is-found {
    background: var(--color-primary-soft);
    color: var(--color-primary);
}
.tpl-editor-viewport {
    padding: 24px !important;
    min-height: 560px;
    background: var(--color-bg-app);
}
.tpl-token-add-btn {
    border: 1px solid var(--color-primary-border);
    background: var(--color-primary-soft);
    color: var(--color-primary);
    border-radius: 8px;
    padding: 6px 11px;
    font-size: 12.5px;
    font-weight: 600;
    font-family: var(--font-mono, monospace);
    cursor: pointer;
    transition: all 0.15s ease;
}
.tpl-token-add-btn:hover { background: var(--color-primary); border-color: var(--color-primary); color: var(--color-surface); }
.btn-tpl-editor-primary {
    height: 42px;
    border: none;
    border-radius: 10px;
    background: var(--color-primary);
    color: var(--color-surface);
    font-size: 13.5px;
    font-weight: 600;
    cursor: pointer;
}
.btn-tpl-editor-primary:hover { background: var(--color-primary-hover); }
.btn-tpl-editor-publish {
    height: 42px;
    border: 1px solid var(--color-success-border);
    border-radius: 10px;
    background: var(--color-success-bg);
    color: var(--color-success);
    font-size: 13.5px;
    font-weight: 700;
    cursor: pointer;
}
.btn-tpl-editor-publish:hover { background: var(--color-success); border-color: var(--color-success); color: var(--color-surface); }
</style>

<script src="/assets/vendor/pdfjs/pdf.min.js"></script>
<script>
document.addEventListener('DOMContentLoaded', async () => {
    const rawUrl = <?= json_encode($rawPdfUrl) ?>;
    const catalog = <?= $catalogJson ?>;
    let fields = [];
    try { fields = JSON.parse(document.getElementById('tplFieldsJsonInput').value || '[]'); } catch { fields = []; }
    if (!Array.isArray(fields)) fields = [];

    const canvas = document.getElementById('tplPdfCanvas');
    const frame = document.getElementById('tplPdfFrame');
    const layer = document.getElementById('tplFieldsLayer');
    const listEl = document.getElementById('tplActiveFieldsList');
    const jsonInput = document.getElementById('tplFieldsJsonInput');
    const pageInfo = document.getElementById('tplPageInfo');
    const autoStatus = document.getElementById('tplAutoStatus');

    if (typeof pdfjsLib === 'undefined') return;
    pdfjsLib.GlobalWorkerOptions.workerSrc = '/assets/vendor/pdfjs/pdf.worker.min.js';

    const pdfDoc = await pdfjsLib.getDocument(rawUrl).promise;
    let currentPage = 1;
    let currentPagePtWidth = 595;
    let currentRenderedWidth = 595;
    let isDraggingPin = false;
    const totalPages = pdfDoc.numPages || 1;

    const getPxPerPt = () => {
        const frameWidth = frame.getBoundingClientRect().width || currentRenderedWidth || currentPagePtWidth;
        return frameWidth / Math.max(1, currentPagePtWidth);
    };

    const clampFontPt = (val) => {
        const parsed = parseFloat(val);
        if (!Number.isFinite(parsed)) return 11;
        return Math.round(Math.max(7, Math.min(20, parsed)) * 10) / 10;
    };

    const syncJson = () => {
        jsonInput.value = JSON.stringify(fields);
        renderList();
        renderPins();
    };

    const renderList = () => {
        listEl.innerHTML = '';
        if (fields.length === 0) {
            listEl.innerHTML = '<div class="small text-muted">Belum ada token terpasang. Klik tombol token di atas atau gunakan Deteksi Otomatis.</div>';
            return;
        }
        fields.forEach((f, idx) => {
            const meta = catalog[f.key] || { label: f.key, sample: `{{${f.key}}}` };
            const sizePt = clampFontPt(f.size ?? 11);
            f.size = sizePt;
            const row = document.createElement('div');
            row.className = 'border rounded-3 p-2 bg-light d-flex align-items-center justify-content-between gap-2';

            const infoCol = document.createElement('div');
            infoCol.className = 'small';

            const titleLine = document.createElement('div');
            titleLine.className = 'fw-semibold font-mono';
            titleLine.style.color = 'var(--color-primary)';
            titleLine.appendChild(document.createTextNode(String(meta.sample) + ' '));

            const pageSpan = document.createElement('span');
            pageSpan.className = 'text-muted fw-normal';
            pageSpan.textContent = `(Hal. ${f.page})`;
            titleLine.appendChild(pageSpan);

            const metaLine = document.createElement('div');
            metaLine.className = 'text-muted font-mono tpl-field-meta';
            metaLine.style.fontSize = '11px';
            metaLine.textContent = `x:${(f.x * 100).toFixed(1)}% y:${(f.y * 100).toFixed(1)}% · ${sizePt}pt`;

            infoCol.appendChild(titleLine);
            infoCol.appendChild(metaLine);

            const ctrlCol = document.createElement('div');
            ctrlCol.className = 'd-flex align-items-center gap-1';

            const sizeInput = document.createElement('input');
            sizeInput.type = 'number';
            sizeInput.min = '7';
            sizeInput.max = '20';
            sizeInput.step = '1';
            sizeInput.value = String(sizePt);
            sizeInput.className = 'form-control form-control-sm';
            sizeInput.style.width = '58px';
            sizeInput.title = 'Ukuran huruf (pt)';

            const delBtn = document.createElement('button');
            delBtn.type = 'button';
            delBtn.className = 'btn btn-sm btn-outline-danger';
            delBtn.title = 'Hapus token';
            delBtn.textContent = '\u00d7';

            ctrlCol.appendChild(sizeInput);
            ctrlCol.appendChild(delBtn);
            row.appendChild(infoCol);
            row.appendChild(ctrlCol);

            sizeInput.addEventListener('input', (e) => {
                const raw = String(e.target.value || '').trim();
                if (raw === '') return;
                f.size = clampFontPt(raw);
                jsonInput.value = JSON.stringify(fields);
                if (metaLine) {
                    metaLine.textContent = `x:${(f.x*100).toFixed(1)}% y:${(f.y*100).toFixed(1)}% · ${f.size}pt`;
                }
                renderPins();
            });
            sizeInput.addEventListener('change', (e) => {
                f.size = clampFontPt(e.target.value || '11');
                syncJson();
            });
            row.querySelector('button').addEventListener('click', () => {
                fields.splice(idx, 1);
                syncJson();
            });
            listEl.appendChild(row);
        });
    };

    const renderPins = () => {
        layer.innerHTML = '';
        const pxPerPt = getPxPerPt();
        fields.forEach((f) => {
            if (Number(f.page) !== currentPage) return;
            const meta = catalog[f.key] || { label: f.key, sample: `{{${f.key}}}` };
            const sizePt = clampFontPt(f.size ?? 11);
            const pin = document.createElement('div');
            pin.style.position = 'absolute';
            pin.style.left = `${(f.x * 100).toFixed(4)}%`;
            pin.style.top = `${(f.y * 100).toFixed(4)}%`;
            pin.style.padding = '1px 4px';
            pin.style.background = 'rgba(94, 74, 227, 0.14)';
            pin.style.border = '1.5px dashed #5E4AE3';
            pin.style.borderRadius = '4px';
            pin.style.color = '#0F172A';
            pin.style.fontFamily = 'Helvetica, Arial, sans-serif';
            pin.style.fontSize = `${(sizePt * pxPerPt).toFixed(2)}px`;
            pin.style.lineHeight = '1.05';
            pin.style.fontWeight = '400';
            pin.style.cursor = 'grab';
            pin.style.userSelect = 'none';
            pin.style.webkitUserSelect = 'none';
            pin.style.touchAction = 'none';
            pin.style.whiteSpace = 'nowrap';
            pin.style.willChange = 'transform';
            pin.textContent = meta.sample;

            pin.addEventListener('pointerdown', (e) => {
                if (e.button !== undefined && e.button !== 0 && e.pointerType === 'mouse') return;
                e.preventDefault();
                e.stopPropagation();

                const rect = frame.getBoundingClientRect();
                const frameW = Math.max(1, rect.width);
                const frameH = Math.max(1, rect.height);
                const startX = e.clientX;
                const startY = e.clientY;
                const origX = f.x;
                const origY = f.y;
                const activePointerId = e.pointerId;
                let rafId = 0;
                let pendingDx = 0;
                let pendingDy = 0;

                isDraggingPin = true;
                pin.style.cursor = 'grabbing';
                pin.style.zIndex = '20';
                if (typeof pin.setPointerCapture === 'function' && activePointerId !== undefined) {
                    try { pin.setPointerCapture(activePointerId); } catch {}
                }

                const applyTransform = () => {
                    rafId = 0;
                    pin.style.transform = `translate3d(${pendingDx.toFixed(2)}px, ${pendingDy.toFixed(2)}px, 0)`;
                };

                const onMove = (me) => {
                    if (activePointerId !== undefined && me.pointerId !== undefined && me.pointerId !== activePointerId) return;
                    me.preventDefault();
                    const nextX = Math.max(0, Math.min(0.92, origX + (me.clientX - startX) / frameW));
                    const nextY = Math.max(0, Math.min(0.95, origY + (me.clientY - startY) / frameH));
                    f.x = nextX;
                    f.y = nextY;
                    pendingDx = (nextX - origX) * frameW;
                    pendingDy = (nextY - origY) * frameH;
                    if (!rafId) {
                        rafId = window.requestAnimationFrame(applyTransform);
                    }
                };

                const onUp = (ue) => {
                    if (activePointerId !== undefined && ue && ue.pointerId !== undefined && ue.pointerId !== activePointerId) return;
                    if (rafId) {
                        window.cancelAnimationFrame(rafId);
                        rafId = 0;
                    }
                    pin.style.transform = '';
                    pin.style.cursor = 'grab';
                    pin.style.zIndex = '';
                    window.removeEventListener('pointermove', onMove);
                    window.removeEventListener('pointerup', onUp);
                    window.removeEventListener('pointercancel', onUp);
                    if (typeof pin.releasePointerCapture === 'function' && activePointerId !== undefined) {
                        try {
                            if (pin.hasPointerCapture && pin.hasPointerCapture(activePointerId)) {
                                pin.releasePointerCapture(activePointerId);
                            }
                        } catch {}
                    }
                    isDraggingPin = false;
                    syncJson();
                };

                window.addEventListener('pointermove', onMove, { passive: false });
                window.addEventListener('pointerup', onUp);
                window.addEventListener('pointercancel', onUp);
            });
            layer.appendChild(pin);
        });
    };

    const renderPage = async () => {
        const page = await pdfDoc.getPage(currentPage);
        const vp1 = page.getViewport({ scale: 1.0 });
        currentPagePtWidth = vp1.width || 595;
        const vp = page.getViewport({ scale: 1.25 });
        currentRenderedWidth = Math.floor(vp.width);
        canvas.width = currentRenderedWidth;
        canvas.height = Math.floor(vp.height);
        frame.style.width = `${currentRenderedWidth}px`;
        frame.style.height = 'auto';
        await page.render({ canvasContext: canvas.getContext('2d'), viewport: vp }).promise;
        pageInfo.textContent = `HALAMAN ${currentPage} / ${totalPages}`;
        renderPins();
    };

    const handleResizePins = () => {
        if (!isDraggingPin) renderPins();
    };
    if (typeof ResizeObserver !== 'undefined') {
        new ResizeObserver(handleResizePins).observe(frame);
    } else {
        window.addEventListener('resize', handleResizePins);
    }

    document.getElementById('tplPrevPage').addEventListener('click', () => {
        if (currentPage > 1) { currentPage--; renderPage(); }
    });
    document.getElementById('tplNextPage').addEventListener('click', () => {
        if (currentPage < totalPages) { currentPage++; renderPage(); }
    });

    document.querySelectorAll('.btn-add-tpl-field').forEach((btn) => {
        btn.addEventListener('click', () => {
            const key = btn.getAttribute('data-field-key');
            fields.push({ key, page: currentPage, x: 0.25, y: 0.25 + (fields.length % 6) * 0.05, size: 11 });
            syncJson();
        });
    });

    document.getElementById('btnAutoDetectTplFields').addEventListener('click', async () => {
        const statusBar = document.getElementById('tplAutoStatusBar');
        const setAutoMsg = (msg, found = false) => {
            if (autoStatus) autoStatus.textContent = msg;
            if (statusBar) {
                statusBar.classList.remove('d-none');
                statusBar.classList.toggle('is-found', found);
            }
        };

        setAutoMsg('Memindai teks pada seluruh halaman PDF…', false);
        const detected = [];
        const patterns = [
            { key: 'name',  placeholder: /(\{\{\s*nama\s*\}\}|\[\s*nama\s*\]|\{\s*nama\s*\})/i, label: /^(nama(?:\s+mahasiswa|\s+lengkap)?)\s*:?\s*$/i },
            { key: 'nim',   placeholder: /(\{\{\s*nim\s*\}\}|\[\s*nim\s*\]|\{\s*nim\s*\})/i,   label: /^(nim|npm)\s*:?\s*$/i },
            { key: 'prodi', placeholder: /(\{\{\s*prodi\s*\}\}|\[\s*prodi\s*\]|\{\s*prodi\s*\})/i, label: /^(program\s*studi|prodi|institusi)\s*:?\s*$/i },
            { key: 'kelas', placeholder: /(\{\{\s*kelas\s*\}\}|\[\s*kelas\s*\]|\{\s*kelas\s*\})/i, label: /^(kelas|jabatan)\s*:?\s*$/i },
            { key: 'date',  placeholder: /(\{\{\s*tanggal\s*\}\}|\[\s*tanggal\s*\]|\{\s*tanggal\s*\})/i, label: /^(tanggal(?:\s+pengajuan)?)\s*:?\s*$/i },
            { key: 'email', placeholder: /(\{\{\s*email\s*\}\}|\[\s*email\s*\]|\{\s*email\s*\})/i, label: /^(email(?:\s+kampus)?)\s*:?\s*$/i },
        ];

        for (let p = 1; p <= totalPages; p++) {
            const page = await pdfDoc.getPage(p);
            const vp = page.getViewport({ scale: 1.0 });
            const tc = await page.getTextContent();

            // Kelompokkan span teks per baris Y yang sama (karena di PDF Word/Docs, "Nama" dan ":" sering terpisah span)
            const spans = [];
            for (const item of (tc.items || [])) {
                const str = String(item.str || '').trim();
                if (!str) continue;
                const tx = item.transform || [1, 0, 0, 1, 0, 0];
                const fontH = Math.max(8, Math.abs(tx[3] || 11));
                const xPt = tx[4] || 0;
                const yPtTop = vp.height - (tx[5] || 0) - fontH;
                const wPt = Math.max(4, item.width || (str.length * fontH * 0.5));
                spans.push({ str, x: xPt, y: yPtTop, w: wPt, h: fontH });
            }

            const rows = [];
            spans.sort((a, b) => (a.y - b.y) || (a.x - b.x));
            for (const sp of spans) {
                let row = rows.find((r) => Math.abs(r.y - sp.y) <= Math.max(5, sp.h * 0.55));
                if (!row) {
                    row = { y: sp.y, h: sp.h, items: [] };
                    rows.push(row);
                }
                row.items.push(sp);
            }

            for (const row of rows) {
                row.items.sort((a, b) => a.x - b.x);
                const fullRowText = row.items.map((i) => i.str).join(' ').trim();

                for (const pat of patterns) {
                    // 1. Cek placeholder eksplisit ({{Nama}}, [Nama], dll.)
                    const phItem = row.items.find((it) => pat.placeholder.test(it.str));
                    if (phItem) {
                        detected.push({
                            key: pat.key,
                            page: p,
                            x: Math.max(0.05, Math.min(0.88, phItem.x / vp.width)),
                            y: Math.max(0.04, Math.min(0.94, phItem.y / vp.height)),
                            size: Math.round(Math.max(9, Math.min(13, phItem.h))),
                        });
                        continue;
                    }

                    // 2. Cek label ("Nama", "NIM", "Prodi", dll.) yang diikuti ":" pada baris yang sama dan masih kosong di kanannya
                    const labelIdx = row.items.findIndex((it) => pat.label.test(it.str));
                    if (labelIdx >= 0) {
                        const labelItem = row.items[labelIdx];
                        const hasColonInLabel = labelItem.str.includes(':');
                        let anchorX = labelItem.x + labelItem.w;
                        let valueStartIdx = labelIdx + 1;

                        if (!hasColonInLabel) {
                            const colonIdx = row.items.findIndex((it, idx) => idx > labelIdx && it.str.startsWith(':'));
                            if (colonIdx < 0) continue; // Harus ada tanda ":" pada baris yang sama agar tidak salah mendeteksi paragraf biasa
                            const colonItem = row.items[colonIdx];
                            anchorX = colonItem.x + colonItem.w;
                            valueStartIdx = colonIdx + 1;
                        }

                        // Pastikan di sebelah kanan ":" memang kosong atau hanya garis titik/underscore
                        const rightText = row.items.slice(valueStartIdx).map((it) => it.str).join('').replace(/[._\-\s…]+/g, '');
                        if (rightText.length === 0) {
                            detected.push({
                                key: pat.key,
                                page: p,
                                x: Math.max(0.05, Math.min(0.88, (anchorX + 6) / vp.width)),
                                y: Math.max(0.04, Math.min(0.94, labelItem.y / vp.height)),
                                size: Math.round(Math.max(9, Math.min(13, labelItem.h))),
                            });
                        }
                    } else if (pat.placeholder.test(fullRowText)) {
                        const first = row.items[0];
                        detected.push({
                            key: pat.key,
                            page: p,
                            x: Math.max(0.05, Math.min(0.88, first.x / vp.width)),
                            y: Math.max(0.04, Math.min(0.94, first.y / vp.height)),
                            size: 11,
                        });
                    }
                }
            }
        }

        if (detected.length > 0) {
            fields = detected;
            syncJson();
            setAutoMsg(`${detected.length} posisi token terdeteksi otomatis! Anda dapat menggeser atau menghapus token yang tidak diperlukan.`, true);
        } else {
            setAutoMsg('Penanda/kolom kosong tidak ditemukan — silakan tambah & geser token secara manual.', false);
        }
    });

    renderList();
    await renderPage();
});
</script>
