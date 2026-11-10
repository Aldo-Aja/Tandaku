<?php

namespace App\Controllers;

use App\Core\Controller;
use App\Helpers\Auth;
use App\Helpers\Session;

class DashboardController extends Controller
{
    // Tampilkan dasbor mahasiswa atau arahkan admin ke audit
    public function index(): void
    {
        Auth::requireAuth();

        $user = Auth::user();
        $userRole = $user['role'] ?? 'mahasiswa';

        // Admin jurusan diarahkan ke audit trail hash
        if ($userRole === 'admin_jurusan') {
            $auditController = new AuditController();
            $auditController->index();
            return;
        }

        $userName = $user['name'] ?? 'Pengguna';
        $userEmail = $user['email'] ?? '';

        // Metrik statistik dokumen
        $metrics = [
            'total' => [
                'label' => 'TOTAL PENGAJUAN',
                'count' => '8 Berkas',
                'sub'   => 'Dokumen terdaftar di sistem',
            ],
            'waiting' => [
                'label' => 'MENUNGGU TTD',
                'count' => '2 Berkas',
                'sub'   => 'Dalam antrean verifikasi dosen',
            ],
            'revision' => [
                'label' => 'PERLU REVISI',
                'count' => '1 Berkas',
                'sub'   => 'REV-8801 | Perlu perbaikan berkas',
            ],
            'completed' => [
                'label' => 'SELESAI DISAHKAN',
                'count' => '5 Berkas',
                'sub'   => 'Dokumen sah & terenkripsi',
            ],
        ];

        // Daftar dokumen terbaru pengguna
        $documents = [
            [
                'id'           => 'DOC-2026-00842',
                'title'        => 'Lembar Persetujuan Sidang Tugas Akhir',
                'version'      => 'v2 | 2.4 MB',
                'submitted_at' => '20-10-2026',
                'stage'        => 'Koordinator Prodi',
                'signer'       => 'Dr. Bambang Sutrisno, M.T.',
                'status'       => 'MENUNGGU TTD',
                'status_type'  => 'warning',
                'action_label' => 'Lihat',
                'action_url'   => '/pelacakan/detail?id=DOC-2026-00842',
            ],
            [
                'id'           => 'DOC-2026-00815',
                'title'        => 'Surat Pengantar Magang Industri TIK',
                'version'      => 'REV-8801 | 1.8 MB',
                'submitted_at' => '18-10-2026',
                'stage'        => 'Dosen Pembimbing',
                'signer'       => 'Dr. Bambang Sutrisno, M.T.',
                'status'       => 'PERLU REVISI',
                'status_type'  => 'warning',
                'action_label' => 'Ajukan Ulang',
                'action_url'   => '/revisi?id=DOC-2026-00815',
            ],
            [
                'id'           => 'DOC-2026-00798',
                'title'        => 'Formulir Bebas Tanggungan Lab Komputer',
                'version'      => 'v1 | 1.1 MB',
                'submitted_at' => '15-10-2026',
                'stage'        => 'Pengesahan Kajur',
                'signer'       => 'Tahap akhir disahkan',
                'status'       => 'SELESAI',
                'status_type'  => 'success',
                'action_label' => 'Unduh',
                'action_url'   => '#',
            ],
            [
                'id'           => 'DOC-2026-00750',
                'title'        => 'Surat Rekomendasi Beasiswa Akademik',
                'version'      => 'v1 | 850 KB',
                'submitted_at' => '05-10-2026',
                'stage'        => 'Pengesahan Kajur',
                'signer'       => 'Tahap akhir disahkan',
                'status'       => 'SELESAI',
                'status_type'  => 'success',
                'action_label' => 'Unduh',
                'action_url'   => '#',
            ],
        ];

        $this->render('dashboard/index', [
            'pageTitle'  => 'Dasbor Mahasiswa - Tandaku',
            'activeMenu' => 'dashboard',
            'userName'   => $userName,
            'userEmail'  => $userEmail,
            'userRole'   => $userRole,
            'metrics'    => $metrics,
            'documents'  => $documents,
        ], 'main');
    }
}
