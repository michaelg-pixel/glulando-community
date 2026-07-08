<?php
/**
 * glulando.de — Admin Webinar Routes v1.0 (08.07.2026)
 *
 * Webinar-Verwaltung fuer TENANT-ADMINS (Auth + Admin-Rolle).
 * Klon von routes-superadmin-webinars.php, aber:
 *   - Pfad /api/v1/admin/webinars statt /superadmin/webinars
 *   - RoleMiddleware::admin() statt superadmin()
 *   - eigene Gruppe OHNE FeatureMiddleware -> alle Admins haben Zugriff
 *
 * Verwendet denselben SuperAdminWebinarController: dieser filtert bereits
 * durchgaengig ueber webappId() (= $GLOBALS['webapp_id'] des eingeloggten
 * Admins) -> jeder Admin sieht/verwaltet nur die Webinare der EIGENEN
 * Community. Kein Controller-Umbau noetig.
 *
 * Static-Pfade VOR Wildcards (Reihenfolge wichtig).
 *   GET    /                 Liste
 *   POST   /                 anlegen
 *   GET    /{id}/stats       Splittest-Auswertung
 *   GET    /{id}/chats       Fake-Chats
 *   POST   /{id}/chats       Fake-Chat anlegen
 *   DELETE /{id}/chats/{cid} Fake-Chat loeschen
 *   GET    /{id}             Detail
 *   PATCH  /{id}             aktualisieren
 *   DELETE /{id}             loeschen (soft: status=ended)
 */

use Glulando\Controllers\SuperAdminWebinarController;
use Glulando\Middleware\AuthMiddleware;
use Glulando\Middleware\RoleMiddleware;

return function ($router) {
    $router->group('/api/v1/admin/webinars', function ($r) {
        // Static / Collection
        $r->get('', [SuperAdminWebinarController::class, 'index']);
        $r->post('', [SuperAdminWebinarController::class, 'create']);

        // Sub-Routen VOR der allgemeinen {id}-Route
        $r->get('/{id}/stats', [SuperAdminWebinarController::class, 'stats']);
        $r->get('/{id}/chats', [SuperAdminWebinarController::class, 'chats']);
        $r->post('/{id}/chats', [SuperAdminWebinarController::class, 'createChat']);
        $r->delete('/{id}/chats/{cid}', [SuperAdminWebinarController::class, 'deleteChat']);

        // {id}-Wildcards zuletzt
        $r->get('/{id}', [SuperAdminWebinarController::class, 'show']);
        $r->patch('/{id}', [SuperAdminWebinarController::class, 'update']);
        $r->delete('/{id}', [SuperAdminWebinarController::class, 'destroy']);
    }, [new AuthMiddleware(), RoleMiddleware::admin()]);
};
