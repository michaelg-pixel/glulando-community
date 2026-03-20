<?php
/**
 * glulando — Funnel Builder Routes v2.8
 * v2.8: + Autoresponder-Data Endpoint, Step Email-Config
 * v2.7: + Automation Engine (trigger, leads, cron)
 */

use Glulando\Controllers\FunnelController;
use Glulando\Controllers\FunnelStepController;
use Glulando\Controllers\FunnelWizardController;
use Glulando\Controllers\FunnelEmailController;
use Glulando\Controllers\FunnelPhoneController;
use Glulando\Controllers\FunnelPushController;
use Glulando\Controllers\FunnelAnalysisController;
use Glulando\Controllers\FunnelExtController;
use Glulando\Controllers\FunnelStepStatsController;
use Glulando\Controllers\FunnelSplitTestController;
use Glulando\Controllers\FunnelAutomationController;

return function ($r) {
    $r->get('/funnels', [FunnelController::class, 'index']);
    $r->post('/funnels', [FunnelController::class, 'create']);

    // Autoresponder-Daten (statisch VOR Wildcard!)
    $r->get('/autoresponder/data', [FunnelEmailController::class, 'autoresponderData']);

    $r->post('/funnels/wizard/chat', [FunnelWizardController::class, 'chat']);
    $r->post('/funnels/wizard/generate', [FunnelWizardController::class, 'generate']);

    $r->get('/funnels/{id}', [FunnelController::class, 'show']);
    $r->patch('/funnels/{id}', [FunnelController::class, 'update']);
    $r->delete('/funnels/{id}', [FunnelController::class, 'delete']);
    $r->post('/funnels/{id}/duplicate', [FunnelController::class, 'duplicate']);
    $r->post('/funnels/{id}/activate', [FunnelController::class, 'activate']);
    $r->post('/funnels/{id}/pause', [FunnelController::class, 'pause']);
    $r->get('/funnels/{id}/stats', [FunnelController::class, 'stats']);
    $r->get('/funnels/{id}/health', [FunnelExtController::class, 'health']);
    $r->get('/funnels/{id}/credit-preview', [FunnelStepController::class, 'creditPreview']);

    // Automation Engine
    $r->post('/funnels/{id}/trigger', [FunnelAutomationController::class, 'trigger']);
    $r->get('/funnels/{id}/leads', [FunnelAutomationController::class, 'listLeads']);
    $r->post('/funnels/{id}/leads', [FunnelAutomationController::class, 'addLead']);
    $r->get('/funnels/{id}/leads/{leadId}/progress', [FunnelAutomationController::class, 'leadProgress']);

    // Live Step-Tracking
    $r->get('/funnels/{id}/steps/live', [FunnelStepStatsController::class, 'liveStats']);

    $r->post('/funnels/{id}/steps', [FunnelStepController::class, 'addStep']);
    $r->post('/funnels/{id}/steps/reorder', [FunnelStepController::class, 'reorder']);
    $r->post('/funnels/{id}/steps/positions', [FunnelStepController::class, 'savePositions']);

    // Email-Config pro Step (statisch VOR Wildcard stepId!)
    $r->get('/funnels/{id}/steps/{stepId}/email-config', [FunnelEmailController::class, 'getStepConfig']);
    $r->patch('/funnels/{id}/steps/{stepId}/email-config', [FunnelEmailController::class, 'saveStepConfig']);

    $r->get('/funnels/{id}/steps/{stepId}', [FunnelStepController::class, 'getStep']);
    $r->patch('/funnels/{id}/steps/{stepId}', [FunnelStepController::class, 'updateStep']);
    $r->delete('/funnels/{id}/steps/{stepId}', [FunnelStepController::class, 'deleteStep']);

    $r->post('/funnels/{id}/connections', [FunnelStepController::class, 'addConnection']);
    $r->delete('/funnels/{id}/connections/{connId}', [FunnelStepController::class, 'deleteConnection']);

    // A/B Split-Test — statisch VOR Wildcard
    $r->post('/funnels/{id}/split-tests/{stepId}/winner', [FunnelSplitTestController::class, 'setWinner']);
    $r->get('/funnels/{id}/split-tests/{stepId}', [FunnelSplitTestController::class, 'get']);
    $r->post('/funnels/{id}/split-tests/{stepId}', [FunnelSplitTestController::class, 'save']);

    $r->get('/funnels/{id}/emails', [FunnelEmailController::class, 'list']);
    $r->post('/funnels/{id}/emails', [FunnelEmailController::class, 'create']);
    $r->post('/funnels/{id}/emails/generate', [FunnelEmailController::class, 'generate']);
    $r->get('/funnels/{id}/emails/stats', [FunnelExtController::class, 'emailStats']);
    $r->get('/funnels/{id}/emails/conversion', [FunnelExtController::class, 'emailConversion']);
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
