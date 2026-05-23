<?php
/**
 * glulando.de — SuperAdmin SEO Routes v2.0
 * v2.0 23.05.2026: Freebie-Kurse sind jetzt read-only (echte Community-Kurse,
 *     webapp 1) — Course-CRUD-Endpoints entfernt. Nur noch GET /seo/courses.
 * Steuerung des SEO-Leadgen-Systems (Auth + Superadmin-Rolle).
 *   Seiten:        GET/POST /seo/pages, POST /seo/pages/{id}/generate,
 *                  PATCH /seo/pages/{id}/publish, DELETE /seo/pages/{id}
 *   DataForSEO:    POST /seo/enrich
 *   Freebie-Kurse: GET /seo/courses (read-only aus eigener Community)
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

        // Freebie-Kurse (read-only — echte Kurse der eigenen Community)
        $r->get('/courses', [SeoAdminController::class, 'courses']);
    }, [new AuthMiddleware(), RoleMiddleware::superadmin()]);
};
