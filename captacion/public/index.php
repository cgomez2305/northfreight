<?php
/**
 * Front controller del panel (subdominio captacion.). Rutas: / (dashboard), /pipeline, /tareas, /config, /actividad, /leads, /leads/{id}, /leads/{id}/{accion}, /leads/bulk, /leads/export, /ajax/search, /ajax/notifications/read, /login, /login/2fa, /logout,
 * AM: /importar (CSV de leads), /leads/{id}/anonimizar|fusionar|enviar. Q6: /ajax/dashboard (refresco ligero del dashboard, solo administradores). Q5a: /ajax/prefs, /ajax/peek, /ajax/lead/act, /ajax/lead/create, /ajax/undo, /ajax/counters, /undo, /vistas/*. Q4a: /prospectos, /referidos, /vacantes (solo administradores). Q3: /reportes, /resultados, /informes, /comunicaciones; publicas con token: /c/{token}, /u/{token}, /invite/{token}. Autorizacion por rol DENEGADA POR DEFECTO en Responder::user().
 * setup.php y api/lead.php son puntos de entrada propios. Cualquier otra ruta: 404.
 */

declare(strict_types=1);

require dirname(__DIR__) . '/src/bootstrap.php';

use Captacion\Controllers\ActividadController;
use Captacion\Controllers\AjaxController;
use Captacion\Controllers\AuthController;
use Captacion\Controllers\AyudaController;
use Captacion\Controllers\EquipoController;
use Captacion\Controllers\GuionesController;
use Captacion\Controllers\ComunicacionesController;
use Captacion\Controllers\ConfigController;
use Captacion\Controllers\DatosController;
use Captacion\Controllers\ImportController;
use Captacion\Controllers\ReglasController;
use Captacion\Controllers\DashboardController;
use Captacion\Controllers\InviteController;
use Captacion\Controllers\LeadActionsController;
use Captacion\Controllers\LeadsController;
use Captacion\Controllers\ModosController;
use Captacion\Controllers\PipelineController;
use Captacion\Controllers\ProspectMailController;
use Captacion\Controllers\ProspectosController;
use Captacion\Controllers\ReferidosController;
use Captacion\Controllers\VacantesController;
use Captacion\Controllers\PublicController;
use Captacion\Controllers\ReportesController;
use Captacion\Controllers\ResultadosController;
use Captacion\Controllers\InformesController;
use Captacion\Controllers\TareasController;
use Captacion\Controllers\UxController;
use Captacion\Services\Storage;

error_reporting(E_ALL);
ini_set('display_errors', '0');
ini_set('log_errors', '1');
Storage::ensure(Storage::dir());
ini_set('error_log', Storage::dir('error.log'));

set_exception_handler(static function (Throwable $t): void {
    Storage::error('panel ' . get_class($t), $t->getMessage() . ' @' . basename($t->getFile()) . ':' . $t->getLine());
    if (!headers_sent()) {
        http_response_code(500);
        \Captacion\Middleware\SecurityHeaders::send();
        header('Content-Type: text/html; charset=utf-8');
    }
    if (!headers_sent()) {
        try {
            \Captacion\Controllers\Responder::errorPage('Error', 'Algo falló', 'El panel no pudo completar la petición. Revisa storage/error.log en el servidor.', 500);
        } catch (Throwable) {
            // sin shell: tarjeta simple (abajo)
        }
    }
    echo \Captacion\View::render('message', ['title' => 'Error', 'heading' => 'Algo falló', 'text' => 'El panel no pudo completar la petición. Revisa storage/error.log en el servidor.']);
});

$path = parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
$path = is_string($path) ? rawurldecode($path) : '/';
$path = '/' . trim((string) preg_replace('#/{2,}#', '/', $path), '/');
$method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
if (!in_array($method, ['GET', 'HEAD', 'POST'], true)) {
    http_response_code(405);
    header('Allow: GET, HEAD, POST');
    exit;
}

if ($path === '/robots.txt') {
    header('Content-Type: text/plain; charset=utf-8');
    echo "User-agent: *\nDisallow: /\n";
    exit;
}

switch (true) {
    case $path === '/':
        DashboardController::index();
    case $path === '/leads':
        LeadsController::index();
    case $path === '/leads/bulk':
        LeadsController::bulk();
    case $path === '/tabla':
        ModosController::tabla();
    case $path === '/tabla/export':
        ModosController::tablaExport();
    case $path === '/tabla/cols':
        ModosController::tablaCols();
    case $path === '/calendario':
        ModosController::calendario();
    case $path === '/calendario/move':
        ModosController::calMoveForm();
    case $path === '/ajax/calendar/move':
        ModosController::calMove();
    case $path === '/cronologia':
        ModosController::cronologia();
    case $path === '/ajax/timeline':
        ModosController::cronoMore();
    case $path === '/leads/export':
        LeadsController::export();
    case $path === '/ajax/vonage/start':   // fase AV: llamadas por Vonage desde el navegador
        \Captacion\Controllers\VonageController::start();
    case $path === '/ajax/vonage/call':
        \Captacion\Controllers\VonageController::call();
    case $path === '/ajax/dashboard':
        DashboardController::pulse();
    case $path === '/ajax/search':
        AjaxController::search();
    case $path === '/ajax/notifications/read':
        AjaxController::notificationsRead();
    case $path === '/ajax/prefs':
        UxController::prefs();
    case $path === '/ajax/peek':
        UxController::peek();
    case $path === '/ajax/lead/act':
        UxController::act();
    case $path === '/ajax/lead/create':
        UxController::create();
    case $path === '/ajax/undo':
        UxController::undo();
    case $path === '/ajax/counters':
        UxController::counters();
    case preg_match('#^/ajax/rules/(panel|row|preview|simulate|simstatus)$#', $path, $m) === 1:
        ReglasController::ajax($m[1]);
    // --- Fase AM · automatizacion ---------------------------------------------------------------------------------------------
    case $path === '/ajax/config/recalc':
        ConfigController::recalcStatus();
    // --- fin Fase AM -----------------------------------------------------------------------------------------------------------
    case $path === '/undo':
        UxController::undoForm();
    case preg_match('#^/vistas/(new|\d{1,12})(?:/(rename|pin|unpin|delete|update))?$#', $path, $m) === 1:
        UxController::views($m[1], ($m[2] ?? '') !== '' ? $m[2] : null);
    case $path === '/pipeline':
        PipelineController::index();
    case $path === '/ajax/pipeline/cards':
        PipelineController::cards();
    case $path === '/ajax/pipeline/card':
        PipelineController::card();
    case $path === '/ajax/pipeline/move':
        PipelineController::move();
    case $path === '/tareas':
        TareasController::index();
    case $path === '/tareas/new':
        TareasController::create();
    case preg_match('#^/tareas/(\d{1,12})/([a-z]{4,8})$#', $path, $m) === 1:
        TareasController::handle((int) $m[1], $m[2]);
    case preg_match('#^/config(?:/([a-z]{3,12})(?:/([a-z]{3,12}))?)?$#', $path, $m) === 1:
        ConfigController::route($m[1] ?? null, $m[2] ?? null);
    case preg_match('#^/actividad(?:/([a-z]{3,12}))?$#', $path, $m) === 1:
        ActividadController::route($m[1] ?? null);
    case preg_match('#^/prospectos/correos(?:/(nueva|ajustes|\d{1,12})(?:/([a-z]{4,10}))?)?$#', $path, $m) === 1:   // fase AQ: correos en lote a prospectos
        ProspectMailController::route(($m[1] ?? '') !== '' ? $m[1] : null, ($m[2] ?? '') !== '' ? $m[2] : null);
    case preg_match('#^/prospectos(?:/(export|add|import|llamar|assign|unassign|listas|\d{1,12})(?:/(result|convert|reopen|reveal|dial|\d{1,12}))?)?$#', $path, $m) === 1:
        ProspectosController::route(($m[1] ?? '') !== '' ? $m[1] : null, ($m[2] ?? '') !== '' ? $m[2] : null);
    case preg_match('#^/referidos(?:/(new|confirm|module|\d{1,12})(?:/([a-z]{3,10}))?)?$#', $path, $m) === 1:
        ReferidosController::route(($m[1] ?? '') !== '' ? $m[1] : null, ($m[2] ?? '') !== '' ? $m[2] : null);
    case preg_match('#^/equipo(?:/(invitar|confirmar|bloquear|\d{1,12})(?:/(enlace|2fa|desactivar|activar))?)?$#', $path, $m) === 1:   // fase BE: el supervisor gestiona a los agentes
        EquipoController::route(($m[1] ?? '') !== '' ? $m[1] : null, ($m[2] ?? '') !== '' ? $m[2] : null);
    case in_array($path, ['/ayuda', '/ayuda/bienvenida', '/bienvenida', '/bienvenida/listo'], true):   // fase BE: guía de uso por rol · fase BF: recorrido de bienvenida
        AyudaController::route($path);
    case preg_match('#^/guiones(?:/(nuevo|general|\d{1,12})(?:/(guardar|publicar|retirar|borrar|restaurar))?)?$#', $path, $m) === 1:   // fase BD: guiones del supervisor
        GuionesController::route(($m[1] ?? '') !== '' ? $m[1] : null, ($m[2] ?? '') !== '' ? $m[2] : null);
    case preg_match('#^/vacantes(?:/(new|\d{1,12})(?:/([a-z]{3,10}))?)?$#', $path, $m) === 1:
        VacantesController::route(($m[1] ?? '') !== '' ? $m[1] : null, ($m[2] ?? '') !== '' ? $m[2] : null);
    case $path === '/resultados':
        ResultadosController::index();
    case preg_match('#^/reportes(?:/([a-z]{4,10}))?$#', $path, $m) === 1:
        ReportesController::route($m[1] ?? null);
    case preg_match('#^/informes(?:/(?:(\d{1,10})(?:/([a-z]{4,10}))?|(generate)))?$#', $path, $m) === 1:
        InformesController::route(isset($m[1]) && $m[1] !== '' ? (int) $m[1] : null, ($m[2] ?? '') !== '' ? $m[2] : (($m[3] ?? '') !== '' ? $m[3] : null));
    case preg_match('#^/comunicaciones(?:/([a-z]{4,14})(?:/(\d{1,10}|new))?(?:/([a-z]{3,10}))?)?$#', $path, $m) === 1:
        ComunicacionesController::route($m[1] ?? null, ($m[2] ?? '') !== '' ? $m[2] : null, ($m[3] ?? '') !== '' ? $m[3] : null);
    case preg_match('#^/c/([A-Za-z0-9_-]{40,300})$#', $path, $m) === 1:
        PublicController::confirm($m[1]);
    case preg_match('#^/invite/([a-f0-9]{64})$#', $path, $m) === 1:
        InviteController::handle($m[1]);
    case preg_match('#^/u/([A-Za-z0-9_-]{20,100})$#', $path, $m) === 1:
        PublicController::unsubscribe($m[1]);
    case preg_match('#^/r/([A-Za-z0-9_-]{20,100})$#', $path, $m) === 1:
        PublicController::click($m[1]);
    case preg_match('#^/o/([A-Za-z0-9_-]{20,100})$#', $path, $m) === 1:
        PublicController::open($m[1]);
    case $path === '/login':
        AuthController::login();
    case $path === '/login/2fa':
        AuthController::twofa();
    case $path === '/logout':
        AuthController::logout();
    // ---------------------------------------------------------------- Fase AM · datos (solo administradores; van ANTES de la ruta generica /leads/{id}/{accion})
    case preg_match('#^/leads/(\d{1,12})/(anonimizar|fusionar|enviar)$#', $path, $m) === 1:
        DatosController::handle((int) $m[1], $m[2]);
    case preg_match('#^/importar(?:/(\d{1,12})(?:/(simular|start|discard))?)?$#', $path, $m) === 1:
        ImportController::route(($m[1] ?? '') !== '' ? (int) $m[1] : null, ($m[2] ?? '') !== '' ? $m[2] : null);
    // ---------------------------------------------------------------- fin Fase AM · datos
    case preg_match('#^/leads/(\d{1,12})$#', $path, $m) === 1:
        LeadsController::show((int) $m[1]);
    case preg_match('#^/leads/(\d{1,12})/([a-z-]{3,20})$#', $path, $m) === 1:
        LeadActionsController::handle((int) $m[1], $m[2]);
    default:
        \Captacion\Controllers\Responder::errorPage('No encontrado', 'No encontrado', 'Esta página no existe.', 404);
}
