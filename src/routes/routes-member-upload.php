<?php
/**
 * glulando — Member Upload Routes v1.2
 * v1.2: + DELETE /upload/media/all (alle Medien loeschen)
 * v1.1: + my-media, + delete media
 */

use Glulando\Controllers\UploadController;
use Glulando\Middleware\AuthMiddleware;

return function ($router) {
    $router->group('/api/v1', function ($r) {
        $r->post('/upload/image', [UploadController::class, 'uploadImage']);
        $r->post('/upload/media', [UploadController::class, 'uploadMedia']);
        $r->get('/upload/my-media', [UploadController::class, 'myMedia']);
        // Statische Route MUSS vor der Wildcard {id} stehen
        $r->delete('/upload/media/all', [UploadController::class, 'deleteAllMedia']);
        $r->delete('/upload/media/{id}', [UploadController::class, 'deleteMedia']);
    }, [new AuthMiddleware()]);
};
