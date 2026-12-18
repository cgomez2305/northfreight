<?php
declare(strict_types=1);

use Captacion\Clock;
use Captacion\Db;
use Captacion\Services\ActivityView;
use Captacion\Services\Callers;
use Captacion\Services\Invites;
use Captacion\Services\Notifications;
use Captacion\Services\Prospects;
use Captacion\Services\Settings;
use CaptacionTests\Fx;
use CaptacionTests\Infra;
use CaptacionTests\Panel;
use CaptacionTests\T;

/**
 * Fase BC (2026-12-18, Carlos: «usuarios para los que hacen las llamadas en frío… que el que llama no pueda usar la data como infiltrado y todo se centralice en el CRM»):
 * rol `caller` denegado por defecto, alcance a sus prospectos asignados, teléfono enmascarado con «Mostrar número» limitado y registrado, sin correos ni búsqueda por
 * teléfono, asignación y devolución por el administrador, liberación al desactivar, horario de acceso, invitación con rol y avisos al administrador.
 */
return static function (array $ctx): void {
    T::reset(true);
    Fx::noSmtp();
    Settings::clear();
    Settings::set('callers', []);
    Clock::travel(0);
    Prospects::scope(null);
    $admin = Panel::user('admin');
    $aid = (int) $admin['id'];
    $c1 = Panel::user('caller');
    $c2 = Panel::user('caller');
    $n = 0;
    $mk = static function (array $o = []) use (&$n): int {
        $n++;
        return (int) Db::insert('prospects_fmcsa', $o + ['usdot' => (string) (9700000 + $n), 'legal_name' => "BC CARRIER $n LLC", 'state' => 'TX', 'city' => 'DALLAS', 'phone' => '+1469557' . str_pad((string) $n, 4, '0', STR_PAD_LEFT),
            'email' => "bc$n@carrier.test", 'authority_granted_at' => '2026-06-01', 'fleet_size' => 1, 'status' => 'to_call', 'attempts' => 0, 'listed_on' => '2026-11-20', 'created_at' => Clock::now(), 'updated_at' => Clock::now()]);
    };
    $A = $mk(['assigned_to' => $c1['id']]);
    $A2 = $mk(['assigned_to' => $c1['id']]);
    $A3 = $mk(['assigned_to' => $c1['id']]);
    $B = $mk(['assigned_to' => $c2['id'], 'legal_name' => 'OTRO AGENTE LLC']);
    $C = $mk(['legal_name' => 'BOLSA GENERAL LLC']);

    // ------------------------------------------------------------------ Alcance: un agente solo ve lo suyo
    Prospects::scope($c1['id']);
    $ids = array_map('intval', array_column(Prospects::page(Prospects::filters(['tab' => 'to_call']), Clock::time(), 1, 100)['rows'], 'id'));
    sort($ids);
    T::eq($ids, [$A, $A2, $A3], 'alcance: el agente ve solo sus 3 prospectos asignados (ni los de otro agente ni la bolsa)');
    T::eq(Prospects::counts(Prospects::filters([]), Clock::time())['to_call'], 3, '  y los conteos de las pestañas también');
    T::eq(Prospects::filters(['ow' => (string) $c2['id']])['ow'], (string) $c2['id'], '  el filtro «Agente» existe…');
    T::eq(count(Prospects::page(Prospects::filters(['tab' => 'to_call', 'ow' => (string) $c2['id']]), Clock::time(), 1, 100)['rows']), 3, '  …pero con alcance de agente no sirve para ver lo de otro');
    T::eq(count(Prospects::page(Prospects::filters(['tab' => 'to_call', 'q' => '4695570001']), Clock::time(), 1, 100)['rows']), 0, '  el agente no busca por teléfono (no puede adivinar números)');
    T::eq(count(Prospects::page(Prospects::filters(['tab' => 'to_call', 'q' => 'bc1@carrier']), Clock::time(), 1, 100)['rows']), 0, '  ni por correo');
    T::eq(count(Prospects::page(Prospects::filters(['tab' => 'to_call', 'q' => 'BC CARRIER 1 ']), Clock::time(), 1, 100)['rows']), 1, '  por razón social sí');
    T::ok(!Prospects::record($B, 'no_answer', '', '', (int) $c2['id'])['ok'], '  registrar en un prospecto ajeno falla aunque se llame al servicio directamente');
    T::ok(!Prospects::convert($B, (int) $c1['id'])['ok'], '  y convertirlo también');
    Prospects::scope(null);
    T::eq(Prospects::counts(Prospects::filters([]), Clock::time())['to_call'], 5, 'sin alcance (administrador) se ven los 5');
    T::eq(count(Prospects::page(Prospects::filters(['tab' => 'to_call', 'ow' => 'none']), Clock::time(), 1, 100)['rows']), 1, '  filtro «Sin asignar»: la bolsa general');
    T::ok(Prospects::canAct(['id' => $c1['id'], 'role' => 'caller'], $A) && !Prospects::canAct(['id' => $c1['id'], 'role' => 'caller'], $B) && Prospects::canAct(['id' => $aid, 'role' => 'admin'], $B) && !Prospects::canAct(['id' => 1, 'role' => 'viewer'], $A), 'canAct: agente solo lo suyo, administrador todo, lector nada');

    // ------------------------------------------------------------------ Enmascarado y «Mostrar número» con topes
    T::eq(Callers::maskPhone('+14695551234'), '+1 (469) •••-••34', 'enmascarado: código de área y dos últimos dígitos');
    T::eq(Callers::maskPhone('(469) 555-1234'), '+1 (469) •••-••34', '  también con el número escrito a mano');
    T::ok(Callers::seesPhones(['role' => 'admin']) && !Callers::seesPhones(['role' => 'caller']), 'el administrador ve los teléfonos; el agente, enmascarados (por defecto)');
    $et = new DateTimeZone('America/New_York');
    $d = (new DateTimeImmutable('now', $et))->setTime(14, 0);
    if ($d->getTimestamp() > Clock::time()) {
        $d = $d->modify('-1 day');
    }
    $t14 = $d->getTimestamp();   // las 2:00 p. m. ET más recientes (en el pasado: los registros de ahora cuentan en la ventana)
    $t3 = (new DateTimeImmutable('@' . $t14))->setTimezone($et)->setTime(3, 0)->getTimestamp();
    $_SESSION = [];
    $u1 = ['id' => $c1['id'], 'role' => 'caller'];
    T::ok(!Callers::reveal($u1, $B, $t14)['ok'], 'revelar el número de un prospecto ajeno: no');
    T::ok((int) Db::value("SELECT COUNT(*) FROM activity_log WHERE action = 'prospect_reveal_denied' AND user_id = ?", [$c1['id']]) === 1, '  y queda registrado el intento');
    T::ok(!Callers::reveal($u1, $A, $t3)['ok'], 'fuera del horario de llamada del prospecto (3 a. m. en Texas): no');
    T::ok(!Callers::reveal(['id' => $aid, 'role' => 'admin'], $A, $t14)['ok'], 'revelar es cosa de agentes (el administrador ya lo ve)');
    Settings::set('callers', ['reveal_hour' => 2, 'reveal_day' => 5]);
    $r1 = Callers::reveal($u1, $A, $t14);
    T::ok($r1['ok'] && isset(Callers::revealed($t14)[$A]) && !isset(Callers::revealed($t14 + Callers::REVEAL_TTL + 1)[$A]), 'revelar el suyo en horario: visible 10 minutos en esta sesión');
    T::ok(Callers::reveal($u1, $A, $t14)['ok'] && (int) Db::value("SELECT COUNT(*) FROM activity_log WHERE action = 'prospect_phone_reveal' AND user_id = ?", [$c1['id']]) === 1, '  pedirlo otra vez mientras sigue visible no gasta otro');
    T::ok(Callers::reveal($u1, $A2, $t14)['ok'], '  el segundo número de la hora');
    $r3 = Callers::reveal($u1, $A3, $t14);
    T::ok(!$r3['ok'] && str_contains($r3['msg'], 'tope'), 'el tercero en la misma hora: tope alcanzado (2 por hora)');
    T::ok((int) Db::value("SELECT COUNT(*) FROM activity_log WHERE action = 'caller_reveal_limit' AND user_id = ?", [$c1['id']]) === 1, '  queda registrado una vez');
    Callers::reveal($u1, $A3, $t14);
    T::ok((int) Db::value("SELECT COUNT(*) FROM activity_log WHERE action = 'caller_reveal_limit' AND user_id = ?", [$c1['id']]) === 1, '  insistir no llena el registro (un aviso por hora)');
    $bell = Notifications::all($aid);
    T::ok((bool) array_filter($bell, static fn($x) => str_starts_with($x['key'], 'caller_reveal_limit:' . $c1['id'] . ':') && str_contains($x['href'], '/actividad')), 'el administrador ve el aviso en la campana, con enlace a la actividad del agente');
    T::ok(ActivityView::label('prospect_phone_reveal') === 'Número de prospecto visto' && ActivityView::groupOf('caller_reveal_limit') === 'agents', 'la actividad las nombra en español y las agrupa en «Agentes de llamadas»');
    $_SESSION = [];
    Settings::set('callers', []);
    $v = Callers::normalize(['reveal_hour' => '30', 'reveal_day' => '10', 'from' => '20', 'to' => '8']);
    T::ok(isset($v['errors']['reveal_day'], $v['errors']['to']), 'ajustes: el tope diario no baja del de una hora y el cierre va después de la apertura');

    // ------------------------------------------------------------------ Horario de acceso
    $mon10 = (new DateTimeImmutable('2026-12-14 10:00', $et))->getTimestamp();   // lunes
    $sun10 = (new DateTimeImmutable('2026-12-13 10:00', $et))->getTimestamp();   // domingo
    T::ok(Callers::withinHours($sun10), 'horario apagado (por defecto): siempre puede entrar');
    Settings::set('callers', ['hours_on' => true, 'from' => 8, 'to' => 20, 'days' => 'mon_sat']);
    T::ok(Callers::withinHours($mon10) && !Callers::withinHours($sun10) && !Callers::withinHours($mon10 + 11 * 3600), 'horario encendido: lunes 10 a. m. sí; domingo y lunes 9 p. m. no');
    T::ok(str_contains(Callers::hoursMessage(), 'lunes a sábado de 8 a. m. a 8 p. m.'), '  el mensaje dice el horario');
    Settings::set('callers', []);

    // ------------------------------------------------------------------ Asignar, devolver y liberar
    $P = [];
    for ($i = 0; $i < 6; $i++) {
        $P[] = $mk();
    }
    $dnc = $mk(['do_not_call' => 1, 'status' => 'dnc']);
    $r = Prospects::assign(Prospects::filters(['tab' => 'to_call', 'ow' => 'none']), Clock::time(), [(int) $c1['id'], (int) $c2['id']], 4, $aid);
    T::ok($r['ok'] && $r['n'] === 4, 'asignar 4 de la bolsa entre dos agentes');
    $pool = implode(',', array_merge([$C], $P));
    T::eq([(int) Db::value("SELECT COUNT(*) FROM prospects_fmcsa WHERE assigned_to = ? AND id IN ($pool)", [$c1['id']]), (int) Db::value("SELECT COUNT(*) FROM prospects_fmcsa WHERE assigned_to = ? AND id IN ($pool)", [$c2['id']])], [2, 2], '  repartidos por turnos (2 y 2)');
    T::ok(Db::value('SELECT assigned_to FROM prospects_fmcsa WHERE id = ?', [$dnc]) === null, '  «no llamar más» nunca se asigna');
    T::ok(!Prospects::assign(Prospects::filters([]), Clock::time(), [999999], 5, $aid)['ok'], '  a una cuenta que no es un agente activo: no');
    $r = Prospects::assign(Prospects::filters(['tab' => 'to_call', 'ow' => (string) $c2['id']]), Clock::time(), [(int) $c1['id']], 50, $aid);
    T::ok(!$r['ok'], '  sin «reasignar» no se quitan prospectos a otro agente');
    $r = Prospects::assign(Prospects::filters(['tab' => 'to_call', 'ow' => (string) $c2['id']]), Clock::time(), [(int) $c1['id']], 50, $aid, true);
    T::ok($r['ok'] && (int) Db::value('SELECT COUNT(*) FROM prospects_fmcsa WHERE assigned_to = ?', [$c2['id']]) === 0, '  con «reasignar» sí');
    $r = Prospects::unassign(Prospects::filters(['tab' => 'to_call', 'ow' => (string) $c1['id'], 'q' => 'BC CARRIER 1']), Clock::time(), $aid);
    T::ok($r['ok'], 'devolver a la bolsa los de un agente que cumplen un filtro');
    T::ok((int) Db::value("SELECT COUNT(*) FROM activity_log WHERE action IN ('prospects_assign', 'prospects_unassign')") >= 3, '  cada asignación y devolución queda en la actividad');
    $open = (int) Db::value('SELECT COUNT(*) FROM prospects_fmcsa WHERE assigned_to = ?', [$c1['id']]);
    Db::run("UPDATE prospects_fmcsa SET status = 'converted', converted_lead_id = 1 WHERE id = ?", [$A3]);
    $res = Invites::setActive((int) $c1['id'], false, $aid);
    T::ok($res['ok'] && str_contains($res['msg'], 'vuelven a la bolsa') && (int) Db::value('SELECT COUNT(*) FROM prospects_fmcsa WHERE assigned_to = ?', [$c1['id']]) === ($open > 0 && Db::value('SELECT assigned_to FROM prospects_fmcsa WHERE id = ?', [$A3]) !== null ? 1 : 0), 'desactivar a un agente devuelve a la bolsa sus prospectos abiertos (el convertido conserva el rastro)');
    Invites::setActive((int) $c1['id'], true, $aid);
    Db::run("UPDATE prospects_fmcsa SET status = 'to_call', converted_lead_id = NULL, assigned_to = ? WHERE id IN (?, ?, ?)", [$c1['id'], $A, $A2, $A3]);
    Db::run('UPDATE prospects_fmcsa SET assigned_to = ? WHERE id = ?', [$c2['id'], $B]);

    // ------------------------------------------------------------------ Invitación con rol
    $inv = Invites::invite('Carla Llamadas', 'carla.agente@example.com', $aid, 'caller');
    T::ok($inv['ok'] && Db::value('SELECT role FROM users WHERE id = ?', [$inv['user_id']]) === 'caller', 'invitar un agente: la cuenta nace con rol «caller»');
    T::ok(Invites::find(substr((string) strrchr((string) $inv['link'], '/'), 1)) !== null, '  y su enlace de activación vale');
    T::ok(in_array('caller', array_column(Invites::viewers(), 'role'), true), '  y aparece en la lista de cuentas invitadas');
    $bad = Invites::invite('Raro', 'raro@example.com', $aid, 'admin');
    T::ok($bad['ok'] && Db::value('SELECT role FROM users WHERE id = ?', [$bad['user_id']]) === 'viewer', '  pedir «admin» por el formulario no crea un administrador (cae a lector)');

    // ------------------------------------------------------------------ HTTP como agente
    $panel = Panel::start($ctx, 'panel-bc57');
    T::ok($panel->login($admin['email']), 'login del administrador');
    $s = $panel->another();
    T::ok($s->login($c1['email']), 'login del agente: aterriza en /prospectos');
    $home = $s->get('/');
    T::ok($home['status'] === 303 && Infra::header($home, 'location') === '/prospectos', '«/» del agente lleva a sus llamadas');
    $pg = $s->get('/prospectos?tab=to_call')['body'];
    T::ok(str_contains($pg, 'Mis llamadas') && str_contains($pg, 'USDOT 9700002') && !str_contains($pg, 'USDOT 9700004') && !str_contains($pg, 'USDOT 9700005'), 'su lista: solo sus prospectos');
    T::ok(!preg_match('/469\D{0,3}557\D{0,3}000[1-3]/', $pg) && str_contains($pg, '+1 (469) •••-••'), '  ningún teléfono completo en la página: solo enmascarados');
    T::ok(!str_contains($pg, '@carrier.test'), '  ningún correo de prospecto');
    T::ok(!str_contains($pg, '/prospectos/export') && !str_contains($pg, 'Importar CSV') && !str_contains($pg, 'Correos en lote') && !str_contains($pg, 'data-search') && !str_contains($pg, 'id="dd-notes"'), '  sin exportar, importar, correos en lote, buscador global ni campana');
    T::ok(str_contains($pg, 'href="/prospectos/llamar"') && !str_contains($pg, 'href="/leads"') && !str_contains($pg, 'href="/reportes"'), '  el menú solo tiene sus llamadas y el Modo llamada');
    $r = $s->post('/prospectos/' . $B . '/result', ['_csrf' => $s->csrf, 'result' => 'no_answer', 'back' => '/prospectos']);
    T::ok($r['status'] === 404 && (int) Db::value("SELECT attempts FROM prospects_fmcsa WHERE id = ?", [$B]) === 0, 'registrar en el prospecto de otro agente: 404 y nada cambia');
    T::ok((int) Db::value("SELECT COUNT(*) FROM activity_log WHERE action = 'prospect_access_denied' AND user_id = ? AND entity_id = ?", [$c1['id'], $B]) === 1, '  el intento queda en la actividad');
    $r = $s->post('/prospectos/' . $A . '/result', ['_csrf' => $s->csrf, 'result' => 'no_answer', 'back' => '/prospectos']);
    T::ok($r['status'] === 303 && (int) Db::value('SELECT user_id FROM prospect_calls WHERE prospect_id = ? ORDER BY id DESC LIMIT 1', [$A]) === (int) $c1['id'], 'en el suyo sí: la llamada queda con su nombre');
    $r = $s->post('/prospectos/' . $B . '/reveal', ['_csrf' => $s->csrf, 'back' => '/prospectos']);
    T::eq($r['status'], 404, '«Mostrar número» de un prospecto ajeno: 404');
    $r = $s->post('/prospectos/' . $A . '/reveal', ['_csrf' => $s->csrf, 'back' => '/prospectos']);
    T::ok($r['status'] === 303 && str_starts_with(Infra::header($r, 'location'), '/prospectos'), '«Mostrar número» del suyo: responde y vuelve a la lista (enseña el número solo si es hora de llamar allá)');
    $r = $s->post('/prospectos/' . $A2 . '/reopen', ['_csrf' => $s->csrf, 'back' => '/prospectos']);
    T::eq($r['status'], 403, 'reabrir es solo de administradores');
    $mine = (int) Db::value('SELECT COUNT(*) FROM prospects_fmcsa WHERE assigned_to = ?', [$c1['id']]);
    $r = $s->post('/prospectos/assign', ['_csrf' => $s->csrf, 'qs' => '', 'callers' => [(string) $c1['id']], 'limit' => '50']);
    T::ok($r['status'] === 403 && (int) Db::value('SELECT COUNT(*) FROM prospects_fmcsa WHERE assigned_to = ?', [$c1['id']]) === $mine, 'el agente no puede asignarse prospectos');
    $r = $s->post('/prospectos/export', ['_csrf' => $s->csrf, 'qs' => '', 'fmt' => 'xlsx']);
    T::ok($r['status'] === 403 && !str_starts_with($r['body'], 'PK'), 'ni exportar en ningún formato');
    T::eq($s->ajax('/ajax/vonage/start', ['prospect_id' => $B])['status'], 403, 'Vonage: llamar a un prospecto ajeno, 403');
    T::eq($s->ajax('/ajax/prefs', ['key' => 'density', 'value' => 'compact'])['status'], 403, 'preferencias: solo el tema');
    T::eq($s->ajax('/ajax/prefs', ['key' => 'theme', 'value' => 'dark'])['status'], 200, '  el tema sí');
    Db::run("UPDATE prospects_fmcsa SET status = 'interested' WHERE id = ?", [$A2]);
    $r = $s->post('/prospectos/' . $A2 . '/convert', ['_csrf' => $s->csrf, 'back' => '/prospectos']);
    $lid = (int) Db::value('SELECT converted_lead_id FROM prospects_fmcsa WHERE id = ?', [$A2]);
    T::ok($r['status'] === 303 && $lid > 0, '«Interesado» pasa al equipo como lead');
    T::eq($s->get('/leads/' . $lid)['status'], 403, '  y el agente no puede abrir ese lead');
    $pg2 = $s->get('/prospectos?tab=interested')['body'] . $s->get('/prospectos?tab=to_call&q=BC+CARRIER+2')['body'];
    T::ok(!str_contains($pg2, '/leads/' . $lid), '  ni ve el enlace al lead');
    // horario de acceso: con la sesión abierta, fuera de horario se cierra
    $h = (int) (new DateTimeImmutable('now', $et))->format('G');
    [$from, $to] = $h < 22 ? [$h + 1, $h + 2] : [0, 1];
    Settings::set('callers', ['hours_on' => true, 'from' => $from, 'to' => $to, 'days' => 'all']);
    $r = $s->get('/prospectos');
    T::ok($r['status'] === 303 && Infra::header($r, 'location') === '/login', 'fuera de su horario de acceso la sesión del agente se cierra');
    T::ok(str_contains($s->get('/login')['body'], 'Tu cuenta de agente solo puede entrar'), '  y el login le explica el horario');
    T::ok((int) Db::value("SELECT COUNT(*) FROM activity_log WHERE action = 'caller_out_of_hours' AND user_id = ?", [$c1['id']]) >= 1, '  queda registrado');
    $s2 = $panel->another();
    $g = $s2->get('/login');
    $lr = $s2->post('/login', ['_csrf' => $s2->csrfOf($g['body']), 'email' => $c1['email'], 'password' => Panel::PASSWORD]);
    T::ok($lr['status'] === 403 && str_contains($lr['body'], 'Tu cuenta de agente solo puede entrar') && $s2->get('/prospectos')['status'] === 303, '  y no puede volver a entrar hasta su horario');
    T::eq($panel->get('/prospectos')['status'], 200, '  al administrador no le afecta');
    Settings::set('callers', []);
    // vista del administrador
    $adm = $panel->get('/prospectos?tab=to_call')['body'];
    T::ok(str_contains($adm, 'Agentes de llamadas · hoy') && str_contains($adm, 'action="/prospectos/assign"') && str_contains($adm, 'name="ow"'), 'administrador: tablero de agentes, formulario de asignación y filtro «Agente»');
    T::ok(preg_match('/469\D{0,3}557/', $adm) === 1, '  el administrador sí ve los teléfonos');
    $r = $panel->post('/prospectos/assign', ['_csrf' => $panel->csrf, 'qs' => 'tab=to_call&ow=none', 'callers' => [(string) $c2['id']], 'limit' => '1']);
    T::ok($r['status'] === 303 && (int) Db::value("SELECT COUNT(*) FROM activity_log WHERE action = 'prospects_assign' AND user_id = ? AND entity_id = ?", [$aid, $c2['id']]) >= 1, 'el administrador asigna desde la pantalla (POST /prospectos/assign)');
    $cfg = $panel->get('/config?tab=usuarios')['body'];
    T::ok(str_contains($cfg, 'name="role"') && str_contains($cfg, 'Agente de llamadas') && str_contains($cfg, 'action="/config/users/callers"'), 'Configuración > Usuarios: invitar con tipo de cuenta y protección de los agentes');
    T::ok($panel->unlock($aid, 'usuarios'), 'confirmar identidad para guardar');
    $r = $panel->post('/config/users/callers', ['_csrf' => $panel->csrf, 'mask' => '1', 'reveal_hour' => '15', 'reveal_day' => '80', 'days' => 'mon_sat', 'from' => '8', 'to' => '20']);
    Settings::clear();
    T::ok($r['status'] === 303 && Callers::config()['reveal_hour'] === 15 && !Callers::config()['hours_on'], 'guardar la protección de los agentes (sin horario)');
    Settings::set('callers', []);
    Prospects::scope(null);
    $_SESSION = [];
};
