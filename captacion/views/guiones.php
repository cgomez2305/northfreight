<?php
use Captacion\Services\Fmt;
use Captacion\Services\ProspectScript;
use Captacion\Services\ProspectScripts;
use Captacion\Ui;

/** Fase BD: lista de guiones. Variables: $scripts (con 'dirty'), $general, $callers, $lists, $isAdminView, $csrf */
$aud = static function (array $s) use ($callers, $lists): string {
    return match ($s['audience']) {
        'callers' => 'Agentes: ' . (implode(', ', array_values(array_intersect_key($callers, array_flip($s['callers'])))) ?: 'ninguno activo'),
        'list' => 'Quien llame la lista «' . ($lists[$s['list_id']] ?? 'borrada') . '»',
        default => 'Todos los agentes',
    };
};
$custom = $general['en'] !== ProspectScript::DEFAULTS['en'] || $general['es'] !== ProspectScript::DEFAULTS['es'];
?>
<div class="page-head">
  <div>
    <h1 class="h1">Guiones de llamada</h1>
    <p class="sub">Lo que dicen los agentes al teléfono. Escribe, revisa la vista previa y publica: el agente lo ve en su próxima llamada, dentro del prospecto y en el Modo llamada.</p>
  </div>
  <div class="page-head__a">
    <a class="btn btn--primary" href="/guiones/nuevo"><?= Ui::icon('plus') ?><span class="btn__t">Nuevo guion</span></a>
  </div>
</div>

<?php if (!empty($isAdminView)): $stabs = [['/prospectos', 'Llamadas', false], ['/prospectos/correos', 'Correos en lote', false], ['/guiones', 'Guiones', true], ['/equipo', 'Equipo', false]]; $stabsLabel = 'Secciones de prospectos'; require __DIR__ . '/_stabs.php'; endif; ?>

<section class="card gl-how" aria-labelledby="gl-how-t">
  <h2 class="label" id="gl-how-t">Qué guion ve cada agente</h2>
  <ol class="gl-steps">
    <li>El de la <b>lista compartida</b> que está llamando, si tiene uno.</li>
    <li>Si no, el dirigido a <b>ese agente</b>.</li>
    <li>Si no, el dirigido a <b>todos los agentes</b>.</li>
    <li>Si no hay ninguno publicado, el <b>guion general</b>.</li>
  </ol>
  <p class="muted">Si dos guiones aplican igual, gana el publicado más reciente. Mientras editas, los agentes siguen leyendo la versión publicada.</p>
</section>

<section class="card">
  <ul class="gl-rows">
    <li class="gl-row">
      <div class="gl-row__w">
        <a class="gl-row__t" href="/guiones/general">Guion general</a>
        <small class="muted">El de respaldo, para todos. <?= $custom ? 'Editado' : 'El de fábrica' ?> · se abre primero en <?= $e(ProspectScript::LANGS[$general['lang']] ?? $general['lang']) ?></small>
      </div>
      <div class="gl-row__s"><span class="chip chip--ok"><i class="dot"></i>En uso</span></div>
      <div class="gl-row__a"><a class="btn btn--secondary btn--sm" href="/guiones/general"><?= Ui::icon('pencil') ?>Editar</a></div>
    </li>
    <?php foreach ($scripts as $s): $pub = $s['status'] === 'published'; ?>
    <li class="gl-row">
      <div class="gl-row__w">
        <a class="gl-row__t" href="/guiones/<?= $e($s['id']) ?>"><?= $e($s['name']) ?></a>
        <small class="muted"><?= $e($aud($s)) ?> · actualizado <?= $e(Fmt::ago((string) $s['updated_at'])) ?></small>
      </div>
      <div class="gl-row__s">
        <?php if ($pub): ?><span class="chip chip--ok"><i class="dot"></i>Publicado · versión <?= $e($s['version']) ?></span><?php else: ?><span class="chip chip--plain">Borrador</span><?php endif; ?>
        <?php if ($pub && $s['dirty']): ?><span class="chip chip--warm"><i class="dot"></i>Cambios sin publicar</span><?php endif; ?>
      </div>
      <div class="gl-row__a"><a class="btn btn--secondary btn--sm" href="/guiones/<?= $e($s['id']) ?>"><?= Ui::icon('pencil') ?>Editar</a></div>
    </li>
    <?php endforeach; ?>
  </ul>
  <?php if (!$scripts): ?><p class="gl-empty muted">Todavía no hay guiones dirigidos. Crea uno para un grupo de agentes o para una lista (por ejemplo «Flotas de 6 o más unidades») cuando el general no encaje.</p><?php endif; ?>
</section>
