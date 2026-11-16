<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Helpers\Auth;
use App\Helpers\Csrf;
use App\Helpers\Session;

class DocumentController extends Controller
{
    // Halaman arsip dan daftar dokumen
    public function index(): void
    {
        Auth::requireAuth();

        $user = Auth::user();
        $userName = $user['name'] ?? 'Pengguna';
        $userRole = $user['role'] ?? 'mahasiswa';

        // Daftar dokumen
        $documents = [
            [
                'id'           => 'DOC-2026-00842',
                'title'        => 'Lembar Persetujuan Sidang Tugas Akhir',
                'owner'        => 'Dewi Lestari',
                'category'     => 'Akademik / Tugas Akhir',
                'date'         => '20-10-2026',
                'status'       => 'MENUNGGU TTD',
                'file_format'  => 'PDF (v2 · 2.4 MB)',
            ],
            [
                'id'           => 'DOC-2026-00815',
                'title'        => 'Surat Pengantar Magang Industri TIK',
                'owner'        => 'Dewi Lestari',
                'category'     => 'Kerjasama & Magang',
                'date'         => '18-10-2026',
                'status'       => 'PERLU REVISI',
                'file_format'  => 'PDF (REV-8801 · 1.8 MB)',
            ],
            [
                'id'           => 'DOC-2026-00798',
                'title'        => 'Formulir Bebas Tanggungan Lab Komputer',
                'owner'        => 'Ahmad Fauzi',
                'category'     => 'Bebas Laboratorium',
                'date'         => '15-10-2026',
                'status'       => 'SELESAI',
                'file_format'  => 'PDF Enkripsi (.enc · 1.1 MB)',
            ],
            [
                'id'           => 'DOC-2026-00750',
                'title'        => 'Surat Rekomendasi Beasiswa Akademik',
                'owner'        => 'Dewi Lestari',
                'category'     => 'Kemahasiswaan & Beasiswa',
                'date'         => '05-10-2026',
                'status'       => 'SELESAI',
                'file_format'  => 'PDF Enkripsi (.enc · 850 KB)',
            ],
        ];

        $pageTitle = ($userRole === 'admin_jurusan') ? 'Dokumen Jurusan - Tandaku' : 'Dokumen Saya - Tandaku';

        $this->render('document/index', [
            'pageTitle'  => $pageTitle,
            'activeMenu' => 'dokumen',
            'userName'   => $userName,
            'userRole'   => $userRole,
            'documents'  => $documents,
        ], 'main');
    }

    // Halaman ajukan tanda tangan (katalog template dokumen)
    public function templates(): void
    {
        Auth::requireAuth();

        $user = Auth::user();
        $userName = $user['name'] ?? 'Pengguna';
        $userRole = $user['role'] ?? 'mahasiswa';

        if ($userRole === 'admin_jurusan' || $userRole === 'dosen') {
            Session::setFlash('danger', 'Hanya mahasiswa yang memiliki hak untuk mengajukan dokumen baru.');
            $this->redirect('/dokumen');
            return;
        }

        $templates = [
            [
                'title'       => 'Surat Pengantar Magang',
                'category'    => 'Magang',
                'badge'       => 'Baru diperbarui',
                'description' => 'Pengantar resmi untuk permohonan magang ke perusahaan.',
                'flow'        => ['Kaprodi', 'Kajur'],
                'reviewer'    => 'Admin Prodi',
                'version'     => 'Versi 2.1 - Diperbarui 12 Okt 2026',
            ],
            [
                'title'       => 'Surat Rekomendasi Magang',
                'category'    => 'Magang',
                'badge'       => null,
                'description' => 'Rekomendasi dari prodi untuk kebutuhan seleksi magang.',
                'flow'        => ['Kaprodi'],
                'reviewer'    => 'Admin Prodi',
                'version'     => 'Versi 1.4 - Diperbarui 28 Sep 2026',
            ],
            [
                'title'       => 'Surat Keterangan Mahasiswa Aktif',
                'category'    => 'Keterangan',
                'badge'       => null,
                'description' => 'Bukti status mahasiswa aktif untuk beasiswa atau instansi.',
                'flow'        => ['Kajur'],
                'reviewer'    => 'Bagian Akademik',
                'version'     => 'Versi 3.0 - Diperbarui 2 Sep 2026',
            ],
            [
                'title'       => 'Surat Keterangan Lulus (SKL)',
                'category'    => 'Akademik',
                'badge'       => null,
                'description' => 'Keterangan kelulusan sebelum ijazah diterbitkan.',
                'flow'        => ['Kaprodi', 'Kajur'],
                'reviewer'    => 'Kasubag Akademik',
                'version'     => 'Versi 1.2 - Diperbarui 15 Agu 2026',
            ],
            [
                'title'       => 'Surat Persetujuan MBKM',
                'category'    => 'Kegiatan',
                'badge'       => null,
                'description' => 'Persetujuan jurusan untuk mengikuti kegiatan MBKM di luar kampus.',
                'flow'        => ['Kaprodi', 'Kajur'],
                'reviewer'    => 'Koordinator MBKM',
                'version'     => 'Versi 2.0 - Diperbarui 30 Agu 2026',
            ],
            [
                'title'       => 'Surat Rekomendasi Lomba',
                'category'    => 'Kegiatan',
                'badge'       => null,
                'description' => 'Rekomendasi untuk mengikuti perlombaan tingkat nasional.',
                'flow'        => ['Kaprodi', 'Kajur'],
                'reviewer'    => 'Admin Keuangan',
                'version'     => 'Versi 1.1 - Diperbarui 9 Okt 2026',
            ],
        ];

        // Data profil mahasiswa untuk auto-fill dokumen
        $studentData = [
            'name'        => $userName,
            'nim'         => '2307411082',
            'prodi'       => 'D4 Teknik Informatika',
            'jurusan'     => 'Jurusan Teknik Informatika & Komputer (TIK)',
            'institution' => 'Politeknik Negeri Jakarta',
            'semester'    => 'Semester VII (Tujuh)',
            'date'        => '10 November 2026',
        ];

        $this->render('document/templates', [
            'pageTitle'   => 'Ajukan Tanda Tangan - Tandaku',
            'activeMenu'  => 'dokumen',
            'userName'    => $userName,
            'userRole'    => $userRole,
            'templates'   => $templates,
            'studentData' => $studentData,
            'csrfToken'   => Csrf::getToken(),
        ], 'main');
    }

    // Proses pengajuan instan dari template otomatis
    public function submitInstant(): void
    {
        Auth::requireAuth();

        $user = Auth::user();
        $userRole = $user['role'] ?? 'mahasiswa';
        if ($userRole === 'admin_jurusan' || $userRole === 'dosen') {
            Session::setFlash('danger', 'Akses ditolak: role Anda tidak memiliki izin mengajukan dokumen.');
            $this->redirect('/dokumen');
            return;
        }

        $csrfToken = $_POST['_csrf_token'] ?? '';
        if (!Csrf::validate($csrfToken)) {
            Session::setFlash('danger', 'Sesi formulir kedaluwarsa. Silakan ulangi kembali.');
            $this->redirect('/ajukan');
            return;
        }

        $templateTitle = trim($_POST['template_title'] ?? 'Surat Pengajuan Mahasiswa');
        $user = Auth::user();
        $userName = $user['name'] ?? 'Pengguna';

        // Generate ID pengajuan baru
        $docId = 'DOC-2026-00' . rand(850, 999);

        Session::setFlash('success', "Dokumen '{$templateTitle}' ({$docId}) berhasil diajukan otomatis atas nama {$userName} dan langsung diteruskan ke antrean tanda tangan.");
        $this->redirect('/dokumen');
    }

    // Halaman ajukan dokumen / meminta tanda tangan
    public function create(): void
    {
        Auth::requireAuth();

        $user = Auth::user();
        $userName = $user['name'] ?? 'Pengguna';
        $userRole = $user['role'] ?? 'mahasiswa';

        if ($userRole === 'admin_jurusan' || $userRole === 'dosen') {
            Session::setFlash('danger', 'Hanya mahasiswa yang memiliki hak untuk meminta tanda tangan dokumen.');
            $this->redirect('/dokumen');
            return;
        }

        // Daftar dosen dan penandatangan yang tersedia
        $signers = [
            ['id' => '1', 'name' => 'Dr. Bambang Sutrisno, M.T.', 'role' => 'Dosen Pembimbing / Koordinator Prodi'],
            ['id' => '2', 'name' => 'Iwan Sonjaya, S.T., M.T.', 'role' => 'Dosen Pengampu'],
            ['id' => '3', 'name' => 'Budi Santoso, S.T., M.Kom.', 'role' => 'Koordinator Prodi Teknik Informatika'],
            ['id' => '4', 'name' => 'Dr. Eng. Rusmadi, S.T., M.T.', 'role' => 'Ketua Jurusan TIK'],
            ['id' => '5', 'name' => 'Ahmad Fauzi', 'role' => 'Ketua Himpunan Mahasiswa TIK'],
        ];

        $this->render('document/create', [
            'pageTitle'  => 'Ajukan Dokumen - Tandaku',
            'activeMenu' => 'dokumen',
            'userName'   => $userName,
            'userRole'   => $userRole,
            'signers'    => $signers,
            'csrfToken'  => Csrf::getToken(),
        ], 'main');
    }

    // Proses kirim formulir pengajuan dokumen
    public function store(): void
    {
        Auth::requireAuth();

        $user = Auth::user();
        $userRole = $user['role'] ?? 'mahasiswa';
        if ($userRole === 'admin_jurusan' || $userRole === 'dosen') {
            Session::setFlash('danger', 'Akses ditolak: role Anda tidak memiliki izin mengajukan dokumen.');
            $this->redirect('/dokumen');
            return;
        }

        $csrfToken = $_POST['_csrf_token'] ?? '';
        if (!Csrf::validate($csrfToken)) {
            Session::setFlash('danger', 'Sesi formulir kedaluwarsa. Silakan ulangi kembali.');
            $this->redirect('/ajukan');
            return;
        }

        $title = trim($_POST['title'] ?? '');
        $signers = $_POST['signers'] ?? [];

        if (empty($title)) {
            Session::setFlash('danger', 'Judul dokumen wajib diisi.');
            $this->redirect('/ajukan');
            return;
        }

        // Batasi maksimal 4 penandatangan
        if (empty($signers) || count($signers) > 4) {
            Session::setFlash('danger', 'Urutan penandatangan harus ditentukan minimal 1 dan maksimal 4 orang.');
            $this->redirect('/ajukan');
            return;
        }

        // Validasi ukuran berkas jika diunggah (maks 2.5 MB)
        if (isset($_FILES['document_file']) && $_FILES['document_file']['error'] === UPLOAD_ERR_OK) {
            if ($_FILES['document_file']['size'] > (int)(2.5 * 1024 * 1024)) {
                Session::setFlash('danger', 'Ukuran berkas PDF tidak boleh melebihi 2.5 MB.');
                $this->redirect('/ajukan');
                return;
            }
        }

        // Generate ID pengajuan baru
        $docId = 'DOC-2026-00' . rand(850, 999);

        Session::setFlash('success', "Dokumen '{$title}' ({$docId}) berhasil diajukan dan masuk ke antrean verifikasi.");
        $this->redirect('/dokumen');
    }
}
