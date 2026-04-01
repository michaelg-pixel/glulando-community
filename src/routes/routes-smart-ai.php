<?php
/**
 * glulando — Smart AI Routes v1.3
 * v1.3: + Coaching Pitch (auto-pitch, course-question, preview, toggle)
 * v1.2: FIX — Routes in /api/v1 Group mit AuthMiddleware
 */

use Glulando\Controllers\SmartAiController;
use Glulando\Controllers\CoachingPitchController;
use Glulando\Middleware\AuthMiddleware;

return function ($router) {
    $router->group('/api/v1', function ($r) {

        // Member: Lernpfad
        $r->get('/learning-path', [SmartAiController::class, 'learningPath']);
        $r->post('/learning-path/full', [SmartAiController::class, 'fullLearningPath']);
        $r->get('/progress-overview', [SmartAiController::class, 'progressOverview']);

        // Member: Group Coaching RSVP
        $r->post('/group-coaching/{id}/register', [SmartAiController::class, 'gcRegister']);
        $r->delete('/group-coaching/{id}/register', [SmartAiController::class, 'gcUnregister']);
        $r->get('/group-coaching/{id}/rsvp-status', [SmartAiController::class, 'gcRsvpStatus']);

        // Member + Admin: Coaching Pitch
        $r->post('/group-coaching/{id}/pitch', [CoachingPitchController::class, 'triggerPitch']);
        $r->get('/group-coaching/{id}/pitch-preview', [CoachingPitchController::class, 'pitchPreview']);
        $r->post('/group-coaching/{id}/course-question', [CoachingPitchController::class, 'courseQuestion']);
        $r->patch('/group-coaching/{id}/auto-pitch', [CoachingPitchController::class, 'toggleAutoPitch']);

        // Admin: Content-Rating
        $r->post('/rate-content', [SmartAiController::class, 'rateContent']);
        $r->post('/rate-content/batch', [SmartAiController::class, 'rateContentBatch']);

        // Admin: Funnel-Optimizer
        $r->post('/funnel-optimize/{id}', [SmartAiController::class, 'funnelOptimize']);
        $r->post('/funnel-optimize/apply', [SmartAiController::class, 'funnelApplyFix']);
        $r->get('/funnel-report', [SmartAiController::class, 'funnelReport']);

    }, [new AuthMiddleware()]);
};
