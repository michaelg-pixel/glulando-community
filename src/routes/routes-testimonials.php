<?php
/**
 * glulando.de — Testimonials Routes v1.3
 *
 * Public:
 *   POST /api/v1/testimonials/submit
 *
 * SuperAdmin (via AuthMiddleware + RoleMiddleware::superadmin()):
 *   GET    /api/v1/admin/testimonials
 *   GET    /api/v1/admin/testimonials/settings/all
 *   PATCH  /api/v1/admin/testimonials/settings
 *   GET    /api/v1/admin/testimonials/consent/export   (v1.3 NEU — DSGVO-PDF)
 *   GET    /api/v1/admin/testimonials/{id}
 *   PATCH  /api/v1/admin/testimonials/{id}
 *   DELETE /api/v1/admin/testimonials/{id}
 *
 * v1.3 12.05.2026: + consent/export Route (statisch VOR /{id}).
 * v1.2 12.05.2026: Admin-Routes in Middleware-Group verschoben.
 * v1.1: + settings get/patch.
 */

use Glulando\Controllers\TestimonialController;
use Glulando\Middleware\AuthMiddleware;
use Glulando\Middleware\RoleMiddleware;

return function ($router) {
    // Public submit (multipart/form-data) — keine Auth
    $router->post('/api/v1/testimonials/submit', [TestimonialController::class, 'submit']);

    // SuperAdmin-Group — Auth + Role werden via Middleware geprueft
    $router->group('/api/v1/admin/testimonials', function ($r) {
        // Liste
        $r->get('', [TestimonialController::class, 'adminList']);

        // Statische Pfade VOR Wildcard {id}
        $r->get  ('/settings/all',   [TestimonialController::class, 'adminGetSettings']);
        $r->patch('/settings',       [TestimonialController::class, 'adminSaveSettings']);
        $r->get  ('/consent/export', [TestimonialController::class, 'adminConsentExport']);

        // Detail/Update/Delete
        $r->get   ('/{id}', [TestimonialController::class, 'adminDetail']);
        $r->patch ('/{id}', [TestimonialController::class, 'adminUpdate']);
        $r->delete('/{id}', [TestimonialController::class, 'adminDelete']);
    }, [new AuthMiddleware(), RoleMiddleware::superadmin()]);
};
