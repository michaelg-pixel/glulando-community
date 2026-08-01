<?php
/**
 * glulando.de — Admin Course Routes v2.2
 * v2.2 01.08.2026: + GET/PUT /{id}/disclaimer (AdminCourseDisclaimerController).
 *      Admin schaltet den Kurs-Disclaimer pro Kurs an/aus und hinterlegt
 *      optional einen eigenen Text. Bisher war disclaimer_required nur per
 *      SQL setzbar -> neue Kurse liefen ohne Aufklaerungs-Popup. Steht bei
 *      den anderen /{id}/*-Routen, kollidiert nicht mit PATCH /{id}.
 * v2.1 25.07.2026: + POST /bundles/{id}/schedule (Bundle zeitgesteuert
 *      veroeffentlichen). Steht VOR /{id}/schedule, damit der Wildcard das
 *      Bundle-Segment nicht schluckt.
 * v2.0 25.07.2026: + Zeitgesteuertes Veroeffentlichen.
 *      GET /schedule (alle geplanten Kurse) + POST /{id}/schedule
 *      (Termin setzen/entfernen) via AdminCourseScheduleController.
 *      /schedule ist statisch und steht deshalb VOR den {id}-Wildcards.
 * v1.9 27.06.2026: + Kurs-Kopie. GET /copy-targets (Ziel-Communities) +
 *      POST /{id}/copy (Kurs in andere Community kopieren) via
 *      AdminCourseController::copyTargets / copyCourse.
 * v1.8 16.06.2026: + /cover-transparentize (DS24-Variante: transparent, 500px)
 * v1.7 17.05.2026: + Billing-Endpoints (Recurring-Abo fuer Kurse/Bundles).
 *      GET/POST /{id}/billing + /bundles/{id}/billing via
 *      AdminCourseBillingController.
 * v1.6: + /cover-generate + /cover-options (3D-Box + KI-Cover für Modal)
 * v1.5: + /ai-generate (KI-Verkaufstext + Bullets im Modal)
 * v1.4: + /{id}/promote-by-expert (KI-Experte empfiehlt Kurs/Bundle)
 * v1.3: + Certificate-Config Endpoints
 * v1.2: + Promote-Endpoints
 * v1.1: + GET /{id}/detail
 */

use Glulando\Controllers\AdminCourseController;
use Glulando\Controllers\AdminCourseBillingController;
use Glulando\Controllers\AdminCourseDisclaimerController;
use Glulando\Controllers\AdminCoursePromoController;
use Glulando\Controllers\AdminCourseScheduleController;
use Glulando\Controllers\CourseAiAssistController;
use Glulando\Controllers\CourseCertificateController;
use Glulando\Controllers\CourseCoverGenController;
use Glulando\Middleware\AuthMiddleware;
use Glulando\Middleware\RoleMiddleware;

return function ($router) {
    $router->group('/api/v1/admin/courses', function ($r) {
        $r->get('/feature-status', [AdminCourseController::class, 'featureStatus']);

        // KI-Assist (v1.5) + Cover-Gen (v1.6) — vor wildcard-Routes platzieren
        $r->post('/ai-generate',          [CourseAiAssistController::class, 'generate']);
        $r->post('/cover-generate',       [CourseCoverGenController::class, 'generate']);
        $r->post('/cover-transparentize', [CourseCoverGenController::class, 'transparentize']);
        $r->get('/cover-options',         [CourseCoverGenController::class, 'options']);

        // v1.9: Kurs-Kopie — Ziel-Liste (statisch, vor wildcard-Routes)
        $r->get('/copy-targets',     [AdminCourseController::class, 'copyTargets']);

        // v2.0/v2.1: Zeitgesteuerte Veroeffentlichung (statisch/Bundle-Pfad zuerst)
        $r->get('/schedule',                  [AdminCourseScheduleController::class, 'listSchedules']);
        $r->post('/bundles/{id}/schedule',    [AdminCourseScheduleController::class, 'setBundleSchedule']);

        $r->get('',                  [AdminCourseController::class, 'listCourses']);
        $r->get('/{id}/detail',      [AdminCourseController::class, 'courseDetail']);
        $r->post('',                 [AdminCourseController::class, 'createCourse']);
        $r->patch('/{id}',           [AdminCourseController::class, 'updateCourse']);
        $r->delete('/{id}',          [AdminCourseController::class, 'deleteCourse']);

        // v2.2: Kurs-Disclaimer (Aufklaerung vor Kursstart) an/aus + Text
        $r->get('/{id}/disclaimer',  [AdminCourseDisclaimerController::class, 'show']);
        $r->put('/{id}/disclaimer',  [AdminCourseDisclaimerController::class, 'save']);

        // v2.0: Termin setzen/entfernen (Kurs)
        $r->post('/{id}/schedule',   [AdminCourseScheduleController::class, 'setSchedule']);

        // v1.9: Kurs in andere Community kopieren
        $r->post('/{id}/copy',       [AdminCourseController::class, 'copyCourse']);

        $r->post('/{id}/modules',    [AdminCourseController::class, 'createModule']);
        $r->patch('/modules/{id}',   [AdminCourseController::class, 'updateModule']);
        $r->delete('/modules/{id}',  [AdminCourseController::class, 'deleteModule']);

        $r->post('/modules/{id}/lessons', [AdminCourseController::class, 'createLesson']);
        $r->patch('/lessons/{id}',        [AdminCourseController::class, 'updateLesson']);
        $r->delete('/lessons/{id}',       [AdminCourseController::class, 'deleteLesson']);

        // Bundle-Billing zuerst (spezifischer Pfad vor /{id}/billing wildcard)
        $r->get('/bundles/{id}/billing',  [AdminCourseBillingController::class, 'getBundleBilling']);
        $r->post('/bundles/{id}/billing', [AdminCourseBillingController::class, 'setBundleBilling']);

        $r->post('/bundles',         [AdminCourseController::class, 'createBundle']);
        $r->patch('/bundles/{id}',   [AdminCourseController::class, 'updateBundle']);
        $r->delete('/bundles/{id}',  [AdminCourseController::class, 'deleteBundle']);

        // Promote (Admin-Post)
        $r->post('/{id}/promote',         [AdminCoursePromoController::class, 'promoteCourse']);
        $r->post('/bundles/{id}/promote', [AdminCoursePromoController::class, 'promoteBundle']);

        // Promote by KI-Experte (v1.4)
        $r->post('/{id}/promote-by-expert',         [AdminCoursePromoController::class, 'promoteCourseByExpert']);
        $r->post('/bundles/{id}/promote-by-expert', [AdminCoursePromoController::class, 'promoteBundleByExpert']);

        // Course-Billing (v1.7) - nach allen statischen Routen
        $r->get('/{id}/billing',  [AdminCourseBillingController::class, 'getCourseBilling']);
        $r->post('/{id}/billing', [AdminCourseBillingController::class, 'setCourseBilling']);

        // Certificate-Config
        $r->get('/{id}/certificate', [CourseCertificateController::class, 'getConfig']);
        $r->put('/{id}/certificate', [CourseCertificateController::class, 'saveConfig']);
    }, [new AuthMiddleware(), RoleMiddleware::admin()]);
};
