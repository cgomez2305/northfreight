<?php
/**
 * /ayuda (fase BE, 2026-12-18; Carlos: «una guía, un onboarding para todos los usuarios, que se pueda consultar en caso de que no sepa cómo invitar
 * a los agentes»): guía de uso dentro del panel, con el contenido de cada rol (agente, supervisor, administrador y lector de NorthStar).
 * Cada persona ve la guía de SU rol; el administrador puede ver la de cualquiera y el supervisor también la del agente (para explicársela).
 * POST /ayuda/bienvenida oculta el aviso de bienvenida (preferencia `welcome` en user_prefs).
 */

declare(strict_types=1);

namespace Captacion\Controllers;

use Captacion\Services\Prefs;

final class AyudaController extends Responder
{
    public const ROLES = ['caller' => 'Agente de llamadas', 'supervisor' => 'Supervisor', 'admin' => 'Administrador', 'viewer' => 'Lector de NorthStar'];

    public static function route(string $path): never
    {
        $user = self::user(true, true, true);
        $role = (string) ($user['role'] ?? 'viewer');
        if ($path === '/ayuda/bienvenida') {
            $back = is_string($_POST['back'] ?? null) && preg_match('#^/[a-z/]{0,40}$#', $_POST['back']) === 1 ? $_POST['back'] : '/ayuda';
            self::requirePost($back);
            Prefs::set((int) $user['id'], 'welcome', 'off');
            self::redirect($back);
        }
        $can = match ($role) {
            'admin' => array_keys(self::ROLES),
            'supervisor' => ['supervisor', 'caller'],
            default => [$role],
        };
        $want = is_string($_GET['rol'] ?? null) ? $_GET['rol'] : $role;
        $show = in_array($want, $can, true) ? $want : $role;
        self::page('ayuda', $user, 'ayuda', [['Guía de uso', null]], [
            'title' => 'Guía de uso', 'css' => ['ayuda'], 'show' => $show, 'mine' => $role, 'can' => $can, 'roles' => self::ROLES,
            'isAdminView' => $role === 'admin',
        ]);
    }
}
