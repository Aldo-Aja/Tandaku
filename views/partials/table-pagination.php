<?php
$pag = $pagination ?? [
    'total'       => 0,
    'per_page'    => 10,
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
$navAriaLabel = $ariaLabel ?? 'Navigasi halaman';

$buildUrl = static function (array $overrides) use ($base, $pag, $preserved): string {
    $params = array_merge($preserved, [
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

    return $base . '?' . http_build_query($clean);
};

$currentPage = (int) ($pag['page'] ?? 1);
$totalPages = (int) ($pag['total_pages'] ?? 1);
$totalItems = (int) ($pag['total'] ?? 0);

// Susun daftar slot nomor halaman (maks 5 slot + elipsis)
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
<div class="dashboard-table-footer">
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
                <a href="<?= e($buildUrl(['page' => $currentPage - 1])) ?>" class="pagination-btn" aria-label="Halaman sebelumnya">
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
                    <a href="<?= e($buildUrl(['page' => (int) $slot])) ?>"
                       class="pagination-btn <?= (int) $slot === $currentPage ? 'active' : '' ?>"
                       <?= (int) $slot === $currentPage ? 'aria-current="page"' : '' ?>>
                        <?= (int) $slot ?>
                    </a>
                <?php endif; ?>
            <?php endforeach; ?>

            <?php if ($currentPage < $totalPages): ?>
                <a href="<?= e($buildUrl(['page' => $currentPage + 1])) ?>" class="pagination-btn" aria-label="Halaman berikutnya">
                    <i class="fa-solid fa-chevron-right" aria-hidden="true"></i>
                </a>
            <?php else: ?>
                <span class="pagination-btn disabled" aria-disabled="true" aria-label="Halaman berikutnya">
                    <i class="fa-solid fa-chevron-right" aria-hidden="true"></i>
                </span>
            <?php endif; ?>
        </nav>
    <?php endif; ?>

    <form method="get" action="<?= e($base) ?>" class="pagination-per-page">
        <input type="hidden" name="sort" value="<?= e((string) ($pag['sort'] ?? 'desc')) ?>">
        <?php foreach ($preserved as $key => $val): ?>
            <?php if ($key === 'sort' || $key === 'page' || $key === 'per_page' || $val === '' || $val === null) continue; ?>
            <input type="hidden" name="<?= e((string) $key) ?>" value="<?= e((string) $val) ?>">
        <?php endforeach; ?>
        <label for="<?= e($selectElemId) ?>" class="mb-0">Menampilkan</label>
        <select name="per_page" id="<?= e($selectElemId) ?>" class="pagination-select" onchange="this.form.submit()">
            <?php foreach (($pag['per_options'] ?? [5, 10, 25, 50]) as $option): ?>
                <option value="<?= (int) $option ?>" <?= (int) $option === (int) ($pag['per_page'] ?? 10) ? 'selected' : '' ?>>
                    <?= (int) $option ?>
                </option>
            <?php endforeach; ?>
        </select>
        <span>data</span>
    </form>
</div>
