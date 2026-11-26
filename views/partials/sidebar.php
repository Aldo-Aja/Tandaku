<?php
use App\Helpers\Auth;
use App\Helpers\Session;

$currentActive = $activeMenu ?? 'dashboard';
$currentRole = $userRole ?? Auth::role() ?? Session::get('user_role', 'mahasiswa');
$unreadCount = max(0, (int) ($unreadNotificationCount ?? 0));

// Menu berdasarkan role pengguna
if (in_array($currentRole, ['super_admin', 'admin_prodi', 'admin_jurusan'], true)) {
    $menuItems = [
        [
            'id'    => 'dashboard',
            'label' => 'Dashboard',
            'url'   => '/dashboard',
            'icon'  => 'fa-solid fa-table-columns',
        ],
        [
            'id'    => 'dokumen',
            'label' => 'Dokumen',
            'url'   => '/dokumen',
            'icon'  => 'fa-solid fa-folder-closed',
        ],
        [
            'id'    => 'pemantauan',
            'label' => 'Pemantauan Berkas',
            'url'   => '/pemantauan',
            'icon'  => 'fa-solid fa-clock-rotate-left',
        ],
        [
            'id'    => 'roles',
            'label' => 'Manajemen User',
            'url'   => '/peran',
            'icon'  => 'fa-solid fa-users-gear',
        ],
        [
            'id'    => 'notifikasi',
            'label' => 'Notifikasi',
            'url'   => '/notifikasi',
            'icon'  => 'fa-solid fa-bell',
            'badge' => $unreadCount,
        ],
        [
            'id'    => 'profil',
            'label' => 'Pengaturan Profil',
            'url'   => '/profil',
            'icon'  => 'fa-solid fa-user-gear',
        ],
        [
            'id'    => 'verifikasi',
            'label' => 'Verifikasi Publik',
            'url'   => '/verifikasi',
            'icon'  => 'fa-solid fa-shield-halved',
        ],
    ];
} elseif ($currentRole === 'dosen') {
    $menuItems = [
        [
            'id'    => 'dashboard',
            'label' => 'Dashboard',
            'url'   => '/dashboard',
            'icon'  => 'fa-solid fa-table-columns',
        ],
        [
            'id'    => 'dokumen',
            'label' => 'Dokumen',
            'url'   => '/dokumen',
            'icon'  => 'fa-solid fa-folder-closed',
        ],
        [
            'id'    => 'revisi',
            'label' => 'Catatan Revisi',
            'url'   => '/revisi',
            'icon'  => 'fa-solid fa-file-pen',
        ],
        [
            'id'    => 'pengesahan',
            'label' => 'Pengesahan PDF',
            'url'   => '/pengesahan',
            'icon'  => 'fa-solid fa-signature',
        ],
        [
            'id'    => 'master_ttd',
            'label' => 'Master TTD & PIN',
            'url'   => '/master-ttd',
            'icon'  => 'fa-solid fa-gear',
        ],
        [
            'id'    => 'notifikasi',
            'label' => 'Notifikasi',
            'url'   => '/notifikasi',
            'icon'  => 'fa-solid fa-bell',
            'badge' => $unreadCount,
        ],
        [
            'id'    => 'profil',
            'label' => 'Pengaturan Profil',
            'url'   => '/profil',
            'icon'  => 'fa-solid fa-user-gear',
        ],
        [
            'id'    => 'verifikasi',
            'label' => 'Verifikasi Publik',
            'url'   => '/verifikasi',
            'icon'  => 'fa-solid fa-shield-halved',
        ],
    ];
} elseif ($currentRole === 'mahasiswa_berpangkat') {
    $sidebarUser = Auth::user() ?? ['role' => $currentRole];
    $menuItems = [
        [
            'id'    => 'dashboard',
            'label' => 'Dashboard',
            'url'   => '/dashboard',
            'icon'  => 'fa-solid fa-table-columns',
        ],
        [
            'id'    => 'dokumen',
            'label' => 'Dokumen',
            'url'   => '/dokumen',
            'icon'  => 'fa-solid fa-file-lines',
        ],
        [
            'id'    => 'revisi',
            'label' => 'Catatan Revisi',
            'url'   => '/revisi',
            'icon'  => 'fa-solid fa-file-pen',
        ],
        [
            'id'    => 'notifikasi',
            'label' => 'Notifikasi',
            'url'   => '/notifikasi',
            'icon'  => 'fa-solid fa-bell',
            'badge' => $unreadCount,
        ],
        [
            'id'    => 'profil',
            'label' => 'Pengaturan Profil',
            'url'   => '/profil',
            'icon'  => 'fa-solid fa-user-gear',
        ],
    ];
    if (\App\Models\User::hasActiveSigningAuthority($sidebarUser)) {
        $menuItems[] = [
            'id'    => 'pengesahan',
            'label' => 'Pengesahan',
            'url'   => '/pengesahan',
            'icon'  => 'fa-solid fa-signature',
        ];
        $menuItems[] = [
            'id'    => 'master_ttd',
            'label' => 'Master TTD & PIN',
            'url'   => '/master-ttd',
            'icon'  => 'fa-solid fa-gear',
        ];
    }
    $menuItems[] = [
        'id'    => 'verifikasi',
        'label' => 'Verifikasi Publik',
        'url'   => '/verifikasi',
        'icon'  => 'fa-solid fa-shield-halved',
    ];
} else {
    $menuItems = [
        [
            'id'    => 'dashboard',
            'label' => 'Dashboard',
            'url'   => '/dashboard',
            'icon'  => 'fa-solid fa-table-columns',
        ],
        [
            'id'    => 'dokumen',
            'label' => 'Dokumen',
            'url'   => '/dokumen',
            'icon'  => 'fa-solid fa-file-lines',
        ],
        [
            'id'    => 'revisi',
            'label' => 'Catatan Revisi',
            'url'   => '/revisi',
            'icon'  => 'fa-solid fa-file-pen',
        ],
        [
            'id'    => 'notifikasi',
            'label' => 'Notifikasi',
            'url'   => '/notifikasi',
            'icon'  => 'fa-solid fa-bell',
            'badge' => $unreadCount,
        ],
        [
            'id'    => 'profil',
            'label' => 'Pengaturan Profil',
            'url'   => '/profil',
            'icon'  => 'fa-solid fa-user-gear',
        ],
        [
            'id'    => 'verifikasi',
            'label' => 'Verifikasi Publik',
            'url'   => '/verifikasi',
            'icon'  => 'fa-solid fa-shield-halved',
        ],
    ];
}

$userDisplayName = $userName ?? Session::get('user_name', 'Pengguna');
$nameParts = explode(' ', trim($userDisplayName));
$initials = (count($nameParts) >= 2)
    ? strtoupper(substr($nameParts[0], 0, 1) . substr($nameParts[1], 0, 1))
    : strtoupper(substr($userDisplayName, 0, 2));

$authSidebarUser = Auth::user();
$sidebarProdi = trim((string) ($userProdi ?? ($authSidebarUser['prodi'] ?? Session::get('user_prodi', ''))));
$adminProdiLabel = $sidebarProdi !== '' ? ('ADMIN PRODI · ' . strtoupper($sidebarProdi)) : 'ADMIN PRODI|PNJ';

$roleDepartmentLabels = [
    'super_admin'          => 'SUPER ADMIN|PNJ',
    'admin_jurusan'        => 'SUPER ADMIN|PNJ',
    'admin_prodi'          => $adminProdiLabel,
    'dosen'                => 'DOSEN JURUSAN TIK',
    'mahasiswa_berpangkat' => 'ORMAWA|PNJ',
    'mahasiswa'            => 'MAHASISWA|PNJ',
];
$departmentLabel = $roleDepartmentLabels[$currentRole] ?? 'JURUSAN TIK|PNJ';
$hasBottomNavGroup = true;
?>

<aside class="app-sidebar">
    <div class="sidebar-brand">
        <a href="/dashboard" class="sidebar-brand-link">
            <img src="/assets/images/Logo_Tandaku.svg" alt="Logo Tandaku" class="sidebar-brand-logo">
            <span class="sidebar-brand-name">Tandaku</span>
        </a>
    </div>

    <nav class="sidebar-nav" aria-label="Navigasi Utama">
        <ul class="sidebar-menu-list <?= $hasBottomNavGroup ? 'is-mahasiswa-nav' : '' ?>">
            <?php foreach ($menuItems as $item): 
                $isActive = ($currentActive === $item['id']) || 
                            ($item['id'] === 'dashboard' && $currentActive === 'audit_trail') ||
                            ($item['id'] === 'dokumen' && ($currentActive === 'dokumen' || $currentActive === 'pelacakan')) ||
                            ($item['id'] === 'pemantauan' && ($currentActive === 'pemantauan' || $currentActive === 'pengesahan')) ||
                            ($item['id'] === 'pengesahan' && ($currentActive === 'pengesahan' || $currentActive === 'pemantauan')) ||
                            ($item['id'] === 'notifikasi' && ($currentActive === 'notifikasi' || $currentActive === 'notification')) ||
                            ($item['id'] === 'profil' && ($currentActive === 'profil' || $currentActive === 'profile')) ||
                            ($item['id'] === 'roles' && ($currentActive === 'roles' || $currentActive === 'manajemen_user'));
                $itemBadge = (int) ($item['badge'] ?? 0);
                $isBottomAnchor = $hasBottomNavGroup && $item['id'] === 'profil';
            ?>
                <li class="sidebar-menu-item <?= $isBottomAnchor ? 'sidebar-menu-item-bottom' : '' ?>">
                    <a href="<?= e($item['url']) ?>" class="sidebar-menu-link <?= $isActive ? 'active' : '' ?>" <?= $isActive ? 'aria-current="page"' : '' ?>>
                        <i class="<?= e($item['icon']) ?> sidebar-menu-icon" aria-hidden="true"></i>
                        <span class="sidebar-menu-label"><?= e($item['label']) ?></span>
                        <?php if ($itemBadge > 0): ?>
                            <span class="sidebar-unread-badge" aria-label="<?= e((string) $itemBadge) ?> notifikasi belum dibaca">
                                <?= $itemBadge > 99 ? '99+' : $itemBadge ?>
                            </span>
                        <?php endif; ?>
                    </a>
                </li>
            <?php endforeach; ?>
        </ul>
    </nav>

    <div class="sidebar-footer">
        <div class="user-profile-card">
            <div class="user-avatar" aria-hidden="true">
                <?= e($initials) ?>
            </div>
            <div class="user-info">
                <span class="user-name" title="<?= e($userDisplayName) ?>"><?= e($userDisplayName) ?></span>
                <span class="user-department"><?= e($departmentLabel) ?></span>
            </div>
            <a href="/logout" class="btn-logout" title="Keluar dari akun" aria-label="Keluar">
                <i class="fa-solid fa-arrow-right-from-bracket"></i>
            </a>
        </div>
    </div>
</aside>
