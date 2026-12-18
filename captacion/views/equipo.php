<?php
use Captacion\Services\Fmt;
use Captacion\Ui;

/**
 * Fase BE: equipo de llamadas (supervisor y administrador). Solo cuentas de agente.
 * Variables: $agents, $board, $once, $form, $errors, $locked, $reauthLeft, $reauthTtl, $isAdminView, $baseUrl, $csrf
 */
$fe = static fn(string $k) => isset($errors[$k]) ? ' aria-invalid="true" aria-describedby="eq-e-' . $k . '"' : '';
$em = static fn(string $k) => isset($errors[$k]) ? '<small class="eq-err" id="eq-e-' . $k . '">' . htmlspecialchars($errors[$k], ENT_QUOTES) . '</small>' : '';
$act = static function (string $path, string $label, string $cls, string $icon, ?array $confirm = null) use ($e, $csrf, $locked): string {
    return '<form class="inl" method="post" action="' . $e($path) . '"><input type="hidden" name="_csrf" value="' . $e($csrf) . '"><button class="btn ' . $e($cls) . ' btn--sm" type="submit"'
        . ($locked ? ' disabled' : '') . ($confirm !== null ? Ui::confirm($confirm) : '') . '>' . Ui::icon($icon) . '<span class="btn__t">' . $e($label) . '</span></button></form>';
};
$msg = $once !== null ? "Hola {$once['name']}, te doy acceso al CRM de captación de NorthStar para las llamadas.\n\n"
    . "1. Abre este enlace (vale 48 horas y se usa una sola vez):\n{$once['link']}\n"
    . "2. Crea tu contraseña.\n"
    . "3. Instala en tu teléfono una app de códigos (Google Authenticator, Microsoft Authenticator o Authy) y escanea el código QR que te muestra.\n"
    . "4. Guarda los códigos de recuperación en un lugar seguro.\n\n"
    . "La primera vez que entres verás un recorrido de bienvenida de un minuto. Después, en el menú de tu cuenta tienes la «Guía de uso» con todo el paso a paso.\nAcceso: {$baseUrl}/login" : '';
?>
<div class="page-head">
  <div>
    <h1 class="h1">Equipo de llamadas</h1>
    <p class="sub">Invita a los agentes que hacen las llamadas en frío y gestiona su acceso. Cada agente entra con contraseña y código de verificación, y solo ve los prospectos que le asignas.</p>
  </div>
  <div class="page-head__a"><a class="btn btn--ghost" href="/ayuda#invitar"><?= Ui::icon('info') ?><span class="btn__t">Cómo funciona</span></a></div>
</div>

<?php if ($isAdminView): $stabs = [['/prospectos', 'Llamadas', false], ['/prospectos/correos', 'Correos en lote', false], ['/guiones', 'Guiones', false], ['/equipo', 'Equipo', true]]; $stabsLabel = 'Secciones de prospectos'; require __DIR__ . '/_stabs.php'; endif; ?>

<?php if ($locked): ?>
<section class="card cfg-unlock" aria-labelledby="eq-unlock-t">
  <span class="cfg-unlock__i" aria-hidden="true"><?= Ui::icon('lock') ?></span>
  <div class="cfg-unlock__t"><h2 id="eq-unlock-t">Confirma que eres tú</h2><p>Para invitar o cambiar el acceso de un agente escribe tu contraseña y un código <b>nuevo</b> de tu app de autenticación. Vale <?= $e(intdiv($reauthTtl, 60)) ?> minutos.</p></div>
  <form class="cfg-unlock__f" method="post" action="/equipo/confirmar" autocomplete="off">
    <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
    <label class="field"><span>Contraseña</span><input type="password" name="password" required autocomplete="current-password"></label>
    <label class="field"><span>Código de 6 dígitos</span><input type="text" name="code" required inputmode="numeric" pattern="[0-9 ]{6,7}" maxlength="7" autocomplete="one-time-code"></label>
    <button class="btn btn--secondary" type="submit"><span class="btn__t">Confirmar</span></button>
  </form>
</section>
<?php else: ?>
<div class="cfg-ok" role="status"><?= Ui::icon('check-circle') ?><span>Cambios habilitados · quedan <b data-left="<?= $e($reauthLeft) ?>"><?= $e(max(1, (int) ceil($reauthLeft / 60))) ?> min</b></span>
  <form method="post" action="/equipo/bloquear"><input type="hidden" name="_csrf" value="<?= $e($csrf) ?>"><button class="link" type="submit">Bloquear ahora</button></form></div>
<?php endif; ?>

<?php if ($once !== null): ?>
<section class="card cfg-card en-once" id="eq-once" aria-labelledby="eq-once-t">
  <header class="card__h"><h2 class="label" id="eq-once-t">Invitación para <?= $e($once['name']) ?> · se muestra una sola vez</h2></header>
  <div class="card__b eq-once">
    <p>Envíale el enlace por un canal privado (WhatsApp o correo). Vale 48 horas y sirve una sola vez. Si se pierde o caduca, crea uno nuevo desde la lista de abajo.</p>
    <p class="secret"><code><?= $e($once['link']) ?></code></p>
    <label class="field"><span>Mensaje listo para enviar</span><textarea readonly rows="11"><?= $e($msg) ?></textarea></label>
    <p><button class="btn btn--secondary btn--sm" type="button" data-copy="<?= $e($msg) ?>"><?= Ui::icon('file') ?><span class="btn__t">Copiar el mensaje</span></button></p>
  </div>
</section>
<?php endif; ?>

<section class="card cfg-card" aria-labelledby="eq-i">
  <header class="card__h"><h2 class="label" id="eq-i">Invitar a un agente de llamadas</h2></header>
  <div class="card__b">
    <form method="post" action="/equipo/invitar" class="cfg-form" novalidate>
      <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
      <fieldset class="cfg-fs"<?= $locked ? ' disabled' : '' ?>>
        <div class="us-grid us-grid--eq">
          <label class="field<?= isset($errors['name']) ? ' has-err' : '' ?>"><span>Nombre</span><input type="text" name="name" value="<?= $e($form['name']) ?>" maxlength="120" autocomplete="off" required<?= $fe('name') ?>><?= $em('name') ?></label>
          <label class="field<?= isset($errors['email']) ? ' has-err' : '' ?>"><span>Correo</span><input type="email" name="email" value="<?= $e($form['email']) ?>" maxlength="190" autocomplete="off" required<?= $fe('email') ?>><?= $em('email') ?></label>
          <button class="btn btn--primary us-go" type="submit"><span class="btn__t">Crear invitación</span></button>
        </div>
        <p class="muted">La cuenta nace como <b>agente de llamadas</b>: solo ve sus prospectos asignados, con el teléfono protegido, sin correos, leads, reportes ni exportaciones.<?= $isAdminView ? ' Para invitar a un supervisor o a un lector de NorthStar, usa Configuración > Usuarios.' : '' ?></p>
      </fieldset>
    </form>
  </div>
</section>

<section class="card cfg-card" aria-labelledby="eq-l">
  <header class="card__h"><h2 class="label" id="eq-l">Agentes</h2><span class="muted"><?= $e(count($agents)) ?> cuenta<?= count($agents) === 1 ? '' : 's' ?></span></header>
  <?php if (!$agents): ?>
    <div class="empty empty--sm"><?= Ui::icon('star', 'empty__star ic--star') ?><h3>Aún no hay agentes</h3><p>Invita al primero con el formulario de arriba. Cuando active su cuenta, asígnale prospectos desde Prospectos.</p></div>
  <?php else: ?>
    <div class="tw"><table class="tbl tbl--users" aria-label="Agentes de llamadas"><thead><tr><th scope="col">Agente</th><th scope="col">Estado</th><th scope="col">Hoy</th><th scope="col">Último acceso</th><th scope="col"><span class="sr">Acciones</span></th></tr></thead><tbody>
      <?php foreach ($agents as $v):
        $id = (int) $v['id'];
        $on = (int) $v['is_active'] === 1;
        $pending = $v['totp_confirmed_at'] === null;
        $state = !$on ? ['Desactivada', 'hot'] : ($pending ? ['Invitación pendiente', 'plain'] : ['Activa', 'ok']);
        $bd = $board[$id] ?? null;
      ?>
        <tr><th scope="row" class="c-n"><span class="who"><?= Ui::avatar((string) $v['name']) ?><span><b><?= $e($v['name']) ?></b><small><?= $e($v['email']) ?></small></span></span></th>
          <td data-l="Estado"><span class="chip chip--<?= $e($state[1]) ?>"><i class="dot"></i><?= $e($state[0]) ?></span><?php if ($pending && $on && $v['invite_until'] !== null): ?><small class="muted"> · vale hasta <?= $e(Fmt::dateTime($v['invite_until'])) ?></small><?php endif; ?></td>
          <td data-l="Hoy"><?php if ($on && $bd !== null): ?><a class="link" href="/prospectos?<?= $e(http_build_query(['ow' => $id, 'tab' => 'to_call'])) ?>"><?= $e(Fmt::num((int) $bd['open'])) ?> asignados</a><small class="muted"> · <?= $e(Fmt::num((int) $bd['calls'])) ?> llamadas</small><?php else: ?>—<?php endif; ?></td>
          <td class="c-when" data-l="Último acceso"><?= $v['last_login_at'] !== null ? $e(Fmt::ago($v['last_login_at'])) : 'Nunca' ?></td>
          <td class="c-act">
            <?php if ($on): ?>
              <?= $pending ? $act('/equipo/' . $id . '/enlace', 'Enlace nuevo', 'btn--secondary', 'link') : $act('/equipo/' . $id . '/2fa', 'Reiniciar acceso', 'btn--secondary', 'key', ['text' => 'Para quien perdió el teléfono o la contraseña: se borran su contraseña y su código, sus sesiones dejan de valer y recibes un enlace nuevo para que repita el alta. ¿Seguir?', 'title' => '¿Reiniciar el acceso?', 'label' => 'Reiniciar', 'danger' => true]) ?>
              <?= $act('/equipo/' . $id . '/desactivar', 'Desactivar', 'btn--ghost', 'x', ['text' => 'Ya no podrá entrar, sus sesiones dejan de valer y sus prospectos abiertos vuelven a la bolsa general. Sus llamadas registradas se conservan. ¿Desactivar?', 'title' => '¿Desactivar al agente?', 'label' => 'Desactivar', 'danger' => true]) ?>
            <?php else: ?><?= $act('/equipo/' . $id . '/activar', 'Activar', 'btn--secondary', 'check') ?><?php endif; ?></td></tr>
      <?php endforeach; ?>
    </tbody></table></div>
  <?php endif; ?>
</section>
