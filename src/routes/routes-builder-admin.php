<?php
/**
 * glulando.de — Builder Admin Routes v1.6 (03.07.2026)
 *
 * KI-Funnel/Page-Builder — Admin-CRUD + KI (tenant-scoped).
 *   GET    /api/v1/admin/builder/pages
 *   GET    /api/v1/admin/builder/pages/{id}
 *   POST   /api/v1/admin/builder/pages
 *   PATCH  /api/v1/admin/builder/pages/{id}
 *   DELETE /api/v1/admin/builder/pages/{id}
 *   POST   /api/v1/admin/builder/ai/generate             (v1.1)
 *   POST   /api/v1/admin/builder/ai/edit-block           (v1.1)
 *   POST   /api/v1/admin/builder/ai/edit-page            (v1.6, ganze Seite)
 *   POST   /api/v1/admin/builder/ai/generate-funnel      (v1.2)
 *   POST   /api/v1/admin/builder/preview                 (v1.2, Live-Vorschau)
 *   GET    /api/v1/admin/builder/leads                   (v1.3)
 *   GET    /api/v1/admin/builder/leads/export            (v1.3, CSV)
 *   POST   /api/v1/admin/builder/ai/generate-image       (v1.4, Einzelbild)
 *   POST   /api/v1/admin/builder/ai/generate-images/{id} (v1.4, alle Prompts einer Seite)
 *   POST   /api/v1/admin/builder/ai/generate-from-image  (v1.5, Screenshot-Nachbau)
 *
 * Statische Routen VOR den {id}-Wildcards registriert.
 */

use Glulando\Controllers\BuilderPageController;
use Glulando\Controllers\BuilderAiController;
use Glulando\Controllers\BuilderPageAiController;
use Glulando\Controllers\BuilderFunnelAiController;
use Glulando\Controllers\BuilderImageAiController;
use Glulando\Controllers\BuilderVisionAiController;
use Glulando\Controllers\BuilderLeadController;
use Glulando\Middleware\AuthMiddleware;
use Glulando\Middleware\RoleMiddleware;

return function ($router) {
    $router->group('/api/v1/admin', function ($r) {
        // Statisch zuerst (Regel: vor Wildcards)
        $r->post('/builder/ai/generate',            [BuilderAiController::class, 'generate']);
        $r->post('/builder/ai/edit-block',          [BuilderAiController::class, 'editBlock']);
        $r->post('/builder/ai/edit-page',           [BuilderPageAiController::class, 'editPage']);
        $r->post('/builder/ai/generate-funnel',     [BuilderFunnelAiController::class, 'generateFunnel']);
        $r->post('/builder/ai/generate-image',      [BuilderImageAiController::class, 'generateImage']);
        $r->post('/builder/ai/generate-from-image', [BuilderVisionAiController::class, 'generateFromImage']);
        $r->post('/builder/preview',                [BuilderFunnelAiController::class, 'preview']);

        $r->post('/builder/ai/generate-images/{id}', [BuilderImageAiController::class, 'generatePageImages']);

        $r->get('/builder/leads',        [BuilderLeadController::class, 'list']);
        $r->get('/builder/leads/export', [BuilderLeadController::class, 'export']);

        $r->get('/builder/pages',         [BuilderPageController::class, 'list']);
        $r->post('/builder/pages',        [BuilderPageController::class, 'create']);
        $r->get('/builder/pages/{id}',    [BuilderPageController::class, 'get']);
        $r->patch('/builder/pages/{id}',  [BuilderPageController::class, 'update']);
        $r->delete('/builder/pages/{id}', [BuilderPageController::class, 'delete']);
    }, [new AuthMiddleware(), RoleMiddleware::admin()]);
};
