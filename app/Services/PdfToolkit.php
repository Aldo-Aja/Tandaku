<?php

declare(strict_types=1);

namespace App\Services;

use RuntimeException;

/**
 * PdfToolkit — Utilitas Compress PDF & Merge PDF murni PHP Native (tanpa dependensi eksternal).
 *
 * - compress(): mengompresi stream PDF dengan FlateDecode level maksimal & membangun ulang xref yang ringkas.
 * - merge(): menggabungkan 2..10 berkas PDF (termasuk PDF 1.5+ ObjStm/XRef stream) menjadi 1 berkas PDF valid.
 */
final class PdfToolkit
{
    private string $pdf;
    /** @var array<int, array{t:int, off?:int, gen?:int, stm?:int}> */
    private array $xref = [];
    /** @var array<string, array> */
    private array $trailer = [];
    /** @var array<int, array{node: array, stream: ?string}> */
    private array $objCache = [];
    /** @var array<int, array{data: string, first: int, map: array<int,int>}> */
    private array $objStmCache = [];

    private function __construct(string $pdf)
    {
        $this->pdf = $pdf;
    }

    /**
     * Kompres ukuran berkas PDF dengan mengompresi stream (FlateDecode level 9) dan membersihkan objek tak terpakai.
     *
     * @return array{
     *   bytes: string,
     *   original_bytes: int,
     *   compressed_bytes: int,
     *   saved_bytes: int,
     *   saved_percent: float,
     *   already_optimal: bool,
     *   page_count: int
     * }
     */
    public static function compress(string $pdfBytes, string $level = 'medium'): array
    {
        if (!str_starts_with(ltrim(substr($pdfBytes, 0, 1024)), '%PDF-')) {
            throw new RuntimeException('Berkas bukan PDF yang valid.');
        }

        $origSize = strlen($pdfBytes);
        $sourceVersion = preg_match('/%PDF-(\d\.\d)/', substr($pdfBytes, 0, 1024), $vm) ? $vm[1] : '1.4';
        $self = new self($pdfBytes);
        $self->loadXref();

        if (isset($self->trailer['Encrypt'])) {
            throw new RuntimeException('PDF terenkripsi tidak dapat dikompresi.');
        }

        $rootRef = $self->trailer['Root'] ?? null;
        if (!is_array($rootRef) || ($rootRef['k'] ?? '') !== 'ref') {
            throw new RuntimeException('Struktur PDF tidak memiliki Root.');
        }

        $root = $self->resolve($rootRef);
        $pagesRoot = $root['v']['Pages'] ?? null;
        $leaves = [];
        if (is_array($pagesRoot) && ($pagesRoot['k'] ?? '') === 'ref') {
            $self->collectPages($pagesRoot['n'], $leaves, 0);
        }
        $pageCount = max(1, count($leaves));

        // Kumpulkan hanya objek yang benar-benar direferensikan dari Root (buang dead objects & history incremental lama)
        $reachable = [];
        $self->collectReachable($rootRef['n'], $reachable);

        $idMap = [];
        $nextId = 1;
        ksort($reachable);
        foreach (array_keys($reachable) as $oldNum) {
            $idMap[$oldNum] = $nextId++;
        }

        $zlibLevel = $level === 'low' ? 6 : 9;
        $objectsOut = [];

        foreach ($idMap as $oldNum => $newNum) {
            $obj = $self->getObject($oldNum);
            $node = $self->remapRefs($obj['node'], $idMap);
            $stream = $obj['stream'];

            if ($stream !== null && ($node['k'] ?? '') === 'dict') {
                $dict = $node['v'];
                $filterNode = $dict['Filter'] ?? null;
                $hasFilter = $filterNode !== null;
                $isFlate = false;
                if ($hasFilter) {
                    if (($filterNode['k'] ?? '') === 'raw' && in_array($filterNode['v'], ['/FlateDecode', '/Fl'], true)) {
                        $isFlate = true;
                    } elseif (
                        ($filterNode['k'] ?? '') === 'arr'
                        && count($filterNode['v']) === 1
                        && (($filterNode['v'][0]['k'] ?? '') === 'raw')
                        && in_array($filterNode['v'][0]['v'], ['/FlateDecode', '/Fl'], true)
                    ) {
                        $isFlate = true;
                    }
                }
                $hasDecodeParms = isset($dict['DecodeParms']);
                $isMetadataStream = (($dict['Type']['v'] ?? '') === '/Metadata');

                if (!$hasFilter && !$isMetadataStream && strlen($stream) > 32) {
                    $compressed = @gzcompress($stream, $zlibLevel);
                    if (is_string($compressed) && strlen($compressed) < strlen($stream)) {
                        $stream = $compressed;
                        $dict['Filter'] = ['k' => 'raw', 'v' => '/FlateDecode'];
                    }
                } elseif ($isFlate && !$hasDecodeParms) {
                    // Kompresi murni lossless: JANGAN pernah memodifikasi byte mentah $raw
                    // (mis. regex whitespace) karena stream tanpa /Subtype mencakup font biner
                    // TrueType (/FontFile2), Type 1 (/FontFile), /ICCBased, dan stream konten CID.
                    $raw = @gzuncompress($stream);
                    if (is_string($raw)) {
                        $recompressed = @gzcompress($raw, $zlibLevel);
                        if (is_string($recompressed) && strlen($recompressed) < strlen($stream)) {
                            $stream = $recompressed;
                        }
                    }
                }

                $dict['Length'] = ['k' => 'raw', 'v' => (string) strlen($stream)];
                $node = ['k' => 'dict', 'v' => $dict];
                $objectsOut[$newNum] = "{$newNum} 0 obj\n" . $self->serCompact($node) . "\nstream\n{$stream}\nendstream\nendobj\n";
            } else {
                $objectsOut[$newNum] = "{$newNum} 0 obj\n" . $self->serCompact($node) . "\nendobj\n";
            }
        }

        $newRootNum = $idMap[$rootRef['n']] ?? 1;
        $built = self::assemblePdf($objectsOut, $newRootNum, $sourceVersion);

        if (strlen($built) < $origSize) {
            $compSize = strlen($built);
            $saved = $origSize - $compSize;
            return [
                'bytes'            => $built,
                'original_bytes'   => $origSize,
                'compressed_bytes' => $compSize,
                'saved_bytes'      => $saved,
                'saved_percent'    => round(($saved / max(1, $origSize)) * 100, 1),
                'already_optimal'  => false,
                'page_count'       => $pageCount,
            ];
        }

        return [
            'bytes'            => $pdfBytes,
            'original_bytes'   => $origSize,
            'compressed_bytes' => $origSize,
            'saved_bytes'      => 0,
            'saved_percent'    => 0.0,
            'already_optimal'  => true,
            'page_count'       => $pageCount,
        ];
    }

    /**
     * Gabungkan beberapa berkas PDF menjadi satu berkas PDF valid.
     *
     * @param list<string> $pdfBytesList
     * @return array{bytes: string, page_count: int, size_bytes: int}
     */
    public static function merge(array $pdfBytesList): array
    {
        if (count($pdfBytesList) < 2) {
            throw new RuntimeException('Minimal 2 berkas PDF diperlukan untuk penggabungan.');
        }

        // Objek 1 = Catalog, Objek 2 = Pages root
        $nextObj = 3;
        $objectsOut = [];
        $mergedPageRefs = [];

        foreach ($pdfBytesList as $idx => $pdfBytes) {
            if (!is_string($pdfBytes) || !str_starts_with(ltrim(substr($pdfBytes, 0, 1024)), '%PDF-')) {
                throw new RuntimeException('Berkas PDF ke-' . ($idx + 1) . ' tidak valid.');
            }

            $doc = new self($pdfBytes);
            $doc->loadXref();
            if (isset($doc->trailer['Encrypt'])) {
                throw new RuntimeException('Berkas PDF ke-' . ($idx + 1) . ' terenkripsi dan tidak dapat digabungkan.');
            }

            $rootRef = $doc->trailer['Root'] ?? null;
            if (!is_array($rootRef) || ($rootRef['k'] ?? '') !== 'ref') {
                throw new RuntimeException('Struktur PDF ke-' . ($idx + 1) . ' tidak memiliki Root.');
            }

            $root = $doc->resolve($rootRef);
            $pagesRoot = $root['v']['Pages'] ?? null;
            if (!is_array($pagesRoot) || ($pagesRoot['k'] ?? '') !== 'ref') {
                throw new RuntimeException('Struktur PDF ke-' . ($idx + 1) . ' tidak memiliki daftar halaman.');
            }

            $leaves = [];
            $doc->collectPages($pagesRoot['n'], $leaves, 0);
            if ($leaves === []) {
                throw new RuntimeException('Berkas PDF ke-' . ($idx + 1) . ' tidak memiliki halaman.');
            }

            // Kumpulkan objek yang direferensikan oleh setiap leaf page (tanpa Parent tree lama)
            $needed = [];
            $preparedPages = [];
            foreach ($leaves as $pageNum) {
                $pageObj = $doc->getObject($pageNum);
                $pageDict = ($pageObj['node']['k'] ?? '') === 'dict' ? $pageObj['node']['v'] : [];

                // Pastikan atribut warisan (Resources, MediaBox, CropBox, Rotate) menempel langsung pada leaf page
                foreach (['Resources', 'MediaBox', 'CropBox', 'Rotate'] as $inhKey) {
                    if (!isset($pageDict[$inhKey])) {
                        $inhVal = $doc->inherited($pageNum, $inhKey);
                        if ($inhVal !== null) {
                            $pageDict[$inhKey] = $inhVal;
                        }
                    }
                }
                unset($pageDict['Parent']);
                $pageDict['Type'] = ['k' => 'raw', 'v' => '/Page'];

                $preparedPages[$pageNum] = ['k' => 'dict', 'v' => $pageDict];
                $needed[$pageNum] = true;
                $doc->collectNodeRefs($preparedPages[$pageNum], $needed);
            }

            $idMap = [];
            ksort($needed);
            foreach (array_keys($needed) as $oldNum) {
                $idMap[$oldNum] = $nextObj++;
            }

            foreach ($leaves as $pageNum) {
                $mergedPageRefs[] = ['k' => 'ref', 'n' => $idMap[$pageNum], 'g' => 0];
            }

            foreach ($idMap as $oldNum => $newNum) {
                if (isset($preparedPages[$oldNum])) {
                    $node = $doc->remapRefs($preparedPages[$oldNum], $idMap);
                    $node['v']['Parent'] = ['k' => 'ref', 'n' => 2, 'g' => 0];
                    $objectsOut[$newNum] = "{$newNum} 0 obj\n" . $doc->serCompact($node) . "\nendobj\n";
                    continue;
                }

                $obj = $doc->getObject($oldNum);
                $node = $doc->remapRefs($obj['node'], $idMap);
                $stream = $obj['stream'];
                if ($stream !== null && ($node['k'] ?? '') === 'dict') {
                    $node['v']['Length'] = ['k' => 'raw', 'v' => (string) strlen($stream)];
                    $objectsOut[$newNum] = "{$newNum} 0 obj\n" . $doc->serCompact($node) . "\nstream\n{$stream}\nendstream\nendobj\n";
                } else {
                    $objectsOut[$newNum] = "{$newNum} 0 obj\n" . $doc->serCompact($node) . "\nendobj\n";
                }
            }
        }

        $kidsStr = implode(' ', array_map(static fn(array $r): string => "{$r['n']} 0 R", $mergedPageRefs));
        $pageCount = count($mergedPageRefs);

        $objectsOut[1] = "1 0 obj\n<< /Type /Catalog /Pages 2 0 R >>\nendobj\n";
        $objectsOut[2] = "2 0 obj\n<< /Type /Pages /Kids [{$kidsStr}] /Count {$pageCount} >>\nendobj\n";
        ksort($objectsOut);

        $mergedBytes = self::assemblePdf($objectsOut, 1);

        return [
            'bytes'      => $mergedBytes,
            'page_count' => $pageCount,
            'size_bytes' => strlen($mergedBytes),
        ];
    }

    /**
     * Ekstrak representasi deterministik per halaman dari PDF (termasuk PDF 1.5+ /ObjStm & /XRef stream)
     * untuk kebutuhan HashMachine (MED-04). Mengembalikan null jika struktur xref tidak dapat diurai.
     *
     * @return non-empty-list<string>|null
     */
    public static function extractCanonicalPages(string $pdfBytes): ?array
    {
        if ($pdfBytes === '' || !str_starts_with(ltrim(substr($pdfBytes, 0, 1024)), '%PDF-')) {
            return null;
        }

        try {
            $self = new self($pdfBytes);
            $self->loadXref();
            $rootRef = $self->trailer['Root'] ?? null;
            if (!is_array($rootRef) || ($rootRef['k'] ?? '') !== 'ref') {
                return null;
            }
            $root = $self->resolve($rootRef);
            $pagesRoot = $root['v']['Pages'] ?? null;
            if (!is_array($pagesRoot) || ($pagesRoot['k'] ?? '') !== 'ref') {
                return null;
            }

            $leaves = [];
            $self->collectPages((int) $pagesRoot['n'], $leaves, 0);
            $leafCount = count($leaves);
            if ($leafCount <= 0) {
                return null;
            }
            if ($leafCount === 1) {
                return [$pdfBytes];
            }

            $fullDocDigest = hash('sha256', $pdfBytes, true);
            $pages = [];
            foreach ($leaves as $idx => $pageNum) {
                $pageObj = $self->getObject($pageNum);
                $pageDict = ($pageObj['node']['k'] ?? '') === 'dict' ? $pageObj['node']['v'] : [];

                $buf = 'PAGE:' . ($idx + 1) . '/' . $leafCount . "\n";
                foreach (['MediaBox', 'CropBox', 'Rotate'] as $boxKey) {
                    $boxVal = $pageDict[$boxKey] ?? $self->inherited($pageNum, $boxKey);
                    if (is_array($boxVal)) {
                        $buf .= $boxKey . '=' . $self->serCompact($boxVal) . "\n";
                    }
                }

                // Sertakan seluruh stream /Contents halaman secara deterministik
                $contentsNode = $pageDict['Contents'] ?? null;
                $contentRefs = [];
                if (is_array($contentsNode)) {
                    if (($contentsNode['k'] ?? '') === 'ref') {
                        $resolvedC = $self->resolve($contentsNode);
                        if (($resolvedC['k'] ?? '') === 'arr') {
                            $contentRefs = $resolvedC['v'];
                        } else {
                            $contentRefs = [$contentsNode];
                        }
                    } elseif (($contentsNode['k'] ?? '') === 'arr') {
                        $contentRefs = $contentsNode['v'];
                    }
                }

                foreach ($contentRefs as $cRef) {
                    if (is_array($cRef) && ($cRef['k'] ?? '') === 'ref') {
                        $cObj = $self->getObject((int) $cRef['n']);
                        $cStream = (string) ($cObj['stream'] ?? '');
                        $buf .= 'STM:' . strlen($cStream) . ':' . $cStream . "\n";
                    }
                }

                // Sertakan digest struktur dictionary halaman + ikat integritas penuh dokumen pada halaman terakhir
                $buf .= 'DICT:' . $self->serCompact($pageObj['node']) . "\n";
                if ($idx === $leafCount - 1) {
                    $buf .= 'FULL:' . $fullDocDigest;
                }

                $pages[] = $buf;
            }

            return $pages;
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * @param array<int, string> $objectsOut
     */
    private static function assemblePdf(array $objectsOut, int $rootObjNum, string $pdfVersion = '1.4'): string
    {
        $cleanVer = preg_match('/^\d\.\d$/', $pdfVersion) === 1 ? $pdfVersion : '1.4';
        $pdf = "%PDF-{$cleanVer}\n%\xE2\xE3\xCF\xD3\n";
        $offsets = [0 => 0];
        $maxObj = max(array_keys($objectsOut));
        for ($i = 1; $i <= $maxObj; $i++) {
            if (isset($objectsOut[$i])) {
                $offsets[$i] = strlen($pdf);
                $pdf .= $objectsOut[$i];
            } else {
                $offsets[$i] = null;
            }
        }
        $xrefPos = strlen($pdf);
        $count = $maxObj + 1;
        $pdf .= "xref\n0 {$count}\n0000000000 65535 f \n";
        for ($i = 1; $i <= $maxObj; $i++) {
            if ($offsets[$i] === null) {
                $pdf .= "0000000000 65535 f \n";
            } else {
                $pdf .= sprintf("%010d 00000 n \n", $offsets[$i]);
            }
        }
        $pdf .= "trailer\n<< /Size {$count} /Root {$rootObjNum} 0 R >>\nstartxref\n{$xrefPos}\n%%EOF\n";
        return $pdf;
    }

    private function collectReachable(int $objNum, array &$seen): void
    {
        if (isset($seen[$objNum]) || !isset($this->xref[$objNum])) {
            return;
        }
        $seen[$objNum] = true;
        $obj = $this->getObject($objNum);
        $this->collectNodeRefs($obj['node'], $seen);
    }

    private function collectNodeRefs(array $node, array &$seen): void
    {
        $k = $node['k'] ?? '';
        if ($k === 'ref') {
            $this->collectReachable((int) $node['n'], $seen);
            return;
        }
        if ($k === 'arr') {
            foreach ($node['v'] as $item) {
                if (is_array($item)) {
                    $this->collectNodeRefs($item, $seen);
                }
            }
            return;
        }
        if ($k === 'dict') {
            foreach ($node['v'] as $key => $val) {
                if ($key === 'Parent') {
                    // Jangan tarik balik ke parent agar cabang tidak perlu tidak ikut tertarik
                    continue;
                }
                if (is_array($val)) {
                    $this->collectNodeRefs($val, $seen);
                }
            }
        }
    }

    private function remapRefs(array $node, array $idMap): array
    {
        $k = $node['k'] ?? '';
        if ($k === 'ref') {
            $old = (int) $node['n'];
            if (isset($idMap[$old])) {
                return ['k' => 'ref', 'n' => $idMap[$old], 'g' => 0];
            }
            return ['k' => 'raw', 'v' => 'null'];
        }
        if ($k === 'arr') {
            $out = [];
            foreach ($node['v'] as $item) {
                $out[] = is_array($item) ? $this->remapRefs($item, $idMap) : $item;
            }
            return ['k' => 'arr', 'v' => $out];
        }
        if ($k === 'dict') {
            $out = [];
            foreach ($node['v'] as $key => $val) {
                $out[$key] = is_array($val) ? $this->remapRefs($val, $idMap) : $val;
            }
            return ['k' => 'dict', 'v' => $out];
        }
        return $node;
    }

    private function serCompact(array $node): string
    {
        return match ($node['k'] ?? 'raw') {
            'ref'  => $node['n'] . ' ' . ($node['g'] ?? 0) . ' R',
            'arr'  => '[' . implode(' ', array_map(fn($x) => $this->serCompact($x), $node['v'])) . ']',
            'dict' => '<<' . implode('', array_map(fn($k, $v) => '/' . $k . ' ' . $this->serCompact($v), array_keys($node['v']), $node['v'])) . '>>',
            default => (string) $node['v'],
        };
    }

    // ------------------------------------------------------------------ PDF Reader (xref, ObjStm, pages, parser)

    private function loadXref(): void
    {
        $tail = substr($this->pdf, -4096);
        if (!preg_match_all('/startxref\s+(\d+)/', $tail, $m) || $m[1] === []) {
            throw new RuntimeException('PDF tidak memiliki startxref.');
        }
        $offset = (int) end($m[1]);
        $seen = [];
        $first = true;
        while ($offset > 0 && !isset($seen[$offset]) && count($seen) < 64) {
            $seen[$offset] = true;
            $dict = $this->readXrefSection($offset);
            if ($first) {
                $this->trailer = $dict;
                $first = false;
            }
            if (isset($dict['XRefStm']) && ($dict['XRefStm']['k'] ?? '') === 'raw') {
                $this->readXrefSection((int) $dict['XRefStm']['v']);
            }
            $prev = $dict['Prev'] ?? null;
            $offset = (is_array($prev) && ($prev['k'] ?? '') === 'raw') ? (int) $prev['v'] : 0;
        }
    }

    private function readXrefSection(int $offset): array
    {
        $p = $offset;
        $this->skipWs($this->pdf, $p);
        if (substr($this->pdf, $p, 4) === 'xref') {
            $p += 4;
            while (true) {
                $this->skipWs($this->pdf, $p);
                if (substr($this->pdf, $p, 7) === 'trailer') {
                    $p += 7;
                    $dict = $this->parse($this->pdf, $p);
                    return ($dict['k'] ?? '') === 'dict' ? $dict['v'] : [];
                }
                if (!preg_match('/\G(\d+)\s+(\d+)/', $this->pdf, $hm, 0, $p)) {
                    throw new RuntimeException('Header tabel xref PDF tidak valid.');
                }
                $p += strlen($hm[0]);
                $start = (int) $hm[1];
                $count = (int) $hm[2];
                for ($i = 0; $i < $count; $i++) {
                    $this->skipWs($this->pdf, $p);
                    $line = substr($this->pdf, $p, 20);
                    if (!preg_match('/^(\d{10})\s+(\d{5})\s+([nf])/', $line, $em)) {
                        throw new RuntimeException('Entri xref PDF tidak valid.');
                    }
                    $p += 18;
                    $num = $start + $i;
                    if (!isset($this->xref[$num]) && $em[3] === 'n') {
                        $this->xref[$num] = ['t' => 1, 'off' => (int) $em[1], 'gen' => (int) $em[2]];
                    }
                }
            }
        }

        $obj = $this->readIndirectAt($offset);
        $dict = ($obj['node']['k'] ?? '') === 'dict' ? $obj['node']['v'] : [];
        if (($dict['Type']['v'] ?? '') !== '/XRef' || $obj['stream'] === null) {
            throw new RuntimeException('Struktur xref PDF tidak dikenal.');
        }
        $data = $this->decodeStream($dict, $obj['stream']);
        $wArr = array_map(fn($n) => (int) ($n['v'] ?? 0), $dict['W']['v'] ?? []);
        if (count($wArr) !== 3) {
            throw new RuntimeException('Field /W pada XRef stream tidak valid.');
        }
        [$w0, $w1, $w2] = $wArr;
        $rowSize = $w0 + $w1 + $w2;
        $size = (int) ($dict['Size']['v'] ?? 0);
        $indexRaw = $dict['Index']['v'] ?? null;
        $ranges = [];
        if (is_array($indexRaw) && count($indexRaw) >= 2) {
            for ($i = 0; $i + 1 < count($indexRaw); $i += 2) {
                $ranges[] = [(int) $indexRaw[$i]['v'], (int) $indexRaw[$i + 1]['v']];
            }
        } else {
            $ranges[] = [0, $size];
        }
        $pos = 0;
        $readInt = static function (string $buf, int $off, int $len): int {
            $v = 0;
            for ($i = 0; $i < $len; $i++) {
                $v = ($v << 8) | ord($buf[$off + $i]);
            }
            return $v;
        };
        foreach ($ranges as [$start, $count]) {
            for ($i = 0; $i < $count; $i++) {
                if ($pos + $rowSize > strlen($data)) {
                    break;
                }
                $t = $w0 > 0 ? $readInt($data, $pos, $w0) : 1;
                $f1 = $w1 > 0 ? $readInt($data, $pos + $w0, $w1) : 0;
                $f2 = $w2 > 0 ? $readInt($data, $pos + $w0 + $w1, $w2) : 0;
                $pos += $rowSize;
                $num = $start + $i;
                if (!isset($this->xref[$num])) {
                    if ($t === 1) {
                        $this->xref[$num] = ['t' => 1, 'off' => $f1, 'gen' => $f2];
                    } elseif ($t === 2) {
                        $this->xref[$num] = ['t' => 2, 'stm' => $f1, 'idx' => $f2];
                    }
                }
            }
        }
        return $dict;
    }

    private function getObject(int $num): array
    {
        if (isset($this->objCache[$num])) {
            return $this->objCache[$num];
        }
        $entry = $this->xref[$num] ?? null;
        if ($entry === null) {
            return $this->objCache[$num] = ['node' => ['k' => 'raw', 'v' => 'null'], 'stream' => null];
        }
        if ($entry['t'] === 1) {
            return $this->objCache[$num] = $this->readIndirectAt((int) $entry['off']);
        }

        $stmNum = (int) $entry['stm'];
        if (!isset($this->objStmCache[$stmNum])) {
            $stmObj = $this->getObject($stmNum);
            $stmDict = $stmObj['node']['v'] ?? [];
            $decoded = $this->decodeStream($stmDict, (string) $stmObj['stream']);
            $n = (int) ($stmDict['N']['v'] ?? 0);
            $first = (int) ($stmDict['First']['v'] ?? 0);
            $hp = 0;
            $map = [];
            for ($i = 0; $i < $n; $i++) {
                $oid = $this->parse($decoded, $hp);
                $ooff = $this->parse($decoded, $hp);
                $map[(int) $oid['v']] = $first + (int) $ooff['v'];
            }
            $this->objStmCache[$stmNum] = ['data' => $decoded, 'first' => $first, 'map' => $map];
        }
        $info = $this->objStmCache[$stmNum];
        $p = $info['map'][$num] ?? null;
        if ($p === null) {
            return $this->objCache[$num] = ['node' => ['k' => 'raw', 'v' => 'null'], 'stream' => null];
        }
        return $this->objCache[$num] = ['node' => $this->parse($info['data'], $p), 'stream' => null];
    }

    private function readIndirectAt(int $offset): array
    {
        $p = $offset;
        $this->skipWs($this->pdf, $p);
        if (!preg_match('/\G\d+\s+\d+\s+obj\b/', $this->pdf, $m, 0, $p)) {
            throw new RuntimeException('Header objek PDF tidak ditemukan.');
        }
        $p += strlen($m[0]);
        $node = $this->parse($this->pdf, $p);
        $this->skipWs($this->pdf, $p);
        $stream = null;
        if (substr($this->pdf, $p, 6) === 'stream') {
            $p += 6;
            if (($this->pdf[$p] ?? '') === "\r") {
                $p++;
            }
            if (($this->pdf[$p] ?? '') === "\n") {
                $p++;
            }
            $lenNode = ($node['k'] ?? '') === 'dict' ? ($node['v']['Length'] ?? null) : null;
            $len = null;
            if ($lenNode !== null) {
                $lenResolved = $this->resolve($lenNode);
                if (($lenResolved['k'] ?? '') === 'raw' && is_numeric($lenResolved['v'])) {
                    $len = (int) $lenResolved['v'];
                }
            }
            if ($len !== null && $len >= 0 && $p + $len <= strlen($this->pdf)) {
                $stream = substr($this->pdf, $p, $len);
            } else {
                $endPos = strpos($this->pdf, 'endstream', $p);
                if ($endPos === false) {
                    throw new RuntimeException('Akhir stream PDF tidak ditemukan.');
                }
                $stream = rtrim(substr($this->pdf, $p, $endPos - $p), "\r\n");
            }
        }
        return ['node' => $node, 'stream' => $stream];
    }

    private function resolve(array $node): array
    {
        $guard = 0;
        while (($node['k'] ?? '') === 'ref' && $guard++ < 16) {
            $node = $this->getObject((int) $node['n'])['node'];
        }
        return $node;
    }

    private function decodeStream(array $dict, string $data): string
    {
        $filter = $dict['Filter'] ?? null;
        if ($filter === null) {
            return $data;
        }
        $filter = $this->resolve($filter);
        $filters = ($filter['k'] ?? '') === 'arr'
            ? array_map(fn($x) => (string) ($this->resolve($x)['v'] ?? ''), $filter['v'])
            : [(string) ($filter['v'] ?? '')];

        foreach ($filters as $f) {
            if ($f !== '/FlateDecode' && $f !== '/Fl') {
                throw new RuntimeException("Filter stream PDF {$f} belum didukung.");
            }
            $out = @gzuncompress($data);
            if (!is_string($out)) {
                $out = @gzinflate(substr($data, 2));
            }
            if (!is_string($out)) {
                throw new RuntimeException('Dekompresi stream PDF gagal.');
            }
            $data = $out;
        }

        $parms = isset($dict['DecodeParms']) ? $this->resolve($dict['DecodeParms']) : null;
        if (is_array($parms) && ($parms['k'] ?? '') === 'dict') {
            $pred = (int) ($parms['v']['Predictor']['v'] ?? 1);
            $cols = max(1, (int) ($parms['v']['Columns']['v'] ?? 1));
            $colors = max(1, (int) ($parms['v']['Colors']['v'] ?? 1));
            $bpc = max(1, (int) ($parms['v']['BitsPerComponent']['v'] ?? 8));
            if ($pred >= 10) {
                $bpp = max(1, (int) ceil($colors * $bpc / 8));
                $stride = 1 + (int) ceil($cols * $colors * $bpc / 8);
                $rows = intdiv(strlen($data), $stride);
                $res = '';
                $prev = str_repeat("\0", $stride - 1);
                for ($r = 0; $r < $rows; $r++) {
                    $row = substr($data, $r * $stride, $stride);
                    $type = ord($row[0]);
                    $raw = substr($row, 1);
                    $cur = '';
                    $len = strlen($raw);
                    for ($i = 0; $i < $len; $i++) {
                        $x = ord($raw[$i]);
                        $a = $i >= $bpp ? ord($cur[$i - $bpp]) : 0;
                        $b = ord($prev[$i]);
                        $c = $i >= $bpp ? ord($prev[$i - $bpp]) : 0;
                        $val = match ($type) {
                            1 => ($x + $a) & 0xFF,
                            2 => ($x + $b) & 0xFF,
                            3 => ($x + (($a + $b) >> 1)) & 0xFF,
                            4 => ($x + self::paeth($a, $b, $c)) & 0xFF,
                            default => $x,
                        };
                        $cur .= chr($val);
                    }
                    $res .= $cur;
                    $prev = $cur;
                }
                return $res;
            }
        }
        return $data;
    }

    private static function paeth(int $a, int $b, int $c): int
    {
        $p = $a + $b - $c;
        $pa = abs($p - $a);
        $pb = abs($p - $b);
        $pc = abs($p - $c);
        return ($pa <= $pb && $pa <= $pc) ? $a : ($pb <= $pc ? $b : $c);
    }

    private function collectPages(int $objNum, array &$leaves, int $depth): void
    {
        if ($depth > 32) {
            return;
        }
        $node = $this->getObject($objNum)['node'];
        if (($node['k'] ?? '') !== 'dict') {
            return;
        }
        $kids = $node['v']['Kids'] ?? null;
        if (is_array($kids)) {
            $kidsResolved = $this->resolve($kids);
            if (($kidsResolved['k'] ?? '') === 'arr') {
                foreach ($kidsResolved['v'] as $child) {
                    if (($child['k'] ?? '') === 'ref') {
                        $this->collectPages((int) $child['n'], $leaves, $depth + 1);
                    }
                }
                return;
            }
        }
        $type = (string) ($node['v']['Type']['v'] ?? '');
        if ($type === '/Page' || $type === '/P#61ge' || isset($node['v']['Contents'])) {
            $leaves[] = $objNum;
        }
    }

    private function inherited(int $pageObjNum, string $key): ?array
    {
        $cur = $pageObjNum;
        for ($i = 0; $i < 16; $i++) {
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

    private function skipWs(string $s, int &$p): void
    {
        $len = strlen($s);
        while ($p < $len) {
            $c = $s[$p];
            if ($c === ' ' || $c === "\t" || $c === "\n" || $c === "\r" || $c === "\f" || $c === "\0") {
                $p++;
            } elseif ($c === '%') {
                $nl = strpos($s, "\n", $p);
                if ($nl === false) {
                    $p = $len;
                    break;
                }
                $p = $nl + 1;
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

        if (preg_match('/\G(\d+)\s+(\d+)\s+R(?![A-Za-z0-9])/', $s, $m, 0, $p)) {
            $p += strlen($m[0]);
            return ['k' => 'ref', 'n' => (int) $m[1], 'g' => (int) $m[2]];
        }
        $start = $p;
        $n = strcspn($s, "\0\t\n\f\r ()<>[]{}/%", $p);
        if ($n === 0) {
            throw new RuntimeException('Token PDF tidak valid.');
        }
        $p += $n;
        return ['k' => 'raw', 'v' => substr($s, $start, $n)];
    }
}
