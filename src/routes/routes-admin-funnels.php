<?php
/**
 * glulando — Funnel Builder Routes v2.1
 * v2.1: + Email Stats/Conversion + Health Check
 */

use Glulando\Controllers\FunnelController;
use Glulando\Controllers\FunnelStepController;
use Glulando\Controllers\FunnelWizardController;
use Glulando\Controllers\FunnelEmailController;
use Glulando\Controllers\FunnelPhoneController;
use Glulando\Controllers\FunnelPushController;
use Glulando\Controllers\FunnelAnalysisController;

return function ($r) {
    $r->get('/funnels', [FunnelController::class, 'index']);
    $r->post('/funnels', [FunnelController::class, 'create']);

    $r->post('/funnels/wizard/chat', [FunnelWizardController::class, 'chat']);
    $r->post('/funnels/wizard/generate', [FunnelWizardController::class, 'generate']);

    $r->get('/funnels/{id}', [FunnelController::class, 'show']);
    $r->patch('/funnels/{id}', [FunnelController::class, 'update']);
    $r->delete('/funnels/{id}', [FunnelController::class, 'delete']);
    $r->post('/funnels/{id}/duplicate', [FunnelController::class, 'duplicate']);
    $r->post('/funnels/{id}/activate', [FunnelController::class, 'activate']);
    $r->post('/funnels/{id}/pause', [FunnelController::class, 'pause']);
    $r->get('/funnels/{id}/stats', [FunnelController::class, 'stats']);
    $r->get('/funnels/{id}/health', [FunnelController::class, 'health']);

    $r->post('/funnels/{id}/steps', [FunnelStepController::class, 'addStep']);
    $r->post('/funnels/{id}/steps/reorder', [FunnelStepController::class, 'reorder']);
    $r->post('/funnels/{id}/steps/positions', [FunnelStepController::class, 'savePositions']);
    $r->patch('/funnels/{id}/steps/{stepId}', [FunnelStepController::class, 'updateStep']);
    $r->delete('/funnels/{id}/steps/{stepId}', [FunnelStepController::class, 'deleteStep']);

    $r->post('/funnels/{id}/connections', [FunnelStepController::class, 'addConnection']);
    $r->delete('/funnels/{id}/connections/{connId}', [FunnelStepController::class, 'deleteConnection']);

    $r->get('/funnels/{id}/emails', [FunnelEmailController::class, 'list']);
    $r->post('/funnels/{id}/emails', [FunnelEmailController::class, 'create']);
    $r->post('/funnels/{id}/emails/generate', [FunnelEmailController::class, 'generate']);
    $r->get('/funnels/{id}/emails/stats', [FunnelEmailController::class, 'fetchStats']);
    $r->get('/funnels/{id}/emails/conversion', [FunnelEmailController::class, 'conversion']);
    $r->patch('/funnels/{id}/emails/{emailId}', [FunnelEmailController::class, 'update']);
    $r->delete('/funnels/{id}/emails/{emailId}', [FunnelEmailController::class, 'delete']);
    $r->post('/funnels/{id}/emails/{emailId}/optimize', [FunnelEmailController::class, 'optimize']);

    $r->get('/funnels/{id}/phone/logs', [FunnelPhoneController::class, 'logs']);
    $r->get('/funnels/{id}/phone/stats', [FunnelPhoneController::class, 'stats']);
    $r->post('/funnels/{id}/phone/generate-script', [FunnelPhoneController::class, 'generateScript']);
    $r->post('/funnels/{id}/phone/save-script', [FunnelPhoneController::class, 'saveScript']);
    $r->post('/funnels/{id}/phone/trigger', [FunnelPhoneController::class, 'trigger']);

    $r->get('/funnels/{id}/push', [FunnelPushController::class, 'list']);
    $r->post('/funnels/{id}/push', [FunnelPushController::class, 'create']);
    $r->get('/funnels/{id}/push/stats', [FunnelPushController::class, 'stats']);
    $r->patch('/funnels/{id}/push/{triggerId}', [FunnelPushController::class, 'update']);
    $r->delete('/funnels/{id}/push/{triggerId}', [FunnelPushController::class, 'delete']);
    $r->post('/funnels/{id}/push/{triggerId}/send', [FunnelPushController::class, 'send']);

    $r->get('/funnels/{id}/analysis', [FunnelAnalysisController::class, 'current']);
    $r->get('/funnels/{id}/analysis/history', [FunnelAnalysisController::class, 'history']);
    $r->post('/funnels/{id}/analysis/run', [FunnelAnalysisController::class, 'run']);
};
