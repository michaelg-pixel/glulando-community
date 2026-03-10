<?php
/**
 * glulando — Avatar Routes v1.0
 * Agent-Avatar (Admin) + Profilbild (Member)
 */

use Glulando\Controllers\AvatarController;
use Glulando\Middleware\AuthMiddleware;
use Glulando\Middleware\RoleMiddleware;

return function ($router) {

    // Admin: Agent-Avatar verwalten
    $router->group('/api/v1/admin', function ($r) {
        $r->get('/settings/agent-avatar', [AvatarController::class, 'getAgentAvatar']);
        $r->patch('/settings/agent-avatar', [AvatarController::class, 'saveAgentAvatar']);
        $r->post('/settings/agent-avatar/upload', [AvatarController::class, 'uploadAgentAvatar']);
    }, [new AuthMiddleware(), RoleMiddleware::admin()]);

    // Member: Profilbild hochladen
    $router->group('/api/v1', function ($r) {
        $r->post('/avatar/upload', [AvatarController::class, 'uploadMemberAvatar']);
        $r->get('/avatar/agent', [AvatarController::class, 'getPublicAgentAvatar']);
    }, [new AuthMiddleware()]);
};
