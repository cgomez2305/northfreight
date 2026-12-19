<?php
use Captacion\Ui;

/**
 * Fase BE: guía de uso por rol. Variables: $show (rol cuya guía se ve), $mine (rol de quien mira), $can (roles que puede ver), $roles, $csrf
 * El texto describe solo lo que el panel hace hoy (si cambia una pantalla, se actualiza aquí).
 */
$isCaller = $show === 'caller';
$isSup = $show === 'supervisor';
$isAdmin = $show === 'admin';
$isViewer = $show === 'viewer';
$calls = $isCaller || $isSup || $isAdmin;   // los que trabajan la lista de llamadas
$toc = [];
$toc[] = ['primeros', 'Primeros pasos'];
if ($calls) {
    $toc[] = ['llamar', 'Tu lista de llamadas'];
    $toc[] = ['registrar', 'Llamar y registrar el resultado'];
    $toc[] = ['listas', 'Listas y «Mi día»'];
    $toc[] = ['reglas', 'Reglas de las llamadas'];
}
if ($isSup || $isAdmin) {
    $toc[] = ['invitar', 'Invitar a un agente'];
    $toc[] = ['asignar', 'Asignar prospectos'];
    $toc[] = ['guiones', 'Guiones'];
}
if ($isAdmin) {
    $toc[] = ['admin', 'Solo para el administrador'];
}
if ($isViewer) {
    $toc[] = ['resultados', 'Resultados e informes'];
}
$toc[] = ['problemas', 'Si algo no funciona'];
$who = $isCaller ? 'a tu supervisor' : ($isAdmin ? 'al equipo de desarrollo (ClikRank)' : 'al administrador');
?>
<div class="page-head">
  <div>
    <h1 class="h1">Guía de uso</h1>
    <p class="sub"><?= $show === $mine ? 'Lo que necesitas para trabajar con el CRM de captación de NorthStar, según tu tipo de cuenta.' : 'Así ve la guía una cuenta de tipo «' . $e($roles[$show]) . '».' ?></p>
  </div>
  <?php if ($show === $mine): ?><div class="page-head__a"><a class="btn btn--secondary" href="/bienvenida"><?= Ui::icon('star') ?><span class="btn__t">Repetir el recorrido de bienvenida</span></a></div><?php endif; ?>
</div>

<?php if (count($can) > 1): ?>
<nav class="ptabs ay-roles" aria-label="Ver la guía de otro tipo de cuenta">
  <?php foreach ($can as $r): $on = $r === $show; ?>
  <a class="ptab<?= $on ? ' is-on' : '' ?>" href="/ayuda<?= $r === $mine ? '' : '?rol=' . $e($r) ?>"<?= $on ? ' aria-current="page"' : '' ?>><?= $e($roles[$r]) ?><?= $r === $mine ? ' (tú)' : '' ?></a>
  <?php endforeach; ?>
</nav>
<?php endif; ?>

<div class="ay-grid">
  <nav class="card ay-toc" aria-label="Contenido de la guía">
    <p class="label">En esta guía</p>
    <ol><?php foreach ($toc as [$id, $t]): ?><li><a href="#<?= $e($id) ?>"><?= $e($t) ?></a></li><?php endforeach; ?></ol>
  </nav>

  <div class="ay-body">
    <section class="card ay-sec ay-short" aria-labelledby="ay-short-t">
      <h2 class="ay-h" id="ay-short-t">En un minuto</h2>
      <?php if ($isCaller): ?>
      <p>Tu pantalla es <b>Mis llamadas</b>: solo los transportistas que te asignaron. Llama a los que dicen «en horario», registra el resultado con un clic y sigue con el siguiente. El <b>Modo llamada</b> te los pone uno a uno. Todo queda guardado en el CRM: no anotes datos fuera de él.</p>
      <?php elseif ($isSup): ?>
      <p>Tú armas y diriges el equipo de llamadas: <b>invitas a los agentes</b> (Equipo), les <b>asignas prospectos</b> (Prospectos), les dejas el <b>guion</b> que deben seguir (Guiones) y ves su trabajo del día. También puedes llamar tú.</p>
      <?php elseif ($isAdmin): ?>
      <p>Tienes acceso a todo: leads, prospectos, reportes y Configuración. Además de lo que hace el supervisor, invitas a supervisores y lectores, decides la protección de los datos frente a los agentes y conectas Vonage o la app de llamadas.</p>
      <?php else: ?>
      <p>Ves los <b>resultados de la captación</b> en cifras agregadas (sin datos personales de nadie) y los <b>informes mensuales</b> que publica el equipo.</p>
      <?php endif; ?>
    </section>

    <section class="card ay-sec" id="primeros" aria-labelledby="primeros-t">
      <h2 class="ay-h" id="primeros-t">Primeros pasos</h2>
      <ol class="ay-steps">
        <li><b>Activa tu cuenta.</b> Abre el enlace de invitación que te enviaron (vale 48 horas y se usa una sola vez). Si caducó, pide uno nuevo <?= $e($who) ?>.</li>
        <li><b>Crea tu contraseña</b> de al menos 12 caracteres.</li>
        <li><b>Activa el código de verificación.</b> Instala en tu teléfono una app de códigos (Google Authenticator, Microsoft Authenticator o Authy), escanea el código QR y escribe el código de 6 dígitos que aparece.</li>
        <li><b>Guarda los códigos de recuperación</b> en un lugar seguro: te sirven para entrar si pierdes el teléfono. Cada uno se usa una vez.</li>
        <li><b>La primera vez que entras</b> se abre un recorrido de bienvenida de un minuto con lo esencial de tu tipo de cuenta y tus primeros pasos. Puedes repetirlo con el botón de arriba.</li>
        <li><b>Para entrar</b> después: correo, contraseña y el código de 6 dígitos de la app. La sesión se cierra sola tras 8 horas sin usarla y, como máximo, a las 24 horas.</li>
      </ol>
      <p class="muted">Tema claro u oscuro: en el menú de tu cuenta (tu nombre, abajo a la izquierda). Ahí también está esta guía.</p>
    </section>

    <?php if ($calls): ?>
    <section class="card ay-sec" id="llamar" aria-labelledby="llamar-t">
      <h2 class="ay-h" id="llamar-t">Tu lista de llamadas</h2>
      <ul class="ay-list">
        <li><b><?= $isCaller ? 'Mis llamadas' : 'Prospectos' ?></b> muestra <?= $isCaller ? 'solo los transportistas que te asignaron' : 'todos los transportistas' ?>, ordenados por prioridad: primero los que se pueden llamar ya.</li>
        <li>Las pestañas separan el trabajo: <b>Lista de hoy</b> (lo que toca hoy), <b>Por llamar</b>, <b>Sin respuesta</b>, <b>Conversó</b>, <b>Interesado</b>, <b>No interesado</b> y <b>No llamar más</b>.</li>
        <li><b>Solo llamables ahora</b> deja solo a quienes están en su horario (8 a. m. a 9 p. m. de su hora local) y tienen teléfono.</li>
        <li><b>Filtros</b>: estado (varios a la vez), tamaño de flota, <b>unidades mínimas y máximas</b> (por ejemplo, mínimo 6 para «más de 5 unidades»), antigüedad de la autoridad, <b>origen</b> (autoridades nuevas, solicitudes en trámite, autoridades reactivadas o inspecciones en carretera) y <b>calificación</b> (A, B, C o D).</li>
        <li><b>Calificación</b>: cada prospecto lleva una letra de A a D según cuánto encaja con lo que vende NorthStar (flota chica, carga general, opera entre estados), su momento (autoridad nueva, reactivada o en trámite, pocas millas), si hay dueño, correo y teléfono, y su riesgo (sacadas de servicio, suspensiones). Empieza por las A. La ficha explica cada punto, y con el tiempo se ajusta con lo que de verdad se interesa en las llamadas.</li>
        <li><b>Prioridad alta</b> no es lo mismo que una A: solo la llevan quienes mostraron interés real (respondieron o abrieron un correo, pidieron que los llamaras a esta hora o dijeron «Interesado» y toca su seguimiento) o quienes están en su <b>momento ideal</b>: flota chica, carga general, opera entre estados, autoridad nueva o en trámite (o reactivación o inspección reciente), dueño conocido, con teléfono y sin riesgo, todo a la vez y con un intento como mucho. La lista siempre va de mayor a menor prioridad.</li>
        <li>Abre una fila para ver el detalle: <b>por quién preguntar</b> (el dueño según FMCSA), ubicación y hora local, flota, autoridad, intentos, historial, el guion, la calificación y <b>por qué está en la lista</b>. Si vino de una inspección en carretera, no la menciones en la llamada.</li>
        <?php if ($isCaller): ?><li>Por protección, el teléfono se ve en parte (<code>+1 (469) •••-••34</code>) y no ves correos ni puedes buscar por teléfono.</li><?php endif; ?>
      </ul>
    </section>

    <section class="card ay-sec" id="registrar" aria-labelledby="registrar-t">
      <h2 class="ay-h" id="registrar-t">Llamar y registrar el resultado</h2>
      <ol class="ay-steps">
        <li><b>Llama</b> con el botón que aparezca en la fila. Según cómo esté configurado el CRM: <b>Llamar con Vonage</b> (desde el navegador; acepta el permiso del micrófono), <b>Llamar con</b> la app de llamadas del equipo (se abre con el número listo) o <b>Mostrar número</b> (queda visible 10 minutos<?= $isCaller ? ', con un tope por hora y por día' : '' ?>). Fuera de horario el botón está apagado.</li>
        <li><b>Sigue el guion</b>: «Guion de la llamada», dentro de la fila. Si el transportista prefiere español, cámbialo con el botón de idioma.</li>
        <li><b>Registra el resultado</b> con un clic: Sin respuesta, Dejé mensaje, Conversó, Interesado, No interesado, Número equivocado o No llamar más. Puedes añadir una nota y la fecha del siguiente intento, o la hora exacta si te pidió que lo llamaras luego.</li>
        <li><b>Interesado</b> pasa al equipo de NorthStar como lead en el mismo clic. Antes, completa los «Datos de la llamada» que te pida.</li>
        <li>Al registrar, se abre sola la fila siguiente. Con el <b>Modo llamada</b> (botón arriba a la derecha) trabajas uno a uno; «Saltar» deja uno para después.</li>
      </ol>
    </section>

    <section class="card ay-sec" id="listas" aria-labelledby="listas-t">
      <h2 class="ay-h" id="listas-t">Listas y «Mi día»</h2>
      <ul class="ay-list">
        <li><b>Guardar como lista</b>: aplica los filtros que quieras (por ejemplo, unidades mínimas 6) y guárdalos con un nombre. La lista aparece como pestaña con «llamables ahora / total».</li>
        <li>Al abrir una lista, el botón principal pasa a <b>Llamar esta lista</b> y el Modo llamada recorre solo esos transportistas.</li>
        <?php if ($isSup || $isAdmin): ?><li>Marca <b>Compartir con todos los agentes</b> para que la vean ellos; cada agente ve solo sus asignados que cumplen los filtros.</li><?php endif; ?>
        <li><b>Mi día</b> (encima de la lista) te recuerda las rellamadas que tocan hoy, con la hora local del transportista, y las llamadas que ya registraste.</li>
      </ul>
    </section>

    <section class="card ay-sec" id="reglas" aria-labelledby="reglas-t">
      <h2 class="ay-h" id="reglas-t">Reglas de las llamadas</h2>
      <ul class="ay-list">
        <li>Llama solo en el horario del transportista (8 a. m. a 9 p. m. de su hora local). El CRM no deja hacerlo fuera de él.</li>
        <li>Di tu nombre, que llamas de NorthStar Freight Solutions y que <b>no llamas de FMCSA ni del gobierno</b>.</li>
        <li>Si te pide que no lo llamen más, marca <b>No llamar más</b> antes de colgar. Es permanente.</li>
        <li>Nada de grabar, mensajes de texto en frío ni marcadores automáticos. Las llamadas son siempre manuales.</li>
        <li>Los precios son estimaciones, no precios fijos.</li>
        <li>Los datos se quedan en el CRM: no los copies a hojas, chats ni otros programas. Todo lo que se hace queda registrado.</li>
      </ul>
      <p class="muted">Botón <b>Reglas de las llamadas en frío</b>, en la cabecera de <?= $isCaller ? 'Mis llamadas' : 'Prospectos' ?>, para repasarlas.</p>
    </section>
    <?php endif; ?>

    <?php if ($isSup || $isAdmin): ?>
    <section class="card ay-sec ay-key" id="invitar" aria-labelledby="invitar-t">
      <h2 class="ay-h" id="invitar-t">Invitar a un agente de llamadas</h2>
      <ol class="ay-steps">
        <li>Entra en <a href="/equipo"><b>Equipo</b></a> <?= $isAdmin ? '(pestaña de Prospectos)' : '(en el menú)' ?>.</li>
        <li><b>Confirma que eres tú</b>: tu contraseña y un código <b>nuevo</b> de tu app (no el que usaste para entrar). Vale 10 minutos.</li>
        <li>Escribe el <b>nombre</b> y el <b>correo</b> del agente y pulsa <b>Crear invitación</b>.</li>
        <li>Pulsa <b>Copiar el mensaje</b> y envíaselo por WhatsApp o correo. Lleva el enlace y los pasos para activar su cuenta. <b>Se muestra una sola vez</b>.</li>
        <li>Cuando el agente active su cuenta, su estado pasa a «Activa». Entonces <a href="#asignar">asígnale prospectos</a>: sin prospectos asignados no ve nada.</li>
      </ol>
      <ul class="ay-list">
        <li><b>No le llegó o caducó</b> (48 horas): en la lista de agentes, <b>Enlace nuevo</b>.</li>
        <li><b>Perdió el teléfono o la contraseña</b>: <b>Reiniciar acceso</b> y envíale el enlace nuevo; repite el alta.</li>
        <li><b>Deja el equipo</b>: <b>Desactivar</b>. Ya no puede entrar y sus prospectos abiertos vuelven a la bolsa general; sus llamadas registradas se conservan.</li>
      </ul>
      <?php if ($isSup): ?><p class="muted">Desde Equipo solo se invitan agentes. Si hace falta otro supervisor o un lector de NorthStar, pídeselo al administrador.</p><?php else: ?><p class="muted">Supervisores y lectores se invitan en Configuración &gt; Usuarios (eliges el tipo de cuenta).</p><?php endif; ?>
    </section>

    <section class="card ay-sec" id="asignar" aria-labelledby="asignar-t">
      <h2 class="ay-h" id="asignar-t">Asignar prospectos a los agentes</h2>
      <ol class="ay-steps">
        <li>En <b>Prospectos</b>, filtra los transportistas que quieres repartir (pestaña, estado, unidades…).</li>
        <li>En la tarjeta <b>Agentes de llamadas · hoy</b>, en «Asignar a», elige uno o varios agentes y cuántos prospectos de esa lista.</li>
        <li>Pulsa <b>Asignar</b>. Se reparten por turnos, primero los que se pueden llamar ya. Marca «Incluir los que ya tiene otro agente» si quieres reasignar.</li>
        <li>Para quitárselos: filtra por <b>Agente</b> y pulsa <b>Devolver a la bolsa</b>.</li>
      </ol>
      <p class="muted">La misma tarjeta muestra, por agente, sus asignados, llamadas, conversaciones, interesados y números vistos de hoy.</p>
    </section>

    <section class="card ay-sec" id="guiones" aria-labelledby="guiones-t">
      <h2 class="ay-h" id="guiones-t">Guiones</h2>
      <ol class="ay-steps">
        <li>En <a href="/guiones"><b>Guiones</b></a>, pulsa <b>Nuevo guion</b> (o edita el guion general).</li>
        <li>Elige <b>para quién</b>: todos los agentes, agentes elegidos o quien llame una lista compartida.</li>
        <li>Escribe el texto en inglés y en español. «# Título» abre una sección, «- » hace una lista y las variables como <code>{empresa}</code> o <code>{agente}</code> se rellenan solas.</li>
        <li>Revisa la <b>vista previa</b> y los avisos de la derecha, y pulsa <b>Guardar y publicar</b>. Los agentes lo ven en su próxima llamada.</li>
      </ol>
      <p class="muted">«Guardar borrador» no cambia nada para los agentes: siguen leyendo la última versión publicada. Desde el historial puedes copiar una versión anterior al borrador o retirar el guion.</p>
    </section>
    <?php endif; ?>

    <?php if ($isAdmin): ?>
    <section class="card ay-sec" id="admin" aria-labelledby="admin-t">
      <h2 class="ay-h" id="admin-t">Solo para el administrador</h2>
      <ul class="ay-list">
        <li><b>Supervisores y lectores</b>: Configuración &gt; Usuarios &gt; Invitar a una persona (eliges el tipo de cuenta).</li>
        <li><b>Protección de los datos frente a los agentes</b> (Configuración &gt; Usuarios): teléfono enmascarado, topes de números por hora y día y horario de acceso.</li>
        <li><b>Cómo llaman</b>: Vonage en Configuración &gt; Integraciones, o la app de llamadas del equipo (RingCentral, Aircall, Dialpad, JustCall, OpenPhone u otra) en Configuración &gt; Prospectos &gt; Apps de llamadas.</li>
        <li><b>Búsqueda diaria de autoridades nuevas</b> y <b>otras fuentes de FMCSA</b> (solicitudes en trámite, reactivadas, inspecciones: cada una con su tope diario), guion general, meta diaria y correos automáticos: Configuración &gt; Prospectos.</li>
        <li><b>Correos en lote</b> a prospectos: pestaña de Prospectos. <b>Actividad</b> registra todo lo que hace cada cuenta.</li>
      </ul>
      <p class="muted">Los cambios de Configuración piden confirmar tu identidad, igual que en Equipo. Detalle técnico de cada función en <code>captacion/README.md</code>.</p>
    </section>
    <?php endif; ?>

    <?php if ($isViewer): ?>
    <section class="card ay-sec" id="resultados" aria-labelledby="resultados-t">
      <h2 class="ay-h" id="resultados-t">Resultados e informes</h2>
      <ul class="ay-list">
        <li><b>Resultados</b>: leads recibidos, calificados, presentados y firmados del periodo, con su evolución. Solo cifras agregadas: ningún nombre, teléfono ni correo.</li>
        <li><b>Informes</b>: el informe mensual que publica el equipo de captación.</li>
        <li>Es una cuenta de solo lectura: no cambia nada en el CRM.</li>
      </ul>
    </section>
    <?php endif; ?>

    <section class="card ay-sec" id="problemas" aria-labelledby="problemas-t">
      <h2 class="ay-h" id="problemas-t">Si algo no funciona</h2>
      <ul class="ay-list">
        <li><b>El código no entra</b>: espera al siguiente código (cambian cada 30 segundos) y revisa que la hora del teléfono sea automática.</li>
        <li><b>Perdiste el teléfono</b>: entra con un código de recuperación. Si no los tienes, pide <?= $e($who) ?> que reinicie tu acceso.</li>
        <?php if ($isCaller): ?><li><b>No ves prospectos</b>: aún no te asignaron. Avisa a tu supervisor.</li>
        <li><b>«Llegaste al tope de números»</b>: es el límite de protección por hora o por día; el supervisor y el administrador ya están avisados.</li>
        <li><b>Te sacó del sistema</b>: tu cuenta puede tener horario de acceso; vuelve a entrar en tu horario.</li><?php endif; ?>
        <?php if ($calls): ?><li><b>El botón de llamar está apagado</b>: fuera del horario del transportista o sin teléfono. Mira «Allá son las…» en la fila.</li><?php endif; ?>
        <li><b>Una pantalla da «Sin acceso»</b>: no es para tu tipo de cuenta.</li>
      </ul>
    </section>
  </div>
</div>
