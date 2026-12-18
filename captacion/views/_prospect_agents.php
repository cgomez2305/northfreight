<?php
use Captacion\Services\Fmt;
use Captacion\Ui;

/**
 * Fase BC (solo administradores): agentes de llamadas en Prospectos. Tablero de hoy por agente y formulario para asignar a uno o varios agentes los prospectos
 * de la lista con los filtros actuales (repartidos por turnos, en el orden de la lista), o devolverlos a la bolsa general.
 * Variables: $callerBoard (Callers::board), $callers (id => nombre), $qsBase, $csrf, $f, $list.
 */
$qsNow = ltrim(Ui::qs($qsBase), '?');
$sel = ($f['ow'] ?? '') !== '' && ctype_digit((string) $f['ow']) ? [(string) $f['ow']] : [];
?>
<section class="card pag" aria-labelledby="pag-h">
  <header class="card__h"><h2 class="label" id="pag-h">Agentes de llamadas · hoy</h2><?php if (!empty($isAdminView)): ?><a class="link" href="/config?tab=usuarios">Gestionar agentes</a><?php endif; ?></header>
  <div class="tw">
    <table class="tbl pag__t">
      <caption class="sr">Trabajo de cada agente hoy (día de Nueva York)</caption>
      <thead><tr><th scope="col">Agente</th><th scope="col">Asignados abiertos</th><th scope="col">Llamadas</th><th scope="col">Conversaciones</th><th scope="col">Interesados</th><th scope="col">Números vistos</th></tr></thead>
      <tbody>
      <?php foreach ($callerBoard as $a): ?>
        <tr><th scope="row"><a class="link" href="/prospectos?<?= $e(http_build_query(['ow' => $a['id'], 'tab' => 'to_call'])) ?>"><?= $e($a['name']) ?></a></th><td><?= $e(Fmt::num($a['open'])) ?></td><td><?= $e(Fmt::num($a['calls'])) ?></td><td><?= $e(Fmt::num($a['spoke'])) ?></td><td><?= $e(Fmt::num($a['interested'])) ?></td><td><?= $e(Fmt::num($a['reveals'])) ?></td></tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <form class="pag__f" method="post" action="/prospectos/assign">
    <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>"><input type="hidden" name="qs" value="<?= $e($qsNow) ?>">
    <?= Ui::multi('callers', 'Asignar a', array_map('strval', $callers), $sel, 'Elige agentes') ?>
    <label class="field"><span>Cuántos de esta lista</span><input type="number" name="limit" min="1" max="2000" value="<?= $e(min(50, max(1, (int) $list['total']))) ?>" required></label>
    <label class="check"><input type="checkbox" name="steal" value="1"><span>Incluir los que ya tiene otro agente (reasignar)</span></label>
    <button class="btn btn--secondary" type="submit"><?= Ui::icon('user-plus') ?><span class="btn__t">Asignar</span></button>
  </form>
  <?php if (($f['ow'] ?? '') !== ''): ?>
  <form class="pag__u" method="post" action="/prospectos/unassign">
    <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>"><input type="hidden" name="qs" value="<?= $e($qsNow) ?>">
    <button class="btn btn--ghost btn--sm" type="submit" data-confirm-title="¿Devolver a la bolsa?" data-confirm-label="Devolver" data-confirm="Los prospectos abiertos de esta lista dejan de estar asignados y vuelven a la bolsa general. Su historial se conserva."><?= Ui::icon('undo') ?>Devolver a la bolsa los de esta lista</button>
  </form>
  <?php endif; ?>
  <p class="muted pag__n">Se asignan en el orden de la lista (primero los que se pueden llamar ya y por prioridad) y se reparten por turnos entre los agentes elegidos. Cada agente solo ve sus prospectos, con el teléfono enmascarado y sin correos.</p>
</section>
