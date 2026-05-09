<?php
/**
 * glulando — Coach-DM Routes
 * Member nutzt einen DM-Voucher zum priorisierten Nachrichten-Senden an den Coach.
 */

use Glulando\Controllers\CoachDmController;
use Glulando\Middleware\AuthMiddleware;

return function ($router) {
    $router->group('/api/v1', function ($r) {
        $r->get('/coach-dm/status', [CoachDmController::class, 'status']);
        $r->post('/coach-dm/send',  [CoachDmController::class, 'send']);
    }, [new AuthMiddleware()]);
};
