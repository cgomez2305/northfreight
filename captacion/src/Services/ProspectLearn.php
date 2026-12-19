<?php
/**
 * Fase BH: lo que el equipo ya aprendió llamando. Con las llamadas registradas (prospect_calls) se mide, por tipo de carrier, qué parte de los que CONTESTARON
 * terminó «Interesado», y se compara con el promedio. Los tipos que se interesan más suben la calificación y los que menos la bajan (ProspectGrade).
 *
 *   Tipos: flota (1 a 5, 6 a 10, 11+), carga (general u otra), operación (entre estados o solo en su estado), correo (personal o de empresa), antigüedad
 *   (en trámite, 90, 180, 365 días, más), pocas millas, origen e idioma.
 *   Solo se usa con datos suficientes: MIN_REACHED contestaron y MIN_POS interesados en total, y MIN_SEG que contestaron dentro de cada tipo. Se suaviza hacia el
 *   promedio (SMOOTH: como si cada tipo tuviera además SMOOTH llamadas promedio), cada tipo mueve de −MAX_ADJ a +MAX_ADJ y el total de −MAX_TOTAL a +MAX_TOTAL.
 *   Se recalcula una vez al día en el cron de FMCSA (y al pulsar «Recalcular» en Configuración > Prospectos) y se guarda en el ajuste prospects.learn.
 * Es estadística simple y transparente, no una caja negra: cada ajuste dice de dónde sale («flota de 1 a 5: 2,1 veces el promedio»).
 */

declare(strict_types=1);

namespace Captacion\Services;

use Captacion\Clock;
use Captacion\Db;

final class ProspectLearn
{
    public const KEY = 'prospects.learn';
    public const MIN_REACHED = 60;
    public const MIN_POS = 5;
    public const MIN_SEG = 12;
    public const SMOOTH = 20;
    public const MAX_ADJ = 8;
    public const MAX_TOTAL = 15;
    /** tipo => [nombre, [valor => etiqueta]] (los valores salen de ProspectGrade::features) */
    public const DIMS = [
        'fleet' => ['Flota', ['1-5' => 'flota de 1 a 5', '6-10' => 'flota de 6 a 10', '11+' => 'flota de más de 10']],
        'cargo' => ['Carga', ['general' => 'carga general', 'other' => 'otra carga']],
        'op' => ['Operación', ['interstate' => 'opera entre estados', 'intrastate' => 'solo dentro de su estado']],
        'mail' => ['Correo', ['personal' => 'correo personal', 'company' => 'correo de empresa', 'none' => 'sin correo']],
        'age' => ['Autoridad', ['pending' => 'solicitud en trámite', '90' => 'autoridad de 90 días o menos', '180' => 'autoridad de 91 a 180 días', '365' => 'autoridad de 6 a 12 meses', 'old' => 'autoridad de más de un año']],
        'low_miles' => ['Millas', ['yes' => 'pocas millas declaradas', 'no' => 'millas normales']],
        'source' => ['Origen', ['socrata' => 'autoridades nuevas', 'fmcsa_pending' => 'solicitudes en trámite', 'fmcsa_reinstated' => 'autoridades reactivadas', 'fmcsa_inspection' => 'inspecciones en carretera', 'manual' => 'añadidos a mano', 'csv' => 'importados de CSV']],
        'lang' => ['Idioma', ['en' => 'prefieren inglés', 'es' => 'prefieren español']],
    ];

    /** Modelo guardado (o [] si todavía no hay datos suficientes). @return array */
    public static function model(): array
    {
        $m = Settings::get(self::KEY);
        return is_array($m) && !empty($m['active']) ? $m : [];
    }

    /** Estado para mostrar (aunque no esté activo). */
    public static function state(): ?array
    {
        $m = Settings::get(self::KEY);
        return is_array($m) ? $m : null;
    }

    /** Recalcula el modelo con todas las llamadas registradas y lo guarda. @return array el modelo */
    public static function compute(?int $now = null): array
    {
        $now ??= Clock::time();
        $rows = Db::all(
            "SELECT p.*, x.reached, x.interested FROM (SELECT prospect_id, MAX(result IN ('talked', 'interested', 'not_interested', 'dnc')) reached, MAX(result = 'interested') interested
               FROM prospect_calls GROUP BY prospect_id) x JOIN prospects_fmcsa p ON p.id = x.prospect_id WHERE x.reached = 1"
        );
        $reached = count($rows);
        $pos = 0;
        $seg = [];
        foreach ($rows as $r) {
            $f = ProspectGrade::features($r, $now);
            $isPos = (int) $r['interested'] === 1 || $r['converted_at'] !== null ? 1 : 0;
            $pos += $isPos;
            foreach (self::DIMS as $dim => [, $vals]) {
                $v = (string) ($f[$dim] ?? '?');
                if (!isset($vals[$v])) {
                    continue;
                }
                $seg[$dim][$v]['n'] = ($seg[$dim][$v]['n'] ?? 0) + 1;
                $seg[$dim][$v]['pos'] = ($seg[$dim][$v]['pos'] ?? 0) + $isPos;
            }
        }
        $base = $reached > 0 ? $pos / $reached : 0.0;
        $active = $reached >= self::MIN_REACHED && $pos >= self::MIN_POS;
        $factors = [];
        foreach ($seg as $dim => $vals) {
            foreach ($vals as $v => $s) {
                $rate = ($s['pos'] + self::SMOOTH * $base) / ($s['n'] + self::SMOOTH);
                $ratio = $base > 0 ? $rate / $base : 1.0;
                $adj = $s['n'] >= self::MIN_SEG ? (int) max(-self::MAX_ADJ, min(self::MAX_ADJ, round(($ratio - 1) * 10))) : 0;
                $factors[$dim][$v] = ['n' => $s['n'], 'pos' => $s['pos'], 'raw' => $s['n'] > 0 ? round($s['pos'] / $s['n'], 4) : 0, 'ratio' => round($ratio, 3), 'adj' => $adj];
            }
        }
        $model = ['active' => $active, 'at' => Clock::at($now), 'reached' => $reached, 'pos' => $pos, 'base' => round($base, 4), 'factors' => $factors];
        Settings::set(self::KEY, $model);
        return $model;
    }

    /** Ajustes del modelo para unos datos de ProspectGrade::features. @return list<array{0:string,1:int}> */
    public static function adjust(array $f, array $model): array
    {
        if (empty($model['active']) || empty($model['factors'])) {
            return [];
        }
        $out = [];
        $total = 0;
        foreach (self::DIMS as $dim => [, $vals]) {
            $v = (string) ($f[$dim] ?? '?');
            $x = $model['factors'][$dim][$v] ?? null;
            if (!is_array($x) || (int) $x['adj'] === 0) {
                continue;
            }
            $adj = (int) $x['adj'];
            $adj = max(-self::MAX_TOTAL - $total, min(self::MAX_TOTAL - $total, $adj));
            if ($adj === 0) {
                continue;
            }
            $total += $adj;
            $out[] = ['Según tus llamadas: ' . $vals[$v] . ' se interesa ' . number_format((float) $x['ratio'], 1, ',', '.') . ' veces el promedio', $adj];
        }
        return $out;
    }
}
