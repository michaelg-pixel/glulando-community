<?php
/**
 * glulando — Member Upload Routes v1.3
 * v1.3: + POST /admin/upload/bunny-video (Admin Bunny direct upload)
 */

use Glulando\Controllers\UploadController;
use Glulando\Controllers\AdminBunnyUploadController;
use Glulando\Middleware\AuthMiddleware;
use Glulando\Middleware\RoleMiddleware;

return function ($router) {
    $router->group('/api/v1', function ($r) {
        $r->post('/upload/image', [UploadController::class, 'uploadImage']);
        $r->post('/upload/media', [UploadController::class, 'uploadMedia']);
        $r->get('/upload/my-media', [UploadController::class, 'myMedia']);
        $r->delete('/upload/media/all', [UploadController::class, 'deleteAllMedia']);
        $r->delete('/upload/media/{id}', [UploadController::class, 'deleteMedia']);
    }, [new AuthMiddleware()]);

    $router->group('/api/v1/admin', function ($r) {
        $r->post('/upload/bunny-video', [AdminBunnyUploadController::class, 'uploadVideo']);
    }, [new AuthMiddleware(), RoleMiddleware::admin()]);
};
