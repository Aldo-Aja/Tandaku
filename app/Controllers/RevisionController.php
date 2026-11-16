<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Helpers\Auth;
use App\Helpers\Session;

class RevisionController extends Controller
{
    // Halaman catatan revisi mahasiswa
    public function index(): void
    {
        Auth::requireAuth();

        $user = Auth::user();
        $userName = $user['name'] ?? 'Pengguna';
        $userRole = $user['role'] ?? 'mahasiswa';

        if ($userRole === 'admin_jurusan' || $userRole === 'dosen') {
            Session::setFlash('danger', 'Hanya mahasiswa pengaju dokumen yang dapat mengakses atau mengunggah catatan revisi.');
            $this->redirect('/dokumen');
            return;
        }

        // Data catatan revisi
        $revisions = [
            [
                'id'              => 'REV-8803',
                'doc_id'          => 'DOC-2026-00815',
                'badge'           => 'REVISI',
                'badge_type'      => 'warning', // amber
                'status'          => 'perlu_revisi',
                'title'           => 'Surat Pengantar Magang Industri TIK',
                'summary'         => 'Perbaikan format penandatangan koordinator prodi dan kelengkapan profil industri perusahaan mitra.',
                'reviewer'        => 'Dr. Bambang Sutrisno, M.T.',
                'date'            => '2026-10-23',
                'reviewer_text'   => 'Dr. Bambang Sutrisno, M.T. | 2026-10-23',
                'prev_version'    => [
                    'label'       => 'VERSI SEBELUMNYA (V2)',
                    'title'       => 'Surat_Pengantar_Magang_v2.pdf',
                    'desc'        => 'Template penandatangan masih memakai format lama 2025',
                ],
                'next_version'    => [
                    'label'       => 'CATATAN PERBAIKAN (V3)',
                    'title'       => 'Penyesuaian SK Jurusan No. 12/TIK/2026',
                    'desc'        => 'Lampirkan profil industri dan tanda tangan pembimbing lapangan',
                ],
                'student_note'    => 'Saya telah memperbarui template pengesahan koordinator prodi sesuai SK No. 12/TIK/2026 serta menyisipkan lampiran profil PT Telkom Indonesia.',
            ],
            [
                'id'              => 'REV-8802',
                'doc_id'          => 'DOC-2026-00842',
                'badge'           => 'SUDAH REVISI',
                'badge_type'      => 'processing', // purple/indigo
                'status'          => 'selesai',
                'title'           => 'Lembar Persetujuan Sidang Tugas Akhir',
                'summary'         => 'Revisi daftar pustaka menggunakan format standar IEEE dan perbaikan diagram blok sistem.',
                'reviewer'        => 'Dr. Bambang Sutrisno, M.T.',
                'date'            => '2026-10-22',
                'reviewer_text'   => 'Dr. Bambang Sutrisno, M.T. | 2026-10-22',
                'prev_version'    => [
                    'label'       => 'VERSI SEBELUMNYA (V1)',
                    'title'       => 'Lembar_Persetujuan_Sidang_v1.pdf',
                    'desc'        => 'Sitasi daftar pustaka belum seragam IEEE',
                ],
                'next_version'    => [
                    'label'       => 'CATATAN PERBAIKAN (V2)',
                    'title'       => 'Perbaikan Sitasi & Diagram Arsitektur',
                    'desc'        => 'Semua referensi telah diperbaiki dan diverifikasi oleh pembimbing',
                ],
                'student_note'    => 'Perbaikan sitasi 15 jurnal internasional format IEEE dan resolusi diagram arsitektur telah diperbaiki.',
            ],
            [
                'id'              => 'REV-8801',
                'doc_id'          => 'DOC-2026-00750',
                'badge'           => 'SUDAH REVISI',
                'badge_type'      => 'processing',
                'status'          => 'selesai',
                'title'           => 'Surat Rekomendasi Beasiswa Akademik',
                'summary'         => 'Penyisipan transkrip IPK semester terakhir yang telah dilegalisir oleh bagian akademik.',
                'reviewer'        => 'Budi Santoso, S.T., M.Kom.',
                'date'            => '2026-10-21',
                'reviewer_text'   => 'Budi Santoso, S.T., M.Kom. | 2026-10-21',
                'prev_version'    => [
                    'label'       => 'VERSI SEBELUMNYA (V1)',
                    'title'       => 'Surat_Rekomendasi_Beasiswa_v1.pdf',
                    'desc'        => 'Lampiran transkrip nilai belum memuat stempel akademik',
                ],
                'next_version'    => [
                    'label'       => 'CATATAN PERBAIKAN (V2)',
                    'title'       => 'Lampiran Transkrip Terlegalisir Lengkap',
                    'desc'        => 'Dokumen telah disahkan secara digital dan diteruskan ke beasiswa',
                ],
                'student_note'    => 'Transkrip nilai terlegalisir stempel basah telah di-scan dan dilampirkan.',
            ],
        ];

        $this->render('revision/index', [
            'pageTitle'  => 'Catatan Revisi - Tandaku',
            'activeMenu' => 'revisi',
            'userName'   => $userName,
            'userRole'   => $userRole,
            'revisions'  => $revisions,
        ], 'main');
    }
}
