<?php
declare(strict_types=1);

namespace App\Support;

/**
 * Lightweight PDF writer for the reports module.
 *
 * Produces valid PDF 1.4 documents using the standard Type 1 base fonts
 * (Helvetica family, WinAnsi encoding), which every reader has built in — so the
 * files are small and no font licensing or embedding is involved.
 *
 * Written in-house in place of Dompdf because this deployment has no Composer
 * access. It covers what executive reports need: multi-page flow, headings,
 * paragraphs, key/value blocks, ruled tables with wrapped cells, running
 * headers and footers, and page numbering.
 */
final class Pdf
{
    public const A4_WIDTH  = 595.28;
    public const A4_HEIGHT = 841.89;

    private const FONT_HELVETICA      = 'F1';
    private const FONT_HELVETICA_BOLD = 'F2';
    private const FONT_HELVETICA_OBL  = 'F3';

    private float $pageWidth;
    private float $pageHeight;
    private float $marginTop    = 108.0;
    private float $marginBottom = 64.0;
    private float $marginLeft   = 48.0;
    private float $marginRight  = 48.0;

    private array $pages = [];
    private string $buffer = '';
    private float $cursorY;
    private int $pageNumber = 0;

    private string $title       = 'Report';
    private string $subtitle    = '';
    private string $institution = 'Valley View University';
    private string $office      = 'Office of the Vice-Chancellor';
    private string $footerNote  = '';

    /** Brand colours, expressed as PDF RGB in the 0–1 range. */
    private const INK        = [0.16, 0.20, 0.27];
    private const NAVY       = [0.07, 0.19, 0.36];
    private const GOLD       = [0.69, 0.55, 0.25];
    private const MUTED      = [0.42, 0.48, 0.56];
    private const RULE       = [0.85, 0.88, 0.92];
    private const ROW_TINT   = [0.968, 0.976, 0.984];

    public function __construct(string $orientation = 'portrait')
    {
        if (strtolower($orientation) === 'landscape') {
            $this->pageWidth  = self::A4_HEIGHT;
            $this->pageHeight = self::A4_WIDTH;
        } else {
            $this->pageWidth  = self::A4_WIDTH;
            $this->pageHeight = self::A4_HEIGHT;
        }

        $this->cursorY = $this->pageHeight - $this->marginTop;
    }

    // ------------------------------------------------------------- metadata

    public function setHeading(string $title, string $subtitle = ''): self
    {
        $this->title    = $title;
        $this->subtitle = $subtitle;

        return $this;
    }

    public function setInstitution(string $institution, string $office): self
    {
        $this->institution = $institution;
        $this->office      = $office;

        return $this;
    }

    public function setFooterNote(string $note): self
    {
        $this->footerNote = $note;

        return $this;
    }

    // ---------------------------------------------------------------- layout

    private function contentWidth(): float
    {
        return $this->pageWidth - $this->marginLeft - $this->marginRight;
    }

    private function startPage(): void
    {
        if ($this->buffer !== '') {
            $this->finishPage();
        }

        $this->pageNumber++;
        $this->buffer  = '';
        $this->cursorY = $this->pageHeight - $this->marginTop;

        $this->drawMasthead();
    }

    private function finishPage(): void
    {
        $this->drawFooter();
        $this->pages[] = $this->buffer;
        $this->buffer  = '';
    }

    private function ensureSpace(float $needed): void
    {
        if ($this->pageNumber === 0) {
            $this->startPage();

            return;
        }

        if ($this->cursorY - $needed < $this->marginBottom) {
            $this->startPage();
        }
    }

    private function drawMasthead(): void
    {
        $top = $this->pageHeight - 44;

        $this->text($this->institution, $this->marginLeft, $top, 11.5, self::FONT_HELVETICA_BOLD, self::NAVY, 0.7);
        $this->text($this->office, $this->marginLeft, $top - 14, 9, self::FONT_HELVETICA, self::MUTED, 0.3);

        $stamp = 'Generated ' . gmdate('j M Y H:i') . ' UTC';
        $this->textRight($stamp, $this->pageWidth - $this->marginRight, $top - 14, 8, self::FONT_HELVETICA, self::MUTED);

        // Gold rule under the masthead.
        $this->rect($this->marginLeft, $top - 26, $this->contentWidth(), 1.6, self::GOLD);

        if ($this->pageNumber === 1) {
            $this->text($this->title, $this->marginLeft, $top - 52, 16, self::FONT_HELVETICA_BOLD, self::INK);

            if ($this->subtitle !== '') {
                $this->text($this->subtitle, $this->marginLeft, $top - 68, 9.5, self::FONT_HELVETICA, self::MUTED);
                $this->cursorY = $top - 92;
            } else {
                $this->cursorY = $top - 78;
            }
        } else {
            $this->text($this->title, $this->marginLeft, $top - 46, 10, self::FONT_HELVETICA_OBL, self::MUTED);
            $this->cursorY = $top - 64;
        }
    }

    private function drawFooter(): void
    {
        $y = 38.0;

        $this->rect($this->marginLeft, $y + 14, $this->contentWidth(), 0.6, self::RULE);

        $left = $this->footerNote !== '' ? $this->footerNote : $this->office . ' · ' . $this->institution;
        $this->text($left, $this->marginLeft, $y, 7.5, self::FONT_HELVETICA, self::MUTED);

        // Placeholder replaced with the final total once every page exists.
        $this->textRight('Page ' . $this->pageNumber . ' of {{TOTAL_PAGES}}', $this->pageWidth - $this->marginRight, $y, 7.5, self::FONT_HELVETICA, self::MUTED);
    }

    // -------------------------------------------------------------- content

    public function heading(string $text, float $size = 12.5): self
    {
        $this->ensureSpace(34);
        $this->cursorY -= 8;
        $this->text(strtoupper($text), $this->marginLeft, $this->cursorY, $size - 2.5, self::FONT_HELVETICA_BOLD, self::NAVY, 0.6);
        $this->cursorY -= 6;
        $this->rect($this->marginLeft, $this->cursorY, $this->contentWidth(), 0.6, self::RULE);
        $this->cursorY -= 14;

        return $this;
    }

    public function paragraph(string $text, float $size = 9.5, float $leading = 13.5): self
    {
        foreach ($this->wrap($text, $this->contentWidth(), $size, self::FONT_HELVETICA) as $line) {
            $this->ensureSpace($leading);
            $this->text($line, $this->marginLeft, $this->cursorY, $size, self::FONT_HELVETICA, self::INK);
            $this->cursorY -= $leading;
        }

        $this->cursorY -= 4;

        return $this;
    }

    public function spacer(float $height = 10): self
    {
        $this->ensureSpace($height);
        $this->cursorY -= $height;

        return $this;
    }

    /**
     * A row of summary figures, e.g. Total 128 | Confirmed 74 | Cancelled 9.
     *
     * @param array<string, string|int> $pairs
     */
    public function statRow(array $pairs, int $perRow = 4): self
    {
        $chunks = array_chunk($pairs, $perRow, true);

        foreach ($chunks as $chunk) {
            $this->ensureSpace(46);
            $columnWidth = $this->contentWidth() / max(1, count($chunk));
            $x           = $this->marginLeft;
            $top         = $this->cursorY;

            foreach ($chunk as $label => $value) {
                $this->rect($x, $top - 34, $columnWidth - 8, 34, self::ROW_TINT);
                $this->rect($x, $top - 34, 1.8, 34, self::NAVY);

                $this->text(strtoupper((string) $label), $x + 10, $top - 13, 7, self::FONT_HELVETICA_BOLD, self::MUTED, 0.5);
                $this->text((string) $value, $x + 10, $top - 28, 13, self::FONT_HELVETICA_BOLD, self::INK);

                $x += $columnWidth;
            }

            $this->cursorY = $top - 46;
        }

        return $this;
    }

    /** @param array<string, string> $rows label => value */
    public function definitionList(array $rows, float $labelWidth = 150): self
    {
        foreach ($rows as $label => $value) {
            $lines = $this->wrap((string) $value, $this->contentWidth() - $labelWidth - 10, 9.5, self::FONT_HELVETICA);
            $need  = max(14.0, count($lines) * 13.0 + 3);

            $this->ensureSpace($need);

            $this->text((string) $label, $this->marginLeft, $this->cursorY, 8.5, self::FONT_HELVETICA_BOLD, self::MUTED);

            $y = $this->cursorY;
            foreach ($lines as $line) {
                $this->text($line, $this->marginLeft + $labelWidth, $y, 9.5, self::FONT_HELVETICA, self::INK);
                $y -= 13;
            }

            $this->cursorY -= $need;
        }

        $this->cursorY -= 4;

        return $this;
    }

    /**
     * Ruled table with wrapped cells and a repeating header row.
     *
     * @param string[]        $headers
     * @param array<int, array<int, string|int|null>> $rows
     * @param float[]|null    $widths  relative weights; defaults to equal columns
     * @param string[]|null   $align   'left' | 'right' | 'centre' per column
     */
    public function table(array $headers, array $rows, ?array $widths = null, ?array $align = null): self
    {
        $columns = count($headers);
        if ($columns === 0) {
            return $this;
        }

        $weights = $widths ?? array_fill(0, $columns, 1.0);
        $total   = array_sum($weights) ?: 1;
        $sizes   = array_map(fn (float $w): float => ($w / $total) * $this->contentWidth(), $weights);
        $align   = $align ?? array_fill(0, $columns, 'left');

        $this->ensureSpace(48);
        $this->tableHeader($headers, $sizes, $align);

        $stripe = false;

        foreach ($rows as $row) {
            $cells  = [];
            $height = 0.0;

            for ($i = 0; $i < $columns; $i++) {
                $lines    = $this->wrap((string) ($row[$i] ?? ''), $sizes[$i] - 12, 8.5, self::FONT_HELVETICA);
                $cells[]  = $lines;
                $height   = max($height, count($lines) * 11.5);
            }

            $height = max(18.0, $height + 7);

            if ($this->cursorY - $height < $this->marginBottom) {
                $this->startPage();
                $this->tableHeader($headers, $sizes, $align);
                $stripe = false;
            }

            $top = $this->cursorY;

            if ($stripe) {
                $this->rect($this->marginLeft, $top - $height, $this->contentWidth(), $height, self::ROW_TINT);
            }

            $x = $this->marginLeft;
            for ($i = 0; $i < $columns; $i++) {
                $y = $top - 12;
                foreach ($cells[$i] as $line) {
                    $this->cellText($line, $x, $y, $sizes[$i], $align[$i] ?? 'left', 8.5, self::FONT_HELVETICA, self::INK);
                    $y -= 11.5;
                }
                $x += $sizes[$i];
            }

            $this->rect($this->marginLeft, $top - $height, $this->contentWidth(), 0.5, self::RULE);
            $this->cursorY = $top - $height;
            $stripe        = !$stripe;
        }

        $this->cursorY -= 10;

        return $this;
    }

    private function tableHeader(array $headers, array $sizes, array $align): void
    {
        $top    = $this->cursorY;
        $height = 20.0;

        $this->rect($this->marginLeft, $top - $height, $this->contentWidth(), $height, self::NAVY);

        $x = $this->marginLeft;
        foreach ($headers as $i => $header) {
            $this->cellText(
                strtoupper((string) $header),
                $x,
                $top - 13.5,
                $sizes[$i],
                $align[$i] ?? 'left',
                7.5,
                self::FONT_HELVETICA_BOLD,
                [1, 1, 1],
                0.5
            );
            $x += $sizes[$i];
        }

        $this->cursorY = $top - $height;
    }

    /** Simple horizontal bar chart — enough for report trends, no images needed. */
    public function barChart(array $data, float $height = 0, string $valueSuffix = ''): self
    {
        if ($data === []) {
            return $this;
        }

        $max      = max(1, max(array_map('intval', array_values($data))));
        $barSpace = 16.0;
        $needed   = count($data) * $barSpace + 12;

        $this->ensureSpace(min($needed, 300));

        $labelWidth = 140.0;
        $trackWidth = $this->contentWidth() - $labelWidth - 46;

        foreach ($data as $label => $value) {
            if ($this->cursorY - $barSpace < $this->marginBottom) {
                $this->startPage();
            }

            $value = (int) $value;
            $y     = $this->cursorY - 11;

            $this->text($this->truncate((string) $label, $labelWidth - 8, 8.5, self::FONT_HELVETICA), $this->marginLeft, $y, 8.5, self::FONT_HELVETICA, self::INK);

            $this->rect($this->marginLeft + $labelWidth, $y - 1.5, $trackWidth, 8, [0.93, 0.95, 0.97]);

            $barWidth = $max > 0 ? ($value / $max) * $trackWidth : 0;
            if ($barWidth > 0.6) {
                $this->rect($this->marginLeft + $labelWidth, $y - 1.5, $barWidth, 8, self::NAVY);
            }

            $this->text((string) $value . $valueSuffix, $this->marginLeft + $labelWidth + $trackWidth + 8, $y, 8.5, self::FONT_HELVETICA_BOLD, self::INK);

            $this->cursorY -= $barSpace;
        }

        $this->cursorY -= 8;

        return $this;
    }

    // ------------------------------------------------------- drawing helpers

    private function text(string $text, float $x, float $y, float $size, string $font, array $rgb, float $charSpace = 0): void
    {
        $this->buffer .= sprintf(
            "BT\n%.3f %.3f %.3f rg\n/%s %.2f Tf\n%.2f Tc\n%.2f %.2f Td\n(%s) Tj\nET\n",
            $rgb[0],
            $rgb[1],
            $rgb[2],
            $font,
            $size,
            $charSpace,
            $x,
            $y,
            $this->escape($text)
        );
    }

    private function textRight(string $text, float $right, float $y, float $size, string $font, array $rgb): void
    {
        $this->text($text, $right - $this->stringWidth($text, $size, $font), $y, $size, $font, $rgb);
    }

    private function cellText(string $text, float $columnLeft, float $y, float $columnWidth, string $align, float $size, string $font, array $rgb, float $charSpace = 0): void
    {
        $width = $this->stringWidth($text, $size, $font) + ($charSpace * max(0, mb_strlen($text) - 1));

        $x = match ($align) {
            'right'  => $columnLeft + $columnWidth - 6 - $width,
            'centre' => $columnLeft + (($columnWidth - $width) / 2),
            default  => $columnLeft + 6,
        };

        $this->text($text, $x, $y, $size, $font, $rgb, $charSpace);
    }

    private function rect(float $x, float $y, float $width, float $height, array $rgb): void
    {
        $this->buffer .= sprintf(
            "%.3f %.3f %.3f rg\n%.2f %.2f %.2f %.2f re f\n",
            $rgb[0],
            $rgb[1],
            $rgb[2],
            $x,
            $y,
            $width,
            $height
        );
    }

    // ---------------------------------------------------- text measurement

    /** Advance widths for the base-14 Helvetica faces, in 1/1000 em. */
    private const WIDTHS_REGULAR = [
        32 => 278, 33 => 278, 34 => 355, 35 => 556, 36 => 556, 37 => 889, 38 => 667, 39 => 191,
        40 => 333, 41 => 333, 42 => 389, 43 => 584, 44 => 278, 45 => 333, 46 => 278, 47 => 278,
        48 => 556, 49 => 556, 50 => 556, 51 => 556, 52 => 556, 53 => 556, 54 => 556, 55 => 556,
        56 => 556, 57 => 556, 58 => 278, 59 => 278, 60 => 584, 61 => 584, 62 => 584, 63 => 556,
        64 => 1015, 65 => 667, 66 => 667, 67 => 722, 68 => 722, 69 => 667, 70 => 611, 71 => 778,
        72 => 722, 73 => 278, 74 => 500, 75 => 667, 76 => 556, 77 => 833, 78 => 722, 79 => 778,
        80 => 667, 81 => 778, 82 => 722, 83 => 667, 84 => 611, 85 => 722, 86 => 667, 87 => 944,
        88 => 667, 89 => 667, 90 => 611, 91 => 278, 92 => 278, 93 => 278, 94 => 469, 95 => 556,
        96 => 333, 97 => 556, 98 => 556, 99 => 500, 100 => 556, 101 => 556, 102 => 278, 103 => 556,
        104 => 556, 105 => 222, 106 => 222, 107 => 500, 108 => 222, 109 => 833, 110 => 556,
        111 => 556, 112 => 556, 113 => 556, 114 => 333, 115 => 500, 116 => 278, 117 => 556,
        118 => 500, 119 => 722, 120 => 500, 121 => 500, 122 => 500, 123 => 334, 124 => 260,
        125 => 334, 126 => 584,
    ];

    private const WIDTHS_BOLD = [
        32 => 278, 33 => 333, 34 => 474, 35 => 556, 36 => 556, 37 => 889, 38 => 722, 39 => 238,
        40 => 333, 41 => 333, 42 => 389, 43 => 584, 44 => 278, 45 => 333, 46 => 278, 47 => 278,
        48 => 556, 49 => 556, 50 => 556, 51 => 556, 52 => 556, 53 => 556, 54 => 556, 55 => 556,
        56 => 556, 57 => 556, 58 => 333, 59 => 333, 60 => 584, 61 => 584, 62 => 584, 63 => 611,
        64 => 975, 65 => 722, 66 => 722, 67 => 722, 68 => 722, 69 => 667, 70 => 611, 71 => 778,
        72 => 722, 73 => 278, 74 => 556, 75 => 722, 76 => 611, 77 => 833, 78 => 722, 79 => 778,
        80 => 667, 81 => 778, 82 => 722, 83 => 667, 84 => 611, 85 => 722, 86 => 667, 87 => 944,
        88 => 667, 89 => 667, 90 => 611, 91 => 333, 92 => 278, 93 => 333, 94 => 584, 95 => 556,
        96 => 333, 97 => 556, 98 => 611, 99 => 556, 100 => 611, 101 => 556, 102 => 333, 103 => 611,
        104 => 611, 105 => 278, 106 => 278, 107 => 556, 108 => 278, 109 => 889, 110 => 611,
        111 => 611, 112 => 611, 113 => 611, 114 => 389, 115 => 556, 116 => 333, 117 => 611,
        118 => 556, 119 => 778, 120 => 556, 121 => 556, 122 => 500, 123 => 389, 124 => 280,
        125 => 389, 126 => 584,
    ];

    public function stringWidth(string $text, float $size, string $font = self::FONT_HELVETICA): float
    {
        $table = $font === self::FONT_HELVETICA_BOLD ? self::WIDTHS_BOLD : self::WIDTHS_REGULAR;
        $text  = $this->toWinAnsi($text);
        $width = 0;

        for ($i = 0, $n = strlen($text); $i < $n; $i++) {
            $width += $table[ord($text[$i])] ?? 556;
        }

        return ($width / 1000) * $size;
    }

    /** @return string[] */
    private function wrap(string $text, float $maxWidth, float $size, string $font): array
    {
        $text = str_replace(["\r\n", "\r"], "\n", trim($text));

        if ($text === '') {
            return [''];
        }

        $lines = [];

        foreach (explode("\n", $text) as $paragraph) {
            $words   = preg_split('/\s+/', trim($paragraph)) ?: [];
            $current = '';

            foreach ($words as $word) {
                $candidate = $current === '' ? $word : $current . ' ' . $word;

                if ($this->stringWidth($candidate, $size, $font) <= $maxWidth) {
                    $current = $candidate;
                    continue;
                }

                if ($current !== '') {
                    $lines[] = $current;
                }

                // Break a single over-long word.
                while ($this->stringWidth($word, $size, $font) > $maxWidth && mb_strlen($word) > 1) {
                    $cut = mb_strlen($word);
                    while ($cut > 1 && $this->stringWidth(mb_substr($word, 0, $cut), $size, $font) > $maxWidth) {
                        $cut--;
                    }
                    $lines[] = mb_substr($word, 0, $cut);
                    $word    = mb_substr($word, $cut);
                }

                $current = $word;
            }

            $lines[] = $current;
        }

        return $lines === [] ? [''] : $lines;
    }

    private function truncate(string $text, float $maxWidth, float $size, string $font): string
    {
        if ($this->stringWidth($text, $size, $font) <= $maxWidth) {
            return $text;
        }

        while (mb_strlen($text) > 1 && $this->stringWidth($text . '…', $size, $font) > $maxWidth) {
            $text = mb_substr($text, 0, -1);
        }

        return rtrim($text) . '...';
    }

    // ------------------------------------------------------------- encoding

    private function toWinAnsi(string $text): string
    {
        // Normalise typographic characters the base fonts do not carry.
        $text = str_replace(
            ['—', '–', '‘', '’', '“', '”', '…', '·', '•', '₵', '→', '×', '≥', '≤', '🔒'],
            ['-', '-', "'", "'", '"', '"', '...', '-', '*', 'GHS ', '->', 'x', '>=', '<=', '[private]'],
            $text
        );

        $converted = @iconv('UTF-8', 'Windows-1252//TRANSLIT', $text);

        return $converted === false ? preg_replace('/[^\x20-\x7E]/', '?', $text) ?? '' : $converted;
    }

    private function escape(string $text): string
    {
        return str_replace(['\\', '(', ')', "\r", "\n"], ['\\\\', '\\(', '\\)', '', ''], $this->toWinAnsi($text));
    }

    // --------------------------------------------------------------- output

    public function output(): string
    {
        if ($this->pageNumber === 0) {
            $this->startPage();
        }

        $this->finishPage();

        $totalPages = count($this->pages);
        $this->pages = array_map(
            static fn (string $page): string => str_replace('{{TOTAL_PAGES}}', (string) $totalPages, $page),
            $this->pages
        );

        $objects = [];

        // 1 Catalog, 2 Pages, 3..5 Fonts, 6 Info, then page/content pairs.
        $fontRegular = 3;
        $fontBold    = 4;
        $fontOblique = 5;
        $infoObject  = 6;
        $firstPage   = 7;

        $pageObjectIds = [];
        for ($i = 0; $i < $totalPages; $i++) {
            $pageObjectIds[] = $firstPage + ($i * 2);
        }

        $objects[1] = "<< /Type /Catalog /Pages 2 0 R >>";

        $kids = implode(' ', array_map(static fn (int $id): string => $id . ' 0 R', $pageObjectIds));
        $objects[2] = sprintf(
            "<< /Type /Pages /Count %d /Kids [%s] >>",
            $totalPages,
            $kids
        );

        $objects[$fontRegular] = "<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>";
        $objects[$fontBold]    = "<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>";
        $objects[$fontOblique] = "<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Oblique /Encoding /WinAnsiEncoding >>";

        $objects[$infoObject] = sprintf(
            "<< /Title (%s) /Author (%s) /Subject (%s) /Creator (%s) /Producer (VVU EAMS PDF writer) /CreationDate (D:%s) >>",
            $this->escape($this->title),
            $this->escape($this->office . ', ' . $this->institution),
            $this->escape($this->subtitle),
            $this->escape($this->institution . ' Executive Appointment Management System'),
            gmdate('YmdHis') . 'Z'
        );

        foreach ($this->pages as $index => $content) {
            $pageId    = $firstPage + ($index * 2);
            $contentId = $pageId + 1;

            $objects[$pageId] = sprintf(
                "<< /Type /Page /Parent 2 0 R /MediaBox [0 0 %.2f %.2f] "
                . "/Resources << /Font << /%s %d 0 R /%s %d 0 R /%s %d 0 R >> >> /Contents %d 0 R >>",
                $this->pageWidth,
                $this->pageHeight,
                self::FONT_HELVETICA,
                $fontRegular,
                self::FONT_HELVETICA_BOLD,
                $fontBold,
                self::FONT_HELVETICA_OBL,
                $fontOblique,
                $contentId
            );

            $objects[$contentId] = sprintf(
                "<< /Length %d >>\nstream\n%s\nendstream",
                strlen($content),
                $content
            );
        }

        ksort($objects);

        $pdf     = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
        $offsets = [];

        foreach ($objects as $id => $body) {
            $offsets[$id] = strlen($pdf);
            $pdf         .= $id . " 0 obj\n" . $body . "\nendobj\n";
        }

        $xrefOffset = strlen($pdf);
        $maxId      = max(array_keys($objects));

        $pdf .= "xref\n0 " . ($maxId + 1) . "\n";
        $pdf .= "0000000000 65535 f \n";

        for ($id = 1; $id <= $maxId; $id++) {
            $pdf .= isset($offsets[$id])
                ? sprintf("%010d 00000 n \n", $offsets[$id])
                : "0000000000 65535 f \n";
        }

        $pdf .= sprintf(
            "trailer\n<< /Size %d /Root 1 0 R /Info %d 0 R >>\nstartxref\n%d\n%%%%EOF",
            $maxId + 1,
            $infoObject,
            $xrefOffset
        );

        return $pdf;
    }
}
