<?php
/**
 * Community Intelligence Member Routes v1.0
 * Challenges, FAQ, Peer Review, Digest, Learning Paths
 */

use Glulando\Controllers\CommunityIntelligenceController;
use Glulando\Middleware\AuthMiddleware;

return function ($router) {
    $router->group('/api/v1/community-intel', function ($r) {
        // Challenges
        $r->get('/challenges', [CommunityIntelligenceController::class, 'memberChallenges']);
        $r->post('/challenges/{id}/join', [CommunityIntelligenceController::class, 'memberJoinChallenge']);
        $r->post('/challenges/{id}/complete-day', [CommunityIntelligenceController::class, 'memberCompleteDay']);

        // FAQ Search
        $r->get('/faq/search', [CommunityIntelligenceController::class, 'memberSearchFaq']);

        // Peer Review
        $r->post('/peer-reviews', [CommunityIntelligenceController::class, 'memberSubmitReview']);
        $r->post('/peer-reviews/{id}/feedback', [CommunityIntelligenceController::class, 'memberAddFeedback']);

        // Digest
        $r->get('/digest', [CommunityIntelligenceController::class, 'memberDigest']);

        // Learning Path Recommendation
        $r->get('/recommended-course', [CommunityIntelligenceController::class, 'memberRecommendedCourse']);
    }, [new AuthMiddleware()]);
};
