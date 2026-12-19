<?php
/**
 * /guiones (fase BD, 2026-12-18): guiones de llamada que el jefe (rol supervisor o administrador) escribe y publica para los agentes.
 * Carlos: «que si Jhonatan, que es el jefe, quiere pasarle el guion de lo que debe decir, que lo pueda hacer de la manera correcta».
 *
 * - /guiones                         lista: guion general + guiones dirigidos (a todos, a agentes elegidos o a quien llame una lista compartida)
 * - /guiones/general                 editor del guion general (el de siempre, Services\ProspectScript; antes solo en Configuración)
 * - /guiones/nuevo · /guiones/{id}   editor con vista previa sobre un prospecto de ejemplo y avisos de buenas prácticas
 * - POST /guiones/{id}/guardar|publicar|retirar|borrar|restaurar
 * Borrador y publicación separados: los agentes leen SIEMPRE la última versión publicada (ProspectScripts::forUser). Cada publicación guarda una versión.
 * Acceso: administrador y supervisor (Responder::user(..., $supOk = true)); agentes y lector, 403. Todo con CSRF y en activity_log.
 */

declare(strict_types=1);

namespace Captacion\Controllers;

use Captacion\Db;
use Captacion\Services\Callers;
use Captacion\Services\ProspectScript;
use Captacion\Services\ProspectScripts;

final class GuionesController extends Responder
{
    /** Prospecto de ejemplo para la vista previa (no es un dato real). */
    public const SAMPLE = ['legal_name' => 'LONE STAR HAULING LLC', 'city' => 'DALLAS', 'state' => 'TX', 'fleet_size' => 6, 'mc_number' => 'MC-1234567', 'owner_name' => 'Luis Ramírez'];

    public static function route(?string $a, ?string $b): never
    {
        $user = self::user(false, false, true);
        if (!in_array($user['role'] ?? '', ['admin', 'supervisor'], true)) {
            self::errorPage('Sin acceso', 'Esta sección no está disponible para tu cuenta', 'Los guiones los escriben el administrador o el supervisor.', 403);
        }
        $uid = (int) $user['id'];
        $post = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) === 'POST';
        if ($a === null) {
            self::index($user);
        }
        if ($a === 'general') {
            if (!$post) {
                self::general($user, ProspectScript::get());
            }
            self::requirePost('/guiones/general');
            $restore = isset($_POST['restore']);
            $in = $restore ? ['en' => '', 'es' => '', 'lang' => $_POST['lang'] ?? 'en'] : ['en' => $_POST['script_en'] ?? '', 'es' => $_POST['script_es'] ?? '', 'lang' => $_POST['lang'] ?? 'en'];
            $r = ProspectScript::save($in, $uid);
            self::flash($r['ok'], $restore && $r['ok'] ? 'Guion general de fábrica restaurado.' : $r['msg']);
            self::redirect('/guiones/general');
        }
        if ($a === 'nuevo' && $b === null) {
            if (!$post) {
                self::form($user, null, ['name' => '', 'body_en' => ProspectScript::get()['en'], 'body_es' => ProspectScript::get()['es'], 'lang_first' => 'en', 'audience' => 'all', 'callers' => [], 'list_id' => null], []);
            }
            self::requirePost('/guiones/nuevo');
            self::saveAndMaybePublish($user, 0);
        }
        if (ctype_digit((string) $a)) {
            $id = (int) $a;
            $s = ProspectScripts::find($id);
            if ($s === null) {
                self::notFound();
            }
            if ($b === null && !$post) {
                self::form($user, $s, $s, []);
            }
            self::requirePost('/guiones/' . $id);
            switch ($b) {
                case 'guardar':
                    self::saveAndMaybePublish($user, $id);
                    // no break: saveAndMaybePublish no vuelve
                case 'publicar':
                    $r = ProspectScripts::publish($id, $uid);
                    break;
                case 'retirar':
                    $r = ProspectScripts::unpublish($id, $uid);
                    break;
                case 'borrar':
                    $r = ProspectScripts::delete($id, $uid);
                    self::flash($r['ok'], $r['msg']);
                    self::redirect('/guiones');
                case 'restaurar':
                    $r = ProspectScripts::restore($id, (int) ($_POST['version'] ?? 0), $uid);
                    break;
                default:
                    self::notFound();
            }
            self::flash($r['ok'], $r['msg']);
            self::redirect('/guiones/' . $id);
        }
        self::notFound();
    }

    private static function saveAndMaybePublish(array $user, int $id): never
    {
        $uid = (int) $user['id'];
        $in = ['name' => $_POST['name'] ?? '', 'en' => $_POST['script_en'] ?? '', 'es' => $_POST['script_es'] ?? '', 'lang_first' => $_POST['lang'] ?? 'en',
            'audience' => $_POST['audience'] ?? 'all', 'callers' => $_POST['callers'] ?? [], 'list_id' => $_POST['list_id'] ?? 0];
        $r = ProspectScripts::save($id, $in, $uid);
        if (!$r['ok']) {
            self::flash(false, $r['msg']);
            $s = $id > 0 ? ProspectScripts::find($id) : null;
            self::form($user, $s, ['name' => $in['name'], 'body_en' => (string) $in['en'], 'body_es' => (string) $in['es'], 'lang_first' => $in['lang_first'], 'audience' => $in['audience'],
                'callers' => array_map('intval', is_array($in['callers']) ? $in['callers'] : []), 'list_id' => (int) $in['list_id']], $r['errors'] ?? [], 422);
        }
        if (($_POST['then'] ?? '') === 'publish') {
            $p = ProspectScripts::publish((int) $r['id'], $uid);
            self::flash($p['ok'], $p['msg']);
        } else {
            self::flash(true, $r['msg']);
        }
        self::redirect('/guiones/' . (int) $r['id']);
    }

    private static function index(array $user): never
    {
        $scripts = ProspectScripts::all();
        foreach ($scripts as &$s) {
            $s['dirty'] = ProspectScripts::dirty($s);
        }
        unset($s);
        self::page('guiones', $user, self::nav($user), [['Guiones', null]], [
            'title' => 'Guiones', 'css' => ['guiones'], 'scripts' => $scripts, 'general' => ProspectScript::get(), 'callers' => Callers::active(), 'lists' => self::sharedLists(),
            'isAdminView' => ($user['role'] ?? '') === 'admin',
        ]);
    }

    private static function general(array $user, array $s): never
    {
        self::page('guion', $user, self::nav($user), [['Guiones', '/guiones'], ['Guion general', null]], [
            'title' => 'Guion general', 'css' => ['guiones'], 'general' => true, 'script' => null,
            'v' => ['name' => 'Guion general', 'body_en' => $s['en'], 'body_es' => $s['es'], 'lang_first' => $s['lang']], 'errors' => [],
            'lint' => self::lint($s['en'], $s['es']), 'sample' => self::SAMPLE, 'agentName' => (string) $user['name'],
        ]);
    }

    private static function form(array $user, ?array $s, array $v, array $errors, int $status = 200): never
    {
        self::page('guion', $user, self::nav($user), [['Guiones', '/guiones'], [$s !== null ? (string) $s['name'] : 'Nuevo guion', null]], [
            'title' => $s !== null ? 'Guion · ' . $s['name'] : 'Nuevo guion', 'css' => ['guiones'], 'general' => false, 'script' => $s, 'v' => $v, 'errors' => $errors,
            'dirty' => $s !== null ? ProspectScripts::dirty($s) : true, 'versions' => $s !== null ? ProspectScripts::versions((int) $s['id']) : [],
            'callers' => Callers::active(), 'lists' => self::sharedLists(), 'lint' => self::lint((string) $v['body_en'], (string) $v['body_es']), 'sample' => self::SAMPLE, 'agentName' => (string) $user['name'],
        ], $status);
    }

    /** El administrador llega por Prospectos (pestaña «Guiones»); el supervisor tiene «Guiones» en su menú. */
    private static function nav(array $user): string
    {
        return ($user['role'] ?? '') === 'admin' ? 'prospectos' : 'guiones';
    }

    /** @return array<int,string> listas compartidas con los agentes (id => nombre) */
    private static function sharedLists(): array
    {
        $out = [];
        foreach (Db::all('SELECT id, name FROM prospect_lists WHERE deleted_at IS NULL AND shared = 1 ORDER BY name, id') as $r) {
            $out[(int) $r['id']] = (string) $r['name'];
        }
        return $out;
    }

    /** @return array{en:list<string>,es:list<string>} */
    private static function lint(string $en, string $es): array
    {
        return ['en' => ProspectScripts::lint($en, 'en'), 'es' => ProspectScripts::lint($es, 'es')];
    }
}
