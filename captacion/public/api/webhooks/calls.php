<?php
/** Webhook entrante de apps de llamadas (fase BD). Ver Captacion\Controllers\WebhookController::calls y Services\Dialer (token en la URL, 503 sin configurar). */

declare(strict_types=1);

require dirname(__DIR__, 3) . '/src/bootstrap.php';

\Captacion\Controllers\WebhookController::run('calls');
