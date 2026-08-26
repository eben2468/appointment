<?php
declare(strict_types=1);

namespace App\Support;

/**
 * QR Code encoder (ISO/IEC 18004) — byte mode, versions 1–10, all four error
 * correction levels.
 *
 * Implemented in-house because this deployment has no package manager. The
 * output is a genuine, scannable QR symbol: Reed–Solomon error correction,
 * proper block interleaving, all eight data masks with penalty scoring, and
 * format/version information words.
 *
 * Usage:
 *   QrCode::png('https://…', 6);     // binary PNG string
 *   QrCode::svg('https://…');        // inline SVG
 *   QrCode::dataUri('https://…');    // data: URI for <img> and email
 */
final class QrCode
{
    public const ECC_LOW      = 'L';
    public const ECC_MEDIUM   = 'M';
    public const ECC_QUARTILE = 'Q';
    public const ECC_HIGH     = 'H';

    /** version => total codewords */
    private const TOTAL_CODEWORDS = [
        1 => 26, 2 => 44, 3 => 70, 4 => 100, 5 => 134,
        6 => 172, 7 => 196, 8 => 242, 9 => 292, 10 => 346,
    ];

    /**
     * version => level => [ec codewords per block, [[blocks, data codewords], …]]
     */
    private const BLOCKS = [
        1  => ['L' => [7, [[1, 19]]],            'M' => [10, [[1, 16]]],            'Q' => [13, [[1, 13]]],            'H' => [17, [[1, 9]]]],
        2  => ['L' => [10, [[1, 34]]],           'M' => [16, [[1, 28]]],            'Q' => [22, [[1, 22]]],            'H' => [28, [[1, 16]]]],
        3  => ['L' => [15, [[1, 55]]],           'M' => [26, [[1, 44]]],            'Q' => [18, [[2, 17]]],            'H' => [22, [[2, 13]]]],
        4  => ['L' => [20, [[1, 80]]],           'M' => [18, [[2, 32]]],            'Q' => [26, [[2, 24]]],            'H' => [16, [[4, 9]]]],
        5  => ['L' => [26, [[1, 108]]],          'M' => [24, [[2, 43]]],            'Q' => [18, [[2, 15], [2, 16]]],   'H' => [22, [[2, 11], [2, 12]]]],
        6  => ['L' => [18, [[2, 68]]],           'M' => [16, [[4, 27]]],            'Q' => [24, [[4, 19]]],            'H' => [28, [[4, 15]]]],
        7  => ['L' => [20, [[2, 78]]],           'M' => [18, [[4, 31]]],            'Q' => [18, [[2, 14], [4, 15]]],   'H' => [26, [[4, 13], [1, 14]]]],
        8  => ['L' => [24, [[2, 97]]],           'M' => [22, [[2, 38], [2, 39]]],   'Q' => [22, [[4, 18], [2, 19]]],   'H' => [26, [[4, 14], [2, 15]]]],
        9  => ['L' => [30, [[2, 116]]],          'M' => [22, [[3, 36], [2, 37]]],   'Q' => [20, [[4, 16], [4, 17]]],   'H' => [24, [[4, 12], [4, 13]]]],
        10 => ['L' => [18, [[2, 68], [2, 69]]],  'M' => [26, [[4, 43], [1, 44]]],   'Q' => [24, [[6, 19], [2, 20]]],   'H' => [28, [[6, 15], [2, 16]]]],
    ];

    /** version => alignment-pattern centre coordinates */
    private const ALIGNMENT = [
        1 => [], 2 => [6, 18], 3 => [6, 22], 4 => [6, 26], 5 => [6, 30],
        6 => [6, 34], 7 => [6, 22, 38], 8 => [6, 24, 42], 9 => [6, 26, 46], 10 => [6, 28, 50],
    ];

    /** version => 18-bit version information word (versions 7+ only) */
    private const VERSION_INFO = [
        7  => 0b000111110010010100,
        8  => 0b001000010110111100,
        9  => 0b001001101010011001,
        10 => 0b001010010011010011,
    ];

    private const ECC_INDICATOR = ['L' => 0b01, 'M' => 0b00, 'Q' => 0b11, 'H' => 0b10];

    /** @var int[] */
    private static array $expTable = [];
    /** @var int[] */
    private static array $logTable = [];

    // =====================================================================
    // Public API
    // =====================================================================

    /**
     * Build the module matrix.
     *
     * @return array<int, array<int, bool>> true = dark module
     */
    public static function matrix(string $data, string $ecc = self::ECC_MEDIUM): array
    {
        $ecc = isset(self::ECC_INDICATOR[$ecc]) ? $ecc : self::ECC_MEDIUM;

        $version = self::chooseVersion($data, $ecc);
        if ($version === null) {
            throw new \InvalidArgumentException(
                'The content is too long for a version 1–10 QR code (' . strlen($data) . ' bytes).'
            );
        }

        $codewords = self::buildCodewords($data, $version, $ecc);
        $size      = 17 + 4 * $version;

        // null = not yet placed, so function patterns can be distinguished.
        $reserved = array_fill(0, $size, array_fill(0, $size, false));
        $modules  = array_fill(0, $size, array_fill(0, $size, null));

        self::placeFunctionPatterns($modules, $reserved, $version, $size);
        self::placeData($modules, $reserved, $codewords, $size);

        // Try every mask, keep the one with the lowest penalty.
        $best        = null;
        $bestPenalty = PHP_INT_MAX;

        for ($mask = 0; $mask < 8; $mask++) {
            $candidate = self::applyMask($modules, $reserved, $mask, $size);
            self::placeFormatInfo($candidate, $ecc, $mask, $size);

            if ($version >= 7) {
                self::placeVersionInfo($candidate, $version, $size);
            }

            $penalty = self::penalty($candidate, $size);

            if ($penalty < $bestPenalty) {
                $bestPenalty = $penalty;
                $best        = $candidate;
            }
        }

        // Normalise: every cell is a definite boolean.
        $out = [];
        foreach ((array) $best as $y => $row) {
            foreach ($row as $x => $value) {
                $out[$y][$x] = (bool) $value;
            }
        }

        return $out;
    }

    /** PNG image bytes. $scale = pixels per module, $margin = quiet zone in modules. */
    public static function png(string $data, int $scale = 6, int $margin = 4, string $ecc = self::ECC_MEDIUM): string
    {
        $matrix = self::matrix($data, $ecc);
        $count  = count($matrix);
        $scale  = max(1, min(24, $scale));
        $margin = max(0, min(16, $margin));
        $pixels = ($count + $margin * 2) * $scale;

        if (!function_exists('imagecreatetruecolor')) {
            throw new \RuntimeException('The GD extension is required to render QR codes as PNG.');
        }

        $image = imagecreatetruecolor($pixels, $pixels);
        $white = (int) imagecolorallocate($image, 255, 255, 255);
        $dark  = (int) imagecolorallocate($image, 18, 48, 92); // university blue
        imagefilledrectangle($image, 0, 0, $pixels, $pixels, $white);

        foreach ($matrix as $y => $row) {
            foreach ($row as $x => $on) {
                if ($on) {
                    imagefilledrectangle(
                        $image,
                        ($x + $margin) * $scale,
                        ($y + $margin) * $scale,
                        ($x + $margin + 1) * $scale - 1,
                        ($y + $margin + 1) * $scale - 1,
                        $dark
                    );
                }
            }
        }

        ob_start();
        imagepng($image, null, 9);
        $png = (string) ob_get_clean();
        imagedestroy($image);

        return $png;
    }

    public static function dataUri(string $data, int $scale = 5, int $margin = 4, string $ecc = self::ECC_MEDIUM): string
    {
        return 'data:image/png;base64,' . base64_encode(self::png($data, $scale, $margin, $ecc));
    }

    /** Crisp, resolution-independent SVG — preferred on screen and in print. */
    public static function svg(string $data, int $margin = 4, string $ecc = self::ECC_MEDIUM, string $colour = '#12305C'): string
    {
        $matrix = self::matrix($data, $ecc);
        $count  = count($matrix);
        $span   = $count + $margin * 2;

        $path = '';
        foreach ($matrix as $y => $row) {
            foreach ($row as $x => $on) {
                if ($on) {
                    $path .= sprintf('M%d %dh1v1h-1z', $x + $margin, $y + $margin);
                }
            }
        }

        return sprintf(
            '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 %d %d" shape-rendering="crispEdges" '
            . 'role="img" aria-label="Appointment QR code">'
            . '<rect width="%d" height="%d" fill="#ffffff"/><path d="%s" fill="%s"/></svg>',
            $span,
            $span,
            $span,
            $span,
            $path,
            $colour
        );
    }

    // =====================================================================
    // Data encoding
    // =====================================================================

    private static function chooseVersion(string $data, string $ecc): ?int
    {
        $length = strlen($data);

        for ($version = 1; $version <= 10; $version++) {
            $capacity = self::dataCapacityBytes($version, $ecc);
            $header   = 4 + ($version < 10 ? 8 : 16);

            if ($length * 8 + $header <= $capacity * 8) {
                return $version;
            }
        }

        return null;
    }

    private static function dataCapacityBytes(int $version, string $ecc): int
    {
        [, $groups] = self::BLOCKS[$version][$ecc];

        $total = 0;
        foreach ($groups as [$blocks, $dataCodewords]) {
            $total += $blocks * $dataCodewords;
        }

        return $total;
    }

    /** @return int[] interleaved data + error correction codewords */
    private static function buildCodewords(string $data, int $version, string $ecc): array
    {
        [$eccPerBlock, $groups] = self::BLOCKS[$version][$ecc];

        // --- bit stream -------------------------------------------------
        $bits          = '0100';                                    // byte mode
        $countBitCount = $version < 10 ? 8 : 16;
        $bits         .= str_pad(decbin(strlen($data)), $countBitCount, '0', STR_PAD_LEFT);

        for ($i = 0, $n = strlen($data); $i < $n; $i++) {
            $bits .= str_pad(decbin(ord($data[$i])), 8, '0', STR_PAD_LEFT);
        }

        $capacityBits = self::dataCapacityBytes($version, $ecc) * 8;

        // Terminator (up to four zero bits), then pad to a byte boundary.
        $bits .= str_repeat('0', min(4, $capacityBits - strlen($bits)));
        if (strlen($bits) % 8 !== 0) {
            $bits .= str_repeat('0', 8 - (strlen($bits) % 8));
        }

        $dataCodewords = [];
        foreach (str_split($bits, 8) as $byte) {
            $dataCodewords[] = bindec($byte);
        }

        // Pad bytes alternate 0xEC / 0x11 per the specification.
        $padBytes = [0xEC, 0x11];
        $index    = 0;
        while (count($dataCodewords) < $capacityBits / 8) {
            $dataCodewords[] = $padBytes[$index % 2];
            $index++;
        }

        // --- split into blocks and compute Reed–Solomon ------------------
        $dataBlocks = [];
        $eccBlocks  = [];
        $offset     = 0;

        foreach ($groups as [$blockCount, $blockDataSize]) {
            for ($b = 0; $b < $blockCount; $b++) {
                $block        = array_slice($dataCodewords, $offset, $blockDataSize);
                $offset      += $blockDataSize;
                $dataBlocks[] = $block;
                $eccBlocks[]  = self::reedSolomon($block, $eccPerBlock);
            }
        }

        // --- interleave ---------------------------------------------------
        $result   = [];
        $maxData  = max(array_map('count', $dataBlocks));

        for ($i = 0; $i < $maxData; $i++) {
            foreach ($dataBlocks as $block) {
                if (isset($block[$i])) {
                    $result[] = $block[$i];
                }
            }
        }

        for ($i = 0; $i < $eccPerBlock; $i++) {
            foreach ($eccBlocks as $block) {
                if (isset($block[$i])) {
                    $result[] = $block[$i];
                }
            }
        }

        return $result;
    }

    // =====================================================================
    // Reed–Solomon over GF(256), primitive polynomial 0x11D
    // =====================================================================

    private static function initGaloisTables(): void
    {
        if (self::$expTable !== []) {
            return;
        }

        self::$expTable = array_fill(0, 512, 0);
        self::$logTable = array_fill(0, 256, 0);

        $value = 1;
        for ($i = 0; $i < 255; $i++) {
            self::$expTable[$i]     = $value;
            self::$logTable[$value] = $i;

            $value <<= 1;
            if ($value >= 256) {
                $value ^= 0x11D;
            }
        }

        for ($i = 255; $i < 512; $i++) {
            self::$expTable[$i] = self::$expTable[$i - 255];
        }
    }

    private static function gfMultiply(int $a, int $b): int
    {
        if ($a === 0 || $b === 0) {
            return 0;
        }

        return self::$expTable[(self::$logTable[$a] + self::$logTable[$b]) % 255];
    }

    /**
     * Generator polynomial (x - a^0)(x - a^1)…(x - a^(degree-1)).
     *
     * Built up lowest-degree-first, then reversed so the caller receives it
     * highest-degree-first with a leading coefficient of 1 — the order the
     * synthetic-division loop below expects.
     *
     * @return int[]
     */
    private static function generatorPolynomial(int $degree): array
    {
        self::initGaloisTables();

        $poly = [1];

        for ($i = 0; $i < $degree; $i++) {
            $next = array_fill(0, count($poly) + 1, 0);

            foreach ($poly as $index => $coefficient) {
                $next[$index]     ^= self::gfMultiply($coefficient, self::$expTable[$i]);
                $next[$index + 1] ^= $coefficient;
            }

            $poly = $next;
        }

        return array_reverse($poly);
    }

    /** @param int[] $data @return int[] */
    private static function reedSolomon(array $data, int $eccCount): array
    {
        self::initGaloisTables();

        $generator = self::generatorPolynomial($eccCount);
        $remainder = array_fill(0, $eccCount, 0);

        foreach ($data as $byte) {
            $factor = $byte ^ $remainder[0];
            array_shift($remainder);
            $remainder[] = 0;

            for ($i = 0; $i < $eccCount; $i++) {
                $remainder[$i] ^= self::gfMultiply($generator[$i + 1] ?? 0, $factor);
            }
        }

        return $remainder;
    }

    // =====================================================================
    // Matrix construction
    // =====================================================================

    private static function placeFunctionPatterns(array &$modules, array &$reserved, int $version, int $size): void
    {
        // Finder patterns with their separators.
        foreach ([[0, 0], [$size - 7, 0], [0, $size - 7]] as [$fx, $fy]) {
            for ($y = -1; $y <= 7; $y++) {
                for ($x = -1; $x <= 7; $x++) {
                    $px = $fx + $x;
                    $py = $fy + $y;

                    if ($px < 0 || $py < 0 || $px >= $size || $py >= $size) {
                        continue;
                    }

                    $inRing   = ($x === 0 || $x === 6) && $y >= 0 && $y <= 6;
                    $inRing   = $inRing || (($y === 0 || $y === 6) && $x >= 0 && $x <= 6);
                    $inCentre = $x >= 2 && $x <= 4 && $y >= 2 && $y <= 4;

                    $modules[$py][$px]  = $inRing || $inCentre;
                    $reserved[$py][$px] = true;
                }
            }
        }

        // Timing patterns.
        for ($i = 8; $i < $size - 8; $i++) {
            $dark = $i % 2 === 0;

            $modules[6][$i]  = $dark;
            $reserved[6][$i] = true;
            $modules[$i][6]  = $dark;
            $reserved[$i][6] = true;
        }

        // Alignment patterns.
        $centres = self::ALIGNMENT[$version];
        foreach ($centres as $cy) {
            foreach ($centres as $cx) {
                // Skip the three positions that collide with finder patterns.
                if (($cx === 6 && $cy === 6)
                    || ($cx === 6 && $cy === $size - 7)
                    || ($cx === $size - 7 && $cy === 6)) {
                    continue;
                }

                for ($y = -2; $y <= 2; $y++) {
                    for ($x = -2; $x <= 2; $x++) {
                        $dark = max(abs($x), abs($y)) !== 1;

                        $modules[$cy + $y][$cx + $x]  = $dark;
                        $reserved[$cy + $y][$cx + $x] = true;
                    }
                }
            }
        }

        // Dark module.
        $modules[$size - 8][8]  = true;
        $reserved[$size - 8][8] = true;

        // Reserve the format information areas.
        for ($i = 0; $i <= 8; $i++) {
            if ($i !== 6) {
                $reserved[8][$i]  = true;
                $reserved[$i][8]  = true;
            }
        }
        for ($i = 0; $i < 8; $i++) {
            $reserved[8][$size - 1 - $i]  = true;
            $reserved[$size - 1 - $i][8]  = true;
        }

        // Reserve the version information areas.
        if ($version >= 7) {
            for ($i = 0; $i < 6; $i++) {
                for ($j = 0; $j < 3; $j++) {
                    $reserved[$size - 11 + $j][$i] = true;
                    $reserved[$i][$size - 11 + $j] = true;
                }
            }
        }
    }

    /** @param int[] $codewords */
    private static function placeData(array &$modules, array $reserved, array $codewords, int $size): void
    {
        $bits = '';
        foreach ($codewords as $codeword) {
            $bits .= str_pad(decbin($codeword), 8, '0', STR_PAD_LEFT);
        }

        $index     = 0;
        $length    = strlen($bits);
        $direction = -1; // upwards
        $row       = $size - 1;

        for ($column = $size - 1; $column > 0; $column -= 2) {
            // Column 6 is the vertical timing pattern and is skipped entirely.
            if ($column === 6) {
                $column--;
            }

            while (true) {
                foreach ([0, 1] as $offset) {
                    $x = $column - $offset;

                    if (!$reserved[$row][$x]) {
                        $modules[$row][$x] = $index < $length ? $bits[$index] === '1' : false;
                        $index++;
                    }
                }

                $row += $direction;

                if ($row < 0 || $row >= $size) {
                    $row      -= $direction;
                    $direction = -$direction;
                    break;
                }
            }
        }
    }

    private static function applyMask(array $modules, array $reserved, int $mask, int $size): array
    {
        for ($y = 0; $y < $size; $y++) {
            for ($x = 0; $x < $size; $x++) {
                if ($reserved[$y][$x]) {
                    continue;
                }

                if (self::maskCondition($mask, $y, $x)) {
                    $modules[$y][$x] = !$modules[$y][$x];
                }
            }
        }

        return $modules;
    }

    private static function maskCondition(int $mask, int $i, int $j): bool
    {
        return match ($mask) {
            0 => ($i + $j) % 2 === 0,
            1 => $i % 2 === 0,
            2 => $j % 3 === 0,
            3 => ($i + $j) % 3 === 0,
            4 => (intdiv($i, 2) + intdiv($j, 3)) % 2 === 0,
            5 => (($i * $j) % 2) + (($i * $j) % 3) === 0,
            6 => ((($i * $j) % 2) + (($i * $j) % 3)) % 2 === 0,
            7 => ((($i + $j) % 2) + (($i * $j) % 3)) % 2 === 0,
            default => false,
        };
    }

    private static function placeFormatInfo(array &$modules, string $ecc, int $mask, int $size): void
    {
        $data      = (self::ECC_INDICATOR[$ecc] << 3) | $mask;
        $remainder = $data << 10;

        for ($i = 14; $i >= 10; $i--) {
            if ((($remainder >> $i) & 1) === 1) {
                $remainder ^= 0b10100110111 << ($i - 10);
            }
        }

        $format = (($data << 10) | $remainder) ^ 0b101010000010010;

        for ($i = 0; $i < 15; $i++) {
            $bit = (($format >> $i) & 1) === 1;

            // Copy 1 — around the top-left finder.
            if ($i < 6) {
                $modules[8][$i] = $bit;
            } elseif ($i === 6) {
                $modules[8][7] = $bit;
            } elseif ($i === 7) {
                $modules[8][8] = $bit;
            } elseif ($i === 8) {
                $modules[7][8] = $bit;
            } else {
                $modules[14 - $i][8] = $bit;
            }

            // Copy 2 — split between the other two finders.
            if ($i < 8) {
                $modules[$size - 1 - $i][8] = $bit;
            } else {
                $modules[8][$size - 15 + $i] = $bit;
            }
        }
    }

    private static function placeVersionInfo(array &$modules, int $version, int $size): void
    {
        $word = self::VERSION_INFO[$version] ?? null;
        if ($word === null) {
            return;
        }

        for ($i = 0; $i < 18; $i++) {
            $bit = (($word >> $i) & 1) === 1;
            $x   = intdiv($i, 3);
            $y   = $i % 3;

            $modules[$size - 11 + $y][$x] = $bit;
            $modules[$x][$size - 11 + $y] = $bit;
        }
    }

    // =====================================================================
    // Mask penalty scoring (ISO/IEC 18004 §8.8.2)
    // =====================================================================

    private static function penalty(array $m, int $size): int
    {
        $score = 0;

        // Rule 1 — runs of five or more same-coloured modules in a line.
        for ($y = 0; $y < $size; $y++) {
            $runColour = null;
            $runLength = 0;

            for ($x = 0; $x < $size; $x++) {
                if ($m[$y][$x] === $runColour) {
                    $runLength++;
                } else {
                    if ($runLength >= 5) {
                        $score += 3 + ($runLength - 5);
                    }
                    $runColour = $m[$y][$x];
                    $runLength = 1;
                }
            }
            if ($runLength >= 5) {
                $score += 3 + ($runLength - 5);
            }
        }

        for ($x = 0; $x < $size; $x++) {
            $runColour = null;
            $runLength = 0;

            for ($y = 0; $y < $size; $y++) {
                if ($m[$y][$x] === $runColour) {
                    $runLength++;
                } else {
                    if ($runLength >= 5) {
                        $score += 3 + ($runLength - 5);
                    }
                    $runColour = $m[$y][$x];
                    $runLength = 1;
                }
            }
            if ($runLength >= 5) {
                $score += 3 + ($runLength - 5);
            }
        }

        // Rule 2 — 2×2 blocks of one colour.
        for ($y = 0; $y < $size - 1; $y++) {
            for ($x = 0; $x < $size - 1; $x++) {
                $value = $m[$y][$x];
                if ($value === $m[$y][$x + 1] && $value === $m[$y + 1][$x] && $value === $m[$y + 1][$x + 1]) {
                    $score += 3;
                }
            }
        }

        // Rule 3 — the 1:1:3:1:1 finder-like pattern with four light modules.
        $patternA = [true, false, true, true, true, false, true, false, false, false, false];
        $patternB = [false, false, false, false, true, false, true, true, true, false, true];

        for ($y = 0; $y < $size; $y++) {
            for ($x = 0; $x <= $size - 11; $x++) {
                $rowSlice = array_slice($m[$y], $x, 11);
                if ($rowSlice === $patternA || $rowSlice === $patternB) {
                    $score += 40;
                }
            }
        }

        for ($x = 0; $x < $size; $x++) {
            for ($y = 0; $y <= $size - 11; $y++) {
                $columnSlice = [];
                for ($k = 0; $k < 11; $k++) {
                    $columnSlice[] = $m[$y + $k][$x];
                }
                if ($columnSlice === $patternA || $columnSlice === $patternB) {
                    $score += 40;
                }
            }
        }

        // Rule 4 — deviation from a 50/50 balance of dark and light.
        $dark = 0;
        foreach ($m as $row) {
            foreach ($row as $value) {
                if ($value) {
                    $dark++;
                }
            }
        }

        $percent = ($dark * 100) / ($size * $size);
        $score  += (int) (abs($percent - 50) / 5) * 10;

        return $score;
    }
}
