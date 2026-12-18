<?php
use Captacion\Ui;

/** Fase BD: página corta de «Llamar con la app» cuando el navegador no ejecuta JS. Variables: $url, $back, $app */
?>
<section class="card empty empty--lg">
  <h1 class="h2">Llamar con <?= $e($app) ?></h1>
  <p>Pulsa el botón: tu navegador abre <?= $e($app) ?> con el número listo. Al terminar, vuelve a la lista y registra el resultado.</p>
  <p><a class="btn btn--primary" href="<?= $e($url) ?>" rel="noopener noreferrer"><?= Ui::icon('phone') ?><span class="btn__t">Abrir <?= $e($app) ?></span></a></p>
  <p><a class="link" href="<?= $e($back) ?>">Volver a la lista</a></p>
</section>
