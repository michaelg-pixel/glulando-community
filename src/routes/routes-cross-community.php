<?php
/**
 * glulando — Cross-Community Funnel Routes v1.0
 * KI-gesteuerte Community-Empfehlungen nach Registration
 */

use Glulando\Controllers\CrossCommunityFunnelController;
use Glulando\Middleware\AuthMiddleware;

return function ($router) {
    $router->group('/api/v1/cross-community', function ($r) {
        $r->get('/recommendations', [CrossCommunityFunnelController::class, 'recommendations']);
        $r->post('/join/{webappId}', [CrossCommunityFunnelController::class, 'joinRecommended']);
        $r->post('/join-all', [CrossCommunityFunnelController::class, 'joinAll']);
        $r->post('/dismiss/{webappId}', [CrossCommunityFunnelController::class, 'dismiss']);
    }, [new AuthMiddleware()]);
};
