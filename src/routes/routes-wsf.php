<?php
/**
 * glulando.de — Workshop-Funnel Routen v1.1
 *
 * v1.1 06.08.2026: + /zugang (Magic-Link-Login der Workshop-Teilnehmer).
 *   Bewusst NICHT unter /w/ — dort liegt bereits der Webinarraum-Alias
 *   (/w/{slug}), ein weiterer Pfad dort waere ein Wildcard-Konflikt.
 *
 * Alle drei Endpunkte sind bewusst OHNE Auth-Middleware:
 *
 *  - /api/v1/cron/wsf-runner  manueller Trigger/Fallback (regulaer laeuft der
 *    CLI-Cron). Absicherung ueber CRON_SECRET mit hash_equals im Controller.
 *
 *  - /api/v1/wsf/watch        kommt per navigator.sendBeacon aus dem
 *    Webinarraum. Der Raum ist SSR und der Teilnehmer dort nicht zwingend
 *    eingeloggt — authentifiziert wird ueber den Registrierungs-Token.
 *
 *  - /zugang                  loggt den Teilnehmer per Registrierungs-Token
 *    ein (setzt das normale Refresh-Cookie) und leitet weiter. Auth-
 *    Middleware waere hier zirkulaer: der Endpunkt ERZEUGT die Anmeldung.
 *    Rollen-Guard gegen Admin-Accounts liegt im Controller.
 *
 * Statische Pfade, keine Wildcards -> keine Kollision mit {id}-Routen.
 */

use Glulando\Controllers\WsfRunnerController;
use Glulando\Controllers\WsfJoinController;

return function ($router) {
    $router->get('/api/v1/cron/wsf-runner', [WsfRunnerController::class, 'cron']);
    $router->post('/api/v1/wsf/watch',      [WsfRunnerController::class, 'watch']);
    $router->get('/zugang',                 [WsfJoinController::class, 'start']);
};
