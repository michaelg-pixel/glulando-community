<?php
/**
 * glulando — Group Invitation Routes
 * Member: einladen, annehmen, ablehnen, pending anzeigen
 */

use Glulando\Controllers\GroupInviteController;
use Glulando\Middleware\AuthMiddleware;

return function ($router) {
    $router->group('/api/v1/group-invitations', function ($r) {
        $r->get('/my-groups',     [GroupInviteController::class, 'myGroups']);
        $r->get('/pending',       [GroupInviteController::class, 'pending']);
        $r->post('',              [GroupInviteController::class, 'create']);
        $r->post('/{id}/accept',  [GroupInviteController::class, 'accept']);
        $r->post('/{id}/decline', [GroupInviteController::class, 'decline']);
    }, [new AuthMiddleware()]);
};
