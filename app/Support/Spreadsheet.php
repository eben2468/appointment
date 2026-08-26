<?php
declare(strict_types=1);

namespace App\Support;

/**
 * Export writer for the reports module: real .xlsx workbooks and CSV.
 *
 * Replaces PhpSpreadsheet, which is unavailable here (no Composer, and the PHP
 * `zip` extension is off). The workbook is assembled as OOXML parts and packed
 * with App\Support\Zip, so Excel, LibreOffice and Google Sheets all open it
 * natively — no format warnings, no CSV fallback.
 */
final class Spreadsheet
{
    /** @var array<int, array{name:string,headers:string[],rows:array,widths:array,title:?string,note:?string}> */
    private array $sheets = [];

    /**
     * @param string[] $headers
     * @param array<int, array<int, string|int|float|null>> $rows
     * @param float[]  $widths  column widths in characters
     */
    public function addSheet(
        string $name,
        array $headers,
        array $rows,
        array $widths = [],
        ?string $title = null,
        ?string $note = null
    ): self {
        $this->sheets[] = [
            'name'    => self::safeSheetName($name, count($this->sheets) + 1),
            'headers' => $headers,
            'rows'    => $rows,
            'widths'  => $widths,
            'title'   => $title,
            'note'    => $note,
        ];

        return $this;
    }

    public function hasSheets(): bool
    {
        return $this->sheets !== [];
    }

    // ------------------------------------------------------------------ xlsx

    public function xlsx(): string
    {
        if ($this->sheets === []) {
            $this->addSheet('Sheet1', ['No data'], []);
        }

        $zip = new Zip();

        $zip->add('[Content_Types].xml', $this->contentTypes());
        $zip->add('_rels/.rels', $this->rootRels());
        $zip->add('docProps/app.xml', $this->appProps());
        $zip->add('docProps/core.xml', $this->coreProps());
        $zip->add('xl/workbook.xml', $this->workbook());
        $zip->add('xl/_rels/workbook.xml.rels', $this->workbookRels());
        $zip->add('xl/styles.xml', $this->styles());

        foreach ($this->sheets as $index => $sheet) {
            $zip->add('xl/worksheets/sheet' . ($index + 1) . '.xml', $this->worksheet($sheet));
        }

        return $zip->output();
    }

    private function contentTypes(): string
    {
        $overrides = '';
        foreach ($this->sheets as $index => $_) {
            $overrides .= sprintf(
                '<Override PartName="/xl/worksheets/sheet%d.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>',
                $index + 1
            );
        }

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            . '<Default Extension="xml" ContentType="application/xml"/>'
            . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            . '<Override PartName="/docProps/core.xml" ContentType="application/vnd.openxmlformats-package.core-properties+xml"/>'
            . '<Override PartName="/docProps/app.xml" ContentType="application/vnd.openxmlformats-officedocument.extended-properties+xml"/>'
            . $overrides
            . '</Types>';
    }

    private function rootRels(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            . '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/package/2006/relationships/metadata/core-properties" Target="docProps/core.xml"/>'
            . '<Relationship Id="rId3" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/extended-properties" Target="docProps/app.xml"/>'
            . '</Relationships>';
    }

    private function coreProps(): string
    {
        $now = gmdate('Y-m-d\TH:i:s\Z');

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<cp:coreProperties xmlns:cp="http://schemas.openxmlformats.org/package/2006/metadata/core-properties" '
            . 'xmlns:dc="http://purl.org/dc/elements/1.1/" xmlns:dcterms="http://purl.org/dc/terms/" '
            . 'xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance">'
            . '<dc:title>' . self::xml($this->sheets[0]['title'] ?? 'Report') . '</dc:title>'
            . '<dc:creator>Office of the Vice-Chancellor</dc:creator>'
            . '<cp:lastModifiedBy>Executive Appointment Management System</cp:lastModifiedBy>'
            . '<dcterms:created xsi:type="dcterms:W3CDTF">' . $now . '</dcterms:created>'
            . '<dcterms:modified xsi:type="dcterms:W3CDTF">' . $now . '</dcterms:modified>'
            . '</cp:coreProperties>';
    }

    private function appProps(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Properties xmlns="http://schemas.openxmlformats.org/officeDocument/2006/extended-properties" '
            . 'xmlns:vt="http://schemas.openxmlformats.org/officeDocument/2006/docPropsVTypes">'
            . '<Application>VVU EAMS</Application><Company>Valley View University</Company>'
            . '</Properties>';
    }

    private function workbook(): string
    {
        $sheets = '';
        foreach ($this->sheets as $index => $sheet) {
            $sheets .= sprintf(
                '<sheet name="%s" sheetId="%d" r:id="rId%d"/>',
                self::xml($sheet['name']),
                $index + 1,
                $index + 1
            );
        }

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" '
            . 'xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . '<sheets>' . $sheets . '</sheets></workbook>';
    }

    private function workbookRels(): string
    {
        $rels = '';
        foreach ($this->sheets as $index => $_) {
            $rels .= sprintf(
                '<Relationship Id="rId%d" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet%d.xml"/>',
                $index + 1,
                $index + 1
            );
        }

        $next = count($this->sheets) + 1;
        $rels .= sprintf(
            '<Relationship Id="rId%d" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>',
            $next
        );

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . $rels . '</Relationships>';
    }

    /**
     * Style indices used below:
     *   0 body text   1 column header   2 report title   3 caption/note
     *   4 numeric right-aligned
     */
    private function styles(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<fonts count="4">'
            . '<font><sz val="11"/><name val="Calibri"/><color rgb="FF1F2937"/></font>'
            . '<font><b/><sz val="11"/><name val="Calibri"/><color rgb="FFFFFFFF"/></font>'
            . '<font><b/><sz val="14"/><name val="Calibri"/><color rgb="FF12305C"/></font>'
            . '<font><i/><sz val="9"/><name val="Calibri"/><color rgb="FF6B7280"/></font>'
            . '</fonts>'
            . '<fills count="3">'
            . '<fill><patternFill patternType="none"/></fill>'
            . '<fill><patternFill patternType="gray125"/></fill>'
            . '<fill><patternFill patternType="solid"><fgColor rgb="FF12305C"/><bgColor indexed="64"/></patternFill></fill>'
            . '</fills>'
            . '<borders count="2">'
            . '<border><left/><right/><top/><bottom/><diagonal/></border>'
            . '<border><left style="thin"><color rgb="FFD8DEE7"/></left><right style="thin"><color rgb="FFD8DEE7"/></right>'
            . '<top style="thin"><color rgb="FFD8DEE7"/></top><bottom style="thin"><color rgb="FFD8DEE7"/></bottom><diagonal/></border>'
            . '</borders>'
            . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            . '<cellXfs count="5">'
            . '<xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0" applyBorder="1"><alignment vertical="top" wrapText="1"/></xf>'
            . '<xf numFmtId="0" fontId="1" fillId="2" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1"><alignment vertical="center" wrapText="1"/></xf>'
            . '<xf numFmtId="0" fontId="2" fillId="0" borderId="0" xfId="0" applyFont="1"/>'
            . '<xf numFmtId="0" fontId="3" fillId="0" borderId="0" xfId="0" applyFont="1"/>'
            . '<xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0" applyBorder="1"><alignment horizontal="right" vertical="top"/></xf>'
            . '</cellXfs>'
            . '</styleSheet>';
    }

    private function worksheet(array $sheet): string
    {
        $columnCount = max(1, count($sheet['headers']));
        $rowNumber   = 1;
        $xml         = '';

        // Optional report title and note above the table.
        if ($sheet['title'] !== null) {
            $xml .= '<row r="' . $rowNumber . '" ht="21" customHeight="1">'
                . '<c r="A' . $rowNumber . '" s="2" t="inlineStr"><is><t>' . self::xml($sheet['title']) . '</t></is></c>'
                . '</row>';
            $rowNumber++;
        }

        if ($sheet['note'] !== null) {
            $xml .= '<row r="' . $rowNumber . '">'
                . '<c r="A' . $rowNumber . '" s="3" t="inlineStr"><is><t>' . self::xml($sheet['note']) . '</t></is></c>'
                . '</row>';
            $rowNumber++;
        }

        if ($sheet['title'] !== null || $sheet['note'] !== null) {
            $rowNumber++; // blank spacer row
        }

        $headerRow = $rowNumber;

        if ($sheet['headers'] !== []) {
            $xml .= '<row r="' . $rowNumber . '" ht="26" customHeight="1">';
            foreach ($sheet['headers'] as $index => $header) {
                $xml .= sprintf(
                    '<c r="%s%d" s="1" t="inlineStr"><is><t>%s</t></is></c>',
                    self::columnLetter($index),
                    $rowNumber,
                    self::xml((string) $header)
                );
            }
            $xml .= '</row>';
            $rowNumber++;
        }

        foreach ($sheet['rows'] as $row) {
            $xml .= '<row r="' . $rowNumber . '">';

            for ($index = 0; $index < $columnCount; $index++) {
                $value  = $row[$index] ?? '';
                $letter = self::columnLetter($index);

                if ($value === null || $value === '') {
                    $xml .= sprintf('<c r="%s%d" s="0"/>', $letter, $rowNumber);
                    continue;
                }

                if (is_int($value) || is_float($value) || (is_string($value) && preg_match('/^-?\d+(\.\d+)?$/', $value))) {
                    $xml .= sprintf('<c r="%s%d" s="4"><v>%s</v></c>', $letter, $rowNumber, (string) $value);
                    continue;
                }

                $xml .= sprintf(
                    '<c r="%s%d" s="0" t="inlineStr"><is><t xml:space="preserve">%s</t></is></c>',
                    $letter,
                    $rowNumber,
                    self::xml((string) $value)
                );
            }

            $xml .= '</row>';
            $rowNumber++;
        }

        $columns = '';
        foreach (range(0, $columnCount - 1) as $index) {
            $columns .= sprintf(
                '<col min="%d" max="%d" width="%.2f" customWidth="1"/>',
                $index + 1,
                $index + 1,
                (float) ($sheet['widths'][$index] ?? 20)
            );
        }

        $lastColumn = self::columnLetter($columnCount - 1);
        $lastRow    = max($headerRow, $rowNumber - 1);

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<sheetPr><pageSetUpPr fitToPage="1"/></sheetPr>'
            . '<sheetViews><sheetView workbookViewId="0" showGridLines="0">'
            . '<pane ySplit="' . $headerRow . '" topLeftCell="A' . ($headerRow + 1) . '" activePane="bottomLeft" state="frozen"/>'
            . '</sheetView></sheetViews>'
            . '<sheetFormatPr defaultRowHeight="15"/>'
            . '<cols>' . $columns . '</cols>'
            . '<sheetData>' . $xml . '</sheetData>'
            . ($sheet['rows'] !== [] ? '<autoFilter ref="A' . $headerRow . ':' . $lastColumn . $lastRow . '"/>' : '')
            . '<pageMargins left="0.5" right="0.5" top="0.6" bottom="0.6" header="0.3" footer="0.3"/>'
            . '</worksheet>';
    }

    // ------------------------------------------------------------------- csv

    /** UTF-8 CSV with a BOM, so Excel opens accented names correctly. */
    public function csv(int $sheetIndex = 0): string
    {
        $sheet = $this->sheets[$sheetIndex] ?? null;

        if ($sheet === null) {
            return '';
        }

        $handle = fopen('php://temp', 'r+');
        if ($handle === false) {
            return '';
        }

        if ($sheet['headers'] !== []) {
            fputcsv($handle, $sheet['headers']);
        }

        foreach ($sheet['rows'] as $row) {
            fputcsv($handle, array_map(
                static fn ($value): string => $value === null ? '' : (string) $value,
                $row
            ));
        }

        rewind($handle);
        $csv = (string) stream_get_contents($handle);
        fclose($handle);

        return "\xEF\xBB\xBF" . $csv;
    }

    // --------------------------------------------------------------- helpers

    public static function columnLetter(int $index): string
    {
        $letter = '';
        $index++;

        while ($index > 0) {
            $remainder = ($index - 1) % 26;
            $letter    = chr(65 + $remainder) . $letter;
            $index     = intdiv($index - 1, 26);
        }

        return $letter === '' ? 'A' : $letter;
    }

    private static function xml(string $value): string
    {
        // Strip characters XML 1.0 forbids outright.
        $value = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $value) ?? $value;

        return htmlspecialchars($value, ENT_QUOTES | ENT_XML1 | ENT_SUBSTITUTE, 'UTF-8');
    }

    private static function safeSheetName(string $name, int $fallbackIndex): string
    {
        $name = preg_replace('/[\\\\\\/\\?\\*\\[\\]:]/', ' ', $name) ?? $name;
        $name = trim(substr($name, 0, 31));

        return $name !== '' ? $name : 'Sheet' . $fallbackIndex;
    }

    public const MIME_XLSX = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';
    public const MIME_CSV  = 'text/csv; charset=UTF-8';
}
