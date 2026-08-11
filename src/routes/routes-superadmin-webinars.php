<?php
/**
 * glulando.de — SuperAdmin Webinar Routes v1.3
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
 * v1.3 11.08.2026: + Lead-Mail-Kampagnen (WlcAdminController). CSV-Liste ->
 *   5-Mail-Sequenz -> Webinar-Anmeldung. Gleiche Begruendung fuer den Ort wie
 *   bei Funnel und Segmenten: die Gruppe ist geladen und traegt bereits
 *   Auth + Superadmin.
 *   GET    /{id}/leadmail          Kampagne + Statistik
 *   POST   /{id}/leadmail          anlegen/aktualisieren
 *   POST   /{id}/leadmail/import   CSV einlesen
 *   PATCH  /leadmail/{cid}         Status running/paused
 *   DELETE /leadmail/{cid}         loeschen
 *
 * v1.2 07.08.2026: + Segment-Versand (SegmentAdminController).
 *   Fachlich gehoert das nicht zu Webinaren, liegt hier aber aus demselben
 *   Grund wie der Funnel: diese Route-Gruppe ist nachweislich geladen und
 *   traegt bereits Auth + Superadmin. Ein weiterer Eingriff in den zentralen
 *   Route-Loader (api.php) waere Risiko ohne Gegenwert.
 *   GET  /segments/{wid}          Tags + letzte Auftraege
 *   POST /segments/{wid}/preview  Segmentgroesse
 *   POST /segments/{wid}/send     Versand einreihen
 *   POST /segments/cancel/{id}    Auftrag abbrechen
 *
 * v1.1 07.08.2026: + Workshop-Funnel-Verwaltung (WsfAdminController).
 *   ACHTUNG REIHENFOLGE: statische Praefixe (/funnel/…, /segments/…,
 *   /leadmail/…) stehen VOR /{id}/… , sonst schluckt die {id}-Wildcard den
 *   statischen Pfad.
 */

use Glulando\Controllers\SuperAdminWebinarController;
use Glulando\Controllers\WsfAdminController;
use Glulando\Controllers\SegmentAdminController;
use Glulando\Controllers\WlcAdminController;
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

        // Lead-Mail-Kampagnen: statischer Praefix, VOR /{id}/…
        $r->patch('/leadmail/{cid}',  [WlcAdminController::class, 'setStatus']);
        $r->delete('/leadmail/{cid}', [WlcAdminController::class, 'destroy']);

        // Segment-Versand: ebenfalls statischer Praefix, VOR /{id}/…
        $r->post('/segments/cancel/{id}',  [SegmentAdminController::class, 'cancel']);
        $r->post('/segments/{wid}/preview', [SegmentAdminController::class, 'preview']);
        $r->post('/segments/{wid}/send',    [SegmentAdminController::class, 'send']);
        $r->get('/segments/{wid}',          [SegmentAdminController::class, 'index']);

        // Sub-Routen VOR der allgemeinen {id}-Route (Reihenfolge wichtig)
        $r->get('/{id}/stats', [SuperAdminWebinarController::class, 'stats']);
        $r->get('/{id}/chats', [SuperAdminWebinarController::class, 'chats']);
        $r->post('/{id}/chats', [SuperAdminWebinarController::class, 'createChat']);
        $r->delete('/{id}/chats/{cid}', [SuperAdminWebinarController::class, 'deleteChat']);

        // Funnel am Webinar
        $r->get('/{id}/funnel',        [WsfAdminController::class, 'show']);
        $r->post('/{id}/funnel',       [WsfAdminController::class, 'saveSequence']);
        $r->post('/{id}/funnel/steps', [WsfAdminController::class, 'createStep']);

        // Lead-Mails am Webinar — /import VOR der kuerzeren Variante
        $r->post('/{id}/leadmail/import', [WlcAdminController::class, 'import']);
        $r->get('/{id}/leadmail',         [WlcAdminController::class, 'show']);
        $r->post('/{id}/leadmail',        [WlcAdminController::class, 'save']);

        // {id}-Wildcards zuletzt
        $r->get('/{id}', [SuperAdminWebinarController::class, 'show']);
        $r->patch('/{id}', [SuperAdminWebinarController::class, 'update']);
        $r->delete('/{id}', [SuperAdminWebinarController::class, 'destroy']);
    }, [new AuthMiddleware(), RoleMiddleware::superadmin()]);
};
