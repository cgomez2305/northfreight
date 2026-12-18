<?php
/**
 * /equipo (fase BE, 2026-12-18; Carlos: «el supervisor puede invitar» a los agentes de llamadas).
 *
 * El supervisor (y el administrador) gestiona aquí SOLO las cuentas de agente de llamadas: invitar, enlace nuevo, reiniciar 2FA, desactivar y activar.
 * Nunca toca administradores, supervisores ni lectores (esos siguen en Configuración > Usuarios, solo administrador).
 * Cada cambio exige identidad confirmada (contraseña + código nuevo, Services\Reauth, la misma ventana que Configuración), CSRF y queda en Actividad
 * con quién lo hizo (Invites registra user_invite, user_relink, user_reset_2fa, user_activate y user_deactivate).
 * El enlace de invitación se muestra UNA vez, con un mensaje listo para enviar por WhatsApp o correo.
 */

declare(strict_types=1);

namespace Captacion\Controllers;

use Captacion\Clock;
use Captacion\Models\User;
use Captacion\Services\ActivityLog;
use Captacion\Services\Callers;
use Captacion\Services\Invites;
use Captacion\Services\Reauth;

final class EquipoController extends Responder
{
    public static function route(?string $a, ?string $b): never
    {
        $user = self::user(false, false, true);
        if (!in_array($user['role'] ?? '', ['admin', 'supervisor'], true)) {
            self::errorPage('Sin acceso', 'Esta sección no está disponible para tu cuenta', 'El equipo de llamadas lo gestionan el supervisor o el administrador.', 403);
        }
        if ($a === null && $b === null) {
            self::index($user, [], [], 200);
        }
        self::requirePost('/equipo');
        if ($a === 'confirmar' && $b === null) {
            self::unlock($user);
        }
        if ($a === 'bloquear' && $b === null) {
            Reauth::forget();
            self::flash(true, 'Edición bloqueada.');
            self::redirect('/equipo');
        }
        if (!Reauth::fresh()) {
            self::flash(false, 'Confirma tu identidad (contraseña y código) para hacer cambios en el equipo.');
            self::redirect('/equipo');
        }
        $uid = (int) $user['id'];
        if ($a === 'invitar' && $b === null) {
            $name = is_string($_POST['name'] ?? null) ? $_POST['name'] : '';
            $email = is_string($_POST['email'] ?? null) ? $_POST['email'] : '';
            $r = Invites::invite($name, $email, $uid, 'caller');   // el rol es SIEMPRE agente: el formulario no lo elige
            if (!$r['ok']) {
                self::flash(false, 'Revisa los campos marcados. No se creó ninguna cuenta.');
                self::index($user, ['name' => mb_substr($name, 0, 120), 'email' => mb_substr($email, 0, 190)], $r['errors'] ?? [], 422);
            }
            $_SESSION['eq_once'] = ['link' => $r['link'], 'name' => mb_substr(trim($name), 0, 120)];
            self::flash(true, 'Cuenta de agente creada. Copia el enlace o el mensaje ahora: no se vuelve a mostrar. Después asígnale prospectos en Prospectos.');
            self::redirect('/equipo#eq-once');
        }
        if ($a !== null && ctype_digit($a) && in_array($b, ['enlace', '2fa', 'desactivar', 'activar'], true)) {
            $id = (int) $a;
            $target = User::find($id);
            if ($target === null || ($target['role'] ?? '') !== 'caller') {   // solo agentes de llamadas: nada de admins, supervisores ni lectores
                ActivityLog::record('caller_forbidden', $uid, 'user', $id, ['ruta' => '/equipo/' . $a . '/' . $b, 'motivo' => 'no es agente']);
                self::notFound();
            }
            $r = match ($b) {
                'enlace' => Invites::relink($id, $uid),
                '2fa' => Invites::reset2fa($id, $uid),
                'desactivar' => Invites::setActive($id, false, $uid) + ['link' => null],
                default => Invites::setActive($id, true, $uid) + ['link' => null],
            };
            if (!empty($r['link'])) {
                $_SESSION['eq_once'] = ['link' => $r['link'], 'name' => (string) $target['name']];
            }
            self::flash($r['ok'], $r['msg']);
            self::redirect('/equipo' . (!empty($r['link']) ? '#eq-once' : ''));
        }
        self::notFound();
    }

    private static function unlock(array $user): never
    {
        $r = Reauth::attempt($user, is_string($_POST['password'] ?? null) ? $_POST['password'] : '', is_string($_POST['code'] ?? null) ? $_POST['code'] : '', self::ip());
        if ($r['status'] === 'blocked') {
            self::flash(false, 'Demasiados intentos fallidos. Espera 15 minutos.');
        } elseif ($r['status'] === 'invalid') {
            self::flash(false, 'La contraseña o el código no son correctos. Usa un código nuevo de tu app (no el que usaste para entrar).');
        } else {
            self::flash(true, 'Identidad confirmada: puedes hacer cambios durante ' . intdiv(Reauth::ttl(), 60) . ' minutos.');
        }
        self::redirect('/equipo');
    }

    /** @param array{name?:string,email?:string} $form */
    private static function index(array $user, array $form, array $errors, int $status): never
    {
        $once = is_array($_SESSION['eq_once'] ?? null) ? $_SESSION['eq_once'] : null;
        unset($_SESSION['eq_once']);
        $agents = array_values(array_filter(Invites::viewers(), static fn($v) => $v['role'] === 'caller'));
        self::page('equipo', $user, ($user['role'] ?? '') === 'admin' ? 'prospectos' : 'equipo', [['Equipo de llamadas', null]], [
            'title' => 'Equipo de llamadas', 'css' => ['config', 'cfg-usuarios', 'equipo'], 'js' => ['config'],
            'agents' => $agents, 'board' => array_column(Callers::board(Clock::time()), null, 'id'), 'once' => $once,
            'form' => $form + ['name' => '', 'email' => ''], 'errors' => $errors, 'locked' => !Reauth::fresh(), 'reauthLeft' => Reauth::remaining(), 'reauthTtl' => Reauth::ttl(),
            'isAdminView' => ($user['role'] ?? '') === 'admin', 'baseUrl' => \Captacion\Services\Url::base(),
        ], $status);
    }
}
