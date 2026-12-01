<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Helpers\Auth;
use App\Helpers\Csrf;
use App\Helpers\Session;
use App\Services\PdfToolkit;
use finfo;
use Throwable;

class PdfToolController extends Controller
{
    private const MAX_FILE_BYTES = 10485760; // 10 MB

    public function index(): void
    {
        Auth::requireAuth();

        $user = Auth::user();
        $tab = is_string($_GET['tab'] ?? null) ? strtolower(trim($_GET['tab'])) : 'compress';
        if (!in_array($tab, ['compress', 'merge'], true)) {
            $tab = 'compress';
        }

        $result = Session::get('_pdf_tool_result');
        Session::remove('_pdf_tool_result');

        $this->render('pdf_tools/index', [
            'pageTitle'  => 'Alat PDF (Kompres & Gabung) - Tandaku',
            'activeMenu' => 'alat_pdf',
            'userName'   => $user['name'] ?? 'Pengguna',
            'userRole'   => $user['role'] ?? 'mahasiswa',
            'activeTab'  => $tab,
            'csrfToken'  => Csrf::getToken(),
            'result'     => is_array($result) ? $result : null,
            'extraStyles' => ['/assets/css/mahasiswa-submission-revision.css'],
        ], 'main');
    }

    public function compress(): void
    {
        Auth::requireAuth();

        $csrfToken = is_string($_POST['_csrf_token'] ?? null) ? $_POST['_csrf_token'] : '';
        if (!Csrf::validate($csrfToken)) {
            Session::setFlash('danger', 'Sesi formulir kedaluwarsa. Silakan coba kembali.');
            $this->redirect('/alat-pdf?tab=compress');
            return;
        }

        $level = is_string($_POST['level'] ?? null) ? strtolower(trim($_POST['level'])) : 'medium';
        if (!in_array($level, ['low', 'medium', 'high'], true)) {
            $level = 'medium';
        }

        $file = $_FILES['pdf_file'] ?? null;
        $validated = $this->validateUploadedPdf($file);
        if (!$validated['ok']) {
            Session::setFlash('danger', $validated['error']);
            $this->redirect('/alat-pdf?tab=compress');
            return;
        }

        try {
            $res = PdfToolkit::compress($validated['bytes'], $level);
            $baseName = pathinfo($validated['name'], PATHINFO_FILENAME) ?: 'dokumen';
            $outName = preg_replace('/[^A-Za-z0-9_\-]+/', '_', $baseName) . '_compressed.pdf';
            $token = $this->storeToolOutput($res['bytes'], $outName);

            Session::set('_pdf_tool_result', [
                'mode'             => 'compress',
                'token'            => $token,
                'filename'         => $outName,
                'original_label'   => $this->formatBytes($res['original_bytes']),
                'final_label'      => $this->formatBytes($res['compressed_bytes']),
                'saved_label'      => $this->formatBytes($res['saved_bytes']),
                'saved_percent'    => $res['saved_percent'],
                'already_optimal'  => $res['already_optimal'],
                'page_count'       => $res['page_count'],
            ]);

            if ($res['already_optimal']) {
                Session::setFlash('info', 'Berkas PDF sudah optimal. Ukuran tidak dapat diperkecil lebih jauh tanpa mengurangi kualitas.');
            } else {
                Session::setFlash('success', "PDF berhasil dikompresi (hemat {$res['saved_percent']}%).");
            }
        } catch (Throwable $e) {
            Session::setFlash('danger', 'Gagal mengompresi PDF: ' . $e->getMessage());
        }

        $this->redirect('/alat-pdf?tab=compress');
    }

    public function merge(): void
    {
        Auth::requireAuth();

        $csrfToken = is_string($_POST['_csrf_token'] ?? null) ? $_POST['_csrf_token'] : '';
        if (!Csrf::validate($csrfToken)) {
            Session::setFlash('danger', 'Sesi formulir kedaluwarsa. Silakan coba kembali.');
            $this->redirect('/alat-pdf?tab=merge');
            return;
        }

        $files = $_FILES['pdf_files'] ?? null;
        if (!is_array($files) || !isset($files['name']) || !is_array($files['name'])) {
            Session::setFlash('danger', 'Silakan pilih minimal 2 berkas PDF untuk digabungkan.');
            $this->redirect('/alat-pdf?tab=merge');
            return;
        }

        $count = count($files['name']);
        $bytesList = [];
        $totalInputBytes = 0;

        for ($i = 0; $i < $count; $i++) {
            $err = (int) ($files['error'][$i] ?? UPLOAD_ERR_NO_FILE);
            if ($err === UPLOAD_ERR_NO_FILE) {
                continue;
            }
            $single = [
                'name'     => $files['name'][$i] ?? '',
                'type'     => $files['type'][$i] ?? '',
                'tmp_name' => $files['tmp_name'][$i] ?? '',
                'error'    => $err,
                'size'     => $files['size'][$i] ?? 0,
            ];
            $validated = $this->validateUploadedPdf($single);
            if (!$validated['ok']) {
                Session::setFlash('danger', 'Berkas ke-' . ($i + 1) . ': ' . $validated['error']);
                $this->redirect('/alat-pdf?tab=merge');
                return;
            }
            $bytesList[] = $validated['bytes'];
            $totalInputBytes += strlen($validated['bytes']);
        }

        if (count($bytesList) < 2) {
            Session::setFlash('danger', 'Minimal 2 berkas PDF valid diperlukan untuk digabungkan.');
            $this->redirect('/alat-pdf?tab=merge');
            return;
        }
        if (count($bytesList) > 10) {
            Session::setFlash('danger', 'Maksimal 10 berkas PDF dapat digabungkan sekaligus.');
            $this->redirect('/alat-pdf?tab=merge');
            return;
        }

        try {
            $res = PdfToolkit::merge($bytesList);
            $outName = 'Gabungan_Dokumen_' . date('Ymd_His') . '.pdf';
            $token = $this->storeToolOutput($res['bytes'], $outName);

            Session::set('_pdf_tool_result', [
                'mode'           => 'merge',
                'token'          => $token,
                'filename'       => $outName,
                'file_count'     => count($bytesList),
                'original_label' => $this->formatBytes($totalInputBytes),
                'final_label'    => $this->formatBytes($res['size_bytes']),
                'page_count'     => $res['page_count'],
            ]);
            Session::setFlash('success', count($bytesList) . " berkas PDF berhasil digabungkan ({$res['page_count']} halaman).");
        } catch (Throwable $e) {
            Session::setFlash('danger', 'Gagal menggabungkan PDF: ' . $e->getMessage());
        }

        $this->redirect('/alat-pdf?tab=merge');
    }

    public function download(): void
    {
        Auth::requireAuth();

        $token = is_string($_GET['token'] ?? null) ? trim($_GET['token']) : '';
        $store = Session::get('_pdf_tool_files', []);
        if (!is_array($store) || $token === '' || !isset($store[$token]) || !is_array($store[$token])) {
            Session::setFlash('danger', 'Berkas hasil alat PDF tidak ditemukan atau sesi telah berakhir.');
            $this->redirect('/alat-pdf');
            return;
        }

        $entry = $store[$token];
        $safeBase = basename((string) ($entry['stored'] ?? ''));
        $fileName = basename((string) ($entry['filename'] ?? 'dokumen.pdf'));
        $path = dirname(__DIR__, 2) . '/storage/uploads/' . $safeBase;

        if (preg_match('/^[a-f0-9]{32}\.pdf$/', $safeBase) !== 1 || !is_file($path) || !is_readable($path)) {
            Session::setFlash('danger', 'Berkas hasil alat PDF tidak tersedia di penyimpanan.');
            $this->redirect('/alat-pdf');
            return;
        }

        $bytes = file_get_contents($path);
        if (!is_string($bytes)) {
            Session::setFlash('danger', 'Gagal membaca berkas hasil alat PDF.');
            $this->redirect('/alat-pdf');
            return;
        }

        header('Content-Type: application/pdf');
        header('Content-Disposition: attachment; filename="' . str_replace('"', '', $fileName) . '"');
        header('Content-Length: ' . strlen($bytes));
        header('X-Content-Type-Options: nosniff');
        echo $bytes;
    }

    /**
     * @return array{ok: bool, bytes: string, name: string, error: string}
     */
    private function validateUploadedPdf(mixed $file): array
    {
        if (!is_array($file)) {
            return ['ok' => false, 'bytes' => '', 'name' => '', 'error' => 'Silakan pilih berkas PDF terlebih dahulu.'];
        }
        $err = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);
        if ($err === UPLOAD_ERR_NO_FILE) {
            return ['ok' => false, 'bytes' => '', 'name' => '', 'error' => 'Silakan pilih berkas PDF terlebih dahulu.'];
        }
        if ($err === UPLOAD_ERR_INI_SIZE || $err === UPLOAD_ERR_FORM_SIZE) {
            return ['ok' => false, 'bytes' => '', 'name' => '', 'error' => 'Ukuran berkas melebihi batas maksimal 10 MB.'];
        }
        if ($err !== UPLOAD_ERR_OK) {
            return ['ok' => false, 'bytes' => '', 'name' => '', 'error' => 'Gagal mengunggah berkas PDF.'];
        }

        $size = (int) ($file['size'] ?? 0);
        if ($size <= 0 || $size > self::MAX_FILE_BYTES) {
            return ['ok' => false, 'bytes' => '', 'name' => '', 'error' => 'Ukuran berkas PDF harus antara 1 byte hingga 10 MB.'];
        }

        $name = (string) ($file['name'] ?? 'dokumen.pdf');
        $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        $tmp = (string) ($file['tmp_name'] ?? '');

        if ($ext !== 'pdf' || $tmp === '' || !is_file($tmp) || !is_readable($tmp)) {
            return ['ok' => false, 'bytes' => '', 'name' => '', 'error' => 'Berkas wajib berekstensi .pdf yang valid.'];
        }

        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $mime = (string) $finfo->file($tmp);
        $bytes = file_get_contents($tmp);
        if ($mime !== 'application/pdf' || !is_string($bytes) || !str_starts_with(ltrim(substr($bytes, 0, 1024)), '%PDF-')) {
            return ['ok' => false, 'bytes' => '', 'name' => '', 'error' => 'Berkas bukan dokumen PDF yang valid.'];
        }

        return ['ok' => true, 'bytes' => $bytes, 'name' => $name, 'error' => ''];
    }

    private function storeToolOutput(string $bytes, string $filename): string
    {
        $dir = dirname(__DIR__, 2) . '/storage/uploads';
        if (!is_dir($dir)) {
            mkdir($dir, 0750, true);
        }
        $stored = bin2hex(random_bytes(16)) . '.pdf';
        file_put_contents($dir . DIRECTORY_SEPARATOR . $stored, $bytes, LOCK_EX);

        $token = bin2hex(random_bytes(12));
        $store = Session::get('_pdf_tool_files', []);
        if (!is_array($store)) {
            $store = [];
        }
        // Simpan maksimal 5 file terakhir per sesi
        if (count($store) >= 5) {
            $store = array_slice($store, -4, null, true);
        }
        $store[$token] = [
            'stored'   => $stored,
            'filename' => $filename,
        ];
        Session::set('_pdf_tool_files', $store);

        return $token;
    }

    private function formatBytes(int $bytes): string
    {
        if ($bytes >= 1048576) {
            return number_format($bytes / 1048576, 2) . ' MB';
        }
        return max(1, (int) round($bytes / 1024)) . ' KB';
    }
}
