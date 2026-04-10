<?php
/**
 * glulando.de — AI Labels Route v1.0
 * Lightweight member-facing endpoint for AI agent disclosure labels.
 */
use Glulando\Controllers\AiLabelController;
use Glulando\Middleware\AuthMiddleware;

return function ($router) {
    $router->group('/api/v1', function ($r) {
        $r->get('/community/ai-labels', [AiLabelController::class, 'labels']);
    }, [new AuthMiddleware()]);
};
