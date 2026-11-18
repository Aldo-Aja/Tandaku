<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Helpers\Auth;
use App\Helpers\Session;
use App\Models\Document;

class TrackingController extends Controller
{
    // Halaman daftar pelacakan berkas (dialihkan ke repositori terpadu /dokumen)
    public function index(): void
    {
        // Arahkan ke detail jika ada parameter id
        if (isset($_GET['id']) && !empty($_GET['id'])) {
            $this->detail();
            return;
        }

        $this->redirect('/dokumen');
    }

    // Halaman detail pelacakan dokumen
    public function detail(): void
    {
        Auth::requireAuth();

        $user = Auth::user();
        $userName = $user['name'] ?? 'Pengguna';
        $userRole = $user['role'] ?? 'mahasiswa';

        $rawId = $_GET['id'] ?? '';
        $requestedId = is_string($rawId) ? trim($rawId) : '';
        if ($requestedId === '') {
            $userDocs = Document::allForUser($user);
            $document = $userDocs[0] ?? null;
        } else {
            $document = Document::findForUser($requestedId, $user);
        }

        if ($document === null) {
            Session::setFlash('danger', 'Dokumen tidak ditemukan atau Anda tidak memiliki akses untuk melihat berkas tersebut.');
            $this->redirect('/dokumen');
            return;
        }

        $document['author'] = $document['owner'] ?? $userName;

        $this->render('tracking/detail', [
            'pageTitle'  => 'Detail Dokumen - ' . $document['id'],
            'activeMenu' => 'dokumen',
            'userName'   => $userName,
            'userRole'   => $userRole,
            'doc'        => $document,
        ], 'main');
    }
}
