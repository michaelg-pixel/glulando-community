<?php
/**
 * glulando.de — Member Course Routes v2.1
 * v2.1: + POST /courses/{slug}/certificate (Zertifikat ausstellen)
 * v2.0: Echte Course-Endpoints (ersetzt Lite-Stub)
 */

use Glulando\Controllers\MemberCourseController;
use Glulando\Controllers\CourseCertificateController;
use Glulando\Middleware\AuthMiddleware;

return function ($router) {
    $router->group('/api/v1', function ($r) {
        // Statische Routen ZUERST (vor /{slug}-Wildcard)
        $r->get('/courses',                  [MemberCourseController::class, 'listCourses']);
        $r->get('/courses/my/progress',      [MemberCourseController::class, 'myProgress']);
        $r->post('/courses/lessons/{id}/complete',   [MemberCourseController::class, 'markComplete']);
        $r->post('/courses/lessons/{id}/uncomplete', [MemberCourseController::class, 'markIncomplete']);

        // Wildcard
        $r->get('/courses/{slug}',           [MemberCourseController::class, 'getCourse']);
        $r->get('/courses/{slug}/player',    [MemberCourseController::class, 'getPlayer']);
        $r->post('/courses/{slug}/certificate', [CourseCertificateController::class, 'issueForMember']);
    }, [new AuthMiddleware()]);
};
