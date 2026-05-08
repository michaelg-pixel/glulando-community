<?php
/**
 * glulando.de — Routes: Courses Stub v1.0 (LITE Phase 3.6)
 *
 * Course-Feature ist in Lite (noch) nicht aktiv (siehe GLULANDO_LITE_PLAN.md §3).
 * Frontend (member-dashboard-wa.js, ggf. SW-cached Reste) ruft trotzdem die
 * Endpoints auf → 404-Spam in der Browser-Console. Dieser Stub gibt leere
 * Listen zurück, damit das Frontend sauber bleibt, ohne echte Course-Logik.
 *
 * Wird durch echte Course-Routen ersetzt sobald COURSES_POINTS_PLAN.md
 * umgesetzt ist.
 */

use Glulando\Core\Response;
use Glulando\Middleware\AuthMiddleware;

return function ($router) {
    $router->group('/api/v1', function ($r) {
        $r->get('/courses', function () {
            Response::success(['courses' => []]);
        });
        $r->get('/courses/my/progress', function () {
            Response::success(['progress' => []]);
        });
    }, [new AuthMiddleware()]);
};
