<?php
use Captacion\Services\Catalog;
use Captacion\Services\Fmt;
use Captacion\Services\LeadQuery;
use Captacion\Services\UsStates;
use Captacion\Ui;

/**
 * Filtros compartidos por la Lista, la Tabla, el Calendario y la Cronología (Q5c; fase AR: una sola barra con la búsqueda a la vista y el resto en el panel «Filtros», que se aplica al elegir; fase BB: temperatura, perfil, etapa, fuente, equipo, estado e idioma admiten varias opciones y se aplican al cerrar el panel).
 * Variables: $f (filtros validos), $facets (fuentes y estados presentes), $fa = ['path' => ruta de la pantalla, 'keep' => parámetros que no son filtros y se conservan (orden, página, modo…), 'temp' => bool (con selector de temperatura; la Lista y la Tabla lo tienen en pestañas)].
 */
$keep = $fa['keep'] ?? [];
$srcOpts = [];
foreach (array_unique(array_merge($facets['sources'], LeadQuery::vals($f, 'src'))) as $k) {
    $srcOpts[$k] = Catalog::source($k);
}
$usOpts = [];
foreach (array_unique(array_merge($facets['states'], LeadQuery::vals($f, 'us'))) as $k) {
    $usOpts[$k] = $k . ' · ' . (UsStates::NAMES[$k] ?? '');
}
ksort($usOpts);
$withTemp = !empty($fa['temp']);
$nFilters = count($withTemp ? $f : array_diff_key($f, ['t' => 1]));
$nPanel = count(array_diff_key($f, ['q' => 1, 't' => $withTemp ? 0 : 1, 'nt' => 1, 'op' => 1, 'hs' => 1, 'fl' => 1, 'sla' => 1]));
$ymd = static function (string $v): string { $d = \DateTimeImmutable::createFromFormat('!Y-m-d', $v); return $d ? Fmt::dayLabel($d) . ' ' . $d->format('Y') : $v; };
$each = static fn(string $v, callable $fn): string => implode(', ', array_map(static fn($x) => (string) $fn($x), explode(',', $v)));   // fase BB: filtros de varias opciones
$chipLabels = [
    't' => static fn($v) => 'Temperatura: ' . $each($v, static fn($x) => Catalog::label(Catalog::TEMPS, $x)),
    'pf' => static fn($v) => 'Perfil: ' . $each($v, static fn($x) => Catalog::label(Catalog::PROFILES, $x)), 'src' => static fn($v) => 'Fuente: ' . $each($v, [Catalog::class, 'source']), 'st' => static fn($v) => 'Etapa: ' . $each($v, [Catalog::class, 'stageAny']),
    'eq' => static fn($v) => 'Equipo: ' . $each($v, static fn($x) => Catalog::label(Catalog::EQUIPMENT, $x)), 'us' => static fn($v) => 'Estado: ' . str_replace(',', ', ', (string) $v), 'lg' => static fn($v) => 'Idioma: ' . $each($v, static fn($x) => Catalog::label(Catalog::LANGS, $x)),
    'from' => static fn($v) => 'Desde el ' . $ymd($v), 'to' => static fn($v) => 'Hasta el ' . $ymd($v), 'q' => static fn($v) => 'Texto: «' . $v . '»', 'ct' => static fn() => 'Sin contactar', 'fl' => static fn($v) => $v === 'review_queue' ? 'Por revisar' : (str_starts_with((string) $v, 'tag:') ? 'Etiqueta: ' . substr((string) $v, 4) : 'FMCSA pendiente'), 'nt' => static fn() => 'Sin tarea abierta', 'op' => static fn() => 'Solo abiertos', 'hs' => static fn() => 'Presentados sin respuesta',
    'sla' => static fn() => 'SLA vencido',
    'rs' => static fn($v) => 'Responsable: ' . ($v === 'me' ? 'yo' : ($v === 'none' ? 'sin asignar' : (($facets['admins'][(int) $v] ?? null) ?? 'otra persona'))),
];
?>
<form class="fbar lbar" id="filters" method="get" action="<?= $e($fa['path']) ?>" aria-label="Buscar y filtrar leads" data-fclean>
  <?php foreach (['nt', 'op', 'hs', 'fl', 'sla'] as $hk): if (isset($f[$hk])): ?><input type="hidden" name="<?= $e($hk) ?>" value="<?= $e($f[$hk]) ?>"><?php endif; endforeach; ?>
  <?php foreach ($keep as $k => $kv): if ($kv !== null && $kv !== ''): ?><input type="hidden" name="<?= $e($k) ?>" value="<?= $e($kv) ?>"><?php endif; endforeach; ?>
  <label class="fbar__q"><span class="sr">Buscar leads</span><div class="inp"><?= Ui::icon('search') ?><input type="search" name="q" value="<?= $e($f['q'] ?? '') ?>" placeholder="Nombre, teléfono, correo o USDOT" maxlength="100"></div></label>
  <div class="fpop fpop--wide<?= $nPanel > 0 ? ' has-on' : '' ?>" data-fpop data-right>
    <button class="btn btn--secondary fpop__b" type="button" aria-expanded="false" aria-controls="filters-p"><?= Ui::icon('filter') ?><span class="btn__t">Filtros</span><?= $nPanel > 0 ? '<b class="badge">' . $e($nPanel) . '</b>' : '' ?></button>
    <div class="fpop__p" id="filters-p" role="group" aria-label="Filtros de los leads">
      <?= Ui::multi('t', 'Temperatura', Catalog::TEMPS, LeadQuery::vals($f, 't')) ?><?php /* fase BB: también en Lista y Tabla (allí las pestañas marcan todas las temperaturas elegidas) */ ?>
      <?= Ui::multi('pf', 'Perfil', Catalog::PROFILES, LeadQuery::vals($f, 'pf'), 'Todos') ?>
      <?= Ui::multi('st', 'Etapa', Catalog::allStages(), LeadQuery::vals($f, 'st')) ?>
      <label class="field"><span>Responsable</span><select name="rs"><option value="">Todos</option><option value="me"<?= ($f['rs'] ?? '') === 'me' ? ' selected' : '' ?>>Mis leads</option><option value="none"<?= ($f['rs'] ?? '') === 'none' ? ' selected' : '' ?>>Sin asignar</option><?php foreach (($facets['admins'] ?? []) as $k => $l): ?><option value="<?= $e($k) ?>"<?= ($f['rs'] ?? '') === (string) $k ? ' selected' : '' ?>><?= $e($l) ?></option><?php endforeach; ?></select></label>
      <?= Ui::multi('src', 'Fuente', $srcOpts, LeadQuery::vals($f, 'src')) ?>
      <?= Ui::multi('eq', 'Equipo', Catalog::EQUIPMENT, LeadQuery::vals($f, 'eq'), 'Todos') ?>
      <?= Ui::multi('us', 'Estado (EE. UU.)', $usOpts, LeadQuery::vals($f, 'us'), 'Todos', [], true) ?>
      <?= Ui::multi('lg', 'Idioma', Catalog::LANGS, LeadQuery::vals($f, 'lg'), 'Todos') ?>
      <label class="field"><span>Llegó desde (<?= $e(Fmt::zone()) ?>)</span><input type="date" lang="es" name="from" value="<?= $e($f['from'] ?? '') ?>"></label>
      <label class="field"><span>Llegó hasta (<?= $e(Fmt::zone()) ?>)</span><input type="date" lang="es" name="to" value="<?= $e($f['to'] ?? '') ?>"></label>
      <label class="check check--f"><input type="checkbox" name="ct" value="none"<?= isset($f['ct']) ? ' checked' : '' ?>><span>Solo sin contactar</span></label>
      <div class="filters__a"><button class="btn btn--secondary btn--sm" type="submit" data-apply><span class="btn__t">Aplicar</span></button><?php if ($nFilters > 0 || isset($f['t'])): ?><a class="btn btn--ghost btn--sm" href="<?= $e($fa['path'] . Ui::qs($keep)) ?>">Quitar filtros</a><?php endif; ?></div>
    </div>
  </div>
</form>

<?php if ($nFilters > 0): ?>
<ul class="chips lchips" aria-label="Filtros activos">
  <?php foreach ($withTemp ? $f : array_diff_key($f, ['t' => 1]) as $k => $v): ?>
    <li><a class="fchip" href="<?= $e($fa['path'] . Ui::qs(array_merge(array_diff_key($f, [$k => 1]), $keep))) ?>" aria-label="Quitar filtro <?= $e($chipLabels[$k]($v)) ?>"><?= $e($chipLabels[$k]($v)) ?><?= Ui::icon('x') ?></a></li>
  <?php endforeach; ?>
  <?php if ($nFilters > 1): ?><li><a class="link" href="<?= $e($fa['path'] . Ui::qs(array_merge($withTemp || !isset($f['t']) ? [] : ['t' => $f['t']], $keep))) ?>">Quitar todos</a></li><?php endif; ?>
</ul>
<?php endif; ?>
