<?php
/**
 * glulando — Member Upload Routes v1.1
 * v1.1: + my-media, + delete media
 */

use Glulando\Controllers\UploadController;
use Glulando\Middleware\AuthMiddleware;

return function ($router) {
    $router->group('/api/v1', function ($r) {
        $r->post('/upload/image', [UploadController::class, 'uploadImage']);
        $r->post('/upload/media', [UploadController::class, 'uploadMedia']);
        $r->get('/upload/my-media', [UploadController::class, 'myMedia']);
        $r->delete('/upload/media/{id}', [UploadController::class, 'deleteMedia']);
    }, [new AuthMiddleware()]);
};
