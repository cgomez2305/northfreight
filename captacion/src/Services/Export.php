<?php
/**
 * Exportaciones en varios formatos (fase BB): Excel (.xlsx con formato), CSV (idéntico al de siempre) y JSON.
 *
 * Todas las exportaciones del panel (leads por filtros, selección o periodo; Tabla con las columnas visibles; prospectos; actividad; reportes) construyen
 * una o varias TABLAS {name, header, rows} con los mismos valores que ya iban al CSV, y aquí se convierten al formato pedido:
 *  - csv: solo la primera tabla, byte a byte igual que antes (BOM, coma, protección contra fórmulas de Csv::cell).
 *  - xlsx: una hoja por tabla con título, contexto (fecha, filas y filtros), encabezado fijo, filtro automático y tipos reales (Xlsx), más una hoja
 *    «Resumen» con los filtros aplicados y los conteos por las columnas de agrupación pedidas (temperatura, etapa, fuente…).
 *  - json: {export, generated_at, zone, filters, count, rows} con un objeto por fila (claves = encabezados); varias tablas van en «tables».
 * El tipo de cada columna se deduce del encabezado y de los valores (Export::types), así que los productores no cambian.
 */

declare(strict_types=1);

namespace Captacion\Services;

use Captacion\Clock;

final class Export
{
    public const FORMATS = ['xlsx' => 'Excel (.xlsx)', 'csv' => 'CSV', 'json' => 'JSON'];
    public const MIME = [
        'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        'csv' => 'text/csv; charset=utf-8',
        'json' => 'application/json; charset=utf-8',
    ];

    /** Formato pedido (`fmt`); sin él o desconocido, CSV (las llamadas y enlaces anteriores a la fase BB siguen dando lo mismo). */
    public static function fmt(mixed $raw): string
    {
        return is_string($raw) && isset(self::FORMATS[$raw]) ? $raw : 'csv';
    }

    /** CSV de una tabla, exactamente como se generaba antes (BOM + una línea por fila con Csv::line). */
    public static function csv(array $header, array $rows): string
    {
        $out = "\xEF\xBB\xBF" . Csv::line($header);
        foreach ($rows as $r) {
            $out .= Csv::line($r);
        }
        return $out;
    }

    /**
     * Archivo listo para descargar.
     * @param list<array{name:string,header:list<string>,rows:list<list<mixed>>,title?:string}> $tables
     * @param array{title:string,filters?:list<array{0:string,1:string}>,group?:list<string>,notes?:list<array{0:string,1:mixed}>} $ctx
     * @return array{name:string,mime:string,body:string}
     */
    public static function file(string $fmt, string $base, array $tables, array $ctx): array
    {
        $fmt = self::fmt($fmt);
        $now = Clock::time();
        $stamp = Fmt::et($now)?->format('Y-m-d H:i') ?? gmdate('Y-m-d H:i', $now);
        $filters = array_values(array_filter($ctx['filters'] ?? [], static fn($p) => is_array($p) && (string) ($p[1] ?? '') !== ''));
        $name = $base . '.' . $fmt;   // $base ya trae la fecha o el periodo (los nombres de los CSV no cambian)
        if ($fmt === 'csv') {
            $t = $tables[0] ?? ['header' => [], 'rows' => []];
            return ['name' => $name, 'mime' => self::MIME['csv'], 'body' => self::csv($t['header'], $t['rows'])];
        }
        if ($fmt === 'json') {
            $doc = ['export' => $ctx['title'], 'generated_at' => $stamp, 'zone' => Fmt::zone(), 'filters' => (object) array_combine(array_column($filters, 0), array_column($filters, 1))];
            $conv = static function (array $t): array {
                $types = self::types($t['header'], $t['rows']);
                $out = [];
                foreach ($t['rows'] as $r) {
                    $o = [];
                    foreach (array_values($r) as $i => $v) {
                        $o[$t['header'][$i] ?? ('col' . ($i + 1))] = self::jsonValue($v, $types[$i] ?? 'text');
                    }
                    $out[] = $o;
                }
                return $out;
            };
            if (count($tables) === 1) {
                $doc['count'] = count($tables[0]['rows']);
                $doc['rows'] = $conv($tables[0]);
            } else {
                $doc['tables'] = [];
                foreach ($tables as $t) {
                    $doc['tables'][$t['name']] = ['count' => count($t['rows']), 'rows' => $conv($t)];
                }
            }
            $body = (string) json_encode($doc, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
            return ['name' => $name, 'mime' => self::MIME['json'], 'body' => $body . "\n"];
        }
        // xlsx
        $total = array_sum(array_map(static fn($t) => count($t['rows']), $tables));
        $filterText = $filters ? 'Filtros: ' . implode(' · ', array_map(static fn($p) => $p[0] . ': ' . $p[1], $filters)) : 'Sin filtros';
        $sheets = [];
        foreach ($tables as $t) {
            $n = count($t['rows']);
            $sheets[] = [
                'name' => $t['name'], 'title' => ($t['title'] ?? $t['name']) . ' · NorthStar Captación',
                'subtitle' => 'Generado el ' . $stamp . ' (' . Fmt::zone() . ') · ' . Fmt::num($n) . ($n === 1 ? ' fila' : ' filas') . ' · ' . $filterText,
                'header' => $t['header'], 'rows' => $t['rows'], 'types' => self::types($t['header'], $t['rows']),
            ];
        }
        $sections = [['heading' => 'Exportación', 'pairs' => array_merge(
            [['Contenido', $ctx['title']], ['Generado', $stamp . ' (' . Fmt::zone() . ')'], ['Filas', $total]],
            count($tables) > 1 ? array_map(static fn($t) => ['Hoja «' . $t['name'] . '»', count($t['rows'])], $tables) : [],
            $ctx['notes'] ?? []
        )]];
        $sections[] = ['heading' => 'Filtros aplicados', 'pairs' => $filters ?: [['Filtros', 'Ninguno: todos los registros']]];
        if (count($tables) === 1) {
            foreach ($ctx['group'] ?? [] as $col) {
                $i = array_search($col, $tables[0]['header'], true);
                if ($i === false) {
                    continue;
                }
                $counts = [];
                foreach ($tables[0]['rows'] as $r) {
                    $v = array_values($r)[$i] ?? '';
                    $k = trim(is_array($v) ? implode(', ', $v) : (string) $v);
                    $k = $k === '' ? 'Sin dato' : $k;
                    $counts[$k] = ($counts[$k] ?? 0) + 1;
                }
                if (!$counts) {
                    continue;
                }
                arsort($counts);
                $total = array_sum($counts);
                $sections[] = ['heading' => 'Por ' . mb_strtolower((string) preg_replace('/\s*\(.*\)$/', '', $col)), 'cols' => ['Filas', '% del total'],
                    'pairs' => array_map(static fn($k, $n) => [(string) $k, $n, round($n * 100 / max(1, $total), 1)], array_keys($counts), array_values($counts))];
            }
        }
        $sheets[] = ['name' => 'Resumen', 'kind' => 'summary', 'title' => $ctx['title'] . ' · Resumen', 'subtitle' => $filterText, 'sections' => $sections];
        return ['name' => $name, 'mime' => self::MIME['xlsx'], 'body' => Xlsx::build($sheets, ['title' => $ctx['title'], 'subject' => $filterText, 'created' => $now])];
    }

    /**
     * Tipo de cada columna (para Excel y JSON): por el encabezado primero (identificadores y teléfonos son texto aunque parezcan números; «%» es porcentaje;
     * «Temperatura» lleva color) y si no, por los valores (todos enteros, todos números, fechas «Y-m-d» o «Y-m-d H:i»).
     * @return list<string>
     */
    public static function types(array $header, array $rows): array
    {
        $out = [];
        foreach (array_values($header) as $i => $h) {
            $k = mb_strtolower((string) $h);
            if (preg_match('/\b(usdot|mc|teléfono|telefono|código|codigo|zip|ip|agente|dba)\b/u', $k) === 1) {
                $out[] = 'text';
                continue;
            }
            if ($k === 'id' || $k === 'lead' || str_starts_with($k, 'id ')) {
                $out[] = 'id';
                continue;
            }
            if (str_contains($k, '%')) {
                $out[] = 'pct';
                continue;
            }
            if (str_starts_with($k, 'temperatura')) {
                $out[] = 'temp';
                continue;
            }
            $seen = 0;
            $int = $num = $date = $dt = true;
            foreach ($rows as $r) {
                $v = array_values($r)[$i] ?? null;
                if ($v === null || $v === '' || is_array($v)) {
                    if (is_array($v) && $v) {
                        $int = $num = $date = $dt = false;
                    }
                    continue;
                }
                $s = is_string($v) ? trim($v) : $v;
                $seen++;
                $isInt = is_int($s) || (is_string($s) && preg_match('/^-?\d{1,15}$/', $s) === 1 && ($s === '0' || $s[0] !== '0' || str_starts_with($s, '-')));
                $isNum = $isInt || is_float($s) || (is_string($s) && preg_match('/^-?\d{1,15}\.\d+$/', $s) === 1);
                $int = $int && $isInt;
                $num = $num && $isNum;
                $date = $date && is_string($s) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $s) === 1;
                $dt = $dt && is_string($s) && preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}(:\d{2})?$/', $s) === 1;
                if ($seen >= 300 || (!$int && !$num && !$date && !$dt)) {
                    break;
                }
            }
            $out[] = $seen === 0 ? 'text' : ($int ? 'int' : ($num ? 'num' : ($date ? 'date' : ($dt ? 'datetime' : 'text'))));
        }
        return $out;
    }

    private static function jsonValue(mixed $v, string $type): mixed
    {
        if ($v === null || $v === '') {
            return null;
        }
        if (is_array($v)) {
            return array_values($v);
        }
        if (in_array($type, ['int', 'id', 'num', 'pct'], true) && is_numeric($v)) {
            return $v + 0;
        }
        return is_string($v) || is_int($v) || is_float($v) || is_bool($v) ? $v : (string) $v;
    }
}
