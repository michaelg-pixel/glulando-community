<?php
/**
 * glulando.de — Workshop-Funnel Routen v1.3
 *
 * v1.3 18.08.2026: + /api/v1/wsf/push-optin. Aktiviert Push aus dem
 *   Webinarraum heraus. Musste hierher, weil /api/v1/push/subscribe hinter
 *   der AuthMiddleware liegt und die User-ID aus dem JWT liest — der
 *   Teilnehmer im Raum hat aber keinen (Session entsteht erst ueber /zugang).
 *   Gleiche Bauart wie /wsf/watch: Authentifizierung ueber optin_token.
 *
 * v1.2 11.08.2026: + /wlc/go (Klick-Weiterleitung der Lead-Mail-Kampagnen).
 *   Liegt hier, weil diese Gruppe nachweislich geladen ist und dieselbe
 *   Eigenschaft hat: oeffentliche Endpunkte fuer Menschen OHNE Account.
 *   Statischer Pfad, keine Kollision mit /zugang oder /w/{slug}.
 *
 * v1.1 06.08.2026: + /zugang (Magic-Link-Login der Workshop-Teilnehmer).
 *   Bewusst NICHT unter /w/ — dort liegt bereits der Webinarraum-Alias
 *   (/w/{slug}), ein weiterer Pfad dort waere ein Wildcard-Konflikt.
 *
 * Alle Endpunkte sind bewusst OHNE Auth-Middleware:
 *
 *  - /api/v1/cron/wsf-runner  manueller Trigger/Fallback (regulaer laeuft der
 *    CLI-Cron). Absicherung ueber CRON_SECRET mit hash_equals im Controller.
 *
 *  - /api/v1/wsf/watch        kommt per navigator.sendBeacon aus dem
 *    Webinarraum. Der Raum ist SSR und der Teilnehmer dort nicht zwingend
 *    eingeloggt — authentifiziert wird ueber den Registrierungs-Token.
 *
 *  - /api/v1/wsf/push-optin   dito, aus demselben Raum und aus demselben
 *    Grund. Der Token ordnet die Push-Subscription einem bereits bestehenden
 *    Konto zu; Zugriff auf Daten gewaehrt er nicht.
 *
 *  - /zugang                  loggt den Teilnehmer per Registrierungs-Token
 *    ein (setzt das normale Refresh-Cookie) und leitet weiter. Auth-
 *    Middleware waere hier zirkulaer: der Endpunkt ERZEUGT die Anmeldung.
 *    Rollen-Guard gegen Admin-Accounts liegt im Controller.
 *
 *  - /wlc/go                  Klick aus einer Werbemail an eine kalte Liste.
 *    Der Empfaenger hat per Definition keinen Account. Der Token zaehlt nur
 *    den Klick, er gewaehrt keinerlei Zugriff.
 *
 * Statische Pfade, keine Wildcards -> keine Kollision mit {id}-Routen.
 */

use Glulando\Controllers\WsfRunnerController;
use Glulando\Controllers\WsfJoinController;
use Glulando\Controllers\WsfPushOptinController;
use Glulando\Controllers\WlcGoController;

return function ($router) {
    $router->get('/api/v1/cron/wsf-runner', [WsfRunnerController::class, 'cron']);
    $router->post('/api/v1/wsf/watch',      [WsfRunnerController::class, 'watch']);
    $router->post('/api/v1/wsf/push-optin', [WsfPushOptinController::class, 'subscribe']);
    $router->get('/zugang',                 [WsfJoinController::class, 'start']);
    $router->get('/wlc/go',                 [WlcGoController::class, 'go']);
};
