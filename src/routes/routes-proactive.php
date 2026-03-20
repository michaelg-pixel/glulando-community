<?php
/**
 * Proactive Agent Routes v1.0
 * Agent-Bubble pollt pending, markiert delivered, JS-Trigger.
 */

use Glulando\Controllers\ProactiveAgentController;
use Glulando\Middleware\AuthMiddleware;

return function ($router) {
    $router->group('/api/v1/agent/proactive', function ($r) {
        $r->get('/pending', [ProactiveAgentController::class, 'pending']);
        $r->post('/{id}/delivered', [ProactiveAgentController::class, 'delivered']);
        $r->post('/trigger', [ProactiveAgentController::class, 'triggerFromClient']);
    }, [new AuthMiddleware()]);
};
