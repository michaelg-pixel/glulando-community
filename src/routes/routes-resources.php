<?php
/**
 * glulando.de — Resource Library Routes v1.2
 * v1.2 (2026-05-21): + DELETE /api/v1/admin/resources/{id} — Resource loeschen.
 * v1.1 (2026-05-21): + POST /api/v1/admin/resources/upload — manueller PDF-Upload.
 * Public View (kein Auth):  GET /resources/{id}        — HTML/PDF aufrufen
 * Member (Auth):            GET /api/v1/resources      — Liste public Resources
 * Admin (Auth+Role):        POST   /api/v1/admin/resources/generate — KI generiert
 * Admin (Auth+Role):        POST   /api/v1/admin/resources/upload   — PDF hochladen
 * Admin (Auth+Role):        DELETE /api/v1/admin/resources/{id}     — loeschen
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

    // Admin: KI generiert Resources + manueller Upload + loeschen
    $router->group('/api/v1/admin', function ($r) {
        $r->post('/resources/generate', [PdfResourceController::class, 'adminGenerate']);
        $r->post('/resources/upload', [PdfResourceController::class, 'upload']);
        $r->delete('/resources/{id}', [PdfResourceController::class, 'deleteResource']);
    }, [new AuthMiddleware(), RoleMiddleware::admin()]);
};
