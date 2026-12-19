<?php
/** Exportacion a CSV: UTF-8 con BOM (Excel), separador coma y proteccion contra formulas (una celda que empieza por = + - @ tab o CR se prefija con ' ). */

declare(strict_types=1);

namespace Captacion\Services;

final class Csv
{
    public static function cell(mixed $v): string
    {
        $s = is_array($v) ? implode('; ', array_map('strval', $v)) : (string) ($v ?? '');
        $s = str_replace(["\r\n", "\r"], "\n", $s);
        if ($s !== '' && in_array($s[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            $s = "'" . $s;
        }
        if (preg_match('/[",\n]/', $s) === 1) {
            $s = '"' . str_replace('"', '""', $s) . '"';
        }
        return $s;
    }

    public static function line(array $cells): string
    {
        return implode(',', array_map([self::class, 'cell'], $cells)) . "\r\n";
    }

    /** Cuerpo completo del CSV de leads. @param list<array> $rows filas de LeadQuery::exportRows */
    public static function leads(array $rows): string
    {
        $t = self::leadsTable($rows);
        return Export::csv($t['header'], $t['rows']);
    }

    /** Tabla de leads (encabezado y filas) que comparten el CSV, el Excel y el JSON (fase BB). @return array{header:list<string>,rows:list<list<mixed>>} */
    public static function leadsTable(array $rows): array
    {
        $t = ['header' => [
            'ID', 'Recibido (' . Fmt::zone() . ')', 'Nombre', 'Perfil', 'Teléfono', 'Correo', 'Estado', 'Idioma', 'Equipo', 'Camiones', 'Años de experiencia', 'USDOT',
            'Puntuación', 'Temperatura', 'Etapa', 'Motivo de pérdida', 'Fuente', 'Página de llegada', 'Primer contacto (' . Fmt::zone() . ')',
        ], 'rows' => []];
        foreach ($rows as $r) {
            $t['rows'][] = [
                $r['id'], Fmt::et((string) $r['created_at'])?->format('Y-m-d H:i') ?? '', Fmt::name($r), Catalog::label(Catalog::PROFILES, $r['profile']),
                $r['phone_e164'], $r['email'], $r['state'], Catalog::label(Catalog::LANGS, $r['language']),
                array_map(static fn($x) => Catalog::label(Catalog::EQUIPMENT, (string) $x), (array) (\Captacion\Db::decode($r['equipment_types']) ?? [])),   // fase BB: nombres legibles (antes iban los códigos dry-van, power-only…)
                $r['truck_count'], $r['years_experience'], $r['usdot'], $r['score'], Catalog::label(Catalog::TEMPS, $r['temperature']), Catalog::stageAny($r['stage']),
                $r['lost_reason'] !== null ? Catalog::label(Catalog::LOSS_REASONS, $r['lost_reason']) : '', Catalog::source($r['source']), $r['landing_page'],
                $r['first_contact_at'] !== null ? (Fmt::et((string) $r['first_contact_at'])?->format('Y-m-d H:i') ?? '') : '',
            ];
        }
        return $t;
    }

    /** CSV de la lista de prospectos FMCSA. @param list<array> $rows filas de Prospects::exportRows */
    public static function prospects(array $rows, int $now): string
    {
        $t = self::prospectsTable($rows);
        return Export::csv($t['header'], $t['rows']);
    }

    /** Tabla de prospectos para CSV, Excel y JSON. @return array{header:list<string>,rows:list<list<mixed>>} */
    public static function prospectsTable(array $rows): array
    {
        $t = ['header' => [
            'USDOT', 'MC', 'Razón social', 'DBA', 'Teléfono', 'Correo en FMCSA', 'Estado', 'Ciudad', 'Autoridad concedida', 'Unidades', 'Conductores', 'Carga declarada', 'Estado en la lista',
            'Intentos sin respuesta', 'Último resultado', 'Último intento (' . Fmt::zone() . ')', 'Siguiente intento (' . Fmt::zone() . ')', 'Lead',
            'Dueño (FMCSA)', 'Calificación', 'Puntuación', 'Origen',   // fase BH (al final: no mueve las columnas de antes)
        ], 'rows' => []];
        foreach ($rows as $r) {
            $t['rows'][] = [
                $r['usdot'], $r['mc_number'], $r['legal_name'], $r['dba'], $r['phone'], $r['email'], $r['state'], $r['city'], $r['authority_granted_at'], $r['fleet_size'], $r['drivers'],
                \Captacion\Db::decode($r['cargo']), Prospects::STATUSES[$r['status']] ?? $r['status'], $r['attempts'], $r['last_result'] !== null ? (Prospects::RESULTS[$r['last_result']] ?? $r['last_result']) : '',
                $r['last_call_at'] !== null ? (Fmt::et((string) $r['last_call_at'])?->format('Y-m-d H:i') ?? '') : '', $r['next_call_at'] !== null ? (Fmt::et((string) $r['next_call_at'])?->format('Y-m-d H:i') ?? '') : '',
                $r['converted_lead_id'],
                $r['owner_name'] ?? '', $r['grade'] ?? '', isset($r['grade_score']) ? (int) $r['grade_score'] : '', Prospects::SOURCES[$r['source'] ?? ''] ?? ($r['source'] ?? ''),
            ];
        }
        return $t;
    }
}
