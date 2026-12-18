<?php
use Captacion\Ui;

/**
 * Fase BF: recorrido de bienvenida del primer ingreso. Variables: $steps, $tasks, $progress, $home, $roleLabel, $pending, $csrf
 * Con JS se ve un paso a la vez (onboarding.js: Siguiente, Atrás, puntos, flechas del teclado); sin JS, todos los pasos seguidos.
 */
$n = count($steps) + 1;   // + «Tus primeros pasos»
$done = static fn(string $how, string $label, string $cls): string => '<form method="post" action="/bienvenida/listo" class="ob-done"><input type="hidden" name="_csrf" value="' . $e($csrf) . '"><input type="hidden" name="how" value="' . $how . '"><button class="' . $cls . '" type="submit">' . $label . '</button></form>';
?>
<div class="ob" data-ob>
  <div class="ob-top">
    <p class="ob-kicker"><?= Ui::icon('star') ?>NorthStar Captación<?= $roleLabel !== '' ? ' · ' . $e($roleLabel) : '' ?></p>
    <?= $done('skip', $pending ? 'Saltar el recorrido' : 'Salir del recorrido', 'link') ?>
  </div>

  <nav class="ob-dots" aria-label="Pasos del recorrido" data-ob-dots hidden>
    <?php for ($i = 1; $i <= $n; $i++): ?><button class="ob-dot" type="button" data-ob-go="<?= $e($i) ?>" aria-label="Paso <?= $e($i) ?> de <?= $e($n) ?>"></button><?php endfor; ?>
  </nav>
  <p class="ob-count" data-ob-count aria-live="polite"></p>

  <?php foreach ($steps as $i => $s): $k = $i + 1; $h = $k === 1 ? 'h1' : 'h2'; ?>
  <section class="card ob-step" id="ob-<?= $e($k) ?>" data-ob-step aria-labelledby="ob-t-<?= $e($k) ?>">
    <span class="ob-ic" aria-hidden="true"><?= Ui::icon($s['icon']) ?></span>
    <<?= $h ?> class="ob-t" id="ob-t-<?= $e($k) ?>" tabindex="-1"><?= $e($s['title']) ?></<?= $h ?>>
    <p class="ob-lead"><?= $e($s['lead']) ?></p>
    <ul class="ob-points"><?php foreach ($s['points'] as $pt): ?><li><?= Ui::icon('check') ?><span><?= $e($pt) ?></span></li><?php endforeach; ?></ul>
    <?php if ($s['where'] !== ''): ?><p class="ob-where"><span>Dónde está</span><b><?= $e($s['where']) ?></b></p><?php endif; ?>
  </section>
  <?php endforeach; ?>

  <section class="card ob-step" id="ob-<?= $e($n) ?>" data-ob-step aria-labelledby="ob-t-<?= $e($n) ?>">
    <span class="ob-ic" aria-hidden="true"><?= Ui::icon('check-circle') ?></span>
    <h2 class="ob-t" id="ob-t-<?= $e($n) ?>" tabindex="-1">Tus primeros pasos</h2>
    <?php if ($tasks): ?>
    <p class="ob-lead"><?= $progress['done'] === $progress['total'] ? 'Ya los hiciste todos. ¡Listo para trabajar!' : 'Llevas ' . $e($progress['done']) . ' de ' . $e($progress['total']) . '. Se marcan solos cuando los haces; te los recordamos en tu pantalla de inicio hasta terminarlos.' ?></p>
    <ul class="ob-tasks">
      <?php foreach ($tasks as $t): ?>
      <li class="ob-task<?= $t['done'] ? ' is-done' : '' ?>">
        <span class="ob-task__m" aria-hidden="true"><?= $t['done'] ? Ui::icon('check-circle') : '' ?></span>
        <span class="ob-task__t"><?php if ($t['done']): ?><b><?= $e($t['label']) ?></b><span class="sr"> (hecho)</span><?php else: ?><a href="<?= $e($t['href']) ?>"><b><?= $e($t['label']) ?></b></a><?php endif; ?><small><?= $e($t['hint']) ?></small></span>
      </li>
      <?php endforeach; ?>
    </ul>
    <?php else: ?>
    <p class="ob-lead">Eso es todo. Tus cifras te esperan en Resultados.</p>
    <?php endif; ?>
    <p class="muted">¿Dudas más adelante? La <a href="/ayuda">Guía de uso</a> está siempre en el menú de tu cuenta, y desde ahí puedes repetir este recorrido.</p>
    <?= $done('finish', '<span class="btn__t">Empezar a trabajar</span>', 'btn btn--primary') ?>
  </section>

  <div class="ob-nav" data-ob-nav hidden>
    <button class="btn btn--ghost" type="button" data-ob-prev><?= Ui::icon('chevron-left') ?><span class="btn__t">Atrás</span></button>
    <button class="btn btn--primary" type="button" data-ob-next><span class="btn__t">Siguiente</span><?= Ui::icon('arrow-right') ?></button>
  </div>
</div>
