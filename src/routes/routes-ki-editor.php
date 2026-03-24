<?php
/**
 * routes-ki-editor.php — KI-Editor-Copilot Routes
 */
use Glulando\Controllers\KiEditorCopilotController;
use Glulando\Middleware\AuthMiddleware;
use Glulando\Middleware\RoleMiddleware;

return function ($router) {
    $router->group('/api/v1/admin', function ($r) {
        $r->get('/pages/{id}/ki-context',  [KiEditorCopilotController::class, 'getContext']);
        $r->post('/pages/{id}/ki-edit',    [KiEditorCopilotController::class, 'generateEdit']);
        $r->post('/pages/{id}/ki-apply',   [KiEditorCopilotController::class, 'applyEdit']);
        $r->post('/pages/{id}/ki-undo',    [KiEditorCopilotController::class, 'undoEdit']);
    }, [new AuthMiddleware(), RoleMiddleware::admin()]);
};
