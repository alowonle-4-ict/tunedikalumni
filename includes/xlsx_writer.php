<?php
/**
 * TUNEDIK — Lightweight pure-PHP XLSX writer (no Composer needed).
 * Produces a real Office Open XML .xlsx file using ZipArchive.
 *
 * Usage:
 *   $xls = new XlsxWriter();
 *   $xls->setTitle('My Report');
 *   $xls->addHeading(['Col A', 'Col B', 'Col C']);
 *   $xls->addRow(['value1', 123.45, '2026-04-01']);
 *   $xls->download('report.xlsx');   // streams to browser
 */
class XlsxWriter
{
    private string $title    = 'Report';
    private array  $rows     = [];
    private array  $colWidths = [];

    public function setTitle(string $title): void
    {
        $this->title = $title;
    }

    /** Add a bold header row. */
    public function addHeading(array $cols): void
    {
        $this->rows[] = ['type' => 'heading', 'data' => $cols];
        // seed column widths from heading text
        foreach ($cols as $i => $col) {
            $this->colWidths[$i] = max($this->colWidths[$i] ?? 10, mb_strlen((string)$col) + 4);
        }
    }

    /** Add a normal data row. */
    public function addRow(array $cols): void
    {
        $this->rows[] = ['type' => 'data', 'data' => $cols];
        foreach ($cols as $i => $col) {
            $len = mb_strlen((string)$col) + 2;
            if ($len > ($this->colWidths[$i] ?? 0)) {
                $this->colWidths[$i] = min($len, 50); // cap at 50
            }
        }
    }

    /** Add a blank separator row. */
    public function addBlank(): void
    {
        $this->rows[] = ['type' => 'blank', 'data' => []];
    }

    /** Stream the xlsx file to the browser and exit. */
    public function download(string $filename): void
    {
        $xlsx = $this->build();

        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment; filename="' . addslashes($filename) . '"');
        header('Content-Length: ' . strlen($xlsx));
        header('Cache-Control: no-cache, no-store');
        header('Pragma: no-cache');

        echo $xlsx;
        exit;
    }

    // ── Internal builders ─────────────────────────────────────

    private function build(): string
    {
        $sheetXml  = $this->buildSheet();
        $stylesXml = $this->buildStyles();

        $tmpFile = tempnam(sys_get_temp_dir(), 'xlsx_');
        $zip     = new ZipArchive();
        $zip->open($tmpFile, ZipArchive::OVERWRITE);

        $zip->addFromString('[Content_Types].xml',  $this->contentTypes());
        $zip->addFromString('_rels/.rels',           $this->rels());
        $zip->addFromString('xl/workbook.xml',       $this->workbook());
        $zip->addFromString('xl/_rels/workbook.xml.rels', $this->workbookRels());
        $zip->addFromString('xl/worksheets/sheet1.xml', $sheetXml);
        $zip->addFromString('xl/styles.xml',         $stylesXml);
        $zip->addFromString('xl/sharedStrings.xml',  $this->sharedStrings());
        $zip->addFromString('docProps/app.xml',      $this->appProps());
        $zip->addFromString('docProps/core.xml',     $this->coreProps());

        $zip->close();

        $data = file_get_contents($tmpFile);
        unlink($tmpFile);

        return $data;
    }

    private function buildSheet(): string
    {
        $colCount = 0;
        foreach ($this->rows as $row) {
            $colCount = max($colCount, count($row['data']));
        }

        // Column widths
        $cols = '';
        for ($c = 0; $c < $colCount; $c++) {
            $w     = $this->colWidths[$c] ?? 12;
            $colLetter = $this->colLetter($c + 1);
            $cols .= '<col min="' . ($c+1) . '" max="' . ($c+1) . '" width="' . $w . '" customWidth="1"/>';
        }

        $sheetData = '';
        $rowNum    = 1;

        foreach ($this->rows as $row) {
            if ($row['type'] === 'blank') {
                $sheetData .= '<row r="' . $rowNum . '"></row>';
                $rowNum++;
                continue;
            }

            $isHeading = ($row['type'] === 'heading');
            $styleId   = $isHeading ? '1' : '0'; // 1 = bold, 0 = normal
            $cellsXml  = '';
            $colIdx    = 1;

            foreach ($row['data'] as $val) {
                $ref  = $this->colLetter($colIdx) . $rowNum;
                $val  = (string)$val;

                if (is_numeric($val) && $val !== '') {
                    // number cell
                    $cellsXml .= '<c r="' . $ref . '" s="' . $styleId . '"><v>' . htmlspecialchars($val, ENT_XML1) . '</v></c>';
                } else {
                    // inline string cell
                    $safe      = htmlspecialchars($val, ENT_XML1 | ENT_QUOTES, 'UTF-8');
                    $cellsXml .= '<c r="' . $ref . '" s="' . $styleId . '" t="inlineStr"><is><t>' . $safe . '</t></is></c>';
                }
                $colIdx++;
            }

            $sheetData .= '<row r="' . $rowNum . '">' . $cellsXml . '</row>';
            $rowNum++;
        }

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"'
            . ' xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . '<sheetViews><sheetView workbookViewId="0"><selection activeCell="A1"/></sheetView></sheetViews>'
            . '<sheetFormatPr defaultRowHeight="15"/>'
            . '<cols>' . $cols . '</cols>'
            . '<sheetData>' . $sheetData . '</sheetData>'
            . '</worksheet>';
    }

    private function buildStyles(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<fonts count="2">'
            .   '<font><sz val="11"/><name val="Calibri"/></font>'
            .   '<font><b/><sz val="11"/><name val="Calibri"/></font>'
            . '</fonts>'
            . '<fills count="2">'
            .   '<fill><patternFill patternType="none"/></fill>'
            .   '<fill><patternFill patternType="gray125"/></fill>'
            . '</fills>'
            . '<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>'
            . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            . '<cellXfs count="2">'
            .   '<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'           // 0 = normal
            .   '<xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0"/>'           // 1 = bold
            . '</cellXfs>'
            . '</styleSheet>';
    }

    private function sharedStrings(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<sst xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" count="0" uniqueCount="0"/>';
    }

    private function workbook(): string
    {
        $title = htmlspecialchars($this->title, ENT_XML1);
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"'
            . ' xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . '<sheets><sheet name="' . $title . '" sheetId="1" r:id="rId1"/></sheets>'
            . '</workbook>';
    }

    private function workbookRels(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
            . '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
            . '<Relationship Id="rId3" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/sharedStrings" Target="sharedStrings.xml"/>'
            . '</Relationships>';
    }

    private function rels(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            . '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/package/2006/relationships/metadata/core-properties" Target="docProps/core.xml"/>'
            . '<Relationship Id="rId3" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/extended-properties" Target="docProps/app.xml"/>'
            . '</Relationships>';
    }

    private function contentTypes(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            . '<Default Extension="xml"  ContentType="application/xml"/>'
            . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            . '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            . '<Override PartName="/xl/sharedStrings.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sharedStrings+xml"/>'
            . '<Override PartName="/docProps/core.xml" ContentType="application/package/2006/content-types"/>'
            . '<Override PartName="/docProps/app.xml"  ContentType="application/vnd.openxmlformats-officedocument.extended-properties+xml"/>'
            . '</Types>';
    }

    private function appProps(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Properties xmlns="http://schemas.openxmlformats.org/officeDocument/2006/extended-properties">'
            . '<Application>TUNEDIK Alumni System</Application>'
            . '</Properties>';
    }

    private function coreProps(): string
    {
        $date = date('c');
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<cp:coreProperties xmlns:cp="http://schemas.openxmlformats.org/package/2006/metadata/core-properties"'
            . ' xmlns:dc="http://purl.org/dc/elements/1.1/">'
            . '<dc:title>' . htmlspecialchars($this->title, ENT_XML1) . '</dc:title>'
            . '<cp:lastModifiedBy>TUNEDIK</cp:lastModifiedBy>'
            . '<cp:created>' . $date . '</cp:created>'
            . '<cp:modified>' . $date . '</cp:modified>'
            . '</cp:coreProperties>';
    }

    /** Convert 1-based column index to Excel letter (A, B, ..., Z, AA, ...). */
    private function colLetter(int $n): string
    {
        $letter = '';
        while ($n > 0) {
            $n--;
            $letter = chr(65 + ($n % 26)) . $letter;
            $n      = (int)($n / 26);
        }
        return $letter;
    }
}
