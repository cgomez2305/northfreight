<?php
/**
 * Guiones de llamada del supervisor (fase BD, 2026-12-18; Carlos: «que si Jhonatan, que es el jefe, quiere pasarle el guion de lo que debe decir, lo pueda hacer
 * de la manera correcta»).
 *
 *  - «Guion general» (id 0): el de la fase AU, en el ajuste prospects.script. Lo usa todo el que no tenga otro guion publicado.
 *  - Guiones dirigidos (tabla prospect_scripts): para TODOS los agentes, para AGENTES elegidos o para quien llame una LISTA concreta.
 *    Se editan como borrador y se PUBLICAN; cada publicación es una versión (prospect_script_versions) que se puede restaurar.
 *  - Cuál ve cada quien (forUser): guion de la lista que está llamando > guion para él > guion para todos los agentes > general.
 *  - lint(): avisos de buenas prácticas (no bloquean): presentarse con nombre y empresa, aclarar que no se llama del gobierno, precio como estimación,
 *    qué hacer con «no me llame más», largo del mensaje de voz. Mismo formato que el general («# Sección», «- » listas, variables {empresa}…).
 */

declare(strict_types=1);

namespace Captacion\Services;

use Captacion\Clock;
use Captacion\Db;

final class ProspectScripts
{
    public const AUDIENCES = ['all' => 'Todos los agentes', 'callers' => 'Agentes elegidos', 'list' => 'Quien llame una lista'];

    /** @return list<array> guiones dirigidos (sin el general), con su estado */
    public static function all(): array
    {
        return array_map([self::class, 'hydrate'], Db::all('SELECT * FROM prospect_scripts WHERE deleted_at IS NULL ORDER BY status = \'published\' DESC, updated_at DESC, id DESC'));
    }

    public static function find(int $id): ?array
    {
        $r = Db::one('SELECT * FROM prospect_scripts WHERE id = ? AND deleted_at IS NULL', [$id]);
        return $r !== null ? self::hydrate($r) : null;
    }

    private static function hydrate(array $r): array
    {
        $r['id'] = (int) $r['id'];
        $r['callers'] = array_map('intval', Db::decode($r['callers'] ?? null));
        $r['list_id'] = $r['list_id'] !== null ? (int) $r['list_id'] : null;
        $r['version'] = (int) $r['version'];
        return $r;
    }

    private static function text(mixed $v): string
    {
        return trim(str_replace("\r\n", "\n", (string) preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', mb_scrub(is_string($v) ? $v : ''))));
    }

    /**
     * Guarda el borrador (nuevo si $id = 0). No cambia lo que ven los agentes hasta publicar.
     * @return array{ok:bool,msg:string,errors:array<string,string>,id?:int}
     */
    public static function save(int $id, array $in, int $userId): array
    {
        $err = [];
        $name = trim((string) preg_replace('/[^\P{C}]/u', '', mb_substr(is_string($in['name'] ?? null) ? $in['name'] : '', 0, 80)));
        if (mb_strlen($name) < 2) {
            $err['name'] = 'Ponle un nombre (por ejemplo «Flotas grandes»).';
        }
        $en = self::text($in['en'] ?? '');
        $es = self::text($in['es'] ?? '');
        foreach (['en' => $en, 'es' => $es] as $l => $t) {
            if ($t === '') {
                $err[$l] = 'Escribe el guion en ' . (ProspectScript::LANGS[$l]) . '.';
            } elseif (mb_strlen($t) > ProspectScript::MAX) {
                $err[$l] = 'Pasa de ' . ProspectScript::MAX . ' caracteres.';
            }
        }
        $aud = is_string($in['audience'] ?? null) && isset(self::AUDIENCES[$in['audience']]) ? $in['audience'] : 'all';
        $valid = Callers::active();
        $callers = array_values(array_unique(array_filter(array_map('intval', is_array($in['callers'] ?? null) ? $in['callers'] : []), static fn($i) => isset($valid[$i]))));
        $listId = (int) ($in['list_id'] ?? 0);
        if ($aud === 'callers' && !$callers) {
            $err['audience'] = 'Elige al menos un agente.';
        }
        if ($aud === 'list' && (int) Db::value('SELECT COUNT(*) FROM prospect_lists WHERE id = ? AND deleted_at IS NULL AND shared = 1', [$listId]) !== 1) {
            $err['audience'] = 'Elige una lista compartida con los agentes.';
        }
        if ($err) {
            return ['ok' => false, 'msg' => 'Revisa los campos marcados.', 'errors' => $err];
        }
        $row = ['name' => $name, 'body_en' => $en, 'body_es' => $es, 'lang_first' => ($in['lang_first'] ?? 'en') === 'es' ? 'es' : 'en', 'audience' => $aud,
            'callers' => $aud === 'callers' ? $callers : [], 'list_id' => $aud === 'list' ? $listId : null, 'updated_by' => $userId];
        if ($id > 0) {
            if (self::find($id) === null) {
                return ['ok' => false, 'msg' => 'Ese guion no existe.', 'errors' => []];
            }
            Db::update('prospect_scripts', $id, $row);
        } else {
            $id = (int) Db::insert('prospect_scripts', $row + ['status' => 'draft']);
        }
        ActivityLog::record('prospect_script_draft', $userId, 'prospect_script', $id, ['nombre' => $name, 'para' => self::AUDIENCES[$aud]]);
        return ['ok' => true, 'msg' => 'Borrador guardado. Los agentes lo verán cuando lo publiques.', 'errors' => [], 'id' => $id];
    }

    /** Publica el borrador actual como versión nueva. */
    public static function publish(int $id, int $userId): array
    {
        $s = self::find($id);
        if ($s === null) {
            return ['ok' => false, 'msg' => 'Ese guion no existe.'];
        }
        $v = Db::transaction(static function () use ($s, $userId): int {
            $v = (int) Db::value('SELECT COALESCE(MAX(version), 0) FROM prospect_script_versions WHERE script_id = ?', [$s['id']]) + 1;
            Db::insert('prospect_script_versions', ['script_id' => $s['id'], 'version' => $v, 'body_en' => $s['body_en'], 'body_es' => $s['body_es'], 'published_by' => $userId, 'published_at' => Clock::now()]);
            Db::update('prospect_scripts', $s['id'], ['status' => 'published', 'version' => $v, 'published_at' => Clock::now(), 'published_by' => $userId]);
            return $v;
        });
        ActivityLog::record('prospect_script_publish', $userId, 'prospect_script', $id, ['nombre' => $s['name'], 'version' => $v, 'para' => self::AUDIENCES[$s['audience']] ?? $s['audience']]);
        return ['ok' => true, 'msg' => 'Guion «' . $s['name'] . '» publicado (versión ' . $v . '). Los agentes lo ven en su próxima llamada.'];
    }

    /** Deja de usarse (vuelve a borrador): los agentes pasan al siguiente guion que les aplique. */
    public static function unpublish(int $id, int $userId): array
    {
        $s = self::find($id);
        if ($s === null || $s['status'] !== 'published') {
            return ['ok' => false, 'msg' => 'Ese guion no está publicado.'];
        }
        Db::update('prospect_scripts', $id, ['status' => 'draft']);
        ActivityLog::record('prospect_script_unpublish', $userId, 'prospect_script', $id, ['nombre' => $s['name']]);
        return ['ok' => true, 'msg' => 'Guion retirado: los agentes vuelven a ver el guion que les toque.'];
    }

    public static function delete(int $id, int $userId): array
    {
        $s = self::find($id);
        if ($s === null) {
            return ['ok' => false, 'msg' => 'Ese guion no existe.'];
        }
        Db::update('prospect_scripts', $id, ['deleted_at' => Clock::now(), 'status' => 'draft']);
        ActivityLog::record('prospect_script_delete', $userId, 'prospect_script', $id, ['nombre' => $s['name']]);
        return ['ok' => true, 'msg' => 'Guion «' . $s['name'] . '» borrado.'];
    }

    /** ¿El borrador tiene cambios sin publicar? (true si nunca se publicó) */
    public static function dirty(array $s): bool
    {
        if ((int) $s['version'] === 0) {
            return true;
        }
        $v = Db::one('SELECT body_en, body_es FROM prospect_script_versions WHERE script_id = ? AND version = ?', [(int) $s['id'], (int) $s['version']]);
        return $v === null || $v['body_en'] !== $s['body_en'] || $v['body_es'] !== $s['body_es'];
    }

    /** @return list<array{version:int,published_at:string,by:?string}> */
    public static function versions(int $id): array
    {
        return array_map(static fn($r) => ['version' => (int) $r['version'], 'published_at' => (string) $r['published_at'], 'by' => $r['by']],
            Db::all('SELECT v.version, v.published_at, u.name AS `by` FROM prospect_script_versions v LEFT JOIN users u ON u.id = v.published_by WHERE v.script_id = ? ORDER BY v.version DESC LIMIT 30', [$id]));
    }

    /** Copia una versión publicada al borrador (después hay que publicar). */
    public static function restore(int $id, int $version, int $userId): array
    {
        $v = Db::one('SELECT * FROM prospect_script_versions WHERE script_id = ? AND version = ?', [$id, $version]);
        if ($v === null || self::find($id) === null) {
            return ['ok' => false, 'msg' => 'Esa versión no existe.'];
        }
        Db::update('prospect_scripts', $id, ['body_en' => $v['body_en'], 'body_es' => $v['body_es'], 'updated_by' => $userId]);
        ActivityLog::record('prospect_script_restore', $userId, 'prospect_script', $id, ['version' => $version]);
        return ['ok' => true, 'msg' => 'Versión ' . $version . ' copiada al borrador. Publica para que la vean los agentes.'];
    }

    /**
     * Guion que ve este usuario (con la lista que está llamando, si hay). Con el formato de ProspectScript::get() más nombre y versión.
     * @return array{en:string,es:string,lang:string,name:string,version:int,id:int}
     */
    public static function forUser(array $user, ?int $listId = null): array
    {
        $pub = Db::all("SELECT * FROM prospect_scripts WHERE status = 'published' AND deleted_at IS NULL ORDER BY published_at DESC, id DESC");
        $pick = null;
        foreach ([
            static fn($s) => $listId !== null && $s['audience'] === 'list' && (int) $s['list_id'] === $listId,
            static fn($s) => ($user['role'] ?? '') === 'caller' && $s['audience'] === 'callers' && in_array((int) $user['id'], array_map('intval', Db::decode($s['callers'])), true),
            static fn($s) => $s['audience'] === 'all',
        ] as $rule) {
            foreach ($pub as $s) {
                if ($rule($s)) {
                    $pick = $s;
                    break 2;
                }
            }
        }
        if ($pick === null) {
            return ProspectScript::get() + ['name' => 'Guion general', 'version' => 0, 'id' => 0];
        }
        // Los agentes leen SIEMPRE la versión publicada: el borrador que se esté editando no les cambia nada hasta publicar.
        $v = Db::one('SELECT body_en, body_es FROM prospect_script_versions WHERE script_id = ? AND version = ?', [(int) $pick['id'], (int) $pick['version']]) ?? $pick;
        return ['en' => (string) $v['body_en'], 'es' => (string) $v['body_es'], 'lang' => (string) $pick['lang_first'], 'name' => (string) $pick['name'], 'version' => (int) $pick['version'], 'id' => (int) $pick['id']];
    }

    /**
     * Avisos de buenas prácticas para un texto (no bloquean). Basados en docs/prospeccion-en-frio.md y la regla de solo afirmar lo que NorthStar hace hoy.
     * @return list<string>
     */
    public static function lint(string $text, string $lang): array
    {
        $t = mb_strtolower($text);
        $w = [];
        if (!str_contains($t, '{agente}')) {
            $w[] = 'Que el agente diga su nombre: añade {agente} al saludo.';
        }
        if (!str_contains($t, 'northstar')) {
            $w[] = 'Que diga para quién llama: menciona NorthStar Freight Solutions.';
        }
        if (!preg_match($lang === 'es' ? '/no (le )?llamo de fmcsa|no llamo del gobierno|ninguna oficina del gobierno/u' : '/not calling from fmcsa|any government/u', $t)) {
            $w[] = 'Aclara que no llama de FMCSA ni del gobierno (evita que suene a estafa).';
        }
        if (preg_match('/\$\s?\d|\d\s?%/u', $t) && !preg_match('/estimat|estimaci/u', $t)) {
            $w[] = 'Si das precios, di que son estimaciones (no precios fijos).';
        }
        if (!preg_match($lang === 'es' ? '/no llamar m[aá]s|no me vuelva a llamar/u' : "/don't call|do not call|no llamar m/u", $t)) {
            $w[] = 'Incluye qué hacer si piden que no los llamen: marcar «No llamar más» antes de colgar.';
        }
        if (preg_match('/garantiz|guarantee/u', $t)) {
            $w[] = 'Evita prometer o garantizar ingresos o cargas.';
        }
        return $w;
    }
}
