<?php
/**
 * glulando — Hub Routes v1.3
 * v1.3 16.06.2026: + POST /switch-context — Member-erreichbarer Community-
 *       Kontext-Wechsel (setzt users.active_webapp_id). Nutzt
 *       CommunityListController::switchContext (v2.13, membership-gated).
 *       Noetig, weil /api/v1/admin/switch-context durch RoleMiddleware::admin()
 *       fuer Member gesperrt ist. Damit kann ein Member im Hub seine Zweit-
 *       Community aktivieren und dort Kurse/Feed/Spaces sehen.
 * v1.2: + /leave/{webappId} — Member kann Community verlassen
 */

use Glulando\Controllers\HubController;
use Glulando\Controllers\CommunityListController;
use Glulando\Middleware\AuthMiddleware;

return function ($router) {
    $router->group('/api/v1/hub', function ($r) {
        // Static vor Wildcard.
        $r->post('/switch-context', [CommunityListController::class, 'switchContext']);
        $r->get('/channels', [HubController::class, 'channels']);
        $r->post('/space-seen/{spaceId}', [HubController::class, 'spaceSeen']);
        $r->get('/communities', [HubController::class, 'communities']);
        $r->get('/discover', [HubController::class, 'discover']);
        $r->post('/join/{webappId}', [HubController::class, 'join']);
        $r->post('/leave/{webappId}', [HubController::class, 'leave']);
        $r->post('/seen/{webappId}', [HubController::class, 'seen']);
    }, [new AuthMiddleware()]);
};
