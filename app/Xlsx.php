<?php
/**
 * Minimal Excel writer: a workbook with a few sheets of text and numbers, header row in bold.
 * Needs PHP's zip extension; callers fall back to CSV when it is missing.
 */
declare(strict_types=1);

final class Xlsx
{
    public static function available(): bool
    {
        return class_exists('ZipArchive');
    }

    /** $sheets: name => [rows, widths]. Rows are lists of scalars; the first row is the header. Returns the file's bytes. */
    public static function build(array $sheets): string
    {
        $tmp = tempnam(sys_get_temp_dir(), 'xlsx');
        $zip = new ZipArchive();
        $zip->open($tmp, ZipArchive::OVERWRITE);
        $names = [];
        $n     = 0;
        foreach ($sheets as $name => [$rows, $widths]) {
            $n++;
            $names[$n] = mb_substr(preg_replace('#[\[\]:*?/\\\\]#u', ' ', (string) $name), 0, 31);
            $zip->addFromString("xl/worksheets/sheet$n.xml", self::sheet($rows, $widths));
        }
        $types = $rels = $book = '';
        foreach ($names as $i => $name) {
            $types .= '<Override PartName="/xl/worksheets/sheet' . $i . '.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
            $rels  .= '<Relationship Id="rId' . $i . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet' . $i . '.xml"/>';
            $book  .= '<sheet name="' . self::x($name) . '" sheetId="' . $i . '" r:id="rId' . $i . '"/>';
        }
        $head = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';
        $zip->addFromString('[Content_Types].xml', $head . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>' . $types . '</Types>');
        $zip->addFromString('_rels/.rels', $head . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>');
        $zip->addFromString('xl/workbook.xml', $head . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets>' . $book . '</sheets></workbook>');
        $zip->addFromString('xl/_rels/workbook.xml.rels', $head . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">' . $rels . '<Relationship Id="rId' . ($n + 1) . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>');
        $zip->addFromString('xl/styles.xml', $head . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><fonts count="2"><font><sz val="11"/><name val="Arial"/></font><font><b/><sz val="11"/><name val="Arial"/></font></fonts><fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills><borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders><cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs><cellXfs count="2"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/><xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1"/></cellXfs><cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles></styleSheet>');
        $zip->close();
        $bytes = (string) file_get_contents($tmp);
        @unlink($tmp);
        return $bytes;
    }

    /**
     * v0.36.0: workbook có định dạng như báo cáo quảng cáo đối thủ (mẫu openpyxl): tiêu đề nền xanh chữ trắng,
     * ô canh trên, chữ dài tự xuống dòng, ngày dạng yyyy-mm-dd, ô link "Mở", cố định dòng đầu và cột đầu, bộ lọc.
     * $sheets: name => ['rows' => [...], 'widths' => [...], 'header' => bool, 'freeze' => 'B2'|'', 'filter' => bool, 'boldFirstCol' => bool].
     * Một ô là số, chữ, DateTimeInterface (ngày), null (bỏ trống) hoặc ['link' => URL, 'text' => 'Mở'].
     */
    public static function buildRich(array $sheets): string
    {
        $tmp = tempnam(sys_get_temp_dir(), 'xlsx');
        $zip = new ZipArchive();
        $zip->open($tmp, ZipArchive::OVERWRITE);
        $head  = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';
        $names = [];
        $defs  = '';
        $n     = 0;
        foreach ($sheets as $name => $sh) {
            $n++;
            $names[$n] = mb_substr(preg_replace('#[\[\]:*?/\\\\]#u', ' ', (string) $name), 0, 31);
            [$xml, $links, $ref] = self::richSheet($sh);
            $zip->addFromString("xl/worksheets/sheet$n.xml", $xml);
            if ($links) {
                $rels = '';
                foreach ($links as $i => $href) {
                    $rels .= '<Relationship Id="rId' . ($i + 1) . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/hyperlink" Target="' . self::x($href) . '" TargetMode="External"/>';
                }
                $zip->addFromString("xl/worksheets/_rels/sheet$n.xml.rels", $head . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">' . $rels . '</Relationships>');
            }
            if ($ref !== '') {
                [$a, $b] = explode(':', $ref);
                $abs     = fn(string $c): string => preg_replace('/^([A-Z]+)(\d+)$/', '\$$1\$$2', $c);
                $defs   .= '<definedName name="_xlnm._FilterDatabase" localSheetId="' . ($n - 1) . '" hidden="1">' . self::x("'" . str_replace("'", "''", $names[$n]) . "'!" . $abs($a) . ':' . $abs($b)) . '</definedName>';
            }
        }
        $types = $rels = $book = '';
        foreach ($names as $i => $name) {
            $types .= '<Override PartName="/xl/worksheets/sheet' . $i . '.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
            $rels  .= '<Relationship Id="rId' . $i . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet' . $i . '.xml"/>';
            $book  .= '<sheet name="' . self::x($name) . '" sheetId="' . $i . '" r:id="rId' . $i . '"/>';
        }
        $zip->addFromString('[Content_Types].xml', $head . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>' . $types . '</Types>');
        $zip->addFromString('_rels/.rels', $head . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>');
        $zip->addFromString('xl/workbook.xml', $head . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets>' . $book . '</sheets>' . ($defs !== '' ? '<definedNames>' . $defs . '</definedNames>' : '') . '</workbook>');
        $zip->addFromString('xl/_rels/workbook.xml.rels', $head . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">' . $rels . '<Relationship Id="rId' . ($n + 1) . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>');
        // cellXfs: 0 thường, 1 đậm, 2 tiêu đề xanh, 3 canh trên, 4 canh trên + xuống dòng, 5 ngày, 6 link, 7 đậm canh trên
        $top  = '<alignment vertical="top"/>';
        $wrap = '<alignment vertical="top" wrapText="1"/>';
        $zip->addFromString('xl/styles.xml', $head . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<numFmts count="1"><numFmt numFmtId="164" formatCode="yyyy-mm-dd"/></numFmts>'
            . '<fonts count="4"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font><font><u/><sz val="11"/><color rgb="FF0563C1"/><name val="Calibri"/></font></fonts>'
            . '<fills count="3"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill><fill><patternFill patternType="solid"><fgColor rgb="FF1F4E78"/><bgColor indexed="64"/></patternFill></fill></fills>'
            . '<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders><cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            . '<cellXfs count="8"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/><xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1"/>'
            . '<xf numFmtId="0" fontId="2" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1" applyAlignment="1">' . $wrap . '</xf>'
            . '<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0" applyAlignment="1">' . $top . '</xf>'
            . '<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0" applyAlignment="1">' . $wrap . '</xf>'
            . '<xf numFmtId="164" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1" applyAlignment="1">' . $top . '</xf>'
            . '<xf numFmtId="0" fontId="3" fillId="0" borderId="0" xfId="0" applyFont="1" applyAlignment="1">' . $top . '</xf>'
            . '<xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1" applyAlignment="1">' . $top . '</xf></cellXfs>'
            . '<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles></styleSheet>');
        $zip->close();
        $bytes = (string) file_get_contents($tmp);
        @unlink($tmp);
        return $bytes;
    }

    /** Một trang có định dạng: trả về [xml, các link theo thứ tự rId, vùng bộ lọc]. */
    private static function richSheet(array $sh): array
    {
        $rows   = array_values($sh['rows'] ?? []);
        $header = !empty($sh['header']);
        $freeze = (string) ($sh['freeze'] ?? '');
        $bold   = !empty($sh['boldFirstCol']);
        $xml    = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">';
        $cols   = 0;
        foreach ($rows as $row) {
            $cols = max($cols, count($row));
        }
        $last = $cols ? self::col($cols - 1) . max(1, count($rows)) : 'A1';
        $xml .= '<dimension ref="A1:' . $last . '"/>';
        if ($freeze !== '' && preg_match('/^([A-Z]+)(\d+)$/', $freeze, $m)) {
            $x    = strlen($m[1]) === 1 ? ord($m[1]) - 65 : 0;
            $y    = (int) $m[2] - 1;
            $pane = $x && $y ? 'bottomRight' : ($y ? 'bottomLeft' : 'topRight');
            $xml .= '<sheetViews><sheetView workbookViewId="0"><pane' . ($x ? ' xSplit="' . $x . '"' : '') . ($y ? ' ySplit="' . $y . '"' : '') . ' topLeftCell="' . $freeze . '" activePane="' . $pane . '" state="frozen"/><selection pane="' . $pane . '" activeCell="' . $freeze . '" sqref="' . $freeze . '"/></sheetView></sheetViews>';
        }
        if (!empty($sh['widths'])) {
            $xml .= '<cols>';
            foreach (array_values($sh['widths']) as $i => $w) {
                $xml .= '<col min="' . ($i + 1) . '" max="' . ($i + 1) . '" width="' . (float) $w . '" customWidth="1"/>';
            }
            $xml .= '</cols>';
        }
        $xml  .= '<sheetData>';
        $links = [];
        $hyper = '';
        foreach ($rows as $r => $row) {
            $xml .= '<row r="' . ($r + 1) . '">';
            foreach (array_values($row) as $c => $v) {
                $ref = self::col($c) . ($r + 1);
                if ($header && $r === 0) {
                    $xml .= '<c r="' . $ref . '" s="2" t="inlineStr"><is><t xml:space="preserve">' . self::x((string) $v) . '</t></is></c>';
                    continue;
                }
                if ($v === null || $v === '') {
                    $xml .= '<c r="' . $ref . '" s="3"/>';
                } elseif ($v instanceof DateTimeInterface) {
                    $days = intdiv((int) $v->format('U') + (int) $v->format('Z'), 86400) + 25569;
                    $xml .= '<c r="' . $ref . '" s="5"><v>' . $days . '</v></c>';
                } elseif (is_array($v) && isset($v['link'])) {
                    $links[] = (string) $v['link'];
                    $hyper  .= '<hyperlink ref="' . $ref . '" r:id="rId' . count($links) . '"/>';
                    $xml    .= '<c r="' . $ref . '" s="6" t="inlineStr"><is><t xml:space="preserve">' . self::x((string) ($v['text'] ?? 'Mở')) . '</t></is></c>';
                } elseif (is_int($v) || is_float($v)) {
                    $xml .= '<c r="' . $ref . '" s="' . ($bold && $c === 0 ? 7 : 3) . '"><v>' . $v . '</v></c>';
                } else {
                    $s    = (string) $v;
                    $st   = $bold && $c === 0 ? 7 : (mb_strlen($s) > 40 || ($bold && $c === 1) ? 4 : 3);
                    $xml .= '<c r="' . $ref . '" s="' . $st . '" t="inlineStr"><is><t xml:space="preserve">' . self::x(mb_substr($s, 0, 32000)) . '</t></is></c>';
                }
            }
            $xml .= '</row>';
        }
        $xml   .= '</sheetData>';
        $filter = !empty($sh['filter']) && count($rows) > 1 ? 'A1:' . $last : '';
        if ($filter !== '') {
            $xml .= '<autoFilter ref="' . $filter . '"/>';
        }
        if ($hyper !== '') {
            $xml .= '<hyperlinks>' . $hyper . '</hyperlinks>';
        }
        return [$xml . '</worksheet>', $links, $filter];
    }

    private static function sheet(array $rows, array $widths): string
    {
        $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">';
        if ($widths) {
            $xml .= '<cols>';
            foreach (array_values($widths) as $i => $w) {
                $xml .= '<col min="' . ($i + 1) . '" max="' . ($i + 1) . '" width="' . (int) $w . '" customWidth="1"/>';
            }
            $xml .= '</cols>';
        }
        $xml .= '<sheetData>';
        foreach (array_values($rows) as $r => $row) {
            $xml .= '<row r="' . ($r + 1) . '">';
            foreach (array_values($row) as $c => $v) {
                $ref   = self::col($c) . ($r + 1);
                $style = $r === 0 ? ' s="1"' : '';
                if (is_int($v) || is_float($v)) {
                    $xml .= '<c r="' . $ref . '"' . $style . '><v>' . $v . '</v></c>';
                } elseif ((string) $v !== '') {
                    $xml .= '<c r="' . $ref . '"' . $style . ' t="inlineStr"><is><t xml:space="preserve">' . self::x(mb_substr((string) $v, 0, 32000)) . '</t></is></c>';
                }
            }
            $xml .= '</row>';
        }
        return $xml . '</sheetData></worksheet>';
    }

    private static function col(int $i): string
    {
        $s = '';
        for ($i++; $i > 0; $i = intdiv($i - 1, 26)) {
            $s = chr(65 + ($i - 1) % 26) . $s;
        }
        return $s;
    }

    /** Text safe for XML: escaped, and without the control characters XML 1.0 forbids. */
    private static function x(string $s): string
    {
        return htmlspecialchars((string) preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', mb_scrub($s, 'UTF-8')), ENT_QUOTES | ENT_XML1, 'UTF-8');
    }
}
