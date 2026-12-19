<?php
/**
 * /prospectos (administradores y, desde la fase BC, agentes de llamadas, que solo ven y trabajan sus prospectos asignados): lista de llamadas de hoy con autoridades nuevas de FMCSA, resultado con un clic, conversion a lead, reabrir y exportar CSV.
 * Las llamadas son manuales. Cada accion: sesion + rol admin en el servidor + CSRF + validacion + activity_log. Ningun dato personal viaja en la URL (solo ids y filtros).
 */

declare(strict_types=1);

namespace Captacion\Controllers;

use Captacion\Clock;
use Captacion\Ui;
use Captacion\Services\Export;
use Captacion\Services\ActivityLog;
use Captacion\Services\Csv;
use Captacion\Services\ProspectConfig;
use Captacion\Services\ProspectAutoMail;
use Captacion\Services\ProspectImport;
use Captacion\Services\ProspectLists;
use Captacion\Services\ProspectScript;
use Captacion\Services\ProspectScripts;
use Captacion\Services\ProspectSources;
use Captacion\Services\Prospects;
use Captacion\Services\Settings;

final class ProspectosController extends Responder
{
    public static function route(?string $a, ?string $b): never
    {
        $user = self::user(false, true, true);   // fase BC: también el agente de llamadas (solo ve sus prospectos: Prospects::scope); fase BD: y el supervisor
        $caller = ($user['role'] ?? '') === 'caller';
        $staff = in_array($user['role'] ?? '', ['admin', 'supervisor'], true);
        if ($a === null) {
            self::index($user);
        }
        if ($a === 'llamar' && $b === null) {
            self::callMode($user);
        }
        if (ctype_digit((string) $a) && in_array($b, ['result', 'convert', 'reveal', 'dial'], true)) {
            if (!Prospects::canAct($user, (int) $a)) {   // un agente que toca un prospecto que no es suyo: 404 sin datos, y queda registrado
                ActivityLog::record('prospect_access_denied', (int) $user['id'], 'prospect', (int) $a, ['accion' => $b]);
                self::notFound();
            }
            if ($b === 'reveal') {
                self::reveal($user, (int) $a);
            }
            if ($b === 'dial') {
                self::dial($user, (int) $a);
            }
            self::act($user, (int) $a, (string) $b);
        }
        if ($a === 'listas') {   // fase BD: listas de llamada guardadas (cualquier rol con acceso a Prospectos)
            self::lists($user, $b);
        }
        if ($caller) {   // todo lo demás (exportar, importar, añadir, reabrir, asignar) es de administradores y, en parte, del supervisor
            ActivityLog::record('caller_forbidden', (int) $user['id'], 'route', null, ['ruta' => '/prospectos/' . $a . ($b !== null ? '/' . $b : '')]);
        }
        if ($staff && in_array($a, ['assign', 'unassign'], true) && $b === null) {
            self::assignment($user, $a);
        }
        if ($staff && ctype_digit((string) $a) && $b === 'reopen') {
            self::act($user, (int) $a, 'reopen');
        }
        self::requireAdmin($user);
        if ($a === 'export' && $b === null) {
            self::export($user);
        }
        if (in_array($a, ['add', 'import'], true) && $b === null) {
            self::requirePost('/prospectos');
            $r = $a === 'add'
                ? ProspectSources::addByUsdot($_POST['usdot'] ?? '', $_POST['origin'] ?? '', (int) $user['id'])
                : (is_array($_FILES['file'] ?? null) && ($_FILES['file']['error'] ?? 1) === UPLOAD_ERR_OK && is_uploaded_file((string) $_FILES['file']['tmp_name'])
                    ? ProspectSources::importCsv((string) $_FILES['file']['tmp_name'], $_POST['origin'] ?? '', (int) $user['id'])
                    : ['ok' => false, 'msg' => 'Elige un archivo CSV (hasta 2 MB).']);
            self::flash($r['ok'], $r['msg']);
            $to = '/prospectos' . ($a === 'import' && $r['ok'] ? '?tab=to_call' : '');
            if (isset($r['id']) && ($p = \Captacion\Db::one('SELECT usdot, status FROM prospects_fmcsa WHERE id = ?', [(int) $r['id']])) !== null) {   // lleva a la fila del prospecto en su pestaña
                $tab = $p['status'] === 'no_answer_closed' ? 'no_answer' : (string) $p['status'];
                $to = '/prospectos?' . http_build_query(['tab' => $tab, 'q' => $p['usdot']]) . '#p-' . (int) $r['id'];
            }
            self::redirect($to);
        }
        if (ctype_digit((string) $a) && $b === 'reopen') {
            self::act($user, (int) $a, 'reopen');
        }
        self::notFound();
    }

    /** Fase BC: «Mostrar número» de un agente (POST, CSRF): visible 10 minutos en esta sesión, con topes y registro (Callers::reveal). */
    private static function reveal(array $user, int $id): never
    {
        $back = self::backUrl();
        self::requirePost($back);
        $r = \Captacion\Services\Callers::reveal($user, $id, Clock::time());
        self::flash($r['ok'], $r['msg']);
        self::redirect($back . (str_contains($back, '#') ? '' : '#p-' . $id));
    }

    /**
     * Fase BD: «Llamar con la app». Con JS (cabecera X-Requested-With: fetch) responde JSON con el enlace y el navegador lo abre; sin JS, una página corta con
     * el enlace (la CSP «form-action 'self'» no deja redirigir un formulario a tel:). El número nunca va en el HTML de la lista de un agente enmascarado.
     */
    private static function dial(array $user, int $id): never
    {
        $back = self::backUrl();
        $ajax = ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'fetch';
        if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) !== 'POST' || !\Captacion\Services\Session::checkCsrf($_POST['_csrf'] ?? null)) {
            if ($ajax) {
                self::json(['ok' => false, 'msg' => 'El formulario caducó. Recarga la página.'], 403);
            }
            self::requirePost($back);
        }
        $r = \Captacion\Services\Callers::dial($user, $id, Clock::time());
        if ($ajax) {
            self::json($r, $r['ok'] ? 200 : 422, ['Cache-Control: no-store']);
        }
        if (!$r['ok']) {
            self::flash(false, $r['msg']);
            self::redirect($back . (str_contains($back, '#') ? '' : '#p-' . $id));
        }
        header('Cache-Control: no-store');
        self::page('prospecto_dial', $user, 'prospectos', [['Prospectos', '/prospectos'], ['Llamar', null]], ['title' => 'Llamar', 'url' => $r['url'], 'back' => $back, 'app' => \Captacion\Services\Dialer::name()]);
    }

    /** Fase BC: asignar a agentes (o devolver a la bolsa) los prospectos de los filtros actuales. */
    private static function assignment(array $user, string $a): never
    {
        self::requirePost('/prospectos');
        parse_str(is_string($_POST['qs'] ?? null) ? mb_substr($_POST['qs'], 0, 500) : '', $q);
        $f = Prospects::filters(is_array($q) ? $q : []);
        $now = Clock::time();
        $r = $a === 'assign'
            ? Prospects::assign($f, $now, is_array($_POST['callers'] ?? null) ? $_POST['callers'] : [], (int) ($_POST['limit'] ?? 0), (int) $user['id'], ($_POST['steal'] ?? '') === '1')
            : Prospects::unassign($f, $now, (int) $user['id']);
        self::flash($r['ok'], $r['msg']);
        self::redirect('/prospectos' . self::qs($f));
    }

    /** Fase BD: lista activa (?l=ID) del usuario, o null. */
    private static function activeList(array $user): ?array
    {
        $id = is_string($_GET['l'] ?? null) && ctype_digit($_GET['l']) ? (int) $_GET['l'] : 0;
        return $id > 0 ? ProspectLists::find($user, $id) : null;
    }

    /** Fase BD: POST /prospectos/listas (crear desde los filtros actuales) y POST /prospectos/listas/{id} (borrar). */
    private static function lists(array $user, ?string $b): never
    {
        self::requirePost('/prospectos');
        if ($b === null) {
            parse_str(is_string($_POST['qs'] ?? null) ? mb_substr($_POST['qs'], 0, 500) : '', $q);
            $r = ProspectLists::save($user, is_string($_POST['name'] ?? null) ? $_POST['name'] : '', is_array($q) ? $q : [], ($_POST['shared'] ?? '') === '1');
            self::flash($r['ok'], $r['msg']);
            self::redirect($r['ok'] ? '/prospectos?l=' . (int) $r['id'] : '/prospectos' . Ui::qs(is_array($q) ? array_intersect_key($q, array_flip(['tab', 'q', 'us', 'fl', 'or', 'gr', 'ag', 'mu', 'xu', 'now', 'ph', 'ow'])) : []));
        }
        if (ctype_digit($b)) {
            $r = ProspectLists::delete($user, (int) $b);
            self::flash($r['ok'], $r['msg']);
            self::redirect('/prospectos');
        }
        self::notFound();
    }

    /**
     * Fase BD: «Mi día» del usuario (con su alcance): rellamadas que tocan hoy (o vencidas) con hora local, y sus llamadas registradas hoy.
     * @return array{agenda:list<array>,log:list<array>}
     */
    private static function myDay(array $user, int $now): array
    {
        $end = Prospects::etToUtc(Prospects::etDay($now), true) ?? Clock::at($now + 86400);
        $start = Prospects::etToUtc(Prospects::etDay($now)) ?? Clock::at($now - 86400);
        $sc = Prospects::scopedTo() !== null ? ' AND p.assigned_to = ' . (int) Prospects::scopedTo() : '';
        $agenda = \Captacion\Db::all(
            "SELECT p.id, p.legal_name, p.dba, p.usdot, p.state, p.status, p.next_call_at, p.callback_exact FROM prospects_fmcsa p
              WHERE p.deleted_at IS NULL AND p.do_not_call = 0 AND p.converted_lead_id IS NULL AND p.next_call_at IS NOT NULL AND p.next_call_at <= ?
                AND p.status IN ('no_answer', 'talked', 'interested')$sc ORDER BY p.next_call_at LIMIT 12",
            [$end]
        );
        $log = \Captacion\Db::all(
            'SELECT c.prospect_id, c.result, c.created_at, p.legal_name, p.dba, p.usdot FROM prospect_calls c JOIN prospects_fmcsa p ON p.id = c.prospect_id
              WHERE c.user_id = ? AND c.created_at >= ? ORDER BY c.id DESC LIMIT 12',
            [(int) $user['id'], $start]
        );
        return ['agenda' => $agenda, 'log' => $log];
    }

    private static function index(array $user): never
    {
        $now = Clock::time();
        $lst = self::activeList($user);
        $f = Prospects::filters($lst !== null ? array_map('strval', $lst['filters']) + array_intersect_key($_GET, array_flip(['tab', 'q', 'now'])) : $_GET);
        $lists = ProspectLists::forUser($user);
        $per = (int) ($_GET['per'] ?? 25);
        $per = in_array($per, Prospects::PER, true) ? $per : 25;
        $page = Prospects::page($f, $now, max(1, (int) ($_GET['page'] ?? 1)), $per);
        $cfg = ProspectConfig::get();
        $run = ProspectImport::state();
        $cron = Settings::get('cron.prospects');
        \Captacion\Middleware\SecurityHeaders::$voice = \Captacion\Services\Vonage::configured();
        self::page('prospectos', $user, 'prospectos', [[($user['role'] ?? '') === 'caller' ? 'Mis llamadas' : 'Prospectos', null]], [
            'title' => 'Prospectos', 'css' => ['prospectos'], 'js' => ['prospectos'], 'f' => $f, 'per' => $per, 'list' => $page, 'counts' => Prospects::counts($f, $now), 'stateFacets' => Prospects::stateFacets(), 'gradeFacets' => Prospects::gradeFacets($f, $now),
            'callable' => in_array($f['tab'], ['today', 'to_call', 'no_answer'], true) ? Prospects::callableCount($f, $now) : null, 'history' => Prospects::historyFor(array_column($page['rows'], 'id')), 'mailed' => \Captacion\Services\ProspectMail::lastFor(array_column($page['rows'], 'id')), 'autoMails' => ProspectAutoMail::lastFor(array_column($page['rows'], 'id')), 'now' => $now,
            'stats' => Prospects::todayStats($now, (int) $user['id']), 'script' => ProspectScripts::forUser($user, $lst['id'] ?? null), 'agent' => self::agent($user), 'summary' => Prospects::summary($now), 'cfg' => $cfg, 'run' => $run,
            'cron' => is_array($cron) ? $cron : null, 'totalAll' => (int) (Prospects::scopedTo() !== null ? \Captacion\Db::value('SELECT COUNT(*) FROM prospects_fmcsa WHERE deleted_at IS NULL AND assigned_to = ?', [Prospects::scopedTo()]) : \Captacion\Db::value('SELECT COUNT(*) FROM prospects_fmcsa WHERE deleted_at IS NULL')),
            'voice' => \Captacion\Services\Vonage::configured(), 'vstats' => \Captacion\Services\Vonage::todayStats($now), 'vlast' => \Captacion\Services\Vonage::lastFor(array_column($page['rows'], 'id')), 'dlast' => \Captacion\Services\Dialer::lastFor(array_column($page['rows'], 'id')), 'dialer' => \Captacion\Services\Dialer::enabled() ? \Captacion\Services\Dialer::name() : null,
            'back' => '/prospectos' . self::qs($f, $per, $page['page'], $lst['id'] ?? 0),
            'lists' => $lists, 'listCounts' => ProspectLists::counts($lists, $now), 'activeList' => $lst, 'myDay' => self::myDay($user, $now),
        ] + self::agentVars($user, $now));
    }

    /**
     * Fase BC: variables de la vista según el rol. El agente ve los teléfonos enmascarados (salvo los que reveló, 10 min) y nunca los correos;
     * el administrador recibe la lista de agentes (filtro, columna y asignación).
     */
    private static function agentVars(array $user, int $now): array
    {
        $caller = ($user['role'] ?? '') === 'caller';
        return [
            'isCallerView' => $caller, 'seesPhones' => \Captacion\Services\Callers::seesPhones($user), 'revealed' => $caller ? \Captacion\Services\Callers::revealed($now) : [],
            'callers' => $caller ? [] : \Captacion\Services\Callers::active(), 'callerBoard' => $caller ? [] : \Captacion\Services\Callers::board($now),
            'isStaff' => in_array($user['role'] ?? '', ['admin', 'supervisor'], true), 'isAdminView' => ($user['role'] ?? '') === 'admin',
        ];
    }

    /** Nombre de pila para el guion. */
    private static function agent(array $user): string
    {
        return (string) strtok(trim((string) ($user['name'] ?? '')), ' ');
    }

    /**
     * Fase AU: Modo llamada. Un prospecto a la vez, el siguiente de la «Lista de hoy» que se puede llamar YA, por prioridad, con el guion abierto. Al registrar el
     * resultado vuelve aquí y aparece el siguiente. «Saltar» lo deja para después en esta sesión (?skip=ids, sin datos personales en la URL).
     */
    private static function callMode(array $user): never
    {
        $now = Clock::time();
        $skip = array_slice(array_values(array_filter(array_map('intval', explode(',', is_string($_GET['skip'] ?? null) ? $_GET['skip'] : '')))), 0, 100);
        $lst = self::activeList($user);   // fase BD: Modo llamada de una lista
        $n = Prospects::nextForCall($now, $skip, $lst !== null ? array_map('strval', $lst['filters']) : []);
        \Captacion\Middleware\SecurityHeaders::$voice = \Captacion\Services\Vonage::configured();
        $row = $n['row'];
        $qsl = array_filter(['l' => $lst['id'] ?? null, 'skip' => $skip ? implode(',', $skip) : null]);
        $back = '/prospectos/llamar' . ($qsl ? '?' . http_build_query($qsl) : '');
        self::page('prospectos_llamar', $user, 'prospectos', [[($user['role'] ?? '') === 'caller' ? 'Mis llamadas' : 'Prospectos', '/prospectos'], ['Modo llamada', null]], [
            'title' => 'Modo llamada', 'css' => ['prospectos'], 'js' => ['prospectos'], 'row' => $row, 'left' => $n['left'], 'skip' => $skip, 'now' => $now, 'back' => $back,
            'history' => $row !== null ? Prospects::historyFor([(int) $row['id']]) : [], 'mailed' => $row !== null ? \Captacion\Services\ProspectMail::lastFor([(int) $row['id']]) : [],
            'autoMails' => $row !== null ? ProspectAutoMail::lastFor([(int) $row['id']]) : [], 'stats' => Prospects::todayStats($now, (int) $user['id']), 'script' => ProspectScripts::forUser($user, $lst['id'] ?? null), 'agent' => self::agent($user), 'activeList' => $lst,
            'voice' => \Captacion\Services\Vonage::configured(), 'vstats' => \Captacion\Services\Vonage::todayStats($now), 'vlast' => $row !== null ? \Captacion\Services\Vonage::lastFor([(int) $row['id']]) : [], 'dlast' => $row !== null ? \Captacion\Services\Dialer::lastFor([(int) $row['id']]) : [], 'dialer' => \Captacion\Services\Dialer::enabled() ? \Captacion\Services\Dialer::name() : null,
            'counts' => Prospects::counts(Prospects::filters([]), $now),
        ] + self::agentVars($user, $now));
    }

    /** Query string de los filtros vigentes (sin valores vacios ni por defecto). */
    public static function qs(array $f, int $per = 25, int $page = 1, int $list = 0): string
    {
        $q = array_filter(['l' => $list > 0 ? $list : null,
            'tab' => $f['tab'] !== 'today' ? $f['tab'] : null, 'q' => $f['q'] ?: null, 'us' => $f['us'] ?: null, 'fl' => $f['fl'] ?: null, 'or' => ($f['or'] ?? '') ?: null, 'gr' => ($f['gr'] ?? '') ?: null, 'ag' => $f['ag'] ?: null, 'ph' => $f['ph'] ?: null, 'now' => ($f['now'] ?? '') ?: null, 'ow' => ($f['ow'] ?? '') ?: null,
            'mu' => ($f['mu'] ?? 0) ?: null, 'xu' => ($f['xu'] ?? 0) ?: null,
            'per' => $per !== 25 ? $per : null, 'page' => $page > 1 ? $page : null,
        ], static fn($v) => $v !== null);
        return $q ? '?' . http_build_query($q, '', '&', PHP_QUERY_RFC3986) : '';
    }

    /** Vuelta a la lista con los mismos filtros (solo rutas internas /prospectos...). */
    private static function backUrl(): string
    {
        $b = is_string($_POST['back'] ?? null) ? $_POST['back'] : '/prospectos';
        return preg_match('#^/prospectos(/llamar)?(\?[A-Za-z0-9_%=&.\-+~,]{0,400})?$#', $b) === 1 ? $b : '/prospectos';
    }

    private static function act(array $user, int $id, string $action): never
    {
        $back = self::backUrl();
        self::requirePost($back);
        $uid = (int) $user['id'];
        $r = match ($action) {
            'result'  => Prospects::record($id, is_string($_POST['result'] ?? null) ? $_POST['result'] : '', $_POST['note'] ?? '', $_POST['next'] ?? '', $uid, $_POST['next_time'] ?? '',
                is_array($_POST['q'] ?? null) && ($_POST['q']['_on'] ?? '') === '1' ? $_POST['q'] : null),
            'convert' => Prospects::convert($id, $uid),
            'reopen'  => Prospects::reopen($id, $uid),
        };
        self::flash($r['ok'], $r['msg']);
        self::redirect($back);
    }

    private static function export(array $user): never
    {
        self::requirePost('/prospectos');
        parse_str(is_string($_POST['qs'] ?? null) ? mb_substr($_POST['qs'], 0, 500) : '', $q);
        $f = Prospects::filters(is_array($q) ? $q : []);
        $now = Clock::time();
        $rows = Prospects::exportRows($f, $now);
        $fmt = Export::fmt($_POST['fmt'] ?? $_GET['fmt'] ?? null);
        ActivityLog::record('prospects_export', (int) $user['id'], 'prospect', null, ['rows' => count($rows), 'tab' => $f['tab'], 'fmt' => $fmt]);
        $t = Csv::prospectsTable($rows);
        $ctx = [['Lista', Prospects::TABS[$f['tab']] ?? $f['tab']]];
        if ($f['us'] !== '') { $ctx[] = ['Estado', str_replace(',', ', ', $f['us'])]; }
        if ($f['fl'] !== '') { $ctx[] = ['Flota', implode(', ', array_map(static fn(string $k): string => Prospects::FLEETS[$k] ?? $k, explode(',', $f['fl'])))]; }
        if (($f['gr'] ?? '') !== '') { $ctx[] = ['Calificación', str_replace(',', ', ', $f['gr'])]; }
        if (($f['or'] ?? '') !== '') { $ctx[] = ['Origen', implode(', ', array_map(static fn(string $k): string => Prospects::SOURCES[$k] ?? $k, explode(',', $f['or'])))]; }
        if ($f['ag'] > 0) { $ctx[] = ['Autoridad', Prospects::AGES[$f['ag']] ?? (string) $f['ag']]; }
        if ($f['ph'] === 'mail') { $ctx[] = ['Correo', 'Solo con correo']; }
        if (($f['now'] ?? '') === '1') { $ctx[] = ['Horario', 'Solo llamables ahora']; }
        if ($f['q'] !== '') { $ctx[] = ['Texto', $f['q']]; }
        self::sendExport(Export::file($fmt, 'prospectos-' . gmdate('Ymd-His', $now), [['name' => 'Prospectos', 'header' => $t['header'], 'rows' => $t['rows']]], [
            'title' => 'Prospectos FMCSA', 'filters' => $ctx, 'group' => ['Calificación', 'Estado en la lista', 'Estado', 'Último resultado'],
        ]));
    }
}
