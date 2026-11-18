<?php
use App\Helpers\Auth;
use App\Helpers\Session;

$currentActive = $activeMenu ?? 'dashboard';
$currentRole = $userRole ?? Auth::role() ?? Session::get('user_role', 'mahasiswa');

// Menu berdasarkan role pengguna
if ($currentRole === 'admin_jurusan') {
    $menuItems = [
        [
            'id'    => 'dashboard',
            'label' => 'Dashboard',
            'url'   => '/dashboard',
            'icon'  => 'fa-solid fa-table-columns',
        ],
        [
            'id'    => 'pemantauan',
            'label' => 'Pemantauan Berkas',
            'url'   => '/pemantauan',
            'icon'  => 'fa-solid fa-clock-rotate-left',
        ],
        [
            'id'    => 'dokumen',
            'label' => 'Dokumen',
            'url'   => '/dokumen',
            'icon'  => 'fa-solid fa-folder-closed',
        ],
        [
            'id'    => 'roles',
            'label' => 'Manajemen Peran',
            'url'   => '/peran',
            'icon'  => 'fa-solid fa-users-gear',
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
    ];
    if (\App\Models\User::hasActiveSigningAuthority($sidebarUser)) {
        $menuItems[] = [
            'id'    => 'pengesahan',
            'label' => 'Pengesahan',
            'url'   => '/pengesahan',
            'icon'  => 'fa-solid fa-signature',
        ];
    }
    $menuItems[] = [
        'id'    => 'master_ttd',
        'label' => 'Master TTD & PIN',
        'url'   => '/master-ttd',
        'icon'  => 'fa-solid fa-gear',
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
    ];
}

$userDisplayName = $userName ?? Session::get('user_name', 'Pengguna');
$nameParts = explode(' ', trim($userDisplayName));
$initials = (count($nameParts) >= 2)
    ? strtoupper(substr($nameParts[0], 0, 1) . substr($nameParts[1], 0, 1))
    : strtoupper(substr($userDisplayName, 0, 2));

$roleDepartmentLabels = [
    'admin_jurusan'        => 'ADMIN JURUSAN|PNJ',
    'dosen'                => 'DOSEN JURUSAN TIK',
    'mahasiswa_berpangkat' => 'ORGANISASI MAHASISWA|PNJ',
    'mahasiswa'            => 'Mahasiswa|PNJ',
];
$departmentLabel = $roleDepartmentLabels[$currentRole] ?? 'JURUSAN TIK|PNJ';
?>

<aside class="app-sidebar">
    <div class="sidebar-brand">
        <a href="/dashboard" class="sidebar-brand-link">
            <img src="/assets/images/Logo_Tandaku.svg" alt="Logo Tandaku" class="sidebar-brand-logo">
            <span class="sidebar-brand-name">Tandaku</span>
        </a>
    </div>

    <nav class="sidebar-nav" aria-label="Navigasi Utama">
        <ul class="sidebar-menu-list">
            <?php foreach ($menuItems as $item): 
                $isActive = ($currentActive === $item['id']) || 
                            ($item['id'] === 'dashboard' && $currentActive === 'audit_trail') ||
                            ($item['id'] === 'dokumen' && ($currentActive === 'dokumen' || $currentActive === 'pelacakan')) ||
                            ($item['id'] === 'pemantauan' && ($currentActive === 'pemantauan' || $currentActive === 'pengesahan')) ||
                            ($item['id'] === 'pengesahan' && ($currentActive === 'pengesahan' || $currentActive === 'pemantauan'));
            ?>
                <li class="sidebar-menu-item">
                    <a href="<?= e($item['url']) ?>" class="sidebar-menu-link <?= $isActive ? 'active' : '' ?>" <?= $isActive ? 'aria-current="page"' : '' ?>>
                        <i class="<?= e($item['icon']) ?> sidebar-menu-icon" aria-hidden="true"></i>
                        <span class="sidebar-menu-label"><?= e($item['label']) ?></span>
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
