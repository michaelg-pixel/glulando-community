<?php
/**
 * glulando.de — SuperAdmin Einwilligungen Routes v1.0
 * Nachweis nach Art. 7 Abs. 1 DSGVO. Read-only (Auth + Superadmin-Rolle).
 *
 * Statische Pfade VOR dem allgemeinen /consents, damit /stats und /export
 * nicht in die Liste laufen.
 */

use Glulando\Controllers\SuperAdminConsentController;
use Glulando\Middleware\AuthMiddleware;
use Glulando\Middleware\RoleMiddleware;

return function ($router) {
    $router->group('/api/v1/superadmin', function ($r) {
        $r->get('/consents/stats',  [SuperAdminConsentController::class, 'stats']);
        $r->get('/consents/export', [SuperAdminConsentController::class, 'export']);
        $r->get('/consents',        [SuperAdminConsentController::class, 'index']);
    }, [new AuthMiddleware(), RoleMiddleware::superadmin()]);
};
