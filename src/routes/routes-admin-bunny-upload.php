<?php
/**
 * glulando.de — Admin Bunny Upload Routes v1.0
 *
 * Admin (Auth+Role): POST /api/v1/admin/bunny/create-video
 *   Legt ein leeres Bunny-Video an + liefert TUS-Signatur fuer Direct-Upload.
 */

use Glulando\Controllers\AdminBunnyUploadController;
use Glulando\Middleware\AuthMiddleware;
use Glulando\Middleware\RoleMiddleware;

return function ($router) {
    $router->group('/api/v1/admin/bunny', function ($r) {
        $r->post('/create-video', [AdminBunnyUploadController::class, 'createVideo']);
    }, [new AuthMiddleware(), RoleMiddleware::admin()]);
};
