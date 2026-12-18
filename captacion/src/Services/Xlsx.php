<?php
/**
 * Libro de Excel (.xlsx, Office Open XML) sin dependencias (fase BB): ZIP propio (deflate + CRC32) y XML mínimo válido para Excel, LibreOffice, Numbers y Google Sheets.
 *
 * Cada hoja es una tabla con título, línea de contexto, encabezado navy fijo (inmovilizado al desplazarse), filtro automático, bandas alternas por formato
 * condicional (siguen bien al ordenar o filtrar), anchos calculados por contenido, números, fechas y porcentajes como valores reales de Excel (se pueden
 * sumar, ordenar y filtrar), y la temperatura en color. También admite una hoja «Resumen» de pares etiqueta / valor por secciones.
 * El texto va como «inline string»: Excel nunca lo interpreta como fórmula, así que no hace falta el prefijo ' del CSV.
 */

declare(strict_types=1);

namespace Captacion\Services;

final class Xlsx
{
    /** Tipos de columna. */
    public const TYPES = ['text', 'int', 'id', 'num', 'pct', 'date', 'datetime', 'temp'];

    // Índices de cellXfs (ver styles()).
    private const S_TITLE = 1, S_SUB = 2, S_HEAD = 3, S_TEXT = 4, S_INT = 5, S_NUM = 6, S_PCT = 7, S_DATE = 8, S_DT = 9, S_HOT = 10, S_WARM = 11, S_COLD = 12, S_LABEL = 13, S_SECTION = 14, S_ID = 15, S_MUTED = 16, S_HEAD_R = 17, S_SECTION_R = 18;
    private const TONES = ['caliente' => self::S_HOT, 'calientes' => self::S_HOT, 'tibio' => self::S_WARM, 'tibios' => self::S_WARM, 'frío' => self::S_COLD, 'fríos' => self::S_COLD, 'descartado' => self::S_MUTED, 'descartados' => self::S_MUTED];
    private const MAX_CELL = 32767;

    /**
     * @param list<array{name:string,kind?:string,title?:string,subtitle?:string,header?:list<string>,rows?:list<list<mixed>>,types?:list<string>,sections?:list<array{heading:string,pairs:list<array{0:string,1:mixed}>}>}> $sheets
     * @param array{title?:string,subject?:string,created?:int} $props
     */
    public static function build(array $sheets, array $props = []): string
    {
        $sheets = $sheets ?: [['name' => 'Hoja1', 'header' => [], 'rows' => []]];
        $names = [];
        $files = [];
        $defined = [];
        foreach (array_values($sheets) as $i => $sh) {
            $name = self::sheetName((string) ($sh['name'] ?? 'Hoja'), $names);
            $names[] = $name;
            if (($sh['kind'] ?? 'table') === 'summary') {
                $files['xl/worksheets/sheet' . ($i + 1) . '.xml'] = self::summarySheet($sh);
            } else {
                [$xml, $filter] = self::tableSheet($sh, $i === 0);
                $files['xl/worksheets/sheet' . ($i + 1) . '.xml'] = $xml;
                if ($filter !== null) {
                    $defined[] = '<definedName name="_xlnm._FilterDatabase" localSheetId="' . $i . '" hidden="1">' . self::x("'" . str_replace("'", "''", $name) . "'!" . $filter) . '</definedName>';
                }
            }
        }
        $n = count($names);
        $ct = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n"
            . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/>'
            . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            . '<Override PartName="/docProps/core.xml" ContentType="application/vnd.openxmlformats-package.core-properties+xml"/>'
            . '<Override PartName="/docProps/app.xml" ContentType="application/vnd.openxmlformats-officedocument.extended-properties+xml"/>';
        $wbRels = '';
        $wbSheets = '';
        for ($i = 1; $i <= $n; $i++) {
            $ct .= '<Override PartName="/xl/worksheets/sheet' . $i . '.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
            $wbRels .= '<Relationship Id="rId' . $i . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet' . $i . '.xml"/>';
            $wbSheets .= '<sheet name="' . self::x($names[$i - 1]) . '" sheetId="' . $i . '" r:id="rId' . $i . '"/>';
        }
        $ct .= '</Types>';
        $wbRels .= '<Relationship Id="rId' . ($n + 1) . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>';
        $created = gmdate('Y-m-d\TH:i:s\Z', $props['created'] ?? time());
        $title = (string) ($props['title'] ?? 'Exportación');
        $out = [
            '[Content_Types].xml' => $ct,
            '_rels/.rels' => self::head() . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
                . '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/package/2006/relationships/metadata/core-properties" Target="docProps/core.xml"/><Relationship Id="rId3" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/extended-properties" Target="docProps/app.xml"/></Relationships>',
            'docProps/core.xml' => self::head() . '<cp:coreProperties xmlns:cp="http://schemas.openxmlformats.org/package/2006/metadata/core-properties" xmlns:dc="http://purl.org/dc/elements/1.1/" xmlns:dcterms="http://purl.org/dc/terms/" xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance">'
                . '<dc:title>' . self::x($title) . '</dc:title><dc:subject>' . self::x((string) ($props['subject'] ?? '')) . '</dc:subject><dc:creator>NorthStar Captación</dc:creator>'
                . '<dcterms:created xsi:type="dcterms:W3CDTF">' . $created . '</dcterms:created><dcterms:modified xsi:type="dcterms:W3CDTF">' . $created . '</dcterms:modified></cp:coreProperties>',
            'docProps/app.xml' => self::head() . '<Properties xmlns="http://schemas.openxmlformats.org/officeDocument/2006/extended-properties"><Application>NorthStar Captación</Application></Properties>',
            'xl/workbook.xml' => self::head() . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
                . '<bookViews><workbookView activeTab="0"/></bookViews><sheets>' . $wbSheets . '</sheets>' . ($defined ? '<definedNames>' . implode('', $defined) . '</definedNames>' : '') . '</workbook>',
            'xl/_rels/workbook.xml.rels' => self::head() . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">' . $wbRels . '</Relationships>',
            'xl/styles.xml' => self::styles(),
        ] + $files;
        return self::zip($out);
    }

    /** Hoja de tabla. @return array{0:string,1:?string} XML y rango del filtro automático */
    private static function tableSheet(array $sh, bool $selected): array
    {
        $header = array_values(array_map('strval', $sh['header'] ?? []));
        $rows = array_values($sh['rows'] ?? []);
        $nc = max(1, count($header));
        $types = $sh['types'] ?? [];
        $hasTitle = ($sh['title'] ?? '') !== '';
        $hasSub = ($sh['subtitle'] ?? '') !== '';
        $hr = ($hasTitle ? 1 : 0) + ($hasSub ? 1 : 0) + ($hasTitle || $hasSub ? 2 : 1);   // fila del encabezado (con una fila en blanco tras el título)
        $last = self::col($nc - 1);
        $lastRow = $hr + max(1, count($rows));
        // anchos por contenido (encabezado envuelve en dos líneas: cuenta la mitad, mínimo la palabra más larga)
        $w = [];
        foreach ($header as $c => $h) {
            $longest = max(array_map('mb_strlen', preg_split('/\s+/u', $h) ?: [$h]));
            $w[$c] = max(8, $longest + 3, (int) ceil(mb_strlen($h) / 2) + 3);
        }
        foreach (array_slice($rows, 0, 500) as $r) {
            foreach (array_values($r) as $c => $v) {
                $t = $types[$c] ?? 'text';
                $len = match ($t) { 'datetime' => 17, 'date' => 11, 'pct' => 8, default => mb_strlen(self::str($v)) + ($t === 'int' || $t === 'num' ? 4 : 3) };
                $w[$c] = max($w[$c] ?? 8, min(60, $len));
            }
        }
        $cols = '<cols>';
        for ($c = 0; $c < $nc; $c++) {
            $cols .= '<col min="' . ($c + 1) . '" max="' . ($c + 1) . '" width="' . ($w[$c] ?? 12) . '" customWidth="1"/>';
        }
        $cols .= '</cols>';
        $data = '';
        $r = 1;
        if ($hasTitle) {
            $data .= '<row r="' . $r . '" ht="24" customHeight="1">' . self::text('A' . $r, (string) $sh['title'], self::S_TITLE) . '</row>';
            $r++;
        }
        if ($hasSub) {
            $data .= '<row r="' . $r . '">' . self::text('A' . $r, (string) $sh['subtitle'], self::S_SUB) . '</row>';
            $r++;
        }
        if ($hasTitle || $hasSub) {
            $r++;
        }
        $data .= '<row r="' . $r . '" ht="32" customHeight="1">';
        foreach ($header as $c => $h) {   // los encabezados de columnas numéricas se alinean a la derecha, como sus valores
            $data .= self::text(self::col($c) . $r, $h, in_array($types[$c] ?? 'text', ['int', 'num', 'pct'], true) ? self::S_HEAD_R : self::S_HEAD);
        }
        $data .= '</row>';
        foreach ($rows as $row) {
            $r++;
            $data .= '<row r="' . $r . '">';
            foreach (array_values($row) as $c => $v) {
                $data .= self::cell(self::col($c) . $r, $v, $types[$c] ?? 'text');
            }
            $data .= '</row>';
        }
        $ref = 'A' . $hr . ':' . $last . $lastRow;
        $filter = $header ? '$A$' . $hr . ':$' . $last . '$' . $lastRow : null;
        $xml = self::head() . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . '<sheetPr><pageSetUpPr fitToPage="1"/></sheetPr><dimension ref="A1:' . $last . $lastRow . '"/>'
            . '<sheetViews><sheetView workbookViewId="0" showGridLines="0"' . ($selected ? ' tabSelected="1"' : '') . '><pane ySplit="' . $hr . '" topLeftCell="A' . ($hr + 1) . '" activePane="bottomLeft" state="frozen"/><selection pane="bottomLeft" activeCell="A' . ($hr + 1) . '" sqref="A' . ($hr + 1) . '"/></sheetView></sheetViews>'
            . '<sheetFormatPr defaultRowHeight="18" customHeight="1"/>' . $cols . '<sheetData>' . $data . '</sheetData>'
            . ($filter !== null ? '<autoFilter ref="' . $ref . '"/>' : '')
            . ($rows ? '<conditionalFormatting sqref="A' . ($hr + 1) . ':' . $last . $lastRow . '"><cfRule type="expression" dxfId="0" priority="1"><formula>MOD(ROW(),2)=' . (($hr + 1) % 2 === 0 ? '1' : '0') . '</formula></cfRule></conditionalFormatting>' : '')
            . '<pageMargins left="0.4" right="0.4" top="0.5" bottom="0.5" header="0.3" footer="0.3"/><pageSetup orientation="landscape" fitToWidth="1" fitToHeight="0"/>'
            . '<headerFooter><oddFooter>&amp;L' . self::x((string) ($sh['title'] ?? '')) . '&amp;RPágina &amp;P de &amp;N</oddFooter></headerFooter></worksheet>';
        return [$xml, $filter];
    }

    /** Hoja «Resumen»: título, contexto y secciones de pares etiqueta / valor. */
    private static function summarySheet(array $sh): string
    {
        $data = '';
        $r = 1;
        if (($sh['title'] ?? '') !== '') {
            $data .= '<row r="1" ht="24" customHeight="1">' . self::text('A1', (string) $sh['title'], self::S_TITLE) . '</row>';
            $r = 2;
        }
        if (($sh['subtitle'] ?? '') !== '') {
            $data .= '<row r="' . $r . '">' . self::text('A' . $r, (string) $sh['subtitle'], self::S_SUB) . '</row>';
            $r++;
        }
        $wA = 14;
        $wB = 14;
        $hasC = false;
        foreach ($sh['sections'] ?? [] as $sec) {
            $r++;
            $cols = $sec['cols'] ?? [];   // títulos opcionales de las columnas B y C de la sección (p. ej. «Leads» y «% del total»)
            $data .= '<row r="' . $r . '" ht="22" customHeight="1">' . self::text('A' . $r, (string) $sec['heading'], self::S_SECTION) . self::text('B' . $r, (string) ($cols[0] ?? ''), self::S_SECTION_R)
                . ($cols || $hasC ? self::text('C' . $r, (string) ($cols[1] ?? ''), self::S_SECTION_R) : '') . '</row>';
            foreach ($sec['pairs'] as $pair) {
                [$label, $value] = $pair;
                $r++;
                $type = is_int($value) ? 'int' : (is_float($value) ? 'num' : 'text');
                $data .= '<row r="' . $r . '">' . self::text('A' . $r, (string) $label, self::TONES[mb_strtolower(trim((string) $label))] ?? self::S_LABEL) . self::cell('B' . $r, $value, $type)
                    . (array_key_exists(2, $pair) ? self::cell('C' . $r, $pair[2], 'pct') : '') . '</row>';
                $hasC = $hasC || array_key_exists(2, $pair);
                $wA = max($wA, min(48, mb_strlen((string) $label) + 3));
                $wB = max($wB, min(90, mb_strlen(self::str($value)) + 3));
            }
            $r++;
        }
        return self::head() . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . '<sheetViews><sheetView workbookViewId="0" showGridLines="0"/></sheetViews><sheetFormatPr defaultRowHeight="18" customHeight="1"/>'
            . '<cols><col min="1" max="1" width="' . $wA . '" customWidth="1"/><col min="2" max="2" width="' . $wB . '" customWidth="1"/>' . ($hasC ? '<col min="3" max="3" width="14" customWidth="1"/>' : '') . '</cols>'
            . '<sheetData>' . $data . '</sheetData><pageMargins left="0.5" right="0.5" top="0.6" bottom="0.6" header="0.3" footer="0.3"/></worksheet>';
    }

    private static function cell(string $ref, mixed $v, string $type): string
    {
        if ($v === null || $v === '' || (is_array($v) && !$v)) {
            return '';
        }
        if (is_array($v)) {
            return self::text($ref, implode('; ', array_map('strval', $v)), self::S_TEXT);
        }
        switch ($type) {
            case 'int':
            case 'id':
            case 'num':
            case 'pct':
                $s = is_string($v) ? trim(str_replace(',', '.', $v)) : $v;
                if (is_int($s) || is_float($s) || (is_string($s) && is_numeric($s) && preg_match('/^-?\d+(\.\d+)?$/', $s) === 1)) {
                    $n = $s + 0;
                    $style = match ($type) { 'id' => self::S_ID, 'pct' => self::S_PCT, 'num' => self::S_NUM, default => is_float($n) && floor($n) != $n ? self::S_NUM : self::S_INT };
                    return '<c r="' . $ref . '" s="' . $style . '"><v>' . self::num($n) . '</v></c>';
                }
                break;
            case 'date':
            case 'datetime':
                $serial = self::serial((string) $v);
                if ($serial !== null) {
                    return '<c r="' . $ref . '" s="' . ($type === 'date' && floor($serial) == $serial ? self::S_DATE : self::S_DT) . '"><v>' . self::num($serial) . '</v></c>';
                }
                break;
            case 'temp':
                return self::text($ref, (string) $v, self::TONES[mb_strtolower(trim((string) $v))] ?? self::S_TEXT);
        }
        return self::text($ref, self::str($v), self::S_TEXT);
    }

    private static function text(string $ref, string $s, int $style): string
    {
        if ($s === '') {
            return '<c r="' . $ref . '" s="' . $style . '"/>';
        }
        $s = mb_substr($s, 0, self::MAX_CELL);
        return '<c r="' . $ref . '" s="' . $style . '" t="inlineStr"><is><t xml:space="preserve">' . self::x($s) . '</t></is></c>';
    }

    /** Número de serie de Excel de «Y-m-d» o «Y-m-d H:i[:s]» (hora de pared, sin zona: ya viene en la zona de visualización). */
    public static function serial(string $s): ?float
    {
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})(?:[ T](\d{2}):(\d{2})(?::(\d{2}))?)?$/', trim($s), $m) !== 1 || !checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
            return null;
        }
        $ts = gmmktime((int) ($m[4] ?? 0), (int) ($m[5] ?? 0), (int) ($m[6] ?? 0), (int) $m[2], (int) $m[3], (int) $m[1]);
        return round($ts / 86400 + 25569, 8);
    }

    private static function num(int|float $n): string
    {
        if (is_int($n)) {
            return (string) $n;
        }
        $s = rtrim(rtrim(sprintf('%.10F', $n), '0'), '.');
        return $s === '-0' ? '0' : $s;
    }

    private static function str(mixed $v): string
    {
        return is_array($v) ? implode('; ', array_map('strval', $v)) : (string) ($v ?? '');
    }

    /** Escapa para XML y quita los caracteres de control que XML 1.0 no admite. */
    private static function x(string $s): string
    {
        $s = (string) preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', mb_scrub($s, 'UTF-8'));
        return htmlspecialchars($s, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }

    private static function col(int $i): string
    {
        $s = '';
        for ($i++; $i > 0; $i = intdiv($i - 1, 26)) {
            $s = chr(65 + ($i - 1) % 26) . $s;
        }
        return $s;
    }

    /** Nombre de hoja válido (≤ 31, sin : \ / ? * [ ]) y único. @param list<string> $used */
    private static function sheetName(string $name, array $used): string
    {
        $base = trim((string) preg_replace('/[:\\\\\/?*\[\]]/', ' ', $name), " '") ?: 'Hoja';
        $base = mb_substr($base, 0, 31);
        $n = $base;
        for ($i = 2; in_array(mb_strtolower($n), array_map('mb_strtolower', $used), true); $i++) {
            $n = mb_substr($base, 0, 31 - strlen((string) $i) - 1) . ' ' . $i;
        }
        return $n;
    }

    private static function head(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n";
    }

    /** Estilos: fuente Calibri 11, encabezado navy con texto blanco, formatos de número y fecha, colores de temperatura y banda alterna (dxf 0). */
    private static function styles(): string
    {
        $navy = 'FF0A1D33';
        $accent = 'FF087089';
        return self::head() . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<numFmts count="4"><numFmt numFmtId="164" formatCode="0.0&quot;%&quot;"/><numFmt numFmtId="165" formatCode="yyyy-mm-dd"/><numFmt numFmtId="166" formatCode="yyyy-mm-dd hh:mm"/><numFmt numFmtId="167" formatCode="#,##0.##"/></numFmts>'
            . '<fonts count="10">'
            . '<font><sz val="11"/><color rgb="FF1F2933"/><name val="Calibri"/><family val="2"/></font>'                    // 0 texto
            . '<font><b/><sz val="15"/><color rgb="' . $navy . '"/><name val="Calibri"/><family val="2"/></font>'          // 1 título
            . '<font><sz val="10"/><color rgb="FF5B6573"/><name val="Calibri"/><family val="2"/></font>'                   // 2 contexto
            . '<font><b/><sz val="11"/><color rgb="FFFFFFFF"/><name val="Calibri"/><family val="2"/></font>'               // 3 encabezado
            . '<font><b/><sz val="11"/><color rgb="FFB42318"/><name val="Calibri"/><family val="2"/></font>'               // 4 caliente
            . '<font><b/><sz val="11"/><color rgb="FFB54708"/><name val="Calibri"/><family val="2"/></font>'               // 5 tibio
            . '<font><b/><sz val="11"/><color rgb="FF175CD3"/><name val="Calibri"/><family val="2"/></font>'               // 6 frío
            . '<font><b/><sz val="12"/><color rgb="' . $accent . '"/><name val="Calibri"/><family val="2"/></font>'        // 7 sección
            . '<font><sz val="11"/><color rgb="FF667085"/><name val="Calibri"/><family val="2"/></font>'                   // 8 apagado
            . '<font><b/><sz val="11"/><color rgb="FF1F2933"/><name val="Calibri"/><family val="2"/></font>'               // 9 etiqueta
            . '</fonts>'
            . '<fills count="3"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill><fill><patternFill patternType="solid"><fgColor rgb="' . $navy . '"/><bgColor indexed="64"/></patternFill></fill></fills>'
            . '<borders count="3"><border><left/><right/><top/><bottom/><diagonal/></border>'
            . '<border><left/><right/><top/><bottom style="thin"><color rgb="FFE4E8EE"/></bottom><diagonal/></border>'
            . '<border><left/><right/><top/><bottom style="medium"><color rgb="' . $accent . '"/></bottom><diagonal/></border></borders>'
            . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            . '<cellXfs count="19">'
            . '<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'                                                                           // 0
            . '<xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1"><alignment vertical="center"/></xf>'                          // 1 título
            . '<xf numFmtId="0" fontId="2" fillId="0" borderId="0" xfId="0" applyFont="1"/>'                                                            // 2 contexto
            . '<xf numFmtId="0" fontId="3" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1" applyAlignment="1"><alignment vertical="center" wrapText="1" indent="1"/></xf>' // 3 encabezado
            . '<xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0" applyBorder="1" applyAlignment="1"><alignment vertical="center" indent="1"/></xf>'        // 4 texto
            . '<xf numFmtId="3" fontId="0" fillId="0" borderId="1" xfId="0" applyNumberFormat="1" applyBorder="1" applyAlignment="1"><alignment horizontal="right" vertical="center" indent="1"/></xf>' // 5 entero
            . '<xf numFmtId="167" fontId="0" fillId="0" borderId="1" xfId="0" applyNumberFormat="1" applyBorder="1" applyAlignment="1"><alignment horizontal="right" vertical="center" indent="1"/></xf>' // 6 decimal
            . '<xf numFmtId="164" fontId="0" fillId="0" borderId="1" xfId="0" applyNumberFormat="1" applyBorder="1" applyAlignment="1"><alignment horizontal="right" vertical="center" indent="1"/></xf>' // 7 porcentaje
            . '<xf numFmtId="165" fontId="0" fillId="0" borderId="1" xfId="0" applyNumberFormat="1" applyBorder="1" applyAlignment="1"><alignment horizontal="left" vertical="center" indent="1"/></xf>' // 8 fecha
            . '<xf numFmtId="166" fontId="0" fillId="0" borderId="1" xfId="0" applyNumberFormat="1" applyBorder="1" applyAlignment="1"><alignment horizontal="left" vertical="center" indent="1"/></xf>' // 9 fecha y hora
            . '<xf numFmtId="0" fontId="4" fillId="0" borderId="1" xfId="0" applyFont="1" applyBorder="1" applyAlignment="1"><alignment vertical="center" indent="1"/></xf>' // 10 caliente
            . '<xf numFmtId="0" fontId="5" fillId="0" borderId="1" xfId="0" applyFont="1" applyBorder="1" applyAlignment="1"><alignment vertical="center" indent="1"/></xf>' // 11 tibio
            . '<xf numFmtId="0" fontId="6" fillId="0" borderId="1" xfId="0" applyFont="1" applyBorder="1" applyAlignment="1"><alignment vertical="center" indent="1"/></xf>' // 12 frío
            . '<xf numFmtId="0" fontId="9" fillId="0" borderId="1" xfId="0" applyFont="1" applyBorder="1"/>'                                             // 13 etiqueta
            . '<xf numFmtId="0" fontId="7" fillId="0" borderId="2" xfId="0" applyFont="1" applyBorder="1" applyAlignment="1"><alignment vertical="bottom"/></xf>' // 14 sección
            . '<xf numFmtId="1" fontId="0" fillId="0" borderId="1" xfId="0" applyNumberFormat="1" applyBorder="1" applyAlignment="1"><alignment horizontal="left" vertical="center" indent="1"/></xf>' // 15 id
            . '<xf numFmtId="0" fontId="8" fillId="0" borderId="1" xfId="0" applyFont="1" applyBorder="1" applyAlignment="1"><alignment vertical="center" indent="1"/></xf>' // 16 apagado
            . '<xf numFmtId="0" fontId="3" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1" applyAlignment="1"><alignment horizontal="right" vertical="center" wrapText="1" indent="1"/></xf>' // 17 encabezado de número
            . '<xf numFmtId="0" fontId="7" fillId="0" borderId="2" xfId="0" applyFont="1" applyBorder="1" applyAlignment="1"><alignment horizontal="right" vertical="bottom" indent="1"/></xf>' // 18 sección, columna de número
            . '</cellXfs><cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>'
            . '<dxfs count="1"><dxf><fill><patternFill patternType="solid"><fgColor rgb="FFF3F6F9"/><bgColor rgb="FFF3F6F9"/></patternFill></fill></dxf></dxfs>'
            . '<tableStyles count="0" defaultTableStyle="TableStyleMedium2" defaultPivotStyle="PivotStyleLight16"/></styleSheet>';
    }

    /** ZIP (método deflate) de los archivos dados, en orden. @param array<string,string> $files */
    private static function zip(array $files): string
    {
        $out = '';
        $central = '';
        $n = 0;
        [$time, $date] = self::dosTime(time());
        foreach ($files as $name => $body) {
            $crc = crc32($body);
            $deflated = (string) gzdeflate($body, 6);
            $local = pack('VvvvvvVVVvv', 0x04034b50, 20, 0x0800, 8, $time, $date, $crc, strlen($deflated), strlen($body), strlen($name), 0);
            $offset = strlen($out);
            $out .= $local . $name . $deflated;
            $central .= pack('VvvvvvvVVVvvvvvVV', 0x02014b50, 20, 20, 0x0800, 8, $time, $date, $crc, strlen($deflated), strlen($body), strlen($name), 0, 0, 0, 0, 0, $offset) . $name;
            $n++;
        }
        return $out . $central . pack('VvvvvVVv', 0x06054b50, 0, 0, $n, $n, strlen($central), strlen($out), 0);
    }

    /** @return array{0:int,1:int} */
    private static function dosTime(int $ts): array
    {
        $d = getdate($ts);
        return [($d['hours'] << 11) | ($d['minutes'] << 5) | intdiv($d['seconds'], 2), (max(0, $d['year'] - 1980) << 9) | ($d['mon'] << 5) | $d['mday']];
    }
}
