<?php
/**
 * glulando — Quiz Link Routes v1.0
 */

use Glulando\Controllers\QuizLinkController;
use Glulando\Middleware\AuthMiddleware;
use Glulando\Middleware\RoleMiddleware;

return function ($router) {
    $router->group('/api/v1/admin', function ($r) {
        $r->post('/quizzes/{id}/link/{courseId}', [QuizLinkController::class, 'link']);
        $r->delete('/quizzes/{id}/unlink/{courseId}', [QuizLinkController::class, 'unlink']);
    }, [new AuthMiddleware(), RoleMiddleware::admin()]);
};
