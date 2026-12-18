<?php
/**
 * Apps de llamadas externas (fase BD, 2026-12-18; Carlos: «que el CRM de captación se pueda conectar con cualquier app de llamadas que se utilizan en este
 * rubro»; eligió RingCentral, Aircall, Dialpad, JustCall y OpenPhone, más una conexión genérica).
 *
 * Dos sentidos, sin depender de la API de ningún proveedor:
 *  1) Del CRM a la app (clic para llamar): el botón «Llamar con la app» abre un enlace tel:, callto: o una plantilla propia con {phone}. Las cinco apps
 *     se registran como la app de llamadas del equipo (escritorio o extensión de Chrome) y abren el marcador con el número. Para un agente con el número
 *     enmascarado el enlace NO va en el HTML: lo entrega POST /prospectos/{id}/dial tras las mismas comprobaciones que «Mostrar número» (asignado, horario
 *     del estado, no llamar, topes por hora y día) y queda en Actividad.
 *  2) De la app al CRM (registro): cada app manda sus eventos de llamada a /api/webhooks/calls.php?t=TOKEN. El token es secreto (48 hex), se compara en tiempo
 *     constante y se puede regenerar. El cuerpo se normaliza sin conocer el formato exacto: se buscan teléfonos (se cruzan con los prospectos), id de la
 *     llamada, dirección, duración, correo del agente y hora de inicio. Solo se guarda si el teléfono es de un prospecto, y solo sus 4 últimos dígitos.
 *     No se guardan grabaciones ni transcripciones. Los formatos de cada proveedor son SUPUESTOS a confirmar con un evento real (README §40).
 */

declare(strict_types=1);

namespace Captacion\Services;

use Captacion\Clock;
use Captacion\Db;

final class Dialer
{
    public const PROVIDERS = ['none' => 'Ninguna', 'ringcentral' => 'RingCentral', 'aircall' => 'Aircall', 'dialpad' => 'Dialpad', 'justcall' => 'JustCall', 'openphone' => 'OpenPhone (Quo)', 'generic' => 'Otra app (genérica)'];
    public const LINKS = ['tel' => 'tel: (app predeterminada)', 'callto' => 'callto:', 'template' => 'Plantilla propia'];
    public const MAX_BODY = 65536;
    /** Claves que suelen traer el id de la llamada, por prioridad. */
    private const ID_KEYS = ['telephonysessionid', 'call_id', 'callid', 'call_sid', 'callsid', 'call_uuid', 'uuid', 'sid'];
    private const DURATION_KEYS = ['duration', 'call_duration', 'talk_time', 'talktime', 'billsec', 'conversation_duration', 'duration_seconds'];
    private const START_KEYS = ['started_at', 'startedat', 'date_started', 'start_time', 'starttime', 'createdat', 'created_at', 'answered_at', 'answeredat'];

    /** @return array{provider:string,link:string,template:string,token:string} */
    public static function config(): array
    {
        $c = Settings::get('dialer', []);
        $c = is_array($c) ? $c : [];
        return ['provider' => isset(self::PROVIDERS[$c['provider'] ?? '']) ? (string) $c['provider'] : 'none', 'link' => isset(self::LINKS[$c['link'] ?? '']) ? (string) $c['link'] : 'tel',
            'template' => (string) ($c['template'] ?? ''), 'token' => (string) ($c['token'] ?? '')];
    }

    public static function enabled(): bool
    {
        return self::config()['provider'] !== 'none';
    }

    public static function name(): string
    {
        return self::PROVIDERS[self::config()['provider']] ?? 'la app';
    }

    /** URL que recibe los eventos de la app (con el token). Vacía si no hay token. */
    public static function webhookUrl(): string
    {
        $t = self::config()['token'];
        return $t === '' ? '' : Url::base() . '/api/webhooks/calls.php?t=' . $t;
    }

    /** Plantilla válida: un esquema seguro y {phone} o {digits}. @return ?string motivo si no vale */
    public static function templateProblem(string $t): ?string
    {
        if ($t === '' || mb_strlen($t) > 300) {
            return 'Escribe la plantilla (hasta 300 caracteres).';
        }
        if (!str_contains($t, '{phone}') && !str_contains($t, '{digits}')) {
            return 'La plantilla debe llevar {phone} o {digits} donde va el número.';
        }
        if (preg_match('#^([a-z][a-z0-9+.\-]{1,30}):#i', $t, $m) !== 1 || in_array(strtolower($m[1]), ['javascript', 'data', 'vbscript', 'file', 'blob', 'about'], true)) {
            return 'Empieza por https:// o por el esquema de la app (por ejemplo rcapp:, aircall:, dialpad:).';
        }
        if (strtolower($m[1]) === 'http') {
            return 'Usa https://, no http://.';
        }
        if (preg_match('/[\s"\'<>]/', $t) === 1) {
            return 'La plantilla no puede llevar espacios, comillas ni < >.';
        }
        return null;
    }

    /** Enlace para llamar a un número E.164 con la app configurada. */
    public static function link(string $e164): string
    {
        $c = self::config();
        $d = (string) preg_replace('/\D+/', '', $e164);
        return match ($c['link']) {
            'callto' => 'callto:+' . $d,
            'template' => self::templateProblem($c['template']) === null ? strtr($c['template'], ['{phone}' => rawurlencode('+' . $d), '{digits}' => $d]) : 'tel:+' . $d,
            default => 'tel:+' . $d,
        };
    }

    /** @return array{ok:bool,msg:string,errors:array<string,string>,token?:string} */
    public static function save(array $in, int $userId): array
    {
        $before = self::config();
        $prov = is_string($in['provider'] ?? null) && isset(self::PROVIDERS[$in['provider']]) ? $in['provider'] : 'none';
        $link = is_string($in['link'] ?? null) && isset(self::LINKS[$in['link']]) ? $in['link'] : 'tel';
        $tpl = trim(is_string($in['template'] ?? null) ? $in['template'] : '');
        $err = [];
        if ($link === 'template' && ($p = self::templateProblem($tpl)) !== null) {
            $err['template'] = $p;
        }
        if ($err) {
            return ['ok' => false, 'msg' => 'Revisa los campos marcados.', 'errors' => $err];
        }
        $token = $before['token'];
        $new = false;
        if ($prov !== 'none' && ($token === '' || !empty($in['regen']))) {
            $token = bin2hex(random_bytes(24));
            $new = true;
        }
        $after = ['provider' => $prov, 'link' => $link, 'template' => $link === 'template' ? $tpl : '', 'token' => $token];
        Settings::set('dialer', $after);
        ActivityLog::settingsChange($userId, 'dialer', array_diff_key($before, ['token' => 1]) + ['token' => $before['token'] !== '' ? 'definido' : 'vacío'], array_diff_key($after, ['token' => 1]) + ['token' => $new ? 'nuevo' : ($token !== '' ? 'definido' : 'vacío')]);
        return ['ok' => true, 'msg' => $prov === 'none' ? 'App de llamadas desconectada: el botón deja de mostrarse.' : 'App de llamadas guardada (' . self::PROVIDERS[$prov] . ').' . ($new ? ' Copia la URL nueva en la app: la anterior deja de funcionar.' : ''), 'errors' => []];
    }

    /** Token del webhook correcto (tiempo constante). */
    public static function tokenOk(string $given): bool
    {
        $t = self::config()['token'];
        return $t !== '' && self::enabled() && strlen($given) === strlen($t) && hash_equals($t, $given);
    }

    // --- Normalización del evento ------------------------------------------------------------------------------------------------

    /** @return list<array{0:string,1:string,2:mixed}> [ruta, clave en minúsculas, valor escalar] */
    private static function flatten(mixed $v, string $path = '', int $depth = 0): array
    {
        if ($depth > 8) {
            return [];
        }
        if (!is_array($v)) {
            $k = strtolower((string) preg_replace('/^.*\./', '', $path));
            return [[$path, $k, $v]];
        }
        $out = [];
        foreach ($v as $k => $x) {
            foreach (self::flatten($x, $path === '' ? (string) $k : $path . '.' . $k, $depth + 1) as $r) {
                $out[] = $r;
                if (count($out) > 2000) {
                    return $out;
                }
            }
        }
        return $out;
    }

    private static function when(mixed $v): ?string
    {
        if (is_int($v) || is_float($v) || (is_string($v) && ctype_digit($v))) {
            $n = (int) $v;
            $n = $n > 100000000000 ? intdiv($n, 1000) : $n;   // milisegundos
            return $n > 946684800 && $n < 4102444800 ? gmdate('Y-m-d H:i:s', $n) : null;
        }
        if (is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2}[T ]\d{2}:\d{2}/', $v) === 1) {
            $t = strtotime($v);
            return $t !== false ? gmdate('Y-m-d H:i:s', $t) : null;
        }
        return null;
    }

    /**
     * Saca de cualquier cuerpo JSON lo que importa. @return array{id:?string,phones:list<string>,direction:?string,duration:?int,answered:?bool,email:?string,started:?string}
     */
    public static function normalize(array $body): array
    {
        $flat = self::flatten($body);
        $id = null;
        foreach (self::ID_KEYS as $want) {
            foreach ($flat as [$p, $k, $v]) {
                if ($k === $want && (is_string($v) || is_int($v)) && (string) $v !== '') {
                    $id = (string) $v;
                    break 2;
                }
            }
        }
        if ($id === null) {   // un «id» dentro de data / call / object, o en la raíz
            foreach ($flat as [$p, $k, $v]) {
                if ($k === 'id' && (is_string($v) || is_int($v)) && preg_match('/^(?:id|(?:data|call|object|data\.object|data\.call|body)\.id)$/i', $p) === 1) {
                    $id = (string) $v;
                    break;
                }
            }
        }
        $phones = [];
        $dir = null;
        $dur = null;
        $ans = null;
        $email = null;
        $start = null;
        foreach ($flat as [$p, $k, $v]) {
            if (is_string($v) && $v !== '' && strlen($v) <= 40 && preg_match('/\d{7}/', (string) preg_replace('/\D/', '', $v)) === 1 && preg_match('/^[\d\s().+\-]+$/', $v) === 1) {
                $n = Phone::normalize($v);
                if ($n['ok'] && !$n['intl'] && !in_array($n['e164'], $phones, true)) {
                    $phones[] = (string) $n['e164'];
                }
            }
            if ($dir === null && $k === 'direction' && is_string($v)) {
                $dir = preg_match('/out/i', $v) === 1 ? 'outbound' : (preg_match('/in/i', $v) === 1 ? 'inbound' : null);
            }
            if ($dur === null && in_array($k, self::DURATION_KEYS, true) && is_numeric($v)) {
                $n = (int) round((float) $v);
                $dur = $n > 86400 ? intdiv($n, 1000) : max(0, $n);   // algunas apps la dan en milisegundos
            }
            if (in_array($k, ['answered', 'was_answered', 'is_answered'], true) && is_bool($v)) {
                $ans = $v;
            }
            if ($ans === null && in_array($k, ['answered_at', 'answeredat'], true) && $v !== null && $v !== '' && $v !== 0) {
                $ans = true;
            }
            if ($email === null && is_string($v) && strlen($v) <= 190 && filter_var($v, FILTER_VALIDATE_EMAIL) !== false) {
                $email = strtolower($v);
            }
            if ($start === null && in_array($k, self::START_KEYS, true)) {
                $start = self::when($v);
            }
        }
        if ($ans === null && $dur !== null) {
            $ans = $dur > 0;
        }
        return ['id' => $id !== null ? mb_substr($id, 0, 120) : null, 'phones' => array_slice($phones, 0, 6), 'direction' => $dir, 'duration' => $dur, 'answered' => $ans, 'email' => $email, 'started' => $start];
    }

    /**
     * Registra un evento ya autenticado. Idempotente por (app, id de llamada): eventos posteriores de la misma llamada completan los datos.
     * @return array{ok:bool,matched:bool,id?:int,reason?:string}
     */
    public static function ingest(array $body, string $raw): array
    {
        $prov = self::config()['provider'];
        $n = self::normalize($body);
        if (!$n['phones']) {
            return ['ok' => true, 'matched' => false, 'reason' => 'sin teléfono'];
        }
        $ph = implode(',', array_fill(0, count($n['phones']), '?'));
        $p = Db::one("SELECT id, phone, assigned_to FROM prospects_fmcsa WHERE deleted_at IS NULL AND phone IN ($ph) ORDER BY assigned_to IS NULL, id DESC LIMIT 1", $n['phones']);
        if ($p === null) {
            return ['ok' => true, 'matched' => false, 'reason' => 'el teléfono no es de un prospecto'];
        }
        $uid = null;
        if ($n['email'] !== null) {
            $u = Db::one("SELECT id FROM users WHERE email = ? AND is_active = 1 AND deleted_at IS NULL AND role IN ('admin', 'supervisor', 'caller')", [$n['email']]);
            $uid = $u !== null ? (int) $u['id'] : null;
        }
        $ext = $n['id'] ?? ('h:' . substr(hash('sha256', $raw), 0, 40));
        $row = [$prov, $ext, (int) $p['id'], $uid, $n['direction'], substr((string) $p['phone'], -4), $n['duration'], $n['answered'] === null ? null : ($n['answered'] ? 1 : 0), $n['started'], Clock::now()];
        $st = Db::run('INSERT INTO dialer_calls (provider, external_id, prospect_id, user_id, direction, phone_last4, duration, answered, started_at, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE user_id = COALESCE(VALUES(user_id), user_id), direction = COALESCE(VALUES(direction), direction),
              duration = GREATEST(COALESCE(VALUES(duration), 0), COALESCE(duration, 0)), answered = GREATEST(COALESCE(VALUES(answered), 0), COALESCE(answered, 0)),
              started_at = COALESCE(started_at, VALUES(started_at))', $row);
        $id = (int) Db::value('SELECT id FROM dialer_calls WHERE provider = ? AND external_id = ?', [$prov, $ext]);
        if ($st->rowCount() === 1) {   // llamada nueva (en un UPDATE MariaDB cuenta 2 o 0)
            ActivityLog::record('dialer_call', $uid, 'prospect', (int) $p['id'], ['app' => self::PROVIDERS[$prov] ?? $prov, 'direccion' => $n['direction'], 'termina_en' => substr((string) $p['phone'], -4)]);
        }
        return ['ok' => true, 'matched' => true, 'id' => $id];
    }

    // --- Lectura para el panel -----------------------------------------------------------------------------------------------------

    /** Última llamada de la app por prospecto y cuántas lleva. @return array<int,array{n:int,created_at:string,duration:?int,answered:?int,provider:string}> */
    public static function lastFor(array $ids): array
    {
        $ids = array_values(array_filter(array_map('intval', $ids)));
        if (!$ids) {
            return [];
        }
        try {
            $out = [];
            foreach (Db::all('SELECT prospect_id, provider, duration, answered, COALESCE(started_at, created_at) AS created_at FROM dialer_calls WHERE prospect_id IN (' . implode(',', $ids) . ') ORDER BY id') as $r) {
                $pid = (int) $r['prospect_id'];
                $out[$pid] = $r + ['n' => ($out[$pid]['n'] ?? 0) + 1];
            }
            return $out;
        } catch (\Throwable) {
            return [];
        }
    }

    /** Últimas llamadas recibidas (Configuración). @return list<array> */
    public static function recent(int $limit = 10): array
    {
        try {
            return Db::all('SELECT d.provider, d.direction, d.duration, d.answered, d.phone_last4, d.created_at, u.name AS agent FROM dialer_calls d LEFT JOIN users u ON u.id = d.user_id ORDER BY d.id DESC LIMIT ' . max(1, min(50, $limit)));
        } catch (\Throwable) {
            return [];
        }
    }

    /** Llamadas por app de hoy (día de Nueva York) de un usuario, o de todos con null. */
    public static function todayCount(int $now, ?int $userId = null): int
    {
        $start = Prospects::etToUtc(Prospects::etDay($now)) ?? Clock::at($now - 86400);
        return (int) Db::value('SELECT COUNT(*) FROM dialer_calls WHERE created_at >= ?' . ($userId !== null ? ' AND user_id = ' . (int) $userId : ''), [$start]);
    }
}
