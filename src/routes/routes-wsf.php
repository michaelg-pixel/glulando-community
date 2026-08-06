<?php
/**
 * glulando.de — Workshop-Funnel Routen v1.0
 *
 * Beide Endpunkte sind bewusst OHNE Auth-Middleware:
 *
 *  - /api/v1/cron/wsf-runner  wird vom System-Cron aufgerufen (kein Login).
 *    Absicherung ueber CRON_SECRET, geprueft mit hash_equals im Controller.
 *
 *  - /api/v1/wsf/watch        kommt per navigator.sendBeacon aus dem
 *    Webinarraum. Der Raum ist SSR und der Teilnehmer dort nicht zwingend
 *    eingeloggt — authentifiziert wird ueber den Registrierungs-Token
 *    (webinar_registrations.optin_token), analog zu den bestehenden
 *    Webinar-Embed-Endpunkten.
 *
 * Statische Pfade, keine Wildcards -> keine Kollision mit {id}-Routen.
 */

use Glulando\Controllers\WsfRunnerController;

return function ($router) {
    $router->get('/api/v1/cron/wsf-runner', [WsfRunnerController::class, 'cron']);
    $router->post('/api/v1/wsf/watch',      [WsfRunnerController::class, 'watch']);
};
