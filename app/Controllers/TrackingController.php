<?php

namespace App\Controllers;

use App\Core\Controller;
use App\Helpers\Auth;
use App\Helpers\Session;

class TrackingController extends Controller
{
    // Halaman daftar pelacakan berkas
    public function index(): void
    {
        // Arahkan ke detail jika ada parameter id
        if (isset($_GET['id']) && !empty($_GET['id'])) {
            $this->detail();
            return;
        }

        Auth::requireAuth();

        $user = Auth::user();
        $userName = $user['name'] ?? 'Pengguna';
        $userDepartment = 'Jurusan Teknik Informatika & Komputer PNJ';

        // Data daftar pengajuan berkas
        $documents = [
            [
                'id'           => 'DOC-2026-00842',
                'title'        => 'Lembar Persetujuan Sidang Tugas Akhir',
                'version'      => 'v2 | 2.4 MB',
                'submitted_at' => '20-10-2026',
                'stage'        => 'Koordinator Prodi',
                'signer'       => 'Dr. Bambang Sutrisno, M.T.',
                'status'       => 'MENUNGGU TTD',
                'action_label' => 'Lihat',
                'action_url'   => '/pelacakan/detail?id=DOC-2026-00842',
            ],
            [
                'id'           => 'DOC-2026-00815',
                'title'        => 'Surat Pengantar Magang Industri TIK',
                'version'      => 'REV-8801 | 1.8 MB',
                'submitted_at' => '20-10-2026',
                'stage'        => 'Dosen Pembimbing',
                'signer'       => 'Dr. Bambang Sutrisno, M.T.',
                'status'       => 'PERLU REVISI',
                'action_label' => 'Ajukan Ulang',
                'action_url'   => '/revisi?id=DOC-2026-00815',
            ],
            [
                'id'           => 'DOC-2026-00798',
                'title'        => 'Formulir Bebas Tanggungan Lab Komputer',
                'version'      => 'v1 | 1.1 MB',
                'submitted_at' => '20-10-2026',
                'stage'        => 'Pengesahan Kajur',
                'signer'       => 'Tahap akhir',
                'status'       => 'SELESAI',
                'action_label' => 'Unduh',
                'action_url'   => '#',
            ],
            [
                'id'           => 'DOC-2026-00750',
                'title'        => 'Surat Rekomendasi Beasiswa Akademik',
                'version'      => 'v1 | 850 KB',
                'submitted_at' => '20-10-2026',
                'stage'        => 'Pengesahan Kajur',
                'signer'       => 'Tahap akhir',
                'status'       => 'SELESAI',
                'action_label' => 'Unduh',
                'action_url'   => '#',
            ],
            [
                'id'           => 'DOC-2026-00720',
                'title'        => 'Surat Keterangan Aktif Kuliah Semester Ganjil',
                'version'      => 'v1 | 640 KB',
                'submitted_at' => '20-10-2026',
                'stage'        => 'Pengesahan Kajur',
                'signer'       => 'Tahap akhir',
                'status'       => 'SELESAI',
                'action_label' => 'Unduh',
                'action_url'   => '#',
            ],
            [
                'id'           => 'DOC-2026-00688',
                'title'        => 'Lembar Pengesahan Proposal Tugas Akhir',
                'version'      => 'v1 | 2.1 MB',
                'submitted_at' => '20-10-2026',
                'stage'        => 'Pengesahan Kajur',
                'signer'       => 'Tahap akhir',
                'status'       => 'SELESAI',
                'action_label' => 'Unduh',
                'action_url'   => '#',
            ],
            [
                'id'           => 'DOC-2026-00645',
                'title'        => 'Surat Izin Observasi Penelitian Skripsi',
                'version'      => 'v1 | 920 KB',
                'submitted_at' => '20-10-2026',
                'stage'        => 'Pengesahan Kajur',
                'signer'       => 'Tahap akhir',
                'status'       => 'SELESAI',
                'action_label' => 'Unduh',
                'action_url'   => '#',
            ],
        ];

        $this->render('tracking/index', [
            'pageTitle'      => 'Pelacakan Berkas - Semua Pengajuan',
            'activeMenu'     => 'pelacakan',
            'userName'       => $userName,
            'userDepartment' => $userDepartment,
            'documents'      => $documents,
        ], 'main');
    }

    // Halaman detail pelacakan dokumen
    public function detail(): void
    {
        Auth::requireAuth();

        $user = Auth::user();
        $userName = $user['name'] ?? 'Pengguna';
        $docId = $_GET['id'] ?? 'DOC-2026-00842';

        $document = [
            'id'           => $docId,
            'title'        => 'Lembar Persetujuan Sidang Tugas Akhir',
            'author'       => 'Aldodos',
            'department'   => 'Jurusan Teknik Informatika & Komputer PNJ',
            'status'       => 'MENUNGGU TTD',
            'status_type'  => 'warning',
            'submitted_at' => '23-10-2026',
            'duration'     => '2 Hari',
            'sla'          => '3 Hari',
            'current_step' => 4, // Pengesahan Kajur
            'steps'        => [
                [
                    'number'   => 1,
                    'name'     => 'Diajukan',
                    'actor'    => 'Mahasiswa',
                    'note'     => '1h selesai',
                    'date'     => '23-10-2026 09:15',
                    'status'   => 'completed',
                ],
                [
                    'number'   => 2,
                    'name'     => 'Dosen Pembimbing',
                    'actor'    => 'Dr. Bambang Sutrisno, M.T.',
                    'note'     => '2h selesai',
                    'date'     => '24-10-2026 14:30',
                    'status'   => 'completed',
                ],
                [
                    'number'   => 3,
                    'name'     => 'Koordinator Prodi',
                    'actor'    => 'Budi Santoso, S.T., M.Kom.',
                    'note'     => 'Menunggu 2h',
                    'date'     => '25-10-2026 10:00',
                    'status'   => 'completed',
                ],
                [
                    'number'   => 4,
                    'name'     => 'Pengesahan Kajur',
                    'actor'    => 'Tahap akhir',
                    'note'     => 'Estimasi 1h',
                    'date'     => 'Menunggu giliran',
                    'status'   => 'active',
                ],
            ],
            // Catatan review & riwayat revisi
            'revisions' => [
                [
                    'rev_code'    => 'REV-8801',
                    'badge_class' => 'bg-status-warning text-status-warning',
                    'badge_label' => 'PERLU REVISI',
                    'reviewer'    => 'Dr. Bambang Sutrisno, M.T.',
                    'action'      => 'memberikan catatan revisi',
                    'date'        => '23-10-2026 16:45',
                    'title'       => 'Format Lembar Pengesahan Tugas Akhir',
                    'comment'     => 'Mohon sesuaikan format penandatangan koordinator program studi dengan template terbaru 2026 sesuai SK Jurusan TIK No. 12/TIK/2026.',
                ],
                [
                    'rev_code'    => 'REV-8802',
                    'badge_class' => 'bg-status-processing text-status-processing',
                    'badge_label' => 'DISETUJUI',
                    'reviewer'    => 'Dr. Bambang Sutrisno, M.T.',
                    'action'      => 'telah menandatangani',
                    'date'        => '24-10-2026 14:30',
                    'title'       => 'Pengesahan Pembimbing Selesai',
                    'comment'     => 'Revisi format lembar pengesahan telah sesuai panduan. Dokumen disahkan secara digital dan diteruskan ke meja Koordinator Prodi Teknik Informatika.',
                ],
            ],
            // Riwayat berkas versi dokumen PDF
            'files' => [
                [
                    'name'     => 'Lembar_Persetujuan_Sidang_v2.pdf',
                    'version'  => 'v2',
                    'size'     => '2.4 MB',
                    'date'     => '2026-10-23',
                    'is_final' => false,
                    'download' => '#',
                ],
                [
                    'name'     => 'Lembar_Persetujuan_Sidang_v1.pdf',
                    'version'  => 'v1',
                    'size'     => '1.1 MB',
                    'date'     => '2026-10-22',
                    'is_final' => false,
                    'download' => '#',
                ],
                [
                    'name'     => 'Lampiran_Bukti_Persetujuan.pdf',
                    'version'  => 'v1',
                    'size'     => '420 KB',
                    'date'     => '2026-10-23',
                    'is_final' => false,
                    'download' => '#',
                ],
            ],
        ];

        $this->render('tracking/detail', [
            'pageTitle'  => 'Detail Pelacakan - ' . $document['id'],
            'activeMenu' => 'pelacakan',
            'userName'   => $userName,
            'doc'        => $document,
        ], 'main');
    }


}
