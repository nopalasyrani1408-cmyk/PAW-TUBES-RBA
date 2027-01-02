<?php

namespace App\Support;

/**
 * Pure-PHP ISO/IEC 18004 QR Code SVG encoder (Byte mode, Error Correction Level M, Versions 1..10).
 * Encodes the exact input string (URL or payload) so independent QR decoders read the exact value.
 */
class QrCodeSvg
{
    // [totalDataCodewords, ecPerBlock, g1Blocks, g1Data, g2Blocks, g2Data] for EC Level M.
    private const VERSION_SPECS = [
        1 => [16, 10, 1, 16, 0, 0],
        2 => [28, 16, 1, 28, 0, 0],
        3 => [44, 26, 1, 44, 0, 0],
        4 => [64, 18, 2, 32, 0, 0],
        5 => [86, 24, 2, 43, 0, 0],
        6 => [108, 16, 4, 27, 0, 0],
        7 => [124, 18, 4, 31, 0, 0],
        8 => [154, 22, 2, 38, 2, 39],
        9 => [182, 22, 3, 36, 2, 37],
        10 => [216, 26, 4, 43, 1, 44],
    ];

    private const ALIGNMENT_COORDS = [
        1 => [],
        2 => [6, 18],
        3 => [6, 22],
        4 => [6, 26],
        5 => [6, 30],
        6 => [6, 34],
        7 => [6, 22, 38],
        8 => [6, 24, 42],
        9 => [6, 26, 46],
        10 => [6, 28, 50],
    ];

    private static array $gfExp = [];
    private static array $gfLog = [];

    public static function renderSvg(string $data, int $size = 200): string
    {
        $matrix = self::encodeMatrix($data);
        $count = count($matrix);
        $quiet = 4;
        $dim = $count + ($quiet * 2);

        $rects = [];
        for ($r = 0; $r < $count; $r++) {
            for ($c = 0; $c < $count; $c++) {
                if ($matrix[$r][$c]) {
                    $x = $c + $quiet;
                    $y = $r + $quiet;
                    $rects[] = "<rect x=\"{$x}\" y=\"{$y}\" width=\"1\" height=\"1\"/>";
                }
            }
        }

        $body = implode('', $rects);

        return "<svg xmlns=\"http://www.w3.org/2000/svg\" viewBox=\"0 0 {$dim} {$dim}\" width=\"{$size}\" height=\"{$size}\" shape-rendering=\"crispEdges\" role=\"img\" aria-label=\"Kode QR verifikasi RBA\">"
            . "<rect width=\"{$dim}\" height=\"{$dim}\" fill=\"#FFFFFF\"/>"
            . "<g fill=\"#0F172A\">{$body}</g>"
            . '</svg>';
    }

    /**
     * @return array<int, array<int, bool>>
     */
    public static function encodeMatrix(string $data): array
    {
        self::initGf();

        $bytes = array_values(unpack('C*', $data) ?: []);
        $len = count($bytes);
        $version = self::chooseVersion($len);
        $spec = self::VERSION_SPECS[$version];
        [$totalDataCw, $ecPerBlock, $g1Blocks, $g1Data, $g2Blocks, $g2Data] = $spec;

        // Build bitstream: mode (0100), byte count (8 bits v1..9, 16 bits v10+), data, terminator, padding.
        $bits = '0100';
        $countBits = $version >= 10 ? 16 : 8;
        $bits .= str_pad(decbin($len), $countBits, '0', STR_PAD_LEFT);
        foreach ($bytes as $b) {
            $bits .= str_pad(decbin($b), 8, '0', STR_PAD_LEFT);
        }

        $maxBits = $totalDataCw * 8;
        $termLen = min(4, $maxBits - strlen($bits));
        if ($termLen > 0) {
            $bits .= str_repeat('0', $termLen);
        }
        $mod8 = strlen($bits) % 8;
        if ($mod8 !== 0) {
            $bits .= str_repeat('0', 8 - $mod8);
        }

        $dataCodewords = [];
        for ($i = 0; $i < strlen($bits); $i += 8) {
            $dataCodewords[] = (int) bindec(substr($bits, $i, 8));
        }

        $padBytes = [0xEC, 0x11];
        $padIdx = 0;
        while (count($dataCodewords) < $totalDataCw) {
            $dataCodewords[] = $padBytes[$padIdx % 2];
            $padIdx++;
        }

        // Split into blocks & compute Reed-Solomon EC codewords.
        $dataBlocks = [];
        $ecBlocks = [];
        $offset = 0;

        for ($i = 0; $i < $g1Blocks; $i++) {
            $block = array_slice($dataCodewords, $offset, $g1Data);
            $offset += $g1Data;
            $dataBlocks[] = $block;
            $ecBlocks[] = self::rsEncode($block, $ecPerBlock);
        }
        for ($i = 0; $i < $g2Blocks; $i++) {
            $block = array_slice($dataCodewords, $offset, $g2Data);
            $offset += $g2Data;
            $dataBlocks[] = $block;
            $ecBlocks[] = self::rsEncode($block, $ecPerBlock);
        }

        // Interleave data codewords, then EC codewords.
        $finalCodewords = [];
        $maxDataLen = max(array_map('count', $dataBlocks));
        for ($i = 0; $i < $maxDataLen; $i++) {
            foreach ($dataBlocks as $block) {
                if (isset($block[$i])) {
                    $finalCodewords[] = $block[$i];
                }
            }
        }
        for ($i = 0; $i < $ecPerBlock; $i++) {
            foreach ($ecBlocks as $ec) {
                $finalCodewords[] = $ec[$i];
            }
        }

        $bitstream = '';
        foreach ($finalCodewords as $cw) {
            $bitstream .= str_pad(decbin($cw), 8, '0', STR_PAD_LEFT);
        }

        $size = 17 + ($version * 4);
        $base = array_fill(0, $size, array_fill(0, $size, false));
        $reserved = array_fill(0, $size, array_fill(0, $size, false));

        // Finder patterns + separators.
        self::drawFinder($base, $reserved, 0, 0, $size);
        self::drawFinder($base, $reserved, 0, $size - 7, $size);
        self::drawFinder($base, $reserved, $size - 7, 0, $size);

        // Timing patterns.
        for ($i = 8; $i < $size - 8; $i++) {
            $val = ($i % 2 === 0);
            $base[6][$i] = $val;
            $reserved[6][$i] = true;
            $base[$i][6] = $val;
            $reserved[$i][6] = true;
        }

        // Alignment patterns.
        $coords = self::ALIGNMENT_COORDS[$version];
        $lastCoordIdx = count($coords) - 1;
        foreach ($coords as $ri => $r) {
            foreach ($coords as $ci => $c) {
                if (($ri === 0 && $ci === 0) || ($ri === 0 && $ci === $lastCoordIdx) || ($ri === $lastCoordIdx && $ci === 0)) {
                    continue;
                }
                self::drawAlignment($base, $reserved, $r, $c);
            }
        }

        // Reserve format info areas and dark module.
        for ($i = 0; $i < 9; $i++) {
            if ($i < $size) {
                $reserved[8][$i] = true;
                $reserved[$i][8] = true;
            }
        }
        for ($i = 0; $i < 8; $i++) {
            $reserved[8][$size - 1 - $i] = true;
            $reserved[$size - 1 - $i][8] = true;
        }
        $base[$size - 8][8] = true;
        $reserved[$size - 8][8] = true;

        // Version info (v7+).
        if ($version >= 7) {
            self::drawVersionInfo($base, $reserved, $version, $size);
        }

        // Place data bits in zigzag column pairs.
        $bitIdx = 0;
        $bitLen = strlen($bitstream);
        $upward = true;
        for ($col = $size - 1; $col >= 1; $col -= 2) {
            if ($col === 6) {
                $col--;
            }
            for ($step = 0; $step < $size; $step++) {
                $row = $upward ? ($size - 1 - $step) : $step;
                for ($dx = 0; $dx < 2; $dx++) {
                    $c = $col - $dx;
                    if (!$reserved[$row][$c]) {
                        $bit = $bitIdx < $bitLen && $bitstream[$bitIdx] === '1';
                        $base[$row][$c] = $bit;
                        $bitIdx++;
                    }
                }
            }
            $upward = !$upward;
        }

        // Evaluate all 8 mask patterns and choose the lowest penalty score.
        $bestMatrix = null;
        $bestPenalty = PHP_INT_MAX;
        for ($mask = 0; $mask < 8; $mask++) {
            $cand = $base;
            for ($r = 0; $r < $size; $r++) {
                for ($c = 0; $c < $size; $c++) {
                    if (!$reserved[$r][$c] && self::maskBit($mask, $r, $c)) {
                        $cand[$r][$c] = !$cand[$r][$c];
                    }
                }
            }
            self::drawFormatInfo($cand, $mask, $size);
            $penalty = self::penaltyScore($cand, $size);
            if ($penalty < $bestPenalty) {
                $bestPenalty = $penalty;
                $bestMatrix = $cand;
            }
        }

        return $bestMatrix ?? $base;
    }

    private static function chooseVersion(int $byteLength): int
    {
        for ($v = 1; $v <= 10; $v++) {
            $totalDataCw = self::VERSION_SPECS[$v][0];
            $headerBits = 4 + ($v >= 10 ? 16 : 8);
            $capacityBytes = intdiv(($totalDataCw * 8) - $headerBits, 8);
            if ($byteLength <= $capacityBytes) {
                return $v;
            }
        }

        throw new \InvalidArgumentException('Data QR terlalu panjang untuk versi 1-10 (maks 213 byte).');
    }

    private static function drawFinder(array &$m, array &$res, int $top, int $left, int $size): void
    {
        for ($r = -1; $r <= 7; $r++) {
            for ($c = -1; $c <= 7; $c++) {
                $rr = $top + $r;
                $cc = $left + $c;
                if ($rr < 0 || $rr >= $size || $cc < 0 || $cc >= $size) {
                    continue;
                }
                $inPattern = ($r >= 0 && $r <= 6 && $c >= 0 && $c <= 6);
                if ($inPattern) {
                    $dark = ($r === 0 || $r === 6 || $c === 0 || $c === 6)
                        || ($r >= 2 && $r <= 4 && $c >= 2 && $c <= 4);
                } else {
                    $dark = false;
                }
                $m[$rr][$cc] = $dark;
                $res[$rr][$cc] = true;
            }
        }
    }

    private static function drawAlignment(array &$m, array &$res, int $centerR, int $centerC): void
    {
        for ($r = -2; $r <= 2; $r++) {
            for ($c = -2; $c <= 2; $c++) {
                $dark = (max(abs($r), abs($c)) !== 1);
                $m[$centerR + $r][$centerC + $c] = $dark;
                $res[$centerR + $r][$centerC + $c] = true;
            }
        }
    }

    private static function drawFormatInfo(array &$m, int $mask, int $size): void
    {
        // EC Level M = 00.
        $data = (0b00 << 3) | $mask;
        $rem = $data << 10;
        for ($i = 4; $i >= 0; $i--) {
            if (($rem & (1 << ($i + 10))) !== 0) {
                $rem ^= (0x537 << $i);
            }
        }
        $bits = (($data << 10) | $rem) ^ 0x5412;

        // Place bit 0..14 around top-left finder.
        $topLeftCoords = [
            [8, 0], [8, 1], [8, 2], [8, 3], [8, 4], [8, 5], [8, 7], [8, 8],
            [7, 8], [5, 8], [4, 8], [3, 8], [2, 8], [1, 8], [0, 8],
        ];
        // Wait: ISO bit 14 is placed first at (8,0) down to bit 0 at (0,8).
        for ($i = 0; $i < 15; $i++) {
            $bitVal = (($bits >> (14 - $i)) & 1) === 1;
            [$rr, $cc] = $topLeftCoords[$i];
            $m[$rr][$cc] = $bitVal;

            if ($i < 7) {
                // Vertical copy near bottom-left: bit 14 at (size-1, 8) .. bit 8 at (size-7, 8).
                $m[$size - 1 - $i][8] = $bitVal;
            } else {
                // Horizontal copy near top-right: bit 7 at (8, size-8) .. bit 0 at (8, size-1).
                $m[8][$size - 15 + $i] = $bitVal;
            }
        }
    }

    private static function drawVersionInfo(array &$m, array &$res, int $version, int $size): void
    {
        $rem = $version << 12;
        for ($i = 5; $i >= 0; $i--) {
            if (($rem & (1 << ($i + 12))) !== 0) {
                $rem ^= (0x1F25 << $i);
            }
        }
        $bits = ($version << 12) | $rem;

        for ($i = 0; $i < 18; $i++) {
            $dark = (($bits >> $i) & 1) === 1;
            $r = intdiv($i, 3);
            $c = $size - 11 + ($i % 3);
            $m[$r][$c] = $dark;
            $res[$r][$c] = true;
            $m[$c][$r] = $dark;
            $res[$c][$r] = true;
        }
    }

    private static function maskBit(int $mask, int $r, int $c): bool
    {
        return match ($mask) {
            0 => (($r + $c) % 2) === 0,
            1 => ($r % 2) === 0,
            2 => ($c % 3) === 0,
            3 => (($r + $c) % 3) === 0,
            4 => ((intdiv($r, 2) + intdiv($c, 3)) % 2) === 0,
            5 => ((($r * $c) % 2) + (($r * $c) % 3)) === 0,
            6 => (((($r * $c) % 2) + (($r * $c) % 3)) % 2) === 0,
            7 => (((($r + $c) % 2) + (($r * $c) % 3)) % 2) === 0,
            default => false,
        };
    }

    private static function penaltyScore(array $m, int $size): int
    {
        $score = 0;
        // Rule 1: runs of 5+ identical modules.
        for ($r = 0; $r < $size; $r++) {
            $run = 1;
            for ($c = 1; $c < $size; $c++) {
                if ($m[$r][$c] === $m[$r][$c - 1]) {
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
        for ($c = 0; $c < $size; $c++) {
            $run = 1;
            for ($r = 1; $r < $size; $r++) {
                if ($m[$r][$c] === $m[$r - 1][$c]) {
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

        // Rule 2: 2x2 blocks of same color.
        for ($r = 0; $r < $size - 1; $r++) {
            for ($c = 0; $c < $size - 1; $c++) {
                $v = $m[$r][$c];
                if ($v === $m[$r][$c + 1] && $v === $m[$r + 1][$c] && $v === $m[$r + 1][$c + 1]) {
                    $score += 3;
                }
            }
        }

        // Rule 4: dark module ratio.
        $dark = 0;
        for ($r = 0; $r < $size; $r++) {
            for ($c = 0; $c < $size; $c++) {
                if ($m[$r][$c]) {
                    $dark++;
                }
            }
        }
        $pct = ($dark * 100) / ($size * $size);
        $score += (int) (floor(abs($pct - 50) / 5) * 10);

        return $score;
    }

    private static function initGf(): void
    {
        if (self::$gfExp !== []) {
            return;
        }
        $exp = array_fill(0, 512, 0);
        $log = array_fill(0, 256, 0);
        $x = 1;
        for ($i = 0; $i < 255; $i++) {
            $exp[$i] = $x;
            $log[$x] = $i;
            $x <<= 1;
            if ($x >= 256) {
                $x ^= 0x11D;
            }
        }
        for ($i = 255; $i < 512; $i++) {
            $exp[$i] = $exp[$i - 255];
        }
        self::$gfExp = $exp;
        self::$gfLog = $log;
    }

    private static function gfMul(int $a, int $b): int
    {
        if ($a === 0 || $b === 0) {
            return 0;
        }
        return self::$gfExp[self::$gfLog[$a] + self::$gfLog[$b]];
    }

    private static function rsEncode(array $data, int $ecCount): array
    {
        $gen = [1];
        for ($i = 0; $i < $ecCount; $i++) {
            $next = array_fill(0, count($gen) + 1, 0);
            $root = self::$gfExp[$i];
            for ($j = 0; $j < count($gen); $j++) {
                $next[$j] ^= $gen[$j];
                $next[$j + 1] ^= self::gfMul($gen[$j], $root);
            }
            $gen = $next;
        }

        $res = array_merge($data, array_fill(0, $ecCount, 0));
        for ($i = 0; $i < count($data); $i++) {
            $coef = $res[$i];
            if ($coef !== 0) {
                for ($j = 1; $j < count($gen); $j++) {
                    $res[$i + $j] ^= self::gfMul($gen[$j], $coef);
                }
            }
        }

        return array_slice($res, count($data));
    }
}
