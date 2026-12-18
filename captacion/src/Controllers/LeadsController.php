<?php
/** /leads (bandeja con filtros), /leads/{id} (ficha), POST /leads/bulk (cambio masivo) y POST /leads/export (CSV). */

declare(strict_types=1);

namespace Captacion\Controllers;

use Captacion\Clock;
use Captacion\Db;
use Captacion\Models\Lead;
use Captacion\Services\Export;
use Captacion\Services\ActivityLog;
use Captacion\Services\Assignment;
use Captacion\Services\Catalog;
use Captacion\Services\Csv;
use Captacion\Services\Dashboard;
use Captacion\Services\Fmt;
use Captacion\Services\Handoff;
use Captacion\Services\LeadActions;
use Captacion\Services\LeadQuery;
use Captacion\Services\Sequences;
use Captacion\Services\Prefs;
use Captacion\Services\RateLimiter;
use Captacion\Services\SavedViews;
use Captacion\Services\Timeline;
use Captacion\Services\Undo;
use Captacion\Ui;

final class LeadsController extends Responder
{
    public static function index(): never
    {
        $user = self::user();
        // Q5c: `/leads?v=tabla|calendario|cronologia` abre ese modo (los demas valores de `v` son vistas guardadas).
        if (is_string($_GET['v'] ?? null) && in_array($_GET['v'], ['tabla', 'calendario', 'cronologia'], true)) {
            $q = $_GET;
            unset($q['v']);
            self::redirect('/' . $_GET['v'] . Ui::qs($q), 302);
        }
        Prefs::remember((int) $user['id'], 'lista');
        $f = LeadQuery::filters($_GET);
        $paging = LeadQuery::paging($_GET);
        $list = LeadQuery::list($f, $paging);
        $counts = LeadQuery::tempCounts($f);
        $total = (int) Db::value('SELECT COUNT(*) FROM leads WHERE deleted_at IS NULL');
        $uid = (int) $user['id'];
        $cur = $f;   // para detectar si una vista guardada fue modificada (solo cuentan los filtros)
        self::page('leads', $user, 'leads', [['Leads', null], ['Lista', null]], [
            'title' => 'Leads', 'css' => ['leads', 'views', 'filtros'], 'js' => ['peek', 'views'], 'f' => $f, 'paging' => $paging, 'list' => $list, 'counts' => $counts, 'facets' => LeadQuery::facets(), 'grandTotal' => $total,
            'activeView' => SavedViews::active($uid, $_GET, $cur), 'sysViews' => SavedViews::system(), 'myViews' => SavedViews::mine($uid), 'cols' => Prefs::columns($uid), 'peekId' => (int) ($_GET['peek'] ?? 0),
            'nextTasks' => self::nextTasks($list['rows']),
        ]);
    }

    /** Fecha de la proxima tarea abierta por lead (columna opcional «Próxima tarea»). @return array<int,string> */
    private static function nextTasks(array $rows): array
    {
        if (!$rows) {
            return [];
        }
        $ids = array_map(static fn($r) => (int) $r['id'], $rows);
        $out = [];
        foreach (Db::all('SELECT lead_id, due_at FROM tasks WHERE lead_id IN (' . implode(',', array_fill(0, count($ids), '?')) . ') AND done_at IS NULL AND deleted_at IS NULL ORDER BY due_at IS NULL, due_at ASC', $ids) as $t) {
            $out[(int) $t['lead_id']] ??= (string) ($t['due_at'] ?? '');
        }
        return $out;
    }

    public static function show(int $id): never
    {
        $user = self::user();
        $lead = Lead::find($id);
        if ($lead === null) {
            $into = Db::value('SELECT merged_into FROM leads WHERE id = ? AND merged_into IS NOT NULL', [$id]);   // fase AM: un lead fusionado redirige a su principal
            if ($into !== null && Lead::find((int) $into) !== null) {
                self::redirect('/leads/' . (int) $into, 302);
            }
            self::notFound();
        }
        $events = Db::all('SELECT type, payload, user_id, created_at FROM lead_events WHERE lead_id = ? ORDER BY created_at DESC, id DESC LIMIT 300', [$id]);
        $notes = Db::all('SELECT n.id, n.body, n.created_at, n.updated_at, n.user_id, u.name AS author FROM lead_notes n LEFT JOIN users u ON u.id = n.user_id WHERE n.lead_id = ? AND n.deleted_at IS NULL ORDER BY n.created_at DESC, n.id DESC', [$id]);
        $allNotes = Db::all('SELECT id, body FROM lead_notes WHERE lead_id = ?', [$id]);
        $tasks = Db::all('SELECT id, title, due_at, priority, done_at FROM tasks WHERE lead_id = ? AND deleted_at IS NULL ORDER BY (done_at IS NOT NULL), due_at IS NULL, due_at ASC, id DESC LIMIT 50', [$id]);
        $messages = Db::all("SELECT channel, direction, body, created_at FROM messages WHERE lead_id = ? AND channel <> 'call' ORDER BY created_at DESC LIMIT 100", [$id]);
        $calls = Db::all("SELECT status, duration_sec, created_at FROM messages WHERE lead_id = ? AND channel = 'call' ORDER BY created_at DESC LIMIT 5", [$id]);
        $consents = Db::all('SELECT id, channel, consent_text, consent_version, granted_at, revoked_at, revoked_via FROM consents WHERE lead_id = ? ORDER BY granted_at DESC, id DESC', [$id]);
        $appts = Db::all("SELECT starts_at, status FROM appointments WHERE lead_id = ? AND deleted_at IS NULL AND status <> 'cancelled' AND starts_at >= ? ORDER BY starts_at ASC LIMIT 3", [$id, Clock::shift(-3600)]);
        $users = [];
        foreach (Db::all('SELECT id, name FROM users') as $u) {
            $users[(int) $u['id']] = (string) $u['name'];
        }
        $noteText = [];
        foreach ($allNotes as $n) {
            $noteText[(int) $n['id']] = (string) $n['body'];
        }
        $dupes = [];
        if ($lead['phone_e164'] !== null || $lead['email'] !== null) {
            $dupes = Db::all('SELECT id, first_name, last_name, stage, created_at FROM leads WHERE deleted_at IS NULL AND id <> ? AND ((phone_e164 IS NOT NULL AND phone_e164 = ?) OR (email IS NOT NULL AND email = ?)) ORDER BY id DESC LIMIT 5', [$id, $lead['phone_e164'], $lead['email']]);
        }
        $name = Fmt::name($lead);
        Prefs::touchRecent((int) $user['id'], $id);
        $stageOptions = LeadActions::stageOptions($lead);
        $needsOverride = [];
        foreach (array_keys($stageOptions) as $s) {
            $needsOverride[$s] = LeadActions::needsOverride($lead, (string) $s);
        }
        $back = self::listBack($id);
        self::page('lead', $user, 'leads', [['Leads', $back], [$name, null]], [
            'back' => $back, 'admins' => Assignment::admins(), 'title' => $name, 'css' => ['charts', 'lead'], 'hideTabbar' => true, 'lead' => $lead, 'timeline' => Timeline::build($lead, $events, $messages, $noteText, $users), 'notes' => $notes, 'tasks' => $tasks, 'calls' => $calls,
            'consents' => $consents, 'appts' => $appts, 'users' => $users, 'dupes' => $dupes, 'stageOptions' => $stageOptions,
            'needsOverride' => $needsOverride, 'handoff' => Handoff::forLead($id), 'seqs' => Sequences::forLead($id),
        ]);
    }

    /** POST /leads/bulk: cambio masivo de etapa (contacted | qualified | lost) o exportacion de la seleccion. */
    public static function bulk(): never
    {
        $user = self::user();
        $back = self::backUrl();
        self::requirePost($back);
        $ids = is_array($_POST['ids'] ?? null) ? array_map('intval', $_POST['ids']) : [];
        $act = is_string($_POST['do'] ?? null) ? $_POST['do'] : '';
        if ($act === 'export') {
            self::exportBudget($user);
            self::exportResponse($user, null, $ids, 'seleccion');
        }
        if ($act === 'assign') {
            $raw = is_string($_POST['assignee'] ?? null) ? $_POST['assignee'] : '';
            if ($raw === '' || !ctype_digit($raw)) {
                self::flash(false, 'Elige a quién asignar los leads (o «Sin asignar»).');
                self::redirect($back);
            }
            $to = (int) $raw > 0 ? (int) $raw : null;   // «0» = quitar el responsable
            $r = Assignment::bulkAssign($ids, $to, (int) $user['id']);
            self::flash($r['ok'], $r['msg'], Undo::assign((int) $user['id'], $r['changes']));
            self::redirect($back);
        }
        $r = LeadActions::bulkStage($ids, (string) ($_POST['stage'] ?? ''), ['reason' => (string) ($_POST['reason'] ?? ''), 'note' => (string) ($_POST['note'] ?? '')], (int) $user['id']);
        self::flash($r['ok'], $r['msg'], Undo::bulk((int) $user['id'], $r['changes'] ?? []));   // Q5a-G: «Deshacer» el cambio masivo
        self::redirect($back);
    }

    /** POST /leads/export: CSV de los leads que cumplen los filtros (qs) o de una seleccion (ids). */
    public static function export(): never
    {
        $user = self::user();
        self::requirePost('/leads');
        self::exportBudget($user);
        $ids = is_array($_POST['ids'] ?? null) ? array_map('intval', $_POST['ids']) : null;
        $scope = is_string($_POST['scope'] ?? null) ? $_POST['scope'] : 'filters';
        if ($scope === 'period') {
            $period = is_string($_POST['period'] ?? null) && isset(Dashboard::PERIODS[$_POST['period']]) ? $_POST['period'] : 'today';
            [$from, $to] = Dashboard::window($period);
            $rows = Db::all(
                "SELECT l.id, l.created_at, l.first_name, l.last_name, l.profile, l.phone_e164, l.email, l.state, l.language, l.equipment_types, l.truck_count, l.years_experience, l.usdot,
                        l.score, l.temperature, l.stage, l.lost_reason, l.source, l.landing_page, l.first_contact_at
                   FROM leads l WHERE l.deleted_at IS NULL AND l.created_at >= ? AND l.created_at <= ? ORDER BY l.created_at DESC, l.id DESC LIMIT 10000",
                [Fmt::utc($from), Fmt::utc($to)]
            );
            self::sendCsv($user, $rows, 'periodo-' . $period, ['scope' => 'period', 'period' => $period], [['Periodo', Dashboard::PERIODS[$period]]]);
        }
        parse_str(is_string($_POST['qs'] ?? null) ? (string) $_POST['qs'] : '', $q);
        self::exportResponse($user, LeadQuery::filters($q), $scope === 'selection' ? $ids : null, $scope === 'selection' ? 'seleccion' : 'filtro');
    }

    /**
     * Mismo tope que /tabla/export (20 por hora y usuario) para TODAS las salidas CSV de leads (filtros, periodo y selección masiva): una sesión robada no puede vaciar
     * la base (hasta 10.000 filas con nombre, teléfono y correo) en bucle. Al pasarse, vuelve a la bandeja con un aviso.
     */
    private static function exportBudget(array $user): void
    {
        $key = 'u' . (int) $user['id'];
        if (RateLimiter::tooMany('leads_export', $key, ModosController::EXPORT_LIMIT, 3600)) {
            self::flash(false, 'Hiciste muchas exportaciones seguidas. Espera un rato y vuelve a intentarlo.');
            self::redirect(self::backUrl());
        }
        RateLimiter::hit('leads_export', $key, 3600);
    }

    private static function exportResponse(array $user, ?array $f, ?array $ids, string $tag): never
    {
        $rows = LeadQuery::exportRows($f, $ids);
        $ctx = $ids !== null ? [['Selección', count($ids) . ' leads marcados en la lista']] : LeadQuery::describe($f ?? [], Assignment::admins());
        self::sendCsv($user, $rows, $tag, ['scope' => $ids !== null ? 'selection' : 'filters', 'filters' => $f], $ctx);
    }

    /** Exportación de leads en el formato pedido (`fmt`: xlsx, csv o json; sin él, CSV como siempre). @param list<array{0:string,1:string}> $ctx filtros en palabras */
    private static function sendCsv(array $user, array $rows, string $tag, array $meta, array $ctx = []): never
    {
        $fmt = Export::fmt($_POST['fmt'] ?? $_GET['fmt'] ?? null);
        ActivityLog::record('leads_export', (int) $user['id'], 'lead', null, ['rows' => count($rows), 'fmt' => $fmt] + $meta);
        $t = Csv::leadsTable($rows);
        self::sendExport(Export::file($fmt, 'leads-' . $tag . '-' . gmdate('Ymd-His'), [['name' => 'Leads', 'header' => $t['header'], 'rows' => $t['rows']]], [
            'title' => 'Leads', 'filters' => $ctx, 'group' => ['Temperatura', 'Etapa', 'Fuente', 'Perfil', 'Estado'],
        ]));
    }

    /**
     * «Volver a la lista» de la ficha (AM): la lista de la que se vino (Lista, Tabla, Tablero, Calendario o Cronología) con sus filtros, página y vista guardada.
     * Llega en `?back=` (solo rutas internas con caracteres seguros, validado como backUrl); si no llega y se acaba de hacer una acción sobre ESTE lead (la acción redirige a
     * la ficha sin `back`), se usa el que se recordó en la sesión; si no hay ninguno, /leads.
     */
    private static function listBack(int $leadId): string
    {
        $ok = static fn(mixed $b): bool => is_string($b) && preg_match('#^/(leads|tabla|pipeline|calendario|cronologia)(\?[A-Za-z0-9_%=&.\-+]{0,800})?$#', $b) === 1;
        if (isset($_GET['back'])) {   // pedido explicito: si es valido se usa y se recuerda; si no, /leads (nunca la memoria de otra visita)
            if (!$ok($_GET['back'])) {
                return '/leads';
            }
            $_SESSION['lead_back'] = ['id' => $leadId, 'url' => (string) $_GET['back']];
            return (string) $_GET['back'];
        }
        $mem = $_SESSION['lead_back'] ?? null;
        return is_array($mem) && (int) ($mem['id'] ?? 0) === $leadId && $ok($mem['url'] ?? null) ? (string) $mem['url'] : '/leads';
    }

    /** Vuelta a la bandeja con los mismos filtros (parametro `back`, solo rutas internas /leads...). */
    private static function backUrl(): string
    {
        $b = is_string($_POST['back'] ?? null) ? $_POST['back'] : '/leads';
        return preg_match('#^/(leads|tabla)(\?[A-Za-z0-9_%=&.\-+]{0,600})?$#', $b) === 1 ? $b : '/leads';
    }
}
