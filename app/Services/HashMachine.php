<?php

declare(strict_types=1);

namespace App\Services;

/**
 * HashMachine — Perhitungan Hash Chain Dokumen Antar Halaman (AGENTS.md §2, §4, §6.1).
 *
 * Rumus sesuai EAP & AGENTS.md §6.1:
 * - H1 = SHA256("TANDAKU-PAGE-v1" || halaman_1)
 * - Hi = SHA256("TANDAKU-PAGE-v1" || H(i-1) || halaman_i), untuk i = 2..n (H(i-1) biner 32 byte)
 * - documentHash = Hn (hex 64 karakter)
 */
class HashMachine
{
    public const DOMAIN_PREFIX = 'TANDAKU-PAGE-v1';

    /**
     * Hitung hash chain per halaman dan documentHash dari berkas PDF final (sebelum enkripsi).
     *
     * @return array{
     *   prefix_version: string,
     *   page_count: int,
     *   document_hash: string,
     *   pages: list<array{page_no: int, page_hash: string, chain_hash: string}>
     * }
     */
    public static function compute(string $pdfBytes): array
    {
        $pageBuffers = self::extractDeterministicPages($pdfBytes);
        $pageCount = count($pageBuffers);

        $pages = [];
        $prevChainRaw = '';

        foreach ($pageBuffers as $idx => $pageContent) {
            $pageNo = $idx + 1;
            $pageHashRaw = hash('sha256', self::DOMAIN_PREFIX . $pageContent, true);
            $pageHashHex = bin2hex($pageHashRaw);

            if ($pageNo === 1) {
                $chainRaw = $pageHashRaw;
            } else {
                // H(i-1) sepanjang tetap 32 byte biner sesuai AGENTS.md §6.1
                $chainRaw = hash('sha256', self::DOMAIN_PREFIX . $prevChainRaw . $pageContent, true);
            }

            $chainHashHex = bin2hex($chainRaw);
            $prevChainRaw = $chainRaw;

            $pages[] = [
                'page_no'    => $pageNo,
                'page_hash'  => $pageHashHex,
                'chain_hash' => $chainHashHex,
            ];
        }

        $documentHash = $pages[$pageCount - 1]['chain_hash'];

        return [
            'prefix_version' => self::DOMAIN_PREFIX,
            'page_count'     => $pageCount,
            'document_hash'  => $documentHash,
            'pages'          => $pages,
        ];
    }

    /**
     * Verifikasi keaslian berkas PDF terhadap documentHash menggunakan hash_equals.
     */
    public static function verifyPdf(string $pdfBytes, string $expectedDocumentHash): bool
    {
        $cleanExpected = strtolower(trim($expectedDocumentHash));
        if (preg_match('/^[a-f0-9]{64}$/', $cleanExpected) !== 1) {
            return false;
        }

        $computed = self::compute($pdfBytes);
        return hash_equals($cleanExpected, strtolower($computed['document_hash']));
    }

    /**
     * Pisahkan representasi halaman PDF secara deterministik (identik untuk finalisasi & verifikasi).
     *
     * @return non-empty-list<string>
     */
    public static function extractDeterministicPages(string $pdfBytes): array
    {
        if ($pdfBytes === '') {
            return [''];
        }

        // MED-04: Utamakan parser PDF XRef + /ObjStm (PdfToolkit) agar PDF 1.5+ terkompresi
        // (Chrome, Word, LibreOffice, Canva) tetap terpecah deterministik per halaman asli.
        $canonicalPages = PdfToolkit::extractCanonicalPages($pdfBytes);
        if (is_array($canonicalPages) && count($canonicalPages) >= 1) {
            return $canonicalPages;
        }

        // Fallback regex untuk PDF ringan tanpa XRef standar
        if (preg_match_all('/\/Type\s*\/Page(?![A-Za-z0-9_])/', $pdfBytes, $hits, PREG_OFFSET_CAPTURE)) {
            $offsets = [];
            foreach ($hits[0] as $hit) {
                $pos = (int) $hit[1];
                $depth = 0;
                $foundStart = null;
                $minScan = max(1, $pos - 16384);
                for ($i = $pos - 1; $i >= $minScan; $i--) {
                    if ($pdfBytes[$i - 1] === '>' && $pdfBytes[$i] === '>') {
                        $depth++;
                        $i--;
                    } elseif ($pdfBytes[$i - 1] === '<' && $pdfBytes[$i] === '<') {
                        if ($depth === 0) {
                            $foundStart = $i - 1;
                            break;
                        }
                        $depth--;
                        $i--;
                    }
                }
                if ($foundStart !== null && !in_array($foundStart, $offsets, true)) {
                    $offsets[] = $foundStart;
                }
            }

            sort($offsets);
            $count = count($offsets);
            if ($count > 1) {
                $pages = [];
                for ($i = 0; $i < $count; $i++) {
                    $start = ($i === 0) ? 0 : $offsets[$i];
                    $end = ($i + 1 < $count) ? $offsets[$i + 1] : strlen($pdfBytes);
                    $pages[] = substr($pdfBytes, $start, $end - $start);
                }
                return $pages;
            }
        }

        return [$pdfBytes];
    }
}
