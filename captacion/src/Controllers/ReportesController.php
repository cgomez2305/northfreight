<?php
/**
 * /reportes (solo administradores): rango de fechas con comparacion, embudo, tiempos, costos por canal, paginas de llegada, perfiles, equipos, estados y motivos de perdida
 * (definiciones en Services\Reports). POST /reportes/export descarga el CSV de una tabla (con proteccion contra formulas) y lo registra en activity_log.
 */

declare(strict_types=1);

namespace Captacion\Controllers;

use Captacion\Services\Export;
use Captacion\Services\ActivityLog;
use Captacion\Services\Reports;

final class ReportesController extends Responder
{
    public static function route(?string $sub): never
    {
        $user = self::user();
        self::requireAdmin($user);
        if ($sub === 'export') {
            self::export($user);
        }
        if ($sub !== null) {
            self::notFound();
        }
        self::index($user);
    }

    private static function index(array $user): never
    {
        $r = Reports::resolve($_GET);
        $cur = Reports::compute($r['from'], $r['to']);
        $prev = Reports::compute($r['prev_from'], $r['prev_to']);
        $cur['assignees'] = Reports::byAssignee($r['from'], $r['to']);   // AM: nombres de usuarios, solo administradores
        self::page('reportes', $user, 'reportes', [['Reportes', null], [$r['label'], null]], [
            'title' => 'Reportes', 'css' => ['charts', 'viz', 'reportes'], 'range' => $r, 'm' => $cur, 'p' => $prev, 'presets' => Reports::PRESETS, 'tables' => Reports::TABLES,
        ]);
    }

    private static function export(array $user): never
    {
        self::requirePost('/reportes');
        $table = is_string($_POST['table'] ?? null) ? $_POST['table'] : '';
        $fmt = Export::fmt($_POST['fmt'] ?? $_GET['fmt'] ?? null);
        if ($table === 'todo' && $fmt !== 'csv') {   // fase BB: el reporte completo, una hoja (o una clave JSON) por tabla, más el resumen del periodo
            self::exportAll($user, $fmt);
        }
        if (!isset(Reports::TABLES[$table])) {
            self::flash(false, 'Esa tabla no existe.');
            self::redirect('/reportes');
        }
        $r = Reports::resolve($_POST);
        $m = Reports::compute($r['from'], $r['to']);
        if ($table === 'responsables') {
            $m['assignees'] = Reports::byAssignee($r['from'], $r['to']);
        }
        $t = Reports::table($table, $m);
        ActivityLog::record('report_export', (int) $user['id'], 'report', null, ['table' => $table, 'range' => $r['key'], 'from' => $r['from_in'], 'to' => $r['to_in'], 'rows' => count($t['rows']), 'fmt' => $fmt]);
        self::sendExport(Export::file($fmt, 'reporte-' . $table . '-' . $r['from_in'] . '_' . $r['to_in'], [['name' => Reports::TABLES[$table], 'header' => $t['header'], 'rows' => $t['rows']]], [
            'title' => 'Reporte · ' . Reports::TABLES[$table], 'filters' => [['Periodo', $r['label']], ['Desde', $r['from_in']], ['Hasta', $r['to_in']]],
        ]));
    }

    /** Reporte completo del periodo en Excel o JSON: todas las tablas de Reports::TABLES, cada una en su hoja. */
    private static function exportAll(array $user, string $fmt): never
    {
        $r = Reports::resolve($_POST);
        $m = Reports::compute($r['from'], $r['to']);
        $m['assignees'] = Reports::byAssignee($r['from'], $r['to']);
        $tables = [];
        foreach (Reports::TABLES as $key => $label) {
            $t = Reports::table($key, $m);
            $tables[] = ['name' => $label, 'header' => $t['header'], 'rows' => $t['rows']];
        }
        ActivityLog::record('report_export', (int) $user['id'], 'report', null, ['table' => 'todo', 'range' => $r['key'], 'from' => $r['from_in'], 'to' => $r['to_in'], 'rows' => array_sum(array_map(static fn($t) => count($t['rows']), $tables)), 'fmt' => $fmt]);
        self::sendExport(Export::file($fmt, 'reporte-completo-' . $r['from_in'] . '_' . $r['to_in'], $tables, [
            'title' => 'Reporte · ' . $r['label'], 'filters' => [['Periodo', $r['label']], ['Desde', $r['from_in']], ['Hasta', $r['to_in']]],
            'notes' => [['Leads recibidos', (int) ($m['received'] ?? 0)], ['Calificados', (int) ($m['qualified'] ?? 0)], ['Presentados', (int) ($m['presented'] ?? 0)], ['Firmados', (int) ($m['signed'] ?? 0)]],
        ]));
    }
}
