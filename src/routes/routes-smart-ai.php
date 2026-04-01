<?php
/**
 * glulando — Smart AI Routes v1.1
 * v1.1: + Group Coaching RSVP + Reminder-Status
 */

use Glulando\Controllers\SmartAiController;

return function ($r) {
    // ═══ Member: Lernpfad ═══
    $r->get('/learning-path', [SmartAiController::class, 'learningPath']);
    $r->post('/learning-path/full', [SmartAiController::class, 'fullLearningPath']);
    $r->get('/progress-overview', [SmartAiController::class, 'progressOverview']);

    // ═══ Member: Group Coaching RSVP ═══
    $r->post('/group-coaching/{id}/register', [SmartAiController::class, 'gcRegister']);
    $r->delete('/group-coaching/{id}/register', [SmartAiController::class, 'gcUnregister']);
    $r->get('/group-coaching/{id}/rsvp-status', [SmartAiController::class, 'gcRsvpStatus']);

    // ═══ Admin: Content-Rating ═══
    $r->post('/rate-content', [SmartAiController::class, 'rateContent']);
    $r->post('/rate-content/batch', [SmartAiController::class, 'rateContentBatch']);

    // ═══ Admin: Funnel-Optimizer ═══
    $r->post('/funnel-optimize/{id}', [SmartAiController::class, 'funnelOptimize']);
    $r->post('/funnel-optimize/apply', [SmartAiController::class, 'funnelApplyFix']);
    $r->get('/funnel-report', [SmartAiController::class, 'funnelReport']);
};
