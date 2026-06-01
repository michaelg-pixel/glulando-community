<?php
/**
 * glulando.de — Course Thanks Routes v1.2
 *
 * Oeffentliche Dankesseite nach DS24-Kauf eines Kurses oder Bundles.
 * URL: https://{subdomain}.glulando.de/kurs/danke/{slug}?token={token}
 *
 * Token wird in course_access_tokens validiert. Bei gueltigem Token wird
 * ein Auto-Login-JWT generiert und in der CTA-URL mitgeschickt. Bei
 * ungueltigem/abgelaufenem Token zeigt die Seite den Login-Hinweis.
 *
 * v1.2: Consent-POST unter /api/v1/kurs/consent registriert (statt
 *       /kurs/consent). Grund: index.php dispatcht Nicht-API-Pfade nur ueber
 *       explizit gelistete Bloecke; /api/-Pfade laufen generisch durch.
 *       So kein Eingriff in die index.php-Routing-Kaskade noetig.
 * v1.1: + Consent-Endpoint (DSGVO-Einwilligung des Kaeufers).
 *
 * Keine Auth-Middleware - oeffentlich (Bestaetigungsseite + Consent-Erfassung;
 * User-Identitaet wird im Controller ueber token bzw. order_id+course_id
 * validiert, nicht ueber Auth-Session).
 */
use Glulando\Controllers\CourseThankYouController;

return function ($router) {
    $router->post('/api/v1/kurs/consent', [CourseThankYouController::class, 'acceptConsent']);
    $router->get('/kurs/danke/{slug}', [CourseThankYouController::class, 'show']);
};
