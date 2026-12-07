<?php

declare(strict_types=1);

namespace App\Services;

use RuntimeException;
use Throwable;

/**
 * ProsesKriptografi — Orkestrasi Pemrosesan Kriptografi & Finalisasi (AGENTS.md §2, §4, §6).
 *
 * Alur sesuai EAP Activity & Sequence Diagram:
 * 1. Terima berkas PDF final (dengan identitas watermark footer kiri bawah).
 * 2. Jalur Hash (HashMachine): hitung hash chain antar halaman dan documentHash.
 * 3. Jalur Enkripsi (EncryptMachine): generate kunci AES-256, bungkus kunci, enkripsi berkas (.enc).
 * 4. Atomik: jika salah satu langkah gagal, bersihkan berkas parsial dan lempar exception agar status tidak berubah menjadi Selesai.
 */
class ProsesKriptografi
{
    /**
     * Hasilkan kode verifikasi kriptografis 64-bit acak (16 karakter hex) yang unik di database.
     */
    public static function generateVerificationCode(): string
    {
        $db = \App\Core\Database::getConnection();
        for ($attempt = 0; $attempt < 8; $attempt++) {
            $candidate = strtoupper(bin2hex(random_bytes(8)));
            if (!$db) {
                return $candidate;
            }
            try {
                $stmt = $db->prepare('SELECT 1 FROM verification_codes WHERE UPPER(code) = :code LIMIT 1');
                $stmt->execute([':code' => $candidate]);
                if ($stmt->fetchColumn() === false) {
                    return $candidate;
                }
            } catch (Throwable) {
                return $candidate;
            }
        }
        return strtoupper(bin2hex(random_bytes(10)));
    }

    /**
     * Eksekusi finalisasi kriptografis secara atomik atas berkas PDF.
     *
     * @return array{
     *   document_hash: string,
     *   page_count: int,
     *   pages: list<array{page_no: int, page_hash: string, chain_hash: string}>,
     *   encrypted_file: string,
     *   encrypted_key: string,
     *   iv: string,
     *   auth_tag: string,
     *   verification_code: string,
     *   audit_log_id: string,
     *   finalized_pdf_bytes: string
     * }
     */
    public static function finalize(
        array $doc,
        array $signerUser,
        ?string $rawPdfBytes = null,
        ?string $storageDir = null,
        array $stamps = [],
        ?string $verificationCodeOverride = null
    ): array {
        $docId = (string) ($doc['id'] ?? 'DOC-2026-00000');
        $overrideClean = strtoupper(trim((string) ($verificationCodeOverride ?? '')));
        $verificationCode = ($overrideClean !== '' && preg_match('/^[A-F0-9]{12,32}$/', $overrideClean) === 1)
            ? $overrideClean
            : self::generateVerificationCode();
        $finalPdfBytes = null;
        if ($rawPdfBytes !== null && $rawPdfBytes !== '') {
            $finalPdfBytes = self::applyFooterWatermarkIfSupported($rawPdfBytes, $docId, $verificationCode);
        } else {
            $uploadedBytes = self::loadUploadedSourcePdf($doc);
            if ($uploadedBytes !== null) {
                $finalPdfBytes = self::applyFooterWatermarkIfSupported($uploadedBytes, $docId, $verificationCode);
            } else {
                $finalPdfBytes = self::buildFinalWatermarkedPdf($doc, $signerUser, $verificationCode);
            }
        }

        // Bubuhkan gambar tanda tangan seluruh penandatangan pada posisi pilihan masing-masing (setelah watermark, sebelum hash)
        if ($stamps !== []) {
            try {
                $finalPdfBytes = PdfSignatureStamper::stamp($finalPdfBytes, $stamps);
            } catch (Throwable $e) {
                throw new RuntimeException('Pembubuhan tanda tangan pada PDF gagal: ' . $e->getMessage(), 0, $e);
            }
        }

        $encryptedFile = null;
        $encDir = $storageDir ?? (dirname(__DIR__, 2) . '/storage/encrypted');

        try {
            // 1. Jalur HashMachine
            $hashResult = HashMachine::compute($finalPdfBytes);
            if (empty($hashResult['document_hash']) || empty($hashResult['pages'])) {
                throw new RuntimeException('Perhitungan hash chain dokumen gagal.');
            }

            // 2. Jalur EncryptMachine
            $encResult = EncryptMachine::encryptAndStore($finalPdfBytes, $encDir);
            $encryptedFile = $encResult['encrypted_file'];

            // 3. Catat ID Audit Log
            $auditLogId = sprintf('LOG-%05d', random_int(10000, 99999));

            return [
                'document_hash'       => $hashResult['document_hash'],
                'page_count'          => $hashResult['page_count'],
                'pages'               => $hashResult['pages'],
                'encrypted_file'      => $encResult['encrypted_file'],
                'encrypted_key'       => $encResult['encrypted_key'],
                'iv'                  => $encResult['iv'],
                'auth_tag'            => $encResult['auth_tag'],
                'verification_code'   => $verificationCode,
                'audit_log_id'        => $auditLogId,
                'finalized_pdf_bytes' => $finalPdfBytes,
            ];
        } catch (Throwable $e) {
            if (is_string($encryptedFile) && $encryptedFile !== '') {
                $encPath = $encDir . DIRECTORY_SEPARATOR . basename($encryptedFile);
                if (is_file($encPath)) {
                    @unlink($encPath);
                }
            }
            throw new RuntimeException('Pemrosesan kriptografi dan finalisasi gagal: ' . $e->getMessage(), 0, $e);
        }
    }

    /**
     * Muat berkas PDF asli yang diunggah melalui /minta, /ajukan/instant, atau /revisi bila tersedia di storage/uploads/.
     */
    private static function loadUploadedSourcePdf(array $doc): ?string
    {
        $storedFile = (string) ($doc['files'][0]['stored_file'] ?? '');
        $safeBase = basename($storedFile);
        if ($safeBase === '' || preg_match('/^[a-f0-9]{32}\.pdf$/', $safeBase) !== 1) {
            return null;
        }

        $uploadPath = dirname(__DIR__, 2) . '/storage/uploads/' . $safeBase;
        if (!is_file($uploadPath) || !is_readable($uploadPath)) {
            return null;
        }

        $bytes = file_get_contents($uploadPath);
        if (!is_string($bytes) || !str_starts_with($bytes, '%PDF-')) {
            return null;
        }

        return $bytes;
    }

    /**
     * Format teks watermark footer pojok kiri bawah beserta tanggal dan jam pengesahan final (WIB).
     */
    private static function formatFooterWatermark(string $docId, string $verificationCode): string
    {
        $nowWib = (new \DateTimeImmutable('now', new \DateTimeZone('Asia/Jakarta')))->format('d-m-Y H:i');
        return "{$docId} . Kode: {$verificationCode} . Disahkan: {$nowWib} WIB";
    }

    /**
     * Sisipkan watermark footer pojok kiri bawah ke PDF sederhana yang dihasilkan aplikasi tanpa merusak berkas eksternal.
     */
    private static function applyFooterWatermarkIfSupported(string $pdfBytes, string $docId, string $verificationCode): string
    {
        $watermark = self::formatFooterWatermark($docId, $verificationCode);
        if (str_contains($pdfBytes, "{$docId} . Kode: {$verificationCode}")) {
            return $pdfBytes;
        }

        // Gunakan PdfSignatureStamper agar semua PDF (internal maupun eksternal terkompresi/multi-halaman) mendapat watermark footer pojok kiri bawah
        try {
            return PdfSignatureStamper::stampFooterWatermark($pdfBytes, $watermark);
        } catch (Throwable) {
            // Fallback ke penyisipan stream sederhana jika struktur PDF tidak didukung stamper
        }

        $esc = static fn(string $s): string => str_replace(
            ['\\', '(', ')'],
            ['\\\\', '\\(', '\\)'],
            preg_replace('/[^\x20-\x7E]/', '', $s) ?? ''
        );

        // Bila berasal dari template internal (1 halaman uncompressed dengan /F1 11 Tf dan xref), sisipkan footer & bangun ulang xref
        $marker = "BT\n/F1 11 Tf\n";
        $etPos = strrpos($pdfBytes, "ET\nendstream");
        if (
            str_contains($pdfBytes, $marker)
            && $etPos !== false
            && preg_match('/<<\s*\/Length\s+\d+\s*>>\s*stream\n(BT\n\/F1 11 Tf\n[\s\S]*?)ET\nendstream/', $pdfBytes, $streamMatch)
        ) {
            $oldStreamBlock = $streamMatch[0];
            $oldInner = $streamMatch[1];
            $footerOp = "/F1 9 Tf 1 0 0 1 50 26 Tm (" . $esc($watermark) . ") Tj\n";
            $newInner = $oldInner . $footerOp . "ET\n";
            $newStreamBlock = "<< /Length " . strlen($newInner) . " >>\nstream\n" . $newInner . "endstream";

            $updated = str_replace($oldStreamBlock, $newStreamBlock, $pdfBytes);
            $xrefIdx = strpos($updated, "\nxref\n");
            if ($xrefIdx !== false && preg_match_all('/(\d+)\s+0\s+obj\b/', substr($updated, 0, $xrefIdx), $objMatches, PREG_OFFSET_CAPTURE)) {
                $bodyPart = substr($updated, 0, $xrefIdx + 1);
                $offsets = [0];
                foreach ($objMatches[0] as $idx => $m) {
                    $offsets[$idx + 1] = (int) $m[1];
                }
                $objCount = count($offsets) - 1;
                $xrefPos = strlen($bodyPart);
                $rebuilt = $bodyPart . "xref\n0 " . ($objCount + 1) . "\n0000000000 65535 f \n";
                for ($i = 1; $i <= $objCount; $i++) {
                    $rebuilt .= sprintf("%010d 00000 n \n", $offsets[$i]);
                }
                $rebuilt .= "trailer\n<< /Size " . ($objCount + 1) . " /Root 1 0 R >>\nstartxref\n{$xrefPos}\n%%EOF\n";
                return $rebuilt;
            }
        }

        return $pdfBytes;
    }

    /**
     * Bentuk PDF final 2 halaman dengan watermark kecil di pojok kiri bawah (DESIGN.md §9).
     */
    public static function buildFinalWatermarkedPdf(array $doc, array $signerUser, string $verificationCode): string
    {
        $docId = (string) ($doc['id'] ?? 'DOC-2026-00842');
        $title = (string) ($doc['title'] ?? 'Dokumen Resmi Jurusan TIK PNJ');
        $owner = (string) ($doc['owner'] ?? 'Mahasiswa');
        $signerName = (string) ($signerUser['name'] ?? ($doc['signer'] ?? 'Dosen Penandatangan'));
        $watermark = self::formatFooterWatermark($docId, $verificationCode);

        $esc = static fn(string $s): string => str_replace(
            ['\\', '(', ')'],
            ['\\\\', '\\(', '\\)'],
            preg_replace('/[^\x20-\x7E]/', '', $s) ?? ''
        );

        $stream1 = "BT\n"
            . "/F1 13 Tf 50 760 Td (POLITEKNIK NEGERI JAKARTA - JURUSAN TIK) Tj\n"
            . "/F1 11 Tf 0 -24 Td (Judul: " . $esc($title) . ") Tj\n"
            . "0 -18 Td (ID Dokumen: " . $esc($docId) . ") Tj\n"
            . "0 -18 Td (Pengaju: " . $esc($owner) . ") Tj\n"
            . "/F2 9 Tf 0 -660 Td (" . $esc($watermark) . ") Tj\n"
            . "ET";

        $stream2 = "BT\n"
            . "/F1 12 Tf 50 760 Td (LEMBAR PENGESAHAN TANDA TANGAN DIGITAL) Tj\n"
            . "/F1 11 Tf 0 -24 Td (Disahkan oleh: " . $esc($signerName) . ") Tj\n"
            . "0 -18 Td (Status: SELESAI DISAHKAN) Tj\n"
            . "/F2 9 Tf 0 -678 Td (" . $esc($watermark) . ") Tj\n"
            . "ET";

        $len1 = strlen($stream1);
        $len2 = strlen($stream2);

        $objects = [
            "1 0 obj\n<< /Type /Catalog /Pages 2 0 R >>\nendobj\n",
            "2 0 obj\n<< /Type /Pages /Kids [3 0 R 5 0 R] /Count 2 >>\nendobj\n",
            "3 0 obj\n<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Contents 4 0 R /Resources << /Font << /F1 7 0 R /F2 8 0 R >> >> >>\nendobj\n",
            "4 0 obj\n<< /Length {$len1} >>\nstream\n{$stream1}\nendstream\nendobj\n",
            "5 0 obj\n<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Contents 6 0 R /Resources << /Font << /F1 7 0 R /F2 8 0 R >> >> >>\nendobj\n",
            "6 0 obj\n<< /Length {$len2} >>\nstream\n{$stream2}\nendstream\nendobj\n",
            "7 0 obj\n<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>\nendobj\n",
            "8 0 obj\n<< /Type /Font /Subtype /Type1 /BaseFont /Courier >>\nendobj\n",
        ];

        $pdf = "%PDF-1.4\n";
        $offsets = [0];
        foreach ($objects as $obj) {
            $offsets[] = strlen($pdf);
            $pdf .= $obj;
        }
        $xrefPos = strlen($pdf);
        $count = count($objects) + 1;
        $pdf .= "xref\n0 {$count}\n0000000000 65535 f \n";
        for ($i = 1; $i <= count($objects); $i++) {
            $pdf .= sprintf("%010d 00000 n \n", $offsets[$i]);
        }
        $pdf .= "trailer\n<< /Size {$count} /Root 1 0 R >>\nstartxref\n{$xrefPos}\n%%EOF\n";

        return $pdf;
    }
}
