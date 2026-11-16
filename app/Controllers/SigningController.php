<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Helpers\Auth;
use App\Helpers\Csrf;
use App\Helpers\Session;

class SigningController extends Controller
{
    // Halaman pemantauan berkas (admin) atau pengesahan dokumen digital (dosen/pejabat)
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
                'stage'        => 'Koordinator Prodi',
                'signer'       => 'Dr. Bambang Sutrisno, M.T.',
                'status'       => 'MENUNGGU TTD',
                'file_size'    => '2.4 MB',
                'days_waiting' => '2 hari tertahan',
                'sla_alert'    => true,
            ],
            [
                'id'           => 'DOC-2026-00839',
                'title'        => 'Formulir Bebas Tanggungan Laboratorium Komputer',
                'submitter'    => 'Ahmad Fauzi (Mahasiswa Berpangkat)',
                'submitted_at' => '21-10-2026',
                'stage'        => 'Dosen Pembimbing',
                'signer'       => 'Iwan Sonjaya, S.T., M.T.',
                'status'       => 'MENUNGGU TTD',
                'file_size'    => '1.1 MB',
                'days_waiting' => '1 hari tertahan',
                'sla_alert'    => false,
            ],
            [
                'id'           => 'DOC-2026-00815',
                'title'        => 'Surat Pengantar Magang Industri TIK',
                'submitter'    => 'Dewi Lestari (Mahasiswa)',
                'submitted_at' => '18-10-2026',
                'stage'        => 'Ketua Jurusan TIK',
                'signer'       => 'Dr. Eng. Rusmadi, S.T., M.T.',
                'status'       => 'MENUNGGU TTD',
                'file_size'    => '1.8 MB',
                'days_waiting' => '3 hari tertahan (Melewati SLA)',
                'sla_alert'    => true,
            ],
        ];

        $isAdmin = ($userRole === 'admin_jurusan');
        $pageTitle = $isAdmin ? 'Pemantauan Berkas Antrean - Tandaku' : 'Pengesahan Dokumen - Tandaku';
        $activeMenu = $isAdmin ? 'pemantauan' : 'pengesahan';

        $this->render('signing/index', [
            'pageTitle'        => $pageTitle,
            'activeMenu'       => $activeMenu,
            'userName'         => $userName,
            'userRole'         => $userRole,
            'isAdmin'          => $isAdmin,
            'pendingDocuments' => $pendingDocuments,
        ], 'main');
    }

    // Kirim notifikasi pengingat ke dosen penanggung jawab tahap aktif
    public function sendReminder(): void
    {
        Auth::requireAuth();

        $user = Auth::user();
        $userRole = $user['role'] ?? 'mahasiswa';

        if ($userRole !== 'admin_jurusan') {
            Session::setFlash('danger', 'Hanya Admin Jurusan yang memiliki wewenang mengirimkan notifikasi pengingat.');
            $this->redirect('/dashboard');
            return;
        }

        $csrfToken = $_POST['_csrf_token'] ?? '';
        if (!Csrf::validate($csrfToken)) {
            Session::setFlash('danger', 'Sesi formulir kedaluwarsa. Silakan coba kembali.');
            $this->redirect('/pemantauan');
            return;
        }

        $docId = trim($_POST['doc_id'] ?? 'Dokumen');
        $signerName = trim($_POST['signer_name'] ?? 'Dosen Penanggung Jawab');
        $docTitle = trim($_POST['doc_title'] ?? '');

        Session::setFlash('success', "Pengingat berhasil dikirimkan ke {$signerName} untuk segera menindaklanjuti berkas {$docId} ('{$docTitle}').");

        $redirectUrl = !empty($_SERVER['HTTP_REFERER']) ? $_SERVER['HTTP_REFERER'] : '/pemantauan';
        $this->redirect($redirectUrl);
    }
}
