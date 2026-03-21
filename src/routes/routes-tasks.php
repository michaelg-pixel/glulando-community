<?php
/**
 * Agent Task Routes v1.0
 * Nacht-Aufgaben Queue + Morgen-Briefing
 */

use Glulando\Controllers\AgentTaskController;
use Glulando\Middleware\AuthMiddleware;

return function ($router) {
    $router->group('/api/v1/agent/tasks', function ($r) {
        $r->post('', [AgentTaskController::class, 'create']);
        $r->get('', [AgentTaskController::class, 'list']);
        $r->get('/briefing', [AgentTaskController::class, 'briefing']);
        $r->post('/briefing/{id}/read', [AgentTaskController::class, 'markRead']);
    }, [new AuthMiddleware()]);
};
