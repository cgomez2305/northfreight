<?php
/**
 * Agentes de llamadas en frío (rol `caller`, fase BC, 2026-12-18; Carlos: «que el que llama no pueda usar la data como infiltrado y todo se centralice en el CRM»).
 *
 * Qué puede hacer un agente (todo lo demás es 403, ver Responder::user):
 *  - Ver y trabajar SOLO los prospectos que un administrador le asignó (Prospects::scope): lista, Modo llamada, registrar el resultado, notas,
 *    rellamadas, «Interesado» (el lead pasa al equipo; el agente no lo ve después) y llamar por Vonage desde el navegador.
 *  - Nada de leads, tareas, reportes, configuración, actividad, campañas, exportaciones, importaciones, buscador global ni campana.
 *
 * Protección de los datos:
 *  - Teléfono enmascarado (+1 (469) •••-••34). Con Vonage el agente llama sin ver el número (lo marca el servidor). Sin Vonage, «Mostrar número»
 *    lo enseña durante 10 minutos, solo en horario de llamada del estado del prospecto, con tope por hora y por día; cada revelado queda en la actividad.
 *    Al llegar al tope se bloquea y los administradores ven un aviso en la campana.
 *  - El correo del prospecto nunca se muestra al agente (no envía correos).
 *  - Horario de acceso opcional (hora ET): fuera de él no entra, y si estaba dentro su sesión se cierra.
 *  - Al desactivar a un agente sus prospectos abiertos vuelven a la bolsa.
 *  Ajustes en Configuración > Usuarios (clave `callers`).
 */

declare(strict_types=1);

namespace Captacion\Services;

use Captacion\Clock;
use Captacion\Db;

final class Callers
{
    public const DEFAULTS = ['mask' => true, 'reveal_hour' => 20, 'reveal_day' => 100, 'hours_on' => false, 'from' => 8, 'to' => 20, 'days' => 'mon_sat'];
    public const DAYS = ['all' => 'Todos los días', 'mon_sat' => 'Lunes a sábado', 'weekdays' => 'Lunes a viernes'];
    /** Minutos que un número revelado sigue visible. */
    public const REVEAL_TTL = 600;
    /** Prospectos cerrados: al liberar a un agente no se tocan (su historial se conserva). */
    private const CLOSED = ['converted', 'dnc'];

    /** @return array{mask:bool,reveal_hour:int,reveal_day:int,hours_on:bool,from:int,to:int,days:string} */
    public static function config(): array
    {
        $v = Settings::get('callers', []);
        $v = is_array($v) ? $v : [];
        return [
            'mask' => (bool) ($v['mask'] ?? self::DEFAULTS['mask']),
            'reveal_hour' => max(0, min(200, (int) ($v['reveal_hour'] ?? self::DEFAULTS['reveal_hour']))),
            'reveal_day' => max(0, min(1000, (int) ($v['reveal_day'] ?? self::DEFAULTS['reveal_day']))),
            'hours_on' => (bool) ($v['hours_on'] ?? self::DEFAULTS['hours_on']),
            'from' => max(0, min(23, (int) ($v['from'] ?? self::DEFAULTS['from']))),
            'to' => max(1, min(24, (int) ($v['to'] ?? self::DEFAULTS['to']))),
            'days' => isset(self::DAYS[$v['days'] ?? '']) ? (string) $v['days'] : self::DEFAULTS['days'],
        ];
    }

    /** @return array{ok:bool,errors:array<string,string>,clean:array} */
    public static function normalize(array $in): array
    {
        $err = [];
        $int = static function (string $k, int $min, int $max) use ($in, &$err): int {
            $raw = is_scalar($in[$k] ?? null) ? trim((string) $in[$k]) : '';
            if (preg_match('/^\d{1,4}$/', $raw) !== 1 || (int) $raw < $min || (int) $raw > $max) {
                $err[$k] = "Escribe un número de $min a $max.";
                return $min;
            }
            return (int) $raw;
        };
        $c = [
            'mask' => ($in['mask'] ?? '') === '1',
            'reveal_hour' => $int('reveal_hour', 0, 200),
            'reveal_day' => $int('reveal_day', 0, 1000),
            'hours_on' => ($in['hours_on'] ?? '') === '1',
            'from' => $int('from', 0, 23),
            'to' => $int('to', 1, 24),
            'days' => is_string($in['days'] ?? null) && isset(self::DAYS[$in['days']]) ? $in['days'] : self::DEFAULTS['days'],
        ];
        if (!isset($err['reveal_hour'], $err['reveal_day']) && $c['reveal_day'] < $c['reveal_hour']) {
            $err['reveal_day'] = 'El tope diario no puede ser menor que el de una hora.';
        }
        if (!isset($err['from'], $err['to']) && $c['to'] <= $c['from']) {
            $err['to'] = 'La hora de cierre debe ser posterior a la de apertura.';
        }
        return ['ok' => !$err, 'errors' => $err, 'clean' => $c];
    }

    public static function save(array $in, int $adminId): array
    {
        $v = self::normalize($in);
        if (!$v['ok']) {
            return $v + ['msg' => 'Revisa los campos marcados.'];
        }
        $before = self::config();
        Settings::set('callers', $v['clean']);
        ActivityLog::record('callers_config', $adminId, 'settings', 'callers', ['antes' => $before, 'despues' => $v['clean']]);
        return $v + ['msg' => 'Protección de los agentes guardada.'];
    }

    // --- Horario de acceso -----------------------------------------------------------------------------------------------

    public static function withinHours(int $now): bool
    {
        $c = self::config();
        if (!$c['hours_on']) {
            return true;
        }
        $d = (new \DateTimeImmutable('@' . $now))->setTimezone(new \DateTimeZone('America/New_York'));
        $dow = (int) $d->format('N');
        if (($c['days'] === 'weekdays' && $dow > 5) || ($c['days'] === 'mon_sat' && $dow === 7)) {
            return false;
        }
        $h = (int) $d->format('G');
        return $h >= $c['from'] && $h < $c['to'];
    }

    public static function hoursMessage(): string
    {
        $c = self::config();
        return 'Tu cuenta de agente solo puede entrar ' . mb_strtolower(self::DAYS[$c['days']]) . ' de ' . self::hour($c['from']) . ' a ' . self::hour($c['to']) . ' (hora ET).';
    }

    private static function hour(int $h): string
    {
        $h = $h % 24;
        return ($h % 12 === 0 ? 12 : $h % 12) . ' ' . ($h < 12 ? 'a. m.' : 'p. m.');
    }

    // --- Agentes ---------------------------------------------------------------------------------------------------------

    /** Agentes activos y con 2FA (los que pueden recibir prospectos). @return array<int,string> id => nombre */
    public static function active(): array
    {
        $out = [];
        foreach (Db::all("SELECT id, name FROM users WHERE role = 'caller' AND is_active = 1 AND deleted_at IS NULL ORDER BY name, id") as $u) {
            $out[(int) $u['id']] = (string) $u['name'];
        }
        return $out;
    }

    /**
     * Resumen por agente para Configuración y Prospectos: asignados abiertos, llamadas, conversaciones e interesados de hoy (día ET) y números revelados hoy.
     * @return list<array{id:int,name:string,open:int,calls:int,spoke:int,interested:int,reveals:int}>
     */
    public static function board(int $now): array
    {
        $start = Prospects::etToUtc(Prospects::etDay($now)) ?? Clock::at($now - 86400);
        $rows = [];
        foreach (Db::all("SELECT id, name FROM users WHERE role = 'caller' AND deleted_at IS NULL AND is_active = 1 ORDER BY name, id") as $u) {
            $rows[(int) $u['id']] = ['id' => (int) $u['id'], 'name' => (string) $u['name'], 'open' => 0, 'calls' => 0, 'spoke' => 0, 'interested' => 0, 'reveals' => 0];
        }
        if (!$rows) {
            return [];
        }
        $in = implode(',', array_keys($rows));
        foreach (Db::all("SELECT assigned_to AS u, COUNT(*) AS n FROM prospects_fmcsa WHERE deleted_at IS NULL AND assigned_to IN ($in) AND status NOT IN ('converted', 'dnc') AND converted_lead_id IS NULL GROUP BY assigned_to") as $r) {
            $rows[(int) $r['u']]['open'] = (int) $r['n'];
        }
        foreach (Db::all("SELECT user_id AS u, result, COUNT(*) AS n FROM prospect_calls WHERE created_at >= ? AND user_id IN ($in) GROUP BY user_id, result", [$start]) as $r) {
            $k = (int) $r['u'];
            if (isset(Prospects::RESULTS[$r['result']])) {
                $rows[$k]['calls'] += (int) $r['n'];
            }
            if (in_array($r['result'], Prospects::SPOKE, true)) {
                $rows[$k]['spoke'] += (int) $r['n'];
            }
            if (in_array($r['result'], ['interested', 'converted'], true)) {
                $rows[$k]['interested'] += (int) $r['n'];
            }
        }
        foreach (Db::all("SELECT user_id AS u, COUNT(*) AS n FROM activity_log WHERE action = 'prospect_phone_reveal' AND created_at >= ? AND user_id IN ($in) GROUP BY user_id", [$start]) as $r) {
            $rows[(int) $r['u']]['reveals'] = (int) $r['n'];
        }
        return array_values($rows);
    }

    /** Devuelve a la bolsa los prospectos abiertos de un agente (al desactivarlo o a mano). @return int cuántos */
    public static function release(int $callerId, int $adminId, string $why = 'release'): int
    {
        $n = Db::run(
            "UPDATE prospects_fmcsa SET assigned_to = NULL, assigned_at = NULL WHERE assigned_to = ? AND deleted_at IS NULL AND status NOT IN ('converted', 'dnc') AND converted_lead_id IS NULL",
            [$callerId]
        )->rowCount();
        if ($n > 0) {
            ActivityLog::record('prospects_release', $adminId, 'user', $callerId, ['prospectos' => $n, 'motivo' => $why]);
        }
        return $n;
    }

    // --- Teléfono: enmascarado y revelado -------------------------------------------------------------------------------

    /** «+1 (469) •••-••34»: el agente reconoce el código de área (hora local) pero no puede copiar el número. */
    public static function maskPhone(?string $phone): string
    {
        $d = preg_replace('/\D/', '', (string) $phone) ?? '';
        if (strlen($d) === 11 && $d[0] === '1') {
            $d = substr($d, 1);
        }
        if (strlen($d) !== 10) {
            return $d === '' ? '' : '•••';
        }
        return '+1 (' . substr($d, 0, 3) . ') •••-••' . substr($d, 8, 2);
    }

    /** ¿Ve este usuario los teléfonos completos sin pedirlos? Administradores siempre; agentes solo si el enmascarado está apagado. */
    public static function seesPhones(array $user): bool
    {
        return ($user['role'] ?? '') !== 'caller' || !self::config()['mask'];
    }

    /** Números revelados en esta sesión y aún vigentes: prospect_id => true. @return array<int,true> */
    public static function revealed(int $now): array
    {
        $out = [];
        foreach (is_array($_SESSION['reveal'] ?? null) ? $_SESSION['reveal'] : [] as $id => $until) {
            if ((int) $until > $now) {
                $out[(int) $id] = true;
            }
        }
        return $out;
    }

    /**
     * «Mostrar número»: solo un agente, solo su prospecto asignado, con teléfono, sin «no llamar», en horario de llamada del estado y dentro de los topes.
     * Con Vonage configurado no hace falta (la llamada la marca el servidor) y no se ofrece. @return array{ok:bool,msg:string}
     */
    public static function reveal(array $user, int $prospectId, int $now): array
    {
        $uid = (int) $user['id'];
        if (($user['role'] ?? '') !== 'caller') {
            return ['ok' => false, 'msg' => 'Solo para agentes.'];
        }
        if (Vonage::configured()) {
            return ['ok' => false, 'msg' => 'Llama con el botón «Llamar con Vonage»: el número no hace falta.'];
        }
        $p = Db::one('SELECT id, phone, state, do_not_call, status, assigned_to FROM prospects_fmcsa WHERE id = ? AND deleted_at IS NULL', [$prospectId]);
        if ($p === null || (int) $p['assigned_to'] !== $uid) {
            ActivityLog::record('prospect_reveal_denied', $uid, 'prospect', $prospectId, ['motivo' => 'no asignado']);
            return ['ok' => false, 'msg' => 'Ese prospecto no está en tu lista.'];
        }
        if ((int) $p['do_not_call'] === 1 || in_array($p['status'], self::CLOSED, true) || $p['phone'] === null || $p['phone'] === '') {
            return ['ok' => false, 'msg' => 'Este prospecto no se puede llamar.'];
        }
        $tz = UsTimeZones::check($p['state'], $now);
        if (!$tz['allowed']) {
            return ['ok' => false, 'msg' => $tz['reason'] !== '' ? $tz['reason'] : 'Fuera del horario de llamada.'];
        }
        if (isset(self::revealed($now)[$prospectId])) {
            return ['ok' => true, 'msg' => 'El número ya está visible.'];
        }
        $q = self::quota($uid, $now);
        if ($q !== null) {
            return ['ok' => false, 'msg' => $q];
        }
        $_SESSION['reveal'] = array_filter(is_array($_SESSION['reveal'] ?? null) ? $_SESSION['reveal'] : [], static fn($t) => (int) $t > $now) + [$prospectId => $now + self::REVEAL_TTL];
        ActivityLog::record('prospect_phone_reveal', $uid, 'prospect', $prospectId);
        return ['ok' => true, 'msg' => 'Número visible durante 10 minutos.'];
    }

    /**
     * Topes de números por agente: «Mostrar número» y «Llamar con la app» (fase BD) cuentan juntos, porque los dos le entregan el número.
     * @return ?string motivo si ya llegó al tope (y avisa al administrador una vez por hora)
     */
    private static function quota(int $uid, int $now): ?string
    {
        $c = self::config();
        $acts = "action IN ('prospect_phone_reveal', 'prospect_dial')";
        $hour = (int) Db::value("SELECT COUNT(*) FROM activity_log WHERE $acts AND user_id = ? AND created_at >= ?", [$uid, Clock::at($now - 3600)]);
        $day = (int) Db::value("SELECT COUNT(*) FROM activity_log WHERE $acts AND user_id = ? AND created_at >= ?", [$uid, Prospects::etToUtc(Prospects::etDay($now)) ?? Clock::at($now - 86400)]);
        if ($hour < $c['reveal_hour'] && $day < $c['reveal_day']) {
            return null;
        }
        $why = $day >= $c['reveal_day'] ? 'día' : 'hora';
        if ((int) Db::value("SELECT COUNT(*) FROM activity_log WHERE action = 'caller_reveal_limit' AND user_id = ? AND created_at >= ?", [$uid, Clock::at($now - 3600)]) === 0) {
            ActivityLog::record('caller_reveal_limit', $uid, 'user', $uid, ['tope' => $why, 'hora' => $hour, 'dia' => $day]);
        }
        return 'Llegaste al tope de números por ' . $why . '. Avisamos al administrador; si lo necesitas, pídele que lo amplíe.';
    }

    /**
     * Fase BD, «Llamar con la app»: entrega el enlace de la app de llamadas (Services\Dialer) para un prospecto. Mismas reglas que «Mostrar número» para un
     * agente (asignado, se puede llamar, horario del estado, topes); administrador y supervisor, solo «se puede llamar» y horario. Queda en Actividad.
     * @return array{ok:bool,msg:string,url?:string}
     */
    public static function dial(array $user, int $prospectId, int $now): array
    {
        $uid = (int) $user['id'];
        if (!Dialer::enabled()) {
            return ['ok' => false, 'msg' => 'No hay una app de llamadas conectada (Configuración > Prospectos).'];
        }
        $p = Db::one('SELECT id, phone, state, do_not_call, status, assigned_to FROM prospects_fmcsa WHERE id = ? AND deleted_at IS NULL', [$prospectId]);
        $caller = ($user['role'] ?? '') === 'caller';
        if ($p === null || ($caller && (int) $p['assigned_to'] !== $uid)) {
            ActivityLog::record('prospect_reveal_denied', $uid, 'prospect', $prospectId, ['motivo' => 'no asignado', 'via' => 'app']);
            return ['ok' => false, 'msg' => 'Ese prospecto no está en tu lista.'];
        }
        if ((int) $p['do_not_call'] === 1 || in_array($p['status'], self::CLOSED, true) || $p['phone'] === null || $p['phone'] === '') {
            return ['ok' => false, 'msg' => 'Este prospecto no se puede llamar.'];
        }
        $tz = UsTimeZones::check($p['state'], $now);
        if (!$tz['allowed']) {
            return ['ok' => false, 'msg' => $tz['reason'] !== '' ? $tz['reason'] : 'Fuera del horario de llamada.'];
        }
        if ($caller && self::config()['mask'] && !isset(self::revealed($now)[$prospectId])) {
            $q = self::quota($uid, $now);
            if ($q !== null) {
                return ['ok' => false, 'msg' => $q];
            }
        }
        ActivityLog::record('prospect_dial', $uid, 'prospect', $prospectId, ['app' => Dialer::name()]);
        return ['ok' => true, 'msg' => 'Abriendo ' . Dialer::name() . '…', 'url' => Dialer::link((string) $p['phone'])];
    }

    /** Avisos de la campana para administradores: agentes que llegaron al tope de números revelados en las últimas 24 h. @return list<array{id:int,name:string,at:string}> */
    public static function limitAlerts(int $now): array
    {
        return array_map(static fn($r) => ['id' => (int) $r['user_id'], 'name' => (string) ($r['name'] ?? 'Agente'), 'at' => (string) $r['at']], Db::all(
            "SELECT a.user_id, u.name, MAX(a.created_at) AS at FROM activity_log a LEFT JOIN users u ON u.id = a.user_id WHERE a.action = 'caller_reveal_limit' AND a.created_at >= ? GROUP BY a.user_id, u.name",
            [Clock::at($now - 86400)]
        ));
    }
}
