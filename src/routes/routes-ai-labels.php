<?php
/**
 * glulando.de — AI Labels Route v1.1
 * v1.1: + /ai/voice-polish (Diktat-Korrektur, SuperAdmin-Check im Controller).
 * Lightweight member-facing endpoint for AI agent disclosure labels.
 */
use Glulando\Controllers\AiLabelController;
use Glulando\Controllers\VoicePolishController;
use Glulando\Middleware\AuthMiddleware;

return function ($router) {
    $router->group('/api/v1', function ($r) {
        $r->get('/community/ai-labels', [AiLabelController::class, 'labels']);
        $r->post('/ai/voice-polish',    [VoicePolishController::class, 'polish']);
    }, [new AuthMiddleware()]);
};
