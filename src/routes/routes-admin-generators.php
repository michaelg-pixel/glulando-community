<?php
/**
 * glulando — Admin Generator & Wizard Routes v1.7
 * v1.7: + Story-Slides + Story→Reel Routes
 * v1.6: + Reel Preview Route (2-Schritt-Flow)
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
use Glulando\Controllers\LandingPageKiController;
use Glulando\Controllers\WebinarLandingGeneratorController;
use Glulando\Controllers\TranscribeController;
use Glulando\Controllers\ContentGeneratorV2Controller;
use Glulando\Controllers\ReelGeneratorController;
use Glulando\Controllers\StoryGeneratorController;

return function ($r) {
    // ═══ Reel / Short Generator (2-Schritt-Flow) ═══
    $r->post('/generate/reel-preview', [ReelGeneratorController::class, 'preview']);
    $r->post('/generate/reel', [ReelGeneratorController::class, 'generate']);
    $r->post('/generate/reel-script', [ReelGeneratorController::class, 'scriptOnly']);
    $r->get('/reels', [ReelGeneratorController::class, 'list']);
    $r->get('/reels/{id}/download', [ReelGeneratorController::class, 'download']);

    // ═══ Story Generator (Slides + Story→Reel) ═══
    $r->post('/generate/story-slides', [StoryGeneratorController::class, 'generateSlides']);
    $r->post('/generate/story-to-reel', [StoryGeneratorController::class, 'toReel']);

    // ═══ Content V2 Pipeline ═══
    $r->post('/content-v2/course/structure', [ContentGeneratorV2Controller::class, 'courseStructure']);
    $r->post('/content-v2/course/lesson', [ContentGeneratorV2Controller::class, 'courseLesson']);
    $r->post('/content-v2/course/render', [ContentGeneratorV2Controller::class, 'courseRender']);
    $r->post('/content-v2/webinar/structure', [ContentGeneratorV2Controller::class, 'webinarStructure']);
    $r->post('/content-v2/webinar/section', [ContentGeneratorV2Controller::class, 'webinarSection']);
    $r->post('/content-v2/webinar/render', [ContentGeneratorV2Controller::class, 'webinarRender']);
    $r->post('/content-v2/preview/action', [ContentGeneratorV2Controller::class, 'previewAction']);
    $r->get('/content-v2/preview/{id}', [ContentGeneratorV2Controller::class, 'previewState']);

    // ═══ Content Generation (V1) ═══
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

    // Course Coach
    $r->post('/course-coach/chat', [CourseCoachController::class, 'chat']);
    $r->post('/course-coach/start', [CourseCoachController::class, 'startPipeline']);
    $r->post('/course-coach/create-pages', [CourseCoachController::class, 'createSalesPages']);

    // Course Wizard (legacy)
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
    $r->post('/lp-builder/ki-blueprint',    [LandingPageKiController::class, 'generate']);
    $r->post('/lp-builder/ki-fill-section', [LandingPageKiController::class, 'fillSection']);
    $r->post('/lp-builder/ki-improve-text', [LandingPageKiController::class, 'improveText']);
    $r->post('/lp-builder/ki-analyze',      [LandingPageKiController::class, 'analyzeConversion']);
    $r->post('/lp-builder/ki-copilot',      [LandingPageKiController::class, 'copilotChat']);
    $r->post('/lp-builder/upload',          [LandingPageBuilderController::class, 'upload']);
    $r->get('/lp-builder/{id}',             [LandingPageBuilderController::class, 'load']);
    $r->post('/lp-builder/{id}/save',       [LandingPageBuilderController::class, 'save']);
    $r->post('/lp-builder/{id}/publish',    [LandingPageBuilderController::class, 'publish']);
    $r->post('/lp-builder/{id}/calculate-credits', [LandingPageBuilderController::class, 'calculateCredits']);

    // Quiz Wizard
    $r->post('/quiz-wizard/chat', [QuizWizardController::class, 'chat']);
    $r->post('/quiz-wizard/create', [QuizWizardController::class, 'create']);

    // Transcription
    $r->post('/courses/transcribe', [TranscribeController::class, 'transcribe']);
};
