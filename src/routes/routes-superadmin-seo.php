<?php
/**
 * glulando.de — SuperAdmin SEO Routes v2.1
 * v2.1 23.05.2026: + AutoPilot GET/PATCH /seo/autopilot (Voll-Auto-Schalter).
 * v2.0 23.05.2026: Freebie-Kurse read-only (echte Community-Kurse, webapp 1).
 * Steuerung des SEO-Leadgen-Systems (Auth + Superadmin-Rolle).
 */

use Glulando\Controllers\SeoAdminController;
use Glulando\Middleware\AuthMiddleware;
use Glulando\Middleware\RoleMiddleware;

return function ($router) {
    $router->group('/api/v1/superadmin/seo', function ($r) {
        // Seiten — Static-Pfade VOR Wildcard {id}
        $r->get('/pages', [SeoAdminController::class, 'pages']);
        $r->post('/pages', [SeoAdminController::class, 'createKeywords']);
        $r->post('/pages/{id}/generate', [SeoAdminController::class, 'generate']);
        $r->patch('/pages/{id}/publish', [SeoAdminController::class, 'publishPage']);
        $r->delete('/pages/{id}', [SeoAdminController::class, 'deletePage']);

        // DataForSEO
        $r->post('/enrich', [SeoAdminController::class, 'enrich']);

        // AutoPilot (Voll-Auto)
        $r->get('/autopilot', [SeoAdminController::class, 'autopilotGet']);
        $r->patch('/autopilot', [SeoAdminController::class, 'autopilotSave']);

        // Freebie-Kurse (read-only — echte Kurse der eigenen Community)
        $r->get('/courses', [SeoAdminController::class, 'courses']);
    }, [new AuthMiddleware(), RoleMiddleware::superadmin()]);
};
