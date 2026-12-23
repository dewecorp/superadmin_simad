<?php

declare(strict_types=1);

namespace App\Services;

use RuntimeException;
use ZipArchive;

/**
 * Ekspor sederhana tanpa dependensi eksternal: XLSX (OOXML) dan PDF 1.4.
 * Dipakai untuk laporan/daftar yang dapat diunduh langsung dari hosting.
 */
final class ExportService
{
    /**
     * @param array<int,string> $headers
     * @param array<int,array<int,mixed>> $rows
     */
    public static function xlsx(string $filename, string $sheetName, array $headers, array $rows): never
    {
        if (!class_exists(ZipArchive::class)) {
            throw new RuntimeException('Ekstensi ZIP belum aktif di server.');
        }
        $safeSheet = self::sheetName($sheetName);
        $columnCount = max(1, count($headers));
        $rowCount = count($rows) + 1;
        $lastColumn = self::columnName($columnCount - 1);

        $sheetRows = [];
        $headerCells = [];
        foreach (array_values($headers) as $index => $header) {
            $ref = self::cellRef($index, 1);
            $headerCells[] = '<c r="' . $ref . '" t="inlineStr" s="1"><is><t xml:space="preserve">'
                . self::xml((string) $header) . '</t></is></c>';
        }
        $sheetRows[] = '<row r="1">' . implode('', $headerCells) . '</row>';

        foreach (array_values($rows) as $rowIndex => $row) {
            $cells = [];
            $excelRow = $rowIndex + 2;
            $values = array_values($row);
            for ($col = 0; $col < $columnCount; $col++) {
                $value = $values[$col] ?? '';
                $ref = self::cellRef($col, $excelRow);
                if ($value === null) {
                    $value = '';
                }
                if (is_int($value) || is_float($value)) {
                    $cells[] = '<c r="' . $ref . '" s="2"><v>' . self::number($value) . '</v></c>';
                } else {
                    $text = (string) $value;
                    $cells[] = $text === ''
                        ? '<c r="' . $ref . '" s="2"/>'
                        : '<c r="' . $ref . '" t="inlineStr" s="2"><is><t xml:space="preserve">' . self::xml($text) . '</t></is></c>';
                }
            }
            $sheetRows[] = '<row r="' . $excelRow . '">' . implode('', $cells) . '</row>';
        }

        $widths = [];
        for ($col = 0; $col < $columnCount; $col++) {
            $max = 10;
            $header = (string) ($headers[$col] ?? '');
            $max = max($max, mb_strlen($header, 'UTF-8') + 3);
            foreach ($rows as $row) {
                $values = array_values($row);
                $value = $values[$col] ?? '';
                if (is_float($value) || is_int($value)) {
                    $length = strlen((string) $value) + 2;
                } else {
                    $length = mb_strlen((string) $value, 'UTF-8');
                }
                $max = max($max, min(52, $length + 2));
            }
            $widths[] = '<col min="' . ($col + 1) . '" max="' . ($col + 1) . '" width="' . $max . '" customWidth="1"/>';
        }

        $sheetXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<dimension ref="A1:' . $lastColumn . $rowCount . '"/>'
            . '<sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>'
            . '<sheetFormatPr defaultRowHeight="15"/>'
            . '<cols>' . implode('', $widths) . '</cols>'
            . '<sheetData>' . implode('', $sheetRows) . '</sheetData>'
            . '<autoFilter ref="A1:' . $lastColumn . $rowCount . '"/>'
            . '</worksheet>';

        $stylesXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<fonts count="2">'
            . '<font><sz val="11"/><name val="Calibri"/><family val="2"/></font>'
            . '<font><b/><color rgb="FFFFFFFF"/><sz val="11"/><name val="Calibri"/><family val="2"/></font>'
            . '</fonts>'
            . '<fills count="3">'
            . '<fill><patternFill patternType="none"/></fill>'
            . '<fill><patternFill patternType="gray125"/></fill>'
            . '<fill><patternFill patternType="solid"><fgColor rgb="FF0F172A"/><bgColor indexed="64"/></patternFill></fill>'
            . '</fills>'
            . '<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>'
            . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            . '<cellXfs count="3">'
            . '<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
            . '<xf numFmtId="0" fontId="1" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1"><alignment vertical="center"/></xf>'
            . '<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0" applyAlignment="1"><alignment vertical="top" wrapText="1"/></xf>'
            . '</cellXfs>'
            . '<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>'
            . '</styleSheet>';

        $workbookXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . '<sheets><sheet name="' . self::xml($safeSheet) . '" sheetId="1" r:id="rId1"/></sheets>'
            . '</workbook>';

        $workbookRels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
            . '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
            . '</Relationships>';

        $contentTypes = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            . '<Default Extension="xml" ContentType="application/xml"/>'
            . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            . '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            . '</Types>';

        $rootRels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            . '</Relationships>';

        $temp = tempnam(sys_get_temp_dir(), 'sbm-xlsx-');
        if ($temp === false) {
            throw new RuntimeException('Gagal membuat berkas sementara ekspor.');
        }
        $zip = new ZipArchive();
        if ($zip->open($temp, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            @unlink($temp);
            throw new RuntimeException('Gagal membuat berkas Excel.');
        }
        $zip->addFromString('[Content_Types].xml', $contentTypes);
        $zip->addFromString('_rels/.rels', $rootRels);
        $zip->addFromString('xl/workbook.xml', $workbookXml);
        $zip->addFromString('xl/_rels/workbook.xml.rels', $workbookRels);
        $zip->addFromString('xl/styles.xml', $stylesXml);
        $zip->addFromString('xl/worksheets/sheet1.xml', $sheetXml);
        if (!$zip->close()) {
            @unlink($temp);
            throw new RuntimeException('Gagal menyimpan berkas Excel.');
        }

        self::sendFile($temp, $filename, 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    }

    private static function sendFile(string $path, string $filename, string $contentType): never
    {
        $safeName = preg_replace('/[^A-Za-z0-9._-]+/', '-', $filename) ?: 'ekspor';
        $size = @filesize($path);
        header('Content-Type: ' . $contentType);
        header('Content-Disposition: attachment; filename="' . $safeName . '"');
        header('Content-Length: ' . (is_int($size) ? (string) $size : '0'));
        header('Cache-Control: private, max-age=0, must-revalidate');
        header('X-Content-Type-Options: nosniff');
        readfile($path);
        @unlink($path);
        exit;
    }

    private static function pdfText(float $x, float $y, float $size, bool $bold, string $text, bool $escape = true): string
    {
        $value = self::pdfString($text);
        if ($escape) {
            // already escaped by pdfString
        }
        return 'BT /' . ($bold ? 'F2' : 'F1') . ' ' . self::n($size) . ' Tf '
            . self::n($x) . ' ' . self::n($y) . ' Td (' . $value . ') Tj ET' . "\n";
    }

    private static function pdfString(string $text): string
    {
        $converted = @iconv('UTF-8', 'Windows-1252//TRANSLIT//IGNORE', $text);
        if ($converted === false) {
            $converted = preg_replace('/[^\x20-\x7E]/', '?', $text) ?? '';
        }
        return str_replace(['\\', '(', ')', "\r", "\n"], ['\\\\', '\\(', '\\)', ' ', ' '], $converted);
    }

    private static function fitText(string $text, float $maxWidth, float $fontSize): string
    {
        $text = preg_replace('/\s+/u', ' ', trim($text)) ?? '';
        $maxChars = max(1, (int) floor($maxWidth / max(1.0, $fontSize * 0.52)));
        if (mb_strlen($text, 'UTF-8') <= $maxChars) {
            return $text;
        }
        if ($maxChars <= 1) {
            return mb_substr($text, 0, 1, 'UTF-8');
        }
        return rtrim(mb_substr($text, 0, $maxChars - 1, 'UTF-8')) . '...';
    }

    private static function n(float $number): string
    {
        return rtrim(rtrim(number_format($number, 2, '.', ''), '0'), '.');
    }

    private static function xml(string $value): string
    {
        $value = preg_replace('/[^\x09\x0A\x0D\x20-\x7E\x{80}-\x{10FFFF}]/u', '', $value) ?? $value;
        return htmlspecialchars($value, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }

    private static function number(int|float $value): string
    {
        if (is_int($value)) {
            return (string) $value;
        }
        return rtrim(rtrim(number_format($value, 4, '.', ''), '0'), '.');
    }

    private static function columnName(int $index): string
    {
        $name = '';
        $index++;
        while ($index > 0) {
            $mod = ($index - 1) % 26;
            $name = chr(65 + $mod) . $name;
            $index = intdiv($index - 1, 26);
        }
        return $name;
    }

    private static function cellRef(int $columnIndex, int $row): string
    {
        return self::columnName($columnIndex) . $row;
    }

    private static function sheetName(string $name): string
    {
        $name = preg_replace('/[\\\\\/\?\*\[\]:]+/', ' ', $name) ?? 'Ekspor';
        $name = trim($name);
        if ($name === '') {
            $name = 'Ekspor';
        }
        return mb_substr($name, 0, 31, 'UTF-8');
    }
}
