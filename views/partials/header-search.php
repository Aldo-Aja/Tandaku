<?php
$topbarSearchValue = is_string($_GET['q'] ?? null) ? $_GET['q'] : '';
$topbarSearchAction = (isset($searchAction) && is_string($searchAction) && $searchAction !== '')
    ? $searchAction
    : '/dokumen';
?>
<form action="<?= e($topbarSearchAction) ?>" method="get" class="topbar-search-wrapper header-search-box" role="search">
    <i class="fa-solid fa-magnifying-glass topbar-search-icon" aria-hidden="true"></i>
    <input
        type="search"
        name="q"
        value="<?= e($topbarSearchValue) ?>"
        class="topbar-search-input"
        placeholder="Cari dokumen, kode, atau hash..."
        aria-label="Cari dokumen, kode, atau hash"
    >
</form>
