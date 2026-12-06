<?php
$pag = $pagination ?? [
    'total'       => 0,
    'per_page'    => 5,
    'per_options' => [5, 10, 25, 50],
    'page'        => 1,
    'total_pages' => 1,
    'from'        => 0,
    'to'          => 0,
    'sort'        => 'desc',
];

$base = $basePath ?? '/dokumen';
$preserved = $queryParams ?? [];
$selectElemId = $selectId ?? 'tablePerPage';
$selectElemMobileId = $selectElemId . '_mobile';
$navAriaLabel = $ariaLabel ?? 'Navigasi halaman';
$pageParamName = isset($pageParam) && is_string($pageParam) && $pageParam !== '' ? $pageParam : 'page';
$perPageParamName = isset($perPageParam) && is_string($perPageParam) && $perPageParam !== '' ? $perPageParam : 'per_page';
$hashFragment = isset($fragment) && is_string($fragment) && $fragment !== '' ? ('#' . ltrim($fragment, '#')) : '';
$isShowingAll = !empty($pag['show_all']) || (string) ($pag['per_page'] ?? '') === 'all';
$allowAllOption = !empty($pag['allow_all']) || $isShowingAll;

$buildUrl = static function (array $overrides) use ($base, $pag, $preserved, $pageParamName, $perPageParamName, $hashFragment, $isShowingAll): string {
    $baseParams = [
        $pageParamName    => (int) ($pag['page'] ?? 1),
        $perPageParamName => $isShowingAll ? 'all' : (int) ($pag['per_page'] ?? 5),
    ];
    if ($pageParamName === 'page') {
        $baseParams['sort'] = (string) ($pag['sort'] ?? 'desc');
    }

    $params = array_merge($preserved, $baseParams, $overrides);

    $clean = [];
    foreach ($params as $k => $v) {
        if ($v !== '' && $v !== null) {
            $clean[$k] = $v;
        }
    }

    return $base . '?' . http_build_query($clean) . $hashFragment;
};

$currentPage = max(1, (int) ($pag['page'] ?? 1));
$totalPages = max(1, (int) ($pag['total_pages'] ?? 1));
$totalItems = max(0, (int) ($pag['total'] ?? 0));
$jumpInputId = $selectElemId . '_jump';

// Susun daftar slot nomor halaman (maks 5 slot + elipsis) untuk Desktop
$pageSlots = [];
if ($totalPages > 1) {
    if ($totalPages <= 5) {
        $pageSlots = range(1, $totalPages);
    } else {
        $pageSlots[] = 1;
        $start = max(2, min($currentPage - 1, $totalPages - 2));
        $end = min($totalPages - 1, max($currentPage + 1, 3));

        if ($start > 2) {
            $pageSlots[] = '...';
        }
        for ($p = $start; $p <= $end; $p++) {
            $pageSlots[] = $p;
        }
        if ($end < $totalPages - 1) {
            $pageSlots[] = '...';
        }
        $pageSlots[] = $totalPages;
    }
}
?>

<!-- TAMPILAN DESKTOP (>= 768px) — ASLI -->
<div class="dashboard-table-footer d-none d-md-flex">
    <div class="pagination-summary">
        <?php if ($totalItems > 0): ?>
            Menampilkan <?= (int) $pag['from'] ?>-<?= (int) $pag['to'] ?> dari <?= $totalItems ?> data
        <?php else: ?>
            Menampilkan 0 dari 0 data
        <?php endif; ?>
    </div>

    <?php if ($totalPages > 1): ?>
        <nav class="pagination-controls" aria-label="<?= e($navAriaLabel) ?>">
            <?php if ($currentPage > 1): ?>
                <a href="<?= e($buildUrl([$pageParamName => $currentPage - 1])) ?>" class="pagination-btn" aria-label="Halaman sebelumnya">
                    <i class="fa-solid fa-chevron-left" aria-hidden="true"></i>
                </a>
            <?php else: ?>
                <span class="pagination-btn disabled" aria-disabled="true" aria-label="Halaman sebelumnya">
                    <i class="fa-solid fa-chevron-left" aria-hidden="true"></i>
                </span>
            <?php endif; ?>

            <?php foreach ($pageSlots as $slot): ?>
                <?php if ($slot === '...'): ?>
                    <span class="pagination-ellipsis" aria-hidden="true">...</span>
                <?php else: ?>
                    <a href="<?= e($buildUrl([$pageParamName => (int) $slot])) ?>"
                       class="pagination-btn <?= (int) $slot === $currentPage ? 'active' : '' ?>"
                       <?= (int) $slot === $currentPage ? 'aria-current="page"' : '' ?>>
                        <?= (int) $slot ?>
                    </a>
                <?php endif; ?>
            <?php endforeach; ?>

            <?php if ($currentPage < $totalPages): ?>
                <a href="<?= e($buildUrl([$pageParamName => $currentPage + 1])) ?>" class="pagination-btn" aria-label="Halaman berikutnya">
                    <i class="fa-solid fa-chevron-right" aria-hidden="true"></i>
                </a>
            <?php else: ?>
                <span class="pagination-btn disabled" aria-disabled="true" aria-label="Halaman berikutnya">
                    <i class="fa-solid fa-chevron-right" aria-hidden="true"></i>
                </span>
            <?php endif; ?>
        </nav>
    <?php endif; ?>

    <form method="get" action="<?= e($base . $hashFragment) ?>" class="pagination-per-page">
        <?php if ($pageParamName === 'page'): ?>
            <input type="hidden" name="sort" value="<?= e((string) ($pag['sort'] ?? 'desc')) ?>">
        <?php endif; ?>
        <?php foreach ($preserved as $key => $val): ?>
            <?php if ($key === $pageParamName || $key === $perPageParamName || ($pageParamName === 'page' && $key === 'sort') || $val === '' || $val === null) continue; ?>
            <input type="hidden" name="<?= e((string) $key) ?>" value="<?= e((string) $val) ?>">
        <?php endforeach; ?>
        <label for="<?= e($selectElemId) ?>" class="mb-0">Menampilkan</label>
        <select name="<?= e($perPageParamName) ?>" id="<?= e($selectElemId) ?>" class="pagination-select" onchange="this.form.submit()">
            <?php foreach (($pag['per_options'] ?? [5, 10, 25, 50]) as $option): ?>
                <option value="<?= (int) $option ?>" <?= (!$isShowingAll && (int) $option === (int) ($pag['per_page'] ?? 5)) ? 'selected' : '' ?>>
                    <?= (int) $option ?>
                </option>
            <?php endforeach; ?>
            <?php if ($allowAllOption): ?>
                <option value="all" <?= $isShowingAll ? 'selected' : '' ?>>Semua</option>
            <?php endif; ?>
        </select>
        <span>data</span>
    </form>
</div>

<!-- TAMPILAN MOBILE (< 768px) — BARU -->
<div class="dashboard-table-footer pagination-card-footer d-flex d-md-none">
    <div class="pagination-top-row">
        <div class="pagination-summary">
            <?php if ($totalItems > 0): ?>
                <strong><?= (int) $pag['from'] ?>–<?= (int) $pag['to'] ?></strong> dari <strong><?= $totalItems ?></strong> data
            <?php else: ?>
                <strong>0</strong> dari <strong>0</strong> data
            <?php endif; ?>
        </div>

        <form method="get" action="<?= e($base . $hashFragment) ?>" class="pagination-per-page">
            <?php if ($pageParamName === 'page'): ?>
                <input type="hidden" name="sort" value="<?= e((string) ($pag['sort'] ?? 'desc')) ?>">
            <?php endif; ?>
            <?php foreach ($preserved as $key => $val): ?>
                <?php if ($key === $pageParamName || $key === $perPageParamName || ($pageParamName === 'page' && $key === 'sort') || $val === '' || $val === null) continue; ?>
                <input type="hidden" name="<?= e((string) $key) ?>" value="<?= e((string) $val) ?>">
            <?php endforeach; ?>
            <label for="<?= e($selectElemMobileId) ?>" class="pagination-per-page-label mb-0">Per halaman</label>
            <select name="<?= e($perPageParamName) ?>" id="<?= e($selectElemMobileId) ?>" class="pagination-select" onchange="this.form.submit()">
                <?php foreach (($pag['per_options'] ?? [5, 10, 25, 50]) as $option): ?>
                    <option value="<?= (int) $option ?>" <?= (!$isShowingAll && (int) $option === (int) ($pag['per_page'] ?? 5)) ? 'selected' : '' ?>>
                        <?= (int) $option ?>
                    </option>
                <?php endforeach; ?>
                <?php if ($allowAllOption): ?>
                    <option value="all" <?= $isShowingAll ? 'selected' : '' ?>>Semua</option>
                <?php endif; ?>
            </select>
        </form>
    </div>

    <?php if ($totalPages > 1): ?>
        <nav class="pagination-controls pagination-nav-row" aria-label="<?= e($navAriaLabel) ?>">
            <?php if ($currentPage > 1): ?>
                <a href="<?= e($buildUrl([$pageParamName => $currentPage - 1])) ?>" class="pagination-nav-btn" aria-label="Halaman sebelumnya">
                    <i class="fa-solid fa-chevron-left" aria-hidden="true"></i>
                    <span>Sebelumnya</span>
                </a>
            <?php else: ?>
                <span class="pagination-nav-btn disabled" aria-disabled="true" aria-label="Halaman sebelumnya">
                    <i class="fa-solid fa-chevron-left" aria-hidden="true"></i>
                    <span>Sebelumnya</span>
                </span>
            <?php endif; ?>

            <form method="get" action="<?= e($base . $hashFragment) ?>" class="pagination-jump-form" data-pagination-jump data-max-page="<?= $totalPages ?>" novalidate>
                <?php if ($pageParamName === 'page'): ?>
                    <input type="hidden" name="sort" value="<?= e((string) ($pag['sort'] ?? 'desc')) ?>">
                <?php endif; ?>
                <input type="hidden" name="<?= e($perPageParamName) ?>" value="<?= e($isShowingAll ? 'all' : (string) ((int) ($pag['per_page'] ?? 5))) ?>">
                <?php foreach ($preserved as $key => $val): ?>
                    <?php if ($key === $pageParamName || $key === $perPageParamName || ($pageParamName === 'page' && $key === 'sort') || $val === '' || $val === null) continue; ?>
                    <input type="hidden" name="<?= e((string) $key) ?>" value="<?= e((string) $val) ?>">
                <?php endforeach; ?>
                <label for="<?= e($jumpInputId) ?>" class="pagination-jump-text mb-0">Hal</label>
                <input
                    type="text"
                    inputmode="numeric"
                    pattern="[0-9]*"
                    id="<?= e($jumpInputId) ?>"
                    name="<?= e($pageParamName) ?>"
                    value="<?= $currentPage ?>"
                    class="pagination-jump-input"
                    aria-label="Nomor halaman (1 sampai <?= $totalPages ?>)"
                >
                <span class="pagination-jump-total">/ <?= $totalPages ?></span>
            </form>

            <?php if ($currentPage < $totalPages): ?>
                <a href="<?= e($buildUrl([$pageParamName => $currentPage + 1])) ?>" class="pagination-nav-btn" aria-label="Halaman berikutnya">
                    <span>Berikutnya</span>
                    <i class="fa-solid fa-chevron-right" aria-hidden="true"></i>
                </a>
            <?php else: ?>
                <span class="pagination-nav-btn disabled" aria-disabled="true" aria-label="Halaman berikutnya">
                    <span>Berikutnya</span>
                    <i class="fa-solid fa-chevron-right" aria-hidden="true"></i>
                </span>
            <?php endif; ?>
        </nav>
    <?php endif; ?>
</div>
