<?php
use Captacion\Services\Callers;
use Captacion\Services\Fmt;
use Captacion\Services\Invites;
use Captacion\Ui;

/** Variables: $viewers (lectores y agentes), $once, $inviteForm, $errors, $locked, $csrf; fase BC: $callersCfg, $callerBoard, $callersForm?, $callerErrors? */
$cc = isset($callersForm) && is_array($callersForm) ? Callers::normalize($callersForm)['clean'] : ($callersCfg ?? Callers::config());
$ce = is_array($callerErrors ?? null) ? $callerErrors : [];
$cfe = static fn(string $k) => isset($ce[$k]) ? ' aria-invalid="true" aria-describedby="ec-' . $k . '"' : '';
$cem = static fn(string $k) => isset($ce[$k]) ? '<small class="num__e" id="ec-' . $k . '">' . htmlspecialchars($ce[$k], ENT_QUOTES) . '</small>' : '';
$boardBy = array_column($callerBoard ?? [], null, 'id');
$fe = static fn(string $k) => isset($errors[$k]) ? ' aria-invalid="true" aria-describedby="eu-' . $k . '"' : '';
$em = static fn(string $k) => isset($errors[$k]) ? '<small class="num__e" id="eu-' . $k . '">' . htmlspecialchars($errors[$k], ENT_QUOTES) . '</small>' : '';
$act = static function (string $action, int $id, string $label, string $cls, string $icon, string|array $confirm = '') use ($csrf, $e, $locked): string {
    return '<form class="inl" method="post" action="/config/users/' . $action . '"><input type="hidden" name="_csrf" value="' . $e($csrf) . '"><input type="hidden" name="id" value="' . $id . '">'
        . '<button class="btn btn--sm ' . $cls . '" type="submit"' . ($locked ? ' disabled' : '') . ($confirm !== '' ? Ui::confirm($confirm) : '') . '><span class="btn__t">' . $e($label) . '</span></button></form>';
};
?>
<p class="cfg-intro">Tres tipos de cuenta además del administrador. <b>Agente de llamadas</b>: solo ve y trabaja los prospectos que le asignas en Prospectos, con el teléfono enmascarado (llama con Vonage o con «Mostrar número», limitado y registrado), sin correos, sin leads, sin exportar ni importar, sin buscador ni reportes. <b>Supervisor de agentes</b> (el jefe del equipo de llamadas): invita y gestiona a los agentes desde Equipo, escribe y publica los guiones, les asigna prospectos, ve su trabajo del día y también puede llamar; no entra en Configuración, leads, reportes ni exportaciones. <b>Lector de NorthStar</b>: solo ve Resultados e Informes (agregados, sin datos personales). Todas entran con contraseña y código de verificación (2FA) y todo lo que hacen queda en Actividad.</p>
<?php if (!empty($once) && $once['kind'] === 'link'): ?>
  <section class="card cfg-card en-once" aria-labelledby="us-once"><header class="card__h"><h2 class="label" id="us-once">Enlace de invitación · se muestra una sola vez</h2></header>
    <div class="card__b"><p>Para <b><?= $e($once['name']) ?></b>. Vale <?= $e($once['ttl']) ?> y se usa una sola vez. Envíaselo por un canal privado.</p><p class="secret"><code><?= $e($once['value']) ?></code></p></div></section>
<?php endif; ?>
<section class="card cfg-card" aria-labelledby="us-i">
  <header class="card__h"><h2 class="label" id="us-i">Invitar a una persona</h2></header>
  <div class="card__b">
    <form method="post" action="/config/users/invite" class="cfg-form us-form" novalidate>
      <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
      <fieldset class="cfg-fs"<?= $locked ? ' disabled' : '' ?>>
        <div class="us-grid">
          <label class="field<?= isset($errors['name']) ? ' has-err' : '' ?>"><span>Nombre</span><input type="text" name="name" value="<?= $e($inviteForm['name']) ?>" maxlength="120" autocomplete="off" required<?= $fe('name') ?>><?= $em('name') ?></label>
          <label class="field<?= isset($errors['email']) ? ' has-err' : '' ?>"><span>Correo</span><input type="email" name="email" value="<?= $e($inviteForm['email']) ?>" maxlength="190" autocomplete="off" required<?= $fe('email') ?>><?= $em('email') ?></label>
          <label class="field"><span>Tipo de cuenta</span><select name="role"><?php foreach (Invites::ROLES as $rk => $rl): ?><option value="<?= $e($rk) ?>"<?= ($inviteForm['role'] ?? 'caller') === $rk ? ' selected' : '' ?>><?= $e($rl) ?></option><?php endforeach; ?></select></label>
          <button class="btn btn--primary us-go" type="submit"><span class="btn__t">Crear invitación</span></button>
        </div>
      </fieldset>
    </form>
  </div>
</section>
<section class="card cfg-card" aria-labelledby="us-l">
  <header class="card__h"><h2 class="label" id="us-l">Cuentas invitadas</h2><span class="muted"><?= $e(count($viewers)) ?> cuenta<?= count($viewers) === 1 ? '' : 's' ?></span></header>
  <?php if (!$viewers): ?>
    <div class="empty empty--sm"><?= Ui::icon('star', 'empty__star ic--star') ?><h3>Aún no hay cuentas invitadas</h3><p>Invita a un agente de llamadas o a la persona de NorthStar que verá los resultados.</p></div>
  <?php else: ?>
    <div class="tw"><table class="tbl tbl--users" aria-label="Personas con acceso al panel"><thead><tr><th scope="col">Persona</th><th scope="col">Tipo</th><th scope="col">Estado</th><th scope="col">Último acceso</th><th scope="col"><span class="sr">Acciones</span></th></tr></thead><tbody>
      <?php foreach ($viewers as $v):
        $pending = $v['totp_confirmed_at'] === null;
        $state = (int) $v['is_active'] !== 1 ? ['Desactivada', 'hot'] : ($pending ? ['Invitación pendiente', 'plain'] : ['Activa', 'ok']);
      ?>
        <tr><th scope="row" class="c-n"><span class="who"><?= Ui::avatar((string) $v['name']) ?><span><b><?= $e($v['name']) ?></b><small><?= $e($v['email']) ?></small></span></span></th>
          <td data-l="Tipo"><?= $e(Invites::ROLES[$v['role']] ?? $v['role']) ?><?php if ($v['role'] === 'caller' && (int) $v['is_active'] === 1): $bd = $boardBy[(int) $v['id']] ?? null; ?><small class="muted"> · <a class="link" href="/prospectos?<?= $e(http_build_query(['ow' => (int) $v['id'], 'tab' => 'to_call'])) ?>"><?= $e(Fmt::num((int) ($bd['open'] ?? 0))) ?> asignados</a></small><?php endif; ?></td>
          <td data-l="Estado"><span class="chip chip--<?= $e($state[1]) ?>"><i class="dot"></i><?= $e($state[0]) ?></span><?php if ($pending && $v['invite_until'] !== null && (int) $v['is_active'] === 1): ?><small class="muted"> · vale hasta <?= $e(Fmt::dateTime($v['invite_until'])) ?></small><?php endif; ?></td>
          <td class="c-when" data-l="Último acceso"><?= $v['last_login_at'] !== null ? $e(Fmt::dateTime($v['last_login_at'])) . ' · ' . $e(Fmt::ago($v['last_login_at'])) : 'Nunca' ?></td>
          <td class="c-act">
            <?php if ((int) $v['is_active'] === 1): ?>
              <?= $pending ? $act('relink', (int) $v['id'], 'Enlace nuevo', 'btn--secondary', 'link') : $act('reset', (int) $v['id'], 'Reiniciar 2FA', 'btn--secondary', 'key', ['text' => 'Se borra su contraseña y su 2FA, sus sesiones dejan de valer y recibirá un enlace nuevo para repetir el alta. ¿Seguir?', 'title' => '¿Reiniciar el 2FA?', 'label' => 'Reiniciar', 'danger' => true]) ?>
              <?= $act('deactivate', (int) $v['id'], 'Desactivar', 'btn--ghost', 'x', ['text' => 'La cuenta deja de poder entrar y sus sesiones abiertas dejan de valer' . ($v['role'] === 'caller' ? '; sus prospectos abiertos vuelven a la bolsa general' : '') . '. ¿Desactivar?', 'title' => '¿Desactivar la cuenta?', 'label' => 'Desactivar', 'danger' => true]) ?>
            <?php else: ?><?= $act('activate', (int) $v['id'], 'Activar', 'btn--secondary', 'check') ?><?php endif; ?></td></tr>
      <?php endforeach; ?>
    </tbody></table></div>
  <?php endif; ?>
</section>
<section class="card cfg-card" id="us-p" aria-labelledby="us-p-h">
  <header class="card__h"><h2 class="label" id="us-p-h">Protección de los datos frente a los agentes</h2></header>
  <div class="card__b">
    <form method="post" action="/config/users/callers" class="cfg-form" novalidate>
      <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
      <fieldset class="cfg-fs"<?= $locked ? ' disabled' : '' ?>>
        <label class="check"><input type="checkbox" name="mask" value="1"<?= $cc['mask'] ? ' checked' : '' ?>><span>Enmascarar los teléfonos (recomendado). Con Vonage el agente llama sin ver el número; sin Vonage pulsa «Mostrar número», que solo funciona en horario de llamada del prospecto y queda registrado.</span></label>
        <div class="us-grid us-grid--4">
          <label class="field<?= isset($ce['reveal_hour']) ? ' has-err' : '' ?>"><span>Números visibles por hora</span><input type="number" name="reveal_hour" min="0" max="200" value="<?= $e($cc['reveal_hour']) ?>"<?= $cfe('reveal_hour') ?>><?= $cem('reveal_hour') ?></label>
          <label class="field<?= isset($ce['reveal_day']) ? ' has-err' : '' ?>"><span>Números visibles por día</span><input type="number" name="reveal_day" min="0" max="1000" value="<?= $e($cc['reveal_day']) ?>"<?= $cfe('reveal_day') ?>><?= $cem('reveal_day') ?></label>
        </div>
        <p class="muted">Al llegar al tope el agente no ve más números hasta la siguiente hora o el día siguiente, y te avisamos en la campana. Un agente que llama de forma normal no llega a 20 por hora.</p>
        <label class="check"><input type="checkbox" name="hours_on" value="1"<?= $cc['hours_on'] ? ' checked' : '' ?>><span>Limitar el horario de acceso de los agentes (hora ET). Fuera de él no pueden entrar y, si estaban dentro, su sesión se cierra.</span></label>
        <div class="us-grid us-grid--4">
          <label class="field"><span>Días</span><select name="days"><?php foreach (Callers::DAYS as $dk => $dl): ?><option value="<?= $e($dk) ?>"<?= $cc['days'] === $dk ? ' selected' : '' ?>><?= $e($dl) ?></option><?php endforeach; ?></select></label>
          <label class="field<?= isset($ce['from']) ? ' has-err' : '' ?>"><span>Desde (hora ET, 0 a 23)</span><input type="number" name="from" min="0" max="23" value="<?= $e($cc['from']) ?>"<?= $cfe('from') ?>><?= $cem('from') ?></label>
          <label class="field<?= isset($ce['to']) ? ' has-err' : '' ?>"><span>Hasta (hora ET, 1 a 24)</span><input type="number" name="to" min="1" max="24" value="<?= $e($cc['to']) ?>"<?= $cfe('to') ?>><?= $cem('to') ?></label>
        </div>
        <div><button class="btn btn--secondary" type="submit"><span class="btn__t">Guardar protección</span></button></div>
      </fieldset>
    </form>
  </div>
</section>
