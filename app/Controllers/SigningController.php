<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Helpers\Auth;

class SigningController extends Controller
{
    // Halaman pengesahan antrean dokumen digital
    public function index(): void
    {
        Auth::requireAuth();

        $user = Auth::user();
        $userName = $user['name'] ?? 'Pengguna';
        $userRole = $user['role'] ?? 'admin_jurusan';

        // Berkas antrean tanda tangan / pengesahan
        $pendingDocuments = [
            [
                'id'           => 'DOC-2026-00842',
                'title'        => 'Lembar Persetujuan Sidang Tugas Akhir',
                'submitter'    => 'Dewi Lestari (Mahasiswa)',
                'submitted_at' => '20-10-2026',
                'stage'        => 'Pengesahan Akhir Jurusan',
                'status'       => 'MENUNGGU TTD',
                'file_size'    => '2.4 MB',
            ],
            [
                'id'           => 'DOC-2026-00839',
                'title'        => 'Formulir Bebas Tanggungan Laboratorium Komputer',
                'submitter'    => 'Ahmad Fauzi (Mahasiswa Berpangkat)',
                'submitted_at' => '21-10-2026',
                'stage'        => 'Verifikasi & Pengesahan Digital',
                'status'       => 'MENUNGGU TTD',
                'file_size'    => '1.1 MB',
            ],
        ];

        $this->render('signing/index', [
            'pageTitle'        => 'Pengesahan Dokumen - Tandaku',
            'activeMenu'       => 'pengesahan',
            'userName'         => $userName,
            'userRole'         => $userRole,
            'pendingDocuments' => $pendingDocuments,
        ], 'main');
    }
}
