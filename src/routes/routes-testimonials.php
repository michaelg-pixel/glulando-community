<?php
/**
 * glulando.de — Testimonials Routes v1.0
 *
 * Public:
 *   POST /api/v1/testimonials/submit
 *
 * SuperAdmin (Auth via Middleware im Controller geprueft):
 *   GET    /api/v1/admin/testimonials
 *   GET    /api/v1/admin/testimonials/{id}
 *   PATCH  /api/v1/admin/testimonials/{id}
 *   DELETE /api/v1/admin/testimonials/{id}
 */

use Glulando\Controllers\TestimonialController;

return function ($router) {
    // Public submit (multipart/form-data)
    $router->post('/api/v1/testimonials/submit', [TestimonialController::class, 'submit']);

    // SuperAdmin
    $router->get   ('/api/v1/admin/testimonials',        [TestimonialController::class, 'adminList']);
    $router->get   ('/api/v1/admin/testimonials/{id}',   [TestimonialController::class, 'adminDetail']);
    $router->patch ('/api/v1/admin/testimonials/{id}',   [TestimonialController::class, 'adminUpdate']);
    $router->delete('/api/v1/admin/testimonials/{id}',   [TestimonialController::class, 'adminDelete']);
};
