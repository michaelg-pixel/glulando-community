<?php
/**
 * glulando.de — Resource Library Routes v1.0
 * Public View (kein Auth):  GET /resources/{id}        — HTML/PDF aufrufen
 * Member (Auth):            GET /api/v1/resources      — Liste public Resources
 * Admin (Auth+Role):        POST /api/v1/admin/resources/generate — KI generiert
 */

use Glulando\Controllers\PdfResourceController;
use Glulando\Middleware\AuthMiddleware;
use Glulando\Middleware\RoleMiddleware;

return function ($router) {
    // Public View (kein Auth — Resource ist offentlich pro is_public=1)
    $router->get('/resources/{id}', [PdfResourceController::class, 'view']);

    // Member-Liste
    $router->group('/api/v1', function ($r) {
        $r->get('/resources', [PdfResourceController::class, 'publicList']);
    }, [new AuthMiddleware()]);

    // Admin: KI generiert Resources
    $router->group('/api/v1/admin', function ($r) {
        $r->post('/resources/generate', [PdfResourceController::class, 'adminGenerate']);
    }, [new AuthMiddleware(), RoleMiddleware::admin()]);
};
