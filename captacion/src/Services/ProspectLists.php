<?php
/**
 * Listas de llamada guardadas (fase BD, 2026-12-18; Carlos: «si solo quiere llamar a los que tengan más de 5 unidades, que cree un tablero aparte con esa data
 * y le permita llamarlos y llevar los registros de manera organizada»).
 *
 * Una lista es un nombre + filtros de Prospects (estado, flota, unidades mínimas o máximas, antigüedad, búsqueda, pestaña). Se abre con ?l=ID en /prospectos
 * y en el Modo llamada (que entonces recorre solo esa lista). Cada usuario crea las suyas; administradores y supervisores pueden compartir una lista con todos
 * los agentes. Para un agente SIEMPRE manda además su alcance (Prospects::scope): una lista compartida le muestra solo sus prospectos asignados que cumplen
 * los filtros. Los filtros solo de administración (agente asignado, «solo con correo») no se guardan en listas de agentes.
 */

declare(strict_types=1);

namespace Captacion\Services;

use Captacion\Db;

final class ProspectLists
{
    public const MAX_PER_USER = 20;
    /** Filtros que se guardan en una lista. */
    private const KEYS = ['tab', 'q', 'us', 'fl', 'or', 'gr', 'ag', 'mu', 'xu', 'now', 'ph', 'ow'];
    private const ADMIN_KEYS = ['ph', 'ow'];

    private static function staff(array $user): bool
    {
        return in_array($user['role'] ?? '', ['admin', 'supervisor'], true);
    }

    /** Listas que ve este usuario: las suyas y las compartidas. @return list<array{id:int,name:string,filters:array,shared:bool,mine:bool,owner:string}> */
    public static function forUser(array $user): array
    {
        $rows = Db::all(
            'SELECT l.id, l.name, l.filters, l.shared, l.owner_id, u.name AS owner FROM prospect_lists l LEFT JOIN users u ON u.id = l.owner_id
              WHERE l.deleted_at IS NULL AND (l.owner_id = ? OR l.shared = 1) ORDER BY l.shared DESC, l.name, l.id',
            [(int) $user['id']]
        );
        return array_map(static fn($r) => ['id' => (int) $r['id'], 'name' => (string) $r['name'], 'filters' => self::clean(Db::decode($r['filters']), $user),
            'shared' => (int) $r['shared'] === 1, 'mine' => (int) $r['owner_id'] === (int) $user['id'], 'owner' => (string) ($r['owner'] ?? '')], $rows);
    }

    public static function find(array $user, int $id): ?array
    {
        foreach (self::forUser($user) as $l) {
            if ($l['id'] === $id) {
                return $l;
            }
        }
        return null;
    }

    /** Solo las claves permitidas, validadas con Prospects::filters; sin las de administración para un agente. */
    private static function clean(array $in, array $user): array
    {
        $in = array_intersect_key($in, array_flip(self::KEYS));
        if (!self::staff($user)) {
            $in = array_diff_key($in, array_flip(self::ADMIN_KEYS));
        }
        $f = Prospects::filters(array_map(static fn($v) => is_scalar($v) ? (string) $v : '', $in));
        return array_filter($f, static fn($v, $k) => $v !== '' && $v !== 0 && !($k === 'tab' && $v === 'today'), ARRAY_FILTER_USE_BOTH);
    }

    /** @return array{ok:bool,msg:string,id?:int} */
    public static function save(array $user, string $name, array $filters, bool $shared): array
    {
        $name = trim((string) preg_replace('/[^\P{C}]/u', '', mb_substr($name, 0, 80)));
        if (mb_strlen($name) < 2) {
            return ['ok' => false, 'msg' => 'Ponle un nombre a la lista (por ejemplo «Flotas de 6 o más»).'];
        }
        $f = self::clean($filters, $user);
        if (!$f) {
            return ['ok' => false, 'msg' => 'Elige al menos un filtro (por ejemplo unidades mínimas o estados) antes de guardar la lista.'];
        }
        $uid = (int) $user['id'];
        if ((int) Db::value('SELECT COUNT(*) FROM prospect_lists WHERE owner_id = ? AND deleted_at IS NULL', [$uid]) >= self::MAX_PER_USER) {
            return ['ok' => false, 'msg' => 'Tienes ' . self::MAX_PER_USER . ' listas: borra alguna antes de crear otra.'];
        }
        $shared = $shared && self::staff($user);
        $id = (int) Db::insert('prospect_lists', ['name' => $name, 'filters' => $f, 'owner_id' => $uid, 'shared' => $shared ? 1 : 0]);
        ActivityLog::record('prospect_list_create', $uid, 'prospect_list', $id, ['nombre' => $name, 'compartida' => $shared, 'filtros' => $f]);
        return ['ok' => true, 'msg' => 'Lista «' . $name . '» guardada' . ($shared ? ' y compartida con los agentes' : '') . '.', 'id' => $id];
    }

    /** Borra una lista: la propia, o una compartida si es administrador o supervisor. */
    public static function delete(array $user, int $id): array
    {
        $l = Db::one('SELECT * FROM prospect_lists WHERE id = ? AND deleted_at IS NULL', [$id]);
        if ($l === null || ((int) $l['owner_id'] !== (int) $user['id'] && !((int) $l['shared'] === 1 && self::staff($user)))) {
            return ['ok' => false, 'msg' => 'Esa lista no existe o no es tuya.'];
        }
        Db::update('prospect_lists', $id, ['deleted_at' => \Captacion\Clock::now()]);
        ActivityLog::record('prospect_list_delete', (int) $user['id'], 'prospect_list', $id, ['nombre' => $l['name']]);
        return ['ok' => true, 'msg' => 'Lista «' . $l['name'] . '» borrada. Los prospectos y sus registros no cambian.'];
    }

    /**
     * Conteos de cada lista para la barra: total abiertos y llamables ahora (con el alcance del usuario, que ya fijó Prospects::scope).
     * @param list<array> $lists @return array<int,array{total:int,now:int}>
     */
    public static function counts(array $lists, int $now): array
    {
        $out = [];
        foreach ($lists as $l) {
            $f = Prospects::filters(array_map('strval', $l['filters']) + ['tab' => 'today']);
            $out[$l['id']] = ['total' => Prospects::counts($f, $now)[$f['tab']] ?? 0, 'now' => Prospects::callableCount($f, $now)];
        }
        return $out;
    }

    /** Descripción corta de los filtros de una lista («6 o más unidades · TX, FL · autoridad de 6 meses o menos»). */
    public static function describe(array $f): string
    {
        $p = [];
        if (($f['mu'] ?? 0) > 0 && ($f['xu'] ?? 0) > 0) {
            $p[] = $f['mu'] . ' a ' . $f['xu'] . ' unidades';
        } elseif (($f['mu'] ?? 0) > 0) {
            $p[] = $f['mu'] . ' o más unidades';
        } elseif (($f['xu'] ?? 0) > 0) {
            $p[] = 'hasta ' . $f['xu'] . ' unidades';
        }
        if (($f['fl'] ?? '') !== '') {
            $p[] = 'flota ' . implode(', ', array_map(static fn($k) => Prospects::FLEETS[$k] ?? $k, explode(',', (string) $f['fl'])));
        }
        if (($f['gr'] ?? '') !== '') {   // fase BH
            $p[] = 'calificación ' . str_replace(',', ', ', (string) $f['gr']);
        }
        if (($f['or'] ?? '') !== '') {   // fase BG
            $p[] = implode(', ', array_map(static fn($k) => Prospects::SOURCES[$k] ?? $k, explode(',', (string) $f['or'])));
        }
        if (($f['us'] ?? '') !== '') {
            $p[] = str_replace(',', ', ', (string) $f['us']);
        }
        if (($f['ag'] ?? 0) > 0) {
            $p[] = 'autoridad de ' . (Prospects::AGES[(int) $f['ag']] ?? $f['ag']);
        }
        if (($f['tab'] ?? 'today') !== 'today') {
            $p[] = Prospects::TABS[$f['tab']] ?? $f['tab'];
        }
        if (($f['q'] ?? '') !== '') {
            $p[] = '«' . $f['q'] . '»';
        }
        return $p ? implode(' · ', $p) : 'Sin filtros';
    }
}
