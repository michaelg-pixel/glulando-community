<?php
/**
 * glulando.de — Course Thanks Routes v1.1
 *
 * Oeffentliche Dankesseite nach DS24-Kauf eines Kurses oder Bundles.
 * URL: https://{subdomain}.glulando.de/kurs/danke/{slug}?token={token}
 *
 * Token wird in course_access_tokens validiert. Bei gueltigem Token wird
 * ein Auto-Login-JWT generiert und in der CTA-URL mitgeschickt. Bei
 * ungueltigem/abgelaufenem Token zeigt die Seite den Login-Hinweis.
 *
 * v1.1: + POST /kurs/consent — DSGVO-Einwilligung des Kaeufers (AGB,
 *       Datenschutz, KI-Pflicht; Marketing/Push optional) wird erfasst,
 *       BEVOR er in den Kurs/die Community gelangt. User-Identitaet wird
 *       serverseitig erneut ueber token bzw. order_id+course_id validiert
 *       (f, nicht aus Client-Angaben). Keine Auth-Middleware noetig.
 *
 * Keine Auth-Middleware - oeffentlich (das ist eine Bestaetigungsseite).
 */
use Glulando\Controllers\CourseThankYouController;

return function ($router) {
    $router->post('/kurs/consent', [CourseThankYouController::class, 'acceptConsent']);
    $router->get('/kurs/danke/{slug}', [CourseThankYouController::class, 'show']);
};
