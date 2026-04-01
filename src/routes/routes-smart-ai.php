<?php
/**
 * glulando — Smart AI Routes v1.5
 * v1.5: + Room-Duplikation + Evergreen-Video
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

        // Coaching: Meeting + Video + Evergreen
        $r->patch('/group-coaching/{id}/meeting', [CoachingPitchController::class, 'updateMeeting']);
        $r->get('/group-coaching/{id}/meeting', [CoachingPitchController::class, 'getMeeting']);
        $r->post('/group-coaching/{id}/duplicate', [CoachingPitchController::class, 'duplicateRoom']);
        $r->patch('/group-coaching/{id}/evergreen', [CoachingPitchController::class, 'setEvergreen']);

        // Coaching: Pitch + Kurs-Fragen
        $r->post('/group-coaching/{id}/pitch', [CoachingPitchController::class, 'triggerPitch']);
        $r->get('/group-coaching/{id}/pitch-preview', [CoachingPitchController::class, 'pitchPreview']);
        $r->post('/group-coaching/{id}/course-question', [CoachingPitchController::class, 'courseQuestion']);
        $r->patch('/group-coaching/{id}/auto-pitch', [CoachingPitchController::class, 'toggleAutoPitch']);

        // Admin: Content-Rating + Funnel-Optimizer
        $r->post('/rate-content', [SmartAiController::class, 'rateContent']);
        $r->post('/rate-content/batch', [SmartAiController::class, 'rateContentBatch']);
        $r->post('/funnel-optimize/{id}', [SmartAiController::class, 'funnelOptimize']);
        $r->post('/funnel-optimize/apply', [SmartAiController::class, 'funnelApplyFix']);
        $r->get('/funnel-report', [SmartAiController::class, 'funnelReport']);

    }, [new AuthMiddleware()]);
};
