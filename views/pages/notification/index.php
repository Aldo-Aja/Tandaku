<?php
declare(strict_types=1);

use App\Helpers\Csrf;

$extraStyles = ['/assets/css/mahasiswa-account.css'];

$items = is_array($notifications ?? null) ? $notifications : [];
$tabCounts = is_array($counts ?? null) ? $counts : ['all' => count($items), 'unread' => 0, 'read' => 0];
$unreadTotal = max(0, (int) ($totalUnread ?? $tabCounts['unread'] ?? 0));
$currentTab = (string) ($activeFilter ?? 'all');
$queryText = (string) ($searchQuery ?? '');
$filtersActive = !empty($hasFilters);

$buildNotifUrl = static function (array $overrides) use ($currentTab, $queryText): string {
    $params = array_merge([
        'status' => $currentTab !== 'all' ? $currentTab : '',
        'q'      => $queryText,
    ], $overrides);

    $clean = [];
    foreach ($params as $k => $v) {
        if ($v !== '' && $v !== null && !($k === 'status' && $v === 'all')) {
            $clean[$k] = $v;
        }
    }
    return empty($clean) ? '/notifikasi' : ('/notifikasi?' . http_build_query($clean));
};

$resolveIcon = static function (string $type): array {
    return match ($type) {
        'revision', 'warning' => ['class' => 'notif-icon-warning', 'icon' => 'fa-solid fa-file-pen'],
        'signing'             => ['class' => 'notif-icon-signing', 'icon' => 'fa-solid fa-signature'],
        'success'             => ['class' => 'notif-icon-success', 'icon' => 'fa-solid fa-circle-check'],
        'danger'              => ['class' => 'notif-icon-danger', 'icon' => 'fa-solid fa-triangle-exclamation'],
        'security'            => ['class' => 'notif-icon-security', 'icon' => 'fa-solid fa-shield-halved'],
        default               => ['class' => 'notif-icon-info', 'icon' => 'fa-solid fa-bell'],
    };
};
?>
<div class="notif-page">
    <header class="page-header-strip mb-4">
        <div class="notif-header-row">
            <div>
                <span class="page-eyebrow">Pesan Notifikasi</span>
                <h1 class="page-title mb-1">Pesan Notifikasi</h1>
                <p class="page-subtitle mb-0">
                    <?= e($userName ?? 'Pengguna') ?> | Jurusan Teknik Informatika &amp; Komputer PNJ
                </p>
            </div>

            <div class="page-header-actions d-flex align-items-center flex-wrap gap-2">
                <?php partial('header-search', ['searchAction' => $searchAction ?? '/dokumen']); ?>
                <form action="/notifikasi/baca-semua" method="POST" class="flex-shrink-0">
                    <?= Csrf::field() ?>
                    <button
                        type="submit"
                        class="btn-notif-mark-all"
                        <?= $unreadTotal === 0 ? 'disabled aria-disabled="true" title="Semua notifikasi sudah dibaca"' : '' ?>
                    >
                        <i class="fa-solid fa-check-double" aria-hidden="true"></i>
                        <span>Tandai Baca Semua</span>
                    </button>
                </form>
            </div>
        </div>
    </header>

    <div class="notif-toolbar">
        <nav class="notif-filter-tabs" aria-label="Filter status notifikasi">
            <a href="<?= e($buildNotifUrl(['status' => 'all'])) ?>" class="notif-filter-tab <?= $currentTab === 'all' ? 'is-active' : '' ?>">
                <span>Semua</span>
                <span class="notif-tab-count"><?= (int) ($tabCounts['all'] ?? 0) ?></span>
            </a>
            <a href="<?= e($buildNotifUrl(['status' => 'unread'])) ?>" class="notif-filter-tab <?= $currentTab === 'unread' ? 'is-active' : '' ?>">
                <span>Belum Dibaca</span>
                <span class="notif-tab-count"><?= (int) ($tabCounts['unread'] ?? 0) ?></span>
            </a>
            <a href="<?= e($buildNotifUrl(['status' => 'read'])) ?>" class="notif-filter-tab <?= $currentTab === 'read' ? 'is-active' : '' ?>">
                <span>Sudah Dibaca</span>
                <span class="notif-tab-count"><?= (int) ($tabCounts['read'] ?? 0) ?></span>
            </a>
        </nav>

        <?php if ($queryText !== ''): ?>
            <div class="notif-search-chip">
                <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>
                <span>Pencarian: "<?= e($queryText) ?>"</span>
                <a href="<?= e($buildNotifUrl(['q' => ''])) ?>" class="notif-search-clear" title="Hapus pencarian" aria-label="Hapus pencarian">&times;</a>
            </div>
        <?php endif; ?>
    </div>

    <?php if (empty($items)): ?>
        <div class="dashboard-table-card template-empty-wrap">
            <?php
            $emptyTitle = $filtersActive
                ? 'Tidak Ada Notifikasi yang Cocok'
                : 'Belum Ada Pesan Notifikasi';
            $emptySubtitle = $filtersActive
                ? 'Tidak ditemukan notifikasi yang sesuai dengan filter atau kata kunci pencarian Anda.'
                : 'Seluruh pembaruan status tanda tangan, revisi, dan pengesahan dokumen akan muncul di sini.';
            partial('empty-state', [
                'title'      => $emptyTitle,
                'subtitle'   => $emptySubtitle,
                'resetUrl'   => $filtersActive ? '/notifikasi' : '',
                'resetLabel' => 'Tampilkan Semua Notifikasi',
            ]);
            ?>
        </div>
    <?php else: ?>
        <section class="notif-list" aria-label="Daftar pesan notifikasi">
            <?php foreach ($items as $notif):
                $isUnread = empty($notif['is_read']);
                $iconMeta = $resolveIcon((string) ($notif['type'] ?? 'info'));
                $targetUrl = (string) ($notif['target_url'] ?? '');
                $actionLabel = (string) ($notif['action_label'] ?? 'Lihat Dokumen');
                $docCode = (string) ($notif['doc_code'] ?? '');
                $revCode = (string) ($notif['rev_code'] ?? '');
            ?>
                <article class="notif-card <?= $isUnread ? 'is-unread' : 'is-read' ?>">
                    <div class="notif-card-main">
                        <div class="notif-icon-box <?= e($iconMeta['class']) ?>" aria-hidden="true">
                            <i class="<?= e($iconMeta['icon']) ?>"></i>
                        </div>

                        <div class="notif-card-body">
                            <div class="notif-card-top">
                                <h2 class="notif-card-title"><?= e((string) ($notif['title'] ?? 'Notifikasi')) ?></h2>
                                <?php if ($isUnread): ?>
                                    <span class="notif-state-badge is-unread">
                                        <i class="fa-solid fa-circle" style="font-size: 7px;" aria-hidden="true"></i>
                                        <span>Belum Dibaca</span>
                                    </span>
                                <?php else: ?>
                                    <span class="notif-state-badge is-read">
                                        <i class="fa-solid fa-check" aria-hidden="true"></i>
                                        <span>Sudah Dibaca</span>
                                    </span>
                                <?php endif; ?>
                            </div>

                            <p class="notif-card-message"><?= e((string) ($notif['message'] ?? '')) ?></p>

                            <div class="notif-card-meta">
                                <span class="notif-timestamp">
                                    <i class="fa-regular fa-clock" aria-hidden="true"></i>
                                    <span><?= e((string) ($notif['created_display'] ?? '')) ?></span>
                                </span>

                                <?php if ($docCode !== ''): ?>
                                    <span class="notif-code-chip">
                                        <i class="fa-regular fa-file-lines" aria-hidden="true"></i>
                                        <span><?= e($docCode) ?></span>
                                    </span>
                                <?php endif; ?>

                                <?php if ($revCode !== ''): ?>
                                    <span class="notif-code-chip">
                                        <i class="fa-solid fa-code-branch" aria-hidden="true"></i>
                                        <span><?= e($revCode) ?></span>
                                    </span>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>

                    <div class="notif-card-actions">
                        <?php if ($targetUrl !== ''): ?>
                            <?php if ($isUnread): ?>
                                <form action="/notifikasi/buka" method="POST" class="d-inline">
                                    <?= Csrf::field() ?>
                                    <input type="hidden" name="notification_id" value="<?= (int) ($notif['id'] ?? 0) ?>">
                                    <button type="submit" class="btn-notif-doc-link">
                                        <span><?= e($actionLabel) ?></span>
                                        <i class="fa-solid fa-arrow-right" aria-hidden="true"></i>
                                    </button>
                                </form>
                            <?php else: ?>
                                <a href="<?= e($targetUrl) ?>" class="btn-notif-doc-link">
                                    <span><?= e($actionLabel) ?></span>
                                    <i class="fa-solid fa-arrow-right" aria-hidden="true"></i>
                                </a>
                            <?php endif; ?>
                        <?php endif; ?>

                        <?php if ($isUnread): ?>
                            <form action="/notifikasi/baca" method="POST" class="d-inline">
                                <?= Csrf::field() ?>
                                <input type="hidden" name="notification_id" value="<?= (int) ($notif['id'] ?? 0) ?>">
                                <button type="submit" class="btn-notif-mark-one">
                                    <i class="fa-solid fa-check" aria-hidden="true"></i>
                                    <span>Tandai Dibaca</span>
                                </button>
                            </form>
                        <?php endif; ?>
                    </div>
                </article>
            <?php endforeach; ?>
        </section>
    <?php endif; ?>
</div>
