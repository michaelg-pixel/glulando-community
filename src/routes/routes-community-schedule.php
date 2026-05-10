<?php
/**
 * glulando — Community Schedule Routes v1.1
 * v1.1: + PATCH/DELETE /community/schedule-post/{id} (Member darf eigene geplante Posts editieren/loeschen)
 *       Controller filtert intern via user_id => kein Cross-User-Risiko.
 * v1.0: POST /community/schedule-post
 */

use Glulando\Controllers\ScheduledPostController;
use Glulando\Middleware\AuthMiddleware;

return function ($router) {
    $router->group('/api/v1/community', function ($r) {
        $r->post('/schedule-post', [ScheduledPostController::class, 'store']);
        $r->patch('/schedule-post/{id}', [ScheduledPostController::class, 'update']);
        $r->delete('/schedule-post/{id}', [ScheduledPostController::class, 'destroy']);
    }, [new AuthMiddleware()]);
};
