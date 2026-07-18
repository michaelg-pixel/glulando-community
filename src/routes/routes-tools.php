<?php
/**
 * glulando — Tool Generator Routes v1.5
 * v1.5: + Public GET /danke/tool/{id} (DS24 Thank-You-Seite, ohne Auth —
 *       Dispatch-Block in public/index.php v3.46)
 * v1.4: + Tool-Verkauf via DS24 (ToolSalesController):
 *       PUT /admin/tools/generated/{id}/pricing,
 *       GET /tools/my-access, GET /tools/{id}/access, POST /tools/{id}/checkout
 * v1.3: + PUT /admin/tools/generated/{id}/link-space (Space-Zuordnung)
 * v1.2: + GET /api/v1/community/tools (read-only Kachel-Liste fuer Spaces)
 * v1.1: + listCourses, + linkCourse
 */

use Glulando\Controllers\ToolGeneratorController;
use Glulando\Controllers\ToolSalesController;
use Glulando\Middleware\AuthMiddleware;
use Glulando\Middleware\RoleMiddleware;

return function ($router) {

    // Public: DS24 Thank-You-Seite nach Tool-Kauf (v1.5, keine Middleware)
    $router->get('/danke/tool/{id}', [ToolSalesController::class, 'thankYou']);

    // Admin Tool Generator
    $router->group('/api/v1/admin', function ($r) {
        $r->get('/tools/courses', [ToolGeneratorController::class, 'listCourses']);
        $r->post('/tools/generate', [ToolGeneratorController::class, 'generate']);
        $r->get('/tools/generated', [ToolGeneratorController::class, 'index']);
        $r->get('/tools/generated/{id}', [ToolGeneratorController::class, 'show']);
        $r->post('/tools/generated/{id}/regenerate', [ToolGeneratorController::class, 'regenerate']);
        $r->put('/tools/generated/{id}/link-course', [ToolGeneratorController::class, 'linkCourse']);
        $r->put('/tools/generated/{id}/link-space', [ToolGeneratorController::class, 'linkSpace']);
        $r->put('/tools/generated/{id}/pricing', [ToolSalesController::class, 'setPricing']);
        $r->delete('/tools/generated/{id}', [ToolGeneratorController::class, 'delete']);
    }, [new AuthMiddleware(), RoleMiddleware::admin()]);

    // Member Tool Generator + Verkauf
    $router->group('/api/v1', function ($r) {
        $r->post('/tools/generate', [ToolGeneratorController::class, 'generate']);
        $r->get('/tools/generated', [ToolGeneratorController::class, 'index']);
        $r->get('/tools/generated/{id}', [ToolGeneratorController::class, 'show']);
        $r->post('/tools/generated/{id}/regenerate', [ToolGeneratorController::class, 'regenerate']);
        $r->delete('/tools/generated/{id}', [ToolGeneratorController::class, 'delete']);

        // Tool-Verkauf (v1.4) — statische Routen VOR {id}-Wildcards
        $r->get('/tools/my-access', [ToolSalesController::class, 'myAccess']);
        $r->get('/tools/{id}/access', [ToolSalesController::class, 'access']);
        $r->post('/tools/{id}/checkout', [ToolSalesController::class, 'checkout']);

        // Read-only Tool-Kacheln fuer Community-Spaces (alle eingeloggten Mitglieder)
        $r->get('/community/tools', [ToolGeneratorController::class, 'communityTools']);
    }, [new AuthMiddleware()]);
};
