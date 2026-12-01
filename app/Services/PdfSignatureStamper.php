<?php

declare(strict_types=1);

namespace App\Services;

use RuntimeException;

/**
 * PdfSignatureStamper â€” membubuhkan gambar tanda tangan (PNG) pada posisi bebas di halaman PDF.
 *
 * Teknik: incremental update (objek baru ditambahkan di akhir berkas, isi asli tidak diubah).
 * Mendukung xref tabel klasik maupun xref stream + object stream (PDF 1.5+), halaman ber-/Rotate,
 * serta /Resources, /MediaBox, /CropBox, /Rotate yang diwariskan dari induk.
 * Tidak mendukung PDF terenkripsi (ditolak dengan RuntimeException).
 *
 * Catatan hash chain: dictionary halaman yang ditulis ulang memakai nama /P#61ge (setara /Page menurut
 * spesifikasi PDF) agar pemisah halaman HashMachine tidak menghitung objek halaman hasil update sebagai halaman baru.
 */
final class PdfSignatureStamper
{
    public const TRIMMED_MARKER = "Tandaku\x00trimmed-v1";

    private string $pdf;
    /** @var array<int, array{t:int, off?:int, gen?:int, stm?:int}> */
    private array $xref = [];
    /** @var array<string, array> */
    private array $trailer = [];
    private int $prevStartXref = 0;
    /** @var array<int, array{node: array, stream: ?string}> */
    private array $objCache = [];
    /** @var array<int, array{data: string, first: int, map: array<int,int>}> */
    private array $objStmCache = [];

    private function __construct(string $pdf)
    {
        $this->pdf = $pdf;
    }

    /**
     * @param list<array{image: string, page: int, x: float, y: float, w: float}> $stamps
     *        x,y = sudut kiri-atas, w = lebar; seluruhnya pecahan (0..1) dari lebar/tinggi halaman yang tampil.
     */
    public static function stamp(string $pdfBytes, array $stamps): string
    {
        if ($stamps === []) {
            return $pdfBytes;
        }
        if (!str_starts_with(ltrim(substr($pdfBytes, 0, 1024)), '%PDF-')) {
            throw new RuntimeException('Berkas bukan PDF yang valid.');
        }
        $self = new self($pdfBytes);
        return $self->apply($stamps);
    }

    /**
     * Bubuhkan watermark teks kecil di footer pojok kiri bawah pada setiap halaman PDF (DESIGN.md Â§9).
     * Bekerja untuk PDF internal maupun PDF eksternal (terkompresi, multi-halaman, ber-Rotate) via incremental update.
     */
    public static function stampFooterWatermark(string $pdfBytes, string $watermarkText): string
    {
        $cleanText = trim((string) (preg_replace('/[^\x20-\x7E]/', '', $watermarkText) ?? ''));
        if ($cleanText === '') {
            return $pdfBytes;
        }
        if (!str_starts_with(ltrim(substr($pdfBytes, 0, 1024)), '%PDF-')) {
            throw new RuntimeException('Berkas bukan PDF yang valid.');
        }
        $self = new self($pdfBytes);
        return $self->applyFooterWatermark($cleanText);
    }

    /**
     * Bubuhkan teks isian otomatis (Nama, NIM, Prodi, Kelas, Tanggal, dll.) pada posisi koordinat halaman PDF.
     *
     * @param list<array{text: string, page: int, x: float, y: float, size?: float}> $textFields
     *        x,y = titik kiri-atas teks dalam pecahan (0..1) dari lebar/tinggi tampilan halaman.
     */
    public static function stampTextFields(string $pdfBytes, array $textFields): string
    {
        if ($textFields === []) {
            return $pdfBytes;
        }
        if (!str_starts_with(ltrim(substr($pdfBytes, 0, 1024)), '%PDF-')) {
            throw new RuntimeException('Berkas bukan PDF yang valid.');
        }
        $self = new self($pdfBytes);
        return $self->applyTextFields($textFields);
    }

    // ------------------------------------------------------------------ orkestrasi

    private function apply(array $stamps): string
    {
        $this->loadXref();
        if (isset($this->trailer['Encrypt'])) {
            throw new RuntimeException('PDF terenkripsi tidak dapat dibubuhi tanda tangan.');
        }
        $rootRef = $this->trailer['Root'] ?? null;
        if (!is_array($rootRef) || ($rootRef['k'] ?? '') !== 'ref') {
            throw new RuntimeException('Struktur PDF tidak memiliki Root.');
        }

        $root = $this->resolve($rootRef);
        $pagesRoot = $root['v']['Pages'] ?? null;
        if (!is_array($pagesRoot) || ($pagesRoot['k'] ?? '') !== 'ref') {
            throw new RuntimeException('Struktur PDF tidak memiliki daftar halaman.');
        }
        $leaves = [];
        $this->collectPages($pagesRoot['n'], $leaves, 0);
        if ($leaves === []) {
            throw new RuntimeException('PDF tidak memiliki halaman.');
        }

        $nextObj = max((int) ($this->trailer['Size']['v'] ?? 0), ($this->xref === [] ? 0 : max(array_keys($this->xref)) + 1));
        $newObjects = []; // objNum => isi lengkap "n g obj ... endobj\n"
        $newGens = [];
        $alloc = function () use (&$nextObj): int {
            return $nextObj++;
        };

        // Kelompokkan stamp per halaman
        $byPage = [];
        foreach ($stamps as $s) {
            $idx = max(1, min(count($leaves), (int) $s['page'])) - 1;
            $byPage[$idx][] = $s;
        }
        ksort($byPage);

        $imageCache = [];
        foreach ($byPage as $pageIdx => $pageStamps) {
            $pageObjNum = $leaves[$pageIdx];
            $pageNode = $this->getObject($pageObjNum)['node'];
            if (($pageNode['k'] ?? '') !== 'dict') {
                throw new RuntimeException('Objek halaman tidak valid.');
            }
            $page = $pageNode['v'];

            $mediaBox = $this->boxValues($this->inherited($pageObjNum, 'CropBox') ?? $this->inherited($pageObjNum, 'MediaBox'));
            if ($mediaBox === null) {
                $mediaBox = [0.0, 0.0, 595.0, 842.0];
            }
            [$llx, $lly, $urx, $ury] = $mediaBox;
            $rotNode = $this->inherited($pageObjNum, 'Rotate');
            $rotate = $rotNode !== null ? ((int) round((float) ($this->resolve($rotNode)['v'] ?? 0)) % 360 + 360) % 360 : 0;
            if (!in_array($rotate, [0, 90, 180, 270], true)) {
                $rotate = 0;
            }
            $W = $urx - $llx;
            $H = $ury - $lly;
            $dispW = ($rotate % 180 === 0) ? $W : $H;
            $dispH = ($rotate % 180 === 0) ? $H : $W;

            // Resources + XObject
            $resNode = $this->inherited($pageObjNum, 'Resources');
            $resolved = $resNode !== null ? $this->resolve($resNode) : null;
            $resources = (is_array($resolved) && ($resolved['k'] ?? '') === 'dict') ? $resolved['v'] : [];
            $xo = $resources['XObject'] ?? null;
            $xoResolved = $xo !== null ? $this->resolve($xo) : null;
            $xobjects = (is_array($xoResolved) && ($xoResolved['k'] ?? '') === 'dict') ? $xoResolved['v'] : [];

            $ops = '';
            foreach ($pageStamps as $i => $s) {
                $imgKey = md5($s['image']);
                if (!isset($imageCache[$imgKey])) {
                    $imageCache[$imgKey] = $this->buildImageObjects($s['image'], $alloc, $newObjects);
                }
                $img = $imageCache[$imgKey];
                $name = 'TdSig' . $pageIdx . '_' . $i;
                $xobjects[$name] = ['k' => 'ref', 'n' => $img['obj'], 'g' => 0];

                $wPts = max(8.0, min($dispW, (float) $s['w'] * $dispW));
                $hPts = $wPts * $img['h'] / max(1, $img['w']);
                if ($hPts > $dispH) {
                    $hPts = $dispH;
                    $wPts = $hPts * $img['w'] / max(1, $img['h']);
                }
                $du0 = max(0.0, min($dispW - $wPts, (float) $s['x'] * $dispW));
                $dv0 = max(0.0, min($dispH - $hPts, (float) $s['y'] * $dispH));

                $t = fn(float $du, float $dv): array => match ($rotate) {
                    90      => [$llx + $dv, $lly + $du],
                    180     => [$urx - $du, $lly + $dv],
                    270     => [$urx - $dv, $ury - $du],
                    default => [$llx + $du, $ury - $dv],
                };
                [$e, $f] = $t($du0, $dv0 + $hPts);
                [$xr, $yr] = $t($du0 + $wPts, $dv0 + $hPts);
                [$xt, $yt] = $t($du0, $dv0);
                $a = $xr - $e;
                $b = $yr - $f;
                $c = $xt - $e;
                $d = $yt - $f;
                $ops .= sprintf("q %s %s %s %s %s %s cm /%s Do Q\n", $this->num($a), $this->num($b), $this->num($c), $this->num($d), $this->num($e), $this->num($f), $name);
            }

            $qObj = $alloc();
            $newObjects[$qObj] = $this->streamObject($qObj, '', "q\n");
            $bigQObj = $alloc();
            $newObjects[$bigQObj] = $this->streamObject($bigQObj, '', "Q\n");
            $sigObj = $alloc();
            $newObjects[$sigObj] = $this->streamObject($sigObj, '', $ops);

            $contentsList = [];
            if (isset($page['Contents'])) {
                $c = $page['Contents'];
                if (($c['k'] ?? '') === 'ref') {
                    $rc = $this->resolve($c);
                    if (is_array($rc) && ($rc['k'] ?? '') === 'arr') {
                        $contentsList = $rc['v'];
                    } else {
                        $contentsList = [$c];
                    }
                } elseif (($c['k'] ?? '') === 'arr') {
                    $contentsList = $c['v'];
                }
            }
            array_unshift($contentsList, ['k' => 'ref', 'n' => $qObj, 'g' => 0]);
            $contentsList[] = ['k' => 'ref', 'n' => $bigQObj, 'g' => 0];
            $contentsList[] = ['k' => 'ref', 'n' => $sigObj, 'g' => 0];

            $resources['XObject'] = ['k' => 'dict', 'v' => $xobjects];
            $page['Resources'] = ['k' => 'dict', 'v' => $resources];
            $page['Contents'] = ['k' => 'arr', 'v' => $contentsList];
            $page['Type'] = ['k' => 'raw', 'v' => '/P#61ge'];

            $gen = (int) ($this->xref[$pageObjNum]['gen'] ?? 0);
            $newObjects[$pageObjNum] = "{$pageObjNum} {$gen} obj\n" . $this->ser(['k' => 'dict', 'v' => $page]) . "\nendobj\n";
            $newGens[$pageObjNum] = $gen;
        }

        // Rakit incremental update
        $out = $this->pdf;
        if (!str_ends_with($out, "\n")) {
            $out .= "\n";
        }
        $entries = [];
        ksort($newObjects);
        foreach ($newObjects as $num => $body) {
            $entries[$num] = [strlen($out), $newGens[$num] ?? 0];
            $out .= $body;
        }
        $xrefPos = strlen($out);
        $out .= "xref\n";
        $nums = array_keys($entries);
        $i = 0;
        while ($i < count($nums)) {
            $start = $nums[$i];
            $j = $i;
            while ($j + 1 < count($nums) && $nums[$j + 1] === $nums[$j] + 1) {
                $j++;
            }
            $out .= $start . ' ' . ($j - $i + 1) . "\n";
            for ($k = $i; $k <= $j; $k++) {
                [$off, $g] = $entries[$nums[$k]];
                $out .= sprintf("%010d %05d n \n", $off, $g);
            }
            $i = $j + 1;
        }
        $size = max($nextObj, max($nums) + 1);
        $trailer = "<< /Size {$size} /Root " . $this->ser($rootRef) . " /Prev {$this->prevStartXref}";
        foreach (['Info', 'ID'] as $key) {
            if (isset($this->trailer[$key])) {
                $trailer .= " /{$key} " . $this->ser($this->trailer[$key]);
            }
        }
        $trailer .= ' >>';
        $out .= "trailer\n{$trailer}\nstartxref\n{$xrefPos}\n%%EOF\n";
        return $out;
    }

    private function applyFooterWatermark(string $watermarkText): string
    {
        $this->loadXref();
        if (isset($this->trailer['Encrypt'])) {
            throw new RuntimeException('PDF terenkripsi tidak dapat dibubuhi watermark.');
        }
        $rootRef = $this->trailer['Root'] ?? null;
        if (!is_array($rootRef) || ($rootRef['k'] ?? '') !== 'ref') {
            throw new RuntimeException('Struktur PDF tidak memiliki Root.');
        }

        $root = $this->resolve($rootRef);
        $pagesRoot = $root['v']['Pages'] ?? null;
        if (!is_array($pagesRoot) || ($pagesRoot['k'] ?? '') !== 'ref') {
            throw new RuntimeException('Struktur PDF tidak memiliki daftar halaman.');
        }
        $leaves = [];
        $this->collectPages($pagesRoot['n'], $leaves, 0);
        if ($leaves === []) {
            throw new RuntimeException('PDF tidak memiliki halaman.');
        }

        $nextObj = max((int) ($this->trailer['Size']['v'] ?? 0), ($this->xref === [] ? 0 : max(array_keys($this->xref)) + 1));
        $newObjects = [];
        $newGens = [];
        $alloc = function () use (&$nextObj): int {
            return $nextObj++;
        };

        $fontObj = $alloc();
        $newObjects[$fontObj] = "{$fontObj} 0 obj\n<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>\nendobj\n";

        $escapedText = str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $watermarkText);

        foreach ($leaves as $pageObjNum) {
            $pageNode = $this->getObject($pageObjNum)['node'];
            if (($pageNode['k'] ?? '') !== 'dict') {
                continue;
            }
            $page = $pageNode['v'];

            $mediaBox = $this->boxValues($this->inherited($pageObjNum, 'CropBox') ?? $this->inherited($pageObjNum, 'MediaBox'));
            if ($mediaBox === null) {
                $mediaBox = [0.0, 0.0, 595.0, 842.0];
            }
            [$llx, $lly, $urx, $ury] = $mediaBox;
            $rotNode = $this->inherited($pageObjNum, 'Rotate');
            $rotate = $rotNode !== null ? ((int) round((float) ($this->resolve($rotNode)['v'] ?? 0)) % 360 + 360) % 360 : 0;
            if (!in_array($rotate, [0, 90, 180, 270], true)) {
                $rotate = 0;
            }
            $W = $urx - $llx;
            $H = $ury - $lly;
            $dispW = ($rotate % 180 === 0) ? $W : $H;
            $dispH = ($rotate % 180 === 0) ? $H : $W;

            $t = fn(float $du, float $dv): array => match ($rotate) {
                90      => [$llx + $dv, $lly + $du],
                180     => [$urx - $du, $lly + $dv],
                270     => [$urx - $dv, $ury - $du],
                default => [$llx + $du, $ury - $dv],
            };

            $du = min(24.0, max(6.0, $dispW * 0.04));
            $dv = max(12.0, $dispH - 18.0);
            [$e, $f] = $t($du, $dv);
            [$rx, $ry] = $t($du + 1.0, $dv);
            [$ux, $uy] = $t($du, $dv - 1.0);
            $a = $rx - $e;
            $b = $ry - $f;
            $c = $ux - $e;
            $d = $uy - $f;

            $wmOps = sprintf(
                "q\nBT\n/TdWmFont 8 Tf\n0.392 0.455 0.545 rg\n%s %s %s %s %s %s Tm\n(%s) Tj\nET\nQ\n",
                $this->num($a),
                $this->num($b),
                $this->num($c),
                $this->num($d),
                $this->num($e),
                $this->num($f),
                $escapedText
            );

            $resNode = $this->inherited($pageObjNum, 'Resources');
            $resolved = $resNode !== null ? $this->resolve($resNode) : null;
            $resources = (is_array($resolved) && ($resolved['k'] ?? '') === 'dict') ? $resolved['v'] : [];
            $fontNode = $resources['Font'] ?? null;
            $fontResolved = $fontNode !== null ? $this->resolve($fontNode) : null;
            $fonts = (is_array($fontResolved) && ($fontResolved['k'] ?? '') === 'dict') ? $fontResolved['v'] : [];
            $fonts['TdWmFont'] = ['k' => 'ref', 'n' => $fontObj, 'g' => 0];
            $resources['Font'] = ['k' => 'dict', 'v' => $fonts];

            $qObj = $alloc();
            $newObjects[$qObj] = $this->streamObject($qObj, '', "q\n");
            $bigQObj = $alloc();
            $newObjects[$bigQObj] = $this->streamObject($bigQObj, '', "Q\n");
            $wmObj = $alloc();
            $newObjects[$wmObj] = $this->streamObject($wmObj, '', $wmOps);

            $contentsList = [];
            if (isset($page['Contents'])) {
                $cont = $page['Contents'];
                if (($cont['k'] ?? '') === 'ref') {
                    $rc = $this->resolve($cont);
                    if (is_array($rc) && ($rc['k'] ?? '') === 'arr') {
                        $contentsList = $rc['v'];
                    } else {
                        $contentsList = [$cont];
                    }
                } elseif (($cont['k'] ?? '') === 'arr') {
                    $contentsList = $cont['v'];
                }
            }
            array_unshift($contentsList, ['k' => 'ref', 'n' => $qObj, 'g' => 0]);
            $contentsList[] = ['k' => 'ref', 'n' => $bigQObj, 'g' => 0];
            $contentsList[] = ['k' => 'ref', 'n' => $wmObj, 'g' => 0];

            $page['Resources'] = ['k' => 'dict', 'v' => $resources];
            $page['Contents'] = ['k' => 'arr', 'v' => $contentsList];
            $page['Type'] = ['k' => 'raw', 'v' => '/P#61ge'];

            $gen = (int) ($this->xref[$pageObjNum]['gen'] ?? 0);
            $newObjects[$pageObjNum] = "{$pageObjNum} {$gen} obj\n" . $this->ser(['k' => 'dict', 'v' => $page]) . "\nendobj\n";
            $newGens[$pageObjNum] = $gen;
        }

        $out = $this->pdf;
        if (!str_ends_with($out, "\n")) {
            $out .= "\n";
        }
        $entries = [];
        ksort($newObjects);
        foreach ($newObjects as $num => $body) {
            $entries[$num] = [strlen($out), $newGens[$num] ?? 0];
            $out .= $body;
        }
        $xrefPos = strlen($out);
        $out .= "xref\n";
        $nums = array_keys($entries);
        $i = 0;
        while ($i < count($nums)) {
            $start = $nums[$i];
            $j = $i;
            while ($j + 1 < count($nums) && $nums[$j + 1] === $nums[$j] + 1) {
                $j++;
            }
            $out .= $start . ' ' . ($j - $i + 1) . "\n";
            for ($k = $i; $k <= $j; $k++) {
                [$off, $g] = $entries[$nums[$k]];
                $out .= sprintf("%010d %05d n \n", $off, $g);
            }
            $i = $j + 1;
        }
        $size = max($nextObj, max($nums) + 1);
        $trailer = "<< /Size {$size} /Root " . $this->ser($rootRef) . " /Prev {$this->prevStartXref}";
        foreach (['Info', 'ID'] as $key) {
            if (isset($this->trailer[$key])) {
                $trailer .= " /{$key} " . $this->ser($this->trailer[$key]);
            }
        }
        $trailer .= ' >>';
        $out .= "trailer\n{$trailer}\nstartxref\n{$xrefPos}\n%%EOF\n";
        return $out;
    }

    /**
     * @param list<array{text: string, page: int, x: float, y: float, size?: float}> $textFields
     */
    private function applyTextFields(array $textFields): string
    {
        $this->loadXref();
        if (isset($this->trailer['Encrypt'])) {
            throw new RuntimeException('PDF terenkripsi tidak dapat diisi teks otomatis.');
        }
        $rootRef = $this->trailer['Root'] ?? null;
        if (!is_array($rootRef) || ($rootRef['k'] ?? '') !== 'ref') {
            throw new RuntimeException('Struktur PDF tidak memiliki Root.');
        }

        $root = $this->resolve($rootRef);
        $pagesRoot = $root['v']['Pages'] ?? null;
        if (!is_array($pagesRoot) || ($pagesRoot['k'] ?? '') !== 'ref') {
            throw new RuntimeException('Struktur PDF tidak memiliki daftar halaman.');
        }
        $leaves = [];
        $this->collectPages($pagesRoot['n'], $leaves, 0);
        if ($leaves === []) {
            throw new RuntimeException('PDF tidak memiliki halaman.');
        }

        $nextObj = max((int) ($this->trailer['Size']['v'] ?? 0), ($this->xref === [] ? 0 : max(array_keys($this->xref)) + 1));
        $newObjects = [];
        $newGens = [];
        $alloc = function () use (&$nextObj): int {
            return $nextObj++;
        };

        $fontObj = $alloc();
        $newObjects[$fontObj] = "{$fontObj} 0 obj\n<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>\nendobj\n";

        $byPage = [];
        foreach ($textFields as $tf) {
            $txt = trim((string) (preg_replace('/[^\x20-\x7E]/', ' ', (string) ($tf['text'] ?? '')) ?? ''));
            if ($txt === '') {
                continue;
            }
            $idx = max(1, min(count($leaves), (int) ($tf['page'] ?? 1))) - 1;
            $byPage[$idx][] = [
                'text' => $txt,
                'x'    => max(0.0, min(0.95, (float) ($tf['x'] ?? 0.2))),
                'y'    => max(0.0, min(0.97, (float) ($tf['y'] ?? 0.2))),
                'size' => max(7.0, min(24.0, (float) ($tf['size'] ?? 11.0))),
            ];
        }

        if ($byPage === []) {
            return $this->pdf;
        }

        foreach ($byPage as $pageIdx => $items) {
            $pageObjNum = $leaves[$pageIdx];
            $pageNode = $this->getObject($pageObjNum)['node'];
            if (($pageNode['k'] ?? '') !== 'dict') {
                continue;
            }
            $page = $pageNode['v'];

            $mediaBox = $this->boxValues($this->inherited($pageObjNum, 'CropBox') ?? $this->inherited($pageObjNum, 'MediaBox'));
            if ($mediaBox === null) {
                $mediaBox = [0.0, 0.0, 595.0, 842.0];
            }
            [$llx, $lly, $urx, $ury] = $mediaBox;
            $rotNode = $this->inherited($pageObjNum, 'Rotate');
            $rotate = $rotNode !== null ? ((int) round((float) ($this->resolve($rotNode)['v'] ?? 0)) % 360 + 360) % 360 : 0;
            if (!in_array($rotate, [0, 90, 180, 270], true)) {
                $rotate = 0;
            }
            $W = $urx - $llx;
            $H = $ury - $lly;
            $dispW = ($rotate % 180 === 0) ? $W : $H;
            $dispH = ($rotate % 180 === 0) ? $H : $W;

            $t = fn(float $du, float $dv): array => match ($rotate) {
                90      => [$llx + $dv, $lly + $du],
                180     => [$urx - $du, $lly + $dv],
                270     => [$urx - $dv, $ury - $du],
                default => [$llx + $du, $ury - $dv],
            };

            $ops = "q\n";
            foreach ($items as $item) {
                $fontSize = $item['size'];
                $du = $item['x'] * $dispW;
                // Baseline sedikit turun agar titik acuan y adalah tepi atas teks
                $dv = min($dispH - 4.0, $item['y'] * $dispH + ($fontSize * 0.85));
                [$e, $f] = $t($du, $dv);
                [$rx, $ry] = $t($du + 1.0, $dv);
                [$ux, $uy] = $t($du, $dv - 1.0);
                $a = $rx - $e;
                $b = $ry - $f;
                $c = $ux - $e;
                $d = $uy - $f;
                $escaped = str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $item['text']);
                $ops .= sprintf(
                    "BT\n/TdTplFont %s Tf\n0.059 0.090 0.165 rg\n%s %s %s %s %s %s Tm\n(%s) Tj\nET\n",
                    $this->num($fontSize),
                    $this->num($a),
                    $this->num($b),
                    $this->num($c),
                    $this->num($d),
                    $this->num($e),
                    $this->num($f),
                    $escaped
                );
            }
            $ops .= "Q\n";

            $resNode = $this->inherited($pageObjNum, 'Resources');
            $resolved = $resNode !== null ? $this->resolve($resNode) : null;
            $resources = (is_array($resolved) && ($resolved['k'] ?? '') === 'dict') ? $resolved['v'] : [];
            $fontNode = $resources['Font'] ?? null;
            $fontResolved = $fontNode !== null ? $this->resolve($fontNode) : null;
            $fonts = (is_array($fontResolved) && ($fontResolved['k'] ?? '') === 'dict') ? $fontResolved['v'] : [];
            $fonts['TdTplFont'] = ['k' => 'ref', 'n' => $fontObj, 'g' => 0];
            $resources['Font'] = ['k' => 'dict', 'v' => $fonts];

            $qObj = $alloc();
            $newObjects[$qObj] = $this->streamObject($qObj, '', "q\n");
            $bigQObj = $alloc();
            $newObjects[$bigQObj] = $this->streamObject($bigQObj, '', "Q\n");
            $txtObj = $alloc();
            $newObjects[$txtObj] = $this->streamObject($txtObj, '', $ops);

            $contentsList = [];
            if (isset($page['Contents'])) {
                $cont = $page['Contents'];
                if (($cont['k'] ?? '') === 'ref') {
                    $rc = $this->resolve($cont);
                    if (is_array($rc) && ($rc['k'] ?? '') === 'arr') {
                        $contentsList = $rc['v'];
                    } else {
                        $contentsList = [$cont];
                    }
                } elseif (($cont['k'] ?? '') === 'arr') {
                    $contentsList = $cont['v'];
                }
            }
            array_unshift($contentsList, ['k' => 'ref', 'n' => $qObj, 'g' => 0]);
            $contentsList[] = ['k' => 'ref', 'n' => $bigQObj, 'g' => 0];
            $contentsList[] = ['k' => 'ref', 'n' => $txtObj, 'g' => 0];

            $page['Resources'] = ['k' => 'dict', 'v' => $resources];
            $page['Contents'] = ['k' => 'arr', 'v' => $contentsList];
            $page['Type'] = ['k' => 'raw', 'v' => '/P#61ge'];

            $gen = (int) ($this->xref[$pageObjNum]['gen'] ?? 0);
            $newObjects[$pageObjNum] = "{$pageObjNum} {$gen} obj\n" . $this->ser(['k' => 'dict', 'v' => $page]) . "\nendobj\n";
            $newGens[$pageObjNum] = $gen;
        }

        $out = $this->pdf;
        if (!str_ends_with($out, "\n")) {
            $out .= "\n";
        }
        $entries = [];
        ksort($newObjects);
        foreach ($newObjects as $num => $body) {
            $entries[$num] = [strlen($out), $newGens[$num] ?? 0];
            $out .= $body;
        }
        $xrefPos = strlen($out);
        $out .= "xref\n";
        $nums = array_keys($entries);
        $i = 0;
        while ($i < count($nums)) {
            $start = $nums[$i];
            $j = $i;
            while ($j + 1 < count($nums) && $nums[$j + 1] === $nums[$j] + 1) {
                $j++;
            }
            $out .= $start . ' ' . ($j - $i + 1) . "\n";
            for ($k = $i; $k <= $j; $k++) {
                [$off, $g] = $entries[$nums[$k]];
                $out .= sprintf("%010d %05d n \n", $off, $g);
            }
            $i = $j + 1;
        }
        $size = max($nextObj, max($nums) + 1);
        $trailer = "<< /Size {$size} /Root " . $this->ser($rootRef) . " /Prev {$this->prevStartXref}";
        foreach (['Info', 'ID'] as $key) {
            if (isset($this->trailer[$key])) {
                $trailer .= " /{$key} " . $this->ser($this->trailer[$key]);
            }
        }
        $trailer .= ' >>';
        $out .= "trailer\n{$trailer}\nstartxref\n{$xrefPos}\n%%EOF\n";
        return $out;
    }

    // ------------------------------------------------------------------ xref

    private function loadXref(): void
    {
        $tail = substr($this->pdf, -4096);
        if (!preg_match_all('/startxref\s+(\d+)/', $tail, $m) || $m[1] === []) {
            throw new RuntimeException('PDF tidak memiliki startxref.');
        }
        $offset = (int) end($m[1]);
        $this->prevStartXref = $offset;
        $seen = [];
        $first = true;
        while ($offset > 0 && !isset($seen[$offset]) && count($seen) < 64) {
            $seen[$offset] = true;
            $dict = $this->readXrefSection($offset);
            if ($first) {
                $this->trailer = $dict;
                $first = false;
            }
            if (isset($dict['XRefStm']['v']) && !isset($seen[(int) $dict['XRefStm']['v']])) {
                $seen[(int) $dict['XRefStm']['v']] = true;
                $this->readXrefSection((int) $dict['XRefStm']['v']);
            }
            $offset = isset($dict['Prev']['v']) ? (int) $dict['Prev']['v'] : 0;
        }
        if ($this->trailer === []) {
            throw new RuntimeException('Tabel xref PDF tidak dapat dibaca.');
        }
    }

    /** @return array<string, array> dictionary trailer / stream dict */
    private function readXrefSection(int $offset): array
    {
        $s = $this->pdf;
        $p = $offset;
        $this->skipWs($s, $p);
        if (substr($s, $p, 4) === 'xref') {
            $p += 4;
            while (true) {
                $this->skipWs($s, $p);
                if (substr($s, $p, 7) === 'trailer') {
                    $p += 7;
                    break;
                }
                if (!preg_match('/\G(\d+)\s+(\d+)/', $s, $h, 0, $p)) {
                    throw new RuntimeException('Subseksi xref tidak valid.');
                }
                $p += strlen($h[0]);
                $first = (int) $h[1];
                $count = (int) $h[2];
                for ($i = 0; $i < $count; $i++) {
                    if (!preg_match('/\G\s*(\d{1,10})\s+(\d{1,5})\s+([nf])/', $s, $e, 0, $p)) {
                        throw new RuntimeException('Entri xref tidak valid.');
                    }
                    $p += strlen($e[0]);
                    $num = $first + $i;
                    if (!isset($this->xref[$num])) {
                        $this->xref[$num] = $e[3] === 'n'
                            ? ['t' => 1, 'off' => (int) $e[1], 'gen' => (int) $e[2]]
                            : ['t' => 0];
                    }
                }
            }
            $node = $this->parse($s, $p);
            return $node['v'] ?? [];
        }

        // xref stream
        $obj = $this->readIndirectAt($offset);
        if (($obj['node']['k'] ?? '') !== 'dict' || $obj['stream'] === null) {
            throw new RuntimeException('Xref stream tidak valid.');
        }
        $dict = $obj['node']['v'];
        $data = $this->decodeStream($dict, $obj['stream']);
        $wNode = $dict['W']['v'] ?? [];
        $w = array_map(static fn(array $x): int => (int) ($x['v'] ?? 0), $wNode);
        if (count($w) !== 3) {
            throw new RuntimeException('Xref stream tidak memiliki /W yang valid.');
        }
        $index = [];
        if (isset($dict['Index']['v'])) {
            foreach ($dict['Index']['v'] as $x) {
                $index[] = (int) ($x['v'] ?? 0);
            }
        } else {
            $index = [0, (int) ($dict['Size']['v'] ?? 0)];
        }
        $rowLen = array_sum($w);
        $pos = 0;
        $readInt = static function (string $d, int $at, int $len): int {
            $v = 0;
            for ($i = 0; $i < $len; $i++) {
                $v = ($v << 8) | ord($d[$at + $i]);
            }
            return $v;
        };
        for ($k = 0; $k + 1 < count($index); $k += 2) {
            for ($i = 0; $i < $index[$k + 1]; $i++) {
                if ($pos + $rowLen > strlen($data)) {
                    break 2;
                }
                $type = $w[0] > 0 ? $readInt($data, $pos, $w[0]) : 1;
                $f2 = $readInt($data, $pos + $w[0], $w[1]);
                $f3 = $w[2] > 0 ? $readInt($data, $pos + $w[0] + $w[1], $w[2]) : 0;
                $pos += $rowLen;
                $num = $index[$k] + $i;
                if (isset($this->xref[$num])) {
                    continue;
                }
                $this->xref[$num] = match ($type) {
                    1       => ['t' => 1, 'off' => $f2, 'gen' => $f3],
                    2       => ['t' => 2, 'stm' => $f2],
                    default => ['t' => 0],
                };
            }
        }
        return $dict;
    }

    // ------------------------------------------------------------------ objek

    /** @return array{node: array, stream: ?string} */
    private function getObject(int $num): array
    {
        if (isset($this->objCache[$num])) {
            return $this->objCache[$num];
        }
        $entry = $this->xref[$num] ?? null;
        if ($entry === null || ($entry['t'] ?? 0) === 0) {
            return $this->objCache[$num] = ['node' => ['k' => 'raw', 'v' => 'null'], 'stream' => null];
        }
        if ($entry['t'] === 1) {
            return $this->objCache[$num] = $this->readIndirectAt((int) $entry['off']);
        }

        $stmNum = (int) $entry['stm'];
        if (!isset($this->objStmCache[$stmNum])) {
            $stm = $this->getObject($stmNum);
            if (($stm['node']['k'] ?? '') !== 'dict' || $stm['stream'] === null) {
                throw new RuntimeException('Object stream tidak valid.');
            }
            $d = $stm['node']['v'];
            $data = $this->decodeStream($d, $stm['stream']);
            $n = (int) ($d['N']['v'] ?? 0);
            $first = (int) ($d['First']['v'] ?? 0);
            $header = substr($data, 0, $first);
            preg_match_all('/\d+/', $header, $nums);
            $map = [];
            for ($i = 0; $i + 1 < count($nums[0]) && $i / 2 < $n; $i += 2) {
                $map[(int) $nums[0][$i]] = (int) $nums[0][$i + 1];
            }
            $this->objStmCache[$stmNum] = ['data' => $data, 'first' => $first, 'map' => $map];
        }
        $c = $this->objStmCache[$stmNum];
        if (!isset($c['map'][$num])) {
            return $this->objCache[$num] = ['node' => ['k' => 'raw', 'v' => 'null'], 'stream' => null];
        }
        $p = $c['first'] + $c['map'][$num];
        return $this->objCache[$num] = ['node' => $this->parse($c['data'], $p), 'stream' => null];
    }

    /** @return array{node: array, stream: ?string} */
    private function readIndirectAt(int $offset): array
    {
        $s = $this->pdf;
        if (!preg_match('/\G\s*(\d+)\s+(\d+)\s+obj\b/', $s, $m, 0, $offset)) {
            throw new RuntimeException('Objek PDF tidak ditemukan pada offset xref.');
        }
        $p = $offset + strlen($m[0]);
        $node = $this->parse($s, $p);
        $stream = null;
        if (($node['k'] ?? '') === 'dict') {
            $q = $p;
            $this->skipWs($s, $q);
            if (substr($s, $q, 6) === 'stream') {
                $q += 6;
                if (($s[$q] ?? '') === "\r") {
                    $q++;
                }
                if (($s[$q] ?? '') === "\n") {
                    $q++;
                }
                $len = null;
                if (isset($node['v']['Length'])) {
                    $lNode = $node['v']['Length'];
                    $lNode = $lNode['k'] === 'ref' ? $this->resolve($lNode) : $lNode;
                    if (($lNode['k'] ?? '') === 'raw' && ctype_digit((string) $lNode['v'])) {
                        $len = (int) $lNode['v'];
                    }
                }
                if ($len !== null && substr($s, $q + $len, 40) !== '' && preg_match('/\G\s*endstream/', $s, $x, 0, $q + $len)) {
                    $stream = substr($s, $q, $len);
                } else {
                    $end = strpos($s, 'endstream', $q);
                    if ($end === false) {
                        throw new RuntimeException('Stream PDF tidak berakhir.');
                    }
                    $stream = rtrim(substr($s, $q, $end - $q), "\r\n");
                }
            }
        }
        return ['node' => $node, 'stream' => $stream];
    }

    private function resolve(array $node): array
    {
        $guard = 0;
        while (($node['k'] ?? '') === 'ref' && $guard++ < 32) {
            $node = $this->getObject((int) $node['n'])['node'];
        }
        return $node;
    }

    private function decodeStream(array $dict, string $data): string
    {
        $filter = $dict['Filter'] ?? null;
        $filters = [];
        if ($filter !== null) {
            $filter = $this->resolve($filter);
            if (($filter['k'] ?? '') === 'arr') {
                foreach ($filter['v'] as $f) {
                    $filters[] = (string) ($f['v'] ?? '');
                }
            } else {
                $filters[] = (string) ($filter['v'] ?? '');
            }
        }
        foreach ($filters as $f) {
            if ($f !== '/FlateDecode' && $f !== '/Fl') {
                throw new RuntimeException("Filter stream PDF {$f} tidak didukung.");
            }
            $out = @gzuncompress($data);
            if ($out === false) {
                $out = @zlib_decode($data);
            }
            if ($out === false) {
                throw new RuntimeException('Dekompresi stream PDF gagal.');
            }
            $data = $out;
            $parms = $dict['DecodeParms'] ?? null;
            if ($parms !== null) {
                $parms = $this->resolve($parms);
                if (($parms['k'] ?? '') === 'arr') {
                    $parms = $this->resolve($parms['v'][0] ?? ['k' => 'raw', 'v' => 'null']);
                }
                $pred = (int) ($parms['v']['Predictor']['v'] ?? 1);
                if ($pred >= 10) {
                    $cols = (int) ($parms['v']['Columns']['v'] ?? 1);
                    $colors = (int) ($parms['v']['Colors']['v'] ?? 1);
                    $bpc = (int) ($parms['v']['BitsPerComponent']['v'] ?? 8);
                    $data = $this->pngUnpredict($data, max(1, (int) ceil($cols * $colors * $bpc / 8)), max(1, (int) ceil($colors * $bpc / 8)));
                }
            }
        }
        return $data;
    }

    // ------------------------------------------------------------------ halaman

    private function collectPages(int $objNum, array &$out, int $depth): void
    {
        if ($depth > 40 || count($out) > 5000) {
            return;
        }
        $node = $this->getObject($objNum)['node'];
        if (($node['k'] ?? '') !== 'dict') {
            return;
        }
        $kids = $node['v']['Kids'] ?? null;
        if ($kids !== null) {
            $kids = $this->resolve($kids);
            foreach (($kids['v'] ?? []) as $kid) {
                if (($kid['k'] ?? '') === 'ref') {
                    $this->collectPages((int) $kid['n'], $out, $depth + 1);
                }
            }
            return;
        }
        $out[] = $objNum;
    }

    private function inherited(int $objNum, string $key): ?array
    {
        $cur = $objNum;
        for ($i = 0; $i < 40; $i++) {
            $node = $this->getObject($cur)['node'];
            if (($node['k'] ?? '') !== 'dict') {
                return null;
            }
            if (isset($node['v'][$key])) {
                return $node['v'][$key];
            }
            $parent = $node['v']['Parent'] ?? null;
            if (!is_array($parent) || ($parent['k'] ?? '') !== 'ref') {
                return null;
            }
            $cur = (int) $parent['n'];
        }
        return null;
    }

    /** @return ?array{0: float, 1: float, 2: float, 3: float} */
    private function boxValues(?array $node): ?array
    {
        if ($node === null) {
            return null;
        }
        $node = $this->resolve($node);
        if (($node['k'] ?? '') !== 'arr' || count($node['v']) < 4) {
            return null;
        }
        $v = [];
        foreach (array_slice($node['v'], 0, 4) as $n) {
            $n = $this->resolve($n);
            $v[] = (float) ($n['v'] ?? 0);
        }
        $llx = min($v[0], $v[2]);
        $urx = max($v[0], $v[2]);
        $lly = min($v[1], $v[3]);
        $ury = max($v[1], $v[3]);
        if ($urx - $llx < 1 || $ury - $lly < 1) {
            return null;
        }
        return [$llx, $lly, $urx, $ury];
    }

    /**
     * Pangkas ruang kosong transparan di sekeliling goresan tanda tangan pada citra PNG
     * dan tambahkan margin transparan simetris agar tanda tangan tepat berada di tengah
     * serta ukuran kotak pembungkus sesuai dengan panjang/tinggi goresan asli.
     *
     * @return array{png: string, has_ink: bool, width: int, height: int}
     */
    public static function inspectAndTrimPng(string $pngBytes, int $padding = 6, int $alphaThreshold = 8): array
    {
        if (!str_starts_with($pngBytes, "\x89PNG\r\n\x1a\n") || strlen($pngBytes) < 33) {
            return ['png' => $pngBytes, 'has_ink' => false, 'width' => 0, 'height' => 0];
        }

        $hdr = unpack('Nw/Nh/Cbd/Cct/Ccm/Cfm/Cil', substr($pngBytes, 16, 13));
        $initW = is_array($hdr) ? (int) ($hdr['w'] ?? 0) : 0;
        $initH = is_array($hdr) ? (int) ($hdr['h'] ?? 0) : 0;

        if ($initW <= 0 || $initH <= 0 || $initW > 4096 || $initH > 4096 || ($initW * $initH) > 2500000) {
            return ['png' => $pngBytes, 'has_ink' => false, 'width' => $initW, 'height' => $initH];
        }

        if (str_contains($pngBytes, self::TRIMMED_MARKER)) {
            return [
                'png'     => $pngBytes,
                'has_ink' => true,
                'width'   => $initW,
                'height'  => $initH,
            ];
        }

        try {
            $self = new self('');
            $img = $self->decodePng($pngBytes);
            $w = $img['w'];
            $h = $img['h'];
            $alpha = $img['alpha'];
            $pixels = $img['pixels'];
            $cs = $img['cs'];

            if ($alpha === null) {
                return [
                    'png'     => $pngBytes,
                    'has_ink' => true,
                    'width'   => $w,
                    'height'  => $h,
                ];
            }

            $minX = $w;
            $minY = $h;
            $maxX = -1;
            $maxY = -1;

            for ($y = 0; $y < $h; $y++) {
                $aRow = substr($alpha, $y * $w, $w);
                if (strspn($aRow, "\x00") === $w) {
                    continue;
                }
                $rowHasInk = false;
                for ($x = 0; $x < $w; $x++) {
                    if (ord($aRow[$x]) > $alphaThreshold) {
                        if (!$rowHasInk) {
                            $rowHasInk = true;
                            if ($y < $minY) {
                                $minY = $y;
                            }
                            if ($y > $maxY) {
                                $maxY = $y;
                            }
                        }
                        if ($x < $minX) {
                            $minX = $x;
                        }
                        if ($x > $maxX) {
                            $maxX = $x;
                        }
                    }
                }
            }

            if ($maxX < $minX || $maxY < $minY) {
                return [
                    'png'     => $pngBytes,
                    'has_ink' => false,
                    'width'   => $w,
                    'height'  => $h,
                ];
            }

            $chunk = static fn(string $t, string $d): string => pack('N', strlen($d)) . $t . $d . pack('N', crc32($t . $d));

            // Jika seluruh kanvas penuh piksel opak (mis. citra uji solid), tidak perlu menambah padding transparan
            if ($minX === 0 && $minY === 0 && $maxX === ($w - 1) && $maxY === ($h - 1)) {
                return [
                    'png'     => $pngBytes,
                    'has_ink' => true,
                    'width'   => $w,
                    'height'  => $h,
                ];
            }

            $inkW = $maxX - $minX + 1;
            $inkH = $maxY - $minY + 1;
            $pad = max(2, min($padding, (int) floor(min($inkW, $inkH) * 0.20)));
            $newW = min(4096, $inkW + ($pad * 2));
            $newH = min(4096, $inkH + ($pad * 2));
            $padX = (int) floor(($newW - $inkW) / 2);
            $padY = (int) floor(($newH - $inkH) / 2);

            $emptyRow = "\x00" . str_repeat("\x00\x00\x00\x00", $newW);
            $padLeftBytes = str_repeat("\x00\x00\x00\x00", $padX);
            $padRightBytes = str_repeat("\x00\x00\x00\x00", max(0, $newW - $inkW - $padX));

            $scanlines = [];
            for ($py = 0; $py < $padY; $py++) {
                $scanlines[] = $emptyRow;
            }

            $isGray = ($cs === 'DeviceGray');
            for ($y = $minY; $y <= $maxY; $y++) {
                $line = "\x00" . $padLeftBytes;
                $rowPixelBase = $y * $w;
                for ($x = $minX; $x <= $maxX; $x++) {
                    $idx = $rowPixelBase + $x;
                    $aByte = $alpha[$idx];
                    if (ord($aByte) <= $alphaThreshold) {
                        $line .= "\x00\x00\x00\x00";
                    } elseif ($isGray) {
                        $g = $pixels[$idx];
                        $line .= $g . $g . $g . $aByte;
                    } else {
                        $line .= substr($pixels, $idx * 3, 3) . $aByte;
                    }
                }
                $line .= $padRightBytes;
                $scanlines[] = $line;
            }

            $bottomPadCount = max(0, $newH - $inkH - $padY);
            for ($py = 0; $py < $bottomPadCount; $py++) {
                $scanlines[] = $emptyRow;
            }

            $idat = gzcompress(implode('', $scanlines), 6);
            if ($idat === false) {
                return ['png' => $pngBytes, 'has_ink' => true, 'width' => $w, 'height' => $h];
            }

            $outPng = "\x89PNG\r\n\x1a\n"
                . $chunk('IHDR', pack('NNCCCCC', $newW, $newH, 8, 6, 0, 0, 0))
                . $chunk('tEXt', self::TRIMMED_MARKER)
                . $chunk('IDAT', $idat)
                . $chunk('IEND', '');

            return [
                'png'     => $outPng,
                'has_ink' => true,
                'width'   => $newW,
                'height'  => $newH,
            ];
        } catch (\Throwable) {
            return [
                'png'     => $pngBytes,
                'has_ink' => ($initW > 0 && $initH > 0),
                'width'   => $initW,
                'height'  => $initH,
            ];
        }
    }

    public static function trimTransparentPng(string $pngBytes, int $padding = 6, int $alphaThreshold = 8): string
    {
        return self::inspectAndTrimPng($pngBytes, $padding, $alphaThreshold)['png'];
    }

    // ------------------------------------------------------------------ gambar PNG -> XObject

    /** @return array{obj: int, w: int, h: int} */
    private function buildImageObjects(string $png, callable $alloc, array &$newObjects): array
    {
        $png = self::trimTransparentPng($png);
        $img = $this->decodePng($png);
        $smaskRef = '';
        if ($img['alpha'] !== null) {
            $sm = $alloc();
            $alphaZ = gzcompress($img['alpha'], 6);
            $newObjects[$sm] = $this->streamObject(
                $sm,
                "/Type /XObject /Subtype /Image /Width {$img['w']} /Height {$img['h']} /ColorSpace /DeviceGray /BitsPerComponent 8 /Filter /FlateDecode",
                $alphaZ,
                true
            );
            $smaskRef = " /SMask {$sm} 0 R";
        }
        $im = $alloc();
        $rgbZ = gzcompress($img['pixels'], 6);
        $newObjects[$im] = $this->streamObject(
            $im,
            "/Type /XObject /Subtype /Image /Width {$img['w']} /Height {$img['h']} /ColorSpace /{$img['cs']} /BitsPerComponent 8 /Filter /FlateDecode{$smaskRef}",
            $rgbZ,
            true
        );
        return ['obj' => $im, 'w' => $img['w'], 'h' => $img['h']];
    }

    /** @return array{w:int,h:int,cs:string,pixels:string,alpha:?string} */
    private function decodePng(string $png): array
    {
        if (!str_starts_with($png, "\x89PNG\r\n\x1a\n")) {
            throw new RuntimeException('Gambar tanda tangan bukan PNG.');
        }
        $p = 8;
        $len = strlen($png);
        $ihdr = null;
        $plte = '';
        $trns = '';
        $idat = '';
        while ($p + 8 <= $len) {
            $cl = unpack('N', substr($png, $p, 4))[1];
            $type = substr($png, $p + 4, 4);
            $data = substr($png, $p + 8, $cl);
            $p += 12 + $cl;
            if ($type === 'IHDR') {
                $ihdr = unpack('Nw/Nh/Cbd/Cct/Ccm/Cfm/Cil', $data);
            } elseif ($type === 'PLTE') {
                $plte = $data;
            } elseif ($type === 'tRNS') {
                $trns = $data;
            } elseif ($type === 'IDAT') {
                $idat .= $data;
            } elseif ($type === 'IEND') {
                break;
            }
        }
        if ($ihdr === null || $idat === '') {
            throw new RuntimeException('PNG tanda tangan rusak.');
        }
        $w = (int) $ihdr['w'];
        $h = (int) $ihdr['h'];
        $ct = (int) $ihdr['ct'];
        if ($ihdr['bd'] !== 8 || $ihdr['il'] !== 0 || $w < 1 || $h < 1 || $w > 4096 || $h > 4096) {
            throw new RuntimeException('Format PNG tanda tangan tidak didukung (wajib 8-bit, tanpa interlace).');
        }
        $channels = [0 => 1, 2 => 3, 3 => 1, 4 => 2, 6 => 4][$ct] ?? 0;
        if ($channels === 0) {
            throw new RuntimeException('Tipe warna PNG tidak didukung.');
        }
        $raw = @gzuncompress($idat);
        if ($raw === false) {
            $raw = @zlib_decode($idat);
        }
        if ($raw === false) {
            throw new RuntimeException('Dekompresi PNG gagal.');
        }
        $stride = $w * $channels;
        if (strlen($raw) < ($stride + 1) * $h) {
            throw new RuntimeException('Data PNG tidak lengkap.');
        }
        $pix = $this->pngUnpredict($raw, $stride, $channels, $h);

        $pixels = '';
        $alpha = null;
        $cs = 'DeviceRGB';
        if ($ct === 2) {
            $pixels = $pix;
        } elseif ($ct === 0) {
            $pixels = $pix;
            $cs = 'DeviceGray';
        } else {
            $rows = [];
            $arows = [];
            for ($y = 0; $y < $h; $y++) {
                $row = substr($pix, $y * $stride, $stride);
                if ($ct === 6) {
                    $px = [];
                    $al = [];
                    $b = array_values(unpack('C*', $row));
                    for ($i = 0, $n = count($b); $i < $n; $i += 4) {
                        $px[] = $b[$i];
                        $px[] = $b[$i + 1];
                        $px[] = $b[$i + 2];
                        $al[] = $b[$i + 3];
                    }
                    $rows[] = pack('C*', ...$px);
                    $arows[] = pack('C*', ...$al);
                } elseif ($ct === 4) {
                    $px = [];
                    $al = [];
                    $b = array_values(unpack('C*', $row));
                    for ($i = 0, $n = count($b); $i < $n; $i += 2) {
                        $px[] = $b[$i];
                        $al[] = $b[$i + 1];
                    }
                    $rows[] = pack('C*', ...$px);
                    $arows[] = pack('C*', ...$al);
                } else { // palet
                    $px = [];
                    $al = [];
                    $hasT = $trns !== '';
                    foreach (array_values(unpack('C*', $row)) as $idx) {
                        $px[] = ord($plte[$idx * 3] ?? "\0");
                        $px[] = ord($plte[$idx * 3 + 1] ?? "\0");
                        $px[] = ord($plte[$idx * 3 + 2] ?? "\0");
                        $al[] = $hasT && isset($trns[$idx]) ? ord($trns[$idx]) : 255;
                    }
                    $rows[] = pack('C*', ...$px);
                    $arows[] = pack('C*', ...$al);
                }
            }
            $pixels = implode('', $rows);
            $cs = ($ct === 4) ? 'DeviceGray' : 'DeviceRGB';
            $alpha = implode('', $arows);
        }
        return ['w' => $w, 'h' => $h, 'cs' => $cs, 'pixels' => $pixels, 'alpha' => $alpha];
    }

    /** Balik filter prediktor PNG (baris diawali byte tipe filter). */
    private function pngUnpredict(string $data, int $stride, int $bpp, ?int $rows = null): string
    {
        $rowLen = $stride + 1;
        $rows ??= intdiv(strlen($data), $rowLen);
        $prev = array_fill(0, $stride, 0);
        $out = [];
        for ($y = 0; $y < $rows; $y++) {
            $ft = ord($data[$y * $rowLen]);
            $cur = array_values(unpack('C*', substr($data, $y * $rowLen + 1, $stride)));
            switch ($ft) {
                case 1:
                    for ($i = $bpp; $i < $stride; $i++) {
                        $cur[$i] = ($cur[$i] + $cur[$i - $bpp]) & 255;
                    }
                    break;
                case 2:
                    for ($i = 0; $i < $stride; $i++) {
                        $cur[$i] = ($cur[$i] + $prev[$i]) & 255;
                    }
                    break;
                case 3:
                    for ($i = 0; $i < $stride; $i++) {
                        $a = $i >= $bpp ? $cur[$i - $bpp] : 0;
                        $cur[$i] = ($cur[$i] + (($a + $prev[$i]) >> 1)) & 255;
                    }
                    break;
                case 4:
                    for ($i = 0; $i < $stride; $i++) {
                        $a = $i >= $bpp ? $cur[$i - $bpp] : 0;
                        $b = $prev[$i];
                        $c = $i >= $bpp ? $prev[$i - $bpp] : 0;
                        $pp = $a + $b - $c;
                        $pa = abs($pp - $a);
                        $pb = abs($pp - $b);
                        $pc = abs($pp - $c);
                        $pr = ($pa <= $pb && $pa <= $pc) ? $a : (($pb <= $pc) ? $b : $c);
                        $cur[$i] = ($cur[$i] + $pr) & 255;
                    }
                    break;
            }
            $out[] = pack('C*', ...$cur);
            $prev = $cur;
        }
        return implode('', $out);
    }

    // ------------------------------------------------------------------ penulisan

    private function streamObject(int $num, string $extraDict, string $data, bool $alreadyEncoded = false): string
    {
        $dict = trim($extraDict . ' /Length ' . strlen($data));
        return "{$num} 0 obj\n<< {$dict} >>\nstream\n{$data}\nendstream\nendobj\n";
    }

    private function num(float $v): string
    {
        $s = rtrim(rtrim(number_format($v, 4, '.', ''), '0'), '.');
        return $s === '' || $s === '-0' ? '0' : $s;
    }

    private function ser(array $n): string
    {
        switch ($n['k'] ?? 'raw') {
            case 'ref':
                return $n['n'] . ' ' . ($n['g'] ?? 0) . ' R';
            case 'arr':
                return '[' . implode(' ', array_map(fn(array $x): string => $this->ser($x), $n['v'])) . ']';
            case 'dict':
                $s = '<<';
                foreach ($n['v'] as $k => $v) {
                    $s .= ' /' . $k . ' ' . $this->ser($v);
                }
                return $s . ' >>';
            default:
                return (string) $n['v'];
        }
    }

    // ------------------------------------------------------------------ parser objek PDF

    private function skipWs(string $s, int &$p): void
    {
        $len = strlen($s);
        while ($p < $len) {
            $c = $s[$p];
            if ($c === '%') {
                while ($p < $len && $s[$p] !== "\n" && $s[$p] !== "\r") {
                    $p++;
                }
            } elseif ($c === ' ' || $c === "\n" || $c === "\r" || $c === "\t" || $c === "\f" || $c === "\0") {
                $p++;
            } else {
                break;
            }
        }
    }

    private function parse(string $s, int &$p): array
    {
        $this->skipWs($s, $p);
        $len = strlen($s);
        if ($p >= $len) {
            throw new RuntimeException('Akhir data PDF tak terduga.');
        }
        $c = $s[$p];

        if ($c === '<' && ($s[$p + 1] ?? '') === '<') {
            $p += 2;
            $dict = [];
            while (true) {
                $this->skipWs($s, $p);
                if ($p >= $len) {
                    throw new RuntimeException('Dictionary PDF tidak ditutup.');
                }
                if ($s[$p] === '>' && ($s[$p + 1] ?? '') === '>') {
                    $p += 2;
                    break;
                }
                $key = $this->parse($s, $p);
                if (($key['k'] ?? '') !== 'raw' || !str_starts_with((string) $key['v'], '/')) {
                    throw new RuntimeException('Kunci dictionary PDF tidak valid.');
                }
                $dict[substr((string) $key['v'], 1)] = $this->parse($s, $p);
            }
            return ['k' => 'dict', 'v' => $dict];
        }
        if ($c === '<') {
            $end = strpos($s, '>', $p);
            if ($end === false) {
                throw new RuntimeException('String heksadesimal PDF tidak ditutup.');
            }
            $tok = substr($s, $p, $end - $p + 1);
            $p = $end + 1;
            return ['k' => 'raw', 'v' => $tok];
        }
        if ($c === '[') {
            $p++;
            $arr = [];
            while (true) {
                $this->skipWs($s, $p);
                if ($p >= $len) {
                    throw new RuntimeException('Array PDF tidak ditutup.');
                }
                if ($s[$p] === ']') {
                    $p++;
                    break;
                }
                $arr[] = $this->parse($s, $p);
            }
            return ['k' => 'arr', 'v' => $arr];
        }
        if ($c === '(') {
            $start = $p;
            $depth = 0;
            while ($p < $len) {
                $ch = $s[$p];
                if ($ch === '\\') {
                    $p += 2;
                    continue;
                }
                if ($ch === '(') {
                    $depth++;
                } elseif ($ch === ')') {
                    $depth--;
                    if ($depth === 0) {
                        $p++;
                        break;
                    }
                }
                $p++;
            }
            return ['k' => 'raw', 'v' => substr($s, $start, $p - $start)];
        }
        if ($c === '/') {
            $start = $p;
            $p++;
            $p += strcspn($s, "\0\t\n\f\r ()<>[]{}/%", $p);
            return ['k' => 'raw', 'v' => substr($s, $start, $p - $start)];
        }

        // Angka / referensi / kata kunci
        if (preg_match('/\G(\d+)\s+(\d+)\s+R(?![A-Za-z0-9])/', $s, $m, 0, $p)) {
            $p += strlen($m[0]);
            return ['k' => 'ref', 'n' => (int) $m[1], 'g' => (int) $m[2]];
        }
        $start = $p;
        $n = strcspn($s, "\0\t\n\f\r ()<>[]{}/%", $p);
        if ($n === 0) {
            // karakter delimiter tak terduga (mis. ']' atau '>'): hindari loop tak berujung
            throw new RuntimeException('Token PDF tidak valid.');
        }
        $p += $n;
        return ['k' => 'raw', 'v' => substr($s, $start, $n)];
    }
}
