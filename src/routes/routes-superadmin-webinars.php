<?php
/**
 * glulando.de — SuperAdmin Webinar Routes v1.1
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
 *
 * v1.1 07.08.2026: + Workshop-Funnel-Verwaltung (WsfAdminController).
 *   Bewusst HIER angehaengt statt in einer neuen Route-Datei: die Sequenz
 *   haengt fachlich am Webinar, und der zentrale Route-Loader (api.php)
 *   bleibt unangetastet.
 *   ACHTUNG REIHENFOLGE: /funnel/steps/{sid} steht VOR /{id}/… , sonst
 *   wuerde die {id}-Wildcard den statischen Pfad "funnel" schlucken.
 *   GET    /{id}/funnel           Sequenz + Schritte
 *   POST   /{id}/funnel           Sequenz anlegen/aendern
 *   POST   /{id}/funnel/steps     Schritt anlegen
 *   PATCH  /funnel/steps/{sid}    Schritt aendern
 *   DELETE /funnel/steps/{sid}    Schritt loeschen
 */

use Glulando\Controllers\SuperAdminWebinarController;
use Glulando\Controllers\WsfAdminController;
use Glulando\Middleware\AuthMiddleware;
use Glulando\Middleware\RoleMiddleware;

return function ($router) {
    $router->group('/api/v1/superadmin/webinars', function ($r) {
        // Static / Collection
        $r->get('', [SuperAdminWebinarController::class, 'index']);
        $r->post('', [SuperAdminWebinarController::class, 'create']);

        // Funnel-Schritte: statischer Praefix, muss VOR /{id}/… stehen
        $r->patch('/funnel/steps/{sid}',  [WsfAdminController::class, 'updateStep']);
        $r->delete('/funnel/steps/{sid}', [WsfAdminController::class, 'deleteStep']);

        // Sub-Routen VOR der allgemeinen {id}-Route (Reihenfolge wichtig)
        $r->get('/{id}/stats', [SuperAdminWebinarController::class, 'stats']);
        $r->get('/{id}/chats', [SuperAdminWebinarController::class, 'chats']);
        $r->post('/{id}/chats', [SuperAdminWebinarController::class, 'createChat']);
        $r->delete('/{id}/chats/{cid}', [SuperAdminWebinarController::class, 'deleteChat']);

        // Funnel am Webinar
        $r->get('/{id}/funnel',        [WsfAdminController::class, 'show']);
        $r->post('/{id}/funnel',       [WsfAdminController::class, 'saveSequence']);
        $r->post('/{id}/funnel/steps', [WsfAdminController::class, 'createStep']);

        // {id}-Wildcards zuletzt
        $r->get('/{id}', [SuperAdminWebinarController::class, 'show']);
        $r->patch('/{id}', [SuperAdminWebinarController::class, 'update']);
        $r->delete('/{id}', [SuperAdminWebinarController::class, 'destroy']);
    }, [new AuthMiddleware(), RoleMiddleware::superadmin()]);
};
