<?php
use Captacion\Services\Fmt;
use Captacion\Services\ProspectLists;
use Captacion\Services\Prospects;
use Captacion\Ui;

/**
 * Fase BD: listas de llamada guardadas («tableros» de quien llama) y «Mi día».
 * Variables: $lists, $listCounts, $activeList, $myDay, $qsBase, $f, $isStaff, $isAgent
 */
$lists = $lists ?? [];
$lst = $activeList ?? null;
$cnt = $listCounts ?? [];
$day = $myDay ?? ['agenda' => [], 'log' => []];
$saveQs = ltrim(Ui::qs(array_diff_key($qsBase, ['l' => 1, 'per' => 1, 'page' => 1])), '?');
$nm = static fn(array $r): string => Fmt::company((string) (($r['dba'] ?? '') !== '' ? $r['dba'] : ($r['legal_name'] ?? '')));
?>
<section class="plists" aria-label="Listas de llamada">
  <div class="plists__bar">
    <span class="plists__k">Listas</span>
    <a class="ptab<?= $lst === null ? ' is-on' : '' ?>" href="/prospectos"<?= $lst === null ? ' aria-current="page"' : '' ?>>Todos</a>
    <?php foreach ($lists as $l): $c = $cnt[$l['id']] ?? ['total' => 0, 'now' => 0]; $on = $lst !== null && (int) $lst['id'] === $l['id']; ?>
    <a class="ptab<?= $on ? ' is-on' : '' ?>" href="/prospectos?l=<?= $e($l['id']) ?>"<?= $on ? ' aria-current="page"' : '' ?> title="<?= $e(ProspectLists::describe($l['filters']) . ($l['shared'] ? ' · compartida' . ($l['owner'] !== '' ? ' por ' . $l['owner'] : '') : '')) ?>"><?= $e($l['name']) ?><span class="ptab__n" aria-label="<?= $e($c['now'] . ' llamables ahora de ' . $c['total']) ?>"><?= $e(Fmt::num($c['now'])) ?>/<?= $e(Fmt::num($c['total'])) ?></span></a>
    <?php endforeach; ?>
    <?php if (count(array_filter($lists, static fn($l) => $l['mine'])) < ProspectLists::MAX_PER_USER): ?>
    <button class="btn btn--ghost btn--sm" type="button" data-open="#pl-save"><?= Ui::icon('plus') ?><span class="btn__t">Guardar como lista</span></button>
    <?php endif; ?>
  </div>
  <?php if ($lst !== null): ?>
  <div class="plists__on">
    <p><b><?= $e($lst['name']) ?></b> · <?= $e(ProspectLists::describe($lst['filters'])) ?><?= $lst['shared'] ? ' · <span class="muted">compartida con los agentes</span>' : '' ?></p>
    <?php if ($lst['mine'] || !empty($isStaff)): ?>
    <form method="post" action="/prospectos/listas/<?= $e($lst['id']) ?>"><input type="hidden" name="_csrf" value="<?= $e($csrf) ?>"><button class="btn btn--ghost btn--sm" type="submit" data-confirm="La lista «<?= $e($lst['name']) ?>» se borra. Los prospectos y sus llamadas no cambian." data-confirm-title="¿Borrar la lista?" data-confirm-label="Borrar lista" data-confirm-danger>Borrar lista</button></form>
    <?php endif; ?>
  </div>
  <?php endif; ?>
</section>

<?php if ($day['agenda'] || $day['log']): ?>
<details class="myday card"<?= $day['agenda'] ? ' open' : '' ?>>
  <summary><span class="myday__t">Mi día</span><span class="muted"><?= $e(Fmt::num(count($day['agenda']))) ?> rellamadas pendientes · <?= $e(Fmt::num(count($day['log']))) ?> llamadas registradas hoy</span></summary>
  <div class="myday__g">
    <div>
      <h2 class="myday__h">Rellamadas de hoy</h2>
      <?php if ($day['agenda']): ?>
      <ul class="myday__l">
        <?php foreach ($day['agenda'] as $r): $late = strtotime((string) $r['next_call_at'] . ' UTC') < ($now ?? time()); ?>
        <li><a href="/prospectos?q=<?= $e(rawurlencode((string) $r['usdot'])) ?>&amp;tab=all"><?= $e($nm($r)) ?></a><span class="muted"><?= $e(Prospects::STATUSES[$r['status']] ?? $r['status']) ?> · <?= $late ? 'vencida desde el ' . $e(Fmt::date((string) $r['next_call_at'])) : $e(Prospects::localLabel((string) $r['state'], (string) $r['next_call_at'])) ?></span></li>
        <?php endforeach; ?>
      </ul>
      <?php else: ?><p class="muted">No tienes rellamadas para hoy.</p><?php endif; ?>
    </div>
    <div>
      <h2 class="myday__h">Tus llamadas de hoy</h2>
      <?php if ($day['log']): ?>
      <ul class="myday__l">
        <?php foreach ($day['log'] as $r): ?>
        <li><a href="/prospectos?q=<?= $e(rawurlencode((string) $r['usdot'])) ?>&amp;tab=all"><?= $e($nm($r)) ?></a><span class="muted"><?= $e(Prospects::RESULTS[$r['result']] ?? $r['result']) ?> · <?= $e(Fmt::dateTime((string) $r['created_at'], false)) ?></span></li>
        <?php endforeach; ?>
      </ul>
      <?php else: ?><p class="muted">Aún no registras llamadas hoy.</p><?php endif; ?>
    </div>
  </div>
</details>
<?php endif; ?>

<dialog class="dlg" id="pl-save" aria-labelledby="pl-save-t">
  <form method="post" action="/prospectos/listas">
    <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
    <input type="hidden" name="qs" value="<?= $e($saveQs) ?>">
    <div class="dlg__h"><h2 class="dlg__t" id="pl-save-t">Guardar como lista de llamada</h2><button class="icon-btn icon-btn--sm" type="button" data-close aria-label="Cerrar"><?= Ui::icon('x') ?></button></div>
    <p class="dlg__m">Guarda los filtros de ahora<?= $saveQs !== '' ? ' (' . $e(ProspectLists::describe($f)) . ')' : '' ?> con un nombre. La lista se abre con un clic y el Modo llamada recorre solo esos transportistas. Para filtrar por tamaño usa «Unidades mínimas» en Filtros.</p>
    <label class="field"><span>Nombre</span><input type="text" name="name" required maxlength="60" autocomplete="off" placeholder="Flotas de 6 o más unidades"></label>
    <?php if (!empty($isStaff)): ?><label class="check"><input type="checkbox" name="shared" value="1"> Compartir con todos los agentes (cada uno ve solo sus prospectos asignados)</label><?php endif; ?>
    <div class="dlg__a"><button class="btn btn--ghost" type="button" data-close>Cancelar</button><button class="btn btn--primary" type="submit"><span class="btn__t">Guardar lista</span></button></div>
  </form>
</dialog>
