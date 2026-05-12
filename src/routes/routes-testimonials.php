<?php
/**
 * glulando.de — Testimonials Routes v1.2
 *
 * Public:
 *   POST /api/v1/testimonials/submit
 *
 * SuperAdmin (via AuthMiddleware + RoleMiddleware::superadmin()):
 *   GET    /api/v1/admin/testimonials
 *   GET    /api/v1/admin/testimonials/settings/all
 *   PATCH  /api/v1/admin/testimonials/settings
 *   GET    /api/v1/admin/testimonials/{id}
 *   PATCH  /api/v1/admin/testimonials/{id}
 *   DELETE /api/v1/admin/testimonials/{id}
 *
 * v1.2 12.05.2026: Admin-Routes in Middleware-Group verschoben
 *       (vorher: Controller rief AuthMiddleware::getUser() auf — Methode existiert nicht
 *       → 500 Serverfehler). Jetzt setzt AuthMiddleware $GLOBALS['auth_user'],
 *       RoleMiddleware prueft die Rolle.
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

        // Settings — statische Pfade VOR Wildcard {id}
        $r->get  ('/settings/all', [TestimonialController::class, 'adminGetSettings']);
        $r->patch('/settings',     [TestimonialController::class, 'adminSaveSettings']);

        // Detail/Update/Delete
        $r->get   ('/{id}', [TestimonialController::class, 'adminDetail']);
        $r->patch ('/{id}', [TestimonialController::class, 'adminUpdate']);
        $r->delete('/{id}', [TestimonialController::class, 'adminDelete']);
    }, [new AuthMiddleware(), RoleMiddleware::superadmin()]);
};
