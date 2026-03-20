<?php
/**
 * glulando — Funnel Builder Routes v1.1
 * v1.1: + Wizard-Routes (chat, generate)
 */

use Glulando\Controllers\FunnelController;
use Glulando\Controllers\FunnelStepController;
use Glulando\Controllers\FunnelWizardController;

return function ($r) {
    // ─── Funnels CRUD ───────────────────────────────
    $r->get('/funnels', [FunnelController::class, 'index']);
    $r->post('/funnels', [FunnelController::class, 'create']);

    // ─── Wizard (static routes BEFORE {id}) ────────
    $r->post('/funnels/wizard/chat', [FunnelWizardController::class, 'chat']);
    $r->post('/funnels/wizard/generate', [FunnelWizardController::class, 'generate']);

    // ─── Parameterized routes ───────────────────────
    $r->get('/funnels/{id}', [FunnelController::class, 'show']);
    $r->patch('/funnels/{id}', [FunnelController::class, 'update']);
    $r->delete('/funnels/{id}', [FunnelController::class, 'delete']);
    $r->post('/funnels/{id}/duplicate', [FunnelController::class, 'duplicate']);
    $r->post('/funnels/{id}/activate', [FunnelController::class, 'activate']);
    $r->post('/funnels/{id}/pause', [FunnelController::class, 'pause']);
    $r->get('/funnels/{id}/stats', [FunnelController::class, 'stats']);

    // ─── Steps ──────────────────────────────────────
    $r->post('/funnels/{id}/steps', [FunnelStepController::class, 'addStep']);
    $r->post('/funnels/{id}/steps/reorder', [FunnelStepController::class, 'reorder']);
    $r->post('/funnels/{id}/steps/positions', [FunnelStepController::class, 'savePositions']);
    $r->patch('/funnels/{id}/steps/{stepId}', [FunnelStepController::class, 'updateStep']);
    $r->delete('/funnels/{id}/steps/{stepId}', [FunnelStepController::class, 'deleteStep']);

    // ─── Connections ────────────────────────────────
    $r->post('/funnels/{id}/connections', [FunnelStepController::class, 'addConnection']);
    $r->delete('/funnels/{id}/connections/{connId}', [FunnelStepController::class, 'deleteConnection']);
};
