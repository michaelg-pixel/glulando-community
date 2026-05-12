<?php
/**
 * glulando.de — Course Thanks Routes v1.0
 *
 * Oeffentliche Dankesseite nach DS24-Kauf eines Kurses oder Bundles.
 * URL: https://{subdomain}.glulando.de/kurs/danke/{slug}?token={token}
 *
 * Token wird in course_access_tokens validiert. Bei gueltigem Token wird
 * ein Auto-Login-JWT generiert und in der CTA-URL mitgeschickt. Bei
 * ungueltigem/abgelaufenem Token zeigt die Seite den Login-Hinweis.
 *
 * Keine Auth-Middleware - oeffentlich (das ist eine Bestaetigungsseite).
 */
use Glulando\Controllers\CourseThankYouController;

return function ($router) {
    $router->get('/kurs/danke/{slug}', [CourseThankYouController::class, 'show']);
};
