<?php
declare(strict_types=1);

/**
 * Halaman Master TTD & PIN (Figma Section 34:11024 — Frames 1, 2, 3).
 */
$sigState = $signatureState ?? [
    'preview_src' => '',
    'is_default'  => false,
    'active_cert' => null,
    'history'     => [],
];

$previewSrc = (string) ($sigState['preview_src'] ?? '');
$activeCert = is_array($sigState['active_cert'] ?? null) ? $sigState['active_cert'] : null;
$certHistory = is_array($sigState['history'] ?? null) ? $sigState['history'] : [];

$pag = $pagination ?? [
    'total'       => count($documents ?? []),
    'total_all'   => count($documents ?? []),
    'per_page'    => 10,
    'per_options' => [5, 10, 25, 50],
    'page'        => 1,
    'total_pages' => 1,
    'from'        => !empty($documents) ? 1 : 0,
    'to'          => count($documents ?? []),
    'sort'        => 'desc',
];

$activeFilters = $filters ?? [
    'status'    => '',
    'category'  => '',
    'date_from' => '',
    'date_to'   => '',
    'q'         => '',
];

$preservedParams = array_filter([
    'status'    => $activeFilters['status'] ?? '',
    'category'  => $activeFilters['category'] ?? '',
    'date_from' => $activeFilters['date_from'] ?? '',
    'date_to'   => $activeFilters['date_to'] ?? '',
    'q'         => $activeFilters['q'] ?? '',
], static fn($val): bool => $val !== '');

$buildMasterUrl = static function (array $overrides) use ($pag, $preservedParams): string {
    $params = array_merge($preservedParams, [
        'page'     => (int) ($pag['page'] ?? 1),
        'per_page' => (int) ($pag['per_page'] ?? 10),
        'sort'     => (string) ($pag['sort'] ?? 'desc'),
    ], $overrides);

    $clean = [];
    foreach ($params as $k => $v) {
        if ($v !== '' && $v !== null) {
            $clean[$k] = $v;
        }
    }

    return '/master-ttd?' . http_build_query($clean);
};

$nextSort = ($pag['sort'] ?? 'desc') === 'asc' ? 'desc' : 'asc';
$sortUrl = $buildMasterUrl(['sort' => $nextSort, 'page' => 1]);
$resetUrl = ((int) ($pag['per_page'] ?? 10) !== 10)
    ? '/master-ttd?' . http_build_query(['per_page' => (int) $pag['per_page']])
    : '/master-ttd';
$clearSearchUrl = $buildMasterUrl(['q' => '', 'page' => 1]);
$isTableFilled = count($documents ?? []) >= 8;

$statusOptions = [
    'MENUNGGU TTD' => 'Menunggu TTD',
    'PERLU REVISI' => 'Perlu Revisi',
    'DIPROSES'     => 'Diproses',
    'SELESAI'      => 'Selesai',
];

$todayIso = date('Y-m-d');
$maxValidUntilIso = date('Y-m-d', strtotime('+1825 days'));
$defaultValidUntil = isset($oldValidUntil) && is_string($oldValidUntil) && $oldValidUntil !== ''
    ? $oldValidUntil
    : (string) ($activeCert['valid_until'] ?? date('Y-m-d', strtotime('+180 days')));

$activeModal = isset($openModal) && is_string($openModal) ? $openModal : '';
$activeModalError = isset($modalError) && is_string($modalError) ? $modalError : '';
?>
<div class="master-ttd-page" data-open-modal="<?= e($activeModal) ?>">
    <!-- Header Halaman Master TTD & PIN (Figma 34:11520) -->
    <header class="master-ttd-header mb-4">
        <span class="page-eyebrow">PENGELOLAAN TANDA TANGAN DIGITAL &amp; KEAMANAN</span>
        <h1 class="page-title mb-1">Master TTD &amp; PIN</h1>
        <p class="page-subtitle mb-0"><?= e($userName ?? 'Pengguna') ?> | Jurusan Teknik Informatika &amp; Komputer PNJ</p>
        <div class="master-ttd-divider" aria-hidden="true"></div>
    </header>

    <!-- 3 Kartu Atas: Tanda Tangan, PIN, Masa Aktif TTD (Figma 34:11527) -->
    <section class="master-ttd-cards-grid mb-4" aria-label="Ringkasan Tanda Tangan, PIN, dan Masa Aktif">
        <!-- Kartu 1: Tanda Tangan -->
        <article class="master-ttd-card">
            <div class="master-ttd-card-top">
                <div class="master-ttd-card-head">
                    <h2 class="master-ttd-card-title">Tanda Tangan</h2>
                    <p class="master-ttd-card-subtitle mb-0">
                        Pratinjau tanda tangan digital aktif untuk pengesahan dokumen.
                    </p>
                </div>

                <div class="master-ttd-preview-box">
                    <?php if ($previewSrc !== ''): ?>
                        <img
                            src="<?= e($previewSrc) ?>"
                            alt="Pratinjau tanda tangan digital aktif milik <?= e($userName ?? 'Pengguna') ?>"
                            class="master-ttd-preview-img"
                            id="activeSignaturePreview"
                        >
                    <?php else: ?>
                        <div class="master-ttd-preview-empty" id="activeSignaturePreviewEmpty">
                            <i class="fa-solid fa-pen-nib mb-2" aria-hidden="true"></i>
                            <span>Belum ada TTD tersimpan. Klik <strong>Update TTD</strong> untuk menggambar.</span>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <button
                type="button"
                class="btn-master-card-cta"
                id="btnOpenUpdateTtd"
                data-bs-toggle="modal"
                data-bs-target="#updateTtdModal"
            >
                Update TTD
            </button>
        </article>

        <!-- Kartu 2: PIN -->
        <article class="master-ttd-card">
            <div class="master-ttd-card-top">
                <div class="master-ttd-card-head">
                    <h2 class="master-ttd-card-title">PIN</h2>
                    <p class="master-ttd-card-subtitle mb-0">
                        PIN 6-digit digunakan untuk otorisasi setiap pengesahan dokumen.
                    </p>
                </div>

                <div class="master-ttd-pin-group">
                    <span class="master-ttd-pin-label" id="currentPinLabel">PIN saat ini</span>
                    <div
                        class="master-ttd-pin-display"
                        aria-labelledby="currentPinLabel"
                    >
                        <span aria-hidden="true">&bull; &bull; &bull; &bull; &bull; &bull;</span>
                        <span class="visually-hidden">Tersimpan dan disembunyikan</span>
                    </div>
                </div>
            </div>

            <button
                type="button"
                class="btn-master-card-cta"
                id="btnOpenUpdatePin"
                data-bs-toggle="modal"
                data-bs-target="#updatePinModal"
            >
                Update PIN
            </button>
        </article>

        <!-- Kartu 3: Masa Aktif TTD -->
        <article class="master-ttd-card">
            <div class="master-ttd-card-top">
                <div class="master-ttd-card-head">
                    <h2 class="master-ttd-card-title">Masa Aktif TTD</h2>
                    <p class="master-ttd-card-subtitle mb-0">
                        Status sertifikat dan riwayat masa berlaku tanda tangan.
                    </p>
                </div>

                <div class="master-ttd-cert-list">
                    <?php if ($activeCert !== null): ?>
                        <div class="master-ttd-cert-item is-active">
                            <div class="master-ttd-cert-row">
                                <span class="master-ttd-cert-badge is-active"><?= e((string) $activeCert['badge']) ?></span>
                                <span class="master-ttd-cert-title"><?= e((string) $activeCert['title']) ?></span>
                            </div>
                            <p class="master-ttd-cert-sub mb-0"><?= e((string) $activeCert['subtitle']) ?></p>
                        </div>
                    <?php else: ?>
                        <div class="master-ttd-cert-item is-inactive">
                            <div class="master-ttd-cert-row">
                                <span class="master-ttd-cert-badge is-inactive">NonAktif</span>
                                <span class="master-ttd-cert-title">Masa Aktif Sertifikat TTD</span>
                            </div>
                            <p class="master-ttd-cert-sub mb-0">Belum ada sertifikat aktif. Silakan perbarui TTD.</p>
                        </div>
                    <?php endif; ?>

                    <?php foreach ($certHistory as $hist): ?>
                        <div class="master-ttd-cert-item is-inactive">
                            <div class="master-ttd-cert-row">
                                <span class="master-ttd-cert-badge is-inactive"><?= e((string) ($hist['badge'] ?? 'NonAktif')) ?></span>
                                <span class="master-ttd-cert-title"><?= e((string) ($hist['title'] ?? 'Masa Aktif Sertifikat TTD')) ?></span>
                            </div>
                            <p class="master-ttd-cert-sub mb-0"><?= e((string) ($hist['subtitle'] ?? '')) ?></p>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </article>
    </section>

    <!-- Tabel Bawah: Riwayat Pembubuhan (Figma 34:11578) -->
    <section class="dashboard-table-card document-list-card" aria-labelledby="riwayatPembubuhanTitle">
        <div class="dashboard-table-header document-table-header">
            <div class="d-flex align-items-center flex-wrap gap-2">
                <h2 class="section-card-title mb-0" id="riwayatPembubuhanTitle">Riwayat Pembubuhan</h2>
                <?php if (($activeFilters['q'] ?? '') !== ''): ?>
                    <a href="<?= e($clearSearchUrl) ?>" class="doc-search-chip" title="Hapus kata kunci pencarian">
                        <span>Pencarian: &ldquo;<?= e($activeFilters['q']) ?>&rdquo;</span>
                        <i class="fa-solid fa-xmark" aria-hidden="true"></i>
                    </a>
                <?php endif; ?>
            </div>
        </div>

        <!-- Bar Filter: STATUS, Kategori, Dari Tanggal, Sampai Tanggal, Reset -->
        <form method="get" action="/master-ttd" class="document-filter-bar" aria-label="Filter riwayat pembubuhan">
            <input type="hidden" name="sort" value="<?= e((string) ($pag['sort'] ?? 'desc')) ?>">
            <input type="hidden" name="per_page" value="<?= (int) ($pag['per_page'] ?? 10) ?>">
            <?php if (($activeFilters['q'] ?? '') !== ''): ?>
                <input type="hidden" name="q" value="<?= e($activeFilters['q']) ?>">
            <?php endif; ?>

            <div class="doc-filter-group">
                <label for="filterStatus" class="doc-filter-label">STATUS</label>
                <select name="status" id="filterStatus" class="doc-filter-select" onchange="this.form.submit()">
                    <option value="">Semua Status</option>
                    <?php foreach ($statusOptions as $val => $label): ?>
                        <option value="<?= e($val) ?>" <?= ($activeFilters['status'] ?? '') === $val ? 'selected' : '' ?>>
                            <?= e($label) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="doc-filter-group">
                <label for="filterCategory" class="doc-filter-label">Kategori</label>
                <select name="category" id="filterCategory" class="doc-filter-select doc-filter-select-wide" onchange="this.form.submit()">
                    <option value="">Semua Kategori</option>
                    <?php foreach ($categories ?? [] as $cat): ?>
                        <option value="<?= e($cat) ?>" <?= ($activeFilters['category'] ?? '') === $cat ? 'selected' : '' ?>>
                            <?= e($cat) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="doc-filter-group">
                <label for="filterDateFrom" class="doc-filter-label">Dari Tanggal</label>
                <input
                    type="date"
                    name="date_from"
                    id="filterDateFrom"
                    class="doc-filter-date"
                    value="<?= e($activeFilters['date_from'] ?? '') ?>"
                    onchange="this.form.submit()"
                >
            </div>

            <div class="doc-filter-group">
                <label for="filterDateTo" class="doc-filter-label">Sampai Tanggal</label>
                <input
                    type="date"
                    name="date_to"
                    id="filterDateTo"
                    class="doc-filter-date"
                    value="<?= e($activeFilters['date_to'] ?? '') ?>"
                    onchange="this.form.submit()"
                >
            </div>

            <div class="doc-filter-actions">
                <a href="<?= e($resetUrl) ?>" class="btn-doc-filter-reset">Reset</a>
            </div>
        </form>

        <div class="table-responsive document-table-responsive">
            <table class="table document-table <?= $isTableFilled ? 'is-table-filled' : '' ?> mb-0 align-middle">
                <thead>
                    <tr>
                        <th scope="col" style="width: 46%;">DOKUMEN</th>
                        <th scope="col" style="width: 24%;" aria-sort="<?= ($pag['sort'] ?? 'desc') === 'asc' ? 'ascending' : 'descending' ?>">
                            <a href="<?= e($sortUrl) ?>" class="table-sort-trigger" title="Urutkan berdasarkan tanggal pembubuhan">
                                <span>DIBUBUHI PADA</span>
                                <i class="fa-solid fa-chevron-down table-sort-icon <?= ($pag['sort'] ?? 'desc') === 'asc' ? 'is-asc' : '' ?>" aria-hidden="true"></i>
                            </a>
                        </th>
                        <th scope="col" style="width: 30%;">PENGIRIM</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($documents)): ?>
                        <tr>
                            <td colspan="3" class="document-empty-cell">
                                <?php
                                $emptySubtitle = !empty($hasFilters)
                                    ? 'Tidak ada riwayat pembubuhan yang sesuai dengan filter atau pencarian saat ini.'
                                    : 'Belum ada riwayat pembubuhan tanda tangan digital.';
                                partial('empty-state', [
                                    'title'      => 'Belum Ada File',
                                    'subtitle'   => $emptySubtitle,
                                    'resetUrl'   => !empty($hasFilters) ? $resetUrl : '',
                                    'resetLabel' => 'Reset Filter',
                                ]);
                                ?>
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($documents as $doc): ?>
                            <tr>
                                <td>
                                    <a href="/pelacakan/detail?id=<?= e(rawurlencode((string) $doc['id'])) ?>" class="doc-title doc-title-link">
                                        <?= e((string) $doc['title']) ?>
                                    </a>
                                    <div class="doc-meta font-mono">
                                        <?= e((string) $doc['id']) ?> | <?= e((string) $doc['version']) ?>
                                    </div>
                                </td>

                                <td class="doc-date font-mono">
                                    <?= e((string) ($doc['signed_at'] ?? $doc['submitted_at'])) ?>
                                </td>

                                <td class="doc-sender">
                                    <?= e((string) ($doc['owner'] ?? 'Pengaju')) ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <?php partial('table-pagination', [
            'pagination'  => $pag,
            'basePath'    => '/master-ttd',
            'queryParams' => $preservedParams,
            'selectId'    => 'masterTtdPerPage',
            'ariaLabel'   => 'Navigasi halaman riwayat pembubuhan',
        ]); ?>
    </section>
</div>

<!-- Modal Update TTD (Figma 34:11229) -->
<div class="modal fade" id="updateTtdModal" tabindex="-1" aria-labelledby="updateTtdModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered master-ttd-modal-dialog">
        <div class="modal-content master-modal-content">
            <form action="/master-ttd/ttd" method="POST" id="updateTtdForm" novalidate>
                <?= \App\Helpers\Csrf::field() ?>
                <input type="hidden" name="signature_data" id="ttdSignatureData" value="">

                <div class="master-modal-body">
                    <div class="master-modal-head">
                        <h2 class="master-modal-title" id="updateTtdModalLabel">Tanda Tangan</h2>
                        <p class="master-modal-subtitle mb-0">
                            Goreskan tanda tangan digital baru pada kanvas di bawah ini.
                        </p>
                    </div>

                    <div class="master-ttd-canvas-wrap" id="ttdCanvasWrapper">
                        <canvas
                            id="ttdSignatureCanvas"
                            class="master-ttd-canvas"
                            width="598"
                            height="241"
                            aria-label="Kanvas gambar tanda tangan digital"
                        ></canvas>
                        <div class="master-ttd-canvas-placeholder" id="ttdCanvasPlaceholder" aria-hidden="true">
                            Goreskan tanda tangan Anda di sini
                        </div>
                    </div>

                    <div class="master-modal-field-group">
                        <label for="ttdValidUntil" class="master-modal-field-label">Berlaku Sampai Tanggal</label>
                        <input
                            type="date"
                            name="valid_until"
                            id="ttdValidUntil"
                            class="form-control master-ttd-date-input"
                            min="<?= e($todayIso) ?>"
                            max="<?= e($maxValidUntilIso) ?>"
                            value="<?= e($defaultValidUntil) ?>"
                            aria-describedby="ttdModalError"
                            required
                        >
                    </div>

                    <div class="master-modal-field-group">
                        <span class="master-modal-field-label" id="ttdModalPinLabel">Masukkan PIN 6-Digit</span>
                        <?php partial('pin-input', [
                            'pinState'        => 'empty',
                            'inputPrefix'     => 'ttdPinDigit',
                            'hiddenInputId'   => 'ttdCombinedPinInput',
                            'hiddenInputName' => 'pin',
                            'digitsInputName' => 'pin_digits[]',
                            'errorId'         => 'ttdModalError',
                            'groupLabelId'    => 'ttdModalPinLabel',
                        ]); ?>
                    </div>

                    <div
                        class="signing-validation-error <?= ($activeModal === 'ttd' && $activeModalError !== '') ? '' : 'd-none' ?>"
                        id="ttdModalError"
                        role="alert"
                    ><?= ($activeModal === 'ttd' && $activeModalError !== '') ? e($activeModalError) : '' ?></div>

                    <div class="master-ttd-modal-actions">
                        <button type="button" class="btn-master-primary-sm" id="btnClearTtdCanvas">
                            Bersihkan Canvas
                        </button>

                        <div class="master-modal-actions-right">
                            <button type="button" class="btn-master-secondary-sm" data-bs-dismiss="modal">
                                Batal
                            </button>
                            <button type="submit" class="btn-master-primary-sm" id="btnSaveTtd">
                                Simpan
                            </button>
                        </div>
                    </div>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Modal Update PIN (Figma 34:11471) -->
<div class="modal fade" id="updatePinModal" tabindex="-1" aria-labelledby="updatePinModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered master-pin-modal-dialog">
        <div class="modal-content master-modal-content">
            <form action="/master-ttd/pin" method="POST" id="updatePinForm" novalidate>
                <?= \App\Helpers\Csrf::field() ?>

                <div class="master-modal-body master-pin-modal-body">
                    <div class="master-modal-head">
                        <h2 class="master-modal-title" id="updatePinModalLabel">Update PIN</h2>
                        <p class="master-modal-subtitle mb-0">
                            Perbarui PIN 6-digit keamanan penandatangan Anda.
                        </p>
                    </div>

                    <div class="master-pin-fields-stack">
                        <div class="master-modal-field-group">
                            <span class="master-modal-field-label" id="oldPinGroupLabel">Masukkan PIN Sebelumnya</span>
                            <?php partial('pin-input', [
                                'pinState'        => 'empty',
                                'inputPrefix'     => 'oldPinDigit',
                                'hiddenInputId'   => 'oldPinInput',
                                'hiddenInputName' => 'old_pin',
                                'digitsInputName' => 'old_pin_digits[]',
                                'errorId'         => 'pinModalError',
                                'groupLabelId'    => 'oldPinGroupLabel',
                            ]); ?>
                        </div>

                        <div class="master-modal-field-group">
                            <span class="master-modal-field-label" id="newPinGroupLabel">Masukkan PIN Terbaru</span>
                            <?php partial('pin-input', [
                                'pinState'        => 'empty',
                                'inputPrefix'     => 'newPinDigit',
                                'hiddenInputId'   => 'newPinInput',
                                'hiddenInputName' => 'new_pin',
                                'digitsInputName' => 'new_pin_digits[]',
                                'errorId'         => 'pinModalError',
                                'groupLabelId'    => 'newPinGroupLabel',
                            ]); ?>
                        </div>

                        <div class="master-modal-field-group">
                            <span class="master-modal-field-label" id="confirmPinGroupLabel">Masukkan PIN Terbaru Verifikasi</span>
                            <?php partial('pin-input', [
                                'pinState'        => 'empty',
                                'inputPrefix'     => 'confirmPinDigit',
                                'hiddenInputId'   => 'confirmPinInput',
                                'hiddenInputName' => 'confirm_pin',
                                'digitsInputName' => 'confirm_pin_digits[]',
                                'errorId'         => 'pinModalError',
                                'groupLabelId'    => 'confirmPinGroupLabel',
                            ]); ?>
                        </div>
                    </div>

                    <div
                        class="signing-validation-error <?= ($activeModal === 'pin' && $activeModalError !== '') ? '' : 'd-none' ?>"
                        id="pinModalError"
                        role="alert"
                    ><?= ($activeModal === 'pin' && $activeModalError !== '') ? e($activeModalError) : '' ?></div>

                    <div class="master-pin-modal-actions">
                        <button type="button" class="btn-master-secondary-sm" data-bs-dismiss="modal">
                            Batal
                        </button>
                        <button type="submit" class="btn-master-primary-sm" id="btnSavePin">
                            Simpan
                        </button>
                    </div>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const pageRoot = document.querySelector('.master-ttd-page');

    // 1. Inisialisasi seluruh grup input PIN 6-digit
    function initPinGroup(groupEl) {
        const inputs = Array.from(groupEl.querySelectorAll('.pin-digit-box'));
        const hiddenId = groupEl.getAttribute('data-hidden-target');
        const hiddenInput = hiddenId ? document.getElementById(hiddenId) : groupEl.querySelector('input[type="hidden"]');

        function sync(activeIdx) {
            let combined = '';
            let firstEmpty = -1;
            inputs.forEach(function (inp, idx) {
                const clean = String(inp.value || '').replace(/\D+/g, '').slice(0, 1);
                inp.value = clean;
                combined += clean;
                if (clean === '' && firstEmpty === -1) {
                    firstEmpty = idx;
                }
            });

            const complete = (combined.length === 6 && inputs.length === 6);
            const focusIdx = (typeof activeIdx === 'number' && activeIdx >= 0)
                ? activeIdx
                : (firstEmpty !== -1 ? firstEmpty : inputs.length - 1);

            if (hiddenInput) {
                hiddenInput.value = combined;
            }
            groupEl.classList.toggle('is-pin-complete', complete);

            inputs.forEach(function (inp, idx) {
                const hasVal = inp.value !== '';
                inp.classList.toggle('is-filled', hasVal);
                inp.classList.toggle('is-pin-complete', complete);
                inp.classList.toggle('is-active-box', !complete && idx === focusIdx);
            });

            return combined;
        }

        inputs.forEach(function (inp, idx) {
            inp.addEventListener('focus', function () {
                sync(idx);
            });

            inp.addEventListener('input', function () {
                const raw = String(inp.value || '').replace(/\D+/g, '');
                if (raw.length > 1) {
                    for (let k = 0; k < raw.length && (idx + k) < inputs.length; k++) {
                        inputs[idx + k].value = raw.charAt(k);
                    }
                    const nextIdx = Math.min(inputs.length - 1, idx + raw.length);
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
                const pasted = (e.clipboardData && typeof e.clipboardData.getData === 'function')
                    ? e.clipboardData.getData('text')
                    : '';
                const digits = String(pasted || '').replace(/\D+/g, '').slice(0, 6);
                if (digits !== '') {
                    e.preventDefault();
                    for (let i = 0; i < inputs.length; i++) {
                        inputs[i].value = digits.charAt(i) || '';
                    }
                    const targetIdx = Math.min(inputs.length - 1, digits.length);
                    inputs[targetIdx].focus();
                    sync(targetIdx);
                }
            });
        });

        return {
            sync: sync,
            focusFirstEmpty: function () {
                const empty = inputs.find(function (inp) { return inp.value === ''; }) || inputs[0];
                if (empty) {
                    empty.focus();
                }
            },
            clear: function () {
                inputs.forEach(function (inp) { inp.value = ''; });
                sync(0);
            }
        };
    }

    const pinControllers = {};
    document.querySelectorAll('[data-pin-group]').forEach(function (groupEl) {
        const key = groupEl.getAttribute('data-pin-group') || '';
        if (key !== '') {
            pinControllers[key] = initPinGroup(groupEl);
        }
    });

    // 2. HTML5 Canvas Tanda Tangan
    const canvas = document.getElementById('ttdSignatureCanvas');
    const canvasPlaceholder = document.getElementById('ttdCanvasPlaceholder');
    const signatureDataInput = document.getElementById('ttdSignatureData');
    const btnClearCanvas = document.getElementById('btnClearTtdCanvas');
    const updateTtdModalEl = document.getElementById('updateTtdModal');
    const updateTtdForm = document.getElementById('updateTtdForm');
    const ttdValidUntil = document.getElementById('ttdValidUntil');
    const ttdModalError = document.getElementById('ttdModalError');

    let hasDrawnSignature = false;
    let isDrawing = false;
    let ctx = null;

    function configureCanvasContext(allowResize) {
        if (!canvas || typeof canvas.getContext !== 'function') {
            return;
        }
        const rect = canvas.getBoundingClientRect();
        const logicalWidth = rect.width > 0 ? Math.round(rect.width) : 598;
        const logicalHeight = rect.height > 0 ? Math.round(rect.height) : 241;
        const dpr = Math.min(window.devicePixelRatio || 1, 2);
        const targetWidth = Math.round(logicalWidth * dpr);
        const targetHeight = Math.round(logicalHeight * dpr);

        if (allowResize && !hasDrawnSignature && (canvas.width !== targetWidth || canvas.height !== targetHeight)) {
            canvas.width = targetWidth;
            canvas.height = targetHeight;
        }
        ctx = canvas.getContext('2d');
        if (ctx) {
            const scaleX = logicalWidth > 0 ? (canvas.width / logicalWidth) : dpr;
            const scaleY = logicalHeight > 0 ? (canvas.height / logicalHeight) : dpr;
            ctx.setTransform(scaleX, 0, 0, scaleY, 0, 0);
            ctx.strokeStyle = '#0F172A';
            ctx.lineWidth = 2.6;
            ctx.lineCap = 'round';
            ctx.lineJoin = 'round';
        }
    }

    function clearCanvas() {
        if (!canvas) {
            return;
        }
        hasDrawnSignature = false;
        configureCanvasContext(true);
        if (ctx) {
            const rect = canvas.getBoundingClientRect();
            const w = rect.width > 0 ? rect.width : canvas.width;
            const h = rect.height > 0 ? rect.height : canvas.height;
            ctx.clearRect(0, 0, w, h);
        }
        if (signatureDataInput) {
            signatureDataInput.value = '';
        }
        if (canvasPlaceholder) {
            canvasPlaceholder.classList.remove('d-none');
        }
    }

    function getCanvasPoint(e) {
        const rect = canvas.getBoundingClientRect();
        const clientX = typeof e.clientX === 'number' ? e.clientX : 0;
        const clientY = typeof e.clientY === 'number' ? e.clientY : 0;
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

    if (canvas) {
        configureCanvasContext(true);

        canvas.addEventListener('pointerdown', function (e) {
            if (e.button !== undefined && e.button !== 0) {
                return;
            }
            configureCanvasContext(!hasDrawnSignature);
            if (!ctx) {
                return;
            }
            isDrawing = true;
            hasDrawnSignature = true;
            hideTtdError();
            if (canvasPlaceholder) {
                canvasPlaceholder.classList.add('d-none');
            }
            const pt = getCanvasPoint(e);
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
        });

        canvas.addEventListener('pointermove', function (e) {
            if (!isDrawing || !ctx) {
                return;
            }
            const pt = getCanvasPoint(e);
            ctx.lineTo(pt.x, pt.y);
            ctx.stroke();
        });

        function stopDrawing() {
            if (isDrawing) {
                isDrawing = false;
                if (ctx) {
                    ctx.closePath();
                }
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

    if (updateTtdModalEl) {
        updateTtdModalEl.addEventListener('shown.bs.modal', function () {
            if (!hasDrawnSignature) {
                configureCanvasContext(true);
            }
        });
        updateTtdModalEl.addEventListener('hidden.bs.modal', function () {
            const pinCtrl = pinControllers['ttdPinDigit'];
            if (pinCtrl) {
                pinCtrl.clear();
            }
            hideTtdError();
        });
    }

    if (updateTtdForm) {
        updateTtdForm.addEventListener('submit', function (e) {
            const pinCtrl = pinControllers['ttdPinDigit'];
            const pinVal = pinCtrl ? pinCtrl.sync() : '';

            if (!hasDrawnSignature || !canvas) {
                e.preventDefault();
                showTtdError('Silakan goreskan tanda tangan pada kanvas terlebih dahulu.');
                return;
            }

            const dateVal = ttdValidUntil ? String(ttdValidUntil.value || '').trim() : '';
            if (!/^\d{4}-\d{2}-\d{2}$/.test(dateVal)) {
                e.preventDefault();
                showTtdError('Tanggal berlaku sampai wajib diisi.');
                if (ttdValidUntil) {
                    ttdValidUntil.focus();
                }
                return;
            }

            const minDate = ttdValidUntil ? String(ttdValidUntil.getAttribute('min') || '') : '';
            const maxDate = ttdValidUntil ? String(ttdValidUntil.getAttribute('max') || '') : '';
            if (minDate !== '' && dateVal < minDate) {
                e.preventDefault();
                showTtdError('Tanggal berlaku sampai tidak boleh berada di masa lalu.');
                if (ttdValidUntil) {
                    ttdValidUntil.focus();
                }
                return;
            }
            if (maxDate !== '' && dateVal > maxDate) {
                e.preventDefault();
                showTtdError('Masa berlaku tanda tangan maksimal 5 tahun dari hari ini.');
                if (ttdValidUntil) {
                    ttdValidUntil.focus();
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

            if (signatureDataInput) {
                signatureDataInput.value = canvas.toDataURL('image/png');
            }
            hideTtdError();
        });
    }

    // 3. Validasi Modal Update PIN
    const updatePinModalEl = document.getElementById('updatePinModal');
    const updatePinForm = document.getElementById('updatePinForm');
    const pinModalError = document.getElementById('pinModalError');

    if (updatePinModalEl) {
        updatePinModalEl.addEventListener('shown.bs.modal', function () {
            const oldCtrl = pinControllers['oldPinDigit'];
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
            hidePinModalError();
        });
    }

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

    if (updatePinForm) {
        updatePinForm.addEventListener('submit', function (e) {
            const oldCtrl = pinControllers['oldPinDigit'];
            const newCtrl = pinControllers['newPinDigit'];
            const confirmCtrl = pinControllers['confirmPinDigit'];

            const oldVal = oldCtrl ? oldCtrl.sync() : '';
            const newVal = newCtrl ? newCtrl.sync() : '';
            const confirmVal = confirmCtrl ? confirmCtrl.sync() : '';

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

    // 4. Buka modal otomatis bila terjadi error validasi dari server
    const autoOpenModal = pageRoot ? pageRoot.getAttribute('data-open-modal') : '';
    if (typeof bootstrap !== 'undefined' && bootstrap.Modal) {
        if (autoOpenModal === 'ttd' && updateTtdModalEl) {
            bootstrap.Modal.getOrCreateInstance(updateTtdModalEl).show();
        } else if (autoOpenModal === 'pin') {
            const updatePinModalEl = document.getElementById('updatePinModal');
            if (updatePinModalEl) {
                bootstrap.Modal.getOrCreateInstance(updatePinModalEl).show();
            }
        }
    }
});
</script>
