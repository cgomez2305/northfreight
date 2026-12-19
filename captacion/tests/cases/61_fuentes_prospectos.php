<?php
declare(strict_types=1);

use Captacion\Clock;
use Captacion\Db;
use Captacion\Services\ProspectConfig;
use Captacion\Services\Prospects;
use Captacion\Services\ProspectSignals;
use Captacion\Services\Settings;
use Captacion\Services\SocrataClient;
use CaptacionTests\Panel;
use CaptacionTests\T;

/**
 * Fase BG (2026-12-19, Carlos: «necesitamos más lugares que nos proporcionen información fresca para llamar»): otras fuentes diarias de FMCSA además de las
 * autoridades concedidas: solicitudes en trámite, autoridades reactivadas e inspecciones en carretera. FMCSA simulado con el formato real de la API (probado el 2026-12-19).
 */
return static function (array $ctx): void {
    T::reset(true);
    Settings::clear();
    $admin = Panel::user('admin');
    $AUTH = 'Motor Carrier of Property (Except Household Goods)';
    // 2026-12-19 12:00 ET (17:00 UTC): después de las 6:00 de Nueva York
    $now = (new DateTimeImmutable('2026-12-19 17:00:00', new DateTimeZone('UTC')))->getTimestamp();
    Clock::travel($now - time());

    // ------------------------------------------------------------------ FMCSA simulado
    $hist = [   // AuthHist: historial de cada USDOT (estado actual = la fila más reciente)
        ['9200001', 'MC70000001', 'Pending', 'Initial Status', '20261217'],
        ['9200002', 'MC70000002', 'Pending', 'Published to FMCSA Register', '20261210'], ['9200002', 'MC70000002', 'Active', 'Granted', '20261216'],
        ['9200003', 'MC70000003', 'Pending', 'Initial Status', '20261216'],
        ['9200004', 'MC70000004', 'Pending', 'Initial Status', '20261215'],
        ['9300001', 'MC1300001', 'Active', 'Granted', '20250301'], ['9300001', 'MC1300001', 'Inactive', 'Involuntary Suspension - insurance cancellation effective; no active insurance meeting minimum coverage on file', '20261001'], ['9300001', 'MC1300001', 'Active', 'Reinstated', '20261218'],
        ['9300002', 'MC1300002', 'Active', 'Reinstated - insurance coverage restored', '20261212'], ['9300002', 'MC1300002', 'Inactive', 'Voluntary Suspension', '20261217'],
        ['9400001', 'MC1400001', 'Active', 'Granted', '20260601'],
        ['9400002', 'MC1400002', 'Active', 'Granted', '20230105'],
        ['9400004', 'MC1400004', 'Active', 'Granted', '20260910'],
    ];
    $insp = [['9400001', '20261216', '80000001'], ['9400001', '20261216', '80000002'], ['9400002', '20261216', '80000003'], ['9400003', '20261215', '80000004'], ['9400004', '20261214', '80000005']];
    $census = [];
    foreach (['9200001' => ['TX', '5125550101', 2], '9200002' => ['FL', '3055550102', 1], '9200004' => ['GA', '4045550104', 40], '9300001' => ['OH', '6145550111', 3], '9300002' => ['IL', '3125550112', 1],
        '9400001' => ['AZ', '6025550121', 2], '9400002' => ['NV', '7025550122', 1], '9400003' => ['CO', '7205550123', 1], '9400004' => ['WA', '2065550124', 4]] as $dot => [$st, $ph, $pu]) {
        $census[] = ['dot_number' => (string) $dot, 'legal_name' => 'CARRIER ' . $dot . ' LLC', 'phone' => $ph, 'email_address' => 'c' . $dot . '@example.com', 'phy_city' => 'CITY', 'phy_state' => $st,
            'phy_country' => 'US', 'status_code' => 'A', 'power_units' => (string) $pu, 'total_drivers' => '1', 'crgo_genfreight' => 'X', 'add_date' => '20240101'];
    }
    $log = [];
    $http = static function (string $url) use (&$log, $hist, $insp, $census, $AUTH): array {
        $parts = parse_url($url);
        parse_str((string) ($parts['query'] ?? ''), $q);
        preg_match('#/resource/([a-z0-9-]+)\.json$#', (string) $parts['path'], $m);
        $where = (string) ($q['$where'] ?? '');
        $log[] = $m[1] . ' ' . $where;
        $since = preg_match("/(?:status_change_date|insp_date)>='(\d{8})'/", $where, $s) === 1 ? $s[1] : '00000000';
        $out = [];
        if ($m[1] === 'yu5v-wbh6' && preg_match('/usdot_number in \(([^)]*)\)/', $where, $in) === 1) {
            $want = array_map(static fn($x) => trim($x, "' "), explode(',', $in[1]));
            foreach ($hist as [$d, $k, $st, $re, $dt]) {
                if (in_array($d, $want, true)) {
                    $out[] = ['docket_number' => $k, 'usdot_number' => $d, 'op_auth_status' => $st, 'reason' => $re, 'status_change_date' => $dt];
                }
            }
        } elseif ($m[1] === 'yu5v-wbh6') {
            $pend = str_contains($where, "op_auth_status='Pending'");
            foreach ($hist as [$d, $k, $st, $re, $dt]) {
                $ok = $pend ? $st === 'Pending' : ($st === 'Active' && in_array(strtoupper($re), ProspectSignals::REINSTATED_REASONS, true));
                if ($ok && $dt >= $since && str_contains($where, "op_auth_type='" . $AUTH . "'")) {
                    $out[] = ['docket_number' => $k, 'usdot_number' => $d, 'status_change_date' => $dt];
                }
            }
            usort($out, static fn($a, $b) => [$b['status_change_date'], $a['docket_number']] <=> [$a['status_change_date'], $b['docket_number']]);
        } elseif ($m[1] === ProspectSignals::INSPECTIONS_DATASET) {
            foreach ($insp as [$d, $dt, $id]) {
                if ($dt >= $since) {
                    $out[] = ['dot_number' => $d, 'insp_date' => $dt, 'inspection_id' => $id];
                }
            }
        } elseif ($m[1] === 'az4n-8mr2') {
            preg_match('/dot_number in \(([^)]*)\)/', $where, $in);
            $want = array_map(static fn($x) => trim($x, "' "), explode(',', $in[1] ?? ''));
            $out = array_values(array_filter($census, static fn($r) => in_array($r['dot_number'], $want, true)));
        }
        return ['status' => 200, 'body' => (string) json_encode(array_slice($out, 0, (int) ($q['$limit'] ?? 1000)))];
    };
    $client = static fn(): SocrataClient => new SocrataClient(static fn(string $u, array $h): array => $http($u), static function (float $s): void {});

    // ------------------------------------------------------------------ Configuración
    T::ok(ProspectConfig::get()['src_pending'] && ProspectConfig::get()['src_reinstated'] && ProspectConfig::get()['src_inspection'] && ProspectConfig::get()['cap_pending'] === 30,
        'config: las tres fuentes vienen encendidas, con tope propio (30 solicitudes, 20 reactivadas, 30 inspecciones)');
    $n = ProspectConfig::normalize(['cap_pending' => '0', 'cap_inspection' => '900', 'src_reinstated' => '0']);
    T::ok(isset($n['errors']['cap_pending'], $n['errors']['cap_inspection']) && $n['clean']['src_reinstated'] === false, 'config: un tope de 0 o mayor de 500 se rechaza; los interruptores se guardan');
    $p = ProspectSignals::pageParams('reinstated', '20261201', null, 50);
    T::ok(str_contains($p['$where'], "upper(reason) in ('REINSTATED','REINSTATED - INSURANCE COVERAGE RESTORED')") && !str_contains($p['$where'], 'MOTUS'),
        'consulta de reactivadas: solo «Reinstated» y «Reinstated - insurance coverage restored» (fuera las correcciones administrativas de FMCSA)');
    $p = ProspectSignals::pageParams('inspection', '20261212', ['d' => '20261216', 'k' => '80000002'], 50);
    T::ok($p['$order'] === 'insp_date DESC,inspection_id ASC' && str_contains($p['$where'], "inspection_id>'80000002'"), 'consulta de inspecciones: de la más reciente a la más vieja, con cursor');

    // Algo ya conocido: 9400004 ya es prospecto y el teléfono de 9200004 está en «No llamar más»
    Db::insert('prospects_fmcsa', ['usdot' => '9400004', 'legal_name' => 'YA LISTADO', 'phone' => '+12065550199', 'state' => 'WA', 'source' => 'socrata', 'status' => 'to_call', 'attempts' => 0, 'listed_on' => '2026-12-10',
        'created_at' => Clock::now(), 'updated_at' => Clock::now()]);
    Db::insert('dnc_numbers', ['phone_e164' => '+14045550104', 'reason' => 'prueba', 'created_at' => Clock::now()]);

    // ------------------------------------------------------------------ Corrida
    $r = ProspectSignals::tick($now, ['client' => $client(), 'page_size' => 50]);
    $row = static fn(string $dot): ?array => Db::one('SELECT * FROM prospects_fmcsa WHERE usdot = ?', [$dot]);
    $c = static fn(string $k): array => $r[$k]['run']['counters'];
    T::ok(($r['pending']['status'] ?? '') === 'ran' && ($r['reinstated']['status'] ?? '') === 'ran' && ($r['inspection']['status'] ?? '') === 'ran', 'corrida: las tres fuentes corren en la misma pasada del cron');

    $p1 = $row('9200001');
    T::ok($p1 !== null && $p1['source'] === 'fmcsa_pending' && $p1['authority_granted_at'] === null && $p1['signal_at'] === '2026-12-17' && $p1['mc_number'] === 'MC70000001' && $p1['phone'] === '+15125550101',
        'solicitud en trámite: entra sin fecha de concesión, con la fecha de la solicitud y su MC');
    T::ok($row('9200002') === null && $c('pending')['not_pending'] === 1, '  la que ya fue concedida no entra como «en trámite» (su último estado ya no es Pending)');
    T::ok($row('9200003') === null && $c('pending')['no_census'] === 1, '  sin ficha en el censo todavía no entra (se vuelve a mirar en los próximos días)');
    T::ok($row('9200004') === null && ($c('pending')['fleet'] + $c('pending')['dnc']) === 1, '  los filtros de siempre aplican: flota de 40 fuera del máximo de 10');

    $r1 = $row('9300001');
    T::ok($r1 !== null && $r1['source'] === 'fmcsa_reinstated' && $r1['signal_at'] === '2026-12-18' && $r1['authority_granted_at'] === '2025-03-01', 'reactivada: entra con la fecha de reactivación y la de su concesión original');
    T::ok($row('9300002') === null && $c('reinstated')['no_authority'] === 1, '  si después volvió a suspenderse, no entra');

    $i1 = $row('9400001');
    T::ok($i1 !== null && $i1['source'] === 'fmcsa_inspection' && $i1['signal_at'] === '2026-12-16' && $i1['authority_granted_at'] === '2026-06-01', 'inspección: entra con la fecha de la inspección y la de su concesión');
    T::eq((int) Db::value("SELECT COUNT(*) FROM prospects_fmcsa WHERE usdot = '9400001'"), 1, '  dos inspecciones del mismo carrier: una sola fila');
    T::ok($row('9400002') === null && $c('inspection')['old_authority'] === 1, '  autoridad de más de 24 meses: fuera');
    T::ok($row('9400003') === null && $c('inspection')['no_authority'] === 1, '  sin autoridad de carga: fuera');
    T::ok($c('inspection')['known'] === 1 && Db::value("SELECT legal_name FROM prospects_fmcsa WHERE usdot = '9400004'") === 'YA LISTADO', '  lo que ya está en la lista no se duplica ni se pisa');
    T::eq(count(array_filter($log, static fn($l) => str_contains($l, "'9400004'"))), 0, '  y no gasta consultas a FMCSA en lo ya conocido');

    // ------------------------------------------------------------------ Una vez al día, tope y apagado
    $again = ProspectSignals::tick($now + 600, ['client' => $client()]);
    T::ok(($again['pending']['status'] ?? '') === 'done' && ($again['inspection']['status'] ?? '') === 'done', 'corre una vez al día: la siguiente hora dice «hecho»');
    $early = ProspectSignals::tick($now + 86400 - 8 * 3600, ['client' => $client()]);   // 2026-12-20 04:00 ET
    T::ok(($early['pending']['status'] ?? '') === 'waiting', 'al día siguiente espera a las 6:00 a. m. de Nueva York');

    Db::run("DELETE FROM prospects_fmcsa WHERE source LIKE 'fmcsa_%'");
    Settings::set(ProspectSignals::STATE_KEY, []);
    $cfg = ProspectConfig::get();
    $cfg['src_reinstated'] = false;
    $cfg['cap_pending'] = 1;
    Settings::set('prospects.config', $cfg);
    $r = ProspectSignals::tick($now, ['client' => $client(), 'force' => true]);
    T::ok(!isset($r['reinstated']) && $row('9300001') === null, 'una fuente apagada no corre');
    T::ok(!empty($r['pending']['run']['capped']) || (int) Db::value("SELECT COUNT(*) FROM prospects_fmcsa WHERE source = 'fmcsa_pending'") <= 1, 'el tope diario de cada fuente se respeta');
    $cfg['enabled'] = false;
    Settings::set('prospects.config', $cfg);
    T::eq(ProspectSignals::tick($now + 3600, ['client' => $client()]), [], 'con la búsqueda diaria apagada no corre ninguna fuente');
    $cfg['enabled'] = true;
    $cfg['src_reinstated'] = true;
    Settings::set('prospects.config', $cfg);
    ProspectSignals::tick($now, ['client' => $client(), 'force' => true, 'only' => ['reinstated', 'inspection']]);

    // ------------------------------------------------------------------ Prioridad, motivo y filtro por origen
    $p = $row('9300001') + ['prio' => 0, 'replied_new' => 0, 'clicked_new' => 0];
    $sig = Prospects::signalInfo($p, $now);
    T::ok($sig !== null && $sig['short'] === 'Reactivó su autoridad ayer' && str_contains($sig['long'], '18 dic 2026'), 'motivo: «Reactivó su autoridad ayer», con la fecha en español');
    $si = Prospects::signalInfo($row('9400001'), $now);
    T::ok($si !== null && $si['note'] === 'No menciones la inspección en la llamada.' && str_starts_with($si['short'], 'Rodando'), 'inspección: la ficha avisa al agente de no mencionarla');
    T::eq(Prospects::signalInfo(['source' => 'socrata', 'signal_at' => null], $now), null, 'las concesiones de siempre no llevan este motivo');
    [$psql, $pp] = Prospects::prioritySql($now);
    $prio = static fn(string $dot): int => (int) Db::value("SELECT $psql FROM prospects_fmcsa p WHERE p.usdot = ?", array_merge($pp, [$dot]));
    T::ok(str_contains((string) Db::value("SELECT grade_factors FROM prospects_fmcsa WHERE usdot = '9400001'"), 'Inspección reciente: está rodando'), 'calificación (fase BH): la inspección reciente suma en la calificación');
    Db::run("UPDATE prospects_fmcsa SET grade = NULL, grade_score = NULL WHERE usdot = '9400001'");   // sin calificación se usa la regla fija de antes
    Db::run("UPDATE prospects_fmcsa SET signal_at = '2026-10-01' WHERE usdot = '9400001'");
    $old = $prio('9400001');
    Db::run("UPDATE prospects_fmcsa SET signal_at = '2026-12-16' WHERE usdot = '9400001'");
    T::eq($prio('9400001') - $old, 15, 'prioridad: una señal de 14 días o menos suma 15');
    $f = Prospects::filters(['tab' => 'all', 'or' => 'fmcsa_inspection,inventado']);
    T::eq($f['or'], 'fmcsa_inspection', 'filtro por origen: solo acepta orígenes conocidos');
    [$wsql, $wp] = Prospects::whereFor($f, $now);
    T::eq(array_column(Db::all("SELECT p.usdot FROM prospects_fmcsa p WHERE $wsql", $wp), 'usdot'), ['9400001'], '  y devuelve solo los de esa fuente');

    // ------------------------------------------------------------------ Panel
    $panel = Panel::start($ctx, 'panel-bg61');
    T::ok($panel->login($admin['email']), 'login del administrador');
    $pg = $panel->get('/prospectos?tab=all&or=fmcsa_reinstated')['body'];
    T::ok(str_contains($pg, '9300001') && !str_contains($pg, '9400001') && str_contains($pg, 'Origen: FMCSA · autoridades reactivadas') && str_contains($pg, 'Por qué está en la lista'),
        'Prospectos: el filtro «Origen» muestra solo esa fuente y la ficha dice por qué está en la lista');
    $pg = $panel->get('/prospectos?tab=all&or=fmcsa_pending')['body'];
    T::ok(str_contains($pg, 'En trámite'), '  una solicitud en trámite dice «En trámite» en lugar de la antigüedad');
    $cfgPage = $panel->get('/config?tab=prospectos')['body'];
    T::ok(str_contains($cfgPage, 'Otras fuentes de FMCSA') && str_contains($cfgPage, 'name="cap_inspection"') && str_contains($cfgPage, 'action="/config/prospects/sources"'), 'Configuración > Prospectos tiene la tarjeta de las otras fuentes');
    Clock::travel(0);
};
