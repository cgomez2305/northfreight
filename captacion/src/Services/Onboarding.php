<?php
/**
 * Recorrido de bienvenida (fase BF, 2026-12-18; Carlos: «¿no hiciste un onboarding cuando alguien nuevo ingrese al panel? Hasta Jhonatan»).
 *
 * - steps($role): las pantallas del recorrido de cada rol (agente, supervisor, administrador, lector). Solo describen lo que el panel hace hoy.
 * - tasks($user): «primeros pasos» con su avance REAL (se calcula con los datos, no se marca a mano): invitar al primer agente, registrar la primera llamada…
 * El recorrido se abre solo tras el primer login (preferencia `onboard` = pending → /bienvenida) y se puede repetir desde la guía.
 */

declare(strict_types=1);

namespace Captacion\Services;

use Captacion\Db;

final class Onboarding
{
    /**
     * @return list<array{icon:string,title:string,lead:string,points:list<string>,where:string}>
     */
    public static function steps(string $role, string $name): array
    {
        $first = trim((string) strtok($name, ' ')) ?: $name;
        return match ($role) {
            'caller' => [
                ['icon' => 'star', 'title' => "Te damos la bienvenida, $first", 'lead' => 'Este es el CRM de captación de NorthStar. Aquí llamas a transportistas que acaban de sacar su autoridad, anotas cada resultado y pasas a los interesados al equipo.',
                    'points' => ['Solo ves los transportistas que te asigna tu supervisor.', 'Todo queda guardado aquí: no hace falta anotar nada fuera del CRM.', 'El recorrido dura un minuto. Puedes repetirlo cuando quieras desde la Guía de uso.'], 'where' => ''],
                ['icon' => 'list', 'title' => 'Tu lista de llamadas', 'lead' => '«Mis llamadas» ordena a tus transportistas por prioridad: primero los que se pueden llamar ya.',
                    'points' => ['Las pestañas separan el trabajo: Lista de hoy, Por llamar, Sin respuesta, Conversó, Interesado…', '«Solo llamables ahora» deja a quienes están en su horario (8 a. m. a 9 p. m. de su hora local).', 'En Filtros puedes elegir, por ejemplo, unidades mínimas 6 para llamar solo a flotas de más de 5 camiones.'], 'where' => 'Menú › Mis llamadas'],
                ['icon' => 'phone', 'title' => 'Llamar y registrar', 'lead' => 'Abre una fila: ahí tienes el botón para llamar, el guion y los resultados.',
                    'points' => ['Llama con el botón de la fila. Fuera del horario del transportista está apagado.', 'Sigue el «Guion de la llamada»; si prefiere español, cámbialo de idioma.', 'Registra el resultado con un clic. «Interesado» lo pasa al equipo como lead.', 'Si pide que no lo llamen más, marca «No llamar más» antes de colgar.'], 'where' => 'Dentro de cada fila'],
                ['icon' => 'zap', 'title' => 'Trabaja en orden', 'lead' => 'Tres ayudas para no perder a nadie.',
                    'points' => ['«Modo llamada» te pone los transportistas uno a uno; «Saltar» deja uno para después.', '«Guardar como lista» guarda tus filtros con un nombre y luego «Llamar esta lista».', '«Mi día» te recuerda las rellamadas de hoy con la hora local de cada uno.'], 'where' => 'Menú › Modo llamada'],
                ['icon' => 'shield', 'title' => 'Reglas que siempre se cumplen', 'lead' => 'Protegen a NorthStar, a los transportistas y a ti.',
                    'points' => ['Di tu nombre, que llamas de NorthStar Freight Solutions y que no llamas de FMCSA ni del gobierno.', 'El teléfono se ve en parte y verlo completo tiene un tope por hora y por día.', 'Los datos se quedan en el CRM: no los copies a hojas, chats ni otros programas. Todo queda registrado.'], 'where' => 'Botón «Reglas de las llamadas en frío»'],
            ],
            'supervisor' => [
                ['icon' => 'star', 'title' => "Te damos la bienvenida, $first", 'lead' => 'Diriges el equipo de llamadas en frío de NorthStar: invitas a los agentes, les repartes transportistas, les pasas el guion y sigues su día. También puedes llamar tú.',
                    'points' => ['Este recorrido te enseña dónde está cada cosa.', 'Al final verás tus primeros pasos y cuáles ya hiciste.', 'Puedes repetirlo cuando quieras desde la Guía de uso.'], 'where' => ''],
                ['icon' => 'users', 'title' => 'Arma tu equipo', 'lead' => 'En «Equipo» invitas a cada agente de llamadas.',
                    'points' => ['Confirma que eres tú con tu contraseña y un código nuevo de tu app.', 'Escribe el nombre y el correo del agente y pulsa «Crear invitación».', 'Copia el mensaje con el enlace y envíaselo por WhatsApp. Se muestra una sola vez.', 'Si pierde el teléfono, «Reiniciar acceso»; si deja el equipo, «Desactivar».'], 'where' => 'Menú › Equipo'],
                ['icon' => 'list', 'title' => 'Reparte el trabajo', 'lead' => 'Un agente solo ve los transportistas que le asignas.',
                    'points' => ['En Prospectos, filtra los que quieres repartir (por ejemplo, 6 unidades o más).', 'En la tarjeta «Agentes de llamadas · hoy», elige agentes y cuántos, y pulsa «Asignar».', 'Guarda los filtros como lista y márcala «Compartir con todos los agentes».'], 'where' => 'Menú › Prospectos'],
                ['icon' => 'file', 'title' => 'Dales el guion', 'lead' => 'En «Guiones» escribes lo que deben decir y lo publicas para quien corresponda.',
                    'points' => ['«Nuevo guion»: para todos los agentes, para algunos o para quien llame una lista.', 'Escríbelo en inglés y en español y revisa la vista previa y los avisos.', '«Guardar y publicar»: lo ven en su próxima llamada. Un borrador no les cambia nada.'], 'where' => 'Menú › Guiones'],
                ['icon' => 'check-circle', 'title' => 'Sigue el día', 'lead' => 'Sabes en todo momento cómo va el equipo.',
                    'points' => ['La tarjeta «Agentes de llamadas · hoy» muestra asignados, llamadas, conversaciones e interesados de cada uno.', '«Mi día» te recuerda las rellamadas que tocan hoy.', 'Si un agente se atasca, la Guía de uso tiene su versión paso a paso.'], 'where' => 'Menú › Prospectos'],
            ],
            'admin' => [
                ['icon' => 'star', 'title' => "Te damos la bienvenida, $first", 'lead' => 'Tienes el panel completo de captación: leads, prospección, reportes y Configuración.',
                    'points' => ['Este recorrido resume dónde está cada cosa.', 'Al final verás qué falta para dejar el CRM listo.', 'Puedes repetirlo cuando quieras desde la Guía de uso.'], 'where' => ''],
                ['icon' => 'users', 'title' => 'Leads', 'lead' => 'Cada solicitud del sitio llega como lead, puntuado y con su temperatura.',
                    'points' => ['Bandeja, Tablero, Tabla, Calendario y Cronología muestran los mismos leads de distintas formas.', 'En la ficha de cada lead: puntuación, notas, tareas, llamadas y etapa.', 'El Dashboard te propone la siguiente mejor acción.'], 'where' => 'Menú › Leads'],
                ['icon' => 'phone', 'title' => 'Prospección', 'lead' => 'Transportistas con autoridad nueva, para llamar en frío.',
                    'points' => ['La búsqueda diaria trae autoridades nuevas de FMCSA cada mañana.', 'Llamadas, Correos en lote, Guiones y Equipo son pestañas de Prospectos.', 'Lo que tu supervisor hace en Equipo y Guiones también lo puedes hacer tú.'], 'where' => 'Menú › Prospectos'],
                ['icon' => 'shield', 'title' => 'Equipo y accesos', 'lead' => 'Cada persona entra con contraseña y código de verificación.',
                    'points' => ['Supervisores y lectores de NorthStar se invitan en Configuración › Usuarios.', 'Los agentes los invita el supervisor (o tú) desde Equipo.', 'La protección de los datos frente a los agentes (teléfono protegido y topes) está en Configuración › Usuarios.'], 'where' => 'Configuración › Usuarios'],
                ['icon' => 'sliders', 'title' => 'Conexiones', 'lead' => 'Lo que hace falta para que todo funcione solo.',
                    'points' => ['Correo saliente y dirección física: Configuración › Correo.', 'Cómo llaman los agentes: Vonage (Integraciones) o la app del equipo (Prospectos › Apps de llamadas).', 'Búsqueda diaria y copias de seguridad: Configuración › Prospectos y Copias.'], 'where' => 'Menú › Configuración'],
            ],
            default => [
                ['icon' => 'star', 'title' => "Te damos la bienvenida, $first", 'lead' => 'Esta es tu cuenta de lectura del CRM de captación de NorthStar: ves cómo va la captación sin datos personales de nadie.',
                    'points' => ['Es solo de lectura: no cambia nada en el CRM.', 'Puedes repetir este recorrido desde la Guía de uso.'], 'where' => ''],
                ['icon' => 'bar-chart', 'title' => 'Resultados', 'lead' => 'Las cifras de la captación del periodo, siempre agregadas.',
                    'points' => ['Leads recibidos y cómo avanzan: calificados, presentados y firmados.', 'Cómo cambian frente al periodo anterior.'], 'where' => 'Menú › Resultados'],
                ['icon' => 'file', 'title' => 'Informes', 'lead' => 'El informe mensual que publica el equipo de captación.',
                    'points' => ['Cada mes, un resumen con lo más importante.', 'Si algo no cuadra, escríbele al equipo de NorthStar.'], 'where' => 'Menú › Informes'],
            ],
        };
    }

    /**
     * Primeros pasos con su avance real. @return list<array{label:string,hint:string,href:string,done:bool}>
     */
    public static function tasks(array $user): array
    {
        $uid = (int) $user['id'];
        $has = static function (string $sql, array $p = []): bool {
            try {
                return (int) Db::value($sql, $p) > 0;
            } catch (\Throwable) {
                return false;
            }
        };
        return match ($user['role'] ?? '') {
            'caller' => [
                ['label' => 'Activa tu cuenta', 'hint' => 'Contraseña y código de verificación: hecho.', 'href' => '/ayuda#primeros', 'done' => true],
                ['label' => 'Registra tu primera llamada', 'hint' => 'Abre una fila, llama y marca el resultado.', 'href' => '/prospectos', 'done' => $has('SELECT COUNT(*) FROM prospect_calls WHERE user_id = ?', [$uid])],
                ['label' => 'Guarda una lista de llamada', 'hint' => 'Filtra (por ejemplo, 6 unidades o más) y pulsa «Guardar como lista».', 'href' => '/prospectos', 'done' => $has('SELECT COUNT(*) FROM prospect_lists WHERE owner_id = ? AND deleted_at IS NULL', [$uid])],
            ],
            'supervisor' => [
                ['label' => 'Invita a tu primer agente', 'hint' => 'Equipo › Crear invitación y envíale el mensaje.', 'href' => '/equipo', 'done' => $has("SELECT COUNT(*) FROM users WHERE invited_by = ? AND role = 'caller'", [$uid])],
                ['label' => 'Asigna prospectos a un agente', 'hint' => 'Prospectos › tarjeta de agentes › Asignar.', 'href' => '/prospectos', 'done' => $has("SELECT COUNT(*) FROM activity_log WHERE action = 'prospects_assign' AND user_id = ?", [$uid])],
                ['label' => 'Publica un guion', 'hint' => 'Guiones › Nuevo guion › Guardar y publicar.', 'href' => '/guiones', 'done' => $has("SELECT COUNT(*) FROM activity_log WHERE action IN ('prospect_script_publish', 'prospect_script_save') AND user_id = ?", [$uid])],
                ['label' => 'Comparte una lista con los agentes', 'hint' => '«Guardar como lista» con «Compartir con todos los agentes».', 'href' => '/prospectos', 'done' => $has('SELECT COUNT(*) FROM prospect_lists WHERE owner_id = ? AND shared = 1 AND deleted_at IS NULL', [$uid])],
            ],
            'admin' => [
                ['label' => 'Invita a un supervisor', 'hint' => 'Configuración › Usuarios › tipo «Supervisor de agentes».', 'href' => '/config?tab=usuarios', 'done' => $has("SELECT COUNT(*) FROM users WHERE role = 'supervisor' AND deleted_at IS NULL")],
                ['label' => 'Deja listo el correo saliente', 'hint' => 'Configuración › Correo: SMTP y dirección física.', 'href' => '/config?tab=correo', 'done' => self::safe(static fn() => Mailer::canDeliver())],
                ['label' => 'Conecta cómo llaman los agentes', 'hint' => 'Vonage en Integraciones o una app en Prospectos › Apps de llamadas.', 'href' => '/config?tab=prospectos', 'done' => self::safe(static fn() => Vonage::configured() || Dialer::enabled())],
                ['label' => 'Enciende la búsqueda diaria de autoridades nuevas', 'hint' => 'Configuración › Prospectos.', 'href' => '/config?tab=prospectos', 'done' => self::safe(static fn() => !empty(ProspectConfig::get()['enabled']))],
            ],
            default => [],
        };
    }

    private static function safe(callable $f): bool
    {
        try {
            return (bool) $f();
        } catch (\Throwable) {
            return false;
        }
    }

    /** @return array{done:int,total:int,next:?array} */
    public static function progress(array $tasks): array
    {
        $done = count(array_filter($tasks, static fn($t) => $t['done']));
        $next = null;
        foreach ($tasks as $t) {
            if (!$t['done']) {
                $next = $t;
                break;
            }
        }
        return ['done' => $done, 'total' => count($tasks), 'next' => $next];
    }
}
