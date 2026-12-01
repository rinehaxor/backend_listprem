<?php

namespace App\Helpers;

use ZipArchive;
use Illuminate\Support\Collection;

class SimpleExcel
{
    public static function download($data, string $filename)
    {
        $rows = ($data instanceof Collection ? $data : collect($data))->values();

        $headers = $rows->isNotEmpty() ? array_keys((array) $rows->first()) : [];

        // Build shared strings list
        $allStrings = [];
        $stringIndex = [];
        $getIdx = function ($str) use (&$allStrings, &$stringIndex) {
            $str = (string) $str;
            if (!isset($stringIndex[$str])) {
                $stringIndex[$str] = count($allStrings);
                $allStrings[] = $str;
            }
            return $stringIndex[$str];
        };

        $headerIdxs = array_map($getIdx, $headers);

        $cellData = [];
        foreach ($rows as $row) {
            $cells = [];
            foreach ((array) $row as $val) {
                if (is_int($val) || is_float($val)) {
                    $cells[] = ['t' => 'n', 'v' => $val];
                } else {
                    $cells[] = ['t' => 's', 'v' => $getIdx((string) $val)];
                }
            }
            $cellData[] = $cells;
        }

        $tmp = tempnam(sys_get_temp_dir(), 'xlsx_');
        $zip = new ZipArchive();
        $zip->open($tmp, ZipArchive::CREATE | ZipArchive::OVERWRITE);

        $zip->addFromString('[Content_Types].xml', self::contentTypes());
        $zip->addFromString('_rels/.rels', self::rels());
        $zip->addFromString('xl/workbook.xml', self::workbook());
        $zip->addFromString('xl/_rels/workbook.xml.rels', self::workbookRels());
        $zip->addFromString('xl/styles.xml', self::styles());
        $zip->addFromString('xl/sharedStrings.xml', self::sharedStrings($allStrings));
        $zip->addFromString('xl/worksheets/sheet1.xml', self::sheet($headerIdxs, $cellData));
        $zip->close();

        return response()->download($tmp, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ])->deleteFileAfterSend(true);
    }

    private static function col(int $i): string
    {
        return chr(65 + $i); // A-Z (max 26 cols)
    }

    private static function esc(string $s): string
    {
        return htmlspecialchars($s, ENT_XML1, 'UTF-8');
    }

    private static function contentTypes(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">
  <Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>
  <Default Extension="xml" ContentType="application/xml"/>
  <Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>
  <Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>
  <Override PartName="/xl/sharedStrings.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sharedStrings+xml"/>
  <Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>
</Types>';
    }

    private static function rels(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">
  <Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>
</Relationships>';
    }

    private static function workbook(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"
          xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">
  <sheets><sheet name="Sheet1" sheetId="1" r:id="rId1"/></sheets>
</workbook>';
    }

    private static function workbookRels(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">
  <Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>
  <Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/sharedStrings" Target="sharedStrings.xml"/>
  <Relationship Id="rId3" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>
</Relationships>';
    }

    private static function styles(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">
  <fonts count="2">
    <font><sz val="11"/><name val="Calibri"/></font>
    <font><b/><sz val="11"/><name val="Calibri"/></font>
  </fonts>
  <fills count="2">
    <fill><patternFill patternType="none"/></fill>
    <fill><patternFill patternType="gray125"/></fill>
  </fills>
  <borders count="1">
    <border><left/><right/><top/><bottom/><diagonal/></border>
  </borders>
  <cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>
  <cellXfs count="2">
    <xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>
    <xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1"/>
  </cellXfs>
</styleSheet>';
    }

    private static function sharedStrings(array $strings): string
    {
        $n = count($strings);
        $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<sst xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"'
            . ' count="' . $n . '" uniqueCount="' . $n . '">';
        foreach ($strings as $s) {
            $xml .= '<si><t xml:space="preserve">' . self::esc($s) . '</t></si>';
        }
        return $xml . '</sst>';
    }

    private static function sheet(array $headerIdxs, array $rows): string
    {
        $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>';

        // Header row (bold — style s="1")
        $xml .= '<row r="1">';
        foreach ($headerIdxs as $ci => $si) {
            $xml .= '<c r="' . self::col($ci) . '1" t="s" s="1"><v>' . $si . '</v></c>';
        }
        $xml .= '</row>';

        // Data rows
        foreach ($rows as $ri => $cells) {
            $rn = $ri + 2;
            $xml .= '<row r="' . $rn . '">';
            foreach ($cells as $ci => $cell) {
                $ref = self::col($ci) . $rn;
                if ($cell['t'] === 'n') {
                    $xml .= '<c r="' . $ref . '"><v>' . $cell['v'] . '</v></c>';
                } else {
                    $xml .= '<c r="' . $ref . '" t="s"><v>' . $cell['v'] . '</v></c>';
                }
            }
            $xml .= '</row>';
        }

        return $xml . '</sheetData></worksheet>';
    }
}
