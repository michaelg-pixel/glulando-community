<?php
/**
 * glulando — Community Schedule Routes v1.2
 * v1.2: + GET /community/campaign-slots (echter Restplatz-Zaehler fuer
 *       Kampagnen-Verkaufsposts, liest course_enrollments; im Feed genutzt).
 * v1.1: + PATCH/DELETE /community/schedule-post/{id} (Member darf eigene geplante Posts editieren/loeschen)
 *       Controller filtert intern via user_id => kein Cross-User-Risiko.
 * v1.0: POST /community/schedule-post
 */

use Glulando\Controllers\ScheduledPostController;
use Glulando\Controllers\CommunityCampaignController;
use Glulando\Middleware\AuthMiddleware;

return function ($router) {
    $router->group('/api/v1/community', function ($r) {
        $r->post('/schedule-post', [ScheduledPostController::class, 'store']);
        $r->patch('/schedule-post/{id}', [ScheduledPostController::class, 'update']);
        $r->delete('/schedule-post/{id}', [ScheduledPostController::class, 'destroy']);
        // Echter Live-Restplatz-Zaehler fuer Kampagnen-Verkaufsposts (Feed).
        $r->get('/campaign-slots', [CommunityCampaignController::class, 'slots']);
    }, [new AuthMiddleware()]);
};
