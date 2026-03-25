<?php
/**
 * glulando — Hub Routes v1.2
 * v1.2: + /leave/{webappId} — Member kann Community verlassen
 */

use Glulando\Controllers\HubController;
use Glulando\Middleware\AuthMiddleware;

return function ($router) {
    $router->group('/api/v1/hub', function ($r) {
        $r->get('/channels', [HubController::class, 'channels']);
        $r->post('/space-seen/{spaceId}', [HubController::class, 'spaceSeen']);
        $r->get('/communities', [HubController::class, 'communities']);
        $r->get('/discover', [HubController::class, 'discover']);
        $r->post('/join/{webappId}', [HubController::class, 'join']);
        $r->post('/leave/{webappId}', [HubController::class, 'leave']);
        $r->post('/seen/{webappId}', [HubController::class, 'seen']);
    }, [new AuthMiddleware()]);
};
