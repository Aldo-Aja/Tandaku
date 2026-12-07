<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Helpers\Auth;
use App\Models\Document;
use App\Models\User;

class DashboardController extends Controller
{
    // Tampilkan dasbor sesuai role (Mahasiswa, Mahasiswa Berpangkat, Dosen) atau arahkan admin ke audit
    public function index(): void
    {
        Auth::requireAuth();

        $user = Auth::user();
        $userRole = $user['role'] ?? 'mahasiswa';

        // Admin (Super Admin, Admin Prodi, atau alias Admin Jurusan) diarahkan ke audit trail hash
        if (Document::isAdminRole($userRole)) {
            $auditController = new AuditController();
            $auditController->index();
            return;
        }

        $userName = $user['name'] ?? 'Pengguna';
        $userEmail = $user['email'] ?? '';
        $isDosen = ($userRole === 'dosen');
        $hasSigningAuthority = User::hasActiveSigningAuthority($user);
        $hasSigningPermission = false;
        foreach (['ttd_dokumen', 'catatan_revisi', 'pengesahan_final', 'bulk_sign'] as $signingTaskKey) {
            if (User::hasRolePermission($user, $signingTaskKey)) {
                $hasSigningPermission = true;
                break;
            }
        }
        $canAccessSigning = $hasSigningAuthority && $hasSigningPermission;

        // Ambil dokumen pengajuan milik pengguna (Dosen, Mahasiswa, Mahasiswa Berpangkat)
        $allDocuments = $isDosen
            ? Document::ownDocumentsForUser($user)
            : Document::allForUser($user);

        $waitingCount = 0;
        $revisionCount = 0;
        $completedCount = 0;
        $firstRevisionCode = '';

        foreach ($allDocuments as $docItem) {
            $statusUpper = strtoupper((string) ($docItem['status'] ?? ''));
            if ($statusUpper === 'MENUNGGU TTD') {
                $waitingCount++;
            } elseif ($statusUpper === 'PERLU REVISI') {
                $revisionCount++;
                if ($firstRevisionCode === '') {
                    $verPart = trim(explode('|', (string) ($docItem['version'] ?? ''))[0]);
                    if (str_starts_with(strtoupper($verPart), 'REV-')) {
                        $firstRevisionCode = $verPart;
                    }
                }
            } elseif ($statusUpper === 'SELESAI') {
                $completedCount++;
            }
        }

        $totalCount = count($allDocuments);

        $revSub = $firstRevisionCode !== ''
            ? ($firstRevisionCode . ' | Perlu perbaikan berkas')
            : ($revisionCount > 0 ? 'Perlu perbaikan & unggah ulang' : 'Tidak ada catatan revisi tertunda');

        $metrics = [
            'total' => [
                'label' => 'TOTAL PENGAJUAN',
                'count' => $totalCount . ' Berkas',
                'sub'   => 'Dokumen terdaftar di sistem',
            ],
            'waiting' => [
                'label' => 'MENUNGGU TTD',
                'count' => $waitingCount . ' Berkas',
                'sub'   => 'Dalam antrean verifikasi penandatangan',
            ],
            'revision' => [
                'label' => 'PERLU REVISI',
                'count' => $revisionCount . ' Berkas',
                'sub'   => $revSub,
            ],
            'completed' => [
                'label' => 'SELESAI DISAHKAN',
                'count' => $completedCount . ' Berkas',
                'sub'   => 'Dokumen sah & terenkripsi',
            ],
        ];

        $result = Document::filterAndPaginate($allDocuments, $_GET, false);

        $dashboardPageTitle = match ($userRole) {
            'dosen'                => 'Dasbor Dosen - Tandaku',
            'mahasiswa_berpangkat' => 'Dasbor Mahasiswa Berpangkat - Tandaku',
            default                => 'Dasbor Mahasiswa - Tandaku',
        };

        $this->render('dashboard/index', [
            'pageTitle'           => $dashboardPageTitle,
            'activeMenu'          => 'dashboard',
            'userName'            => $userName,
            'userEmail'           => $userEmail,
            'userRole'            => $userRole,
            'isDosen'             => $isDosen,
            'hasSigningAuthority' => $hasSigningAuthority,
            'canAccessSigning'    => $canAccessSigning,
            'tableTitle'          => 'Semua Pengajuan',
            'seeAllUrl'           => '/dokumen',
            'metrics'             => $metrics,
            'documents'           => $result['items'],
            'pagination'          => $result['pagination'],
            'extraStyles'         => ['/assets/css/mahasiswa-dashboard-docs.css'],
            'extraScripts'        => ['/assets/js/mahasiswa-dashboard-docs.js'],
        ], 'main');
    }
}
