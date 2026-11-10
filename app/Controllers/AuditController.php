<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Helpers\Auth;
use App\Helpers\Session;

class AuditController extends Controller
{
    // Halaman audit trail hash untuk admin jurusan
    public function index(): void
    {
        Auth::requireAuth();
        Auth::requireRole(['admin_jurusan']);

        $user = Auth::user();
        $userName = $user['name'] ?? 'Admin Jurusan TIK';
        $userRole = $user['role'] ?? 'admin_jurusan';

        // Data metrik utama
        $summary = [
            'total_documents'  => '1.284',
            'average_duration' => '1,4 Hari',
            'stuck_documents'  => '2 Berkas',
        ];

        // Durasi tunggu per tahap
        $stageDurations = [
            [
                'stage'      => 'Koordinator Prodi',
                'duration'   => '3,8 Hari',
                'percentage' => 85,
                'color'      => '#D97706', // Amber / Orange
                'text_color' => '#92400E',
            ],
            [
                'stage'      => 'Pengesahan Kajur',
                'duration'   => '1,4 Hari',
                'percentage' => 45,
                'color'      => '#5E4AE3', // Purple / Primary
                'text_color' => '#4338CA',
            ],
            [
                'stage'      => 'Dosen Pembimbing',
                'duration'   => '0,9 Hari',
                'percentage' => 30,
                'color'      => '#10B981', // Green
                'text_color' => '#166534',
            ],
        ];

        // Riwayat log audit
        $auditLogs = [
            [
                'log_id'      => 'LOG-99412',
                'timestamp'   => '2026-10-23 | 19:20',
                'user_name'   => 'Dr. Bambang Sutrisno, M.T.',
                'user_role'   => 'Dosen Pembimbing',
                'activity'    => 'Pengesahan Dokumen Digital (DOC-2026-00842)',
                'chain_hash'  => '7c4a8d... -> 9f86d081884c',
                'status'      => 'VALID',
                'status_type' => 'success',
            ],
            [
                'log_id'      => 'LOG-99408',
                'timestamp'   => '2026-10-23 | 16:05',
                'user_name'   => 'Dewi Lestari',
                'user_role'   => 'Mahasiswa',
                'activity'    => 'Unggah Revisi Berkas (v2 · 2.4 MB)',
                'chain_hash'  => '3a1f90... -> 7c4a8d09ca37',
                'status'      => 'VALID',
                'status_type' => 'processing',
            ],
            [
                'log_id'      => 'LOG-99395',
                'timestamp'   => '2026-10-22 | 11:42',
                'user_name'   => 'Dr. Bambang Sutrisno, M.T.',
                'user_role'   => 'Koordinator Prodi',
                'activity'    => 'Catatan Perbaikan Dokumen (REV-8801)',
                'chain_hash'  => 'e81b44... -> 3a1f90e21190',
                'status'      => 'VALID',
                'status_type' => 'warning',
            ],
            [
                'log_id'      => 'LOG-99380',
                'timestamp'   => '2026-10-22 | 08:30',
                'user_name'   => 'Dr. Eng. Rusmadi, S.T., M.T.',
                'user_role'   => 'Ketua Jurusan TIK',
                'activity'    => 'Finalisasi Kriptografi & TTD Dokumen (DOC-2026-00798)',
                'chain_hash'  => '1d4a7b... -> e81b44c8034a',
                'status'      => 'VALID',
                'status_type' => 'success',
            ],
        ];

        $this->render('audit/index', [
            'pageTitle'      => 'Dashboard Admin - Audit Trail Hash',
            'activeMenu'     => 'dashboard',
            'userName'       => $userName,
            'userRole'       => $userRole,
            'summary'        => $summary,
            'stageDurations' => $stageDurations,
            'auditLogs'      => $auditLogs,
        ], 'main');
    }
}
