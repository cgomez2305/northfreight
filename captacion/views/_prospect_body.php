<?php
use Captacion\Ui;
use Captacion\Services\Fmt;
use Captacion\Services\ProspectConfig;
use Captacion\Services\ProspectScript;
use Captacion\Services\Prospects;

/**
 * Detalle de un prospecto: llamar, guion, registrar el resultado (con calificación rápida y hora de rellamada) y, al lado, datos, prioridad, correos e historial.
 * Lo usan la fila de /prospectos y el Modo llamada (/prospectos/llamar). Necesita las variables de _prospect_vars.php y $csrf, $back, $todayEt, $resultIcon,
 * $dayFmt, $mailed, $autoMails, $script, $agent; $mode = 'list' | 'call'.
 */
$mode ??= 'list';
$q = is_array($r['qual'] ?? null) ? $r['qual'] : [];
$sv = ProspectScript::vars($r, (string) ($agent ?? ''));
$am = $autoMails[$id] ?? [];   // fase AW: [tipo => fila] de la cadencia
$sl = isset(Prospects::LANGS[(string) ($r['lang'] ?? '')]) ? (string) $r['lang'] : $script['lang'];   // fase AW: el guion se abre en el idioma que prefiere el prospecto
ob_start();
?>
          <details class="pc__script" data-script<?= $mode === 'call' ? ' open' : '' ?>>
            <summary><?= Ui::icon('file') ?>Guion de la llamada<?php if (!empty($script['id'])): ?> <span class="muted">· <?= $e($script['name']) ?>, versión <?= $e($script['version']) ?></span><?php endif; ?></summary>
            <div class="pc__sl seg seg--tight" role="group" aria-label="Idioma del guion" data-script-lang hidden>
              <?php foreach (ProspectScript::LANGS as $l => $ll): ?><button class="seg__i<?= $sl === $l ? ' is-on' : '' ?>" type="button" data-lang="<?= $e($l) ?>" aria-pressed="<?= $sl === $l ? 'true' : 'false' ?>"><?= $e($ll) ?></button><?php endforeach; ?>
            </div>
            <?php foreach (ProspectScript::LANGS as $l => $ll): ?>
              <div class="pc__sc<?= $sl === $l ? ' is-on' : '' ?>" data-sc="<?= $e($l) ?>" lang="<?= $e($l) ?>" tabindex="0" role="region" aria-label="Guion en <?= $e(['en' => 'inglés', 'es' => 'español'][$l] ?? $l) ?>"><?= ProspectScript::html($script[$l], $sv, $l) ?></div>
            <?php endforeach; ?>
          </details>
<?php $scriptHtml = (string) ob_get_clean(); if (!$open) { $scriptHtml = ''; } ?>
        <div class="pr__main">
          <?php if ($open || $dnc || $conv): ?>
          <div class="pc__call">
            <?php if ($dnc): ?>
              <p class="pc__note"><?= Ui::icon('shield') ?>Marcado «No llamar más»: permanente. No volverá a listarse.</p>
            <?php elseif ($r['phone'] === null): ?>
              <span class="btn btn--secondary is-off" aria-disabled="true"><span class="btn__t">Llamar</span></span><span class="pc__local pc__local--off">Sin teléfono en FMCSA</span>
            <?php elseif ($tz['allowed'] && !empty($voice) && str_starts_with((string) $r['phone'], '+1')): ?>
              <button class="btn btn--primary" type="button" data-vcall="<?= $e($id) ?>" data-sdk="<?= $e(\Captacion\Services\Vonage::SDK_URL) ?>" data-sri="<?= $e(\Captacion\Services\Vonage::SDK_SRI) ?>" aria-label="Llamar con Vonage a <?= $e($name) ?>"><?= Ui::icon('phone') ?><span class="btn__t">Llamar con Vonage</span></button>
              <span class="pc__num mono"><?= $e($phoneTxt) ?></span>
              <span class="pc__local">Allá son las <?= $e($tz['local_hm']) ?> <?= $e($tz['zone_label']) ?><?= $tz['multi'] ? ' · dos zonas horarias' : '' ?></span>
              <?php if (!empty($dialer)): ?><form method="post" action="/prospectos/<?= $e($id) ?>/dial" data-dial><input type="hidden" name="_csrf" value="<?= $e($csrf) ?>"><input type="hidden" name="back" value="<?= $e($back) ?>"><button class="btn btn--secondary btn--sm" type="submit">Con <?= $e($dialer) ?></button></form><span class="pc__dmsg" data-dial-msg role="status" aria-live="polite"></span>
              <?php elseif ($showPhone): ?><a class="link pc__tel" href="tel:<?= $e($r['phone']) ?>">Desde mi teléfono</a><?php endif; ?>
              <div class="vcall" data-vcall-box hidden>
                <span class="vcall__st" data-vcall-status role="status" aria-live="polite"></span><span class="vcall__t mono" data-vcall-timer></span>
                <button class="btn btn--secondary btn--sm" type="button" data-vcall-mute aria-pressed="false">Silenciar</button>
                <button class="btn btn--danger btn--sm" type="button" data-vcall-hang>Colgar</button>
              </div>
            <?php elseif ($tz['allowed'] && !empty($dialer)): ?>
              <form method="post" action="/prospectos/<?= $e($id) ?>/dial" data-dial><input type="hidden" name="_csrf" value="<?= $e($csrf) ?>"><input type="hidden" name="back" value="<?= $e($back) ?>">
                <button class="btn btn--primary" type="submit" aria-label="Llamar con <?= $e($dialer) ?> a <?= $e($name) ?>"><?= Ui::icon('phone') ?><span class="btn__t">Llamar con <?= $e($dialer) ?></span></button></form>
              <span class="pc__num mono"><?= $e($phoneTxt) ?></span>
              <span class="pc__local">Allá son las <?= $e($tz['local_hm']) ?> <?= $e($tz['zone_label']) ?><?= $tz['multi'] ? ' · dos zonas horarias' : '' ?></span>
              <span class="pc__dmsg" data-dial-msg role="status" aria-live="polite"></span>
            <?php elseif ($tz['allowed'] && !$showPhone): ?>
              <form method="post" action="/prospectos/<?= $e($id) ?>/reveal"><input type="hidden" name="_csrf" value="<?= $e($csrf) ?>"><input type="hidden" name="back" value="<?= $e($back) ?>">
                <button class="btn btn--primary" type="submit" aria-label="Mostrar el número de <?= $e($name) ?> para llamar"><?= Ui::icon('eye') ?><span class="btn__t">Mostrar número</span></button></form>
              <span class="pc__num mono"><?= $e($phoneTxt) ?></span>
              <span class="pc__local">Allá son las <?= $e($tz['local_hm']) ?> <?= $e($tz['zone_label']) ?><?= $tz['multi'] ? ' · dos zonas horarias' : '' ?> · el número queda a la vista 10 minutos</span>
            <?php elseif ($tz['allowed']): ?>
              <a class="btn btn--primary" href="tel:<?= $e($r['phone']) ?>" aria-label="Llamar a <?= $e($name) ?>, <?= $e(Fmt::phone($r['phone'])) ?>"><?= Ui::icon('phone') ?><span class="btn__t">Llamar</span></a>
              <span class="pc__num mono"><?= $e(Fmt::phone($r['phone'])) ?></span>
              <span class="pc__local">Allá son las <?= $e($tz['local_hm']) ?> <?= $e($tz['zone_label']) ?><?= $tz['multi'] ? ' · dos zonas horarias' : '' ?></span>
            <?php else: ?>
              <span class="btn btn--secondary is-off" role="link" aria-disabled="true" title="<?= $e($tz['reason']) ?>"><span class="btn__t">Llamar</span></span>
              <span class="pc__local pc__local--off"><?= $tz['known'] ? 'Fuera de horario · allá son las ' . $e($tz['local_hm']) . ' ' . $e($tz['zone_label']) . ($tz['opens_in'] ? ' · abre en ' . $e(Fmt::dur((int) $tz['opens_in'])) : '') : 'Sin estado: no se sabe la hora local' ?></span>
              <?php if ($showPhone): ?><details class="pc__ph"><summary>Ver teléfono</summary><span class="mono"><?= $e(Fmt::phone($r['phone'])) ?></span></details><?php else: ?><span class="pc__num mono"><?= $e($phoneTxt) ?></span><?php endif; ?>
            <?php endif; ?>
            <?php if (!$dnc && ($r['attempts'] > 0 || $nextLabel !== null)): ?>
              <p class="pc__att"><?= (int) $r['attempts'] > 0 ? 'Intentos sin respuesta: <b>' . $e($r['attempts']) . ' de ' . Prospects::maxAttempts() . '</b>' : '' ?><?= $nextLabel !== null ? ((int) $r['attempts'] > 0 ? ' · ' : '') . ((int) ($r['callback_exact'] ?? 0) === 1 ? 'Pidió que lo llamaran: ' : 'Siguiente intento: ') . '<b>' . $e($nextLabel) . '</b>' : '' ?></p>
            <?php endif; ?>
          </div>
          <?php endif; ?>

          <?php if ($open): ?>
          <?php if ($mode !== 'call') { echo $scriptHtml; } ?>

          <form class="pc__res" method="post" action="/prospectos/<?= $e($id) ?>/result" data-pr-form>
            <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>"><input type="hidden" name="back" value="<?= $e($back) ?>">
            <div class="pc__fields">
              <label class="field"><span>Nota (opcional)</span><input type="text" name="note" maxlength="500" autocomplete="off" placeholder="Qué dijo, a qué hora volver a llamar…"></label>
              <div class="field pc__next"><label for="nx-<?= $e($id) ?>">Siguiente intento (opcional)</label>
                <span class="pc__nx"><input id="nx-<?= $e($id) ?>" type="date" lang="es" name="next" min="<?= $e($todayEt) ?>"><input type="time" lang="es" name="next_time" step="900" min="08:00" max="20:45" aria-label="Hora de allá (opcional)" title="Hora de allá: la que pidió el prospecto (opcional)"><span class="qd" data-qd hidden><button type="button" data-days="1">Mañana</button><button type="button" data-days="3">En 3 días</button><button type="button" data-days="7">En 1 semana</button></span></span>
                <small class="pc__nxh">Con hora: es la hora local del prospecto. Sin hora: 9:00 a. m. ET.</small></div>
            </div>
            <details class="pc__q"<?= $q || !empty($r['lang']) || $mode === 'call' ? ' open' : '' ?>>
              <summary>Datos de la llamada<?= ($nq = count($q) + (isset(Prospects::LANGS[(string) ($r['lang'] ?? '')]) ? 1 : 0)) ? ' <span class="muted">(' . $e($nq) . ')</span>' : '' ?></summary>
              <input type="hidden" name="q[_on]" value="1">
              <div class="pc__qg">
                <label class="field"><span>Contacto</span><input type="text" name="q[contact_name]" maxlength="80" autocomplete="off" value="<?= $e($q['contact_name'] ?? '') ?>" placeholder="Nombre de quien atendió"></label>
                <label class="field"><span>Idioma que prefiere</span><select name="q[lang]"><option value="">Sin saber</option><?php foreach (Prospects::LANGS as $k => $l): ?><option value="<?= $e($k) ?>"<?= ($r['lang'] ?? '') === $k ? ' selected' : '' ?>><?= $e($l) ?></option><?php endforeach; ?></select></label>
                <label class="field"><span>Correo que dio por teléfono</span><input type="email" name="q[email]" maxlength="190" autocomplete="off" value="<?= $e($q['email'] ?? '') ?>" placeholder="<?= $e($isAgent ? 'correo@ejemplo.com' : ($r['email'] ?? 'correo@ejemplo.com')) ?>"></label>
                <label class="field"><span>Cuenta de Amazon Relay</span><select name="q[relay]"><option value="">Sin dato</option><?php foreach (Prospects::YESNO as $k => $l): ?><option value="<?= $e($k) ?>"<?= ($q['relay'] ?? '') === $k ? ' selected' : '' ?>><?= $e($l) ?></option><?php endforeach; ?></select></label>
                <label class="field"><span>Ya tiene dispatcher</span><select name="q[dispatcher]"><option value="">Sin dato</option><?php foreach (Prospects::YESNO as $k => $l): ?><option value="<?= $e($k) ?>"<?= ($q['dispatcher'] ?? '') === $k ? ' selected' : '' ?>><?= $e($l) ?></option><?php endforeach; ?></select></label>
                <label class="field"><span>Mejor horario</span><select name="q[best_time]"><option value="">Sin dato</option><?php foreach (Prospects::BEST as $k => $l): ?><option value="<?= $e($k) ?>"<?= ($q['best_time'] ?? '') === $k ? ' selected' : '' ?>><?= $e($l) ?></option><?php endforeach; ?></select></label>
                <fieldset class="pc__eq"><legend>Equipo</legend><?php foreach (Prospects::QUAL_EQUIPMENT as $k => $l): ?><label class="check check--box"><input type="checkbox" name="q[equipment][]" value="<?= $e($k) ?>"<?= in_array($k, (array) ($q['equipment'] ?? []), true) ? ' checked' : '' ?>><span><?= $e($l) ?></span></label><?php endforeach; ?></fieldset>
              </div>
            </details>
            <div class="pc__btns" role="group" aria-label="Registrar el resultado de la llamada a <?= $e($name) ?>">
              <?php foreach (Prospects::RESULTS as $k => $label): ?>
                <button class="rbtn rbtn--<?= $e($k) ?>" type="submit" name="result" value="<?= $e($k) ?>"<?= $k === 'dnc' ? ' data-confirm-title="¿No llamar más?" data-confirm-label="Marcar como no llamar" data-confirm-danger data-confirm="¿Marcar «' . $e($name) . '» como No llamar más? Es permanente: su teléfono no volverá a listarse."' : '' ?><?= $k === 'interested' && ProspectConfig::get()['auto_convert'] ? ' title="Lo convierte en lead en el mismo clic"' : '' ?>><?= Ui::icon($resultIcon[$k]) ?><?= $e($label) ?></button>
              <?php endforeach; ?>
            </div>
          </form>
          <?php endif; ?>
        </div>

        <aside class="pr__side" aria-label="Datos de <?= $e($name) ?>">
          <?php if ($mode === 'call') { echo $scriptHtml; } ?>
          <?php if (trim((string) ($r['owner_name'] ?? '')) !== ''): ?>
          <div class="pc__why"><p class="pc__wt">Pregunta por <?= $e($r['owner_name']) ?></p><p class="muted">Dueño o responsable según FMCSA.</p></div>
          <?php endif; ?>
          <?php $hasGrade = isset(\Captacion\Services\ProspectGrade::GRADES[(string) ($r['grade'] ?? '')]); if ($hasGrade): $gf = is_array($r['grade_factors'] ?? null) ? $r['grade_factors'] : (\Captacion\Db::decode($r['grade_factors'] ?? null) ?: []); $dyn = array_values(array_filter($prio['why'], static fn(string $w): bool => !str_starts_with($w, 'Calificación '))); ?>
          <div class="pc__why"><p class="pc__wt"><i class="dot dot--<?= $e(['A' => 'high', 'B' => 'mid'][$r['grade']] ?? 'low') ?>"></i>Calificación <?= $e($r['grade']) ?> · <?= $e((int) $r['grade_score']) ?> de 100<?= $open && $prio['level'] === 'high' ? ' · prioridad alta' : '' ?><?= $r['enriched_at'] === null ? ' (provisional)' : '' ?></p>
            <?php if ($open && $dyn): ?><p class="muted"><?= $e(implode(' · ', $dyn)) ?></p><?php endif; ?>
            <p class="muted"><?php foreach ($gf as $i => [$gl, $gp]): ?><?= $i > 0 ? '<br>' : '' ?><?= $e(($gp > 0 ? '+' : '−') . abs((int) $gp)) ?> <?= $e($gl) ?><?php endforeach; ?></p></div>
          <?php elseif ($open && $prio['why']): ?>
          <div class="pc__why"><p class="pc__wt"><i class="dot dot--<?= $e($prio['level']) ?>"></i><?= $e($prio['label']) ?></p><p class="muted"><?= $e(implode(' · ', $prio['why'])) ?></p></div>
          <?php endif; ?>
          <dl class="pc__d">
            <?php if ($r['dba'] && $r['dba'] !== $r['legal_name']): ?><div><dt>Nombre comercial</dt><dd><?= $e(Fmt::company((string) $r['dba'])) ?></dd></div><?php endif; ?>
            <?php $sig = Prospects::signalInfo($r, $now ?? \Captacion\Clock::time()); if ($sig !== null): ?><div><dt>Por qué está en la lista</dt><dd><?= $e($sig['long']) ?><?php if ($sig['note'] !== null): ?> <b><?= $e($sig['note']) ?></b><?php endif; ?></dd></div><?php endif; ?>
            <div><dt>Autoridad concedida</dt><dd><?= $r['authority_granted_at'] ? $e(Fmt::dayLabel(Fmt::et($r['authority_granted_at'] . ' 12:00:00')) . ' ' . substr((string) $r['authority_granted_at'], 0, 4)) : (($r['source'] ?? '') === 'fmcsa_pending' ? 'En trámite' : 'Sin fecha') ?></dd></div>
            <div><dt>Conductores</dt><dd><?= $r['drivers'] !== null && (int) $r['drivers'] > 0 && (int) $r['drivers'] < 500 ? $e($r['drivers']) : '—' ?></dd></div>
            <div><dt>Carga declarada</dt><dd><?= $cats ? $e(implode(' · ', array_map(static fn($c) => ProspectConfig::CARGO[$c][0], array_slice($cats, 0, 3)))) : '—' ?></dd></div>
            <?php if (($r['source'] ?? 'socrata') !== 'socrata'): ?><div><dt>Origen</dt><dd><?= $e(Prospects::SOURCES[$r['source']] ?? $r['source']) ?></dd></div><?php endif; ?>
            <?php if (isset(Prospects::LANGS[(string) ($r['lang'] ?? '')])): ?><div><dt>Idioma que prefiere</dt><dd><?= $e(Prospects::LANGS[$r['lang']]) ?></dd></div><?php endif; ?>
            <?php foreach (Prospects::qualRows($q) as [$k, $v]): ?><div><dt><?= $e($k) ?></dt><dd><?= $e($v) ?></dd></div><?php endforeach; ?>
            <?php if ($r['email'] && !$isAgent): ?><div class="pc__mail"><dt>Correo en FMCSA</dt><dd class="mono"><?= $e($r['email']) ?></dd></div><?php endif; ?>
            <?php if (!empty($r['email_opt_out_at'])): ?><div class="pc__mail"><dt>Correos</dt><dd>Se dio de baja el <?= $e(Fmt::date((string) $r['email_opt_out_at'])) ?></dd></div>
            <?php elseif (isset($mailed[$id])): ?><div class="pc__mail"><dt>Último correo en lote</dt><dd><?= $e(Fmt::date($mailed[$id]['sent_at'])) ?> · <?= $e($mailed[$id]['name']) ?><small><?= !empty($mailed[$id]['replied']) ? 'Respondió' : (!empty($mailed[$id]['clicked']) ? 'Hizo clic en un enlace' : ($mailed[$id]['opened'] ? 'Lo abrió' : 'Sin abrir todavía')) ?></small></dd></div><?php endif; ?>
            <?php if (isset($dlast[$id])): $dl = $dlast[$id]; ?><div><dt>Llamadas por <?= $e(\Captacion\Services\Dialer::PROVIDERS[$dl['provider']] ?? 'app') ?></dt><dd><?= $e($dl['n']) ?> · la última el <?= $e(Fmt::date((string) $dl['created_at'])) ?><?= (int) $dl['answered'] === 1 ? ' · contestó' . ((int) $dl['duration'] > 0 ? ' · ' . $e(Fmt::dur((int) $dl['duration'])) : '') : ' · sin respuesta' ?></dd></div><?php endif; ?>
            <?php if (isset($vlast[$id])): $vl = $vlast[$id]; ?><div><dt>Última llamada por Vonage</dt><dd><?= $e(Fmt::date((string) $vl['created_at'])) ?> · <?= $vl['answered_at'] !== null ? 'contestó' . ((int) $vl['duration'] > 0 ? ' · ' . $e(Fmt::dur((int) $vl['duration'])) : '') : $e(mb_strtolower(\Captacion\Services\Vonage::STATUS_LABELS[$vl['status']] ?? $vl['status'])) ?></dd></div><?php endif; ?>
            <?php foreach (\Captacion\Services\ProspectAutoMail::KINDS as $ak => [$alabel]): if (!isset($am[$ak])) { continue; } $a1 = $am[$ak]; ?><div class="pc__mail"><dt><?= $e($alabel) ?></dt><dd><?= $a1['status'] === 'sent' ? 'Enviado el ' . $e(Fmt::date((string) $a1['sent_at'])) : ($a1['status'] === 'queued' ? 'Programado' : ($a1['status'] === 'failed' ? 'Falló el envío' : 'No se envió: ' . $e((string) $a1['skip_reason']))) ?></dd></div><?php endforeach; ?>
          </dl>
          <?php if (!$dnc): ?>
          <div class="pc__f">
            <?php if ($conv): ?>
              <?php if ($isAgent): ?><span class="muted"><?= Ui::icon('check-circle') ?>Pasó al equipo como lead</span><?php else: ?><a class="btn btn--secondary btn--sm" href="/leads/<?= $e($r['converted_lead_id']) ?>">Ver lead #<?= $e($r['converted_lead_id']) ?></a><?php endif; ?>
            <?php else: ?>
              <form method="post" action="/prospectos/<?= $e($id) ?>/convert"><input type="hidden" name="_csrf" value="<?= $e($csrf) ?>"><input type="hidden" name="back" value="<?= $e($back) ?>">
                <button class="btn btn--secondary btn--sm" type="submit"<?= $r['status'] !== 'interested' ? ' data-confirm-title="¿Convertir en lead?" data-confirm-label="Convertir" data-confirm="¿Convertir a «' . $e($name) . '» en lead? Se crea en «Contactado», sin consentimiento de mensajes y sin alertas."' : '' ?>><?= Ui::icon('user-plus') ?>Convertir en lead</button></form>
            <?php endif; ?>
            <?php if ($closed && !$conv && !$isAgent): ?>
              <form method="post" action="/prospectos/<?= $e($id) ?>/reopen"><input type="hidden" name="_csrf" value="<?= $e($csrf) ?>"><input type="hidden" name="back" value="<?= $e($back) ?>"><button class="btn btn--ghost btn--sm" type="submit"><?= Ui::icon('refresh') ?>Reabrir</button></form>
            <?php endif; ?>
          </div>
          <?php endif; ?>
          <?php if ($hist): ?>
          <details class="pc__hist"<?= count($hist) <= 3 ? ' open' : '' ?>>
            <summary>Historial (<?= $e(count($hist)) ?>)</summary>
            <ol>
              <?php foreach ($hist as $h): ?>
                <li><time class="mono"><?= $e($dayFmt((string) $h['created_at'])) ?></time><b><?= $e(Prospects::RESULTS[$h['result']] ?? ['reopened' => 'Reabierto', 'converted' => 'Convertido en lead', 'added' => 'Añadido a mano'][$h['result']] ?? $h['result']) ?></b><?= (int) $h['attempt_no'] > 0 ? ' <span class="muted">intento ' . $e($h['attempt_no']) . '</span>' : '' ?><?= $h['user_name'] ? ' <span class="muted">· ' . $e($h['user_name']) . '</span>' : '' ?><?= $h['note'] ? '<p>' . $e($h['note']) . '</p>' : '' ?></li>
              <?php endforeach; ?>
            </ol>
          </details>
          <?php endif; ?>
        </aside>
