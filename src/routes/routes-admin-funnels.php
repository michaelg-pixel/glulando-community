<?php
/**
 * glulando — Funnel Builder Routes v1.0
 * Alle Funnel-Endpunkte unter /api/v1/admin/funnels
 */

use Glulando\Controllers\FunnelController;
use Glulando\Controllers\FunnelStepController;

return function ($r) {
    // ─── Funnels CRUD ───────────────────────────────
    $r->get('/funnels', [FunnelController::class, 'index']);
    $r->post('/funnels', [FunnelController::class, 'create']);

    // Static routes FIRST
    // (keine noetig aktuell)

    // Parameterized routes
    $r->get('/funnels/{id}', [FunnelController::class, 'show']);
    $r->patch('/funnels/{id}', [FunnelController::class, 'update']);
    $r->delete('/funnels/{id}', [FunnelController::class, 'delete']);
    $r->post('/funnels/{id}/duplicate', [FunnelController::class, 'duplicate']);
    $r->post('/funnels/{id}/activate', [FunnelController::class, 'activate']);
    $r->post('/funnels/{id}/pause', [FunnelController::class, 'pause']);
    $r->get('/funnels/{id}/stats', [FunnelController::class, 'stats']);

    // ─── Steps ──────────────────────────────────────
    $r->post('/funnels/{id}/steps', [FunnelStepController::class, 'addStep']);
    $r->patch('/funnels/{id}/steps/{stepId}', [FunnelStepController::class, 'updateStep']);
    $r->delete('/funnels/{id}/steps/{stepId}', [FunnelStepController::class, 'deleteStep']);
    $r->post('/funnels/{id}/steps/reorder', [FunnelStepController::class, 'reorder']);
    $r->post('/funnels/{id}/steps/positions', [FunnelStepController::class, 'savePositions']);

    // ─── Connections ────────────────────────────────
    $r->post('/funnels/{id}/connections', [FunnelStepController::class, 'addConnection']);
    $r->delete('/funnels/{id}/connections/{connId}', [FunnelStepController::class, 'deleteConnection']);
};
