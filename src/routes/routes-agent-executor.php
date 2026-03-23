<?php
/**
 * glulando — Agent Executor Routes v1.0
 * KI-gesteuerte Plattform-Aktionen
 */

use Glulando\Controllers\AgentExecutorController;
use Glulando\Middleware\AuthMiddleware;
use Glulando\Middleware\RoleMiddleware;

return function ($router) {
    $router->group('/api/v1/admin', function ($r) {
        $r->post('/agent/execute', [AgentExecutorController::class, 'execute']);
    }, [new AuthMiddleware(), RoleMiddleware::admin()]);
};
