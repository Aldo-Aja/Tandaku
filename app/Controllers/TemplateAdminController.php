<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Helpers\Auth;
use App\Helpers\Csrf;
use App\Helpers\Session;
use App\Models\Document;
use App\Models\DocumentTemplate;
use finfo;
use Throwable;

class TemplateAdminController extends Controller
{
    private const MAX_UPLOAD_BYTES = 2097152; // 2 MB

    public function index(): void
    {
        Auth::requireAuth();
        Auth::requireRole(['super_admin', 'admin_jurusan']);

        $user = Auth::user();
        $templates = DocumentTemplate::all(false);
        $signers = $this->dosenSignersOnly();

        $this->render('template_admin/index', [
            'pageTitle'   => 'Kelola Template Dokumen - Tandaku',
            'activeMenu'  => 'template_admin',
            'userName'    => $user['name'] ?? 'Admin',
            'userRole'    => $user['role'] ?? 'super_admin',
            'templates'   => $templates,
            'signers'     => $signers,
            'csrfToken'   => Csrf::getToken(),
            'extraStyles' => ['/assets/css/admin-monitoring.css'],
        ], 'main');
    }

    public function store(): void
    {
        Auth::requireAuth();
        Auth::requireRole(['super_admin', 'admin_jurusan']);

        $user = Auth::user();
        $csrf = (string) ($_POST['_csrf_token'] ?? '');
        if (!Csrf::validate($csrf)) {
            Session::setFlash('danger', 'Sesi formulir kedaluwarsa. Silakan ulangi kembali.');
            $this->redirect('/template-admin');
            return;
        }

        $title = trim((string) ($_POST['title'] ?? ''));
        $category = trim((string) ($_POST['category'] ?? 'Administrasi Akademik'));
        $description = trim((string) ($_POST['description'] ?? ''));
        $rawSigners = $_POST['signer_ids'] ?? [];
        $allowedDosenIds = array_map(static fn(array $d): string => (string) $d['id'], $this->dosenSignersOnly());
        $signerIds = [];
        if (is_array($rawSigners)) {
            foreach ($rawSigners as $sid) {
                $cleanSid = trim((string) $sid);
                if ($cleanSid !== '' && in_array($cleanSid, $allowedDosenIds, true) && !in_array($cleanSid, $signerIds, true)) {
                    $signerIds[] = $cleanSid;
                }
            }
        }
        if (empty($signerIds)) {
            if (!empty($allowedDosenIds)) {
                $signerIds = [$allowedDosenIds[0]];
            } else {
                Session::setFlash('danger', 'Belum ada akun Dosen aktif yang dapat ditetapkan sebagai penandatangan template.');
                $this->redirect('/template-admin');
                return;
            }
        }

        if ($title === '' || mb_strlen($title, 'UTF-8') > 200) {
            Session::setFlash('danger', 'Judul template wajib diisi (maksimal 200 karakter).');
            $this->redirect('/template-admin');
            return;
        }

        $file = $_FILES['template_pdf'] ?? null;
        if (!is_array($file) || (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            Session::setFlash('danger', 'Berkas PDF template wajib diunggah.');
            $this->redirect('/template-admin');
            return;
        }

        $size = (int) ($file['size'] ?? 0);
        $tmp = (string) ($file['tmp_name'] ?? '');
        $name = (string) ($file['name'] ?? 'template.pdf');
        $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $mime = ($tmp !== '' && is_file($tmp)) ? (string) $finfo->file($tmp) : '';
        $header = ($tmp !== '' && is_readable($tmp)) ? file_get_contents($tmp, false, null, 0, 5) : '';

        if ($ext !== 'pdf' || $mime !== 'application/pdf' || $size <= 0 || $size > self::MAX_UPLOAD_BYTES || $header !== '%PDF-') {
            Session::setFlash('danger', 'Berkas template harus berupa PDF yang valid (maksimal 2 MB).');
            $this->redirect('/template-admin');
            return;
        }

        $dir = DocumentTemplate::storageDir();
        if (!is_dir($dir) && !mkdir($dir, 0750, true) && !is_dir($dir)) {
            Session::setFlash('danger', 'Gagal menyiapkan direktori penyimpanan template.');
            $this->redirect('/template-admin');
            return;
        }

        $stored = bin2hex(random_bytes(16)) . '.pdf';
        if (!move_uploaded_file($tmp, $dir . DIRECTORY_SEPARATOR . $stored)) {
            Session::setFlash('danger', 'Gagal menyimpan berkas PDF template.');
            $this->redirect('/template-admin');
            return;
        }

        $newId = DocumentTemplate::create([
            'title'           => $title,
            'category'        => $category,
            'description'     => $description,
            'stored_pdf_file' => $stored,
            'signer_ids'      => $signerIds,
            'fields'          => [],
        ], (int) ($user['id'] ?? 0));

        Session::setFlash('success', 'Template PDF berhasil diunggah sebagai Draf. Silakan tentukan posisi isian otomatis dan pratinjau sebelum menerbitkan ke publik.');
        $this->redirect('/template-admin/editor?id=' . $newId);
    }

    public function editor(): void
    {
        Auth::requireAuth();
        Auth::requireRole(['super_admin', 'admin_jurusan']);

        $user = Auth::user();
        $id = (int) ($_GET['id'] ?? 0);
        $tpl = DocumentTemplate::findById($id);
        if (!$tpl) {
            Session::setFlash('danger', 'Template dokumen tidak ditemukan.');
            $this->redirect('/template-admin');
            return;
        }

        $this->render('template_admin/editor', [
            'pageTitle'    => 'Atur Posisi & Pratinjau Template - Tandaku',
            'activeMenu'   => 'template_admin',
            'userName'     => $user['name'] ?? 'Admin',
            'userRole'     => $user['role'] ?? 'super_admin',
            'template'     => $tpl,
            'fieldCatalog' => DocumentTemplate::FIELD_CATALOG,
            'csrfToken'    => Csrf::getToken(),
            'extraStyles'  => ['/assets/css/admin-monitoring.css', '/assets/css/dosen-signing.css'],
        ], 'main');
    }

    public function rawPdf(): void
    {
        Auth::requireAuth();
        Auth::requireRole(['super_admin', 'admin_jurusan']);

        $id = (int) ($_GET['id'] ?? 0);
        $tpl = DocumentTemplate::findById($id);
        $bytes = $tpl ? DocumentTemplate::loadRawPdfBytes($tpl) : null;
        if ($bytes === null) {
            http_response_code(404);
            exit;
        }

        header('Content-Type: application/pdf');
        header('Content-Disposition: inline; filename="template_raw.pdf"');
        header('Content-Length: ' . strlen($bytes));
        header('X-Content-Type-Options: nosniff');
        echo $bytes;
        exit;
    }

    public function previewFilled(): void
    {
        Auth::requireAuth();
        Auth::requireRole(['super_admin', 'admin_jurusan']);

        $id = (int) ($_GET['id'] ?? 0);
        $tpl = DocumentTemplate::findById($id);
        if (!$tpl) {
            http_response_code(404);
            exit;
        }

        $sampleData = [];
        foreach (DocumentTemplate::FIELD_CATALOG as $k => $meta) {
            $sampleData[$k] = $meta['sample'];
        }

        try {
            $bytes = DocumentTemplate::buildFilledPdf($tpl, $sampleData);
        } catch (Throwable) {
            http_response_code(500);
            exit;
        }

        header('Content-Type: application/pdf');
        header('Content-Disposition: inline; filename="preview_terisi.pdf"');
        header('Content-Length: ' . strlen($bytes));
        header('X-Content-Type-Options: nosniff');
        echo $bytes;
        exit;
    }

    public function saveFields(): void
    {
        Auth::requireAuth();
        Auth::requireRole(['super_admin', 'admin_jurusan']);

        $csrf = (string) ($_POST['_csrf_token'] ?? '');
        $id = (int) ($_POST['id'] ?? 0);
        if (!Csrf::validate($csrf) || $id <= 0) {
            Session::setFlash('danger', 'Permintaan tidak valid.');
            $this->redirect('/template-admin');
            return;
        }

        $fieldsJson = (string) ($_POST['fields_json'] ?? '[]');
        $fields = json_decode($fieldsJson, true);
        if (!is_array($fields)) {
            $fields = [];
        }

        DocumentTemplate::updateFields($id, $fields);
        $action = (string) ($_POST['after_action'] ?? 'preview');
        if ($action === 'publish') {
            DocumentTemplate::setPublished($id, true);
            Session::setFlash('success', 'Posisi kolom disimpan dan template berhasil diterbitkan ke publik (halaman Ajukan Mahasiswa).');
            $this->redirect('/template-admin');
            return;
        }

        Session::setFlash('success', 'Posisi kolom otomatis berhasil disimpan. Silakan periksa hasil pratinjau di bawah.');
        $this->redirect('/template-admin/editor?id=' . $id . '&show_preview=1');
    }

    public function togglePublish(): void
    {
        Auth::requireAuth();
        Auth::requireRole(['super_admin', 'admin_jurusan']);

        $csrf = (string) ($_POST['_csrf_token'] ?? '');
        $id = (int) ($_POST['id'] ?? 0);
        $publish = ((string) ($_POST['publish'] ?? '0')) === '1';
        if (!Csrf::validate($csrf) || $id <= 0) {
            Session::setFlash('danger', 'Permintaan tidak valid.');
            $this->redirect('/template-admin');
            return;
        }

        DocumentTemplate::setPublished($id, $publish);
        Session::setFlash('success', $publish ? 'Template berhasil diterbitkan ke publik.' : 'Template ditarik kembali ke Draf.');
        $this->redirect('/template-admin');
    }

    public function delete(): void
    {
        Auth::requireAuth();
        Auth::requireRole(['super_admin', 'admin_jurusan']);

        $csrf = (string) ($_POST['_csrf_token'] ?? '');
        $id = (int) ($_POST['id'] ?? 0);
        if (!Csrf::validate($csrf) || $id <= 0) {
            Session::setFlash('danger', 'Permintaan tidak valid.');
            $this->redirect('/template-admin');
            return;
        }

        DocumentTemplate::delete($id);
        Session::setFlash('success', 'Template dokumen berhasil dihapus.');
        $this->redirect('/template-admin');
    }

    /**
     * Ambil daftar penandatangan khusus role Dosen (tanpa Mahasiswa Berpangkat).
     *
     * @return list<array<string, mixed>>
     */
    private function dosenSignersOnly(): array
    {
        return array_values(array_filter(
            Document::signersDirectory(),
            static function (array $entry): bool {
                $role = strtolower(trim((string) ($entry['account_role'] ?? ($entry['role'] ?? ''))));
                $idLabel = strtoupper(trim((string) ($entry['id_label'] ?? '')));
                if ($role === 'mahasiswa_berpangkat' || $idLabel === 'NIM') {
                    return false;
                }
                return true;
            }
        ));
    }
}
