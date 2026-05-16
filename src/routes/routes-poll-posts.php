<?php
/**
 * routes-poll-posts.php v1.0
 * Endpoints für Umfragen in Posts
 *  GET    /api/v1/community/polls/{id}        → Poll-Daten + counts (alle Auth-User)
 *  POST   /api/v1/community/polls/{id}/vote   → Stimme abgeben (alle Auth-User)
 *  POST   /api/v1/community/polls/{id}/set    → Poll setzen (Admin)
 *  DELETE /api/v1/community/polls/{id}        → Poll entfernen (Admin)
 */

use Glulando\Controllers\PollPostController;
use Glulando\Middleware\AuthMiddleware;
use Glulando\Middleware\RoleMiddleware;

return function ($router) {
    // Member + Admin: lesen + voten
    $router->group('/api/v1/community/polls', function ($r) {
        $r->get('/{id}', [PollPostController::class, 'get']);
        $r->post('/{id}/vote', [PollPostController::class, 'vote']);
    }, [new AuthMiddleware()]);

    // Admin only: setzen + entfernen
    $router->group('/api/v1/community/polls', function ($r) {
        $r->post('/{id}/set', [PollPostController::class, 'set']);
        $r->delete('/{id}', [PollPostController::class, 'remove']);
    }, [new AuthMiddleware(), RoleMiddleware::admin()]);
};
