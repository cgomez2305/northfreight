<?php
declare(strict_types=1);

use Captacion\Clock;
use Captacion\Db;
use Captacion\Services\Csv;
use Captacion\Services\ProspectGrade;
use Captacion\Services\ProspectLearn;
use Captacion\Services\ProspectReport;
use Captacion\Services\Prospects;
use Captacion\Services\ProspectScript;
use Captacion\Services\Settings;
use Captacion\Services\SocrataClient;
use CaptacionTests\Panel;
use CaptacionTests\T;

/**
 * Fase BH (2026-12-19, Carlos: «¿podrías darles una calificación cruzando datos…? la idea es poder captar clientes en frío»): calificación A/B/C/D de cada prospecto
 * (encaje, momento, contacto, riesgo y lo aprendido de las llamadas), nombre del dueño de FMCSA y {dueño} en el guion.
 */
return static function (array $ctx): void {
    T::reset(true);
    Settings::clear();
    $admin = Panel::user('admin');
    $now = (new DateTimeImmutable('2026-12-19 17:00:00', new DateTimeZone('UTC')))->getTimestamp();
    Clock::travel($now - time());
    $day = static fn(int $d): string => gmdate('Y-m-d', $now - $d * 86400);

    // ------------------------------------------------------------------ Dueño
    T::eq(ProspectGrade::ownerName('NELSON N JIMENEZ'), 'Nelson N Jimenez', 'dueño: el nombre del censo pasa a formato legible');
    T::ok(ProspectGrade::ownerName('') === null && ProspectGrade::ownerName('12345') === null && ProspectGrade::ownerName('AB') === null, '  vacío, con números o demasiado corto: no se usa');

    // ------------------------------------------------------------------ Cálculo
    $base = ['source' => 'socrata', 'fleet_size' => 1, 'cargo' => ['genfreight'], 'email' => 'joe@gmail.com', 'phone' => '+15125550101', 'owner_name' => 'Joe Smith',
        'authority_granted_at' => $day(40), 'signal_at' => null, 'lang' => null, 'fmcsa_data' => ['carrier_operation' => 'A', 'mileage' => 5000, 'mileage_year' => 2026, 'insp_12m' => 0, 'oos_12m' => 0, 'suspensions' => 0]];
    $g = ProspectGrade::compute($base, $now, []);
    $labels = array_column($g['factors'], 1, 0);
    T::ok($g['grade'] === 'A' && $g['score'] === 80, 'owner-operator con autoridad de 40 días, carga general, entre estados, Gmail y pocas millas: A (80)');
    T::ok(($labels['Una unidad: owner-operator'] ?? 0) === 15 && ($labels['Carga general: encaja con dry van y Amazon Relay'] ?? 0) === 10 && isset($labels['Declara 5.000 millas al año: puede estar buscando cargas']),
        '  cada punto tiene su motivo visible');
    $g2 = ProspectGrade::compute(['fmcsa_data' => ['carrier_operation' => 'C'] + $base['fmcsa_data']] + $base, $now, []);
    T::eq($g['score'] - $g2['score'], 20, 'solo opera dentro de su estado: −10 en lugar de +10');
    $g3 = ProspectGrade::compute(['fmcsa_data' => ['insp_12m' => 5, 'oos_12m' => 2] + $base['fmcsa_data']] + $base, $now, []);
    T::eq($g['score'] - $g3['score'], 15, 'sacado de servicio en 2 de 5 inspecciones: −15');
    $g4 = ProspectGrade::compute(['fmcsa_data' => ['insp_12m' => 5, 'oos_12m' => 1] + $base['fmcsa_data']] + $base, $now, []);
    T::eq($g['score'] - $g4['score'], 5, 'una sola sacada de servicio en 5: −5');
    $g5 = ProspectGrade::compute(['fmcsa_data' => ['suspensions' => 2] + $base['fmcsa_data']] + $base, $now, []);
    T::eq($g['score'] - $g5['score'], 10, 'autoridad suspendida 2 veces: −10');
    $pend = ProspectGrade::compute(['source' => 'fmcsa_pending', 'authority_granted_at' => null, 'fmcsa_data' => ['mileage' => 0, 'mileage_year' => 2026] + $base['fmcsa_data']] + $base, $now, []);
    $pl = array_column($pend['factors'], 0);
    T::ok(in_array('Solicitud de autoridad en trámite', $pl, true) && !preg_grep('/millas/', $pl), 'solicitud en trámite: +15 y sin bono de pocas millas (todavía no puede rodar)');
    $stale = ProspectGrade::compute(['fmcsa_data' => ['mileage_year' => 2023] + $base['fmcsa_data']] + $base, $now, []);
    T::eq($g['score'] - $stale['score'], 10, 'millas de un año viejo (2023) no cuentan');
    $big = ProspectGrade::compute(['fleet_size' => 30, 'cargo' => [], 'email' => 'ops@bigfleet.com', 'owner_name' => null, 'authority_granted_at' => $day(900), 'fmcsa_data' => ['carrier_operation' => 'C']] + $base, $now, []);
    T::ok($big['grade'] === 'D', 'flota grande, autoridad vieja, solo en su estado, sin carga general: D (' . $big['score'] . ')');
    T::ok(ProspectGrade::gradeOf(65) === 'A' && ProspectGrade::gradeOf(64) === 'B' && ProspectGrade::gradeOf(45) === 'B' && ProspectGrade::gradeOf(25) === 'C' && ProspectGrade::gradeOf(24) === 'D', 'cortes: A 65, B 45, C 25');

    // ------------------------------------------------------------------ Enriquecimiento (FMCSA simulado) y guardado
    $ins = static function (string $dot, array $x = []) use ($now): int {
        return (int) Db::insert('prospects_fmcsa', $x + ['usdot' => $dot, 'legal_name' => 'CARRIER ' . $dot . ' LLC', 'phone' => '+1512555' . substr($dot, -4), 'email' => 'c' . $dot . '@gmail.com',
            'state' => 'TX', 'fleet_size' => 1, 'cargo' => ['genfreight'], 'authority_granted_at' => gmdate('Y-m-d', $now - 30 * 86400), 'fmcsa_data' => ['carrier_operation' => 'A'], 'source' => 'socrata',
            'status' => 'to_call', 'attempts' => 0, 'listed_on' => gmdate('Y-m-d', $now), 'created_at' => Clock::now(), 'updated_at' => Clock::now()]);
    };
    $a = $ins('9500001');
    $b = $ins('9500002');
    $log = [];
    $http = static function (string $url) use (&$log): array {
        parse_str((string) parse_url($url, PHP_URL_QUERY), $q);
        $log[] = $url;
        $path = (string) parse_url($url, PHP_URL_PATH);
        $out = [];
        if (str_contains($path, 'az4n-8mr2')) {
            $out = [['dot_number' => '9500001', 'company_officer_1' => 'MARIA  LOPEZ', 'mcs150_mileage' => '3000', 'mcs150_mileage_year' => '2026', 'carrier_operation' => 'A'],
                ['dot_number' => '9500002', 'company_officer_1' => 'JOHN DOE', 'mcs150_mileage' => '120000', 'mcs150_mileage_year' => '2026', 'carrier_operation' => 'C']];
        } elseif (str_contains($path, 'fx4q-ay7w')) {
            T::ok(str_contains((string) $q['$select'], "oos_total!='0'") && ($q['$group'] ?? '') === 'dot_number', '  inspecciones: una sola consulta agrupada por USDOT (oos_total es texto en la API)');
            $out = [['dot_number' => '9500002', 'n' => '4', 'o' => '2']];
        } elseif (str_contains($path, 'yu5v-wbh6')) {
            $out = [['usdot_number' => '9500002', 'n' => '3']];
        }
        return ['status' => 200, 'body' => (string) json_encode($out)];
    };
    $client = new SocrataClient(static fn(string $u, array $h): array => $http($u), static function (float $s): void {});
    $r = ProspectGrade::enrich($client, 100, $now);
    $pa = Db::one('SELECT * FROM prospects_fmcsa WHERE id = ?', [$a]);
    $pb = Db::one('SELECT * FROM prospects_fmcsa WHERE id = ?', [$b]);
    $fb = Db::decode($pb['fmcsa_data']);
    T::ok($r['done'] === 2 && $r['error'] === null && count($log) === 3, 'enriquecer: 2 prospectos con 3 consultas a FMCSA (censo, inspecciones, suspensiones)');
    T::ok($pa['owner_name'] === 'Maria Lopez' && $pa['enriched_at'] !== null && $pa['grade'] === 'A', '  guarda el dueño, marca la fecha y califica (A)');
    T::ok($fb['insp_12m'] === 4 && $fb['oos_12m'] === 2 && $fb['suspensions'] === 3 && $fb['carrier_operation'] === 'C' && $fb['mileage'] === 120000, '  guarda inspecciones, sacadas de servicio, suspensiones, operación y millas');
    T::ok(in_array($pb['grade'], ['C', 'D'], true) && str_contains((string) $pb['grade_factors'], 'Sacado de servicio en 2 de 4'), '  y el riesgo baja la calificación (' . $pb['grade'] . ')');
    T::eq(ProspectGrade::enrich($client, 100, $now)['done'], 0, '  lo ya enriquecido no se vuelve a consultar');

    // ------------------------------------------------------------------ Prioridad, filtro, guion, reportes y exportación
    [$psql, $pp] = Prospects::prioritySql($now);
    $prio = static fn(int $id): int => (int) Db::value("SELECT $psql FROM prospects_fmcsa p WHERE p.id = ?", array_merge($pp, [$id]));
    T::ok($prio($a) > $prio($b), 'prioridad: la A va antes que la de riesgo');
    T::eq($prio($a), (int) round((int) $pa['grade_score'] * 0.4) + 60, '  momento ideal (flota chica, carga general, entre estados, autoridad nueva, dueño, teléfono, sin riesgo): 40 % de la puntuación + 60');
    $info = Prospects::priorityInfo($pa + ['prio' => $prio($a), 'replied_new' => 0, 'clicked_new' => 0, 'cargo' => ['genfreight']], $now);
    T::ok($info['level'] === 'high' && in_array('Momento ideal: flota chica, carga general, opera entre estados, autoridad nueva, dueño conocido, con teléfono, sin riesgo', $info['why'], true)
        && !in_array('Flota de 1 a 5', $info['why'], true), '  «Prioridad alta» y dice qué factores se alinean');
    // Carlos: «la prioridad alta no es que tenga calificación A, es que se alineen ciertos factores muy buenos»
    Db::run("UPDATE prospects_fmcsa SET owner_name = NULL WHERE id = ?", [$a]);
    ProspectGrade::regrade([$a], $now);
    $pa2 = Db::one('SELECT * FROM prospects_fmcsa WHERE id = ?', [$a]);
    $lvl = static fn(array $r): string => Prospects::priorityInfo($r + ['prio' => $prio((int) $r['id']), 'replied_new' => 0, 'clicked_new' => 0], $now)['level'];
    T::ok($pa2['grade'] === 'A' && $lvl($pa2) === 'mid', 'una A a la que le falta un factor (no sabemos por quién preguntar) queda en prioridad media, no alta');
    Db::run("UPDATE prospects_fmcsa SET owner_name = 'Maria Lopez', attempts = 2 WHERE id = ?", [$a]);
    ProspectGrade::regrade([$a], $now);
    T::ok($lvl(Db::one('SELECT * FROM prospects_fmcsa WHERE id = ?', [$a])) !== 'high', '  y el momento ideal deja de contar tras 2 intentos sin respuesta');
    Db::run("UPDATE prospects_fmcsa SET status = 'interested', next_call_at = ? WHERE id = ?", [gmdate('Y-m-d H:i:s', $now - 60), $b]);
    $pb2 = Db::one('SELECT * FROM prospects_fmcsa WHERE id = ?', [$b]);
    $ib = Prospects::priorityInfo($pb2 + ['prio' => $prio($b), 'replied_new' => 0, 'clicked_new' => 0], $now);
    T::ok($ib['level'] === 'high' && in_array('Dijo «Interesado»: seguimiento que toca hoy', $ib['why'], true), 'interés real (dijo «Interesado» y toca su seguimiento): prioridad alta aunque su calificación sea baja (' . $pb2['grade'] . ')');
    Db::run("UPDATE prospects_fmcsa SET status = 'to_call', next_call_at = NULL WHERE id = ?", [$b]);
    Db::run("UPDATE prospects_fmcsa SET attempts = 0 WHERE id = ?", [$a]);
    ProspectGrade::regrade([$a], $now);
    $f = Prospects::filters(['tab' => 'all', 'gr' => 'a,z']);
    [$wsql, $wp] = Prospects::whereFor($f, $now);
    T::ok($f['gr'] === 'A' && array_column(Db::all("SELECT p.id FROM prospects_fmcsa p WHERE $wsql", $wp), 'id') === [$a], 'filtro «Calificación»: solo letras válidas y devuelve esas');

    $v = ProspectScript::vars($pa, 'Ana');
    $en = ProspectScript::html('Hi, am I speaking with {dueño}?', $v, 'en');
    $esNo = ProspectScript::html('Hola, ¿hablo con {dueño}?', ProspectScript::vars(['owner_name' => null, 'legal_name' => 'ACME LLC'] + $pa, 'Ana'), 'es');
    T::ok(str_contains($en, 'speaking with Maria Lopez?') && str_contains($esNo, 'hablo con el dueño de'), 'guion: {dueño} dice el nombre del dueño; si no se conoce, «el dueño de …» en el idioma del guion');
    T::ok(str_contains(ProspectScript::DEFAULTS['en'], '{dueño}') && str_contains(ProspectScript::DEFAULTS['es'], '{dueño}'), '  el guion de fábrica pregunta por el dueño');

    Db::insert('prospect_calls', ['prospect_id' => $a, 'user_id' => $admin['id'], 'result' => 'interested', 'attempt_no' => 1, 'created_at' => Clock::now()]);
    $bd = ProspectReport::breakdown('grade', $now - 86400, $now + 60);
    T::ok(count($bd) === 1 && $bd[0]['key'] === 'A' && $bd[0]['interested'] === 1 && $bd[0]['label'] === 'A · encaje muy alto', 'Reportes: llamados e interesados por calificación');
    $t = Csv::prospectsTable(Db::all('SELECT * FROM prospects_fmcsa WHERE id = ?', [$a]));
    T::ok(array_slice($t['header'], -4) === ['Dueño (FMCSA)', 'Calificación', 'Puntuación', 'Origen'] && array_slice($t['rows'][0], -4, 2) === ['Maria Lopez', 'A'], 'exportación: dueño, calificación, puntuación y origen al final (no mueven las columnas de antes)');

    // ------------------------------------------------------------------ Aprendizaje
    Db::run('DELETE FROM prospect_calls');
    $m = ProspectLearn::compute($now);
    T::ok(!$m['active'] && ProspectLearn::model() === [], 'aprendizaje: sin llamadas no ajusta nada');
    // 80 contestaron: los de una unidad se interesan 12 de 40; los de 6 a 10, 2 de 40
    for ($i = 0; $i < 80; $i++) {
        $one = $i < 40;
        $id = $ins((string) (9600000 + $i), ['fleet_size' => $one ? 1 : 8]);
        $res = ($one && $i < 12) || (!$one && $i < 42) ? 'interested' : 'not_interested';
        Db::insert('prospect_calls', ['prospect_id' => $id, 'user_id' => $admin['id'], 'result' => $res, 'attempt_no' => 1, 'created_at' => Clock::now()]);
    }
    $m = ProspectLearn::compute($now);
    T::ok($m['active'] && $m['reached'] === 80 && $m['pos'] === 14, 'aprendizaje: con 80 que contestaron y 14 interesados se activa');
    $up = $m['factors']['fleet']['1-5']['adj'];
    $down = $m['factors']['fleet']['6-10']['adj'];
    T::ok($up > 0 && $down < 0 && $up <= ProspectLearn::MAX_ADJ && $down >= -ProspectLearn::MAX_ADJ, 'el tipo que más se interesa sube (+' . $up . ') y el que menos baja (' . $down . '), con tope de ±' . ProspectLearn::MAX_ADJ);
    $adj = ProspectLearn::adjust(['fleet' => '1-5'], $m);
    T::ok(count($adj) === 1 && str_starts_with($adj[0][0], 'Según tus llamadas: flota de 1 a 5 se interesa') && $adj[0][1] === $up, '  y la ficha dice de dónde sale («Según tus llamadas: …»)');
    $before = (int) Db::value('SELECT grade_score FROM prospects_fmcsa WHERE id = ?', [$a]);
    ProspectGrade::regrade([$a], $now);
    T::eq((int) Db::value('SELECT grade_score FROM prospects_fmcsa WHERE id = ?', [$a]), min(100, $before + $up), 'recalificar aplica lo aprendido');
    $many = ['fleet' => '1-5', 'cargo' => 'general', 'op' => 'interstate', 'mail' => 'personal', 'age' => '90'];
    $fake = ['active' => true, 'factors' => array_map(static fn($vals) => array_map(static fn() => ['adj' => 8, 'ratio' => 2.0, 'n' => 50], $vals), array_map(static fn($d) => $d[1], ProspectLearn::DIMS))];
    T::eq(array_sum(array_column(ProspectLearn::adjust($many, $fake), 1)), ProspectLearn::MAX_TOTAL, 'el ajuste total no pasa de ±' . ProspectLearn::MAX_TOTAL);

    // ------------------------------------------------------------------ Panel
    $panel = Panel::start($ctx, 'panel-bh62');
    T::ok($panel->login($admin['email']), 'login del administrador');
    $pg = $panel->get('/prospectos?tab=all&gr=A')['body'];
    T::ok(str_contains($pg, 'Calificación A') && str_contains($pg, 'Pregunta por Maria Lopez') && str_contains($pg, 'Calificación: A'), 'Prospectos: calificación en la fila, «Pregunta por» con el dueño y filtro activo');
    $pg = $panel->get('/prospectos?tab=all')['body'];
    T::ok(str_contains($pg, 'aria-label="Filtrar por calificación"') && str_contains($pg, 'gr=A') && str_contains($pg, 'Calificación <b>A</b>') && str_contains($pg, 'Calificación y estado'),
        'Prospectos: filtro rápido por letra a la vista (con cuántos hay) y la calificación como etiqueta en cada fila');
    // Scroll infinito (Carlos: «que la tabla tenga un scroll infinito en vez de la paginación»): la lista dice dónde está la página siguiente y esa página trae sus filas
    T::ok(str_contains($pg, 'data-plist') && preg_match('/data-next="([^"]*page=2[^"]*)"/', $pg, $nx) === 1 && str_contains($pg, 'class="pg"'), 'scroll infinito: la lista marca la página siguiente (y deja la paginación para quien no tiene JS)');
    $p2 = $panel->get(html_entity_decode($nx[1] ?? ''))['body'];
    T::ok(substr_count($p2, 'class="pc') > 0 && str_contains($p2, 'Ver desde el principio') && str_contains($p2, 'data-start="26"'), '  la página 2 trae sus filas, empieza en el n.º 26 y ofrece volver al principio');
    T::eq(Prospects::gradeFacets(Prospects::filters(['tab' => 'all']), $now)['A'], (int) Db::value("SELECT COUNT(*) FROM prospects_fmcsa WHERE grade = 'A'"), '  la cuenta de cada letra coincide con la lista');
    $cfg = $panel->get('/config?tab=prospectos')['body'];
    T::ok(str_contains($cfg, 'Calificación de prospectos') && str_contains($cfg, 'action="/config/prospects/grade"') && str_contains($cfg, 'veces el promedio'), 'Configuración: tarjeta de la calificación con lo aprendido');
    Db::insert('prospect_calls', ['prospect_id' => $a, 'user_id' => $admin['id'], 'result' => 'talked', 'attempt_no' => 2, 'created_at' => gmdate('Y-m-d H:i:s', time() - 60)]);   // el panel corre con la hora real
    $rep = $panel->get('/reportes')['body'];
    T::ok(str_contains($rep, 'Por calificación'), 'Reportes: desglose por calificación');
    Clock::travel(0);
};
