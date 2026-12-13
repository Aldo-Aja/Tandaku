<?php
$tplList = is_array($templates ?? null) ? $templates : [];
$signersList = is_array($signers ?? null) ? $signers : [];
$categories = [
    'Administrasi Akademik',
    'Kerjasama & Magang',
    'Akademik / Tugas Akhir',
    'Kegiatan & Lomba',
    'Kemahasiswaan',
    'Penelitian',
];
$publishedCount = count(array_filter($tplList, static fn(array $t): bool => !empty($t['is_published'])));
?>
<div class="document-page admin-monitoring-page tpl-admin-page">
    <div class="page-header-strip mb-4">
        <span class="page-eyebrow">MANAJEMEN TEMPLATE PUBLIK</span>
        <h1 class="page-title mb-1">Template Dokumen</h1>
        <p class="page-subtitle mb-0">Unggah PDF template resmi, atur posisi token isian otomatis (<code>{{Nama}}</code>, <code>{{NIM}}</code>, dll.), tinjau hasil pratinjau, lalu terbitkan ke mahasiswa.</p>
    </div>

    <?php partial('alert'); ?>

    <div class="row g-4 align-items-start">
        <!-- Form Unggah Template Baru -->
        <div class="col-lg-5">
            <div class="dashboard-table-card admin-monitoring-card tpl-admin-card">
                <div class="dashboard-table-header">
                    <h2 class="section-card-title mb-0">Unggah Template PDF Baru</h2>
                    <span class="admin-queue-count-pill font-mono"><i class="fa-regular fa-clock me-1" aria-hidden="true"></i>Draf</span>
                </div>

                <form action="/template-admin/store" method="POST" enctype="multipart/form-data" class="tpl-admin-form" id="tplUploadForm">
                    <?= \App\Helpers\Csrf::field() ?>

                    <div class="tpl-field-group">
                        <label for="tplTitle" class="doc-filter-label">Judul Template</label>
                        <input type="text" class="form-control tpl-input" id="tplTitle" name="title" maxlength="200" placeholder="Mis. Surat Pengantar Magang" required>
                    </div>

                    <div class="tpl-field-group">
                        <label for="tplCategory" class="doc-filter-label">Kategori Dokumen</label>
                        <select class="form-select tpl-input" id="tplCategory" name="category">
                            <?php foreach ($categories as $cat): ?>
                                <option value="<?= e($cat) ?>"><?= e($cat) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="tpl-field-group">
                        <label for="tplDesc" class="doc-filter-label">Deskripsi Singkat</label>
                        <textarea class="form-control tpl-input" id="tplDesc" name="description" rows="1" placeholder="Keterangan singkat kegunaan surat template..."></textarea>
                    </div>

                    <!-- Pemilih Penandatangan Khusus Dosen (Dropdown + Badge Urutan 1, 2, 3) -->
                    <div class="tpl-field-group">
                        <div class="d-flex align-items-center justify-content-between mb-1">
                            <label for="dosenDropdownTrigger" class="doc-filter-label mb-0">Penandatangan Bawaan (Khusus Dosen)</label>
                            <span class="small text-muted font-mono" id="selectedDosenCount">0 dipilih</span>
                        </div>

                        <div class="tpl-dosen-dropdown" id="dosenDropdown">
                            <button
                                type="button"
                                class="tpl-dosen-dropdown-trigger"
                                id="dosenDropdownTrigger"
                                aria-expanded="false"
                                aria-haspopup="listbox"
                            >
                                <span id="dosenDropdownLabel" class="is-placeholder">Pilih dosen penandatangan...</span>
                                <i class="fa-solid fa-chevron-down tpl-dosen-chevron" aria-hidden="true"></i>
                            </button>

                            <div class="tpl-dosen-dropdown-menu" id="dosenDropdownMenu" hidden>
                                <div class="tpl-search-wrap mb-2">
                                    <i class="fa-solid fa-magnifying-glass tpl-search-icon" aria-hidden="true"></i>
                                    <input
                                        type="search"
                                        class="form-control tpl-input tpl-search-input"
                                        id="dosenSignerSearch"
                                        placeholder="Cari nama atau jabatan dosen..."
                                        autocomplete="off"
                                    >
                                </div>

                                <div class="tpl-dosen-list" id="dosenSignerList" role="listbox" aria-label="Daftar Dosen Penandatangan">
                                    <?php if (empty($signersList)): ?>
                                        <div class="p-3 text-center small text-muted">Belum ada akun dosen aktif di sistem.</div>
                                    <?php else: ?>
                                        <?php foreach ($signersList as $s): ?>
                                            <?php
                                            $sid = (string) ($s['id'] ?? '');
                                            $sName = (string) ($s['name'] ?? 'Dosen');
                                            $sStage = (string) ($s['stage'] ?? ($s['role'] ?? 'Dosen'));
                                            ?>
                                            <button
                                                type="button"
                                                class="tpl-dosen-item"
                                                data-signer-id="<?= e($sid) ?>"
                                                data-signer-name="<?= e($sName) ?>"
                                                data-signer-stage="<?= e($sStage) ?>"
                                                data-search-text="<?= e(strtolower($sName . ' ' . $sStage)) ?>"
                                                aria-pressed="false"
                                            >
                                                <span class="tpl-dosen-check" aria-hidden="true"><i class="fa-solid fa-check"></i></span>
                                                <span class="tpl-dosen-meta">
                                                    <span class="tpl-dosen-name"><?= e($sName) ?></span>
                                                    <span class="tpl-dosen-stage"><?= e($sStage) ?></span>
                                                </span>
                                                <span class="tpl-dosen-order-badge d-none"></span>
                                            </button>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                    <div id="dosenSearchEmpty" class="p-3 text-center small text-muted d-none">
                                        Nama dosen tidak ditemukan.
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div id="selectedDosenChips" class="tpl-selected-chips mt-2 d-none" aria-live="polite"></div>
                        <div id="selectedDosenHiddenInputs"></div>
                        <div class="form-text mt-1">Klik dropdown untuk memilih dosen sesuai urutan tanda tangan (1, 2, 3...).</div>
                    </div>

                    <div class="tpl-field-group">
                        <label for="tplPdfFile" class="doc-filter-label">Berkas PDF Template (Maks. 2 MB)</label>
                        <input type="file" class="form-control tpl-input" id="tplPdfFile" name="template_pdf" accept=".pdf,application/pdf" required>
                        <div class="form-text">Gunakan token <code>{{Nama}}</code>, <code>{{NIM}}</code>, <code>{{Prodi}}</code>, <code>{{Kelas}}</code>, <code>{{Tanggal}}</code> atau label <code>Nama :</code> di PDF agar terdeteksi otomatis.</div>
                    </div>

                    <button type="submit" class="btn-tpl-primary w-100 mt-2">
                        <i class="fa-solid fa-cloud-arrow-up me-2" aria-hidden="true"></i>Unggah &amp; Atur Posisi Kolom
                    </button>
                </form>
            </div>
        </div>

        <!-- Daftar Template Terdaftar -->
        <div class="col-lg-7">
            <div class="dashboard-table-card document-list-card admin-monitoring-card">
                <div class="dashboard-table-header document-table-header">
                    <h2 class="section-card-title mb-0">Daftar Template Dokumen</h2>
                    <span class="admin-queue-count-pill font-mono"><?= $publishedCount ?> Publik / <?= count($tplList) ?> Total</span>
                </div>

                <?php if (empty($tplList)): ?>
                    <div class="p-4">
                        <?php partial('empty-state', [
                            'title'    => 'Belum ada template unggahan Admin',
                            'subtitle' => 'Unggah berkas PDF template di sebelah kiri untuk mengatur posisi {{Nama}} dkk, pratinjau hasil, dan menerbitkannya ke mahasiswa.',
                        ]); ?>
                    </div>
                <?php else: ?>
                    <div class="table-responsive document-table-responsive">
                        <table class="table document-table admin-monitoring-table mb-0 align-middle">
                            <thead>
                                <tr>
                                    <th scope="col">TEMPLATE</th>
                                    <th scope="col">KOLOM</th>
                                    <th scope="col">STATUS</th>
                                    <th scope="col" class="text-center tpl-col-actions">AKSI</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($tplList as $tpl): ?>
                                    <tr>
                                        <td>
                                            <div class="doc-title-cell"><?= e($tpl['title']) ?></div>
                                            <div class="doc-sub-cell"><?= e($tpl['category']) ?> | <?= e($tpl['updated_display'] ?: $tpl['updated_at']) ?></div>
                                        </td>
                                        <td>
                                            <span class="font-mono small text-muted"><?= count($tpl['fields'] ?? []) ?> token</span>
                                        </td>
                                        <td>
                                            <?php if (!empty($tpl['is_published'])): ?>
                                                <span class="status-badge status-selesai"><i class="fa-solid fa-circle-check me-1" aria-hidden="true"></i>Publik</span>
                                            <?php else: ?>
                                                <span class="status-badge status-menunggu"><i class="fa-regular fa-clock me-1" aria-hidden="true"></i>Draf</span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="text-center tpl-col-actions">
                                            <div class="tpl-action-group">
                                                <a href="/template-admin/editor?id=<?= (int) $tpl['id'] ?>" class="btn-tpl-inline is-edit">
                                                    Atur &amp; Pratinjau
                                                </a>
                                                <form action="/template-admin/publish" method="POST" class="m-0 d-inline-flex">
                                                    <?= \App\Helpers\Csrf::field() ?>
                                                    <input type="hidden" name="id" value="<?= (int) $tpl['id'] ?>">
                                                    <input type="hidden" name="publish" value="<?= !empty($tpl['is_published']) ? '0' : '1' ?>">
                                                    <button type="submit" class="btn-tpl-inline is-toggle <?= !empty($tpl['is_published']) ? 'is-muted' : 'is-publish' ?>">
                                                        <?= !empty($tpl['is_published']) ? 'Tarik' : 'Terbitkan' ?>
                                                    </button>
                                                </form>
                                                <form action="/template-admin/delete" method="POST" class="m-0 d-inline-flex" onsubmit="return confirm('Hapus template ini?');">
                                                    <?= \App\Helpers\Csrf::field() ?>
                                                    <input type="hidden" name="id" value="<?= (int) $tpl['id'] ?>">
                                                    <button type="submit" class="btn-tpl-inline is-danger is-icon" title="Hapus template" aria-label="Hapus template">
                                                        <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                                            <path d="M3 6h18"/>
                                                            <path d="M8 6V4a1 1 0 0 1 1-1h6a1 1 0 0 1 1 1v2"/>
                                                            <path d="M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6"/>
                                                            <line x1="10" y1="11" x2="10" y2="17"/>
                                                            <line x1="14" y1="11" x2="14" y2="17"/>
                                                        </svg>
                                                    </button>
                                                </form>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<style>
.tpl-admin-card { padding: 0; overflow: visible; }
.tpl-admin-form { padding: 16px 24px 24px; }
.tpl-admin-page .document-table .tpl-col-actions {
    width: 1%;
    white-space: nowrap;
    padding-left: 20px;
    padding-right: 24px;
}
.tpl-admin-page .status-badge i,
.tpl-admin-page .admin-queue-count-pill i {
    font-size: 13.5px;
    line-height: 1;
}
.tpl-field-group { margin-bottom: 12px; }
.tpl-input {
    border: 1px solid var(--color-border);
    border-radius: 10px;
    font-size: 14px;
    padding: 9px 12px;
    color: var(--color-text);
}
.tpl-input:focus {
    border-color: var(--color-primary);
    box-shadow: none;
}
.tpl-dosen-dropdown { position: relative; }
.tpl-dosen-dropdown-trigger {
    width: 100%;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 8px;
    padding: 9px 12px;
    border: 1px solid var(--color-border);
    border-radius: 10px;
    background: var(--color-surface);
    font-size: 14px;
    color: var(--color-text);
    text-align: left;
    cursor: pointer;
    transition: border-color 0.15s ease, box-shadow 0.15s ease;
}
.tpl-dosen-dropdown-trigger .is-placeholder { color: var(--color-text-muted); }
.tpl-dosen-dropdown.is-open .tpl-dosen-dropdown-trigger,
.tpl-dosen-dropdown-trigger:focus-visible {
    outline: none;
    border-color: var(--color-primary);
    box-shadow: none;
}
.tpl-dosen-chevron {
    font-size: 12px;
    color: var(--color-text-muted);
    transition: transform 0.18s ease;
    flex-shrink: 0;
}
.tpl-dosen-dropdown.is-open .tpl-dosen-chevron { transform: rotate(180deg); }
.tpl-dosen-dropdown-menu {
    position: absolute;
    top: calc(100% + 6px);
    left: 0;
    right: 0;
    z-index: 40;
    background: var(--color-surface);
    border: 1px solid var(--color-primary-border);
    border-radius: 10px;
    box-shadow: none;
    padding: 8px;
}
.tpl-search-wrap { position: relative; }
.tpl-search-icon {
    position: absolute;
    left: 12px;
    top: 50%;
    transform: translateY(-50%);
    color: var(--color-text-faint);
    font-size: 13px;
    pointer-events: none;
}
.tpl-search-input { padding-left: 34px; }
.tpl-selected-chips { display: flex; flex-wrap: wrap; gap: 6px; }
.tpl-selected-chip {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    text-align: center;
    line-height: 1.2;
    gap: 6px;
    background: var(--color-primary-soft);
    color: var(--color-primary);
    border: 1px solid var(--color-primary-border);
    border-radius: 6px;
    padding: 4px 10px;
    font-size: 12px;
    font-weight: 600;
}
.tpl-selected-chip button {
    border: none;
    background: transparent;
    color: var(--color-primary);
    padding: 0;
    line-height: 1;
    cursor: pointer;
    font-size: 14px;
}
.tpl-dosen-list {
    border: 1px solid var(--color-border);
    border-radius: 8px;
    max-height: 196px;
    overflow-y: auto;
    background: var(--color-surface);
}
.tpl-dosen-item {
    width: 100%;
    display: flex;
    align-items: center;
    gap: 10px;
    padding: 8px 10px;
    border: none;
    border-bottom: 1px solid var(--color-bg-app);
    background: var(--color-surface);
    text-align: left;
    cursor: pointer;
    transition: background-color 0.15s ease;
}
.tpl-dosen-item:last-child { border-bottom: none; }
.tpl-dosen-item:hover { background: var(--color-bg-app); }
.tpl-dosen-item.is-selected { background: var(--color-primary-soft); }
.tpl-dosen-check {
    width: 18px;
    height: 18px;
    border-radius: 5px;
    border: 1.5px solid var(--color-primary-border);
    display: inline-flex;
    align-items: center;
    justify-content: center;
    font-size: 10px;
    color: transparent;
    flex-shrink: 0;
}
.tpl-dosen-item.is-selected .tpl-dosen-check {
    background: var(--color-primary);
    border-color: var(--color-primary);
    color: var(--color-surface);
}
.tpl-dosen-meta { display: flex; flex-direction: column; min-width: 0; flex: 1; }
.tpl-dosen-name { font-size: 13px; font-weight: 600; color: var(--color-text); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.tpl-dosen-stage { font-size: 11.5px; color: var(--color-text-muted); }
.tpl-dosen-order-badge {
    min-width: 22px;
    height: 22px;
    border-radius: 6px;
    background: var(--color-primary);
    color: var(--color-surface);
    font-size: 11px;
    font-weight: 700;
    line-height: 1;
    text-align: center;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    padding: 0 6px;
}
.btn-tpl-primary {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    height: 42px;
    padding: 0 18px;
    border: none;
    border-radius: 10px;
    background: var(--color-primary);
    color: var(--color-surface);
    font-size: 14px;
    font-weight: 600;
    cursor: pointer;
    transition: background-color 0.15s ease;
}
.btn-tpl-primary:hover { background: var(--color-primary-hover); color: var(--color-surface); }
.tpl-action-group {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 6px;
    flex-wrap: nowrap;
}
.btn-tpl-inline {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    height: 34px;
    padding: 0 12px;
    border-radius: 8px;
    font-size: 12.5px;
    font-weight: 600;
    line-height: 1;
    border: 1px solid var(--color-border-strong);
    background: var(--color-surface);
    color: var(--color-text);
    text-decoration: none;
    white-space: nowrap;
    cursor: pointer;
    transition: border-color 0.15s ease, background-color 0.15s ease, color 0.15s ease;
}
.btn-tpl-inline.is-edit:hover { border-color: var(--color-primary); color: var(--color-primary); background: var(--color-primary-soft); }
.btn-tpl-inline.is-toggle { min-width: 86px; }
.btn-tpl-inline.is-muted:hover { border-color: var(--color-primary); color: var(--color-primary); }
.btn-tpl-inline.is-publish { background: var(--color-success-bg); border-color: var(--color-success-border); color: var(--color-success-text); }
.btn-tpl-inline.is-publish:hover { background: #DCFCE7; border-color: var(--color-success); }
.btn-tpl-inline.is-danger { background: var(--color-danger-bg); border-color: var(--color-danger-border); color: var(--color-danger-text); }
.btn-tpl-inline.is-danger:hover { background: #FEE2E2; border-color: var(--color-danger); color: var(--color-danger); }
.btn-tpl-inline.is-icon { width: 36px; height: 34px; padding: 0; flex-shrink: 0; }
</style>

<script>
document.addEventListener('DOMContentLoaded', () => {
    const dropdown = document.getElementById('dosenDropdown');
    const trigger = document.getElementById('dosenDropdownTrigger');
    const menu = document.getElementById('dosenDropdownMenu');
    const dropdownLabel = document.getElementById('dosenDropdownLabel');
    const searchInput = document.getElementById('dosenSignerSearch');
    const items = Array.from(document.querySelectorAll('#dosenSignerList .tpl-dosen-item'));
    const emptyEl = document.getElementById('dosenSearchEmpty');
    const chipsEl = document.getElementById('selectedDosenChips');
    const hiddenWrap = document.getElementById('selectedDosenHiddenInputs');
    const countEl = document.getElementById('selectedDosenCount');
    const selectedOrder = [];

    const setDropdownOpen = (open) => {
        if (!dropdown || !trigger || !menu) return;
        dropdown.classList.toggle('is-open', open);
        menu.hidden = !open;
        trigger.setAttribute('aria-expanded', open ? 'true' : 'false');
        if (open && searchInput) {
            setTimeout(() => searchInput.focus(), 10);
        }
    };

    if (trigger && menu) {
        trigger.addEventListener('click', (e) => {
            e.stopPropagation();
            setDropdownOpen(menu.hidden);
        });
    }

    document.addEventListener('click', (e) => {
        if (dropdown && menu && !menu.hidden && !dropdown.contains(e.target)) {
            setDropdownOpen(false);
        }
    });

    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape' && menu && !menu.hidden) {
            setDropdownOpen(false);
            if (trigger) trigger.focus();
        }
    });

    const syncSelectionUI = () => {
        if (countEl) countEl.textContent = `${selectedOrder.length} dipilih`;
        if (dropdownLabel) {
            dropdownLabel.textContent = selectedOrder.length > 0
                ? `${selectedOrder.length} dosen dipilih, klik untuk ubah`
                : 'Pilih dosen penandatangan...';
            dropdownLabel.classList.toggle('is-placeholder', selectedOrder.length === 0);
        }
        if (chipsEl) {
            chipsEl.replaceChildren();
            chipsEl.classList.toggle('d-none', selectedOrder.length === 0);
        }
        if (hiddenWrap) hiddenWrap.replaceChildren();

        selectedOrder.forEach((id, idx) => {
            const btn = items.find((el) => el.getAttribute('data-signer-id') === id);
            if (!btn) return;
            const name = btn.getAttribute('data-signer-name') || 'Dosen';

            if (hiddenWrap) {
                const hidden = document.createElement('input');
                hidden.type = 'hidden';
                hidden.name = 'signer_ids[]';
                hidden.value = id;
                hiddenWrap.appendChild(hidden);
            }

            if (chipsEl) {
                const chip = document.createElement('span');
                chip.className = 'tpl-selected-chip';

                const labelSpan = document.createElement('span');
                labelSpan.textContent = `${idx + 1}. ${name}`;

                const removeBtn = document.createElement('button');
                removeBtn.type = 'button';
                removeBtn.setAttribute('aria-label', `Hapus ${name}`);
                removeBtn.textContent = '×';
                removeBtn.addEventListener('click', (e) => {
                    e.stopPropagation();
                    const pos = selectedOrder.indexOf(id);
                    if (pos >= 0) selectedOrder.splice(pos, 1);
                    syncSelectionUI();
                });

                chip.appendChild(labelSpan);
                chip.appendChild(removeBtn);
                chipsEl.appendChild(chip);
            }
        });

        items.forEach((el) => {
            const id = el.getAttribute('data-signer-id') || '';
            const idx = selectedOrder.indexOf(id);
            const isSel = idx >= 0;
            el.classList.toggle('is-selected', isSel);
            el.setAttribute('aria-pressed', isSel ? 'true' : 'false');
            const badge = el.querySelector('.tpl-dosen-order-badge');
            if (badge) {
                badge.textContent = isSel ? String(idx + 1) : '';
                badge.classList.toggle('d-none', !isSel);
            }
        });
    };

    items.forEach((el) => {
        el.addEventListener('click', () => {
            const id = el.getAttribute('data-signer-id') || '';
            if (!id) return;
            const idx = selectedOrder.indexOf(id);
            if (idx >= 0) selectedOrder.splice(idx, 1);
            else selectedOrder.push(id);
            syncSelectionUI();
        });
    });

    if (searchInput) {
        searchInput.addEventListener('input', () => {
            const q = searchInput.value.trim().toLowerCase();
            let visibleCount = 0;
            items.forEach((el) => {
                const hay = el.getAttribute('data-search-text') || '';
                const show = q === '' || hay.includes(q);
                el.classList.toggle('d-none', !show);
                if (show) visibleCount++;
            });
            if (emptyEl) emptyEl.classList.toggle('d-none', visibleCount > 0);
        });
    }

    syncSelectionUI();
});
</script>
