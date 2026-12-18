<?php
/**
 * /prospectos (solo administradores): lista de llamadas de hoy con autoridades nuevas de FMCSA, resultado con un clic, conversion a lead, reabrir y exportar CSV.
 * Las llamadas son manuales. Cada accion: sesion + rol admin en el servidor + CSRF + validacion + activity_log. Ningun dato personal viaja en la URL (solo ids y filtros).
 */

declare(strict_types=1);

namespace Captacion\Controllers;

use Captacion\Clock;
use Captacion\Services\Export;
use Captacion\Services\ActivityLog;
use Captacion\Services\Csv;
use Captacion\Services\ProspectConfig;
use Captacion\Services\ProspectAutoMail;
use Captacion\Services\ProspectImport;
use Captacion\Services\ProspectScript;
use Captacion\Services\ProspectSources;
use Captacion\Services\Prospects;
use Captacion\Services\Settings;

final class ProspectosController extends Responder
{
    public static function route(?string $a, ?string $b): never
    {
        $user = self::user();
        self::requireAdmin($user);
        if ($a === null) {
            self::index($user);
        }
        if ($a === 'export' && $b === null) {
            self::export($user);
        }
        if ($a === 'llamar' && $b === null) {
            self::callMode($user);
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
        if (ctype_digit($a) && in_array($b, ['result', 'convert', 'reopen'], true)) {
            self::act($user, (int) $a, (string) $b);
        }
        self::notFound();
    }

    private static function index(array $user): never
    {
        $now = Clock::time();
        $f = Prospects::filters($_GET);
        $per = (int) ($_GET['per'] ?? 25);
        $per = in_array($per, Prospects::PER, true) ? $per : 25;
        $page = Prospects::page($f, $now, max(1, (int) ($_GET['page'] ?? 1)), $per);
        $cfg = ProspectConfig::get();
        $run = ProspectImport::state();
        $cron = Settings::get('cron.prospects');
        \Captacion\Middleware\SecurityHeaders::$voice = \Captacion\Services\Vonage::configured();
        self::page('prospectos', $user, 'prospectos', [['Prospectos', null]], [
            'title' => 'Prospectos', 'css' => ['prospectos'], 'js' => ['prospectos'], 'f' => $f, 'per' => $per, 'list' => $page, 'counts' => Prospects::counts($f, $now), 'stateFacets' => Prospects::stateFacets(),
            'callable' => in_array($f['tab'], ['today', 'to_call', 'no_answer'], true) ? Prospects::callableCount($f, $now) : null, 'history' => Prospects::historyFor(array_column($page['rows'], 'id')), 'mailed' => \Captacion\Services\ProspectMail::lastFor(array_column($page['rows'], 'id')), 'autoMails' => ProspectAutoMail::lastFor(array_column($page['rows'], 'id')), 'now' => $now,
            'stats' => Prospects::todayStats($now, (int) $user['id']), 'script' => ProspectScript::get(), 'agent' => self::agent($user), 'summary' => Prospects::summary($now), 'cfg' => $cfg, 'run' => $run,
            'cron' => is_array($cron) ? $cron : null, 'totalAll' => (int) \Captacion\Db::value('SELECT COUNT(*) FROM prospects_fmcsa WHERE deleted_at IS NULL'),
            'voice' => \Captacion\Services\Vonage::configured(), 'vstats' => \Captacion\Services\Vonage::todayStats($now), 'vlast' => \Captacion\Services\Vonage::lastFor(array_column($page['rows'], 'id')),
            'back' => '/prospectos' . self::qs($f, $per, $page['page']),
        ]);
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
        $n = Prospects::nextForCall($now, $skip);
        \Captacion\Middleware\SecurityHeaders::$voice = \Captacion\Services\Vonage::configured();
        $row = $n['row'];
        $back = '/prospectos/llamar' . ($skip ? '?skip=' . implode(',', $skip) : '');
        self::page('prospectos_llamar', $user, 'prospectos', [['Prospectos', '/prospectos'], ['Modo llamada', null]], [
            'title' => 'Modo llamada', 'css' => ['prospectos'], 'js' => ['prospectos'], 'row' => $row, 'left' => $n['left'], 'skip' => $skip, 'now' => $now, 'back' => $back,
            'history' => $row !== null ? Prospects::historyFor([(int) $row['id']]) : [], 'mailed' => $row !== null ? \Captacion\Services\ProspectMail::lastFor([(int) $row['id']]) : [],
            'autoMails' => $row !== null ? ProspectAutoMail::lastFor([(int) $row['id']]) : [], 'stats' => Prospects::todayStats($now, (int) $user['id']), 'script' => ProspectScript::get(), 'agent' => self::agent($user),
            'voice' => \Captacion\Services\Vonage::configured(), 'vstats' => \Captacion\Services\Vonage::todayStats($now), 'vlast' => $row !== null ? \Captacion\Services\Vonage::lastFor([(int) $row['id']]) : [],
            'counts' => Prospects::counts(Prospects::filters([]), $now),
        ]);
    }

    /** Query string de los filtros vigentes (sin valores vacios ni por defecto). */
    public static function qs(array $f, int $per = 25, int $page = 1): string
    {
        $q = array_filter([
            'tab' => $f['tab'] !== 'today' ? $f['tab'] : null, 'q' => $f['q'] ?: null, 'us' => $f['us'] ?: null, 'fl' => $f['fl'] ?: null, 'ag' => $f['ag'] ?: null, 'ph' => $f['ph'] ?: null, 'now' => ($f['now'] ?? '') ?: null,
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
        if ($f['ag'] > 0) { $ctx[] = ['Autoridad', Prospects::AGES[$f['ag']] ?? (string) $f['ag']]; }
        if ($f['ph'] === 'mail') { $ctx[] = ['Correo', 'Solo con correo']; }
        if (($f['now'] ?? '') === '1') { $ctx[] = ['Horario', 'Solo llamables ahora']; }
        if ($f['q'] !== '') { $ctx[] = ['Texto', $f['q']]; }
        self::sendExport(Export::file($fmt, 'prospectos-' . gmdate('Ymd-His', $now), [['name' => 'Prospectos', 'header' => $t['header'], 'rows' => $t['rows']]], [
            'title' => 'Prospectos FMCSA', 'filters' => $ctx, 'group' => ['Estado en la lista', 'Estado', 'Último resultado'],
        ]));
    }
}
