<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Env;
use RuntimeException;

/**
 * QrCodeService — Generator QR Code ISO/IEC 18004 (ECC Level H) murni PHP Native + zlib
 * dengan overlay Logo PNJ (public/assets/images/logopnj.png) di bagian tengah,
 * serta komposisi QR Code + Tanda Tangan Visual untuk mode `qr_and_signature`.
 */
final class QrCodeService
{
    // Tabel kapasitas Byte Mode untuk ECC Level H (versi 1..10)
    private const BYTE_CAPACITY_H = [
        1 => 7, 2 => 14, 3 => 24, 4 => 34, 5 => 44,
        6 => 58, 7 => 64, 8 => 84, 9 => 98, 10 => 119,
    ];

    // Total data codewords & struktur blok ECC Level H (versi 1..10): [totalDataCw, ecCwPerBlock, g1Blocks, g1DataCw, g2Blocks, g2DataCw]
    private const EC_TABLE_H = [
        1  => [9,   17, 1, 9,  0, 0],
        2  => [16,  28, 1, 16, 0, 0],
        3  => [26,  22, 2, 13, 0, 0],
        4  => [36,  16, 4, 9,  0, 0],
        5  => [46,  22, 2, 11, 2, 12],
        6  => [60,  28, 4, 15, 0, 0],
        7  => [66,  26, 4, 13, 1, 14],
        8  => [86,  26, 4, 14, 2, 15],
        9  => [100, 24, 4, 12, 4, 13],
        10 => [122, 28, 6, 15, 2, 16],
    ];

    // Posisi pusat Alignment Pattern per versi (2..10)
    private const ALIGN_POSITIONS = [
        1  => [],
        2  => [6, 18],
        3  => [6, 22],
        4  => [6, 26],
        5  => [6, 30],
        6  => [6, 34],
        7  => [6, 22, 38],
        8  => [6, 24, 42],
        9  => [6, 26, 46],
        10 => [6, 28, 50],
    ];

    public static function buildVerificationUrl(string $docCode, string $verificationCode = ''): string
    {
        $baseUrl = rtrim((string) Env::get('APP_URL', 'http://localhost:8000'), '/');
        $targetCode = $verificationCode !== '' ? $verificationCode : $docCode;
        return $baseUrl . '/verifikasi?tab=code&code=' . rawurlencode($targetCode);
    }

    /**
     * Hasilkan PNG RGBA QR Code (ECC Level H) dengan Logo PNJ di tengah.
     */
    public static function generateVerificationQrPng(string $docCode, string $verificationCode = '', int $sizePx = 320): string
    {
        $payload = self::buildVerificationUrl($docCode, $verificationCode);
        return self::generateQrWithLogoPng($payload, $sizePx);
    }

    /**
     * Hasilkan PNG RGBA QR Code dengan payload sembarang + Logo PNJ di tengah.
     */
    public static function generateQrWithLogoPng(string $text, int $sizePx = 320): string
    {
        $matrix = self::encodeMatrix($text);
        $n = count($matrix);
        $quiet = 2;
        $totalModules = $n + $quiet * 2;
        $scale = max(4, (int) floor($sizePx / $totalModules));
        $imgSize = $totalModules * $scale;

        // Buffer RGBA (putih solid)
        $rgba = str_repeat("\xFF\xFF\xFF\xFF", $imgSize * $imgSize);

        // Gambar modul QR (hitam #0F172A agar tajam & elegan)
        $dark = "\x0F\x17\x2A\xFF";
        for ($r = 0; $r < $n; $r++) {
            for ($c = 0; $c < $n; $c++) {
                if ($matrix[$r][$c] !== 1) {
                    continue;
                }
                $y0 = ($r + $quiet) * $scale;
                $x0 = ($c + $quiet) * $scale;
                for ($dy = 0; $dy < $scale; $dy++) {
                    $rowOff = (($y0 + $dy) * $imgSize + $x0) * 4;
                    for ($dx = 0; $dx < $scale; $dx++) {
                        $off = $rowOff + $dx * 4;
                        $rgba[$off]     = $dark[0];
                        $rgba[$off + 1] = $dark[1];
                        $rgba[$off + 2] = $dark[2];
                        $rgba[$off + 3] = $dark[3];
                    }
                }
            }
        }

        // Overlay Logo PNJ di tengah (~22% ukuran gambar, aman dalam batas ECC Level H 30%)
        $logoPath = dirname(__DIR__, 2) . '/public/assets/images/logopnj.png';
        if (is_file($logoPath) && is_readable($logoPath)) {
            $logoBin = file_get_contents($logoPath);
            if (is_string($logoBin)) {
                try {
                    $logoImg = self::decodePngToRgba($logoBin);
                    $boxSize = max(24, (int) round($imgSize * 0.24));
                    $pad = max(4, (int) round($boxSize * 0.12));
                    $logoTarget = max(16, $boxSize - $pad * 2);
                    $boxX = intdiv($imgSize - $boxSize, 2);
                    $boxY = intdiv($imgSize - $boxSize, 2);

                    // Kotak putih pembatas di tengah QR
                    for ($y = $boxY; $y < $boxY + $boxSize; $y++) {
                        for ($x = $boxX; $x < $boxX + $boxSize; $x++) {
                            $off = ($y * $imgSize + $x) * 4;
                            $rgba[$off]     = "\xFF";
                            $rgba[$off + 1] = "\xFF";
                            $rgba[$off + 2] = "\xFF";
                            $rgba[$off + 3] = "\xFF";
                        }
                    }

                    // Resize bilinear & alpha-composite logo PNJ ke tengah kotak putih
                    $lx0 = $boxX + $pad;
                    $ly0 = $boxY + $pad;
                    $srcW = $logoImg['w'];
                    $srcH = $logoImg['h'];
                    $srcData = $logoImg['rgba'];

                    for ($dy = 0; $dy < $logoTarget; $dy++) {
                        $sy = ($dy + 0.5) * $srcH / $logoTarget - 0.5;
                        $sy0 = max(0, min($srcH - 1, (int) floor($sy)));
                        $sy1 = max(0, min($srcH - 1, $sy0 + 1));
                        $fy = $sy - $sy0;
                        if ($fy < 0) {
                            $fy = 0.0;
                        }

                        for ($dx = 0; $dx < $logoTarget; $dx++) {
                            $sx = ($dx + 0.5) * $srcW / $logoTarget - 0.5;
                            $sx0 = max(0, min($srcW - 1, (int) floor($sx)));
                            $sx1 = max(0, min($srcW - 1, $sx0 + 1));
                            $fx = $sx - $sx0;
                            if ($fx < 0) {
                                $fx = 0.0;
                            }

                            $i00 = ($sy0 * $srcW + $sx0) * 4;
                            $i10 = ($sy0 * $srcW + $sx1) * 4;
                            $i01 = ($sy1 * $srcW + $sx0) * 4;
                            $i11 = ($sy1 * $srcW + $sx1) * 4;

                            $ch = [];
                            for ($c = 0; $c < 4; $c++) {
                                $v00 = ord($srcData[$i00 + $c]);
                                $v10 = ord($srcData[$i10 + $c]);
                                $v01 = ord($srcData[$i01 + $c]);
                                $v11 = ord($srcData[$i11 + $c]);
                                $top = $v00 + ($v10 - $v00) * $fx;
                                $bot = $v01 + ($v11 - $v01) * $fx;
                                $ch[$c] = (int) round($top + ($bot - $top) * $fy);
                            }

                            $alpha = $ch[3] / 255.0;
                            if ($alpha <= 0.01) {
                                continue;
                            }
                            $dstOff = (($ly0 + $dy) * $imgSize + ($lx0 + $dx)) * 4;
                            for ($c = 0; $c < 3; $c++) {
                                $bg = ord($rgba[$dstOff + $c]);
                                $blended = (int) round($ch[$c] * $alpha + $bg * (1.0 - $alpha));
                                $rgba[$dstOff + $c] = chr(max(0, min(255, $blended)));
                            }
                            $rgba[$dstOff + 3] = "\xFF";
                        }
                    }
                } catch (\Throwable) {
                    // Jika logo gagal didecode, tetap kembalikan QR Code bersih
                }
            }
        }

        return self::encodeRgbaToPng($rgba, $imgSize, $imgSize);
    }

    /**
     * Gabungkan PNG QR Code berlogo PNJ (kiri) + PNG Tanda Tangan Visual (kanan) menjadi satu PNG transparan.
     */
    public static function composeQrAndSignaturePng(string $qrPngBin, string $sigPngBin): string
    {
        $qr = self::decodePngToRgba($qrPngBin);
        $sig = self::decodePngToRgba($sigPngBin);

        $h = max(140, $qr['h']);
        $qrW = (int) round($qr['w'] * ($h / max(1, $qr['h'])));
        $gap = max(14, (int) round($h * 0.10));
        $sigTargetH = (int) round($h * 0.85);
        $sigW = max(80, (int) round($sig['w'] * ($sigTargetH / max(1, $sig['h']))));
        $sigYOff = intdiv($h - $sigTargetH, 2);

        $totalW = $qrW + $gap + $sigW;
        $canvas = str_repeat("\x00\x00\x00\x00", $totalW * $h);

        self::blitNearest($qr['rgba'], $qr['w'], $qr['h'], $canvas, $totalW, 0, 0, $qrW, $h);
        self::blitNearest($sig['rgba'], $sig['w'], $sig['h'], $canvas, $totalW, $qrW + $gap, $sigYOff, $sigW, $sigTargetH);

        return self::encodeRgbaToPng($canvas, $totalW, $h);
    }

    private static function blitNearest(
        string $src,
        int $srcW,
        int $srcH,
        string &$dst,
        int $dstW,
        int $dstX,
        int $dstY,
        int $targetW,
        int $targetH
    ): void {
        for ($y = 0; $y < $targetH; $y++) {
            $sy = min($srcH - 1, (int) floor($y * $srcH / max(1, $targetH)));
            for ($x = 0; $x < $targetW; $x++) {
                $sx = min($srcW - 1, (int) floor($x * $srcW / max(1, $targetW)));
                $sOff = ($sy * $srcW + $sx) * 4;
                $dOff = (($dstY + $y) * $dstW + ($dstX + $x)) * 4;
                $dst[$dOff]     = $src[$sOff];
                $dst[$dOff + 1] = $src[$sOff + 1];
                $dst[$dOff + 2] = $src[$sOff + 2];
                $dst[$dOff + 3] = $src[$sOff + 3];
            }
        }
    }

    // ------------------------------------------------------------------ QR Code Matrix Encoder (ISO/IEC 18004, ECC H)

    /**
     * @return list<list<int>> Matriks NxN berisi 0 (putih) atau 1 (hitam).
     */
    private static function encodeMatrix(string $text): array
    {
        $bytes = array_values(unpack('C*', $text) ?: []);
        $len = count($bytes);

        $version = 0;
        foreach (self::BYTE_CAPACITY_H as $v => $cap) {
            if ($len <= $cap) {
                $version = $v;
                break;
            }
        }
        if ($version === 0) {
            // Potong aman bila teks sangat panjang agar tetap muat di V10
            $bytes = array_slice($bytes, 0, self::BYTE_CAPACITY_H[10]);
            $len = count($bytes);
            $version = 10;
        }

        [$totalDataCw, $ecCwPerBlock, $g1Blocks, $g1DataCw, $g2Blocks, $g2DataCw] = self::EC_TABLE_H[$version];

        // 1. Bit stream: Mode Byte (0100) + Char count (8 bit untuk V1..V9, 16 bit untuk V10+) + Data + Terminator
        $bits = [];
        $pushBits = static function (int $val, int $count) use (&$bits): void {
            for ($i = $count - 1; $i >= 0; $i--) {
                $bits[] = ($val >> $i) & 1;
            }
        };

        $pushBits(0b0100, 4);
        $pushBits($len, $version >= 10 ? 16 : 8);
        foreach ($bytes as $b) {
            $pushBits($b, 8);
        }

        $maxDataBits = $totalDataCw * 8;
        $term = min(4, $maxDataBits - count($bits));
        for ($i = 0; $i < $term; $i++) {
            $bits[] = 0;
        }
        while (count($bits) % 8 !== 0) {
            $bits[] = 0;
        }
        $padBytes = [0xEC, 0x11];
        $padIdx = 0;
        while (count($bits) < $maxDataBits) {
            $pushBits($padBytes[$padIdx % 2], 8);
            $padIdx++;
        }

        $dataCodewords = [];
        for ($i = 0; $i < count($bits); $i += 8) {
            $cw = 0;
            for ($j = 0; $j < 8; $j++) {
                $cw = ($cw << 1) | $bits[$i + $j];
            }
            $dataCodewords[] = $cw;
        }

        // 2. Bagi menjadi blok & hitung Reed-Solomon ECC
        $dataBlocks = [];
        $ecBlocks = [];
        $pos = 0;
        for ($b = 0; $b < $g1Blocks; $b++) {
            $blk = array_slice($dataCodewords, $pos, $g1DataCw);
            $pos += $g1DataCw;
            $dataBlocks[] = $blk;
            $ecBlocks[] = self::rsCompute($blk, $ecCwPerBlock);
        }
        for ($b = 0; $b < $g2Blocks; $b++) {
            $blk = array_slice($dataCodewords, $pos, $g2DataCw);
            $pos += $g2DataCw;
            $dataBlocks[] = $blk;
            $ecBlocks[] = self::rsCompute($blk, $ecCwPerBlock);
        }

        // Interleave data & ECC codewords
        $finalBytes = [];
        $maxDataLen = max($g1DataCw, $g2DataCw);
        for ($i = 0; $i < $maxDataLen; $i++) {
            foreach ($dataBlocks as $blk) {
                if (isset($blk[$i])) {
                    $finalBytes[] = $blk[$i];
                }
            }
        }
        for ($i = 0; $i < $ecCwPerBlock; $i++) {
            foreach ($ecBlocks as $blk) {
                $finalBytes[] = $blk[$i];
            }
        }

        // 3. Siapkan matriks modul NxN (-1 = kosong, 0/1 = terisi)
        $n = 17 + 4 * $version;
        $mat = array_fill(0, $n, array_fill(0, $n, -1));
        $reserved = array_fill(0, $n, array_fill(0, $n, false));

        $setModule = static function (int $r, int $c, int $v, bool $isFunc = true) use (&$mat, &$reserved, $n): void {
            if ($r < 0 || $r >= $n || $c < 0 || $c >= $n) {
                return;
            }
            $mat[$r][$c] = $v;
            if ($isFunc) {
                $reserved[$r][$c] = true;
            }
        };

        // Finder patterns + separators
        $drawFinder = static function (int $r0, int $c0) use ($setModule): void {
            for ($dr = -1; $dr <= 7; $dr++) {
                for ($dc = -1; $dc <= 7; $dc++) {
                    $in7 = ($dr >= 0 && $dr <= 6 && $dc >= 0 && $dc <= 6);
                    if (!$in7) {
                        $setModule($r0 + $dr, $c0 + $dc, 0);
                        continue;
                    }
                    $onBorder = ($dr === 0 || $dr === 6 || $dc === 0 || $dc === 6);
                    $inCenter = ($dr >= 2 && $dr <= 4 && $dc >= 2 && $dc <= 4);
                    $setModule($r0 + $dr, $c0 + $dc, ($onBorder || $inCenter) ? 1 : 0);
                }
            }
        };
        $drawFinder(0, 0);
        $drawFinder(0, $n - 7);
        $drawFinder($n - 7, 0);

        // Alignment patterns
        $align = self::ALIGN_POSITIONS[$version];
        foreach ($align as $ar) {
            foreach ($align as $ac) {
                if ($reserved[$ar][$ac]) {
                    continue;
                }
                for ($dr = -2; $dr <= 2; $dr++) {
                    for ($dc = -2; $dc <= 2; $dc++) {
                        $val = (abs($dr) === 2 || abs($dc) === 2 || ($dr === 0 && $dc === 0)) ? 1 : 0;
                        $setModule($ar + $dr, $ac + $dc, $val);
                    }
                }
            }
        }

        // Timing patterns
        for ($i = 8; $i < $n - 8; $i++) {
            $v = ($i % 2 === 0) ? 1 : 0;
            if (!$reserved[6][$i]) {
                $setModule(6, $i, $v);
            }
            if (!$reserved[$i][6]) {
                $setModule($i, 6, $v);
            }
        }

        // Dark module & reserve format info
        $setModule(4 * $version + 9, 8, 1);
        for ($i = 0; $i < 9; $i++) {
            if ($i !== 6) {
                $reserved[8][$i] = true;
                $reserved[$i][8] = true;
            }
        }
        for ($i = $n - 8; $i < $n; $i++) {
            $reserved[8][$i] = true;
            $reserved[$i][8] = true;
        }

        // Reserve version info (>= 7)
        if ($version >= 7) {
            for ($i = 0; $i < 6; $i++) {
                for ($j = 0; $j < 3; $j++) {
                    $reserved[$i][$n - 11 + $j] = true;
                    $reserved[$n - 11 + $j][$i] = true;
                }
            }
        }

        // 4. Tempatkan bit data zig-zag
        $allBits = [];
        foreach ($finalBytes as $b) {
            for ($i = 7; $i >= 0; $i--) {
                $allBits[] = ($b >> $i) & 1;
            }
        }
        $bitIdx = 0;
        $up = true;
        for ($c = $n - 1; $c >= 1; $c -= 2) {
            if ($c === 6) {
                $c--;
            }
            for ($step = 0; $step < $n; $step++) {
                $r = $up ? ($n - 1 - $step) : $step;
                for ($dc = 0; $dc < 2; $dc++) {
                    $cc = $c - $dc;
                    if (!$reserved[$r][$cc]) {
                        $mat[$r][$cc] = $allBits[$bitIdx] ?? 0;
                        $bitIdx++;
                    }
                }
            }
            $up = !$up;
        }

        // 5. Evaluasi 8 mask & pilih yang penalty terendah
        $bestMat = $mat;
        $bestPenalty = PHP_INT_MAX;
        for ($mask = 0; $mask < 8; $mask++) {
            $cand = $mat;
            for ($r = 0; $r < $n; $r++) {
                for ($c = 0; $c < $n; $c++) {
                    if ($reserved[$r][$c]) {
                        continue;
                    }
                    $flip = match ($mask) {
                        0 => (($r + $c) % 2) === 0,
                        1 => ($r % 2) === 0,
                        2 => ($c % 3) === 0,
                        3 => (($r + $c) % 3) === 0,
                        4 => ((intdiv($r, 2) + intdiv($c, 3)) % 2) === 0,
                        5 => (($r * $c) % 2 + ($r * $c) % 3) === 0,
                        6 => ((($r * $c) % 2 + ($r * $c) % 3) % 2) === 0,
                        7 => ((($r + $c) % 2 + ($r * $c) % 3) % 2) === 0,
                    };
                    if ($flip) {
                        $cand[$r][$c] ^= 1;
                    }
                }
            }
            self::applyFormatBits($cand, $mask); // ECC H = 0b10
            if ($version >= 7) {
                self::applyVersionBits($cand, $version);
            }
            $pen = self::penalty($cand);
            if ($pen < $bestPenalty) {
                $bestPenalty = $pen;
                $bestMat = $cand;
            }
        }

        return $bestMat;
    }

    private static function applyFormatBits(array &$mat, int $mask): void
    {
        $n = count($mat);
        // ECC Level H = 10 (2) -> data 5 bit: (0b10 << 3) | mask
        $data = (0b10 << 3) | $mask;
        $rem = $data << 10;
        for ($i = 14; $i >= 10; $i--) {
            if (($rem >> $i) & 1) {
                $rem ^= (0b10100110111 << ($i - 10));
            }
        }
        $bits = (($data << 10) | $rem) ^ 0b101010000010010;

        for ($i = 0; $i < 15; $i++) {
            $b = ($bits >> $i) & 1;
            if ($i < 6) {
                $mat[$i][8] = $b;
            } elseif ($i < 8) {
                $mat[$i + 1][8] = $b;
            } else {
                $mat[$n - 15 + $i][8] = $b;
            }

            if ($i < 8) {
                $mat[8][$n - 1 - $i] = $b;
            } elseif ($i < 9) {
                $mat[8][15 - $i] = $b;
            } else {
                $mat[8][14 - $i] = $b;
            }
        }
    }

    private static function applyVersionBits(array &$mat, int $version): void
    {
        $n = count($mat);
        $rem = $version << 12;
        for ($i = 17; $i >= 12; $i--) {
            if (($rem >> $i) & 1) {
                $rem ^= (0b1111100100101 << ($i - 12));
            }
        }
        $bits = ($version << 12) | $rem;
        for ($i = 0; $i < 18; $i++) {
            $b = ($bits >> $i) & 1;
            $r = intdiv($i, 3);
            $c = $n - 11 + ($i % 3);
            $mat[$r][$c] = $b;
            $mat[$c][$r] = $b;
        }
    }

    private static function penalty(array $mat): int
    {
        $n = count($mat);
        $score = 0;
        for ($r = 0; $r < $n; $r++) {
            $run = 1;
            for ($c = 1; $c < $n; $c++) {
                if ($mat[$r][$c] === $mat[$r][$c - 1]) {
                    $run++;
                } else {
                    if ($run >= 5) {
                        $score += 3 + ($run - 5);
                    }
                    $run = 1;
                }
            }
            if ($run >= 5) {
                $score += 3 + ($run - 5);
            }
        }
        for ($c = 0; $c < $n; $c++) {
            $run = 1;
            for ($r = 1; $r < $n; $r++) {
                if ($mat[$r][$c] === $mat[$r - 1][$c]) {
                    $run++;
                } else {
                    if ($run >= 5) {
                        $score += 3 + ($run - 5);
                    }
                    $run = 1;
                }
            }
            if ($run >= 5) {
                $score += 3 + ($run - 5);
            }
        }
        for ($r = 0; $r < $n - 1; $r++) {
            for ($c = 0; $c < $n - 1; $c++) {
                $v = $mat[$r][$c];
                if ($mat[$r][$c + 1] === $v && $mat[$r + 1][$c] === $v && $mat[$r + 1][$c + 1] === $v) {
                    $score += 3;
                }
            }
        }
        return $score;
    }

    /**
     * @return list<int>
     */
    private static function rsCompute(array $data, int $ecCount): array
    {
        static $exp = null, $log = null;
        if ($exp === null) {
            $exp = array_fill(0, 512, 0);
            $log = array_fill(0, 256, 0);
            $x = 1;
            for ($i = 0; $i < 255; $i++) {
                $exp[$i] = $x;
                $log[$x] = $i;
                $x <<= 1;
                if ($x & 0x100) {
                    $x ^= 0x11D;
                }
            }
            for ($i = 255; $i < 512; $i++) {
                $exp[$i] = $exp[$i - 255];
            }
        }

        // Generator polynomial
        $gen = [1];
        for ($i = 0; $i < $ecCount; $i++) {
            $next = array_fill(0, count($gen) + 1, 0);
            $root = $exp[$i];
            foreach ($gen as $j => $coef) {
                $next[$j] ^= $coef;
                if ($coef !== 0) {
                    $next[$j + 1] ^= $exp[$log[$coef] + $log[$root]];
                }
            }
            $gen = $next;
        }

        $res = array_merge($data, array_fill(0, $ecCount, 0));
        $dataLen = count($data);
        for ($i = 0; $i < $dataLen; $i++) {
            $coef = $res[$i];
            if ($coef !== 0) {
                $logC = $log[$coef];
                for ($j = 0; $j < count($gen); $j++) {
                    if ($gen[$j] !== 0) {
                        $res[$i + $j] ^= $exp[$logC + $log[$gen[$j]]];
                    }
                }
            }
        }

        return array_slice($res, $dataLen);
    }

    // ------------------------------------------------------------------ PNG Decode & Encode (RGBA murni PHP + zlib)

    /**
     * @return array{w: int, h: int, rgba: string}
     */
    private static function decodePngToRgba(string $png): array
    {
        if (!str_starts_with($png, "\x89PNG\r\n\x1a\n")) {
            throw new RuntimeException('Berkas bukan PNG valid.');
        }
        $pos = 8;
        $len = strlen($png);
        $w = 0;
        $h = 0;
        $bitDepth = 0;
        $colorType = 0;
        $idat = '';
        $plte = '';
        $trns = '';

        while ($pos + 8 <= $len) {
            $chunkLen = unpack('N', substr($png, $pos, 4))[1];
            $type = substr($png, $pos + 4, 4);
            $data = substr($png, $pos + 8, $chunkLen);
            $pos += 12 + $chunkLen;

            if ($type === 'IHDR') {
                $ihdr = unpack('Nw/Nh/Cbd/Cct/Ccomp/Cfilt/Cinter', $data);
                $w = (int) $ihdr['w'];
                $h = (int) $ihdr['h'];
                $bitDepth = (int) $ihdr['bd'];
                $colorType = (int) $ihdr['ct'];
            } elseif ($type === 'IDAT') {
                $idat .= $data;
            } elseif ($type === 'PLTE') {
                $plte = $data;
            } elseif ($type === 'tRNS') {
                $trns = $data;
            } elseif ($type === 'IEND') {
                break;
            }
        }

        if ($w <= 0 || $h <= 0 || $bitDepth !== 8) {
            throw new RuntimeException('Format PNG tidak didukung untuk konversi RGBA.');
        }

        $channels = match ($colorType) {
            0 => 1,
            2 => 3,
            3 => 1,
            4 => 2,
            6 => 4,
            default => throw new RuntimeException('ColorType PNG tidak didukung.'),
        };

        $raw = @gzuncompress($idat);
        if (!is_string($raw)) {
            throw new RuntimeException('Dekompresi PNG gagal.');
        }

        $stride = $w * $channels;
        $rgba = '';
        $prev = str_repeat("\0", $stride);
        $offset = 0;

        for ($r = 0; $r < $h; $r++) {
            $ftype = ord($raw[$offset]);
            $row = substr($raw, $offset + 1, $stride);
            $offset += 1 + $stride;

            $cur = '';
            for ($i = 0; $i < $stride; $i++) {
                $x = ord($row[$i]);
                $a = $i >= $channels ? ord($cur[$i - $channels]) : 0;
                $b = ord($prev[$i]);
                $c = $i >= $channels ? ord($prev[$i - $channels]) : 0;
                $v = match ($ftype) {
                    1 => ($x + $a) & 0xFF,
                    2 => ($x + $b) & 0xFF,
                    3 => ($x + (($a + $b) >> 1)) & 0xFF,
                    4 => ($x + self::paeth($a, $b, $c)) & 0xFF,
                    default => $x,
                };
                $cur .= chr($v);
            }
            $prev = $cur;

            if ($colorType === 6) {
                $rgba .= $cur;
            } elseif ($colorType === 2) {
                for ($x = 0; $x < $w; $x++) {
                    $rgba .= substr($cur, $x * 3, 3) . "\xFF";
                }
            } elseif ($colorType === 4) {
                for ($x = 0; $x < $w; $x++) {
                    $g = $cur[$x * 2];
                    $a = $cur[$x * 2 + 1];
                    $rgba .= $g . $g . $g . $a;
                }
            } elseif ($colorType === 0) {
                for ($x = 0; $x < $w; $x++) {
                    $g = $cur[$x];
                    $rgba .= $g . $g . $g . "\xFF";
                }
            } else { // Indexed (PLTE)
                for ($x = 0; $x < $w; $x++) {
                    $idx = ord($cur[$x]);
                    $pOff = $idx * 3;
                    $rgb = ($pOff + 3 <= strlen($plte)) ? substr($plte, $pOff, 3) : "\x00\x00\x00";
                    $a = $idx < strlen($trns) ? $trns[$idx] : "\xFF";
                    $rgba .= $rgb . $a;
                }
            }
        }

        return ['w' => $w, 'h' => $h, 'rgba' => $rgba];
    }

    private static function encodeRgbaToPng(string $rgba, int $w, int $h): string
    {
        $stride = $w * 4;
        $scanlines = '';
        for ($y = 0; $y < $h; $y++) {
            $scanlines .= "\x00" . substr($rgba, $y * $stride, $stride);
        }
        $idat = gzcompress($scanlines, 9);
        if (!is_string($idat)) {
            throw new RuntimeException('Gagal mengompresi data PNG QR Code.');
        }

        $ihdrData = pack('NNCCCCC', $w, $h, 8, 6, 0, 0, 0);
        return "\x89PNG\r\n\x1a\n"
            . self::pngChunk('IHDR', $ihdrData)
            . self::pngChunk('IDAT', $idat)
            . self::pngChunk('IEND', '');
    }

    private static function pngChunk(string $type, string $data): string
    {
        $len = pack('N', strlen($data));
        $crc = pack('N', crc32($type . $data));
        return $len . $type . $data . $crc;
    }

    private static function paeth(int $a, int $b, int $c): int
    {
        $p = $a + $b - $c;
        $pa = abs($p - $a);
        $pb = abs($p - $b);
        $pc = abs($p - $c);
        return ($pa <= $pb && $pa <= $pc) ? $a : ($pb <= $pc ? $b : $c);
    }
}
