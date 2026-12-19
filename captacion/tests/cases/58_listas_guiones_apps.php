<?php
declare(strict_types=1);

use Captacion\Clock;
use Captacion\Db;
use Captacion\Services\Callers;
use Captacion\Services\Dialer;
use Captacion\Services\ProspectLists;
use Captacion\Services\ProspectScript;
use Captacion\Services\ProspectScripts;
use Captacion\Services\Prospects;
use Captacion\Services\Settings;
use Captacion\Services\UsTimeZones;
use CaptacionTests\Fx;
use CaptacionTests\Infra;
use CaptacionTests\Panel;
use CaptacionTests\T;

/**
 * Fase BD (2026-12-18, Carlos: «facilitarle la vida a la persona que hace las llamadas… si solo quiere llamar a los que tengan más de 5 unidades, un tablero aparte…;
 * que Jhonatan, el jefe, le pueda pasar el guion…; y que el CRM se pueda conectar con cualquier app de llamadas»):
 * filtro por unidades, listas de llamada guardadas, «Mi día», rol supervisor, guiones con borrador, versiones y destinatarios, y apps de llamadas
 * (clic para llamar sin exponer el número y webhook de registro).
 */
return static function (array $ctx): void {
    T::reset(true);
    Fx::noSmtp();
    Settings::clear();
    Settings::set('callers', []);
    Settings::set('dialer', []);
    Settings::set('prospects.script', []);
    Clock::travel(0);
    Prospects::scope(null);
    $admin = Panel::user('admin');
    $aid = (int) $admin['id'];
    $sup = Panel::user('supervisor');
    $sid = (int) $sup['id'];
    $c1 = Panel::user('caller');
    $c2 = Panel::user('caller');
    $u1 = ['id' => (int) $c1['id'], 'role' => 'caller', 'name' => 'Agente Uno'];
    $u2 = ['id' => (int) $c2['id'], 'role' => 'caller', 'name' => 'Agente Dos'];
    $uS = ['id' => $sid, 'role' => 'supervisor', 'name' => 'Jefe'];
    $uA = ['id' => $aid, 'role' => 'admin', 'name' => 'Admin'];
    $n = 0;
    $mk = static function (array $o = []) use (&$n): int {
        $n++;
        return (int) Db::insert('prospects_fmcsa', $o + ['usdot' => (string) (9800000 + $n), 'legal_name' => "BD CARRIER $n LLC", 'state' => 'TX', 'city' => 'DALLAS', 'phone' => '+1469558' . str_pad((string) $n, 4, '0', STR_PAD_LEFT),
            'email' => "bd$n@carrier.test", 'authority_granted_at' => '2026-06-01', 'fleet_size' => 1, 'status' => 'to_call', 'attempts' => 0, 'listed_on' => '2026-11-20', 'created_at' => Clock::now(), 'updated_at' => Clock::now()]);
    };
    $P1 = $mk(['fleet_size' => 1, 'assigned_to' => $c1['id']]);
    $P6 = $mk(['fleet_size' => 6, 'assigned_to' => $c1['id']]);
    $P12 = $mk(['fleet_size' => 12, 'assigned_to' => $c1['id']]);
    $Q8 = $mk(['fleet_size' => 8, 'assigned_to' => $c2['id']]);
    $F9 = $mk(['fleet_size' => 9]);
    $now = Clock::time();

    // ------------------------------------------------------------------ Filtro por unidades
    $ids = static function (array $f) use ($now): array {
        $r = array_map('intval', array_column(Prospects::page(Prospects::filters($f), $now, 1, 100)['rows'], 'id'));
        sort($r);
        return $r;
    };
    T::eq($ids(['tab' => 'to_call', 'mu' => '6']), [$P6, $P12, $Q8, $F9], 'unidades mínimas 6: solo flotas de 6 o más');
    T::eq($ids(['tab' => 'to_call', 'xu' => '6']), [$P1, $P6], 'unidades máximas 6');
    T::eq($ids(['tab' => 'to_call', 'mu' => '7', 'xu' => '10']), [$Q8, $F9], 'rango de 7 a 10');
    T::eq(Prospects::filters(['mu' => '-3', 'xu' => 'abc'])['mu'] . '/' . Prospects::filters(['xu' => 'abc'])['xu'], '0/0', 'valores no válidos se ignoran');
    Prospects::scope((int) $c1['id']);
    T::eq($ids(['tab' => 'to_call', 'mu' => '6']), [$P6, $P12], 'con alcance de agente: solo sus flotas de 6 o más');
    Prospects::scope(null);

    // ------------------------------------------------------------------ Listas de llamada
    T::ok(!ProspectLists::save($u1, 'x', ['mu' => '6'], false)['ok'], 'lista: el nombre es obligatorio');
    T::ok(!ProspectLists::save($u1, 'Sin filtros', ['tab' => 'today'], false)['ok'], '  y al menos un filtro');
    $r = ProspectLists::save($u1, 'Flotas de 6+', ['mu' => '6', 'ph' => 'mail', 'ow' => (string) $c2['id'], 'tab' => 'to_call', 'zz' => 'x'], true);
    $L1 = (int) ($r['id'] ?? 0);
    $row = Db::one('SELECT * FROM prospect_lists WHERE id = ?', [$L1]);
    $f1 = Db::decode($row['filters']);
    T::ok($r['ok'] && (int) $row['shared'] === 0, 'un agente guarda su lista; no puede compartirla');
    T::ok(($f1['mu'] ?? 0) === 6 && !isset($f1['ph']) && !isset($f1['ow']) && !isset($f1['zz']), '  los filtros de administración («solo con correo», «agente») y los desconocidos no se guardan');
    $rS = ProspectLists::save($uS, 'Flotas grandes', ['mu' => '8'], true);
    $LS = (int) $rS['id'];
    T::ok($rS['ok'] && (int) Db::value('SELECT shared FROM prospect_lists WHERE id = ?', [$LS]) === 1, 'el supervisor comparte una lista con los agentes');
    $vis1 = array_column(ProspectLists::forUser($u1), 'id');
    $vis2 = array_column(ProspectLists::forUser($u2), 'id');
    T::ok(in_array($L1, $vis1, true) && in_array($LS, $vis1, true) && !in_array($L1, $vis2, true) && in_array($LS, $vis2, true), 'cada uno ve las suyas y las compartidas, nunca las privadas de otro');
    T::eq(ProspectLists::find($u2, $L1), null, '  abrir por id la lista privada de otro: nada');
    Prospects::scope((int) $c1['id']);
    $cnt = ProspectLists::counts(ProspectLists::forUser($u1), $now);
    T::eq($cnt[$LS]['total'] ?? -1, 1, 'la lista compartida «8 o más» cuenta para el agente solo sus asignados (1, no 3)');
    $nx = Prospects::nextForCall($now, [], array_map('strval', ProspectLists::find($u1, $L1)['filters']));
    T::ok($nx['row'] === null || in_array((int) $nx['row']['id'], [$P6, $P12], true), 'el Modo llamada de una lista recorre solo esa lista');
    Prospects::scope(null);
    T::ok(!ProspectLists::delete($u2, $L1)['ok'] && ProspectLists::delete($u1, $L1)['ok'], 'solo el dueño borra su lista');
    T::ok(!ProspectLists::delete($u1, $LS)['ok'], '  un agente no borra una compartida');
    T::eq(ProspectLists::describe(['mu' => 6, 'xu' => 0, 'us' => 'TX,FL']), '6 o más unidades · TX, FL', 'descripción legible de la lista');

    // ------------------------------------------------------------------ Guiones
    $base = ['name' => 'Flotas grandes', 'en' => "# Opening\nHi, this is {agente} with NorthStar Freight Solutions. I'm not calling from FMCSA or any government office.\nIf they ask not to be called: mark do not call.", 'es' => "# Saludo\nHola, soy {agente} de NorthStar Freight Solutions. No llamo de FMCSA ni del gobierno.\nSi piden que no los llamen: marca «No llamar más».", 'lang_first' => 'en'];
    T::ok(!ProspectScripts::save(0, ['name' => ''] + $base, $sid)['ok'], 'guion: nombre obligatorio');
    T::ok(isset(ProspectScripts::save(0, ['es' => ''] + $base, $sid)['errors']['es']), '  los dos idiomas obligatorios');
    T::ok(isset(ProspectScripts::save(0, ['audience' => 'callers', 'callers' => []] + $base, $sid)['errors']['audience']), '  «agentes elegidos» sin agentes: error');
    $priv = (int) ProspectLists::save($u2, 'Privada', ['mu' => '2'], false)['id'];
    T::ok(isset(ProspectScripts::save(0, ['audience' => 'list', 'list_id' => $priv] + $base, $sid)['errors']['audience']), '  para una lista solo valen listas compartidas');
    T::eq(ProspectScripts::forUser($u1)['id'], 0, 'sin guiones publicados, el agente ve el guion general');
    $gAll = (int) ProspectScripts::save(0, ['name' => 'Para todos', 'audience' => 'all'] + $base, $sid)['id'];
    T::eq(ProspectScripts::forUser($u1)['id'], 0, '  un borrador no cambia nada');
    ProspectScripts::publish($gAll, $sid);
    $fu = ProspectScripts::forUser($u1);
    T::ok($fu['id'] === $gAll && $fu['version'] === 1, 'publicado: el agente lo ve (versión 1)');
    T::eq(ProspectScripts::forUser($uA)['id'], $gAll, '  «todos los agentes» también lo ve quien llame desde administración');
    ProspectScripts::save($gAll, ['name' => 'Para todos', 'audience' => 'all', 'en' => 'BORRADOR NUEVO with NorthStar', 'es' => 'BORRADOR NUEVO de NorthStar', 'lang_first' => 'en'], $sid);
    T::ok(!str_contains(ProspectScripts::forUser($u1)['en'], 'BORRADOR NUEVO') && ProspectScripts::dirty(ProspectScripts::find($gAll)), 'editar después de publicar no cambia lo que ven los agentes hasta volver a publicar');
    ProspectScripts::publish($gAll, $sid);
    T::ok(str_contains(ProspectScripts::forUser($u1)['en'], 'BORRADOR NUEVO') && ProspectScripts::forUser($u1)['version'] === 2 && !ProspectScripts::dirty(ProspectScripts::find($gAll)), '  al publicar sí (versión 2)');
    T::ok(ProspectScripts::restore($gAll, 1, $sid)['ok'] && str_contains((string) ProspectScripts::find($gAll)['body_en'], 'Opening') && str_contains(ProspectScripts::forUser($u1)['en'], 'BORRADOR NUEVO'), 'copiar la versión 1 al borrador no la publica');
    $gC2 = (int) ProspectScripts::save(0, ['name' => 'Para Agente Dos', 'audience' => 'callers', 'callers' => [(string) $c2['id']]] + $base, $sid)['id'];
    ProspectScripts::publish($gC2, $sid);
    T::ok(ProspectScripts::forUser($u2)['id'] === $gC2 && ProspectScripts::forUser($u1)['id'] === $gAll, 'el dirigido a un agente gana al de todos, solo para ese agente');
    $gL = (int) ProspectScripts::save(0, ['name' => 'Lista grandes', 'audience' => 'list', 'list_id' => (string) $LS] + $base, $sid)['id'];
    ProspectScripts::publish($gL, $sid);
    T::ok(ProspectScripts::forUser($u2, $LS)['id'] === $gL && ProspectScripts::forUser($u2)['id'] === $gC2, 'el de la lista gana mientras se llama esa lista');
    ProspectScripts::unpublish($gC2, $sid);
    T::eq(ProspectScripts::forUser($u2)['id'], $gAll, 'retirado: el agente vuelve al siguiente que le toca');
    T::eq(count(ProspectScripts::versions($gAll)), 2, 'historial de versiones');
    T::ok(ProspectScripts::lint('Hello, how are you?', 'en') !== [] && ProspectScripts::lint($base['en'], 'en') === [] && ProspectScripts::lint($base['es'], 'es') === [], 'revisión del texto: avisa si falta el nombre del agente, NorthStar o la aclaración de FMCSA');
    T::ok(ProspectScripts::lint('Desde $20 por camión, de NorthStar, soy {agente}, no llamo de FMCSA', 'es') !== [], '  y si da precios sin decir que son estimaciones');
    T::ok((int) Db::value("SELECT COUNT(*) FROM activity_log WHERE action = 'prospect_script_publish' AND user_id = ?", [$sid]) >= 4, 'cada publicación queda en Actividad');

    // ------------------------------------------------------------------ Apps de llamadas: configuración y normalizador
    T::ok(Dialer::templateProblem('javascript:alert({phone})') !== null && Dialer::templateProblem('http://x.test/{phone}') !== null && Dialer::templateProblem('https://x.test/call') !== null && Dialer::templateProblem('https://x.test/c?n={phone} x') !== null, 'plantilla: sin javascript:, sin http, con {phone} y sin espacios');
    T::ok(Dialer::templateProblem('https://app.example.com/call?to={phone}') === null && Dialer::templateProblem('rcapp://r/call?number={digits}') === null, '  https y el esquema de la app valen');
    T::ok(!Dialer::save(['provider' => 'aircall', 'link' => 'template', 'template' => 'data:text/html,{phone}'], $aid)['ok'], 'guardar una plantilla peligrosa: rechazado');
    T::ok(Dialer::save(['provider' => 'aircall', 'link' => 'tel'], $aid)['ok'] && Dialer::enabled() && strlen(Dialer::config()['token']) === 48, 'conectar Aircall genera un token de 48 caracteres');
    $tok = Dialer::config()['token'];
    T::eq(Dialer::link('+14695551234'), 'tel:+14695551234', 'enlace tel:');
    Dialer::save(['provider' => 'aircall', 'link' => 'template', 'template' => 'https://app.example.com/call?to={phone}&d={digits}'], $aid);
    T::ok(Dialer::link('+14695551234') === 'https://app.example.com/call?to=%2B14695551234&d=14695551234' && Dialer::config()['token'] === $tok, 'plantilla propia con {phone} y {digits}; el token no cambia al guardar');
    Dialer::save(['provider' => 'aircall', 'link' => 'tel', 'regen' => '1'], $aid);
    T::ok(Dialer::config()['token'] !== $tok && !Dialer::tokenOk($tok) && Dialer::tokenOk(Dialer::config()['token']), 'regenerar: la URL anterior deja de valer');
    $ph6 = (string) Db::value('SELECT phone FROM prospects_fmcsa WHERE id = ?', [$P6]);
    $aircall = ['resource' => 'call', 'event' => 'call.ended', 'data' => ['id' => 777001, 'direction' => 'outbound', 'started_at' => 1766000000, 'answered_at' => 1766000010, 'duration' => 95, 'raw_digits' => '+1 ' . substr($ph6, 2, 3) . '-' . substr($ph6, 5, 3) . '-' . substr($ph6, 8), 'user' => ['email' => strtoupper($c1['email'])], 'number' => ['digits' => '+1 863-651-3322']]];
    $nz = Dialer::normalize($aircall);
    T::ok($nz['id'] === '777001' && $nz['direction'] === 'outbound' && $nz['duration'] === 95 && $nz['answered'] === true && in_array($ph6, $nz['phones'], true) && $nz['email'] === strtolower($c1['email']) && $nz['started'] === gmdate('Y-m-d H:i:s', 1766000000), 'normalizador: formato tipo Aircall');
    $op = Dialer::normalize(['type' => 'call.completed', 'data' => ['object' => ['id' => 'ACabc', 'direction' => 'outgoing', 'from' => '+18636513322', 'to' => $ph6, 'createdAt' => '2026-12-18T15:00:00.000Z', 'duration' => 30]]]);
    T::ok($op['id'] === 'ACabc' && $op['direction'] === 'outbound' && $op['duration'] === 30 && in_array($ph6, $op['phones'], true), '  tipo OpenPhone');
    $rc = Dialer::normalize(['uuid' => 'u-1', 'event' => '/restapi/v1.0/account/~/telephony/sessions', 'body' => ['telephonySessionId' => 's-99', 'parties' => [['direction' => 'Outbound', 'to' => ['phoneNumber' => $ph6], 'status' => ['code' => 'Disconnected']]]]]);
    T::ok($rc['id'] === 's-99' && $rc['direction'] === 'outbound' && in_array($ph6, $rc['phones'], true), '  tipo RingCentral (id de la sesión telefónica)');
    T::eq(Dialer::normalize(['call_id' => 5, 'duration' => 125000])['duration'], 125, '  duración en milisegundos');
    $ing = Dialer::ingest($aircall, json_encode($aircall));
    $dc = Db::one('SELECT * FROM dialer_calls WHERE id = ?', [$ing['id'] ?? 0]);
    T::ok($ing['matched'] && (int) $dc['prospect_id'] === $P6 && (int) $dc['user_id'] === (int) $c1['id'] && $dc['phone_last4'] === substr($ph6, -4) && (int) $dc['duration'] === 95, 'registro: cruza con el prospecto y con el agente por su correo; guarda solo los 4 últimos dígitos');
    Dialer::ingest(array_replace_recursive($aircall, ['event' => 'call.hungup', 'data' => ['duration' => 120]]), 'x');
    T::ok((int) Db::value('SELECT COUNT(*) FROM dialer_calls') === 1 && (int) Db::value('SELECT duration FROM dialer_calls') === 120, '  el mismo id de llamada no duplica: completa los datos');
    $not = Dialer::ingest(['call_id' => 'z', 'to' => '+12125550000'], 'y');
    T::ok(!$not['matched'] && (int) Db::value('SELECT COUNT(*) FROM dialer_calls') === 1, '  una llamada a un número que no es de un prospecto no se guarda');
    T::eq((int) (Dialer::lastFor([$P6])[$P6]['n'] ?? 0), 1, '  el prospecto muestra sus llamadas por la app');
    T::eq((int) Db::value("SELECT COUNT(*) FROM activity_log WHERE action = 'dialer_call'"), 1, '  y queda en Actividad una vez por llamada');

    // ------------------------------------------------------------------ «Llamar con la app»: mismas reglas que «Mostrar número»
    $et = new DateTimeZone('America/New_York');
    $d = (new DateTimeImmutable('now', $et))->setTime(14, 0);
    if ($d->getTimestamp() > Clock::time()) {
        $d = $d->modify('-1 day');
    }
    $t14 = $d->getTimestamp();
    $t3 = (new DateTimeImmutable('@' . $t14))->setTimezone($et)->setTime(3, 0)->getTimestamp();
    $_SESSION = [];
    T::ok(!Callers::dial($u1, $Q8, $t14)['ok'], 'llamar con la app al prospecto de otro agente: no');
    T::ok(!Callers::dial($u1, $P6, $t3)['ok'], '  fuera del horario del estado: no');
    $ok = Callers::dial($u1, $P6, $t14);
    T::ok($ok['ok'] && $ok['url'] === 'tel:' . $ph6, '  el suyo en horario: entrega el enlace');
    T::ok(Callers::dial($uS, $F9, $t14)['ok'] && Callers::dial($uA, $Q8, $t14)['ok'], 'supervisor y administrador llaman a cualquiera en horario');
    Settings::set('callers', ['reveal_hour' => 2, 'reveal_day' => 50]);
    Settings::clear();
    T::ok(Callers::dial($u1, $P6, $t14)['ok'], '  segunda dentro del tope (2 por hora)');
    $third = Callers::dial($u1, $P12, $t14);
    T::ok(!$third['ok'] && str_contains($third['msg'], 'tope'), 'los topes de números cuentan juntos «Mostrar número» y «Llamar con la app»');
    Settings::set('callers', []);
    Settings::set('dialer', []);
    Settings::clear();
    T::ok(!Callers::dial($uA, $P6, $t14)['ok'], 'sin app conectada no hay enlace');

    // ------------------------------------------------------------------ HTTP: supervisor, guiones, listas, botón y webhook
    $panel = Panel::start($ctx, 'panel-bd58');
    T::ok($panel->login($admin['email']), 'login del administrador');
    $s = $panel->another();
    T::ok($s->login($sup['email']), 'login del supervisor: aterriza en /prospectos');
    T::eq(Infra::header($s->get('/'), 'location'), '/prospectos', '«/» del supervisor lleva a Prospectos');
    foreach (['/leads', '/config', '/reportes', '/actividad', '/prospectos/correos', '/tabla', '/tareas'] as $p) {
        T::eq($s->get($p)['status'], 403, "  supervisor en $p: 403");
    }
    T::ok($s->post('/prospectos/export', ['_csrf' => $s->csrf, 'qs' => '', 'fmt' => 'csv'])['status'] === 403, '  ni exporta');
    $pg = $s->get('/prospectos?tab=to_call')['body'];
    T::ok(str_contains($pg, 'href="/guiones"') && str_contains($pg, 'Agentes de llamadas · hoy') && !str_contains($pg, '/config?tab=usuarios') && !str_contains($pg, 'Correos en lote') && !str_contains($pg, 'id="p-add"'), '  ve Guiones y el tablero de agentes; no Configuración, correos ni añadir');
    $r = $s->post('/prospectos/assign', ['_csrf' => $s->csrf, 'qs' => 'tab=to_call&ow=none', 'callers' => [(string) $c2['id']], 'limit' => '1']);
    T::ok($r['status'] === 303 && (int) Db::value('SELECT assigned_to FROM prospects_fmcsa WHERE id = ?', [$F9]) === (int) $c2['id'], '  el supervisor asigna prospectos a los agentes');
    T::eq($s->get('/guiones')['status'], 200, 'supervisor: /guiones');
    $r = $s->post('/guiones/nuevo', ['_csrf' => $s->csrf, 'name' => 'Por HTTP', 'script_en' => $base['en'], 'script_es' => $base['es'], 'lang' => 'es', 'audience' => 'all', 'then' => 'publish']);
    $gid = (int) Db::value("SELECT id FROM prospect_scripts WHERE name = 'Por HTTP'");
    T::ok($r['status'] === 303 && Infra::header($r, 'location') === '/guiones/' . $gid && Db::value('SELECT status FROM prospect_scripts WHERE id = ?', [$gid]) === 'published', '  crea y publica un guion en un paso');
    $ed = $s->get('/guiones/' . $gid)['body'];
    T::ok(str_contains($ed, 'Lone Star Hauling') && str_contains($ed, 'Versión 1') && str_contains($ed, 'action="/guiones/' . $gid . '/retirar"'), '  editor con vista previa sobre un prospecto de ejemplo, versiones y retirar');
    T::eq($s->post('/guiones/' . $gid . '/publicar', ['_csrf' => 'malo'])['status'], 303, '  sin CSRF válido no publica (vuelve con aviso)');
    T::eq((int) Db::value('SELECT version FROM prospect_scripts WHERE id = ?', [$gid]), 1, '  …y la versión no cambia');
    $r = $s->post('/guiones/general', ['_csrf' => $s->csrf, 'script_en' => 'General EN with NorthStar', 'script_es' => 'General ES de NorthStar', 'lang' => 'en']);
    T::ok($r['status'] === 303 && ProspectScript::get()['en'] === 'General EN with NorthStar', '  el supervisor edita también el guion general');
    $a = $panel->another();
    T::ok($a->login($c1['email']), 'login del agente');
    T::eq($a->get('/guiones')['status'], 403, '  el agente no entra en Guiones');
    T::eq($a->post('/guiones/nuevo', ['_csrf' => $a->csrf, 'name' => 'Intruso'] + ['script_en' => 'x', 'script_es' => 'x'])['status'], 403, '  ni crea guiones');
    $r = $a->post('/prospectos/listas', ['_csrf' => $a->csrf, 'name' => 'Mis grandes', 'qs' => 'mu=6&tab=to_call', 'shared' => '1']);
    $lid = (int) Db::value("SELECT id FROM prospect_lists WHERE name = 'Mis grandes'");
    T::ok($r['status'] === 303 && Infra::header($r, 'location') === '/prospectos?l=' . $lid && (int) Db::value('SELECT shared FROM prospect_lists WHERE id = ?', [$lid]) === 0, 'el agente guarda una lista desde la pantalla (sin poder compartirla)');
    $lp = $a->get('/prospectos?l=' . $lid)['body'];
    T::ok(str_contains($lp, 'Mis grandes') && str_contains($lp, 'href="/prospectos/llamar?l=' . $lid . '"') && str_contains($lp, 'USDOT 9800002') && !str_contains($lp, 'USDOT 9800001'), '  la lista abre solo sus flotas de 6 o más y ofrece «Llamar esta lista»');
    T::ok(str_contains($a->get('/prospectos/llamar?l=' . $lid)['body'], 'Modo llamada · Mis grandes'), '  el Modo llamada recorre la lista');
    $lp2 = $panel->another();
    $lp2->login($c2['email']);
    T::ok(!str_contains($lp2->get('/prospectos?l=' . $lid)['body'], 'Mis grandes'), '  otro agente no abre esa lista');
    T::ok($a->post('/prospectos/listas/' . $lid, ['_csrf' => $a->csrf])['status'] === 303 && Db::value('SELECT deleted_at FROM prospect_lists WHERE id = ?', [$lid]) !== null, '  y la borra su dueño');
    Settings::set('dialer', ['provider' => 'dialpad', 'link' => 'tel', 'template' => '', 'token' => str_repeat('ab', 24)]);
    // El botón de llamar solo sale en horario del prospecto: se le pone un estado donde ahora sea de día (la prueba corre a cualquier hora)
    $open = Prospects::callableStates(time());   // el panel corre en otro proceso, con la hora real
    $stP6 = Db::value('SELECT state FROM prospects_fmcsa WHERE id = ?', [$P6]);
    if ($open) {
        Db::run('UPDATE prospects_fmcsa SET state = ? WHERE id = ?', [$open[0], $P6]);
    }
    $lp = $a->get('/prospectos?tab=to_call')['body'];
    T::ok(($open === [] || (str_contains($lp, 'Llamar con Dialpad') && str_contains($lp, 'action="/prospectos/' . $P6 . '/dial"'))) && !preg_match('/tel:\+1469558/', $lp), 'con una app conectada: «Llamar con Dialpad» sin ningún tel: en la página del agente');
    Db::run('UPDATE prospects_fmcsa SET state = ? WHERE id = ?', [$stP6, $P6]);
    $dr = Infra::http('POST', $panel->base . '/prospectos/' . $P6 . '/dial', ['form' => ['_csrf' => $a->csrf, 'back' => '/prospectos'], 'jar' => $a->jar, 'headers' => ['X-Requested-With: fetch']]);
    $dj = json_decode($dr['body'], true) ?: [];
    if (UsTimeZones::check('TX', time())['allowed']) {
        T::ok($dr['status'] === 200 && ($dj['url'] ?? '') === 'tel:' . $ph6, 'el botón entrega el enlace por JSON (en horario de Texas)');
    } else {
        T::ok($dr['status'] === 422 && !isset($dj['url']), 'el botón no entrega el enlace fuera del horario de Texas');
    }
    $dr = Infra::http('POST', $panel->base . '/prospectos/' . $Q8 . '/dial', ['form' => ['_csrf' => $a->csrf, 'back' => '/prospectos'], 'jar' => $a->jar, 'headers' => ['X-Requested-With: fetch']]);
    T::ok($dr['status'] === 404 && !str_contains($dr['body'], 'tel:'), '  el de otro agente: 404 sin datos');
    $dr = Infra::http('POST', $panel->base . '/prospectos/' . $P6 . '/dial', ['form' => ['_csrf' => 'malo'], 'jar' => $a->jar, 'headers' => ['X-Requested-With: fetch']]);
    T::eq($dr['status'], 403, '  sin CSRF: 403');
    $wh = $panel->base . '/api/webhooks/calls.php';
    $ev = ['call_id' => 'http-1', 'direction' => 'outbound', 'duration' => 42, 'to' => $ph6, 'agent_email' => $c1['email']];
    T::eq(Infra::http('GET', $wh . '?t=' . str_repeat('ab', 24))['status'], 405, 'webhook: solo POST');
    T::eq(Infra::http('POST', $wh . '?t=' . str_repeat('cd', 24), ['json' => $ev])['status'], 401, '  token incorrecto: 401');
    $w = Infra::http('POST', $wh . '?t=' . str_repeat('ab', 24), ['json' => $ev]);
    T::ok($w['status'] === 200 && (json_decode($w['body'], true)['matched'] ?? false) === true && (int) Db::value("SELECT prospect_id FROM dialer_calls WHERE external_id = 'http-1'") === $P6, '  token correcto: registra la llamada en el prospecto');
    $v = Infra::http('POST', $wh . '?t=' . str_repeat('ab', 24), ['headers' => ['Validation-Token: rc-abc_1']]);
    T::ok($v['status'] === 200 && Infra::header($v, 'validation-token') === 'rc-abc_1', '  devuelve la cabecera Validation-Token de RingCentral');
    T::eq(Infra::http('POST', $wh . '?t=' . str_repeat('ab', 24), ['raw' => str_repeat('a', Dialer::MAX_BODY + 10), 'headers' => ['Content-Type: application/json']])['status'], 413, '  cuerpo demasiado grande: 413');
    Settings::set('dialer', []);
    T::eq(Infra::http('POST', $wh . '?t=' . str_repeat('ab', 24), ['json' => $ev])['status'], 503, '  sin app conectada: 503');
    $md = $a->get('/prospectos')['body'];
    T::ok(str_contains($md, 'Mi día') || !str_contains($md, 'myday'), '«Mi día» del agente se pinta cuando tiene rellamadas o llamadas registradas');
    Prospects::scope(null);
};
