<?php
declare(strict_types=1);

use Captacion\Clock;
use Captacion\Db;
use Captacion\Services\Prefs;
use Captacion\Services\Settings;
use Captacion\Services\Totp;
use CaptacionTests\Fx;
use CaptacionTests\Infra;
use CaptacionTests\Panel;
use CaptacionTests\T;

/**
 * Fase BE (2026-12-18, Carlos: «una guía de onboarding para todos los usuarios que se pueda consultar… el supervisor puede invitar»):
 * /equipo (el supervisor invita y gestiona SOLO agentes de llamadas, con identidad confirmada) y /ayuda (guía por rol) con aviso de bienvenida.
 */
return static function (array $ctx): void {
    T::reset(true);
    Fx::noSmtp();
    Settings::clear();
    Clock::travel(0);
    $admin = Panel::user('admin');
    $sup = Panel::user('supervisor');
    $sup2 = Panel::user('supervisor');
    $viewer = Panel::user('viewer');
    $c1 = Panel::user('caller');
    $sid = (int) $sup['id'];

    T::eq(Prefs::get($sid, 'welcome'), 'on', 'preferencia de bienvenida: encendida por defecto');
    T::ok(Prefs::set($sid, 'welcome', 'off') && Prefs::get($sid, 'welcome') === 'off' && !Prefs::set($sid, 'welcome', 'quizas'), '  se apaga y solo acepta on/off');
    Prefs::set($sid, 'welcome', 'on');

    $panel = Panel::start($ctx, 'panel-be59');
    T::ok($panel->login($admin['email']), 'login del administrador');
    $s = $panel->another();
    T::ok($s->login($sup['email']), 'login del supervisor');

    // ------------------------------------------------------------------ Bienvenida
    $home = $s->get('/prospectos')['body'];
    T::ok(str_contains($home, 'aria-label="Bienvenida"') && str_contains($home, 'cómo invitar a tus agentes') && str_contains($home, 'href="/ayuda"'), 'el supervisor ve el aviso de bienvenida con el enlace a la guía');
    T::ok(str_contains($home, 'href="/equipo"') && substr_count($home, 'href="/ayuda"') >= 2, '  y tiene Equipo y Guía de uso en el menú');
    T::ok(!str_contains($s->get('/guiones')['body'], 'aria-label="Bienvenida"'), '  el aviso sale solo en su pantalla de inicio');
    $r = $s->post('/ayuda/bienvenida', ['_csrf' => $s->csrf, 'back' => '/prospectos']);
    T::ok($r['status'] === 303 && Infra::header($r, 'location') === '/prospectos' && Prefs::get($sid, 'welcome') === 'off', '«Ocultar» lo apaga y vuelve a la pantalla');
    T::ok(!str_contains($s->get('/prospectos')['body'], 'aria-label="Bienvenida"'), '  y ya no aparece');
    $r = $s->post('/ayuda/bienvenida', ['_csrf' => $s->csrf, 'back' => 'https://evil.test/x']);
    T::eq(Infra::header($r, 'location'), '/ayuda', '  una vuelta externa se ignora (va a /ayuda)');
    T::eq($s->post('/ayuda/bienvenida', ['_csrf' => 'malo', 'back' => '/prospectos'])['status'], 303, '  sin CSRF no hace nada (vuelve con aviso)');

    // ------------------------------------------------------------------ Guía por rol
    $g = $s->get('/ayuda')['body'];
    T::ok(str_contains($g, 'Invitar a un agente de llamadas') && str_contains($g, 'Asignar prospectos a los agentes') && str_contains($g, 'Guiones') && !str_contains($g, 'Solo para el administrador'), 'guía del supervisor: invitar, asignar y guiones; sin la parte del administrador');
    T::ok(str_contains($g, 'href="/ayuda?rol=caller"') && !str_contains($g, 'rol=admin'), '  puede ver también la guía del agente (no la del administrador)');
    T::ok(!str_contains($s->get('/ayuda?rol=admin')['body'], 'Solo para el administrador'), '  pedir ?rol=admin le muestra la suya');
    $a = $panel->another();
    T::ok($a->login($c1['email']), 'login del agente');
    $ga = $a->get('/ayuda');
    T::ok($ga['status'] === 200 && str_contains($ga['body'], 'Mis llamadas') && str_contains($ga['body'], 'Reglas de las llamadas') && !str_contains($ga['body'], 'Invitar a un agente') && !str_contains($ga['body'], 'rol='), 'guía del agente: su lista, llamar y reglas; sin invitar ni otras guías');
    T::ok(str_contains($a->get('/prospectos')['body'], 'cómo trabajar tu lista de llamadas'), '  su bienvenida habla de su lista');
    T::eq($a->get('/equipo')['status'], 403, '  el agente no entra en Equipo');
    T::eq($a->post('/equipo/invitar', ['_csrf' => $a->csrf, 'name' => 'Intruso', 'email' => 'intruso@example.com'])['status'], 403, '  ni invita');
    $v = $panel->another();
    T::ok($v->login($viewer['email']), 'login del lector');
    $gv = $v->get('/ayuda');
    T::ok($gv['status'] === 200 && str_contains($gv['body'], 'Resultados e informes') && !str_contains($gv['body'], 'Tu lista de llamadas'), 'guía del lector: resultados e informes, sin llamadas');
    T::eq($v->get('/equipo')['status'], 403, '  el lector no entra en Equipo');
    $gadm = $panel->get('/ayuda?rol=viewer')['body'];
    T::ok(str_contains($gadm, 'Resultados e informes') && str_contains($panel->get('/ayuda')['body'], 'Solo para el administrador'), 'el administrador ve su guía y la de cualquier tipo de cuenta');

    // ------------------------------------------------------------------ Equipo: identidad confirmada
    $eq = $s->get('/equipo')['body'];
    T::ok(str_contains($eq, 'action="/equipo/confirmar"') && str_contains($eq, '<fieldset class="cfg-fs" disabled'), 'Equipo arranca bloqueado: pide confirmar identidad');
    $users0 = (int) Db::value('SELECT COUNT(*) FROM users');
    $r = $s->post('/equipo/invitar', ['_csrf' => $s->csrf, 'name' => 'Sin Confirmar', 'email' => 'sinconf@example.com']);
    T::ok($r['status'] === 303 && (int) Db::value('SELECT COUNT(*) FROM users') === $users0, '  sin confirmar no se crea ninguna cuenta');
    $r = $s->post('/equipo/confirmar', ['_csrf' => $s->csrf, 'password' => 'mala', 'code' => '000000']);
    T::ok(str_contains($s->get('/equipo')['body'], 'action="/equipo/confirmar"'), '  con contraseña mala sigue bloqueado');
    Db::run('UPDATE users SET totp_last_step = NULL WHERE id = ?', [$sid]);
    $s->post('/equipo/confirmar', ['_csrf' => $s->csrf, 'password' => Panel::PASSWORD, 'code' => Totp::code(Panel::SECRET)]);
    T::ok(str_contains($s->get('/equipo')['body'], 'action="/equipo/bloquear"'), '  con contraseña y código: habilitado');

    // ------------------------------------------------------------------ Equipo: invitar y gestionar SOLO agentes
    $r = $s->post('/equipo/invitar', ['_csrf' => $s->csrf, 'name' => 'Nora Llamadas', 'email' => 'Nora.Llamadas@Example.com', 'role' => 'admin']);
    $new = Db::one("SELECT * FROM users WHERE email = 'nora.llamadas@example.com'");
    T::ok($r['status'] === 303 && $new !== null && $new['role'] === 'caller' && (int) $new['invited_by'] === $sid, 'el supervisor invita: la cuenta nace como agente (aunque pidan otro rol) e invitada por él');
    T::ok((int) Db::value("SELECT COUNT(*) FROM activity_log WHERE action = 'user_invite' AND user_id = ? AND entity_id = ?", [$sid, $new['id']]) === 1, '  queda en Actividad');
    $pg = $s->get('/equipo')['body'];
    T::ok(preg_match('#/invite/[a-f0-9]{64}#', $pg) === 1 && str_contains($pg, 'Mensaje listo para enviar') && str_contains($pg, 'Hola Nora Llamadas') && str_contains($pg, 'Guía de uso'), '  muestra el enlace y un mensaje listo para enviar');
    T::ok(preg_match('#/invite/[a-f0-9]{64}#', $s->get('/equipo')['body']) !== 1, '  el enlace no vuelve a mostrarse');
    $dup = $s->post('/equipo/invitar', ['_csrf' => $s->csrf, 'name' => 'Otra', 'email' => 'nora.llamadas@example.com']);
    T::ok($dup['status'] === 422 && str_contains($dup['body'], 'Ya existe una cuenta con ese correo'), '  un correo repetido se rechaza (422)');
    $nid = (int) $new['id'];
    $r = $s->post('/equipo/' . $nid . '/enlace', ['_csrf' => $s->csrf]);
    T::ok($r['status'] === 303 && preg_match('#/invite/[a-f0-9]{64}#', $s->get('/equipo')['body']) === 1, 'enlace nuevo para un agente que no activó');
    foreach ([['supervisor', (int) $sup2['id']], ['lector', (int) $viewer['id']], ['administrador', (int) $admin['id']]] as [$label, $tid]) {
        $before = Db::one('SELECT is_active, password_hash FROM users WHERE id = ?', [$tid]);
        $r1 = $s->post('/equipo/' . $tid . '/desactivar', ['_csrf' => $s->csrf]);
        $r2 = $s->post('/equipo/' . $tid . '/2fa', ['_csrf' => $s->csrf]);
        T::ok($r1['status'] === 404 && $r2['status'] === 404 && Db::one('SELECT is_active, password_hash FROM users WHERE id = ?', [$tid]) == $before, "  no toca a un $label (404 y nada cambia)");
    }
    $pid = (int) Db::insert('prospects_fmcsa', ['usdot' => '9900001', 'legal_name' => 'BE CARRIER LLC', 'state' => 'TX', 'phone' => '+14695590001', 'status' => 'to_call', 'attempts' => 0, 'assigned_to' => $c1['id'], 'listed_on' => '2026-11-20', 'created_at' => Clock::now(), 'updated_at' => Clock::now()]);
    $r = $s->post('/equipo/' . $c1['id'] . '/desactivar', ['_csrf' => $s->csrf]);
    T::ok($r['status'] === 303 && (int) Db::value('SELECT is_active FROM users WHERE id = ?', [$c1['id']]) === 0 && Db::value('SELECT assigned_to FROM prospects_fmcsa WHERE id = ?', [$pid]) === null, 'desactivar un agente: no entra y sus prospectos vuelven a la bolsa');
    T::eq($a->get('/prospectos')['status'], 303, '  su sesión abierta deja de valer');
    $r = $s->post('/equipo/' . $c1['id'] . '/activar', ['_csrf' => $s->csrf]);
    T::ok($r['status'] === 303 && (int) Db::value('SELECT is_active FROM users WHERE id = ?', [$c1['id']]) === 1, '  y se puede volver a activar');
    $s->post('/equipo/bloquear', ['_csrf' => $s->csrf]);
    $r = $s->post('/equipo/' . $c1['id'] . '/desactivar', ['_csrf' => $s->csrf]);
    T::ok((int) Db::value('SELECT is_active FROM users WHERE id = ?', [$c1['id']]) === 1, '«Bloquear ahora» vuelve a exigir la confirmación');
    T::eq($s->get('/config?tab=usuarios')['status'], 403, 'el supervisor sigue sin entrar en Configuración > Usuarios');

    // ------------------------------------------------------------------ Administrador
    $eqa = $panel->get('/equipo');
    T::ok($eqa['status'] === 200 && str_contains($eqa['body'], 'Secciones de prospectos') && str_contains($eqa['body'], 'Nora Llamadas') && !str_contains($eqa['body'], $viewer['email']), 'el administrador también usa Equipo (pestaña de Prospectos): solo lista agentes');
    T::ok(str_contains($panel->get('/prospectos')['body'], 'href="/equipo">Gestionar agentes'), '  la tarjeta de agentes de Prospectos lleva a Equipo');
};
