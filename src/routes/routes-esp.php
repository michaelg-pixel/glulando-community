<?php
/**
 * routes-esp.php — ESP Bridge (Autoresponder-Connector) v1.0
 * 13.07.2026
 *
 * Admin (Auth):
 *   GET    /api/v1/admin/esp         — Config
 *   POST   /api/v1/admin/esp         — speichern
 *   POST   /api/v1/admin/esp/test    — Verbindungstest
 *   GET    /api/v1/admin/esp/lists   — Listen/Tags fuer Dropdowns
 *   DELETE /api/v1/admin/esp         — loeschen
 *
 * Public:
 *   POST   /api/esp/in/{token}       — Inbound-Webhook (DMChamp o.a.)
 *   GET    /api/esp/worker           — Cron (CRON_SECRET)
 *
 * Statische Routen VOR {token}-Wildcards.
 */

use Glulando\Controllers\EspBridgeController;
use Glulando\Middleware\AuthMiddleware;

return function ($router) {

    // ─── Admin API (Auth) ───
    $router->group('/api/v1/admin/esp', function ($r) {
        $r->post('/test',  [EspBridgeController::class, 'test']);
        $r->get('/lists',  [EspBridgeController::class, 'lists']);
        $r->get('',        [EspBridgeController::class, 'get']);
        $r->post('',       [EspBridgeController::class, 'save']);
        $r->delete('',     [EspBridgeController::class, 'delete']);
    }, [new AuthMiddleware()]);

    // ─── Cron (statisch, VOR Wildcard) ───
    $router->get('/api/esp/worker', [EspBridgeController::class, 'worker']);

    // ─── Inbound (public, kein Auth) ───
    $router->post('/api/esp/in/{token}', [EspBridgeController::class, 'inbound']);
};
