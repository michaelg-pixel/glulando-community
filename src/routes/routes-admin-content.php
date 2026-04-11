<?php
/**
 * glulando — Admin Content Routes v2.6
 * v2.6: + GET /courses/{id} — Kurs-Editor kann Lektionen/Module laden
 * v2.5: + Content Repurpose Routes (Upload → KI-Analyse → Reel/Story/Carousel)
 * v2.4: + PATCH /courses/videos/{id}/subtitles (Untertitel ein/aus)
 */

use Glulando\Controllers\CourseController;
use Glulando\Controllers\CourseCoverController;
use Glulando\Controllers\VideoPlayerController;
use Glulando\Controllers\WebinarController;
use Glulando\Controllers\WebinarWizardController;
use Glulando\Controllers\WebinarEnhanceController;
use Glulando\Controllers\VslController;
use Glulando\Controllers\LandingPageController;
use Glulando\Controllers\QuizController;
use Glulando\Controllers\QuizRagController;
use Glulando\Controllers\QuizLinkController;
use Glulando\Controllers\CertificateController;
use Glulando\Controllers\ScheduledPostController;
use Glulando\Controllers\CommunityAiController;
use Glulando\Controllers\CommunityAutoPostController;
use Glulando\Controllers\AutoPostAutopilotController;
use Glulando\Controllers\FakeMemberController;
use Glulando\Controllers\FakeMemberAgentController;
use Glulando\Controllers\ContentRepurposeController;

return function ($r) {
    // ═══ Content Repurpose (Upload → KI) — v2.5 ═══
    $r->post('/content/repurpose/analyze', [ContentRepurposeController::class, 'analyze']);
    $r->post('/content/repurpose/execute', [ContentRepurposeController::class, 'execute']);

    // Kurse — statische Sub-Routen VOR {id}
    $r->get('/courses', [CourseController::class, 'index']);
    $r->post('/courses', [CourseController::class, 'create']);
    $r->patch('/courses/videos/{id}/subtitles', [VideoPlayerController::class, 'toggleSubtitles']);
    // v2.6: GET /courses/{id} — Kurs-Editor lädt Module + Lektionen
    $r->get('/courses/{id}', [CourseController::class, 'show']);
    $r->post('/courses/{id}/generate-cover', [CourseCoverController::class, 'generate']);
    $r->get('/courses/{id}/cover-download', [CourseCoverController::class, 'download']);
    $r->patch('/courses/{id}', [CourseController::class, 'update']);
    $r->delete('/courses/{id}', [CourseController::class, 'delete']);
    $r->patch('/courses/{id}/publish', [CourseController::class, 'togglePublish']);
    $r->get('/courses/{courseId}/certificate', [CertificateController::class, 'getTemplate']);
    $r->post('/courses/{courseId}/certificate', [CertificateController::class, 'saveTemplate']);
    $r->get('/courses/{courseId}/certificate/issued', [CertificateController::class, 'listIssued']);
    $r->get('/webinars', [WebinarController::class, 'index']);
    $r->post('/webinars', [WebinarController::class, 'create']);
    $r->post('/webinars/{id}/fake-chats', [WebinarController::class, 'saveFakeChats']);
    $r->patch('/webinars/{id}', [WebinarController::class, 'update']);
    $r->delete('/webinars/{id}', [WebinarController::class, 'delete']);
    $r->patch('/webinars/{id}/status', [WebinarController::class, 'setStatus']);
    $r->post('/webinars/{id}/generate-video', [WebinarWizardController::class, 'generateVideo']);
    $r->get('/webinars/{id}/video-status', [WebinarWizardController::class, 'videoStatus']);
    $r->post('/webinars/{id}/enhance/description', [WebinarEnhanceController::class, 'description']);
    $r->post('/webinars/{id}/enhance/thumbnail', [WebinarEnhanceController::class, 'thumbnail']);
    $r->post('/webinars/{id}/enhance/fakechats', [WebinarEnhanceController::class, 'fakechats']);
    $r->post('/webinars/{id}/enhance/cta', [WebinarEnhanceController::class, 'cta']);
    $r->post('/webinars/{id}/enhance/scarcity', [WebinarEnhanceController::class, 'scarcity']);
    $r->post('/webinars/{id}/enhance/all', [WebinarEnhanceController::class, 'enhanceAll']);
    $r->post('/webinars/{id}/clone-enhance', [WebinarEnhanceController::class, 'cloneEnhance']);
    $r->get('/vsls', [VslController::class, 'index']);
    $r->post('/vsls', [VslController::class, 'create']);
    $r->patch('/vsls/{id}', [VslController::class, 'update']);
    $r->delete('/vsls/{id}', [VslController::class, 'delete']);
    $r->patch('/vsls/{id}/publish', [VslController::class, 'togglePublish']);
    $r->get('/landing-pages', [LandingPageController::class, 'index']);
    $r->post('/landing-pages', [LandingPageController::class, 'create']);
    $r->get('/landing-pages/{id}', [LandingPageController::class, 'show']);
    $r->patch('/landing-pages/{id}', [LandingPageController::class, 'update']);
    $r->delete('/landing-pages/{id}', [LandingPageController::class, 'delete']);
    $r->get('/scheduled-posts', [ScheduledPostController::class, 'index']);
    $r->get('/scheduled-posts/best-time', [ScheduledPostController::class, 'bestTime']);
    $r->post('/scheduled-posts', [ScheduledPostController::class, 'store']);
    $r->patch('/scheduled-posts/{id}', [ScheduledPostController::class, 'update']);
    $r->delete('/scheduled-posts/{id}', [ScheduledPostController::class, 'destroy']);
    $r->post('/scheduled-posts/{id}/publish', [ScheduledPostController::class, 'publishNow']);
    $r->get('/community-ai/config', [CommunityAiController::class, 'getConfig']);
    $r->post('/community-ai/config', [CommunityAiController::class, 'saveConfig']);
    $r->post('/community-ai/comment/{postId}', [CommunityAiController::class, 'generateComment']);
    $r->post('/community-ai/suggest-comment/{postId}', [CommunityAiController::class, 'suggestComment']);
    $r->get('/community-autopost/config', [CommunityAutoPostController::class, 'getConfig']);
    $r->get('/community-autopost/analytics', [CommunityAutoPostController::class, 'getAnalytics']);
    $r->post('/community-autopost/config', [CommunityAutoPostController::class, 'saveConfig']);
    $r->post('/community-autopost/preview', [CommunityAutoPostController::class, 'preview']);
    $r->post('/community-autopost/test-now', [CommunityAutoPostController::class, 'testNow']);
    $r->post('/community-autopost/generate', [CommunityAutoPostController::class, 'generate']);
    $r->post('/community-autopost/autopilot/analyze', [AutoPostAutopilotController::class, 'analyze']);
    $r->post('/community-autopost/autopilot/toggle', [AutoPostAutopilotController::class, 'toggle']);
    $r->get('/fake-members/agents', [FakeMemberAgentController::class, 'index']);
    $r->put('/fake-members/agents/{id}', [FakeMemberAgentController::class, 'update']);
    $r->post('/fake-members/agents/{id}/promote', [FakeMemberAgentController::class, 'promote']);
    $r->post('/fake-members/agents/{id}/demote', [FakeMemberAgentController::class, 'demote']);
    $r->get('/fake-members/communities', [FakeMemberController::class, 'communities']);
    $r->get('/fake-members', [FakeMemberController::class, 'index']);
    $r->get('/fake-members/config', [FakeMemberController::class, 'getConfig']);
    $r->post('/fake-members/config', [FakeMemberController::class, 'saveConfig']);
    $r->post('/fake-members/generate', [FakeMemberController::class, 'generate']);
    $r->post('/fake-members/delete-all', [FakeMemberController::class, 'deleteAll']);
    $r->post('/fake-members/refresh-avatars', [FakeMemberController::class, 'refreshAvatars']);
    $r->get('/fake-members/activities', [FakeMemberController::class, 'activities']);
    $r->patch('/fake-members/{id}', [FakeMemberController::class, 'update']);
    $r->patch('/fake-members/{id}/toggle', [FakeMemberController::class, 'toggle']);
    $r->delete('/fake-members/{id}', [FakeMemberController::class, 'destroy']);
    $r->post('/quizzes/suggest-question', [QuizRagController::class, 'suggestQuestion']);
    $r->get('/quizzes', [QuizController::class, 'index']);
    $r->get('/quizzes/{id}', [QuizController::class, 'show']);
    $r->post('/quizzes', [QuizController::class, 'store']);
    $r->patch('/quizzes/{id}', [QuizController::class, 'update']);
    $r->delete('/quizzes/{id}', [QuizController::class, 'delete']);
    $r->patch('/quizzes/{id}/publish', [QuizController::class, 'togglePublish']);
    $r->post('/quizzes/{id}/link/{courseId}', [QuizLinkController::class, 'link']);
    $r->delete('/quizzes/{id}/unlink/{courseId}', [QuizLinkController::class, 'unlink']);
    $r->post('/quizzes/{id}/questions', [QuizController::class, 'addQuestion']);
    $r->patch('/questions/{id}', [QuizController::class, 'updateQuestion']);
    $r->delete('/questions/{id}', [QuizController::class, 'deleteQuestion']);
    $r->patch('/quizzes/{id}/questions/reorder', [QuizController::class, 'reorderQuestions']);
    $r->post('/quizzes/{id}/generate', [QuizController::class, 'generate']);
    $r->post('/quizzes/{id}/generate-rag', [QuizRagController::class, 'generateWithRag']);
    $r->post('/quizzes/{id}/import', [QuizController::class, 'importGenerated']);
    $r->get('/quizzes/{id}/stats', [QuizController::class, 'stats']);
};
