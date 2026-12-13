<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Helpers\Auth;
use App\Helpers\Csrf;
use App\Helpers\Session;
use App\Models\User;

class RoleController extends Controller
{
    private const OLD_FORM_SESSION_KEY = '_old_role_user_form';
    private const FORM_ERRORS_SESSION_KEY = '_role_user_form_errors';

    // Halaman utama manajemen peran & matriks hak akses (Super Admin & Admin Prodi)
    public function index(): void
    {
        $admin = $this->requireAdminUser();
        if ($admin === null) {
            return;
        }

        $isSuperAdmin = User::isSuperAdminRole((string) ($admin['role'] ?? ''));
        $prodiScope = User::resolveAdminProdiScope($admin);
        $counts = User::roleManagementSummary($prodiScope);

        $summary = [
            'total_roles'  => $counts['total_roles'] . ' Peran',
            'total_users'  => number_format((int) $counts['total_users'], 0, ',', '.') . ' Akun',
            'active_roles' => $counts['active_roles'] . ' Aktif',
        ];

        $roles = [
            [
                'id'           => 'mahasiswa',
                'name'         => 'Mahasiswa',
                'description'  => 'Pengguna pengaju & organisasi kemahasiswaan',
                'users_count'  => (int) $counts['mahasiswa_count'],
                'tier'         => 'PENGAJU',
                'tier_class'   => 'tier-badge-pengaju',
                'main_tasks'   => 'Ajukan dokumen, lihat status, unduh hasil',
                'status'       => 'AKTIF',
                'status_class' => 'badge-status-active',
                'url'          => '/peran/mahasiswa',
            ],
            [
                'id'           => 'dosen',
                'name'         => 'Dosen Pembimbing',
                'description'  => 'Peninjau dan penandatangan dokumen berjenjang',
                'users_count'  => (int) $counts['dosen_count'],
                'tier'         => 'PENINJAU',
                'tier_class'   => 'tier-badge-peninjau',
                'main_tasks'   => 'Tanda tangani, beri catatan revisi, TTD massal',
                'status'       => 'AKTIF',
                'status_class' => 'badge-status-active',
                'url'          => '/peran/dosen',
            ],
        ];

        if ($isSuperAdmin) {
            $roles[] = [
                'id'           => 'admin',
                'name'         => 'Administrator',
                'description'  => 'Pengelola sistem (Super Admin & Admin Prodi) Jurusan TIK',
                'users_count'  => (int) $counts['admin_count'],
                'tier'         => 'ADMIN PRODI',
                'tier_class'   => 'tier-badge-superadmin',
                'main_tasks'   => 'Kelola pengguna, peran, pemantauan berkas, jejak audit',
                'status'       => 'AKTIF',
                'status_class' => 'badge-status-active',
                'url'          => '/peran/admin',
            ];
        }

        $matrix = User::getRolePermissionsMatrix();

        $this->render('role/index', [
            'pageTitle'    => 'Manajemen Peran - Tandaku',
            'activeMenu'   => 'roles',
            'userName'     => $admin['name'] ?? 'Administrator',
            'userRole'     => $admin['role'] ?? 'super_admin',
            'isSuperAdmin' => $isSuperAdmin,
            'prodiScope'   => $prodiScope,
            'summary'      => $summary,
            'roles'        => $roles,
            'matrix'       => $matrix,
            'extraScripts' => ['/assets/js/admin-roles.js'],
        ], 'main');
    }

    // Daftar pengguna kelompok Mahasiswa (Mahasiswa & Mahasiswa Berpangkat)
    public function mahasiswa(): void
    {
        $admin = $this->requireAdminUser();
        if ($admin === null) {
            return;
        }

        $this->renderUserGroupList($admin, 'mahasiswa');
    }

    public function createMahasiswa(): void
    {
        $admin = $this->requireAdminUser();
        if ($admin === null) {
            return;
        }

        $this->renderUserForm($admin, 'mahasiswa', 'create', null);
    }

    public function storeMahasiswa(): void
    {
        $this->handleCreateUser('mahasiswa');
    }

    public function editMahasiswa(): void
    {
        $admin = $this->requireAdminUser();
        if ($admin === null) {
            return;
        }

        $prodiScope = User::resolveAdminProdiScope($admin);
        $targetId = $this->resolveTargetIdFromRequest();
        $targetUser = User::findManagedUser($targetId, $prodiScope);
        if (!$targetUser || !in_array($targetUser['role'], ['mahasiswa', 'mahasiswa_berpangkat'], true)) {
            Session::setFlash('danger', 'Akun mahasiswa yang dimaksud tidak ditemukan atau berada di luar program studi Anda.');
            $this->redirect('/peran/mahasiswa');
            return;
        }

        $this->renderUserForm($admin, 'mahasiswa', 'edit', $targetUser);
    }

    public function updateMahasiswa(): void
    {
        $this->handleUpdateUser('mahasiswa');
    }

    // Daftar pengguna kelompok Dosen
    public function dosen(): void
    {
        $admin = $this->requireAdminUser();
        if ($admin === null) {
            return;
        }

        $this->renderUserGroupList($admin, 'dosen');
    }

    public function createDosen(): void
    {
        $admin = $this->requireAdminUser();
        if ($admin === null) {
            return;
        }

        $this->renderUserForm($admin, 'dosen', 'create', null);
    }

    public function storeDosen(): void
    {
        $this->handleCreateUser('dosen');
    }

    public function editDosen(): void
    {
        $admin = $this->requireAdminUser();
        if ($admin === null) {
            return;
        }

        $prodiScope = User::resolveAdminProdiScope($admin);
        $targetId = $this->resolveTargetIdFromRequest();
        $targetUser = User::findManagedUser($targetId, $prodiScope);
        if (!$targetUser || $targetUser['role'] !== 'dosen') {
            Session::setFlash('danger', 'Akun dosen yang dimaksud tidak ditemukan atau berada di luar program studi Anda.');
            $this->redirect('/peran/dosen');
            return;
        }

        $this->renderUserForm($admin, 'dosen', 'edit', $targetUser);
    }

    public function updateDosen(): void
    {
        $this->handleUpdateUser('dosen');
    }

    // Daftar akun Administrator (khusus Super Admin)
    public function admins(): void
    {
        $admin = $this->requireSuperAdminUser();
        if ($admin === null) {
            return;
        }

        $this->renderUserGroupList($admin, 'admin');
    }

    public function createAdmin(): void
    {
        $admin = $this->requireSuperAdminUser();
        if ($admin === null) {
            return;
        }

        $this->renderUserForm($admin, 'admin', 'create', null);
    }

    public function storeAdmin(): void
    {
        $admin = $this->requireSuperAdminUser();
        if ($admin === null) {
            return;
        }

        $this->handleCreateUser('admin');
    }

    public function editAdmin(): void
    {
        $admin = $this->requireSuperAdminUser();
        if ($admin === null) {
            return;
        }

        $targetId = $this->resolveTargetIdFromRequest();
        $targetUser = User::findManagedUser($targetId);
        if (!$targetUser || !User::isAdminRole((string) ($targetUser['role'] ?? ''))) {
            Session::setFlash('danger', 'Akun administrator yang dimaksud tidak ditemukan.');
            $this->redirect('/peran/admin');
            return;
        }

        $this->renderUserForm($admin, 'admin', 'edit', $targetUser);
    }

    public function updateAdmin(): void
    {
        $admin = $this->requireSuperAdminUser();
        if ($admin === null) {
            return;
        }

        $this->handleUpdateUser('admin');
    }

    // Nonaktifkan (Deactive) atau aktifkan kembali akun pengguna (POST /peran/status)
    public function updateStatus(): void
    {
        $admin = $this->requireAdminUser();
        if ($admin === null) {
            return;
        }

        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
            $this->redirect('/peran');
            return;
        }

        $group = strtolower(trim((string) ($_POST['group'] ?? 'mahasiswa')));
        $isSuperAdmin = User::isSuperAdminRole((string) ($admin['role'] ?? ''));

        $redirectPath = match ($group) {
            'dosen' => '/peran/dosen',
            'admin' => $isSuperAdmin ? '/peran/admin' : '/peran',
            default => '/peran/mahasiswa',
        };

        $csrfToken = is_string($_POST['_csrf_token'] ?? null) ? $_POST['_csrf_token'] : '';
        if (!Csrf::validate($csrfToken)) {
            Session::setFlash('danger', 'Sesi formulir kedaluwarsa atau token CSRF tidak valid. Silakan ulangi kembali.');
            $this->redirect($redirectPath);
            return;
        }

        if ($group === 'admin' && !$isSuperAdmin) {
            Session::setFlash('danger', 'Akses ditolak: hanya Super Admin yang dapat mengubah status akun Administrator.');
            $this->redirect('/peran');
            return;
        }

        $targetId = isset($_POST['target_user_id']) && is_scalar($_POST['target_user_id'])
            ? (int) $_POST['target_user_id']
            : 0;
        $newStatus = strtolower(trim((string) ($_POST['status'] ?? 'inactive')));

        $result = User::setAccountStatus(
            $targetId,
            $newStatus,
            (int) ($admin['id'] ?? 0),
            (string) ($admin['name'] ?? 'Administrator'),
            (string) ($admin['role'] ?? '')
        );

        if (!$result['ok']) {
            Session::setFlash('danger', $result['error'] !== '' ? $result['error'] : 'Gagal mengubah status akun pengguna.');
            $this->redirect($redirectPath);
            return;
        }

        $targetName = (string) ($result['user']['name'] ?? 'Pengguna');
        $msg = $newStatus === 'inactive'
            ? "Akun {$targetName} berhasil dinonaktifkan dan dicatat pada jejak audit."
            : "Akun {$targetName} berhasil diaktifkan kembali dan dicatat pada jejak audit.";
        Session::setFlash('success', $msg);
        $this->redirect($redirectPath);
    }

    // Simpan pembaruan hak akses per kelompok peran (POST /peran/hak-akses)
    public function updatePermissions(): void
    {
        $admin = $this->requireAdminUser();
        if ($admin === null) {
            return;
        }

        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
            $this->redirect('/peran');
            return;
        }

        $isSuperAdmin = User::isSuperAdminRole((string) ($admin['role'] ?? ''));
        $group = strtolower(trim((string) ($_POST['group'] ?? '')));

        // Keamanan (HIGH-01): Matriks role_permissions bersifat global lintas prodi,
        // sehingga hanya Super Admin yang boleh mengubahnya.
        if (!$isSuperAdmin) {
            Session::setFlash('danger', 'Akses ditolak: hanya Super Admin yang dapat mengubah matriks hak akses global.');
            $this->redirect('/peran');
            return;
        }

        $safeReturnMap = [
            'mahasiswa'     => '/peran/mahasiswa',
            'dosen'         => '/peran/dosen',
            'admin'         => '/peran/admin',
            'admin_prodi'   => '/peran/admin',
            'super_admin'   => '/peran/admin',
            'admin_jurusan' => '/peran/admin',
        ];
        $redirectPath = $safeReturnMap[$group] ?? '/peran';

        $csrfToken = is_string($_POST['_csrf_token'] ?? null) ? $_POST['_csrf_token'] : '';
        if (!Csrf::validate($csrfToken)) {
            Session::setFlash('danger', 'Sesi formulir kedaluwarsa atau token CSRF tidak valid. Silakan ulangi kembali.');
            $this->redirect($redirectPath);
            return;
        }

        $submittedTasks = is_array($_POST['tasks'] ?? null) ? $_POST['tasks'] : [];
        $result = User::updateGroupPermissions($admin, $group, $submittedTasks);

        if (!$result['ok']) {
            Session::setFlash('danger', $result['error'] !== '' ? $result['error'] : 'Gagal memperbarui matriks hak akses.');
            $this->redirect($redirectPath);
            return;
        }

        if (!empty($result['blocked_invariants']) && (int) ($result['changed_count'] ?? 0) === 0) {
            Session::setFlash('warning', 'Hak akses yang dikunci oleh kebijakan keamanan sistem tetap dipertahankan sesuai aturan standar keamanan.');
        } elseif (!empty($result['blocked_invariants'])) {
            Session::setFlash('success', 'Hak akses peran berhasil diperbarui. Sebagian izin yang dikunci kebijakan keamanan tetap dipertahankan.');
        } else {
            Session::setFlash('success', 'Matriks hak akses peran berhasil diperbarui dan dicatat pada jejak audit.');
        }

        $this->redirect($redirectPath);
    }

    private function requireAdminUser(): ?array
    {
        Auth::requireAuth();

        $user = Auth::user();
        if ($user === null) {
            Session::setFlash('warning', 'Sesi Anda telah berakhir. Silakan masuk kembali.');
            $this->redirect('/login');
            return null;
        }

        if (!User::isAdminRole((string) ($user['role'] ?? ''))) {
            Session::setFlash('danger', 'Akses ditolak: Halaman Manajemen Peran hanya dapat diakses oleh Administrator.');
            $this->redirect('/dashboard');
            return null;
        }

        return $user;
    }

    private function requireSuperAdminUser(): ?array
    {
        $admin = $this->requireAdminUser();
        if ($admin === null) {
            return null;
        }

        if (!User::isSuperAdminRole((string) ($admin['role'] ?? ''))) {
            Session::setFlash('danger', 'Akses ditolak: hanya Super Admin yang memiliki wewenang mengelola akun Administrator.');
            $this->redirect('/peran');
            return null;
        }

        return $admin;
    }

    private function renderUserGroupList(array $admin, string $group): void
    {
        $isSuperAdmin = User::isSuperAdminRole((string) ($admin['role'] ?? ''));
        $prodiScope = User::resolveAdminProdiScope($admin);

        $configs = [
            'mahasiswa' => [
                'pageTitle'       => 'Manajemen Peran Mahasiswa - Tandaku',
                'title'           => 'Manajemen Peran Mahasiswa',
                'subtitle'        => $prodiScope !== null
                    ? "Kelola akun mahasiswa pengaju dan mahasiswa berpangkat pada Program Studi {$prodiScope}."
                    : 'Kelola akun mahasiswa pengaju, mahasiswa berpangkat organisasi, program studi, kelas, dan status keaktifan.',
                'cardTitle'       => 'Semua Manajemen Peran Mahasiswa',
                'basePath'        => '/peran/mahasiswa',
                'addUrl'          => '/peran/mahasiswa/tambah',
                'addLabel'        => '+ Tambah Mahasiswa',
                'editPath'        => '/peran/mahasiswa/edit',
                'showKelasFilter' => true,
                'showProdiFilter' => ($prodiScope === null),
                'showKelasColumn' => true,
                'showRoleColumn'  => true,
                'canAdd'          => true,
                'canEdit'         => true,
                'idLabel'         => 'NIM',
                'modalRoleLabel'  => 'Mahasiswa',
            ],
            'dosen' => [
                'pageTitle'       => 'Manajemen Peran Dosen - Tandaku',
                'title'           => 'Manajemen Peran Dosen',
                'subtitle'        => $prodiScope !== null
                    ? "Kelola akun dosen pembimbing dan jabatan pada Program Studi {$prodiScope}."
                    : 'Kelola akun dosen pembimbing, koordinator program studi, ketua jurusan, jabatan aktif, dan status akun.',
                'cardTitle'       => 'Semua Manajemen Peran Dosen',
                'basePath'        => '/peran/dosen',
                'addUrl'          => '/peran/dosen/tambah',
                'addLabel'        => '+ Tambah Dosen',
                'editPath'        => '/peran/dosen/edit',
                'showKelasFilter' => false,
                'showProdiFilter' => ($prodiScope === null),
                'showKelasColumn' => false,
                'showRoleColumn'  => false,
                'canAdd'          => true,
                'canEdit'         => true,
                'idLabel'         => 'NIP',
                'modalRoleLabel'  => 'Dosen Pembimbing',
            ],
            'admin' => [
                'pageTitle'       => 'Manajemen Peran Admin - Tandaku',
                'title'           => 'Manajemen Peran Admin',
                'subtitle'        => 'Kelola akun Super Admin dan Admin Prodi Jurusan TIK yang bertugas mengelola pengguna, pemantauan berkas, dan jejak audit.',
                'cardTitle'       => 'Semua Manajemen Peran Administrator',
                'basePath'        => '/peran/admin',
                'addUrl'          => '/peran/admin/tambah',
                'addLabel'        => '+ Tambah Admin',
                'editPath'        => '/peran/admin/edit',
                'showKelasFilter' => false,
                'showProdiFilter' => true,
                'showKelasColumn' => false,
                'showRoleColumn'  => true,
                'canAdd'          => $isSuperAdmin,
                'canEdit'         => $isSuperAdmin,
                'idLabel'         => 'NIP',
                'modalRoleLabel'  => 'Administrator',
            ],
        ];

        $cfg = $configs[$group] ?? $configs['mahasiswa'];
        $result = User::listUsersByGroup($group, $_GET, $prodiScope);
        $matrix = User::getRolePermissionsMatrix();

        $this->render('role/users', [
            'pageTitle'    => $cfg['pageTitle'],
            'activeMenu'   => 'roles',
            'searchAction' => $cfg['basePath'],
            'userName'     => $admin['name'] ?? 'Administrator',
            'userRole'     => $admin['role'] ?? 'super_admin',
            'adminUserId'  => (int) ($admin['id'] ?? 0),
            'isSuperAdmin' => $isSuperAdmin,
            'prodiScope'   => $prodiScope,
            'group'        => $group,
            'groupConfig'  => $cfg,
            'users'        => $result['items'],
            'prodiOptions' => $result['prodi_options'],
            'kelasOptions' => $result['kelas_options'],
            'filters'      => $result['filters'],
            'hasFilters'   => $result['has_filters'],
            'pagination'   => $result['pagination'],
            'matrix'       => $matrix,
            'csrfToken'    => Csrf::getToken(),
            'extraScripts' => ['/assets/js/admin-roles.js'],
        ], 'main');
    }

    private function renderUserForm(array $admin, string $group, string $mode, ?array $targetUser): void
    {
        $isSuperAdmin = User::isSuperAdminRole((string) ($admin['role'] ?? ''));
        $prodiScope = User::resolveAdminProdiScope($admin);

        $oldInput = Session::get(self::OLD_FORM_SESSION_KEY);
        $errors = Session::get(self::FORM_ERRORS_SESSION_KEY);
        Session::remove(self::OLD_FORM_SESSION_KEY);
        Session::remove(self::FORM_ERRORS_SESSION_KEY);

        $isEdit = ($mode === 'edit' && $targetUser !== null);
        $groupTitle = match ($group) {
            'dosen' => 'Dosen',
            'admin' => 'Admin',
            default => 'Mahasiswa',
        };
        $pageHeading = ($isEdit ? 'Ubah ' : 'Tambah ') . $groupTitle;
        $listUrl = match ($group) {
            'dosen' => '/peran/dosen',
            'admin' => '/peran/admin',
            default => '/peran/mahasiswa',
        };
        $formAction = $isEdit
            ? $listUrl . '/edit?id=' . (int) $targetUser['id']
            : $listUrl . '/tambah';

        $defaultRole = match ($group) {
            'dosen' => 'dosen',
            'admin' => 'admin_prodi',
            default => 'mahasiswa',
        };
        $defaultProdi = $prodiScope !== null
            ? $prodiScope
            : (string) ($targetUser['prodi'] ?? '');

        $formValues = [
            'name'          => (string) ($targetUser['name'] ?? ''),
            'email'         => (string) ($targetUser['email'] ?? ''),
            'nim_nip'       => (string) ($targetUser['nim_nip'] ?? ''),
            'prodi'         => $defaultProdi,
            'kelas'         => (string) ($targetUser['kelas'] ?? ''),
            'tanggal_masuk' => (string) ($targetUser['tanggal_masuk'] ?? ''),
            'tahun_masuk'   => !empty($targetUser['tanggal_masuk']) ? substr((string) $targetUser['tanggal_masuk'], 0, 4) : '',
            'role'          => (string) ($targetUser['role'] ?? $defaultRole),
            'status'        => (string) ($targetUser['status'] ?? 'active'),
            'position_name' => (string) ($targetUser['position_name'] ?? ''),
            'valid_from'    => (string) ($targetUser['valid_from'] ?? date('Y-m-d')),
            'valid_until'   => (string) ($targetUser['valid_until'] ?? date('Y-m-d', strtotime('+1 year'))),
            'has_pin'       => (bool) ($targetUser['has_pin'] ?? false),
        ];

        if (is_array($oldInput)) {
            foreach (['name', 'email', 'nim_nip', 'prodi', 'kelas', 'kelas_group', 'tanggal_masuk', 'tahun_masuk', 'role', 'status', 'position_name', 'valid_from', 'valid_until'] as $field) {
                if ($field === 'prodi' && $prodiScope !== null) {
                    continue;
                }
                if (isset($oldInput[$field]) && is_string($oldInput[$field])) {
                    $formValues[$field] = $oldInput[$field];
                }
            }
        }

        $this->render('role/form', [
            'pageTitle'    => "{$pageHeading} - Tandaku",
            'activeMenu'   => 'roles',
            'userName'     => $admin['name'] ?? 'Administrator',
            'userRole'     => $admin['role'] ?? 'super_admin',
            'isSuperAdmin' => $isSuperAdmin,
            'prodiScope'   => $prodiScope,
            'group'        => $group,
            'mode'         => $mode,
            'isEdit'       => $isEdit,
            'pageHeading'  => $pageHeading,
            'listUrl'      => $listUrl,
            'formAction'   => $formAction,
            'targetUser'   => $targetUser,
            'formValues'   => $formValues,
            'formErrors'   => is_array($errors) ? $errors : [],
            'csrfToken'    => Csrf::getToken(),
            'extraStyles'  => ['/assets/css/admin-monitoring.css'],
            'extraScripts' => ['/assets/js/admin-monitoring.js', '/assets/js/admin-roles.js'],
        ], 'main');
    }

    private function handleCreateUser(string $group): void
    {
        $admin = $this->requireAdminUser();
        if ($admin === null) {
            return;
        }

        $listUrl = match ($group) {
            'dosen' => '/peran/dosen',
            'admin' => '/peran/admin',
            default => '/peran/mahasiswa',
        };
        $addUrl = $listUrl . '/tambah';

        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
            $this->redirect($addUrl);
            return;
        }

        $csrfToken = is_string($_POST['_csrf_token'] ?? null) ? $_POST['_csrf_token'] : '';
        if (!Csrf::validate($csrfToken)) {
            Session::setFlash('danger', 'Sesi formulir kedaluwarsa atau token CSRF tidak valid. Silakan ulangi kembali.');
            $this->redirect($addUrl);
            return;
        }

        $result = User::createManagedUser($admin, $group, $_POST);
        if (!$result['ok']) {
            $this->storeOldFormState($_POST, $result['errors'] ?? []);
            $firstErr = reset($result['errors']);
            Session::setFlash('danger', is_string($firstErr) && $firstErr !== '' ? $firstErr : 'Data pengguna tidak valid.');
            $this->redirect($addUrl);
            return;
        }

        $createdName = (string) ($result['user']['name'] ?? 'Pengguna');
        $successMsg = "Akun {$createdName} berhasil ditambahkan dan dicatat pada jejak audit.";
        if (!empty($result['default_pin_applied'])) {
            $successMsg .= ' PIN default Mahasiswa Berpangkat otomatis diatur dari 6 digit tengah NIM (contoh: 2507411090 → 741109).';
        }
        Session::setFlash('success', $successMsg);
        $this->redirect($listUrl);
    }

    private function handleUpdateUser(string $group): void
    {
        $admin = $this->requireAdminUser();
        if ($admin === null) {
            return;
        }

        $listUrl = match ($group) {
            'dosen' => '/peran/dosen',
            'admin' => '/peran/admin',
            default => '/peran/mahasiswa',
        };
        $targetId = $this->resolveTargetIdFromRequest();
        $editUrl = $targetId > 0 ? ($listUrl . '/edit?id=' . $targetId) : $listUrl;

        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
            $this->redirect($editUrl);
            return;
        }

        $csrfToken = is_string($_POST['_csrf_token'] ?? null) ? $_POST['_csrf_token'] : '';
        if (!Csrf::validate($csrfToken)) {
            Session::setFlash('danger', 'Sesi formulir kedaluwarsa atau token CSRF tidak valid. Silakan ulangi kembali.');
            $this->redirect($editUrl);
            return;
        }

        if ($targetId <= 0) {
            Session::setFlash('danger', 'ID pengguna yang akan diperbarui tidak valid.');
            $this->redirect($listUrl);
            return;
        }

        $result = User::updateManagedUser($admin, $group, $targetId, $_POST);
        if (!$result['ok']) {
            $this->storeOldFormState($_POST, $result['errors'] ?? []);
            $firstErr = reset($result['errors']);
            Session::setFlash('danger', is_string($firstErr) && $firstErr !== '' ? $firstErr : 'Gagal memperbarui data pengguna.');
            $this->redirect($editUrl);
            return;
        }

        $updatedName = (string) ($result['user']['name'] ?? 'Pengguna');
        $successMsg = "Data akun {$updatedName} berhasil diperbarui dan dicatat pada jejak audit.";
        if (!empty($result['default_pin_applied'])) {
            $successMsg .= ' PIN default Mahasiswa Berpangkat otomatis diatur dari 6 digit tengah NIM (contoh: 2507411090 → 741109).';
        }
        Session::setFlash('success', $successMsg);
        $this->redirect($listUrl);
    }

    private function resolveTargetIdFromRequest(): int
    {
        $getId = isset($_GET['id']) && is_scalar($_GET['id']) ? (int) $_GET['id'] : 0;
        $postId = isset($_POST['id']) && is_scalar($_POST['id']) ? (int) $_POST['id'] : 0;

        if ($getId > 0 && $postId > 0 && $getId !== $postId) {
            return 0;
        }

        return $getId > 0 ? $getId : $postId;
    }

    private function storeOldFormState(array $input, array $errors): void
    {
        // Jangan pernah menyimpan kata sandi atau PIN ke dalam sesi
        $safeOld = [];
        foreach (['name', 'email', 'nim_nip', 'prodi', 'kelas', 'kelas_group', 'tanggal_masuk', 'tahun_masuk', 'role', 'status', 'position_name', 'valid_from', 'valid_until'] as $field) {
            if (isset($input[$field]) && is_scalar($input[$field])) {
                $safeOld[$field] = trim((string) $input[$field]);
            }
        }
        Session::set(self::OLD_FORM_SESSION_KEY, $safeOld);
        Session::set(self::FORM_ERRORS_SESSION_KEY, $errors);
    }
}
