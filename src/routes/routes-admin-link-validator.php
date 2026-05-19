<?php
/**
 * glulando.de - Routes: Admin Link Validator v1.0
 *
 * POST /api/v1/admin/links/validate
 *   Body: { "url": "https://..." }            -> einzelnes Ergebnis
 *   Body: { "urls": ["https://...", ...] }    -> bulk (max 20)
 */

use Glulando\Controllers\AdminLinkController;
use Glulando\Middleware\AuthMiddleware;
use Glulando\Middleware\RoleMiddleware;

return function ($router) {
    $router->group('/api/v1/admin', function ($r) {
        $r->post('/links/validate', [AdminLinkController::class, 'validate']);
    }, [new AuthMiddleware(), RoleMiddleware::admin()]);
};
