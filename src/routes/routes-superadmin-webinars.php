<?php
/**
 * glulando.de — SuperAdmin Webinar Routes v1.0
 * Webinar-Verwaltung (Auth + Superadmin). Static-Pfade VOR Wildcards.
 *   GET    /                Liste
 *   POST   /                anlegen
 *   GET    /{id}            Detail
 *   PATCH  /{id}            aktualisieren
 *   DELETE /{id}            loeschen (soft: status=ended)
 *   GET    /{id}/stats      Splittest-Auswertung
 *   GET    /{id}/chats      Fake-Chats
 *   POST   /{id}/chats      Fake-Chat anlegen
 *   DELETE /{id}/chats/{cid} Fake-Chat loeschen
 */

use Glulando\Controllers\SuperAdminWebinarController;
use Glulando\Middleware\AuthMiddleware;
use Glulando\Middleware\RoleMiddleware;

return function ($router) {
    $router->group('/api/v1/superadmin/webinars', function ($r) {
        // Static / Collection
        $r->get('', [SuperAdminWebinarController::class, 'index']);
        $r->post('', [SuperAdminWebinarController::class, 'create']);

        // Sub-Routen VOR der allgemeinen {id}-Route (Reihenfolge wichtig)
        $r->get('/{id}/stats', [SuperAdminWebinarController::class, 'stats']);
        $r->get('/{id}/chats', [SuperAdminWebinarController::class, 'chats']);
        $r->post('/{id}/chats', [SuperAdminWebinarController::class, 'createChat']);
        $r->delete('/{id}/chats/{cid}', [SuperAdminWebinarController::class, 'deleteChat']);

        // {id}-Wildcards zuletzt
        $r->get('/{id}', [SuperAdminWebinarController::class, 'show']);
        $r->patch('/{id}', [SuperAdminWebinarController::class, 'update']);
        $r->delete('/{id}', [SuperAdminWebinarController::class, 'destroy']);
    }, [new AuthMiddleware(), RoleMiddleware::superadmin()]);
};
