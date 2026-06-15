<?php
/**
 * glulando.de — Member Course Routes v2.5
 * v2.5 15.06.2026: + POST /courses/{slug}/redeem-points (Kurs per Punkten freischalten)
 * v2.4 17.05.2026: + Platform-Course-Endpoints (globale Kurse von Plattform)
 *      GET /courses/platform           (Liste sichtbarer Platform-Kurse)
 *      GET /courses/platform/{id}      (Detail eines Platform-Kurses)
 * v2.3 17.05.2026: + Subscription-Status-Endpoints
 * v2.2: + POST /courses/{slug}/enroll (Self-Service Auto-Enroll fuer Gratis-Kurse)
 * v2.1: + POST /courses/{slug}/certificate (Zertifikat ausstellen)
 * v2.0: Echte Course-Endpoints (ersetzt Lite-Stub)
 */

use Glulando\Controllers\MemberCourseController;
use Glulando\Controllers\MemberCourseEnrollController;
use Glulando\Controllers\MemberSubscriptionController;
use Glulando\Controllers\MemberPlatformCoursesController;
use Glulando\Controllers\CourseCertificateController;
use Glulando\Middleware\AuthMiddleware;

return function ($router) {
    $router->group('/api/v1', function ($r) {
        // Statische Routen ZUERST (vor /{slug}-Wildcard)
        $r->get('/courses',                  [MemberCourseController::class, 'listCourses']);
        $r->get('/courses/my/progress',      [MemberCourseController::class, 'myProgress']);
        $r->get('/courses/my/subscriptions', [MemberSubscriptionController::class, 'list']);
        $r->get('/courses/my/subscriptions/{course_id}', [MemberSubscriptionController::class, 'detail']);

        // Platform-Kurse (globale Kurse) - statisch, vor Wildcard
        $r->get('/courses/platform',         [MemberPlatformCoursesController::class, 'list']);
        $r->get('/courses/platform/{id}',    [MemberPlatformCoursesController::class, 'detail']);

        $r->post('/courses/lessons/{id}/complete',   [MemberCourseController::class, 'markComplete']);
        $r->post('/courses/lessons/{id}/uncomplete', [MemberCourseController::class, 'markIncomplete']);

        // Wildcard
        $r->get('/courses/{slug}',           [MemberCourseController::class, 'getCourse']);
        $r->get('/courses/{slug}/player',    [MemberCourseController::class, 'getPlayer']);
        $r->post('/courses/{slug}/enroll',   [MemberCourseEnrollController::class, 'enrollFree']);
        $r->post('/courses/{slug}/redeem-points', [MemberCourseEnrollController::class, 'redeemPoints']);
        $r->post('/courses/{slug}/certificate', [CourseCertificateController::class, 'issueForMember']);
    }, [new AuthMiddleware()]);
};
