<?php
/**
 * glulando.de — Video Heartbeat, Presence & Bunny Cost Routes v1.1
 *
 * Member (Auth):      POST /api/v1/video/heartbeat        — Watch-Sekunden melden
 * Member (Auth):      POST /api/v1/presence/ping          — Online-Heartbeat (last_seen_at)
 * Member (Auth):      GET  /api/v1/presence/online        — Live-Online-Zahl (5-Min-Fenster)
 * SuperAdmin (Auth):  GET  /api/v1/superadmin/bunny-costs — Traffic/Kosten pro Tenant
 *
 * v1.1 18.08.2026: + Presence-Routes (PresenceController) — echtes "Online"
 *       statt "heute eingeloggt" in der Admin-Home-Kachel.
 */

use Glulando\Controllers\VideoHeartbeatController;
use Glulando\Controllers\PresenceController;
use Glulando\Controllers\BunnyCostController;
use Glulando\Middleware\AuthMiddleware;
use Glulando\Middleware\RoleMiddleware;

return function ($router) {
    // Member meldet Watch-Sekunden
    $router->group('/api/v1', function ($r) {
        $r->post('/video/heartbeat', [VideoHeartbeatController::class, 'beat']);

        // Presence (Online-Status)
        $r->post('/presence/ping',  [PresenceController::class, 'ping']);
        $r->get('/presence/online', [PresenceController::class, 'online']);
    }, [new AuthMiddleware()]);

    // SuperAdmin Kostenuebersicht
    $router->group('/api/v1/superadmin', function ($r) {
        $r->get('/bunny-costs', [BunnyCostController::class, 'overview']);
    }, [new AuthMiddleware(), RoleMiddleware::superadmin()]);
};
