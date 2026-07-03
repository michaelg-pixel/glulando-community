<?php
/**
 * glulando — Admin Generator & Wizard Routes v3.2
 * v3.2: + /lp-builder/ki-clone — 1:1 Screenshot-Klon in den Page Builder
 * v3.1: + /course-coach/launch-image/generate — AI-Hero-Bild-Generator (fal.ai)
 * v3.0: + /course-coach/launch-content/* (7-Tage-Launch-Plan in ContentFlow)
 * v2.9: + /course-coach/community-announcement/* (preview + publish)
 * v2.8: + /course-coach/email-sequence/generate — AI-Launch-Serie nach Kurs-Kauf
 * v2.7: + /course-coach/launch-hub/{id} — Wow-Hub nach Kurserstellung
 * v2.6: + /legal/open-in-builder/{type} — Legal-Seiten im Page Builder öffnen
 * v2.5: + Infographic Routes (Gemini prompt + fal.ai generate)
 */

use Glulando\Controllers\ContentGeneratorController;
use Glulando\Controllers\CourseGeneratorController;
use Glulando\Controllers\CourseWizardController;
use Glulando\Controllers\CourseCoachController;
use Glulando\Controllers\CourseLaunchHubController;
use Glulando\Controllers\CourseEmailSequenceController;
use Glulando\Controllers\CourseCommunityAnnouncementController;
use Glulando\Controllers\CourseLaunchContentController;
use Glulando\Controllers\CourseLaunchImageController;
use Glulando\Controllers\NicheResearchController;
use Glulando\Controllers\CourseProductionController;
use Glulando\Controllers\CourseCheckoutController;
use Glulando\Controllers\CourseBatchController;
use Glulando\Controllers\WebinarWizardController;
use Glulando\Controllers\VslWizardController;
use Glulando\Controllers\VslWizardExtController;
use Glulando\Controllers\QuizWizardController;
use Glulando\Controllers\LandingPageWizardController;
use Glulando\Controllers\LandingPageBuilderController;
use Glulando\Controllers\LandingPageKiController;
use Glulando\Controllers\LandingPageCloneController;
use Glulando\Controllers\LegalBuilderBridgeController;
use Glulando\Controllers\WebinarLandingGeneratorController;
use Glulando\Controllers\TranscribeController;
use Glulando\Controllers\ContentGeneratorV2Controller;
use Glulando\Controllers\ReelGeneratorController;
use Glulando\Controllers\StoryGeneratorController;
use Glulando\Controllers\ContentToolkitController;
use Glulando\Controllers\InfographicController;

return function ($r) {
    // ═══ Infographic (Gemini + fal.ai) — v2.5 ═══
    $r->post('/infographic/prompt',   [InfographicController::class, 'generatePrompt']);
    $r->post('/infographic/generate', [InfographicController::class, 'generateImage']);

    // ═══ Course Queue Overview ═══
    $r->get('/course-queue/active', [CourseProductionController::class, 'queueOverview']);

    // ═══ Course Checkout ═══
    $r->get('/course-tiers', [CourseCheckoutController::class, 'listTiers']);
    $r->post('/course-tiers', [CourseCheckoutController::class, 'createTier']);
    $r->put('/course-tiers/{id}', [CourseCheckoutController::class, 'updateTier']);
    $r->post('/course-tiers/assign', [CourseCheckoutController::class, 'assignTier']);
    $r->post('/course-tiers/auto-assign', [CourseCheckoutController::class, 'autoAssign']);
    $r->post('/course-checkout', [CourseCheckoutController::class, 'createCheckout']);

    // ═══ Course Batch ═══
    $r->post('/course-batch/niches', [CourseBatchController::class, 'generateNiches']);
    $r->post('/course-batch/start', [CourseBatchController::class, 'startBatch']);
    $r->get('/course-batch/status', [CourseBatchController::class, 'getStatus']);
    $r->post('/course-batch/cancel', [CourseBatchController::class, 'cancelBatch']);

    // ═══ Niche Research ═══
    $r->post('/niche-research/analyze', [NicheResearchController::class, 'analyze']);
    $r->post('/niche-research/more', [NicheResearchController::class, 'loadMore']);
    $r->post('/niche-research/select', [NicheResearchController::class, 'selectCourses']);
    $r->get('/niche-research/list', [NicheResearchController::class, 'listResearch']);
    $r->get('/niche-research/{id}', [NicheResearchController::class, 'getResearch']);

    // ═══ Course Production ═══
    $r->get('/course-production/{id}', [CourseProductionController::class, 'getStatus']);
    $r->post('/course-production/{id}/start', [CourseProductionController::class, 'startProduction']);
    $r->post('/course-production/{id}/pause', [CourseProductionController::class, 'pauseProduction']);
    $r->post('/course-production/{id}/retry-failed', [CourseProductionController::class, 'retryFailed']);

    // ═══ Reel / Short Generator ═══
    $r->post('/generate/reel-preview', [ReelGeneratorController::class, 'preview']);
    $r->post('/generate/reel', [ReelGeneratorController::class, 'generate']);
    $r->post('/generate/reel-script', [ReelGeneratorController::class, 'scriptOnly']);
    $r->get('/reels', [ReelGeneratorController::class, 'list']);
    $r->get('/reels/{id}/download', [ReelGeneratorController::class, 'download']);

    // ═══ Story / Content Toolkit ═══
    $r->post('/generate/story-slides', [StoryGeneratorController::class, 'generateSlides']);
    $r->post('/generate/story-to-reel', [StoryGeneratorController::class, 'toReel']);
    $r->post('/generate/carousel', [ContentToolkitController::class, 'carousel']);
    $r->post('/generate/quote-card', [ContentToolkitController::class, 'quoteCard']);
    $r->post('/generate/thumbnail', [ContentToolkitController::class, 'thumbnail']);
    $r->post('/generate/batch-week', [ContentToolkitController::class, 'batchWeek']);
    $r->post('/generate/repurpose', [ContentToolkitController::class, 'repurpose']);
    $r->post('/generate/trending-hooks', [ContentToolkitController::class, 'trendingHooks']);
    $r->post('/generate/hook-variants', [ContentToolkitController::class, 'hookVariants']);

    // ═══ Content V2 Pipeline ═══
    $r->post('/content-v2/course/structure', [ContentGeneratorV2Controller::class, 'courseStructure']);
    $r->post('/content-v2/course/lesson', [ContentGeneratorV2Controller::class, 'courseLesson']);
    $r->post('/content-v2/course/render', [ContentGeneratorV2Controller::class, 'courseRender']);
    $r->post('/content-v2/webinar/structure', [ContentGeneratorV2Controller::class, 'webinarStructure']);
    $r->post('/content-v2/webinar/section', [ContentGeneratorV2Controller::class, 'webinarSection']);
    $r->post('/content-v2/webinar/render', [ContentGeneratorV2Controller::class, 'webinarRender']);
    $r->post('/content-v2/preview/action', [ContentGeneratorV2Controller::class, 'previewAction']);
    $r->get('/content-v2/preview/{id}', [ContentGeneratorV2Controller::class, 'previewState']);

    // ═══ Content Generation V1 ═══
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

    // Course Coach + Wizard
    $r->post('/course-coach/chat', [CourseCoachController::class, 'chat']);
    $r->post('/course-coach/start', [CourseCoachController::class, 'startPipeline']);
    $r->post('/course-coach/create-pages', [CourseCoachController::class, 'createSalesPages']);
    $r->get('/course-coach/launch-hub/{id}', [CourseLaunchHubController::class, 'hub']); // v2.7
    $r->post('/course-coach/email-sequence/generate', [CourseEmailSequenceController::class, 'generate']); // v2.8
    $r->post('/course-coach/community-announcement/preview', [CourseCommunityAnnouncementController::class, 'preview']); // v2.9
    $r->post('/course-coach/community-announcement/publish', [CourseCommunityAnnouncementController::class, 'publish']); // v2.9
    $r->post('/course-coach/launch-content/preview', [CourseLaunchContentController::class, 'preview']); // v3.0
    $r->post('/course-coach/launch-content/schedule', [CourseLaunchContentController::class, 'schedule']); // v3.0
    $r->post('/course-coach/launch-image/generate', [CourseLaunchImageController::class, 'generate']); // v3.1
    $r->post('/course-wizard/chat', [CourseWizardController::class, 'chat']);
    $r->post('/course-wizard/start', [CourseWizardController::class, 'startPipeline']);
    $r->post('/course-wizard/create-pages', [CourseWizardController::class, 'createSalesPages']);

    // Webinar + VSL Wizard
    $r->post('/webinar-wizard/chat', [WebinarWizardController::class, 'chat']);
    $r->post('/webinar-wizard/create', [WebinarWizardController::class, 'create']);
    $r->post('/vsl-wizard/chat', [VslWizardController::class, 'chat']);
    $r->post('/vsl-wizard/create', [VslWizardController::class, 'create']);
    $r->post('/vsl-wizard/voice-preview', [VslWizardExtController::class, 'voicePreview']);
    $r->post('/vsl-wizard/create-salespage', [VslWizardExtController::class, 'createSalespage']);

    // Landing Page Wizard + Builder
    $r->post('/landing-wizard/chat', [LandingPageWizardController::class, 'chat']);
    $r->post('/landing-wizard/preview', [LandingPageWizardController::class, 'generatePreview']);
    $r->post('/landing-wizard/create', [LandingPageWizardController::class, 'create']);
    $r->post('/lp-builder/ki-blueprint',    [LandingPageKiController::class, 'generate']);
    $r->post('/lp-builder/ki-fill-section', [LandingPageKiController::class, 'fillSection']);
    $r->post('/lp-builder/ki-improve-text', [LandingPageKiController::class, 'improveText']);
    $r->post('/lp-builder/ki-analyze',      [LandingPageKiController::class, 'analyzeConversion']);
    $r->post('/lp-builder/ki-copilot',      [LandingPageKiController::class, 'copilotChat']);
    $r->post('/lp-builder/ki-clone',        [LandingPageCloneController::class, 'cloneScreenshot']); // v3.2
    $r->post('/lp-builder/upload',          [LandingPageBuilderController::class, 'upload']);
    $r->get('/lp-builder/{id}',             [LandingPageBuilderController::class, 'load']);
    $r->post('/lp-builder/{id}/save',       [LandingPageBuilderController::class, 'save']);
    $r->post('/lp-builder/{id}/publish',    [LandingPageBuilderController::class, 'publish']);
    $r->post('/lp-builder/{id}/calculate-credits', [LandingPageBuilderController::class, 'calculateCredits']);

    // v2.6: Legal → Page Builder Brücke
    $r->post('/legal/open-in-builder/{type}', [LegalBuilderBridgeController::class, 'openLegal']);

    // Quiz + Transcription
    $r->post('/quiz-wizard/chat', [QuizWizardController::class, 'chat']);
    $r->post('/quiz-wizard/create', [QuizWizardController::class, 'create']);
    $r->post('/courses/transcribe', [TranscribeController::class, 'transcribe']);
};
