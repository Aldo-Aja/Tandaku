<?php
declare(strict_types=1);

/**
 * Halaman Master TTD & PIN (Figma Nodes 61:5688, 61:5918, 61:5949).
 */
$extraStyles = array_values(array_unique(array_merge(
    is_array($extraStyles ?? null) ? $extraStyles : [],
    ['/assets/css/dosen-master-ttd.css']
)));
$extraScripts = array_values(array_unique(array_merge(
    is_array($extraScripts ?? null) ? $extraScripts : [],
    ['/assets/js/dosen-master-ttd.js']
)));

$sigState = $signatureState ?? [
    'preview_src' => '',
    'is_default'  => false,
    'active_cert' => null,
    'history'     => [],
];

$previewSrc = (string) ($sigState['preview_src'] ?? '');
$activeCert = is_array($sigState['active_cert'] ?? null) ? $sigState['active_cert'] : null;
$certHistory = is_array($sigState['history'] ?? null) ? $sigState['history'] : [];
$hasSignature = ($previewSrc !== '');

$pag = $pagination ?? [
    'total'       => count($documents ?? []),
    'total_all'   => count($documents ?? []),
    'per_page'    => 5,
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
        'per_page' => (int) ($pag['per_page'] ?? 5),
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

$formatIsoToDisplay = static function (string $iso): string {
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $iso)) {
        return '';
    }
    $dt = \DateTimeImmutable::createFromFormat('!Y-m-d', $iso);
    return ($dt && $dt->format('Y-m-d') === $iso) ? $dt->format('d-m-Y') : '';
};

$nextSort = ($pag['sort'] ?? 'desc') === 'asc' ? 'desc' : 'asc';
$sortUrl = $buildMasterUrl(['sort' => $nextSort, 'page' => 1]);
$resetUrl = ((int) ($pag['per_page'] ?? 5) !== 5)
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
$defaultValidUntilDisplay = $formatIsoToDisplay($defaultValidUntil);

$dateFromDisplay = $formatIsoToDisplay((string) ($activeFilters['date_from'] ?? ''));
$dateToDisplay = $formatIsoToDisplay((string) ($activeFilters['date_to'] ?? ''));

$activeModal = isset($openModal) && is_string($openModal) ? $openModal : '';
$activeModalError = isset($modalError) && is_string($modalError) ? $modalError : '';
$preservedSigData = ($activeModal === 'ttd' && isset($oldSignatureData) && is_string($oldSignatureData) && str_starts_with($oldSignatureData, 'data:image/png;base64,'))
    ? $oldSignatureData
    : '';
$pinLockInfo = isset($pinLock) && is_array($pinLock) ? $pinLock : [];
$isPinLocked = !empty($pinLockInfo['locked']);
$pinLockSeconds = max(0, (int) ($pinLockInfo['remaining_seconds'] ?? 0));
$pinLockMsg = $isPinLocked
    ? ((string) ($pinLockInfo['error'] ?? '') !== '' ? (string) $pinLockInfo['error'] : 'Terlalu banyak percobaan PIN yang gagal. Kolom PIN dikunci sementara selama 15 menit demi keamanan.')
    : '';
$ttdErrorDisplay = ($activeModal === 'ttd' && $activeModalError !== '') ? $activeModalError : $pinLockMsg;
$pinErrorDisplay = ($activeModal === 'pin' && $activeModalError !== '') ? $activeModalError : $pinLockMsg;
$resetPinErrorDisplay = ($activeModal === 'reset_pin' && $activeModalError !== '') ? $activeModalError : '';
$formatCountdown = static function (int $secs): string {
    $m = (int) floor(max(0, $secs) / 60);
    $s = max(0, $secs) % 60;
    return sprintf('%02d:%02d', $m, $s);
};
?>
<div class="master-ttd-page" data-open-modal="<?= e($activeModal) ?>" data-pin-locked="<?= $isPinLocked ? '1' : '0' ?>" data-pin-lockout-seconds="<?= $pinLockSeconds ?>">
    <!-- Header Halaman Master TTD & PIN (Figma 61:5693) -->
    <header class="page-header-strip mb-4">
        <span class="page-eyebrow">PENGELOLAAN TANDA TANGAN DIGITAL</span>
        <h1 class="page-title mb-1">Kelola TTD &amp; PIN</h1>
        <p class="page-subtitle mb-0"><?= e($userName ?? 'Pengguna') ?> | Jurusan Teknik Informatika &amp; Komputer PNJ</p>
    </header>

    <!-- 3 Kartu Atas: Tanda Tangan, PIN, Masa Aktif TTD (Figma 61:5699) -->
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
                            <span>Belum ada TTD tersimpan. Klik <strong>Buat TTD</strong> untuk menggambar.</span>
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
                <?= $hasSignature ? 'Perbarui TTD' : 'Buat TTD' ?>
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

            <div class="master-ttd-card-actions">
                <button
                    type="button"
                    class="btn-master-card-cta"
                    id="btnOpenResetPin"
                    data-bs-toggle="modal"
                    data-bs-target="#resetPinModal"
                >
                    Atur Ulang PIN
                </button>
                <button
                    type="button"
                    class="btn-master-card-cta btn-master-card-cta-outline"
                    id="btnOpenUpdatePin"
                    data-bs-toggle="modal"
                    data-bs-target="#updatePinModal"
                >
                    Perbarui PIN
                </button>
            </div>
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
                            <p class="master-ttd-cert-sub mb-0">Belum ada sertifikat aktif. Silakan <?= $hasSignature ? 'perbarui TTD' : 'buat TTD' ?>.</p>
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

    <!-- Tabel Bawah: Riwayat Pembubuhan (Figma 61:5750) -->
    <section class="dashboard-table-card master-ttd-history-card" aria-labelledby="riwayatPembubuhanTitle">
        <div class="dashboard-table-header">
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

        <!-- Bar Filter 1 Baris: Status, Kategori, Dari Tanggal, Sampai Tanggal, Reset -->
        <form method="get" action="/master-ttd" class="master-ttd-filter-bar" aria-label="Filter riwayat pembubuhan">
            <input type="hidden" name="sort" value="<?= e((string) ($pag['sort'] ?? 'desc')) ?>">
            <input type="hidden" name="per_page" value="<?= (int) ($pag['per_page'] ?? 5) ?>">
            <?php if (($activeFilters['q'] ?? '') !== ''): ?>
                <input type="hidden" name="q" value="<?= e($activeFilters['q']) ?>">
            <?php endif; ?>

            <div class="doc-filter-group">
                <label for="filterStatus" class="doc-filter-label">Status</label>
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

            <div class="doc-filter-group dosen-datepicker-wrap" data-dosen-datepicker data-dp-autosubmit="1">
                <label for="filterDateFromTrigger" class="doc-filter-label">Dari Tanggal</label>
                <input
                    type="hidden"
                    name="date_from"
                    id="filterDateFrom"
                    data-dp-input
                    value="<?= e($activeFilters['date_from'] ?? '') ?>"
                >
                <button
                    type="button"
                    id="filterDateFromTrigger"
                    class="dosen-datepicker-trigger"
                    data-dp-trigger
                    aria-haspopup="dialog"
                    aria-expanded="false"
                >
                    <span class="dosen-datepicker-value <?= $dateFromDisplay === '' ? 'is-placeholder' : '' ?>" data-dp-value>
                        <?= $dateFromDisplay !== '' ? e($dateFromDisplay) : 'DD-MM-YYYY' ?>
                    </span>
                    <i class="fa-regular fa-calendar dosen-datepicker-icon" aria-hidden="true"></i>
                </button>
                <div class="dosen-datepicker-popover d-none" data-dp-popover role="dialog" aria-label="Pilih tanggal mulai"></div>
            </div>

            <div class="doc-filter-group dosen-datepicker-wrap" data-dosen-datepicker data-dp-autosubmit="1">
                <label for="filterDateToTrigger" class="doc-filter-label">Sampai Tanggal</label>
                <input
                    type="hidden"
                    name="date_to"
                    id="filterDateTo"
                    data-dp-input
                    value="<?= e($activeFilters['date_to'] ?? '') ?>"
                >
                <button
                    type="button"
                    id="filterDateToTrigger"
                    class="dosen-datepicker-trigger"
                    data-dp-trigger
                    aria-haspopup="dialog"
                    aria-expanded="false"
                >
                    <span class="dosen-datepicker-value <?= $dateToDisplay === '' ? 'is-placeholder' : '' ?>" data-dp-value>
                        <?= $dateToDisplay !== '' ? e($dateToDisplay) : 'DD-MM-YYYY' ?>
                    </span>
                    <i class="fa-regular fa-calendar dosen-datepicker-icon" aria-hidden="true"></i>
                </button>
                <div class="dosen-datepicker-popover d-none" data-dp-popover role="dialog" aria-label="Pilih tanggal selesai"></div>
            </div>

            <div class="doc-filter-actions">
                <?php if (!empty($hasFilters)): ?>
                    <a href="<?= e($resetUrl) ?>" class="btn-doc-filter-reset">Atur Ulang</a>
                <?php endif; ?>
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
                                    'title'      => 'Belum Ada Berkas',
                                    'subtitle'   => $emptySubtitle,
                                    'resetUrl'   => !empty($hasFilters) ? $resetUrl : '',
                                    'resetLabel' => 'Atur Ulang Filter',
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

<!-- Modal Update TTD (Figma 61:5918) -->
<div class="modal fade" id="updateTtdModal" tabindex="-1" aria-labelledby="updateTtdModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered master-ttd-modal-dialog">
        <div class="modal-content master-modal-content">
            <form action="/master-ttd/ttd" method="POST" id="updateTtdForm" novalidate>
                <?= \App\Helpers\Csrf::field() ?>
                <input type="hidden" name="signature_data" id="ttdSignatureData" value="<?= e($preservedSigData) ?>">

                <div class="master-modal-body">
                    <div class="master-modal-head">
                        <h2 class="master-modal-title" id="updateTtdModalLabel"><?= $hasSignature ? 'Perbarui Tanda Tangan' : 'Buat Tanda Tangan' ?></h2>
                        <p class="master-modal-subtitle mb-0">
                            <?= $hasSignature
                                ? 'Goreskan tanda tangan digital baru pada kanvas di bawah ini untuk memperbarui TTD aktif Anda.'
                                : 'Goreskan tanda tangan digital Anda pada kanvas di bawah ini untuk membuat TTD aktif.' ?>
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

                    <div
                        class="master-modal-field-group dosen-datepicker-wrap"
                        data-dosen-datepicker
                        data-dp-min="<?= e($todayIso) ?>"
                        data-dp-max="<?= e($maxValidUntilIso) ?>"
                        data-dp-allow-clear="0"
                    >
                        <label for="ttdValidUntilTrigger" class="master-modal-field-label">Berlaku Sampai Tanggal</label>
                        <input
                            type="hidden"
                            name="valid_until"
                            id="ttdValidUntil"
                            data-dp-input
                            value="<?= e($defaultValidUntil) ?>"
                        >
                        <div>
                            <button
                                type="button"
                                id="ttdValidUntilTrigger"
                                class="dosen-datepicker-trigger dosen-datepicker-trigger-modal"
                                data-dp-trigger
                                aria-haspopup="dialog"
                                aria-expanded="false"
                                aria-describedby="ttdModalError"
                            >
                                <span class="dosen-datepicker-value <?= $defaultValidUntilDisplay === '' ? 'is-placeholder' : '' ?>" data-dp-value>
                                    <?= $defaultValidUntilDisplay !== '' ? e($defaultValidUntilDisplay) : 'DD-MM-YYYY' ?>
                                </span>
                                <i class="fa-regular fa-calendar dosen-datepicker-icon" aria-hidden="true"></i>
                            </button>
                        </div>
                        <div class="dosen-datepicker-popover d-none" data-dp-popover role="dialog" aria-label="Pilih tanggal masa berlaku tanda tangan"></div>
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
                            'pinDisabled'     => $isPinLocked,
                        ]); ?>
                    </div>

                    <div
                        class="signing-validation-error <?= $ttdErrorDisplay !== '' ? '' : 'd-none' ?>"
                        id="ttdModalError"
                        role="alert"
                    ><?= $ttdErrorDisplay !== '' ? e($ttdErrorDisplay) : '' ?></div>

                    <div class="pin-lockout-countdown <?= $isPinLocked ? '' : 'd-none' ?>" data-pin-lock-banner role="status" aria-live="polite">
                        <i class="fa-solid fa-lock" aria-hidden="true"></i>
                        <span>Bisa diisi kembali dalam <strong data-pin-countdown><?= e($formatCountdown($pinLockSeconds)) ?></strong></span>
                    </div>

                    <div class="master-ttd-modal-actions">
                        <button type="button" class="btn-master-primary-sm" id="btnClearTtdCanvas">
                            Bersihkan Kanvas
                        </button>

                        <div class="master-modal-actions-right">
                            <button type="button" class="btn-master-secondary-sm" data-bs-dismiss="modal">
                                Batal
                            </button>
                            <button type="submit" class="btn-master-primary-sm" id="btnSaveTtd" <?= $isPinLocked ? 'disabled aria-disabled="true"' : '' ?>>
                                Simpan
                            </button>
                        </div>
                    </div>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Modal Update PIN (Figma 61:5949) -->
<div class="modal fade" id="updatePinModal" tabindex="-1" aria-labelledby="updatePinModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered master-pin-modal-dialog">
        <div class="modal-content master-modal-content">
            <form action="/master-ttd/pin" method="POST" id="updatePinForm" novalidate>
                <?= \App\Helpers\Csrf::field() ?>

                <div class="master-modal-body master-pin-modal-body">
                    <div class="master-modal-head">
                        <h2 class="master-modal-title" id="updatePinModalLabel">Perbarui PIN</h2>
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
                                'pinDisabled'     => $isPinLocked,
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
                                'pinDisabled'     => $isPinLocked,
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
                                'pinDisabled'     => $isPinLocked,
                            ]); ?>
                        </div>
                    </div>

                    <div
                        class="signing-validation-error <?= $pinErrorDisplay !== '' ? '' : 'd-none' ?>"
                        id="pinModalError"
                        role="alert"
                    ><?= $pinErrorDisplay !== '' ? e($pinErrorDisplay) : '' ?></div>

                    <div class="pin-lockout-countdown <?= $isPinLocked ? '' : 'd-none' ?>" data-pin-lock-banner role="status" aria-live="polite">
                        <i class="fa-solid fa-lock" aria-hidden="true"></i>
                        <span>Bisa diisi kembali dalam <strong data-pin-countdown><?= e($formatCountdown($pinLockSeconds)) ?></strong></span>
                    </div>

                    <div class="master-pin-modal-actions">
                        <button type="button" class="btn-master-secondary-sm" data-bs-dismiss="modal">
                            Batal
                        </button>
                        <button type="submit" class="btn-master-primary-sm" id="btnSavePin" <?= $isPinLocked ? 'disabled aria-disabled="true"' : '' ?>>
                            Simpan
                        </button>
                    </div>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Modal Reset PIN (Verifikasi Password + PIN Baru 6-Digit) -->
<div class="modal fade" id="resetPinModal" tabindex="-1" aria-labelledby="resetPinModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered master-pin-modal-dialog">
        <div class="modal-content master-modal-content">
            <form action="/master-ttd/pin/reset" method="POST" id="resetPinForm" novalidate>
                <?= \App\Helpers\Csrf::field() ?>

                <div class="master-modal-body master-pin-modal-body">
                    <div class="master-modal-head">
                        <h2 class="master-modal-title" id="resetPinModalLabel">Atur Ulang PIN</h2>
                        <p class="master-modal-subtitle mb-0">
                            Verifikasi kata sandi akun Anda untuk mengatur ulang PIN 6-digit penandatangan.
                        </p>
                    </div>

                    <div class="master-pin-fields-stack">
                        <div class="master-modal-field-group">
                            <label for="resetPinPassword" class="master-modal-field-label">Masukkan Kata Sandi Anda</label>
                            <div class="master-password-input-wrap">
                                <input
                                    type="password"
                                    name="password"
                                    id="resetPinPassword"
                                    class="master-modal-text-input"
                                    placeholder="Masukkan kata sandi akun Anda"
                                    autocomplete="current-password"
                                    aria-describedby="resetPinModalError"
                                    required
                                >
                                <button
                                    type="button"
                                    class="master-password-toggle"
                                    id="btnToggleResetPinPassword"
                                    aria-label="Tampilkan kata sandi"
                                    aria-pressed="false"
                                >
                                    <i class="fa-regular fa-eye" aria-hidden="true"></i>
                                </button>
                            </div>
                        </div>

                        <div class="master-modal-field-group">
                            <span class="master-modal-field-label" id="resetNewPinGroupLabel">Masukkan PIN Terbaru</span>
                            <?php partial('pin-input', [
                                'pinState'        => 'empty',
                                'inputPrefix'     => 'resetNewPinDigit',
                                'hiddenInputId'   => 'resetNewPinInput',
                                'hiddenInputName' => 'new_pin',
                                'digitsInputName' => 'reset_new_pin_digits[]',
                                'errorId'         => 'resetPinModalError',
                                'groupLabelId'    => 'resetNewPinGroupLabel',
                                'pinDisabled'     => false,
                            ]); ?>
                        </div>

                        <div class="master-modal-field-group">
                            <span class="master-modal-field-label" id="resetConfirmPinGroupLabel">Masukkan PIN Terbaru Verifikasi</span>
                            <?php partial('pin-input', [
                                'pinState'        => 'empty',
                                'inputPrefix'     => 'resetConfirmPinDigit',
                                'hiddenInputId'   => 'resetConfirmPinInput',
                                'hiddenInputName' => 'confirm_pin',
                                'digitsInputName' => 'reset_confirm_pin_digits[]',
                                'errorId'         => 'resetPinModalError',
                                'groupLabelId'    => 'resetConfirmPinGroupLabel',
                                'pinDisabled'     => false,
                            ]); ?>
                        </div>
                    </div>

                    <div
                        class="signing-validation-error <?= $resetPinErrorDisplay !== '' ? '' : 'd-none' ?>"
                        id="resetPinModalError"
                        role="alert"
                    ><?= $resetPinErrorDisplay !== '' ? e($resetPinErrorDisplay) : '' ?></div>

                    <div class="master-pin-modal-actions">
                        <button type="button" class="btn-master-secondary-sm" data-bs-dismiss="modal">
                            Batal
                        </button>
                        <button type="submit" class="btn-master-primary-sm" id="btnSaveResetPin">
                            Simpan
                        </button>
                    </div>
                </div>
            </form>
        </div>
    </div>
</div>
