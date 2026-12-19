<?php
use Captacion\Services\Fmt;
use Captacion\Services\ProspectScript;
use Captacion\Services\ProspectScripts;
use Captacion\Ui;

/**
 * Fase BD: editor de un guion (dirigido o el general). Variables: $general (bool), $script (fila o null), $v (valores del formulario), $errors, $lint,
 * $sample, $agentName, y solo en los dirigidos: $dirty, $versions, $callers, $lists, $csrf
 */
$id = $script !== null ? (int) $script['id'] : 0;
$pub = $script !== null && $script['status'] === 'published';
$action = $general ? '/guiones/general' : ($id > 0 ? '/guiones/' . $id . '/guardar' : '/guiones/nuevo');
$err = static fn(string $k): string => isset($errors[$k]) ? '<span class="gl-err" role="alert">' . htmlspecialchars($errors[$k], ENT_QUOTES, 'UTF-8') . '</span>' : '';
$vars = ProspectScript::vars($sample, $agentName);
$aud = (string) ($v['audience'] ?? 'all');
?>
<div class="page-head">
  <div>
    <h1 class="h1"><?= $general ? 'Guion general' : ($id > 0 ? $e($script['name']) : 'Nuevo guion') ?></h1>
    <p class="sub"><?php if ($general): ?>El de respaldo: lo ve quien no tenga un guion dirigido publicado. Se aplica al guardar.<?php elseif ($pub): ?>Publicado, versión <?= $e($script['version']) ?><?= !empty($dirty) ? ' · <b>tienes cambios sin publicar</b>: los agentes siguen leyendo la versión ' . $e($script['version']) : '' ?>.<?php else: ?>Borrador: los agentes no lo ven hasta que lo publiques.<?php endif; ?></p>
  </div>
  <div class="page-head__a"><a class="btn btn--ghost" href="/guiones"><?= Ui::icon('chevron-left') ?><span class="btn__t">Todos los guiones</span></a></div>
</div>

<div class="gl-grid">
  <form method="post" action="<?= $e($action) ?>" class="card gl-form" novalidate>
    <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
    <div class="card__b gl-form__b">
      <?php if (!$general): ?>
      <label class="field"><span>Nombre (solo lo ves tú y los agentes)</span><input type="text" name="name" maxlength="80" required value="<?= $e($v['name']) ?>" placeholder="Flotas grandes"><?= $err('name') ?></label>
      <fieldset class="gl-aud">
        <legend class="label">Para quién</legend>
        <?php foreach (ProspectScripts::AUDIENCES as $k => $l): ?>
        <label class="check"><input type="radio" name="audience" value="<?= $e($k) ?>"<?= $aud === $k ? ' checked' : '' ?>> <?= $e($l) ?></label>
        <?php endforeach; ?>
        <div class="gl-aud__x gl-aud__c">
          <p class="label">Agentes que lo ven</p>
          <?php if ($callers): foreach ($callers as $cid => $cn): ?>
          <label class="check"><input type="checkbox" name="callers[]" value="<?= $e($cid) ?>"<?= in_array($cid, (array) ($v['callers'] ?? []), true) ? ' checked' : '' ?>> <?= $e($cn) ?></label>
          <?php endforeach; else: ?><p class="muted">No hay agentes activos.</p><?php endif; ?>
        </div>
        <div class="gl-aud__x gl-aud__l">
          <label class="field"><span>Lista compartida</span><select name="list_id"><option value="0">Elige una lista</option><?php foreach ($lists as $lid => $ln): ?><option value="<?= $e($lid) ?>"<?= (int) ($v['list_id'] ?? 0) === $lid ? ' selected' : '' ?>><?= $e($ln) ?></option><?php endforeach; ?></select></label>
          <?php if (!$lists): ?><p class="muted">Aún no hay listas compartidas. Créalas en Prospectos con «Guardar como lista» y marca «Compartir con todos los agentes».</p><?php endif; ?>
        </div>
        <?= $err('audience') ?>
      </fieldset>
      <?php endif; ?>
      <p class="muted gl-hint">«# Título» abre una sección y «- » hace una lista. Variables: <?php foreach (ProspectScript::VARS as $k => $l): ?><code title="<?= $e($l) ?>"><?= $e($k) ?></code> <?php endforeach; ?>. Afirma solo lo que NorthStar hace hoy; los precios, como estimación.</p>
      <div class="gl-texts">
        <label class="field"><span>English</span><textarea name="script_en" rows="16" maxlength="<?= $e(ProspectScript::MAX) ?>"><?= $e($v['body_en']) ?></textarea><?= $err('en') ?></label>
        <label class="field"><span>Español</span><textarea name="script_es" rows="16" maxlength="<?= $e(ProspectScript::MAX) ?>"><?= $e($v['body_es']) ?></textarea><?= $err('es') ?></label>
      </div>
      <label class="field gl-lang"><span>Se abre primero en</span><select name="lang"><?php foreach (ProspectScript::LANGS as $k => $l): ?><option value="<?= $e($k) ?>"<?= ($v['lang_first'] ?? 'en') === $k ? ' selected' : '' ?>><?= $e($l) ?></option><?php endforeach; ?></select></label>
    </div>
    <footer class="card__f">
      <?php if ($general): ?>
      <button class="btn btn--ghost" type="submit" name="restore" value="1" data-confirm-title="¿Restaurar el guion de fábrica?" data-confirm-label="Restaurar" data-confirm="Se pierden los cambios hechos a los dos idiomas del guion general.">Restaurar el de fábrica</button>
      <button class="btn btn--primary" type="submit"><span class="btn__t">Guardar guion general</span></button>
      <?php else: ?>
      <button class="btn btn--secondary" type="submit"><span class="btn__t">Guardar borrador</span></button>
      <button class="btn btn--primary" type="submit" name="then" value="publish"><span class="btn__t"><?= $pub ? 'Guardar y publicar versión ' . $e((int) $script['version'] + 1) : 'Guardar y publicar' ?></span></button>
      <?php endif; ?>
    </footer>
  </form>

  <aside class="gl-side">
    <?php $warn = array_merge(array_map(static fn($w) => ['English', $w], $lint['en']), array_map(static fn($w) => ['Español', $w], $lint['es'])); ?>
    <section class="card gl-box" aria-labelledby="gl-lint-t">
      <h2 class="label" id="gl-lint-t">Revisión del texto</h2>
      <?php if ($warn): ?>
      <ul class="gl-warn"><?php foreach ($warn as [$lang, $w]): ?><li><?= Ui::icon('alert') ?><span><b><?= $e($lang) ?>:</b> <?= $e($w) ?></span></li><?php endforeach; ?></ul>
      <p class="muted">Son recomendaciones, no bloquean: salen de las reglas de las llamadas en frío.</p>
      <?php else: ?><p class="gl-ok"><?= Ui::icon('check-circle') ?>Saluda con el nombre del agente, dice para quién llama y aclara que no llama de FMCSA.</p><?php endif; ?>
    </section>

    <section class="card gl-box" aria-labelledby="gl-prev-t">
      <h2 class="label" id="gl-prev-t">Vista previa con un prospecto de ejemplo</h2>
      <p class="muted"><?= $e(Fmt::company($sample['legal_name'])) ?>, <?= $e(ucwords(strtolower($sample['city']))) ?> (<?= $e($sample['state']) ?>), <?= $e($sample['fleet_size']) ?> camiones. Lo que ve el agente al llamar.</p>
      <?php foreach (ProspectScript::LANGS as $l => $ll): ?>
      <details class="gl-prev"<?= ($v['lang_first'] ?? 'en') === $l ? ' open' : '' ?>>
        <summary><?= $e($ll) ?></summary>
        <div class="gl-prev__b" lang="<?= $e($l) ?>" tabindex="0" role="region" aria-label="Vista previa en <?= $e(mb_strtolower($ll)) ?>"><?= ProspectScript::html((string) $v['body_' . $l], $vars, $l) ?></div>
      </details>
      <?php endforeach; ?>
    </section>

    <?php if (!$general && $script !== null): ?>
    <section class="card gl-box" aria-labelledby="gl-ver-t">
      <h2 class="label" id="gl-ver-t">Versiones publicadas</h2>
      <?php if (!empty($versions)): ?>
      <ul class="gl-vers">
        <?php foreach ($versions as $ver): ?>
        <li><span>Versión <?= $e($ver['version']) ?> · <?= $e(Fmt::dateTime($ver['published_at'], false)) ?><?= $ver['by'] ? ' · ' . $e($ver['by']) : '' ?><?= $pub && (int) $script['version'] === $ver['version'] ? ' · <b>la que ven</b>' : '' ?></span>
          <form method="post" action="/guiones/<?= $e($id) ?>/restaurar"><input type="hidden" name="_csrf" value="<?= $e($csrf) ?>"><input type="hidden" name="version" value="<?= $e($ver['version']) ?>"><button class="btn btn--ghost btn--sm" type="submit" data-confirm="El texto de la versión <?= $e($ver['version']) ?> reemplaza tu borrador. Los agentes no ven el cambio hasta que publiques." data-confirm-title="¿Copiar al borrador?" data-confirm-label="Copiar">Copiar al borrador</button></form></li>
        <?php endforeach; ?>
      </ul>
      <?php else: ?><p class="muted">Aún no se ha publicado.</p><?php endif; ?>
      <div class="gl-acts">
        <?php if ($pub): ?><form method="post" action="/guiones/<?= $e($id) ?>/retirar"><input type="hidden" name="_csrf" value="<?= $e($csrf) ?>"><button class="btn btn--ghost btn--sm" type="submit" data-confirm="Los agentes dejan de verlo y pasan al siguiente guion que les toque (al final, el general)." data-confirm-title="¿Retirar el guion?" data-confirm-label="Retirar">Retirar</button></form><?php endif; ?>
        <form method="post" action="/guiones/<?= $e($id) ?>/borrar"><input type="hidden" name="_csrf" value="<?= $e($csrf) ?>"><button class="btn btn--ghost btn--sm" type="submit" data-confirm="Se borra el guion «<?= $e($script['name']) ?>» y sus versiones dejan de usarse." data-confirm-title="¿Borrar el guion?" data-confirm-label="Borrar" data-confirm-danger>Borrar</button></form>
      </div>
    </section>
    <?php endif; ?>
  </aside>
</div>
