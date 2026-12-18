<?php
/** Utilidades de respuesta compartidas por los controladores: sesion, CSRF, mensajes flash, paginas con el shell del panel y JSON. */

declare(strict_types=1);

namespace Captacion\Controllers;

use Captacion\Clock;
use Captacion\Db;
use Captacion\Middleware\SecurityHeaders;
use Captacion\Models\User;
use Captacion\Services\ActivityLog;
use Captacion\Services\Callers;
use Captacion\Services\Commands;
use Captacion\Services\LeadQuery;
use Captacion\Services\Notifications;
use Captacion\Services\Prefs;
use Captacion\Services\SavedViews;
use Captacion\Services\Prospects;
use Captacion\Services\Referrals;
use Captacion\Services\Session;
use Captacion\Services\Tasks;
use Captacion\View;

abstract class Responder
{
    protected static function redirect(string $path, int $status = 303): never
    {
        SecurityHeaders::send();
        header('Location: ' . $path, true, $status);
        exit;
    }

    protected static function html(string $view, array $vars = [], int $status = 200): never
    {
        http_response_code($status);
        SecurityHeaders::send();
        header('Content-Type: text/html; charset=utf-8');
        echo View::render($view, $vars);
        exit;
    }

    /**
     * Usuario autenticado (2FA completo) o redireccion a /login.
     * AUTORIZACION POR ROL, DENEGADA POR DEFECTO: una cuenta `viewer` (el lector de NorthStar) solo entra donde el controlador lo declara con $viewerOk = true
     * (/resultados e /informes). En cualquier otra ruta recibe 403 sin ningun dato. Un controlador nuevo que llame a user() sin mas queda cerrado para el lector.
     * Fase BC: lo mismo para `caller` (agente de llamadas en frío) con $callerOk: solo /prospectos (sus prospectos asignados) y las llamadas por Vonage.
     * Fase BD: y para `supervisor` (el jefe de los agentes) con $supOk: /prospectos (todos), asignar, agentes y /guiones; nada de configuración, leads ni exportar.
     * Para el agente además: fuera de su horario de acceso la sesión se cierra, y Prospects::scope() limita TODAS las consultas de prospectos a los suyos.
     */
    protected static function user(bool $viewerOk = false, bool $callerOk = false, bool $supOk = false): array
    {
        Session::start();
        $uid = Session::userId();
        $user = $uid !== null ? User::find($uid) : null;
        if ($user === null || (int) $user['is_active'] !== 1 || $user['totp_confirmed_at'] === null) {
            if ($uid !== null) {
                Session::destroy();   // la cuenta ya no existe, se desactivo o se reinicio su 2FA: fuera
            }
            self::redirect('/login');
        }
        if (($user['role'] ?? '') === 'viewer' && !$viewerOk) {
            self::errorPage('Sin permiso', 'Sin permiso', 'Tu cuenta solo puede ver los resultados y los informes.', 403);
        }
        if (($user['role'] ?? '') === 'supervisor' && !$supOk) {
            if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) === 'GET' && (parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH) ?: '/') === '/') {
                self::redirect('/prospectos');
            }
            self::errorPage('Sin permiso', 'Sin permiso', 'Tu cuenta de supervisor trabaja en Prospectos y Guiones.', 403);
        }
        if (($user['role'] ?? '') === 'caller') {
            self::callerGate($user, false);
            if (!$callerOk) {
                if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) === 'GET' && (parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH) ?: '/') === '/') {
                    self::redirect('/prospectos');   // el inicio de un agente es su lista de llamadas
                }
                self::errorPage('Sin permiso', 'Sin permiso', 'Tu cuenta de agente solo puede trabajar los prospectos que tienes asignados.', 403);
            }
        }
        LeadQuery::forUser((int) $user['id']);   // AM: «Mis leads» (rs=me) necesita saber quién mira
        return $user;
    }

    /**
     * Fase BC: comprobaciones de un agente en CADA petición: horario de acceso (si está activado, fuera de él se cierra la sesión) y alcance de los prospectos.
     * Se registra en la actividad el primer intento fuera de horario de cada sesión.
     */
    private static function callerGate(array $user, bool $json): void
    {
        if (!Callers::withinHours(Clock::time())) {
            ActivityLog::record('caller_out_of_hours', (int) $user['id'], 'user', (int) $user['id']);
            Session::destroy();
            if ($json) {
                self::json(['ok' => false, 'error' => 'out_of_hours'], 401);
            }
            Session::start();
            $_SESSION['notice'] = Callers::hoursMessage();
            self::redirect('/login');
        }
        Prospects::scope((int) $user['id']);
    }

    /** Igual que user() pero para endpoints JSON: 401 en vez de redirigir y 403 para el lector. */
    protected static function userJson(bool $viewerOk = false, bool $callerOk = false, bool $supOk = false): array
    {
        Session::start();
        $uid = Session::userId();
        $user = $uid !== null ? User::find($uid) : null;
        if ($user === null || (int) $user['is_active'] !== 1 || $user['totp_confirmed_at'] === null) {
            self::json(['ok' => false, 'error' => 'unauthenticated'], 401);
        }
        if (($user['role'] ?? '') === 'viewer' && !$viewerOk) {
            self::json(['ok' => false, 'error' => 'forbidden'], 403);
        }
        if (($user['role'] ?? '') === 'supervisor' && !$supOk) {
            self::json(['ok' => false, 'error' => 'forbidden'], 403);
        }
        if (($user['role'] ?? '') === 'caller') {
            self::callerGate($user, true);
            if (!$callerOk) {
                self::json(['ok' => false, 'error' => 'forbidden'], 403);
            }
        }
        LeadQuery::forUser((int) $user['id']);
        return $user;
    }

    /** Exige POST con token CSRF valido (campo _csrf). Si falla, avisa y vuelve a $back. */
    protected static function requirePost(string $back): void
    {
        if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) !== 'POST') {
            self::redirect($back);
        }
        if (!Session::checkCsrf($_POST['_csrf'] ?? null)) {
            self::flash(false, 'El formulario caducó. Inténtalo de nuevo.');
            self::redirect($back);
        }
    }

    /** $undo: token de Services\Undo; el aviso muestra «Deshacer» (formulario que funciona sin JS; con JS pasa a ser un aviso de 6 s). */
    protected static function flash(bool $ok, string $msg, ?string $undo = null): void
    {
        $_SESSION['flash'] = ['ok' => $ok, 'msg' => $msg] + ($undo !== null ? ['undo' => $undo] : []);
    }

    protected static function takeFlash(): ?array
    {
        $f = $_SESSION['flash'] ?? null;
        unset($_SESSION['flash']);
        if (!empty($_SESSION['notice']) && $f === null) {
            $f = ['ok' => true, 'msg' => (string) $_SESSION['notice']];
        }
        unset($_SESSION['notice']);
        return is_array($f) ? $f : null;
    }

    /**
     * Pagina del panel: añade el shell (barra lateral, barra superior, campana, usuario) a las variables de la vista.
     * @param list<array{0:string,1:?string}> $crumbs [[texto, url|null], ...]
     */
    protected static function page(string $view, array $user, string $active, array $crumbs, array $vars = [], int $status = 200): never
    {
        $caller = ($user['role'] ?? '') === 'caller';
        $sup = ($user['role'] ?? '') === 'supervisor';
        $viewer = ($user['role'] ?? '') === 'viewer' || $caller || $sup;   // fases BC y BD: agente y supervisor tampoco ven campana, buscador, vistas ni contadores de leads
        $uid = (int) $user['id'];
        $views = $viewer ? [] : SavedViews::sidebar($uid);
        // El lector de NorthStar no ve campana, atajos de leads, buscador ni contadores: nada que se parezca a un lead.
        $notes = $viewer ? [] : Notifications::all((int) $user['id']);
        $hot = $viewer ? 0 : (int) Db::value("SELECT COUNT(*) FROM leads WHERE deleted_at IS NULL AND temperature = 'hot' AND first_contact_at IS NULL AND stage = 'new'");
        self::html($view, $vars + [
            'shell' => true, 'user' => $user, 'csrf' => Session::csrf(), 'active' => $active, 'crumbs' => $crumbs, 'bell' => $notes,
            'unread' => Notifications::unread($notes), 'hotBadge' => $hot, 'overdueBadge' => $viewer ? 0 : Tasks::overdueCount(), 'isAdmin' => ($user['role'] ?? '') === 'admin', 'isViewer' => $viewer && !$caller && !$sup, 'isCaller' => $caller, 'isSupervisor' => $sup, 'isRestricted' => $viewer, 'followBadge' => ($user['role'] ?? '') === 'admin' ? Prospects::followupsDue(Clock::time())['n'] : 0, 'bonusBadge' => ($user['role'] ?? '') === 'admin' ? Referrals::pendingApproval() : 0, 'refOn' => Referrals::enabled(), 'flash' => self::takeFlash(),
            'sysOk' => !array_filter($notes, static fn($n) => in_array($n['kind'], ['bad', 'warn'], true)),
            'prefs' => Prefs::all($uid), 'navViews' => $views, 'cmds' => $viewer ? [] : Commands::forUser($user, array_map(static fn($v) => $v + ['href' => SavedViews::href($v)], [...SavedViews::system(), ...SavedViews::mine($uid)])),
        ], $status);
    }

    /**
     * Fase AM: pagina de error. Con sesion valida se dibuja DENTRO del shell (menu, migas, tema) y «Volver» lleva al inicio de su rol (el lector, a /resultados);
     * sin sesion, o si algo falla al armar el shell (base caida en un 500), cae a la tarjeta simple.
     */
    public static function errorPage(string $title, string $heading, string $text, int $status): never
    {
        $user = null;
        try {
            Session::start();
            $uid = Session::userId();
            $u = $uid !== null ? User::find($uid) : null;
            if ($u !== null && (int) $u['is_active'] === 1 && $u['totp_confirmed_at'] !== null) {
                $user = $u;
            }
            if ($user !== null) {
                $viewer = ($user['role'] ?? '') === 'viewer';
                $caller = in_array($user['role'] ?? '', ['caller', 'supervisor'], true);
                self::page('message_shell', $user, '', [[$heading, null]], ['title' => $title, 'heading' => $heading, 'text' => $text, 'backHref' => $viewer ? '/resultados' : ($caller ? '/prospectos' : '/'), 'backText' => $viewer ? 'Volver a resultados' : ($caller ? 'Volver a mis llamadas' : 'Volver al panel')], $status);
            }
        } catch (\Throwable) {
            // sin shell: tarjeta simple
        }
        self::html('message', ['title' => $title, 'heading' => $heading, 'text' => $text], $status);
    }

    /** Solo administradores: el resto ve una pagina 403 (los viewers no ven ni la barra lateral de administracion). */
    protected static function requireAdmin(array $user): void
    {
        if (($user['role'] ?? '') !== 'admin') {
            self::errorPage('Sin permiso', 'Sin permiso', 'Esta sección es solo para administradores.', 403);
        }
    }

    /** Las cuentas de solo lectura (viewer) no escriben: en paginas se avisa y se vuelve a $back. */
    protected static function requireWriter(array $user, string $back): void
    {
        if (($user['role'] ?? '') === 'viewer') {
            self::flash(false, 'Tu cuenta es de solo lectura.');
            self::redirect($back);
        }
    }

    /**
     * Endpoint JSON con escritura: POST, sesion, CSRF en X-CSRF-Token y cuerpo JSON de hasta 4 KB (o $max).
     * @return array{0:array,1:array} [usuario, cuerpo]
     */
    protected static function jsonPost(int $max = 4096, bool $viewerOk = false, bool $callerOk = false, bool $supOk = false): array
    {
        if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) !== 'POST') {
            self::json(['ok' => false, 'error' => 'method'], 405, ['Allow: POST']);
        }
        $user = self::userJson($viewerOk, $callerOk, $supOk);
        if (!Session::checkCsrf($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null)) {
            self::json(['ok' => false, 'error' => 'csrf'], 403);
        }
        $raw = (string) file_get_contents('php://input', false, null, 0, $max + 1);
        if (strlen($raw) > $max) {
            self::json(['ok' => false, 'error' => 'too_large'], 413);
        }
        $body = $raw === '' ? [] : json_decode($raw, true);
        if (!is_array($body)) {
            self::json(['ok' => false, 'error' => 'invalid'], 400);
        }
        return [$user, $body];
    }

    protected static function notFound(): never
    {
        self::errorPage('No encontrado', 'No encontrado', 'Esta página no existe.', 404);
    }

    protected static function ip(): string
    {
        return \Captacion\Services\ClientIp::get();
    }

    protected static function json(array $body, int $status = 200, array $headers = []): never
    {
        http_response_code($status);
        SecurityHeaders::send(false);
        header('Content-Type: application/json; charset=utf-8');
        foreach ($headers as $h) {
            header($h);
        }
        echo json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    /** Descarga de una exportación de Export::file (Excel, CSV o JSON). @param array{name:string,mime:string,body:string} $file */
    protected static function sendExport(array $file): never
    {
        self::download($file['name'], $file['mime'], $file['body']);
    }

    /** Descarga de un archivo generado (CSV). */
    protected static function download(string $filename, string $mime, string $body): never
    {
        http_response_code(200);
        SecurityHeaders::send(false);
        header('Content-Type: ' . $mime);
        header('Content-Disposition: attachment; filename="' . preg_replace('/[^A-Za-z0-9._-]/', '_', $filename) . '"');
        header('Content-Length: ' . strlen($body));
        echo $body;
        exit;
    }
}
