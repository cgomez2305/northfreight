<?php
declare(strict_types=1);

use Captacion\Clock;
use Captacion\Db;
use Captacion\Services\Invites;
use Captacion\Services\Onboarding;
use Captacion\Services\Prefs;
use Captacion\Services\Settings;
use Captacion\Services\Totp;
use CaptacionTests\Fx;
use CaptacionTests\Infra;
use CaptacionTests\Panel;
use CaptacionTests\T;

/**
 * Fase BF (2026-12-18, Carlos: «¿no hiciste un onboarding cuando alguien nuevo ingrese al panel? Hasta Jhonatan»):
 * recorrido de bienvenida que se abre solo tras el primer login, con pasos por rol y «primeros pasos» con avance real.
 */
return static function (array $ctx): void {
    T::reset(true);
    Fx::noSmtp();
    Settings::clear();
    Settings::set('dialer', []);
    Clock::travel(0);
    $admin = Panel::user('admin');
    $sup = Panel::user('supervisor');
    $caller = Panel::user('caller');
    $viewer = Panel::user('viewer');
    $sid = (int) $sup['id'];

    // ------------------------------------------------------------------ Contenido por rol
    foreach (['caller' => 'Tu lista de llamadas', 'supervisor' => 'Arma tu equipo', 'admin' => 'Conexiones', 'viewer' => 'Resultados'] as $role => $title) {
        $steps = Onboarding::steps($role, 'Ana López');
        T::ok(count($steps) >= 3 && in_array($title, array_column($steps, 'title'), true) && $steps[0]['title'] === 'Te damos la bienvenida, Ana', "recorrido de «$role»: saluda por el nombre e incluye «$title»");
    }
    T::eq(Onboarding::tasks(['id' => (int) $viewer['id'], 'role' => 'viewer']), [], 'el lector no tiene primeros pasos (solo el recorrido)');

    // ------------------------------------------------------------------ Primeros pasos con avance real
    $uS = ['id' => $sid, 'role' => 'supervisor'];
    $p = Onboarding::progress(Onboarding::tasks($uS));
    T::ok($p['done'] === 0 && $p['total'] === 4 && $p['next']['label'] === 'Invita a tu primer agente', 'supervisor nuevo: 0 de 4, el siguiente es invitar a su primer agente');
    Invites::invite('Agente Nuevo', 'agente.nuevo@example.com', $sid, 'caller');
    $p = Onboarding::progress(Onboarding::tasks($uS));
    T::ok($p['done'] === 1 && $p['next']['label'] === 'Asigna prospectos a un agente', '  al invitar uno se marca solo (1 de 4)');
    $uC = ['id' => (int) $caller['id'], 'role' => 'caller'];
    T::eq(Onboarding::progress(Onboarding::tasks($uC))['done'], 1, 'agente nuevo: solo «Activa tu cuenta» hecho');
    $pid = (int) Db::insert('prospects_fmcsa', ['usdot' => '9910001', 'legal_name' => 'BF CARRIER LLC', 'state' => 'TX', 'phone' => '+14695591001', 'status' => 'to_call', 'attempts' => 0, 'assigned_to' => $caller['id'], 'listed_on' => '2026-11-20', 'created_at' => Clock::now(), 'updated_at' => Clock::now()]);
    Db::insert('prospect_calls', ['prospect_id' => $pid, 'user_id' => $caller['id'], 'result' => 'no_answer', 'created_at' => Clock::now()]);
    T::eq(Onboarding::progress(Onboarding::tasks($uC))['done'], 2, '  su primera llamada registrada cuenta');
    T::eq(Prefs::get($sid, 'onboard'), 'pending', 'el recorrido arranca pendiente para todas las cuentas');

    // ------------------------------------------------------------------ Primer login → recorrido
    $panel = Panel::start($ctx, 'panel-bf60');
    $loginTo = static function (string $email) use ($panel): array {
        $s = $panel->another();
        $g = $s->get('/login');
        $s->post('/login', ['_csrf' => $s->csrfOf($g['body']), 'email' => $email, 'password' => Panel::PASSWORD]);
        $g = $s->get('/login/2fa');
        $uid = (int) Db::value('SELECT id FROM users WHERE email = ?', [$email]);
        Db::run('UPDATE users SET totp_last_step = NULL WHERE id = ?', [$uid]);
        $r = $s->post('/login/2fa', ['_csrf' => $s->csrfOf($g['body']), 'code' => Totp::code(Panel::SECRET)]);
        $s->csrf = $s->csrfOf($s->get('/bienvenida')['body']);
        return [$s, Infra::header($r, 'location')];
    };
    foreach ([[$sup['email'], 'Arma tu equipo', '/prospectos'], [$caller['email'], 'Tu lista de llamadas', '/prospectos'], [$viewer['email'], 'Informes', '/resultados'], [$admin['email'], 'Conexiones', '/']] as [$email, $title, $home]) {
        [$s, $loc] = $loginTo($email);
        $b = $s->get('/bienvenida');
        T::ok($loc === '/bienvenida' && $b['status'] === 200 && str_contains($b['body'], $title) && str_contains($b['body'], 'Tus primeros pasos') && str_contains($b['body'], 'Saltar el recorrido'), "primer login de $email: abre el recorrido de su rol");
        $r = $s->post('/bienvenida/listo', ['_csrf' => 'malo']);
        T::ok(Prefs::get((int) Db::value('SELECT id FROM users WHERE email = ?', [$email]), 'onboard') === 'pending', '  sin CSRF no se da por hecho');
        $r = $s->post('/bienvenida/listo', ['_csrf' => $s->csrf, 'how' => 'finish']);
        T::ok($r['status'] === 303 && Infra::header($r, 'location') === $home, "  «Empezar a trabajar» lo lleva a su inicio ($home)");
        [, $loc2] = $loginTo($email);
        T::eq($loc2, $home, '  el siguiente login ya va directo a su inicio');
    }
    T::ok((int) Db::value("SELECT COUNT(*) FROM activity_log WHERE action = 'onboarding_done'") === 4, 'cada recorrido terminado queda en Actividad');

    // ------------------------------------------------------------------ Aviso de avance en el inicio
    [$s, ] = $loginTo($sup['email']);
    $home = $s->get('/prospectos')['body'];
    T::ok(str_contains($home, 'Primeros pasos: <b>1 de 4</b>') && str_contains($home, 'Asigna prospectos a un agente') && str_contains($home, 'href="/bienvenida#ob-6"'), 'tras el recorrido, el inicio muestra «Primeros pasos: 1 de 4» y el siguiente');
    $b = $s->get('/bienvenida')['body'];
    T::ok(str_contains($b, 'Salir del recorrido') && str_contains($b, 'Llevas 1 de 4'), 'el recorrido se puede repetir: dice «Salir» y el avance');
    T::ok(str_contains($s->get('/ayuda')['body'], 'href="/bienvenida"'), 'la guía tiene «Repetir el recorrido de bienvenida»');
    [$v, ] = $loginTo($viewer['email']);
    T::ok(!str_contains($v->get('/resultados')['body'], 'aria-label="Bienvenida"'), 'el lector, sin primeros pasos pendientes, no ve aviso tras el recorrido');
    Prefs::set($sid, 'onboard', 'pending');
    [$s2, ] = $loginTo($sup['email']);
    T::ok(str_contains($s2->get('/prospectos')['body'], 'recorrido de bienvenida'), 'con el recorrido pendiente, el aviso del inicio invita a hacerlo');
    T::eq($panel->another()->get('/bienvenida')['status'], 303, 'sin sesión, /bienvenida pide entrar');
};
