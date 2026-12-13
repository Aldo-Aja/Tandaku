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

        // Tandai otomatis notifikasi terkait dokumen ini sebagai sudah dibaca
        $currentUid = Auth::id();
        if ($currentUid !== null && $currentUid > 0) {
            \App\Models\Notification::markReadByDocument($currentUid, (string) ($document['id'] ?? ''), (int) ($document['db_id'] ?? 0));
        }

        $document['author'] = $document['owner'] ?? $userName;

        $fromParam = is_string($_GET['from'] ?? null) ? trim($_GET['from']) : '';
        $isAdminFromPemantauan = (Document::isAdminRole($userRole) && $fromParam === 'pemantauan');
        $isSignerRole = in_array($userRole, ['dosen', 'mahasiswa_berpangkat'], true);

        if ($isAdminFromPemantauan) {
            $activeMenu = 'pemantauan';
            $backUrl = '/pemantauan';
            $searchAction = '/pemantauan';
        } elseif ($isSignerRole && $fromParam === 'pengesahan_detail') {
            $activeMenu = 'pengesahan';
            $backUrl = '/pengesahan/detail?id=' . rawurlencode((string) ($document['id'] ?? ''));
            $searchAction = '/pengesahan';
        } elseif ($isSignerRole && $fromParam === 'pengesahan') {
            $activeMenu = 'pengesahan';
            $backUrl = '/pengesahan';
            $searchAction = '/pengesahan';
        } else {
            $activeMenu = 'dokumen';
            $backUrl = '/dokumen';
            $searchAction = '/dokumen';
        }

        $this->render('tracking/detail', [
            'pageTitle'    => 'Detail Dokumen - ' . $document['id'],
            'activeMenu'   => $activeMenu,
            'backUrl'      => $backUrl,
            'searchAction' => $searchAction,
            'userName'     => $userName,
            'userRole'     => $userRole,
            'doc'          => $document,
            'extraStyles'  => ['/assets/css/mahasiswa-dashboard-docs.css'],
            'extraScripts' => ['/assets/js/mahasiswa-dashboard-docs.js'],
        ], 'main');
    }
}
