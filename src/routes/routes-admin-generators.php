<?php
/**
 * glulando — Admin Generator & Wizard Routes v1.1
 * v1.1: + Course Coach (flexibler KI-Coach)
 */

use Glulando\Controllers\ContentGeneratorController;
use Glulando\Controllers\CourseGeneratorController;
use Glulando\Controllers\CourseWizardController;
use Glulando\Controllers\CourseCoachController;
use Glulando\Controllers\WebinarWizardController;
use Glulando\Controllers\VslWizardController;
use Glulando\Controllers\VslWizardExtController;
use Glulando\Controllers\QuizWizardController;
use Glulando\Controllers\LandingPageWizardController;
use Glulando\Controllers\LandingPageBuilderController;
use Glulando\Controllers\WebinarLandingGeneratorController;
use Glulando\Controllers\TranscribeController;

return function ($r) {
    // Content Generation
    $r->post('/generate/webinar', [ContentGeneratorController::class, 'generateWebinar']);
    $r->post('/generate/webinar-landing', [WebinarLandingGeneratorController::class, 'generate']);
    $r->post('/generate/course', [ContentGeneratorController::class, 'generateCourse']);
    $r->post('/generate/vsl', [ContentGeneratorController::class, 'generateVsl']);
    $r->post('/generate/landing', [ContentGeneratorController::class, 'generateLanding']);
    $r->post('/generate/emails', [ContentGeneratorController::class, 'generateEmails']);
    $r->post('/generate/image', [ContentGeneratorController::class, 'generateImage']);
    $r->get('/generate/jobs', [ContentGeneratorController::class, 'jobs']);
    $r->get('/generate/jobs/{id}', [ContentGeneratorController::class, 'jobDetail']);
    $r->post('/generate/course-complete', [CourseGeneratorController::class, 'generateComplete']);
    $r->get('/generate/course-progress/{id}', [CourseGeneratorController::class, 'getProgress']);
    $r->get('/generate/tts-providers', [CourseGeneratorController::class, 'ttsProviders']);

    // Course Coach (neuer flexibler KI-Coach)
    $r->post('/course-coach/chat', [CourseCoachController::class, 'chat']);
    $r->post('/course-coach/start', [CourseCoachController::class, 'startPipeline']);
    $r->post('/course-coach/create-pages', [CourseCoachController::class, 'createSalesPages']);

    // Course Wizard (legacy — bleibt fuer Rueckwaertskompatibilitaet)
    $r->post('/course-wizard/chat', [CourseWizardController::class, 'chat']);
    $r->post('/course-wizard/start', [CourseWizardController::class, 'startPipeline']);
    $r->post('/course-wizard/create-pages', [CourseWizardController::class, 'createSalesPages']);

    // Webinar Wizard
    $r->post('/webinar-wizard/chat', [WebinarWizardController::class, 'chat']);
    $r->post('/webinar-wizard/create', [WebinarWizardController::class, 'create']);

    // VSL Wizard
    $r->post('/vsl-wizard/chat', [VslWizardController::class, 'chat']);
    $r->post('/vsl-wizard/create', [VslWizardController::class, 'create']);
    $r->post('/vsl-wizard/voice-preview', [VslWizardExtController::class, 'voicePreview']);
    $r->post('/vsl-wizard/create-salespage', [VslWizardExtController::class, 'createSalespage']);

    // Landing Page Wizard
    $r->post('/landing-wizard/chat', [LandingPageWizardController::class, 'chat']);
    $r->post('/landing-wizard/preview', [LandingPageWizardController::class, 'generatePreview']);
    $r->post('/landing-wizard/create', [LandingPageWizardController::class, 'create']);

    // Visual Page Builder
    $r->get('/lp-builder/{id}', [LandingPageBuilderController::class, 'load']);
    $r->post('/lp-builder/{id}/save', [LandingPageBuilderController::class, 'save']);
    $r->post('/lp-builder/{id}/publish', [LandingPageBuilderController::class, 'publish']);
    $r->post('/lp-builder/{id}/calculate-credits', [LandingPageBuilderController::class, 'calculateCredits']);
    $r->post('/lp-builder/upload', [LandingPageBuilderController::class, 'upload']);

    // Quiz Wizard
    $r->post('/quiz-wizard/chat', [QuizWizardController::class, 'chat']);
    $r->post('/quiz-wizard/create', [QuizWizardController::class, 'create']);

    // Transcription
    $r->post('/courses/transcribe', [TranscribeController::class, 'transcribe']);
};
