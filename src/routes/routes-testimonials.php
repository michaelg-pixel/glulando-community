<?php
/**
 * glulando.de — Testimonials Routes v1.1
 *
 * Public:
 *   POST /api/v1/testimonials/submit
 *
 * SuperAdmin (Auth via Middleware im Controller geprueft):
 *   GET    /api/v1/admin/testimonials
 *   GET    /api/v1/admin/testimonials/settings/all
 *   PATCH  /api/v1/admin/testimonials/settings
 *   GET    /api/v1/admin/testimonials/{id}
 *   PATCH  /api/v1/admin/testimonials/{id}
 *   DELETE /api/v1/admin/testimonials/{id}
 *
 * v1.1: + settings get/patch (Erklär-Video URL, Notification-Email, Erklär-Text)
 *       Statische /settings-Routes VOR den /{id}-Wildcard-Routes registriert.
 */

use Glulando\Controllers\TestimonialController;

return function ($router) {
    // Public submit (multipart/form-data)
    $router->post('/api/v1/testimonials/submit', [TestimonialController::class, 'submit']);

    // SuperAdmin Liste
    $router->get('/api/v1/admin/testimonials', [TestimonialController::class, 'adminList']);

    // SuperAdmin Settings — statische Pfade VOR Wildcard {id}
    $router->get  ('/api/v1/admin/testimonials/settings/all', [TestimonialController::class, 'adminGetSettings']);
    $router->patch('/api/v1/admin/testimonials/settings',     [TestimonialController::class, 'adminSaveSettings']);

    // SuperAdmin Detail/Update/Delete
    $router->get   ('/api/v1/admin/testimonials/{id}', [TestimonialController::class, 'adminDetail']);
    $router->patch ('/api/v1/admin/testimonials/{id}', [TestimonialController::class, 'adminUpdate']);
    $router->delete('/api/v1/admin/testimonials/{id}', [TestimonialController::class, 'adminDelete']);
};
