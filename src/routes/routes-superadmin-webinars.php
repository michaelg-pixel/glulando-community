<?php
/**
 * glulando.de — SuperAdmin Webinar Routes v1.8
 * Webinar-Verwaltung (Auth + Superadmin). Static-Pfade VOR Wildcards.
 *   GET    /                Liste
 *   POST   /                anlegen
 *   GET    /{id}            Detail
 *   PATCH  /{id}            aktualisieren
 *   DELETE /{id}            loeschen (soft: status=ended)
 *   GET    /{id}/stats      Splittest-Auswertung
 *   GET    /{id}/gift-kpi   Geschenk-Downloads
 *   POST   /{id}/cta-image  CTA-Produktbild speichern
 *   GET    /{id}/chats      Fake-Chats
 *   POST   /{id}/chats      Fake-Chat anlegen
 *   DELETE /{id}/chats/{cid} Fake-Chat loeschen
 *
 * v1.8 28.08.2026: + CTA-Produktbild (WebinarCtaImageController). Eigener
 *   Endpoint, damit die grosse INSERT/UPDATE-Parameterkette in
 *   SuperAdminWebinarController unangetastet bleibt. Steht bei den uebrigen
 *   /{id}/…-Unterpfaden, also VOR der {id}-Wildcard.
 *
 * v1.7 18.08.2026: + Geschenk-KPI (WsfGiftKpiController). Bisher war nicht
 *   messbar, ob das Freebie nach dem Workshop abgeholt wird. Steht bei den
 *   uebrigen /{id}/…-Unterpfaden, also VOR der {id}-Wildcard.
 *
 * v1.6 13.08.2026: + Lead-Uebernahme (WlcCopyController). Ein neues Webinar
 *   startete bisher zwangslaeufig mit 0 Empfaengern, weil wlc_recipients an
 *   der campaign_id haengt und der CSV-Upload die einzige Quelle war.
 *   GET  /{id}/leadmail/sources  waehlbare Quell-Kampagnen
 *   POST /{id}/leadmail/copy     Uebernahme
 *   Beide stehen VOR /{id}/leadmail — die kuerzere Route wuerde den
 *   Unterpfad sonst schlucken.
 *
 * v1.5 11.08.2026: + Test-Versand (WsfTestMailController).
 *   GET  /{id}/testmail   Test-Adresse + Liste aller Mail-Schritte
 *   POST /{id}/testmail   Test-Mails an die hinterlegte Adresse
 *   Steht VOR /{id} — die Wildcard wuerde den Unterpfad sonst schlucken.
 *
 * v1.4 11.08.2026: + GET /leadmail/webinars — Auswahlliste der Lead-Mail-
 *   Verwaltung, ohne Filter auf die aktuell gewaehlte Community. Steht VOR
 *   /leadmail/{cid}; fuer GET gibt es dort zwar keine Route, die Reihenfolge
 *   bleibt aber die sichere Variante, falls spaeter eine dazukommt.
 *
 * v1.3 11.08.2026: + Lead-Mail-Kampagnen (WlcAdminController). CSV-Liste ->
 *   Mail-Sequenz -> Webinar-Anmeldung. Gleiche Begruendung fuer den Ort wie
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
 *
 * v1.1 07.08.2026: + Workshop-Funnel-Verwaltung (WsfAdminController).
 *   ACHTUNG REIHENFOLGE: statische Praefixe (/funnel/…, /segments/…,
 *   /leadmail/…) stehen VOR /{id}/… , sonst schluckt die {id}-Wildcard den
 *   statischen Pfad.
 */

use Glulando\Controllers\SuperAdminWebinarController;
use Glulando\Controllers\WebinarCtaImageController;
use Glulando\Controllers\WsfAdminController;
use Glulando\Controllers\WsfTestMailController;
use Glulando\Controllers\WsfGiftKpiController;
use Glulando\Controllers\SegmentAdminController;
use Glulando\Controllers\WlcAdminController;
use Glulando\Controllers\WlcCopyController;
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
        // /leadmail/webinars zuerst — vor der {cid}-Wildcard.
        $r->get('/leadmail/webinars', [WlcAdminController::class, 'webinars']);
        $r->patch('/leadmail/{cid}',  [WlcAdminController::class, 'setStatus']);
        $r->delete('/leadmail/{cid}', [WlcAdminController::class, 'destroy']);

        // Segment-Versand: ebenfalls statischer Praefix, VOR /{id}/…
        $r->post('/segments/cancel/{id}',  [SegmentAdminController::class, 'cancel']);
        $r->post('/segments/{wid}/preview', [SegmentAdminController::class, 'preview']);
        $r->post('/segments/{wid}/send',    [SegmentAdminController::class, 'send']);
        $r->get('/segments/{wid}',          [SegmentAdminController::class, 'index']);

        // Sub-Routen VOR der allgemeinen {id}-Route (Reihenfolge wichtig)
        $r->get('/{id}/stats', [SuperAdminWebinarController::class, 'stats']);
        $r->get('/{id}/gift-kpi', [WsfGiftKpiController::class, 'show']);
        $r->post('/{id}/cta-image', [WebinarCtaImageController::class, 'save']);
        $r->get('/{id}/chats', [SuperAdminWebinarController::class, 'chats']);
        $r->post('/{id}/chats', [SuperAdminWebinarController::class, 'createChat']);
        $r->delete('/{id}/chats/{cid}', [SuperAdminWebinarController::class, 'deleteChat']);

        // Test-Versand (Funnel-Mails + Lead-Mails an eine Testadresse)
        $r->get('/{id}/testmail',  [WsfTestMailController::class, 'show']);
        $r->post('/{id}/testmail', [WsfTestMailController::class, 'send']);

        // Funnel am Webinar
        $r->get('/{id}/funnel',        [WsfAdminController::class, 'show']);
        $r->post('/{id}/funnel',       [WsfAdminController::class, 'saveSequence']);
        $r->post('/{id}/funnel/steps', [WsfAdminController::class, 'createStep']);

        // Lead-Mails am Webinar — laengere Pfade VOR der kuerzeren Variante
        $r->get('/{id}/leadmail/sources', [WlcCopyController::class, 'sources']);
        $r->post('/{id}/leadmail/copy',   [WlcCopyController::class, 'copy']);
        $r->post('/{id}/leadmail/import', [WlcAdminController::class, 'import']);
        $r->get('/{id}/leadmail',         [WlcAdminController::class, 'show']);
        $r->post('/{id}/leadmail',        [WlcAdminController::class, 'save']);

        // {id}-Wildcards zuletzt
        $r->get('/{id}', [SuperAdminWebinarController::class, 'show']);
        $r->patch('/{id}', [SuperAdminWebinarController::class, 'update']);
        $r->delete('/{id}', [SuperAdminWebinarController::class, 'destroy']);
    }, [new AuthMiddleware(), RoleMiddleware::superadmin()]);
};
