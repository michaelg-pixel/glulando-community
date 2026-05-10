<?php
/**
 * glulando — Community Schedule Routes v1.0
 *
 * Dünne Wrapper-Route die das Schedule-Posten an den ScheduledPostController
 * weitergibt, aber OHNE FeatureMiddleware/RoleMiddleware-Beschränkungen
 * (nur AuthMiddleware via globaler /api/v1-Group). User darf nur eigene Posts
 * schedulen — Controller liest $user->sub und $user->tid aus dem JWT.
 *
 * Genutzt von member-wa-composer-extras.js (🕐 Geplant Button).
 */

use Glulando\Controllers\ScheduledPostController;
use Glulando\Middleware\AuthMiddleware;

return function ($router) {
    $router->group('/api/v1/community', function ($r) {
        $r->post('/schedule-post', [ScheduledPostController::class, 'store']);
    }, [new AuthMiddleware()]);
};
