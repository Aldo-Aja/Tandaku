<?php
$topbarSearchValue = is_string($_GET['q'] ?? null) ? $_GET['q'] : '';
$topbarSearchAction = (isset($searchAction) && is_string($searchAction) && $searchAction !== '')
    ? $searchAction
    : '/dokumen';
$topbarSearchPlaceholder = (isset($searchPlaceholder) && is_string($searchPlaceholder) && $searchPlaceholder !== '')
    ? $searchPlaceholder
    : 'Cari dokumen, kode, atau hash...';
$topbarHiddenParams = (isset($hiddenParams) && is_array($hiddenParams)) ? $hiddenParams : [];
?>
<form action="<?= e($topbarSearchAction) ?>" method="get" class="topbar-search-wrapper header-search-box" role="search">
    <?php foreach ($topbarHiddenParams as $hKey => $hVal): ?>
        <?php if (!is_string($hKey) || $hKey === '' || $hKey === 'q' || $hKey === 'page' || $hVal === '' || $hVal === null || !is_scalar($hVal)) continue; ?>
        <input type="hidden" name="<?= e($hKey) ?>" value="<?= e((string) $hVal) ?>">
    <?php endforeach; ?>
    <i class="fa-solid fa-magnifying-glass topbar-search-icon" aria-hidden="true"></i>
    <input
        type="search"
        name="q"
        value="<?= e($topbarSearchValue) ?>"
        class="topbar-search-input"
        placeholder="<?= e($topbarSearchPlaceholder) ?>"
        aria-label="<?= e($topbarSearchPlaceholder) ?>"
    >
</form>
