<?php
/**
 * glulando — Agent Executor Routes v1.1
 * v1.1: + execute-ext (Lektionen, Webinare, Quizzes, Kurs-Status)
 * KI-gesteuerte Plattform-Aktionen
 */

use Glulando\Controllers\AgentExecutorController;
use Glulando\Controllers\AgentExecutorExtController;
use Glulando\Middleware\AuthMiddleware;
use Glulando\Middleware\RoleMiddleware;

return function ($router) {
    $router->group('/api/v1/admin', function ($r) {
        $r->post('/agent/execute', [AgentExecutorController::class, 'execute']);
        $r->post('/agent/execute-ext', [AgentExecutorExtController::class, 'execute']);
    }, [new AuthMiddleware(), RoleMiddleware::admin()]);
};
