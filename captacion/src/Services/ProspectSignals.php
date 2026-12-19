<?php
/**
 * Fase BG: otras fuentes diarias de prospectos, de los mismos datos abiertos de FMCSA (data.transportation.gov, Socrata), además de las autoridades recién concedidas
 * (ProspectImport). Probadas contra la API real el 2026-12-19 (volúmenes de los 30 días anteriores, carga de propiedad):
 *
 *   pending     Solicitudes en trámite: AuthHist `yu5v-wbh6` con op_auth_status = Pending (razones «Initial Status» y «Published to FMCSA Register»), ~9.000 al mes.
 *               El carrier pidió su autoridad y aún no la tiene: se le llama antes que quien espera la concesión. Incluye empresas con USDOT antiguo que piden una
 *               autoridad nueva (por eso pasan los mismos filtros de flota, estado y carga). Se comprueba que su último estado siga siendo Pending.
 *   reinstated  Autoridades reactivadas: AuthHist con op_auth_status = Active y razón «Reinstated» o «Reinstated - insurance coverage restored», ~3.200 al mes.
 *               Se EXCLUYEN las reactivaciones administrativas de FMCSA («legacy … consolidation corrected (MOTUS Issue #220)», «… reversed (MOTUS Issue #295-1)»):
 *               son correcciones del sistema, no carriers que vuelven a rodar.
 *   inspection  Inspecciones en carretera: dataset `fx4q-ay7w` «Vehicle Inspection File» (dot_number, insp_date), ~24.000 a la semana, con unos 2 días de retraso.
 *               Solo entran carriers con autoridad de carga ACTIVA concedida hace INSP_MAX_AGE_MONTHS meses o menos. La inspección prueba que están rodando;
 *               el guion NUNCA la menciona (se avisa al agente en la ficha).
 *
 * Cada fuente tiene su interruptor y su tope diario (ProspectConfig: src_*, cap_*), su ventana (LOOKBACK días la primera vez; luego desde la última corrida completa
 * menos OVERLAP_DAYS, 7 días: el censo de una solicitud nueva tarda) y su cursor; corre una vez al día desde las 6:00 a. m. ET desde el mismo cron que las concesiones (cron/fmcsa_daily.php) y, si se acaba el
 * tiempo, sigue a la hora siguiente. Los candidatos pasan por ProspectImport::ingest: mismos filtros y descartes (no llamar, ya es lead, teléfono repetido…).
 */

declare(strict_types=1);

namespace Captacion\Services;

use Captacion\Clock;
use Captacion\Db;
use Captacion\Env;

final class ProspectSignals
{
    public const INSPECTIONS_DATASET = 'fx4q-ay7w';
    public const STATE_KEY = 'prospects.signals';
    public const INSP_MAX_AGE_MONTHS = 24;
    public const OVERLAP_DAYS = 7;   // el censo de una solicitud nueva llega días después: se vuelve a mirar una semana
    /** clave => [fuente en prospects_fmcsa, nombre, días de la primera ventana, descripción corta] */
    public const KINDS = [
        'pending'    => ['fmcsa_pending', 'Solicitudes en trámite', 14, 'Carriers que acaban de pedir su autoridad y todavía no la tienen activa.'],
        'reinstated' => ['fmcsa_reinstated', 'Autoridades reactivadas', 30, 'Carriers que vuelven a operar tras una suspensión (por ejemplo, recuperaron el seguro).'],
        'inspection' => ['fmcsa_inspection', 'Inspecciones en carretera', 7, 'Carriers con autoridad de 24 meses o menos que acaban de pasar una inspección: están rodando.'],
    ];
    /** Razones de reactivación que son una señal real (en mayúsculas). */
    public const REINSTATED_REASONS = ['REINSTATED', 'REINSTATED - INSURANCE COVERAGE RESTORED'];
    /** Descartes propios de estas fuentes (se suman a ProspectImport::REASONS). */
    public const REASONS = [
        'not_pending'   => 'Ya no está en trámite',
        'no_authority'  => 'Sin autoridad de carga activa',
        'old_authority' => 'Autoridad de más de 24 meses',
    ];

    public static function sourceOf(string $kind): string
    {
        return self::KINDS[$kind][0];
    }

    /** @return array<string,array> estado por fuente */
    public static function state(): array
    {
        $s = Settings::get(self::STATE_KEY, []);
        return is_array($s) ? $s : [];
    }

    /** La próxima corrida de esas fuentes vuelve a mirar su ventana inicial completa (tras cambiar los filtros). */
    public static function resetWindow(): void
    {
        $all = self::state();
        foreach ($all as $k => $st) {
            if (is_array($st)) {
                $all[$k]['complete_until'] = null;
            }
        }
        Settings::set(self::STATE_KEY, $all);
    }

    /** Fuentes encendidas en la configuración. @return list<string> */
    public static function enabled(array $cfg): array
    {
        return array_values(array_filter(array_keys(self::KINDS), static fn(string $k): bool => !empty($cfg['src_' . $k])));
    }

    /**
     * Lo que llama el cron cada hora, tras las concesiones. @return array<string,array{status:string,run:?array}>
     * @param array{force?:bool,max_seconds?:int,max_pages?:int,page_size?:int,client?:SocrataClient,only?:list<string>} $o
     */
    public static function tick(?int $now = null, array $o = []): array
    {
        $now ??= Clock::time();
        $cfg = ProspectConfig::get();
        $out = [];
        if (!$cfg['enabled'] && empty($o['force'])) {
            return $out;
        }
        $today = ProspectImport::etDate($now);
        $hour = (int) (new \DateTimeImmutable('@' . $now))->setTimezone(new \DateTimeZone('America/New_York'))->format('G');
        $client = $o['client'] ?? new SocrataClient();
        $t0 = microtime(true);
        $budget = (int) ($o['max_seconds'] ?? Env::int('FMCSA_MAX_SECONDS', 40));
        foreach (self::enabled($cfg) as $kind) {
            if (isset($o['only']) && !in_array($kind, $o['only'], true)) {
                continue;
            }
            $all = self::state();
            $run = is_array($all[$kind] ?? null) ? $all[$kind] : null;
            $open = $run !== null && empty($run['finished']);
            if ($open && ($run['day'] ?? '') !== $today) {
                $open = !($hour >= ProspectImport::START_HOUR_ET || !empty($o['force']));
            }
            if (!$open) {
                if ($run !== null && ($run['day'] ?? '') === $today && !empty($run['finished']) && empty($o['force'])) {
                    $out[$kind] = ['status' => 'done', 'run' => $run];
                    continue;
                }
                if ($hour < ProspectImport::START_HOUR_ET && empty($o['force'])) {
                    $out[$kind] = ['status' => 'waiting', 'run' => $run];
                    continue;
                }
                $run = self::newRun($kind, $now, $today, $run);
            }
            $left = $budget - (int) (microtime(true) - $t0);
            if ($left <= 0) {
                $out[$kind] = ['status' => 'later', 'run' => $run];
                self::save($kind, $run);
                continue;
            }
            $out[$kind] = self::work($kind, $run, $cfg, $now, $today, ['max_seconds' => $left, 'client' => $client] + $o);
        }
        return $out;
    }

    private static function newRun(string $kind, int $now, string $today, ?array $prev): array
    {
        $since = (new \DateTimeImmutable($today . ' 00:00:00', new \DateTimeZone('America/New_York')))->modify('-' . self::KINDS[$kind][2] . ' days')->format('Ymd');
        $cu = is_array($prev) && is_string($prev['complete_until'] ?? null) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $prev['complete_until']) === 1 ? $prev['complete_until'] : null;
        if ($cu !== null) {
            $back = (new \DateTimeImmutable($cu . ' 00:00:00', new \DateTimeZone('America/New_York')))->modify('-' . self::OVERLAP_DAYS . ' days')->format('Ymd');
            $since = max($since, $back);
        }
        return ['day' => $today, 'since' => $since, 'cursor' => null, 'finished' => false, 'capped' => false, 'started_at' => Clock::at($now), 'updated_at' => Clock::at($now),
            'pages' => 0, 'requests' => 0, 'error' => null, 'complete_until' => $cu,
            'counters' => ['read' => 0, 'new' => 0] + array_fill_keys(array_keys(ProspectImport::REASONS), 0) + array_fill_keys(array_keys(self::REASONS), 0)];
    }

    private static function save(string $kind, array $run): void
    {
        $all = self::state();
        $all[$kind] = $run;
        Settings::set(self::STATE_KEY, $all);
    }

    /** Parámetros SoQL de una página de la fuente (público: lo usan las pruebas). */
    public static function pageParams(string $kind, string $since, ?array $cursor, int $limit): array
    {
        $esc = static fn(string $s): string => str_replace("'", "''", $s);
        if ($kind === 'inspection') {
            $where = "insp_date>='" . $esc($since) . "'";
            if ($cursor !== null) {
                $where .= " AND (insp_date<'" . $esc($cursor['d']) . "' OR (insp_date='" . $esc($cursor['d']) . "' AND inspection_id>'" . $esc($cursor['k']) . "'))";
            }
            return ['$select' => 'dot_number,insp_date,inspection_id', '$where' => $where, '$order' => 'insp_date DESC,inspection_id ASC', '$limit' => (string) $limit];
        }
        $where = "op_auth_type='" . ProspectImport::AUTH_TYPE . "' AND status_change_date>='" . $esc($since) . "' AND "
            . ($kind === 'pending' ? "op_auth_status='Pending'"
                : "op_auth_status='Active' AND upper(reason) in (" . implode(',', array_map(static fn($r) => "'" . $esc($r) . "'", self::REINSTATED_REASONS)) . ')');
        if ($cursor !== null) {
            $where .= " AND (status_change_date<'" . $esc($cursor['d']) . "' OR (status_change_date='" . $esc($cursor['d']) . "' AND docket_number>'" . $esc($cursor['k']) . "'))";
        }
        return ['$select' => 'docket_number,usdot_number,status_change_date', '$where' => $where, '$order' => 'status_change_date DESC,docket_number ASC', '$limit' => (string) $limit];
    }

    /** Historial de autoridad de carga de varios USDOT (para comprobar el estado actual y la fecha de concesión). */
    public static function historyParams(array $usdots): array
    {
        $in = implode(',', array_map(static fn($u) => "'" . preg_replace('/\D/', '', (string) $u) . "'", $usdots));
        return ['$select' => 'docket_number,usdot_number,op_auth_status,reason,status_change_date', '$where' => "op_auth_type='" . ProspectImport::AUTH_TYPE . "' AND usdot_number in (" . $in . ')',
            '$order' => 'status_change_date DESC,docket_number ASC', '$limit' => (string) max(50, count($usdots) * 20)];
    }

    private static function work(string $kind, array $run, array $cfg, int $now, string $today, array $o): array
    {
        /** @var SocrataClient $client */
        $client = $o['client'];
        $pageSize = max(2, min(500, (int) ($o['page_size'] ?? Env::int('FMCSA_PAGE_SIZE', 200))));
        $maxPages = (int) ($o['max_pages'] ?? 0);
        $maxSeconds = (int) $o['max_seconds'];
        $cap = (int) ($cfg['cap_' . $kind] ?? 0);
        $dataset = $kind === 'inspection' ? self::INSPECTIONS_DATASET : ProspectImport::GRANTS_DATASET;
        $t0 = microtime(true);
        $pages = 0;
        $c = &$run['counters'];
        $reqStart = $client->requests;
        $status = 'ran';
        $run['error'] = null;
        try {
            while (true) {
                if (microtime(true) - $t0 > $maxSeconds || ($maxPages > 0 && $pages >= $maxPages)) {
                    break;
                }
                $pages++;
                $rows = $client->query($dataset, self::pageParams($kind, (string) $run['since'], $run['cursor'], $pageSize));
                $run['pages']++;
                if (!$rows) {
                    $run['finished'] = true;
                    break;
                }
                $last = $rows[count($rows) - 1];
                $stop = self::processPage($kind, $rows, $client, $cfg, $today, $cap, $c);
                $run['cursor'] = $kind === 'inspection' ? ['d' => (string) ($last['insp_date'] ?? ''), 'k' => (string) ($last['inspection_id'] ?? '')]
                    : ['d' => (string) ($last['status_change_date'] ?? ''), 'k' => (string) ($last['docket_number'] ?? '')];
                if ($stop) {
                    $run['finished'] = true;
                    $run['capped'] = true;
                    break;
                }
                if (count($rows) < $pageSize) {
                    $run['finished'] = true;
                    break;
                }
                usleep(150000);
            }
        } catch (SocrataUnavailable $e) {
            $status = 'error';
            $run['error'] = mb_substr(Storage::redact($e->getMessage()), 0, 240);
            Integrations::record('socrata', false, $e->getMessage());
        }
        unset($c);
        $run['requests'] = (int) ($run['requests'] ?? 0) + ($client->requests - $reqStart);
        $run['updated_at'] = Clock::at($now);
        if (!empty($run['finished'])) {
            $run['finished_at'] = Clock::now();
            if (!$run['capped'] && $run['error'] === null) {
                $run['complete_until'] = $today;
            }
        }
        self::save($kind, $run);
        ActivityLog::record($status === 'error' ? 'prospects_run_error' : 'prospects_run', null, 'prospects', $today, [
            'source' => self::sourceOf($kind), 'finished' => !empty($run['finished']), 'capped' => $run['capped'], 'pages' => $run['pages'], 'counters' => $run['counters'], 'error' => $run['error'],
        ]);
        return ['status' => $status, 'run' => $run];
    }

    /** @param list<array<string,mixed>> $rows @return bool true si se alcanzó el tope diario de la fuente */
    private static function processPage(string $kind, array $rows, SocrataClient $client, array $cfg, string $today, int $cap, array &$c): bool
    {
        // Una entrada por USDOT con la señal más reciente de la página (las filas vienen de la más nueva a la más vieja).
        $byDot = [];
        foreach ($rows as $r) {
            $c['read']++;
            $dot = ltrim(preg_replace('/\D/', '', (string) ($r[$kind === 'inspection' ? 'dot_number' : 'usdot_number'] ?? '')) ?? '', '0');
            $d = substr((string) ($r[$kind === 'inspection' ? 'insp_date' : 'status_change_date'] ?? ''), 0, 8);
            if ($dot === '' || strlen($dot) > 8 || preg_match('/^\d{8}$/', $d) !== 1 || isset($byDot[$dot])) {
                continue;
            }
            $byDot[$dot] = ['usdot' => $dot, 'docket' => substr(preg_replace('/[^A-Za-z0-9]/', '', (string) ($r['docket_number'] ?? '')) ?? '', 0, 20), 'date' => '', 'signal' => $d];
        }
        if (!$byDot) {
            return false;
        }
        // Lo ya conocido no gasta consultas a FMCSA (ingest lo vuelve a comprobar).
        $dots = array_map('strval', array_keys($byDot));
        $in = implode(',', array_fill(0, count($dots), '?'));
        $known = array_flip(array_column(Db::all("SELECT usdot FROM prospects_fmcsa WHERE usdot IN ($in)", $dots), 'usdot'));
        $isLead = array_flip(array_column(Db::all("SELECT usdot FROM leads WHERE deleted_at IS NULL AND usdot IN ($in)", $dots), 'usdot'));
        foreach ($dots as $dot) {
            if (isset($known[$dot])) {
                $c['known']++;
                unset($byDot[$dot]);
            } elseif (isset($isLead[$dot])) {
                $c['already_lead']++;
                unset($byDot[$dot]);
            }
        }
        if (!$byDot) {
            return false;
        }
        // Estado actual y última concesión de cada USDOT.
        $hist = [];
        foreach (array_chunk(array_map('strval', array_keys($byDot)), 50) as $chunk) {
            foreach ($client->query(ProspectImport::GRANTS_DATASET, self::historyParams($chunk)) as $h) {
                $hist[ltrim((string) ($h['usdot_number'] ?? ''), '0')][] = $h;
            }
        }
        $minGrant = (new \DateTimeImmutable($today . ' 00:00:00', new \DateTimeZone('America/New_York')))->modify('-' . self::INSP_MAX_AGE_MONTHS . ' months')->format('Ymd');
        foreach ($byDot as $dot => $g) {
            $rowsH = $hist[$dot] ?? [];
            usort($rowsH, static fn($a, $b) => strcmp((string) ($b['status_change_date'] ?? ''), (string) ($a['status_change_date'] ?? '')));
            $latest = $rowsH[0] ?? null;
            $granted = null;
            $docket = $g['docket'];
            foreach ($rowsH as $h) {
                if (strtoupper((string) ($h['reason'] ?? '')) === 'GRANTED') {
                    $granted = substr((string) $h['status_change_date'], 0, 8);
                    $docket = $docket !== '' ? $docket : substr(preg_replace('/[^A-Za-z0-9]/', '', (string) ($h['docket_number'] ?? '')) ?? '', 0, 20);
                    break;
                }
            }
            $st = (string) ($latest['op_auth_status'] ?? '');
            $drop = match ($kind) {
                'pending'    => $st !== 'Pending' ? 'not_pending' : null,
                'reinstated' => $st !== 'Active' ? 'no_authority' : null,
                default      => $st !== 'Active' || $granted === null ? 'no_authority' : ($granted < $minGrant ? 'old_authority' : null),
            };
            if ($drop !== null) {
                $c[$drop]++;
                unset($byDot[$dot]);
                continue;
            }
            $byDot[$dot]['date'] = $kind === 'pending' ? '' : (string) $granted;
            $byDot[$dot]['docket'] = $docket;
        }
        return ProspectImport::ingest($byDot, $client, $cfg, $today, $c, self::sourceOf($kind), $cap);
    }
}
