<?php
/**
 * Routes: Content Insights, Video Feedback, Deep Dives
 * Features: Pr\u00fcfer, Invisible Form, Deep Dive on Demand
 */

use Glulando\Controllers\ContentInsightsController;
use Glulando\Controllers\DeepDiveController;
use Glulando\Controllers\VideoPlayerController;

return function (\Glulando\Core\Router $router) {

    // ─── ADMIN: Content Insights (Pr\u00fcfer) ─────────────
    $router->get('/api/v1/admin/content-insights',
        fn($p) => (new ContentInsightsController())->dashboard($p));

    $router->post('/api/v1/admin/content-insights/analyze',
        fn($p) => (new ContentInsightsController())->triggerAnalysis($p));

    $router->patch('/api/v1/admin/content-insights/clusters/{id}/resolve',
        fn($p) => (new ContentInsightsController())->resolveCluster($p));

    $router->get('/api/v1/admin/content-insights/video/{id}',
        fn($p) => (new ContentInsightsController())->videoDetail($p));

    // ─── ADMIN: Deep Dives CRUD ──────────────────────
    $router->get('/api/v1/admin/deep-dives/{videoId}',
        fn($p) => (new DeepDiveController())->adminList($p));

    $router->post('/api/v1/admin/deep-dives',
        fn($p) => (new DeepDiveController())->adminCreate($p));

    $router->put('/api/v1/admin/deep-dives/{id}',
        fn($p) => (new DeepDiveController())->adminUpdate($p));

    $router->delete('/api/v1/admin/deep-dives/{id}',
        fn($p) => (new DeepDiveController())->adminDelete($p));

    // ─── MEMBER: Video Feedback (Invisible Form) ─────
    $router->get('/api/v1/member/video-feedback/prompt/{videoId}',
        fn($p) => (new VideoPlayerController())->feedbackPrompt($p));

    $router->post('/api/v1/member/video-feedback',
        fn($p) => (new VideoPlayerController())->storeFeedback($p));

    // ─── MEMBER: Deep Dives ──────────────────────────
    $router->get('/api/v1/member/deep-dives/{videoId}',
        fn($p) => (new DeepDiveController())->memberList($p));

    $router->get('/api/v1/member/deep-dives/detail/{id}',
        fn($p) => (new DeepDiveController())->memberDetail($p));
};
