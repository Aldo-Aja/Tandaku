<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Helpers\Auth;
use App\Helpers\Session;

class RoleController extends Controller
{
    // Halaman manajemen peran & hak akses (Admin Jurusan)
    public function index(): void
    {
        Auth::requireAuth();

        $user = Auth::user();
        $userName = $user['name'] ?? 'Admin Jurusan';
        $userRole = $user['role'] ?? 'admin_jurusan';

        // Hanya admin_jurusan yang dapat mengakses
        if ($userRole !== 'admin_jurusan') {
            Session::setFlash('danger', 'Akses ditolak: Halaman Manajemen Peran hanya dapat diakses oleh Admin Jurusan.');
            $this->redirect('/dashboard');
            return;
        }

        // Ringkasan metrik statistik peran
        $summary = [
            'total_roles'  => '3 Peran',
            'total_users'  => '248 Akun',
            'active_roles' => '3 Aktif',
        ];

        // Daftar peran terdaftar
        $roles = [
            [
                'id'          => 'mahasiswa',
                'name'        => 'Mahasiswa',
                'description' => 'Pengguna pengaju dokumen',
                'users_count' => 182,
                'tier'        => 'PENGAJU',
                'tier_class'  => 'tier-badge-pengaju',
                'main_tasks'  => 'Ajukan, lihat status, unduh dokumen',
                'status'      => 'AKTIF',
                'status_class'=> 'badge-status-active',
                'permissions' => [
                    'Mengajukan berkas baru secara mandiri atau via template',
                    'Memantau status dan alur timeline pengesahan berkas',
                    'Mengunggah berkas revisi hasil perbaikan',
                    'Mengunduh dokumen final terenkripsi (.enc) yang telah sah',
                ],
            ],
            [
                'id'          => 'dosen',
                'name'        => 'Dosen Pembimbing',
                'description' => 'Peninjau pertama dokumen',
                'users_count' => 34,
                'tier'        => 'PENINJAU',
                'tier_class'  => 'tier-badge-peninjau',
                'main_tasks'  => 'Tanda tangani, beri catatan revisi',
                'status'      => 'AKTIF',
                'status_class'=> 'badge-status-active',
                'permissions' => [
                    'Mengakses antrean pengesahan berkas mahasiswa',
                    'Membubuhkan tanda tangan digital dengan validasi PIN 6-digit',
                    'Menolak berkas dan memberikan instruksi perbaikan (catatan revisi)',
                    'Pengesahan massal (Bulk Sign) untuk dokumen sejenis',
                ],
            ],
            [
                'id'          => 'admin_jurusan',
                'name'        => 'Administrator',
                'description' => 'Pengelola sistem Tandaku',
                'users_count' => 16,
                'tier'        => 'SUPERADMIN',
                'tier_class'  => 'tier-badge-superadmin',
                'main_tasks'  => 'Kelola user, peran, konfigurasi sistem, audit trail',
                'status'      => 'AKTIF',
                'status_class'=> 'badge-status-active',
                'permissions' => [
                    'Mengelola data pengguna, penetapan peran, dan masa jabatan',
                    'Memantau alur antrean berkas dan mengirimkan pengingat SLA ke dosen',
                    'Melihat dasbor audit trail hash dan metrik performa birokrasi',
                    'Mengonfigurasi dan memelihara rantai alur persetujuan dokumen',
                ],
            ],
        ];

        // Matriks hak akses tugas
        $matrix = [
            [
                'task'      => 'Ajukan Dokumen Baru',
                'mahasiswa' => true,
                'dosen'     => false,
                'admin'     => false,
            ],
            [
                'task'      => 'Lihat Status Pengajuan',
                'mahasiswa' => true,
                'dosen'     => true,
                'admin'     => true,
            ],
            [
                'task'      => 'Tanda Tangani Dokumen',
                'mahasiswa' => false,
                'dosen'     => true,
                'admin'     => false,
            ],
            [
                'task'      => 'Beri Catatan Revisi',
                'mahasiswa' => false,
                'dosen'     => true,
                'admin'     => false,
            ],
            [
                'task'      => 'Pengesahan Final PDF',
                'mahasiswa' => false,
                'dosen'     => true,
                'admin'     => false,
            ],
            [
                'task'      => 'Bulk Sign Dokumen',
                'mahasiswa' => false,
                'dosen'     => true,
                'admin'     => false,
            ],
            [
                'task'      => 'Akses Audit Trail Hash',
                'mahasiswa' => false,
                'dosen'     => false,
                'admin'     => true,
            ],
            [
                'task'      => 'Kelola Pengguna & Peran',
                'mahasiswa' => false,
                'dosen'     => false,
                'admin'     => true,
            ],
            [
                'task'      => 'Atur Master TTD & PIN',
                'mahasiswa' => false,
                'dosen'     => true,
                'admin'     => true,
            ],
        ];

        $this->render('role/index', [
            'pageTitle'  => 'Role Management - Tandaku',
            'activeMenu' => 'roles',
            'userName'   => $userName,
            'userRole'   => $userRole,
            'summary'    => $summary,
            'roles'      => $roles,
            'matrix'     => $matrix,
        ], 'main');
    }
}
