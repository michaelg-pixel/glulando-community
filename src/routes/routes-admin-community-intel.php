<?php
/**
 * Community Intelligence Routes v1.1
 * v1.1 (12.08.2026): + Community-Insights (Bedarfsanalyse: welche Themen,
 *      welche Kurse, was koennte man verkaufen). Eigener Controller/Service,
 *      unabhaengig von den 8 alten KI-Features darunter.
 * v1.0: Admin-Routes fuer die 8 KI-Community-Features
 */

use Glulando\Controllers\CommunityIntelligenceController;
use Glulando\Controllers\CommunityInsightsController;

return function ($r) {
    // ─── Community-Insights (Bedarfsanalyse) — static VOR wildcard! ───
    $r->post('/community-insights/generate', [CommunityInsightsController::class, 'generate']);
    $r->get('/community-insights', [CommunityInsightsController::class, 'index']);
    $r->post('/community-insights/{id}/read', [CommunityInsightsController::class, 'markRead']);
    $r->get('/community-insights/{id}', [CommunityInsightsController::class, 'show']);

    // KI-Notifications (Admin wird IMMER informiert)
    $r->get('/community-intel/notifications', [CommunityIntelligenceController::class, 'adminNotifications']);
    $r->post('/community-intel/notifications/{id}/approve', [CommunityIntelligenceController::class, 'adminApprove']);
    $r->post('/community-intel/notifications/{id}/reject', [CommunityIntelligenceController::class, 'adminReject']);

    // Health Score
    $r->get('/community-intel/health', [CommunityIntelligenceController::class, 'adminHealthScore']);
    $r->get('/community-intel/health/history', [CommunityIntelligenceController::class, 'adminHealthHistory']);

    // Challenges
    $r->get('/community-intel/challenges', [CommunityIntelligenceController::class, 'adminChallenges']);
    $r->post('/community-intel/challenges', [CommunityIntelligenceController::class, 'adminCreateChallenge']);
    $r->post('/community-intel/challenges/{id}/approve', [CommunityIntelligenceController::class, 'adminApproveChallenge']);

    // Icebreaker
    $r->get('/community-intel/icebreakers', [CommunityIntelligenceController::class, 'adminIcebreakers']);
    $r->post('/community-intel/icebreakers/generate', [CommunityIntelligenceController::class, 'adminGenerateIcebreaker']);
    $r->post('/community-intel/icebreakers/{id}/approve', [CommunityIntelligenceController::class, 'adminApproveIcebreaker']);

    // Spotlights
    $r->get('/community-intel/spotlights', [CommunityIntelligenceController::class, 'adminSpotlights']);
    $r->post('/community-intel/spotlights/generate', [CommunityIntelligenceController::class, 'adminGenerateSpotlight']);

    // FAQ
    $r->get('/community-intel/faq', [CommunityIntelligenceController::class, 'adminFaq']);
    $r->post('/community-intel/faq/build', [CommunityIntelligenceController::class, 'adminBuildFaq']);
    $r->delete('/community-intel/faq/{id}', [CommunityIntelligenceController::class, 'adminDeleteFaq']);

    // Learning Paths
    $r->get('/community-intel/learning-paths', [CommunityIntelligenceController::class, 'adminLearningPaths']);
    $r->post('/community-intel/learning-paths/analyze', [CommunityIntelligenceController::class, 'adminAnalyzePaths']);

    // Peer Reviews
    $r->get('/community-intel/peer-reviews', [CommunityIntelligenceController::class, 'adminPeerReviews']);
};
