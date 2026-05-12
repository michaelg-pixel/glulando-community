<?php
/**
 * glulando.de — Member Course Routes v2.0
 * v2.0 12.05.2026: Echte Course-Endpoints (ersetzt Lite-Stub).
 *                  Delegiert an MemberCourseController.
 *
 * Endpoints unter /api/v1:
 *   GET  /courses                        — Grid (publizierte Kurse + Bundles)
 *   GET  /courses/my/progress            — Eigene Fortschritte
 *   GET  /courses/{slug}                 — Detail (Verkaufsseite)
 *   GET  /courses/{slug}/player          — Player-Daten (nur fuer Kaeufer)
 *   POST /courses/lessons/{id}/complete  — Lektion abschliessen
 *   POST /courses/lessons/{id}/uncomplete — Abschluss zuruecknehmen
 */

use Glulando\Controllers\MemberCourseController;
use Glulando\Middleware\AuthMiddleware;

return function ($router) {
    $router->group('/api/v1', function ($r) {
        // Statische Routen ZUERST (vor /{slug}-Wildcard)
        $r->get('/courses',                  [MemberCourseController::class, 'listCourses']);
        $r->get('/courses/my/progress',      [MemberCourseController::class, 'myProgress']);
        $r->post('/courses/lessons/{id}/complete',   [MemberCourseController::class, 'markComplete']);
        $r->post('/courses/lessons/{id}/uncomplete', [MemberCourseController::class, 'markIncomplete']);

        // Wildcard ZULETZT
        $r->get('/courses/{slug}',           [MemberCourseController::class, 'getCourse']);
        $r->get('/courses/{slug}/player',    [MemberCourseController::class, 'getPlayer']);
    }, [new AuthMiddleware()]);
};
