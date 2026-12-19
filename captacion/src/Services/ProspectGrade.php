<?php
/**
 * Fase BH: calificación A/B/C/D de cada prospecto, cruzando datos públicos de FMCSA y, cuando hay suficientes llamadas, lo que el equipo ya aprendió (ProspectLearn).
 * No es una predicción: es un orden razonado de a quién llamar primero. Cada punto tiene su motivo visible (grade_factors).
 *
 *   Encaje con lo que vende NorthStar (Amazon Relay y dry van para owner-operators y flotas pequeñas):
 *     flota de 1 a 5 +15 (6 a 10 +8) · carga general declarada +10 · opera entre estados +10 (solo dentro de su estado −10) · correo personal (Gmail, Yahoo…) +5
 *   Momento:
 *     solicitud en trámite o autoridad de 90 días o menos +15 (180 +10, 365 +5) · reactivación o inspección de 14 días o menos +10
 *     declara 10.000 millas al año o menos (dato de este año o el anterior) con autoridad concedida de un año o menos +10 (puede estar parado buscando
 *     cargas; es un indicio, no un hecho; no cuenta en una solicitud en trámite, que todavía no puede rodar)
 *   Contacto: nombre del dueño +5 · correo +5 · teléfono +5
 *   Riesgo: sacado de servicio en 30 % o más de 2 o más inspecciones de los últimos 12 meses −15 (alguna sacada −5) · 2 o más suspensiones de la autoridad −10
 *   Aprendido de las llamadas del equipo (ProspectLearn): de −15 a +15, solo con datos suficientes.
 * Nota: A desde 65, B desde 45, C desde 25; D por debajo. Puntuación de 0 a 100.
 * Enriquecimiento (enrich): para los prospectos con enriched_at NULL, por lotes, se cruzan el censo ampliado (dueño, millas, operación), las inspecciones de 12 meses
 * (`fx4q-ay7w`, sacadas de servicio = oos_total distinto de '0'; oos_total es texto en la API) y el historial de autoridad (suspensiones). Corre en el cron de FMCSA, cada hora, tras las fuentes del día.
 */

declare(strict_types=1);

namespace Captacion\Services;

use Captacion\Clock;
use Captacion\Db;

final class ProspectGrade
{
    public const GRADES = ['A' => 'A · encaje muy alto', 'B' => 'B · buen encaje', 'C' => 'C · encaje medio', 'D' => 'D · encaje bajo'];
    public const THRESHOLDS = ['A' => 65, 'B' => 45, 'C' => 25];
    public const PERSONAL_DOMAINS = ['gmail.com', 'yahoo.com', 'hotmail.com', 'outlook.com', 'aol.com', 'icloud.com', 'live.com', 'msn.com', 'ymail.com', 'me.com', 'protonmail.com', 'att.net', 'comcast.net', 'sbcglobal.net', 'bellsouth.net'];
    public const LOW_MILES = 10000;
    public const ENRICH_BATCH = 50;

    public static function gradeOf(int $score): string
    {
        foreach (self::THRESHOLDS as $g => $min) {
            if ($score >= $min) {
                return $g;
            }
        }
        return 'D';
    }

    /** Dueño del censo en formato legible («NELSON N JIMENEZ» → «Nelson N Jimenez»); null si no es un nombre utilizable. */
    public static function ownerName(mixed $raw): ?string
    {
        $s = trim((string) preg_replace('/\s+/u', ' ', mb_scrub((string) $raw)));
        if ($s === '' || mb_strlen($s) < 3 || preg_match('/\d/', $s) === 1) {
            return null;
        }
        $s = mb_convert_case(mb_strtolower($s), MB_CASE_TITLE, 'UTF-8');
        return mb_substr($s, 0, 120);
    }

    /** Datos normalizados de una fila de prospects_fmcsa para calificarla y para aprender. @return array<string,mixed> */
    public static function features(array $r, int $now): array
    {
        $fd = is_array($r['fmcsa_data'] ?? null) ? $r['fmcsa_data'] : (Db::decode($r['fmcsa_data'] ?? null) ?: []);
        $cargo = is_array($r['cargo'] ?? null) ? $r['cargo'] : (Db::decode($r['cargo'] ?? null) ?: []);
        $fl = $r['fleet_size'] !== null && $r['fleet_size'] !== '' ? (int) $r['fleet_size'] : null;
        $days = static fn(?string $d): ?int => is_string($d) && preg_match('/^\d{4}-\d{2}-\d{2}/', $d) === 1 ? max(0, (int) floor(($now - (int) strtotime(substr($d, 0, 10) . ' 00:00:00 UTC')) / 86400)) : null;
        $src = (string) ($r['source'] ?? 'socrata');
        $ageDays = $days($r['authority_granted_at'] ?? null);
        $op = strtoupper((string) ($fd['carrier_operation'] ?? ''));
        $email = strtolower((string) ($r['email'] ?? ''));
        $domain = str_contains($email, '@') ? substr($email, (int) strrpos($email, '@') + 1) : '';
        $miles = isset($fd['mileage']) && is_numeric($fd['mileage']) ? (int) $fd['mileage'] : null;
        $milesYear = isset($fd['mileage_year']) && is_numeric($fd['mileage_year']) ? (int) $fd['mileage_year'] : null;
        $thisYear = (int) gmdate('Y', $now);
        $age = $src === 'fmcsa_pending' && $ageDays === null ? 'pending'
            : ($ageDays === null ? '?' : ($ageDays <= 90 ? '90' : ($ageDays <= 180 ? '180' : ($ageDays <= 365 ? '365' : 'old'))));
        return [
            'fleet' => $fl === null || $fl <= 0 ? '?' : ($fl <= 5 ? '1-5' : ($fl <= 10 ? '6-10' : '11+')),
            'fleet_n' => $fl,
            'cargo' => in_array('genfreight', $cargo, true) ? 'general' : ($cargo ? 'other' : '?'),
            'op' => $op === 'A' ? 'interstate' : (in_array($op, ['B', 'C'], true) ? 'intrastate' : '?'),
            'mail' => $email === '' ? 'none' : (in_array($domain, self::PERSONAL_DOMAINS, true) ? 'personal' : 'company'),
            'age' => $age,
            'age_days' => $ageDays,
            'signal_days' => in_array($src, ['fmcsa_reinstated', 'fmcsa_inspection'], true) ? $days($r['signal_at'] ?? null) : null,
            'source' => $src,
            'miles' => $miles,
            // pocas millas solo cuenta con autoridad ya concedida de un año o menos (una solicitud en trámite todavía no puede rodar) y con el dato del año pasado o de este
            'low_miles' => $miles === null || ($milesYear !== null && $milesYear < $thisYear - 1) ? '?' : ($miles <= self::LOW_MILES && in_array($age, ['90', '180', '365'], true) ? 'yes' : 'no'),
            'owner' => trim((string) ($r['owner_name'] ?? '')) !== '',
            'phone' => trim((string) ($r['phone'] ?? '')) !== '',
            'insp' => isset($fd['insp_12m']) ? (int) $fd['insp_12m'] : null,
            'oos' => isset($fd['oos_12m']) ? (int) $fd['oos_12m'] : null,
            'susp' => isset($fd['suspensions']) ? (int) $fd['suspensions'] : null,
            'lang' => in_array((string) ($r['lang'] ?? ''), ['en', 'es'], true) ? (string) $r['lang'] : '?',
        ];
    }

    /**
     * Fase BH (Carlos: «la prioridad alta no es que tenga calificación A, es que se alineen ciertos factores muy buenos»): el «momento ideal» exige TODO esto a la vez:
     * flota de 1 a 5, carga general declarada, opera entre estados, momento fresco (solicitud en trámite, autoridad de 90 días o menos, o reactivación o inspección de
     * 14 días o menos), sabemos por quién preguntar (dueño) y tiene teléfono, y ningún riesgo (sin sacadas de servicio en 30 % o más de sus inspecciones ni 2 o más
     * suspensiones). Además, en la prioridad solo cuenta con 1 intento sin respuesta como mucho (Prospects::prioritySql).
     * @return array{ok:bool,why:list<string>,miss:list<string>}
     */
    public static function prime(array $f): array
    {
        $risk = ($f['insp'] !== null && $f['oos'] !== null && $f['insp'] >= 2 && $f['oos'] / max(1, $f['insp']) >= 0.3) || ($f['susp'] !== null && $f['susp'] >= 2);
        $fresh = in_array($f['age'], ['pending', '90'], true) || ($f['signal_days'] !== null && $f['signal_days'] <= 14);
        $checks = [
            'flota chica' => $f['fleet'] === '1-5',
            'carga general' => $f['cargo'] === 'general',
            'opera entre estados' => $f['op'] === 'interstate',
            $f['age'] === 'pending' ? 'solicitud en trámite' : ($f['age'] === '90' ? 'autoridad nueva' : ($f['source'] === 'fmcsa_reinstated' ? 'reactivación reciente' : 'inspección reciente')) => $fresh,
            'dueño conocido' => $f['owner'],
            'con teléfono' => $f['phone'],
            'sin riesgo' => !$risk,
        ];
        $why = array_keys(array_filter($checks));
        return ['ok' => count($why) === count($checks), 'why' => $why, 'miss' => array_keys(array_filter($checks, static fn($v) => !$v))];
    }

    /**
     * Calificación de una fila. @param array|null $learn modelo de ProspectLearn::model() (null = se lee; [] = sin aprendizaje)
     * @return array{score:int,grade:string,factors:list<array{0:string,1:int}>,prime:bool}
     */
    public static function compute(array $r, int $now, ?array $learn = null): array
    {
        $f = self::features($r, $now);
        $out = [];
        $add = static function (string $label, int $pts) use (&$out): void {
            $out[] = [$label, $pts];
        };
        // Encaje
        if ($f['fleet'] === '1-5') {
            $add($f['fleet_n'] === 1 ? 'Una unidad: owner-operator' : 'Flota de ' . $f['fleet_n'] . ' unidades', 15);
        } elseif ($f['fleet'] === '6-10') {
            $add('Flota de ' . $f['fleet_n'] . ' unidades', 8);
        }
        if ($f['cargo'] === 'general') {
            $add('Carga general: encaja con dry van y Amazon Relay', 10);
        }
        if ($f['op'] === 'interstate') {
            $add('Opera entre estados', 10);
        } elseif ($f['op'] === 'intrastate') {
            $add('Solo opera dentro de su estado', -10);
        }
        if ($f['mail'] === 'personal') {
            $add('Correo personal: suele contestar el dueño', 5);
        }
        // Momento
        if ($f['age'] === 'pending') {
            $add('Solicitud de autoridad en trámite', 15);
        } elseif ($f['age'] === '90') {
            $add('Autoridad de ' . $f['age_days'] . ($f['age_days'] === 1 ? ' día' : ' días'), 15);
        } elseif ($f['age'] === '180') {
            $add('Autoridad de ' . $f['age_days'] . ' días', 10);
        } elseif ($f['age'] === '365') {
            $add('Autoridad de menos de un año', 5);
        }
        if ($f['signal_days'] !== null && $f['signal_days'] <= 14) {
            $ago = $f['signal_days'] === 0 ? 'hoy' : ($f['signal_days'] === 1 ? 'ayer' : 'hace ' . $f['signal_days'] . ' días');
            $add($f['source'] === 'fmcsa_reinstated' ? 'Reactivó su autoridad ' . $ago : 'Inspección reciente: está rodando', 10);
        }
        if ($f['low_miles'] === 'yes') {
            $add('Declara ' . number_format((int) $f['miles'], 0, ',', '.') . ' millas al año: puede estar buscando cargas', 10);
        }
        // Contacto
        if ($f['owner']) {
            $add('Nombre del dueño en FMCSA', 5);
        }
        if ($f['mail'] !== 'none') {
            $add('Tiene correo', 5);
        }
        if ($f['phone']) {
            $add('Tiene teléfono', 5);
        }
        // Riesgo
        if ($f['insp'] !== null && $f['oos'] !== null && $f['oos'] > 0) {
            if ($f['insp'] >= 2 && $f['oos'] / max(1, $f['insp']) >= 0.3) {
                $add('Sacado de servicio en ' . $f['oos'] . ' de ' . $f['insp'] . ' inspecciones (12 meses)', -15);
            } else {
                $add('Sacado de servicio en ' . $f['oos'] . ($f['oos'] === 1 ? ' inspección' : ' inspecciones') . ' (12 meses)', -5);
            }
        }
        if ($f['susp'] !== null && $f['susp'] >= 2) {
            $add('Autoridad suspendida ' . $f['susp'] . ' veces', -10);
        }
        $score = array_sum(array_column($out, 1));
        $learn ??= ProspectLearn::model();
        foreach (ProspectLearn::adjust($f, $learn) as $lf) {
            $out[] = $lf;
            $score += $lf[1];
        }
        $score = max(0, min(100, $score));
        return ['score' => $score, 'grade' => self::gradeOf($score), 'factors' => $out, 'prime' => self::prime($f)['ok']];
    }

    /** Recalcula y guarda la calificación de varias filas (o de todas las abiertas). @return int filas actualizadas */
    public static function regrade(?array $ids = null, ?int $now = null): int
    {
        $now ??= Clock::time();
        $learn = ProspectLearn::model();
        $n = 0;
        $last = 0;
        while (true) {
            $where = $ids !== null ? 'id IN (' . implode(',', array_map('intval', $ids ?: [0])) . ')' : "status NOT IN ('dnc') AND id > " . $last;
            $rows = Db::all("SELECT * FROM prospects_fmcsa WHERE $where ORDER BY id LIMIT 500");
            foreach ($rows as $r) {
                $g = self::compute($r, $now, $learn);
                Db::run("UPDATE prospects_fmcsa SET grade = ?, grade_score = ?, grade_factors = ?, fmcsa_data = JSON_SET(COALESCE(fmcsa_data, JSON_OBJECT()), '$.prime', ?) WHERE id = ?",
                    [$g['grade'], $g['score'], json_encode($g['factors'], JSON_UNESCAPED_UNICODE), $g['prime'] ? 1 : 0, $r['id']]);   // prime: momento ideal (prioridad alta)
                $n++;
                $last = (int) $r['id'];
            }
            if ($ids !== null || count($rows) < 500) {
                break;
            }
        }
        return $n;
    }

    /**
     * Cruza con FMCSA los prospectos sin enriquecer (enriched_at NULL), por lotes, y los califica.
     * @return array{done:int,error:?string}
     */
    public static function enrich(SocrataClient $client, int $max = 200, ?int $now = null): array
    {
        $now ??= Clock::time();
        $done = 0;
        $error = null;
        $since = (new \DateTimeImmutable('@' . $now))->modify('-12 months')->format('Ymd');
        try {
            while ($done < $max) {
                $rows = Db::all('SELECT id, usdot, owner_name, fmcsa_data FROM prospects_fmcsa WHERE enriched_at IS NULL ORDER BY id LIMIT ' . self::ENRICH_BATCH);
                if (!$rows) {
                    break;
                }
                $dots = array_values(array_unique(array_filter(array_map(static fn($r) => ltrim(preg_replace('/\D/', '', (string) $r['usdot']) ?? '', '0'), $rows))));
                $census = $insp = $oos = $susp = [];
                if ($dots) {
                    $in = implode(',', array_map(static fn($d) => "'" . $d . "'", $dots));
                    foreach ($client->query(ProspectImport::CENSUS_DATASET, ['$select' => 'dot_number,company_officer_1,mcs150_mileage,mcs150_mileage_year,carrier_operation', '$where' => 'dot_number in (' . $in . ')', '$limit' => (string) count($dots)]) as $c) {
                        $census[ltrim((string) ($c['dot_number'] ?? ''), '0')] = $c;
                    }
                    foreach ($client->query(ProspectSignals::INSPECTIONS_DATASET, ['$select' => 'dot_number,count(inspection_id) AS n,sum(case(oos_total!=\'0\',1,true,0)) AS o', '$where' => "insp_date>='" . $since . "' AND dot_number in (" . $in . ')', '$group' => 'dot_number', '$limit' => (string) count($dots)]) as $i) {
                        $k = ltrim((string) ($i['dot_number'] ?? ''), '0');
                        $insp[$k] = (int) ($i['n'] ?? 0);
                        $oos[$k] = (int) ($i['o'] ?? 0);
                    }
                    foreach ($client->query(ProspectImport::GRANTS_DATASET, ['$select' => 'usdot_number,count(*) AS n', '$where' => "op_auth_type='" . ProspectImport::AUTH_TYPE . "' AND op_auth_status='Inactive' AND upper(reason) like '%SUSPENSION%' AND usdot_number in (" . $in . ')', '$group' => 'usdot_number', '$limit' => (string) count($dots)]) as $s) {
                        $susp[ltrim((string) ($s['usdot_number'] ?? ''), '0')] = (int) ($s['n'] ?? 0);
                    }
                }
                $ids = [];
                foreach ($rows as $r) {
                    $dot = ltrim(preg_replace('/\D/', '', (string) $r['usdot']) ?? '', '0');
                    $fd = Db::decode($r['fmcsa_data']) ?: [];
                    $c = $census[$dot] ?? null;
                    if ($c !== null) {
                        if (isset($c['mcs150_mileage']) && is_numeric($c['mcs150_mileage'])) {
                            $fd['mileage'] = (int) $c['mcs150_mileage'];
                            $fd['mileage_year'] = isset($c['mcs150_mileage_year']) && is_numeric($c['mcs150_mileage_year']) ? (int) $c['mcs150_mileage_year'] : null;
                        }
                        if (!empty($c['carrier_operation'])) {
                            $fd['carrier_operation'] = mb_substr((string) $c['carrier_operation'], 0, 2);
                        }
                    }
                    $fd['insp_12m'] = $insp[$dot] ?? 0;
                    $fd['oos_12m'] = $oos[$dot] ?? 0;
                    $fd['suspensions'] = $susp[$dot] ?? 0;
                    $owner = $r['owner_name'] ?? null;
                    $owner = $owner !== null && $owner !== '' ? $owner : ($c !== null ? self::ownerName($c['company_officer_1'] ?? '') : null);
                    Db::run('UPDATE prospects_fmcsa SET fmcsa_data = ?, owner_name = ?, enriched_at = ? WHERE id = ?', [json_encode(array_filter($fd, static fn($v) => $v !== null), JSON_UNESCAPED_UNICODE), $owner, Clock::at($now), $r['id']]);
                    $ids[] = (int) $r['id'];
                    $done++;
                }
                self::regrade($ids, $now);
                usleep(100000);
            }
        } catch (SocrataUnavailable $e) {
            $error = mb_substr(Storage::redact($e->getMessage()), 0, 240);
            Integrations::record('socrata', false, $e->getMessage());
        }
        return ['done' => $done, 'error' => $error];
    }
}
