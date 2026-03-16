<?php
/**
 * glulando — Member Upload Routes v1.0
 * Bild + Media Upload fuer Members (Chat, Community, etc.)
 */

use Glulando\Controllers\UploadController;
use Glulando\Middleware\AuthMiddleware;

return function ($router) {
    $router->group('/api/v1', function ($r) {
        $r->post('/upload/image', [UploadController::class, 'uploadImage']);
        $r->post('/upload/media', [UploadController::class, 'uploadMedia']);
    }, [new AuthMiddleware()]);
};
