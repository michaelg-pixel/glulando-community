<?php
/**
 * glulando.de — Video Heartbeat & Bunny Cost Routes v1.0
 *
 * Member (Auth):      POST /api/v1/video/heartbeat        — Watch-Sekunden melden
 * SuperAdmin (Auth):  GET  /api/v1/superadmin/bunny-costs — Traffic/Kosten pro Tenant
 */

use Glulando\Controllers\VideoHeartbeatController;
use Glulando\Controllers\BunnyCostController;
use Glulando\Middleware\AuthMiddleware;
use Glulando\Middleware\RoleMiddleware;

return function ($router) {
    // Member meldet Watch-Sekunden
    $router->group('/api/v1', function ($r) {
        $r->post('/video/heartbeat', [VideoHeartbeatController::class, 'beat']);
    }, [new AuthMiddleware()]);

    // SuperAdmin Kostenuebersicht
    $router->group('/api/v1/superadmin', function ($r) {
        $r->get('/bunny-costs', [BunnyCostController::class, 'overview']);
    }, [new AuthMiddleware(), RoleMiddleware::superadmin()]);
};
