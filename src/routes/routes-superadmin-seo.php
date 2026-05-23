<?php
/**
 * glulando.de — SuperAdmin SEO Routes v1.0
 * Steuerung des SEO-Leadgen-Systems (Auth + Superadmin-Rolle).
 *   Seiten:        GET/POST /seo/pages, POST /seo/pages/{id}/generate,
 *                  PATCH /seo/pages/{id}/publish, DELETE /seo/pages/{id}
 *   DataForSEO:    POST /seo/enrich
 *   Freebie-Kurse: GET/POST /seo/courses, PATCH /seo/courses/{id},
 *                  PATCH /seo/courses/{id}/toggle, DELETE /seo/courses/{id}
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

        // Freebie-Kurs-Bibliothek
        $r->get('/courses', [SeoAdminController::class, 'courses']);
        $r->post('/courses', [SeoAdminController::class, 'createCourse']);
        $r->patch('/courses/{id}/toggle', [SeoAdminController::class, 'toggleCourse']);
        $r->patch('/courses/{id}', [SeoAdminController::class, 'updateCourse']);
        $r->delete('/courses/{id}', [SeoAdminController::class, 'deleteCourse']);
    }, [new AuthMiddleware(), RoleMiddleware::superadmin()]);
};
