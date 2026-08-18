<?php
/**
 * glulando.de — SuperAdmin Mailjet-Kontingent Routes v1.0
 *
 * Muss VOR routes-superadmin.php geladen werden: dort liegen die
 * bestehenden /superadmin/mailjet-Pfade, und statische Pfade sollen
 * in jedem Fall zuerst greifen.
 */

use Glulando\Controllers\SuperAdminMailQuotaController;
use Glulando\Middleware\AuthMiddleware;
use Glulando\Middleware\RoleMiddleware;

return function ($router) {
    $router->group('/api/v1/superadmin', function ($r) {
        $r->get('/mailjet/quota',   [SuperAdminMailQuotaController::class, 'index']);
        $r->patch('/mailjet/quota', [SuperAdminMailQuotaController::class, 'update']);
    }, [new AuthMiddleware(), RoleMiddleware::superadmin()]);
};
